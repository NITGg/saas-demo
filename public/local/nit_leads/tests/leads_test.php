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

/**
 * Tests of the leads.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_nit_leads;

use local_nit_leads\event\course_not_purchased;

/**
 * Who is reported as interested without buying, and who must not be contacted.
 *
 * @covers \local_nit_leads\leads
 * @covers \local_nit_leads\event\course_not_purchased
 */
final class leads_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $learner;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_nit_leads');
        set_config('delay', DAYSECS, 'local_nit_leads');
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Arabic A1']);
        $this->learner = $this->getDataGenerator()->create_user();
    }

    /**
     * The learner opens the course page, some time ago.
     *
     * @param int $ago seconds
     */
    private function look(int $ago): void {
        global $DB;
        $this->setUser($this->learner);
        leads::viewed($this->course);
        $this->setUser(null);
        $DB->set_field(leads::TABLE, 'timeviewed', time() - $ago, ['userid' => $this->learner->id]);
    }

    /**
     * A payment of the learner.
     *
     * @param string $status
     * @param int $ago seconds
     */
    private function pay(string $status, int $ago): void {
        global $DB;
        $DB->insert_record('local_payments_transactions', (object) [
            'userid' => $this->learner->id, 'courseid' => $this->course->id, 'provider_id' => 1,
            'order_id' => random_string(20), 'idempotency_key' => random_string(20), 'amount' => 1500,
            'currency' => 'EGP', 'status' => $status, 'timecreated' => time() - $ago, 'timemodified' => time() - $ago,
        ]);
    }

    /**
     * Runs the search.
     *
     * @return course_not_purchased[]
     */
    private function report(): array {
        $sink = $this->redirectEvents();
        leads::process();
        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof course_not_purchased);
        $sink->close();
        return array_values($events);
    }

    public function test_reports_once_a_learner_who_looked_and_did_not_buy(): void {
        $this->look(2 * DAYSECS);
        $events = $this->report();
        $this->assertCount(1, $events);
        $this->assertEquals($this->learner->id, $events[0]->relateduserid);
        $this->assertEquals($this->course->id, $events[0]->courseid);
        $this->assertSame('viewed', $events[0]->other['stage']);
        $this->assertSame('Arabic A1', $events[0]->other['coursename']);

        $this->look(2 * DAYSECS);
        $this->assertCount(0, $this->report(), 'A second visit must not contact the learner again');
    }

    public function test_waits_before_reporting(): void {
        $this->look(HOURSECS);
        $this->assertCount(0, $this->report());
    }

    public function test_old_interest_is_left_alone(): void {
        $this->look(31 * DAYSECS);
        $this->assertCount(0, $this->report());
    }

    public function test_unpaid_checkout_is_reported_without_a_page_view(): void {
        $this->pay('expired', 2 * DAYSECS);
        $events = $this->report();
        $this->assertCount(1, $events);
        $this->assertSame('checkout', $events[0]->other['stage']);
    }

    public function test_recent_checkout_postpones_an_older_view(): void {
        $this->look(3 * DAYSECS);
        $this->pay('pending', HOURSECS);
        $this->assertCount(0, $this->report());
    }

    /**
     * Payment states of a learner who did buy.
     *
     * @return array
     */
    public static function bought_provider(): array {
        return [['completed'], ['refunded'], ['partially_refunded']];
    }

    /**
     * @dataProvider bought_provider
     * @param string $status
     */
    public function test_a_buyer_is_not_reported(string $status): void {
        $this->pay('failed', 3 * DAYSECS);
        $this->pay($status, 2 * DAYSECS);
        $this->assertCount(0, $this->report());
    }

    public function test_enrolled_after_looking_is_not_reported(): void {
        $this->look(2 * DAYSECS);
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->course->id);
        $this->assertCount(0, $this->report());
    }

    public function test_visitors_staff_and_enrolled_learners_are_not_leads(): void {
        global $DB;
        leads::viewed($this->course);
        $this->setGuestUser();
        leads::viewed($this->course);
        $this->setAdminUser();
        leads::viewed($this->course);
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->course->id);
        $this->setUser($this->learner);
        leads::viewed($this->course);
        $this->assertSame(0, $DB->count_records(leads::TABLE));
    }

    public function test_nothing_is_noted_or_reported_when_switched_off(): void {
        global $DB;
        $this->pay('failed', 2 * DAYSECS);
        set_config('enabled', 0, 'local_nit_leads');
        $this->setUser($this->learner);
        leads::viewed($this->course);
        $this->assertCount(0, $this->report());
        $this->assertSame(0, $DB->count_records(leads::TABLE));
    }

    public function test_suspended_or_opted_out_learners_are_not_contacted(): void {
        global $DB;
        $this->look(2 * DAYSECS);
        $DB->set_field('user', 'suspended', 1, ['id' => $this->learner->id]);
        $this->assertCount(0, $this->report());
        $DB->set_field('user', 'suspended', 0, ['id' => $this->learner->id]);
        set_user_preference(leads::PREF_STOP, 1, $this->learner->id);
        $this->assertCount(0, $this->report());
        unset_user_preference(leads::PREF_STOP, $this->learner->id);
        $this->assertCount(1, $this->report());
    }

    public function test_stop_link_only_works_for_its_own_learner(): void {
        $token = leads::stop_url($this->learner->id)->get_param('t');
        $this->assertSame((int) $this->learner->id, leads::user_of_token($token));
        $signature = explode('-', $token)[1];
        $this->assertSame(0, leads::user_of_token(($this->learner->id + 1) . '-' . $signature));
        $this->assertSame(0, leads::user_of_token((string) $this->learner->id));
        $this->assertSame(0, leads::user_of_token(''));
    }

    public function test_privacy_deletion_removes_only_that_learner(): void {
        global $DB;
        $this->look(DAYSECS);
        $first = $this->learner;
        $this->learner = $this->getDataGenerator()->create_user();
        $this->look(DAYSECS);
        $list = privacy\provider::get_contexts_for_userid($first->id);
        $this->assertCount(1, $list);
        privacy\provider::delete_data_for_user(new \core_privacy\local\request\approved_contextlist(
            $first, 'local_nit_leads', $list->get_contextids()));
        $this->assertEquals([$this->learner->id], $DB->get_fieldset_select(leads::TABLE, 'userid', '1 = 1'));
    }
}
