<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Restore of the learning time of a course and its activities.
 *
 * When the course already has time for a user and day, as when a backup is restored into an existing course, the
 * larger figures are kept, so restoring the same backup twice counts nothing twice.
 *
 * @package    local_learnmetrics
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_learnmetrics_plugin extends restore_local_plugin {
    /**
     * Paths of the course data.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        if (!$this->get_setting_value('users')) {
            return [];
        }
        return [
            new restore_path_element('local_learnmetrics_day', $this->get_pathfor('/days/day')),
            new restore_path_element('local_learnmetrics_total', $this->get_pathfor('/totals/total')),
        ];
    }

    /**
     * Paths of the activity data.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        if (!$this->get_setting_value('userinfo')) {
            return [];
        }
        return [new restore_path_element('local_learnmetrics_cmday', $this->get_pathfor('/days/day'))];
    }

    /**
     * Restore the learning time of a user on one day in the course.
     *
     * @param array $data
     */
    public function process_local_learnmetrics_day($data) {
        $data = (object) $data;
        if (!$data->userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $this->merge('local_learnmetrics_daily', $data, ['userid', 'courseid', 'day']);
    }

    /**
     * Restore the course totals of a user.
     *
     * @param array $data
     */
    public function process_local_learnmetrics_total($data) {
        global $DB;
        $data = (object) $data;
        if (!$data->userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $existing = $DB->get_record('local_learnmetrics_course', ['userid' => $data->userid,
            'courseid' => $data->courseid]);
        if (!$existing) {
            $DB->insert_record('local_learnmetrics_course', $data);
            return;
        }
        foreach (['timespent', 'events', 'activedays', 'lastactivity'] as $field) {
            $existing->$field = max($existing->$field, $data->$field);
        }
        if ($data->firstactivity && (!$existing->firstactivity || $data->firstactivity < $existing->firstactivity)) {
            $existing->firstactivity = $data->firstactivity;
        }
        $DB->update_record('local_learnmetrics_course', $existing);
    }

    /**
     * Restore the learning time of a user on one day in an activity.
     *
     * @param array $data
     */
    public function process_local_learnmetrics_cmday($data) {
        $data = (object) $data;
        if (!$data->userid = $this->get_mappingid('user', $data->userid)) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $data->cmid = $this->task->get_moduleid();
        $this->merge('local_learnmetrics_cmtime', $data, ['userid', 'cmid', 'day']);
    }

    /**
     * Insert a day of learning time, or keep the larger figures when the day is already there.
     *
     * @param string $table
     * @param stdClass $data
     * @param string[] $key Fields of the unique index.
     */
    private function merge(string $table, stdClass $data, array $key): void {
        global $DB;
        $existing = $DB->get_record($table, array_intersect_key((array) $data, array_flip($key)));
        if (!$existing) {
            $DB->insert_record($table, $data);
            return;
        }
        $existing->timespent = max($existing->timespent, $data->timespent);
        $existing->events = max($existing->events, $data->events);
        $DB->update_record($table, $existing);
    }
}
