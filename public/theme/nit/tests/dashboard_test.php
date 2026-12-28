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

namespace theme_nit;

use theme_nit\local\dashboard;

/**
 * The /my panels show the current user's own things, and a teacher only the courses they teach.
 *
 * @package    theme_nit
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\theme_nit\local\dashboard::class)]
final class dashboard_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    public function test_grades_are_the_users_own_newest_first_without_hidden_ones(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $me = $gen->create_and_enrol($course);
        $classmate = $gen->create_and_enrol($course);
        $grade = function (string $name, int $userid, float $value, int $time, bool $hidden = false) use ($gen, $course): void {
            global $DB;
            $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => $name, 'grade' => 100]);
            $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $course->id]);
            $item->update_final_grade($userid, $value);
            $DB->set_field('grade_grades', 'timemodified', $time, ['itemid' => $item->id, 'userid' => $userid]);
            if ($hidden) {
                $item->set_hidden(1);
            }
        };
        $grade('Older', (int) $me->id, 60, 1000);
        $grade('Newer', (int) $me->id, 80, 2000);
        $grade('Not released', (int) $me->id, 10, 3000, true);
        $grade('Theirs', (int) $classmate->id, 90, 4000);

        $this->setUser($me);
        $grades = dashboard::recent_grades([(int) $course->id]);
        $this->assertSame(['Newer', 'Older'], array_column($grades, 'name'));
        $this->assertStringStartsWith('80', $grades[0]['grade']);
        $this->assertSame([], dashboard::recent_grades([]));
    }

    public function test_upcoming_lists_dated_things_soonest_first(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $me = $gen->create_and_enrol($course);
        $this->setAdminUser();
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Later', 'duedate' => time() + 5 * DAYSECS]);
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Sooner', 'duedate' => time() + DAYSECS]);
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Past', 'duedate' => time() - DAYSECS]);
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Far', 'duedate' => time() + 90 * DAYSECS]);
        $this->setUser($me);
        $events = dashboard::upcoming([(int) $course->id]);
        $this->assertCount(2, $events);
        $this->assertStringContainsString('Sooner', $events[0]['name']);
        $this->assertStringContainsString('Later', $events[1]['name']);
        $this->assertStringContainsString('/mod/assign/view.php', $events[0]['url']);
    }

    public function test_a_teacher_sees_the_work_waiting_in_their_own_courses_only(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $mine = $gen->create_course(['fullname' => 'Mine']);
        $attended = $gen->create_course(['fullname' => 'I only attend']);
        $gen->create_course(['fullname' => 'Not mine']);
        $teacher = $gen->create_and_enrol($mine, 'editingteacher');
        $gen->enrol_user($teacher->id, $attended->id, 'student');
        $learners = [$gen->create_and_enrol($mine), $gen->create_and_enrol($mine), $gen->create_and_enrol($mine)];
        $assign = $gen->create_module('assign', ['course' => $mine->id, 'name' => 'Essay']);
        $submit = static fn(\stdClass $u, string $status): int => $DB->insert_record('assign_submission', (object) [
            'assignment' => $assign->id, 'userid' => $u->id, 'status' => $status, 'latest' => 1, 'attemptnumber' => 0,
            'timecreated' => 1000, 'timemodified' => 1000]);
        $submit($learners[0], 'submitted');
        $submit($learners[1], 'submitted');
        $submit($learners[2], 'draft');
        $DB->insert_record('assign_grades', (object) ['assignment' => $assign->id, 'userid' => $learners[1]->id, 'grade' => 70,
            'attemptnumber' => 0, 'grader' => $teacher->id, 'timecreated' => 2000, 'timemodified' => 2000]);

        $this->setUser($teacher);
        $teaching = dashboard::teaching();
        $this->assertSame(['Mine'], array_column($teaching, 'name'));
        $this->assertSame(3, $teaching[0]['learners']);
        $this->assertSame([['Essay', 1]], array_map(static fn($a) => [$a['name'], $a['count']], $teaching[0]['submissions']));
        $this->assertContains('completion', array_column($teaching[0]['reports'], 'id'));

        // Handed in again after grading: waiting again.
        $DB->set_field('assign_submission', 'timemodified', 3000, ['userid' => $learners[1]->id]);
        $this->assertSame(2, dashboard::teaching()[0]['submissions'][0]['count']);

        $this->setUser($learners[0]);
        $this->assertSame([], dashboard::teaching());
    }

    public function test_a_recording_is_listed_until_the_learner_makes_it(): void {
        global $DB;
        if (!$DB->get_manager()->table_exists('solo_attempts')) {
            $this->markTestSkipped('mod_solo is not installed.');
        }
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $me = $gen->create_and_enrol($course);
        $classmate = $gen->create_and_enrol($course);
        // The plugin has no test generator: an instance and its course module by hand.
        $soloid = $DB->insert_record('solo', (object) ['course' => $course->id, 'name' => 'Introduce yourself', 'intro' => '',
            'introformat' => FORMAT_HTML, 'viewstart' => 0, 'viewend' => 0, 'timecreated' => 1, 'timemodified' => 1]);
        $cmid = add_course_module((object) ['course' => $course->id, 'instance' => $soloid, 'section' => 0,
            'module' => $DB->get_field('modules', 'id', ['name' => 'solo'])]);
        course_add_cm_to_section($course, $cmid, 0);
        rebuild_course_cache($course->id, true);

        $DB->insert_record('solo_attempts', (object) ['solo' => $soloid, 'userid' => $classmate->id]);
        $this->setUser($me);
        $this->assertSame(['Introduce yourself'], array_column(dashboard::recordings_to_make([(int) $course->id]), 'name'));
        $DB->insert_record('solo_attempts', (object) ['solo' => $soloid, 'userid' => $me->id]);
        $this->assertSame([], dashboard::recordings_to_make([(int) $course->id]));
    }
}
