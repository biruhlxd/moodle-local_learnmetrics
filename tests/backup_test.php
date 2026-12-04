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

namespace local_learnmetrics;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the backup and restore of learning time.
 *
 * @package    local_learnmetrics
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_local_learnmetrics_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_local_learnmetrics_plugin::class)]
final class backup_test extends \advanced_testcase {
    /**
     * Back up a course with user data and restore it as a new course, or into an existing one.
     *
     * @param int $courseid
     * @param int $targetid Course to restore into, 0 for a new course.
     * @return int The id of the restored course.
     */
    private function backup_and_restore(int $courseid, int $targetid = 0): int {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'learnmetrics' . random_string();
        $file->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($backupid)
        );

        if (!$targetid) {
            $targetid = \restore_dbops::create_new_course('Restored', 'R', \core_course_category::get_default()->id);
            $target = \backup::TARGET_NEW_COURSE;
        } else {
            $target = \backup::TARGET_EXISTING_ADDING;
        }
        $rc = new \restore_controller(
            $backupid,
            $targetid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            $target
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $targetid;
    }

    public function test_backup_and_restore(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $day = usergetmidnight(time()) - DAYSECS;

        $DB->insert_record('local_learnmetrics_daily', (object) ['userid' => $student->id, 'courseid' => $course->id,
            'day' => $day, 'timespent' => 600, 'events' => 7]);
        $DB->insert_record('local_learnmetrics_cmtime', (object) ['userid' => $student->id, 'courseid' => $course->id,
            'cmid' => $page->cmid, 'day' => $day, 'timespent' => 300, 'events' => 3]);
        $DB->insert_record('local_learnmetrics_course', (object) ['userid' => $student->id, 'courseid' => $course->id,
            'timespent' => 600, 'events' => 7, 'activedays' => 1, 'firstactivity' => $day + 100,
            'lastactivity' => $day + 900]);

        $newid = $this->backup_and_restore($course->id);
        $daily = $DB->get_record('local_learnmetrics_daily', ['courseid' => $newid], '*', MUST_EXIST);
        $this->assertEquals([$student->id, $day, 600, 7], [$daily->userid, $daily->day, $daily->timespent, $daily->events]);
        $newcm = get_fast_modinfo($newid)->get_instances_of('page');
        $cmtime = $DB->get_record('local_learnmetrics_cmtime', ['courseid' => $newid], '*', MUST_EXIST);
        $this->assertEquals(reset($newcm)->id, $cmtime->cmid);
        $this->assertEquals(300, $cmtime->timespent);
        $total = $DB->get_record('local_learnmetrics_course', ['courseid' => $newid], '*', MUST_EXIST);
        $this->assertEquals(
            [600, 1, $day + 100, $day + 900],
            [$total->timespent, $total->activedays, $total->firstactivity, $total->lastactivity]
        );

        // Restoring the same backup into the course again counts nothing twice.
        $this->backup_and_restore($course->id, $newid);
        $this->assertSame(1, $DB->count_records('local_learnmetrics_daily', ['courseid' => $newid]));
        $this->assertEquals(600, $DB->get_field('local_learnmetrics_daily', 'timespent', ['courseid' => $newid]));
        $this->assertEquals(600, $DB->get_field('local_learnmetrics_course', 'timespent', ['courseid' => $newid]));
    }
}
