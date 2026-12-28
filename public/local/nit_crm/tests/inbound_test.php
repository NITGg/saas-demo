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

namespace local_nit_crm;

/**
 * Signed commands from outside.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_crm\inbound
 */
final class inbound_test extends \advanced_testcase {
    /** The shared secret. */
    private const SECRET = 'a-long-shared-secret';

    /** @var \stdClass */
    private \stdClass $learner;

    /** @var \stdClass */
    private \stdClass $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('inboundsecret', self::SECRET, 'local_nit_crm');
        $this->learner = $this->getDataGenerator()->create_user(['email' => 'ahmed@example.com']);
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Enrols the learner until a time.
     *
     * @param int $timeend
     */
    private function enrol(int $timeend): void {
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->course->id, 'student', 'manual',
            time() - 30 * DAYSECS, $timeend);
    }

    /**
     * When the enrolment ends now.
     *
     * @return int
     */
    private function timeend(): int {
        global $DB;
        return (int) $DB->get_field('user_enrolments', 'timeend', ['userid' => $this->learner->id], MUST_EXIST);
    }

    /**
     * Sends a command.
     *
     * @param array $changes to a good command; null takes a field away
     * @param int $age of the time stamp, seconds
     * @param string $secret
     * @return array status, answer
     */
    private function send(array $changes = [], int $age = 0, string $secret = self::SECRET): array {
        $body = json_encode(array_filter($changes + ['command' => 'extend_enrolment', 'email' => 'ahmed@example.com',
            'courseid' => (int) $this->course->id, 'days' => 7], static fn($value) => $value !== null));
        $time = (string) (time() - $age);
        return inbound::handle($body, $time, 'sha256=' . hash_hmac('sha256', $time . '.' . $body, $secret));
    }

    /**
     * Result noted for the last command.
     *
     * @return string
     */
    private function last_result(): string {
        global $DB;
        return (string) $DB->get_field_sql('SELECT result FROM {' . inbound::TABLE . '} ORDER BY id DESC', null, IGNORE_MULTIPLE);
    }

    public function test_extends_a_limited_enrolment(): void {
        $end = time() + 2 * DAYSECS;
        $this->enrol($end);
        $sink = $this->redirectEvents();
        $this->assertSame(202, $this->send()[0]);
        $this->assertSame($end + 7 * DAYSECS, $this->timeend());
        $this->assertSame('extended', $this->last_result());
        $events = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof event\command_received));
        $this->assertCount(1, $events);
        $this->assertEquals($this->learner->id, $events[0]->relateduserid);
    }

    public function test_an_enrolment_that_ended_is_extended_from_today(): void {
        $this->enrol(time() - 10 * DAYSECS);
        $this->send(['email' => null, 'userid' => (int) $this->learner->id]);
        $this->assertEqualsWithDelta(time() + 7 * DAYSECS, $this->timeend(), 5);
    }

    public function test_an_unlimited_enrolment_is_not_touched(): void {
        $this->enrol(0);
        $this->assertSame(202, $this->send()[0]);
        $this->assertSame(0, $this->timeend());
        $this->assertSame('unlimited', $this->last_result());
    }

    public function test_the_same_request_works_once(): void {
        $end = time() + DAYSECS;
        $this->enrol($end);
        $body = json_encode(['command' => 'extend_enrolment', 'userid' => (int) $this->learner->id,
            'courseid' => (int) $this->course->id, 'days' => 7]);
        $time = (string) time();
        $signature = 'sha256=' . hash_hmac('sha256', $time . '.' . $body, self::SECRET);
        $this->assertSame(202, inbound::handle($body, $time, $signature)[0]);
        $this->assertSame(409, inbound::handle($body, $time, $signature)[0]);
        $this->assertSame(409, inbound::handle($body, $time, strtoupper($signature))[0]);
        $this->assertSame($end + 7 * DAYSECS, $this->timeend());
    }

    public function test_requests_that_are_not_genuine_are_refused_and_not_kept(): void {
        global $DB;
        $end = time() + DAYSECS;
        $this->enrol($end);
        $this->assertSame(401, $this->send([], 0, 'wrong')[0]);
        $this->assertSame(401, $this->send([], 6 * MINSECS)[0], 'Too old');
        $this->assertSame(401, $this->send([], -6 * MINSECS)[0], 'From the future');
        $this->assertSame(401, inbound::handle('{}', '', '')[0]);
        $this->assertSame($end, $this->timeend());
        $this->assertSame(0, $DB->count_records(inbound::TABLE));
    }

    public function test_everything_is_refused_without_a_secret(): void {
        set_config('inboundsecret', '', 'local_nit_crm');
        $this->assertSame(503, $this->send([], 0, '')[0]);
    }

    public function test_the_answer_does_not_tell_whether_an_email_has_an_account(): void {
        $this->enrol(time() + DAYSECS);
        $known = $this->send();
        $this->assertSame($known, $this->send(['email' => 'nobody@example.com']));
        $this->assertSame('nolearner', $this->last_result());
        $other = $this->getDataGenerator()->create_user();
        $this->assertSame($known, $this->send(['email' => $other->email]));
        $this->assertSame('notenrolled', $this->last_result());
    }

    /**
     * Commands of the wrong form.
     *
     * @return array[]
     */
    public static function wrong_commands(): array {
        return [
            'no days' => [['days' => 0]],
            'too many days' => [['days' => 31]],
            'days in words' => [['days' => 'seven']],
            'no course' => [['courseid' => null]],
            'nobody' => [['email' => null]],
            'two ways to say who' => [['userid' => 5]],
            'unknown command' => [['command' => 'delete_user']],
            'command of the wrong type' => [['command' => ['extend_enrolment']]],
        ];
    }

    /**
     * Such commands change nothing.
     *
     * @dataProvider wrong_commands
     * @param array $changes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrong_commands')]
    public function test_wrong_commands_are_refused(array $changes): void {
        $end = time() + DAYSECS;
        $this->enrol($end);
        $this->assertSame(400, $this->send($changes)[0]);
        $this->assertSame($end, $this->timeend());
        $this->assertSame('invalid', $this->last_result());
    }
}
