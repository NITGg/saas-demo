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

namespace local_nit_analytics;

/**
 * The event queue: what may be sent, for how long, and lessons and checkouts getting into it.
 *
 * @package    local_nit_analytics
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_analytics\queue
 * @covers     \local_nit_analytics\observer
 */
final class queue_test extends \advanced_testcase {

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser(); // Users created here are not sign-ups.
        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
    }

    /**
     * Personal data handed to the queue by mistake is not stored, and no event is allowed any.
     *
     * @return void
     */
    public function test_no_personal_data(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['email' => 'mona@example.com', 'firstname' => 'Mona']);
        queue::add((int) $user->id, 'purchase', 'course-1', ['transaction_id' => 'course-1', 'value' => 10,
            'currency' => 'EGP', 'email' => $user->email, 'name' => 'Mona', 'userid' => $user->id]);
        $this->assertStringNotContainsStringIgnoringCase('mona', $DB->get_field(queue::TABLE, 'data', []));
        $this->assertSame(['transaction_id' => 'course-1', 'value' => 10, 'currency' => 'EGP'],
            queue::flush((int) $user->id, true)[0]['data']);

        foreach (queue::EVENTS as $event => $fields) {
            $this->assertSame([], array_intersect($fields, ['userid', 'user_id', 'email', 'name', 'username', 'phone']), $event);
        }
    }

    /**
     * Unknown events, guests and a site without trackers queue nothing; the same event waits once.
     *
     * @return void
     */
    public function test_add_ignores_what_cannot_be_sent(): void {
        global $CFG, $DB;
        $uid = (int) $this->getDataGenerator()->create_user()->id;
        queue::add($uid, 'page_secret');
        queue::add((int) $CFG->siteguest, 'sign_up');
        queue::add(0, 'sign_up');
        $this->assertSame(0, $DB->count_records(queue::TABLE));

        queue::add($uid, 'lesson_complete', '5', ['lesson_id' => 5]);
        queue::add($uid, 'lesson_complete', '5', ['lesson_id' => 5]);
        $this->assertSame(1, $DB->count_records(queue::TABLE));

        set_config('gtm_id', '', 'local_nit_analytics');
        queue::add($uid, 'lesson_complete', '6', ['lesson_id' => 6]);
        $this->assertSame(1, $DB->count_records(queue::TABLE));
    }

    /**
     * Events older than a day are dropped, and one user's events never go to another.
     *
     * @return void
     */
    public function test_old_events_are_dropped(): void {
        global $DB;
        $one = (int) $this->getDataGenerator()->create_user()->id;
        $two = (int) $this->getDataGenerator()->create_user()->id;
        queue::add($one, 'sign_up');
        $DB->set_field(queue::TABLE, 'timecreated', time() - DAYSECS - 5, ['userid' => $one]);
        queue::add($two, 'sign_up');

        $this->assertSame([], queue::flush($one, true));
        $this->assertCount(1, queue::flush($two, true));
        $this->assertSame(0, $DB->count_records(queue::TABLE));
    }

    /**
     * Completing an activity queues lesson_complete for the learner; undoing it, or a teacher doing
     * it for them, does not.
     *
     * @return void
     */
    public function test_lesson_complete(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $page = $gen->create_module('page', ['course' => $course->id, 'name' => 'Greetings',
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $student = $gen->create_and_enrol($course, 'student');
        $cm = get_coursemodule_from_id('page', $page->cmid);
        $completion = new \completion_info($course);

        $this->setUser($student);
        $completion->update_state($cm, COMPLETION_COMPLETE, $student->id);
        $this->assertSame([['event' => 'lesson_complete', 'key' => (string) $cm->id, 'data' => [
            'lesson_id' => (int) $cm->id, 'lesson_name' => 'Greetings', 'course_id' => (int) $course->id]]],
            queue::flush((int) $student->id, true));

        $completion->update_state($cm, COMPLETION_INCOMPLETE, $student->id);
        $this->assertSame([], queue::flush((int) $student->id, true));

        $this->setAdminUser();
        $completion->update_state($cm, COMPLETION_COMPLETE, $student->id, true);
        $this->assertSame([], queue::flush((int) $student->id, true), 'set by someone else');
    }

    /**
     * A started checkout is reported once; a wallet top-up and a gateway that never opened are not
     * checkouts; one started before a refusal does not come back.
     *
     * @return void
     */
    public function test_begin_checkout(): void {
        global $DB;
        if (!class_exists('\local_payments\manager')) {
            $this->markTestSkipped('local_payments not installed');
        }
        $uid = (int) $this->getDataGenerator()->create_user()->id;
        $start = function (string $type, int $itemid, ?string $url) use ($DB, $uid): void {
            static $n = 0;
            $n++;
            $DB->insert_record('local_payments_transactions', (object) [
                'userid' => $uid, 'courseid' => 0, 'provider_id' => 1, 'order_id' => 'PAY-Q-' . $n,
                'idempotency_key' => 'q' . $n, 'amount' => 99.5, 'currency' => 'EGP', 'status' => 'pending',
                'checkout_url' => $url, 'metadata' => json_encode(['item_type' => $type, 'item_id' => $itemid,
                    $type . '_name' => 'Plan']), 'timecreated' => time(), 'timemodified' => time(),
            ]);
        };
        $start('subscription', 3, 'https://gateway.example/s');
        $start('wallet_topup', $uid, 'https://gateway.example/s');
        $start('package', 4, null);

        $events = queue::flush($uid, true);
        $this->assertCount(1, $events);
        $this->assertSame('begin_checkout', $events[0]['event']);
        $this->assertEquals(['value' => 99.5, 'currency' => 'EGP', 'item_id' => 'subscription-3', 'item_name' => 'Plan'],
            $events[0]['data']);
        $this->assertSame([], queue::flush($uid, true), 'once');

        $start('package', 4, 'https://gateway.example/s');
        $this->assertSame([], queue::flush($uid, false));
        $this->assertSame([], queue::flush($uid, true), 'refused, then accepted');
    }
}
