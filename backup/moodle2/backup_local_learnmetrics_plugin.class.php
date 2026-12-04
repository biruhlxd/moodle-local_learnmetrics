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
 * Backup of the learning time of a course and its activities.
 *
 * Only with user data. The open sessions and pings are not backed up: they are working data of the time engine
 * and are gone within minutes.
 *
 * @package    local_learnmetrics
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_learnmetrics_plugin extends backup_local_plugin {
    /**
     * Learning time per user and day in the course, and the course totals per user.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $days = new backup_nested_element('days');
        $day = new backup_nested_element('day', ['id'], ['userid', 'day', 'timespent', 'events']);
        $totals = new backup_nested_element('totals');
        $total = new backup_nested_element('total', ['id'], ['userid', 'timespent', 'events', 'activedays',
            'firstactivity', 'lastactivity']);

        $plugin->add_child($wrapper);
        $wrapper->add_child($days);
        $days->add_child($day);
        $wrapper->add_child($totals);
        $totals->add_child($total);

        if ($this->get_setting_value('users')) {
            $day->set_source_table('local_learnmetrics_daily', ['courseid' => backup::VAR_COURSEID], 'id ASC');
            $total->set_source_table('local_learnmetrics_course', ['courseid' => backup::VAR_COURSEID], 'id ASC');
        }
        $day->annotate_ids('user', 'userid');
        $total->annotate_ids('user', 'userid');
        return $plugin;
    }

    /**
     * Learning time per user and day in an activity.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $days = new backup_nested_element('days');
        $day = new backup_nested_element('day', ['id'], ['userid', 'day', 'timespent', 'events']);

        $plugin->add_child($wrapper);
        $wrapper->add_child($days);
        $days->add_child($day);

        if ($this->get_setting_value('userinfo')) {
            $day->set_source_table('local_learnmetrics_cmtime', ['cmid' => backup::VAR_MODID], 'id ASC');
        }
        $day->annotate_ids('user', 'userid');
        return $plugin;
    }
}
