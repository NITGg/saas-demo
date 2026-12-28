<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_nit_reports;

/**
 * Live attendance from the rooms' log: a teacher sees the rooms of their courses only.
 *
 * @package    local_nit_reports
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_reports\report\attendance
 */
final class attendance_test extends \advanced_testcase {

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        if (!\core_component::get_component_directory('mod_jitsi')) {
            $this->markTestSkipped('mod_jitsi is not installed');
        }
    }

    /**
     * Someone's time in a room.
     *
     * @param \stdClass $room
     * @param int $userid
     * @param int $from
     * @param int $minutes
     * @param int $host
     */
    private function stay(\stdClass $room, int $userid, int $from, int $minutes, int $host = 0): void {
        global $DB;
        $end = $from + $minutes * MINSECS;
        $DB->insert_record('jitsi_presence', (object) ['jitsiid' => $room->id, 'userid' => $userid, 'host' => $host,
            'joined_at' => $from, 'last_seen' => $end, 'left_at' => $end]);
    }

    /**
     * The report as a user sees it.
     *
     * @param \stdClass $user
     * @return array rows
     */
    private function rows(\stdClass $user): array {
        $this->setUser($user);
        return (new report\attendance(new filters(), scope::for_user((int) $user->id)))->rows(0, 0)['rows'];
    }

    public function test_a_teacher_sees_the_attendance_of_own_courses_only(): void {
        $gen = $this->getDataGenerator();
        $mine = $gen->create_course();
        $other = $gen->create_course();
        $teacher = $gen->create_and_enrol($mine, 'editingteacher');
        $came = $gen->create_and_enrol($mine, 'student');
        $gen->create_and_enrol($mine, 'student'); // Never came.
        $room = $gen->create_module('jitsi', ['course' => $mine->id, 'name' => 'My room']);
        $otherroom = $gen->create_module('jitsi', ['course' => $other->id, 'name' => 'Their room']);

        $noon = make_timestamp(2026, 12, 1, 12);
        $this->stay($room, (int) $teacher->id, $noon, 60, 1);
        $this->stay($room, (int) $came->id, $noon, 10);
        $this->stay($room, (int) $came->id, $noon + 20 * MINSECS, 20);
        $this->stay($otherroom, (int) $came->id, $noon, 10);

        $rows = $this->rows($teacher);
        $this->assertSame(['My room'], array_column($rows, 'session'));
        $this->assertSame(fullname($teacher), $rows[0]['teacher']);
        $this->assertSame('2', $rows[0]['expected']);
        $this->assertStringStartsWith('1 ', $rows[0]['attended']);
        $this->assertSame('1', $rows[0]['absent']);
        $this->assertSame(get_string('minutes', 'local_nit_reports', 30), $rows[0]['avgminutes']);

        $this->assertCount(2, $this->rows(get_admin()));
        $this->assertSame([], $this->rows($came));

        // The room of private lessons, shared by all teachers, is never listed.
        set_config('lessons_courseid', $mine->id, 'local_nit_lessons');
        $this->assertSame([], $this->rows($teacher));
    }

    public function test_a_room_with_no_session_has_one_row_per_day(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $room = $gen->create_module('jitsi', ['course' => $course->id]);
        $noon = make_timestamp(2026, 12, 1, 12);
        $this->stay($room, (int) $student->id, $noon, 10);
        $this->stay($room, (int) $student->id, $noon + DAYSECS, 10);
        $this->assertCount(2, $this->rows(get_admin()));
    }
}
