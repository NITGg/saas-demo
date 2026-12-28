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

use GuzzleHttp\Psr7\Response;
use local_nit_crm\external\event;
use local_nit_leads\leads;
use Psr\Http\Message\RequestInterface;

/**
 * Learners in HubSpot: events, and what time brings. HubSpot is a small fake that keeps deals; nothing leaves the site.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_crm\lifecycle
 * @covers     \local_nit_crm\access
 * @covers     \local_nit_crm\sync
 * @covers     \local_nit_crm\notifier
 * @covers     \local_nit_crm\external\event
 */
final class lifecycle_test extends \advanced_testcase {
    /** Stages in the fake HubSpot. "First" is where hubspot::stage() lands when it does not find a name. */
    private const STAGES = ['first' => 'Visitor', 'lead' => 'Lead (trial)', 'paid' => 'Customer (paid)',
        'active' => 'Active learner', 'atrisk' => 'At risk', 'expiring' => 'Expiring', 'churned' => 'Churned / Renewed',
        'lost' => 'Closed lost'];

    /** @var array[] deals in HubSpot: id => properties */
    private array $deals = [];

    /** @var array[] changes to contacts */
    private array $contacts = [];

    /** @var int[] deals HubSpot refuses to change */
    private array $broken = [];

    /** @var bool HubSpot adds the next deal, but its answer is lost */
    private bool $loseanswer = false;

    /** @var string[] stages in HubSpot */
    private array $stages = self::STAGES;

    /** @var \stdClass */
    private \stdClass $learner;

    /** @var \stdClass */
    private \stdClass $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('hubspotkey', 'test-key', 'local_nit_leads');
        set_config('enabled', 1, 'local_nit_crm');
        $this->learner = $this->getDataGenerator()->create_user(['firstname' => 'Ahmed', 'lastname' => 'Ali']);
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Arabic A1', 'enablecompletion' => 1]);
        ['mock' => $mock] = $this->get_mocked_http_client();
        // Each answer is worked out from the request, and puts the next one in the queue.
        $answer = function (RequestInterface $request) use (&$answer, $mock): Response {
            $mock->append($answer);
            return $this->hubspot($request);
        };
        $mock->append($answer);
    }

    /**
     * The fake HubSpot.
     *
     * @param RequestInterface $request
     * @return Response
     */
    private function hubspot(RequestInterface $request): Response {
        $json = static fn(array $body, int $status = 200): Response => new Response($status, [], json_encode($body));
        $path = $request->getUri()->getPath();
        $body = json_decode((string) $request->getBody(), true) ?? [];
        $id = (int) basename($path);
        switch ($request->getMethod() . ' ' . preg_replace('/\d+$/', '#', $path)) {
            case 'POST /crm/v3/objects/contacts/batch/upsert':
                $this->contacts[] = $body['inputs'][0]['properties'];
                return $json(['results' => [['id' => '501']]]);
            case 'PATCH /crm/v3/objects/contacts/#':
                $this->contacts[] = $body['properties'];
                return $json(['id' => $id]);
            case 'GET /crm/v3/pipelines/deals':
                return $json(['results' => [['id' => 'default', 'displayOrder' => 0]]]);
            case 'GET /crm/v3/pipelines/deals/default/stages':
                $order = 0;
                return $json(['results' => array_map(static function ($id, $label) use (&$order): array {
                    return ['id' => $id, 'label' => $label, 'displayOrder' => $order++];
                }, array_keys($this->stages), $this->stages)]);
            case 'POST /crm/v3/objects/deals':
                $id = 900 + count($this->deals);
                $this->deals[$id] = $body['properties'];
                if ($this->loseanswer) {
                    $this->loseanswer = false;
                    return $json(['message' => 'gateway timeout'], 504);
                }
                return $json(['id' => (string) $id], 201);
            case 'POST /crm/v3/objects/deals/search':
                $name = $body['filterGroups'][0]['filters'][0]['value'];
                $found = array_keys(array_filter($this->deals, static fn($deal) => ($deal['dealname'] ?? '') === $name));
                return $json(['results' => array_map(static fn($id) => ['id' => (string) $id], $found)]);
            case 'GET /crm/v3/objects/deals/#':
                return isset($this->deals[$id]) ? $json(['id' => $id, 'properties' => $this->deals[$id]])
                    : $json(['message' => 'not found'], 404);
            case 'PATCH /crm/v3/objects/deals/#':
                if (in_array($id, $this->broken)) {
                    return $json(['message' => 'broken'], 500);
                }
                $this->deals[$id] = $body['properties'] + $this->deals[$id];
                return $json(['id' => $id]);
        }
        return $json(['message' => 'unexpected ' . $request->getMethod() . ' ' . $path], 400);
    }

    /**
     * The learner paid.
     *
     * @param int $courseid
     * @param int $time
     * @param float $amount
     */
    private function pay(int $courseid, int $time, float $amount = 1500): void {
        global $DB;
        $DB->insert_record('local_payments_transactions', (object) [
            'userid' => $this->learner->id, 'courseid' => $courseid, 'provider_id' => 1,
            'order_id' => random_string(20), 'idempotency_key' => random_string(20), 'amount' => $amount,
            'currency' => 'EGP', 'status' => 'completed', 'timecreated' => $time, 'timemodified' => $time,
        ]);
    }

    /**
     * An event of the learner.
     *
     * @param string $event
     * @return array
     */
    private function tell(string $event): array {
        return event::execute($event, (int) $this->learner->id, $event === 'registered' ? 0 : (int) $this->course->id);
    }

    /**
     * A learner we already have a deal for.
     *
     * @param string $stage
     * @param int $dealid
     * @param array $user
     * @return \stdClass
     */
    private function known(string $stage, int $dealid = 900, array $user = []): \stdClass {
        global $DB;
        $learner = $this->getDataGenerator()->create_user($user);
        $this->deals[$dealid] = ['dealstage' => $stage];
        $DB->insert_record(lifecycle::TABLE, (object) ['userid' => $learner->id, 'contactid' => '501', 'dealid' => (string) $dealid,
            'stage' => $stage, 'timestage' => time() - 30 * DAYSECS]);
        return $learner;
    }

    /**
     * Enrols a learner, some days ago.
     *
     * @param \stdClass $user
     * @param int $ago days
     * @param int $timeend
     */
    private function enrol(\stdClass $user, int $ago, int $timeend = 0): void {
        global $DB;
        $start = time() - $ago * DAYSECS;
        $this->getDataGenerator()->enrol_user($user->id, $this->course->id, 'student', 'manual', $start, $timeend);
        $DB->set_field('user_enrolments', 'timecreated', $start, ['userid' => $user->id]);
    }

    /**
     * Sets the learner's last visit.
     *
     * @param \stdClass $user
     * @param int $time
     */
    private function visit(\stdClass $user, int $time): void {
        global $DB;
        $DB->set_field('user', 'lastaccess', $time, ['id' => $user->id]);
    }

    /**
     * Runs the task's work.
     *
     * @return array result and the names of the messages sent
     */
    private function sync(): array {
        $sink = $this->redirectMessages();
        $result = sync::run();
        $names = array_column($sink->get_messages(), 'eventtype');
        $sink->close();
        return [$result, $names];
    }

    public function test_registration_adds_one_contact_and_one_deal_however_often_it_comes(): void {
        $first = $this->tell('registered');
        $this->assertSame(['status' => 'done', 'stage' => 'lead', 'dealid' => '900'], $first);
        $this->assertSame($first, $this->tell('registered'));
        $this->assertCount(1, $this->deals);
        $this->assertSame('lead', $this->deals[900]['dealstage']);
        $this->assertCount(1, $this->contacts);
        $this->assertArrayNotHasKey('moodle_user_id', $this->contacts[0], 'Not sent unless the setting is on');
    }

    public function test_payment_moves_the_deal_with_the_amount(): void {
        $this->tell('registered');
        $this->assertSame('lead', $this->tell('enrolled')['stage'], 'Enrolled without a payment');
        $this->assertSame('lead', $this->deals[900]['dealstage']);

        $this->pay((int) $this->course->id, time());
        $this->assertSame('paid', $this->tell('enrolled')['stage']);
        $this->tell('paid');
        $this->assertSame('paid', $this->deals[900]['dealstage']);
        $this->assertSame('1500.00', $this->deals[900]['amount']);
        $this->assertCount(1, $this->deals);
    }

    public function test_late_events_do_not_move_the_deal_back(): void {
        $this->pay((int) $this->course->id, time() - HOURSECS);
        $this->assertSame('active', $this->tell('completed')['stage']);
        $this->assertSame('active', $this->tell('paid')['stage']);
        $this->assertSame('active', $this->tell('enrolled')['stage']);
        $this->assertSame('active', $this->tell('registered')['stage']);
        $this->assertSame('active', $this->deals[900]['dealstage']);
        $this->assertSame('1500.00', $this->deals[900]['amount']);
        $this->assertCount(1, $this->deals);
    }

    public function test_only_a_new_payment_brings_back_someone_who_left(): void {
        global $DB;
        $this->pay((int) $this->course->id, time() - 60 * DAYSECS);
        $this->tell('paid');
        $this->deals[900]['dealstage'] = 'churned';
        $DB->execute('UPDATE {' . lifecycle::TABLE . '} SET stage = ?, timestage = ?', ['churned', time() - DAYSECS]);

        $this->assertSame('churned', $this->tell('paid')['stage'], 'The old payment again');
        $this->pay((int) $this->course->id, time(), 500);
        $this->assertSame('paid', $this->tell('paid')['stage']);
        $this->assertSame('2000.00', $this->deals[900]['amount']);
    }

    public function test_a_deal_of_nit_leads_is_used_instead_of_a_second_one(): void {
        global $DB;
        $this->deals[77] = ['dealstage' => 'lead'];
        $DB->insert_record(leads::TABLE, (object) ['userid' => $this->learner->id, 'courseid' => $this->course->id,
            'hubspotdeal' => '77']);
        $this->pay((int) $this->course->id, time());
        $this->assertSame('77', $this->tell('paid')['dealid']);
        $this->assertSame([77], array_keys($this->deals));
        $this->assertSame('paid', $this->deals[77]['dealstage']);
    }

    public function test_a_later_deal_of_nit_leads_for_a_course_bought_is_moved_too(): void {
        global $DB;
        $this->tell('registered');
        $this->deals[77] = ['dealstage' => 'lead'];
        $DB->insert_record(leads::TABLE, (object) ['userid' => $this->learner->id, 'courseid' => $this->course->id,
            'hubspotdeal' => '77']);
        $this->pay((int) $this->course->id, time());
        $this->assertSame('900', $this->tell('paid')['dealid']);
        $this->assertSame('paid', $this->deals[77]['dealstage']);
        $this->assertArrayNotHasKey('amount', $this->deals[77], 'The sale is counted once');
    }

    public function test_a_deal_whose_answer_was_lost_is_found_again(): void {
        $this->loseanswer = true;
        try {
            $this->tell('registered');
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('504', $e->getMessage());
        }
        $this->assertSame('900', $this->tell('registered')['dealid']);
        $this->assertCount(1, $this->deals);
        $this->assertCount(1, $this->contacts);
    }

    public function test_a_deal_the_sales_team_took_over_or_deleted_is_left_alone(): void {
        $this->tell('registered');
        $this->pay((int) $this->course->id, time());
        $this->deals[900]['dealstage'] = 'lost';
        $before = $this->deals;
        $this->tell('paid');
        $this->assertSame($before, $this->deals);

        $this->deals = [];
        $this->tell('completed');
        $this->assertSame([], $this->deals, 'No new deal in place of one that was deleted');
    }

    public function test_a_missing_stage_is_an_error_not_a_move_to_the_first_stage(): void {
        unset($this->stages['active']);
        $this->tell('registered');
        try {
            $this->tell('completed');
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertSame('nostage', $e->errorcode);
        }
        $this->assertSame('lead', $this->deals[900]['dealstage']);
    }

    public function test_custom_properties_are_sent_when_they_exist(): void {
        set_config('customproperties', 1, 'local_nit_crm');
        $this->tell('completed');
        $this->assertEquals($this->learner->id, $this->contacts[0]['moodle_user_id']);
        $this->assertSame('A1', $this->contacts[1]['arabic_level']);
    }

    public function test_staff_guests_and_closed_accounts_are_skipped(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);
        foreach ([$teacher->id, $suspended->id, guest_user()->id, get_admin()->id] as $userid) {
            $this->assertSame('skipped', event::execute('enrolled', (int) $userid, (int) $this->course->id)['status']);
        }
        $this->assertSame([], $this->deals);
        $this->assertSame([], $this->contacts);
    }

    public function test_an_unknown_event_is_refused(): void {
        $this->expectException(\invalid_parameter_exception::class);
        $this->tell('left');
    }

    public function test_only_an_admin_may_call_it(): void {
        $this->setUser($this->learner);
        $this->expectException(\required_capability_exception::class);
        $this->tell('registered');
    }

    public function test_an_absence_is_followed_up_once_and_the_return_is_noticed(): void {
        $page = $this->getDataGenerator()->create_module('page',
            ['course' => $this->course->id, 'name' => 'Lesson 1', 'completion' => COMPLETION_TRACKING_MANUAL]);
        $learner = $this->known('paid');
        $this->enrol($learner, 20);
        $this->visit($learner, time() - 5 * DAYSECS);

        $sink = $this->redirectMessages();
        sync::run();
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertEquals($learner->id, $messages[0]->useridto);
        $this->assertStringContainsString('Lesson 1', $messages[0]->subject);
        $this->assertStringContainsString('/mod/page/view.php?id=' . $page->cmid, $messages[0]->fullmessage);
        $this->assertSame('atrisk', $this->deals[900]['dealstage']);

        [$result, $names] = $this->sync();
        $this->assertSame([], $names, 'Once per absence');
        $this->assertSame(0, $result['moved']);

        $this->visit($learner, time());
        $this->assertSame([], $this->sync()[1]);
        $this->assertSame('active', $this->deals[900]['dealstage']);

        $this->visit($learner, time() - 4 * DAYSECS);
        $this->assertSame(['comeback'], $this->sync()[1], 'A new absence');
        $this->assertSame('atrisk', $this->deals[900]['dealstage']);
    }

    public function test_nobody_is_bothered_too_early_or_after_finishing(): void {
        global $DB;
        $new = $this->known('lead', 900);
        $this->enrol($new, 1);
        $finished = $this->known('active', 901);
        $this->enrol($finished, 20);
        $DB->delete_records('course_completions', ['userid' => $finished->id]);
        $DB->insert_record('course_completions', (object) ['userid' => $finished->id, 'course' => $this->course->id,
            'timecompleted' => time() - 10 * DAYSECS]);
        $notenrolled = $this->known('lead', 902);
        $this->visit($notenrolled, time() - 20 * DAYSECS);

        [$result, $names] = $this->sync();
        $this->assertSame([], $names);
        $this->assertSame(['checked' => 3, 'moved' => 0, 'errors' => []], $result);
    }

    public function test_one_failure_stops_nobody_and_is_tried_again_without_a_second_message(): void {
        foreach ([900, 901] as $dealid) {
            $learner = $this->known('paid', $dealid);
            $this->enrol($learner, 20);
            $this->visit($learner, time() - 5 * DAYSECS);
        }
        $this->broken = [900];
        [$result, $names] = $this->sync();
        $this->assertSame(['comeback', 'comeback'], $names);
        $this->assertSame(1, $result['moved']);
        $this->assertCount(1, $result['errors']);
        $this->assertSame('paid', $this->deals[900]['dealstage']);
        $this->assertSame('atrisk', $this->deals[901]['dealstage']);

        $this->broken = [];
        [$result, $names] = $this->sync();
        $this->assertSame([], $names);
        $this->assertSame(1, $result['moved']);
        $this->assertSame('atrisk', $this->deals[900]['dealstage']);
    }

    public function test_the_end_of_an_enrolment_is_announced_once_then_the_learner_has_left(): void {
        global $DB;
        $learner = $this->known('paid');
        $this->enrol($learner, 20, time() + 2 * DAYSECS);
        $this->visit($learner, time());
        $this->assertSame(['ending'], $this->sync()[1]);
        $this->assertSame('expiring', $this->deals[900]['dealstage']);
        $this->assertSame([], $this->sync()[1]);

        $DB->set_field('user_enrolments', 'timeend', time() - 10, ['userid' => $learner->id]);
        $this->assertSame([], $this->sync()[1]);
        $this->assertSame('churned', $this->deals[900]['dealstage']);
        $this->assertSame(0, $this->sync()[0]['moved']);

        $DB->set_field('user_enrolments', 'timeend', time() + 60 * DAYSECS, ['userid' => $learner->id]);
        $this->sync();
        $this->assertSame('active', $this->deals[900]['dealstage'], 'Extended');
    }

    public function test_a_subscription_is_not_announced_twice(): void {
        global $DB;
        $learner = $this->known('paid');
        $end = time() + 2 * DAYSECS;
        $DB->insert_record('nit_sub_purchase', (object) ['subscriptionid' => 1, 'userid' => $learner->id, 'status' => 'active',
            'timeactivated' => time() - DAYSECS, 'expires_at' => $end, 'timecreated' => time() - DAYSECS]);
        $this->enrol($learner, 1, $end);
        $this->visit($learner, time());
        $this->assertSame([], $this->sync()[1], 'local_nit_subscriptions sends its own');
        $this->assertSame('expiring', $this->deals[900]['dealstage']);
    }

    public function test_a_subscription_is_announced_here_when_its_own_reminders_are_off(): void {
        global $DB;
        set_config('reminder_enabled', 0, 'local_nit_subscriptions');
        set_config('reminder_days', '7,1', 'local_nit_subscriptions');
        $learner = $this->known('paid');
        $DB->insert_record('nit_sub_purchase', (object) ['subscriptionid' => 1, 'userid' => $learner->id, 'status' => 'active',
            'timeactivated' => time() - DAYSECS, 'expires_at' => time() + 2 * DAYSECS, 'timecreated' => time() - DAYSECS]);
        $this->visit($learner, time());
        $this->assertSame(['ending'], $this->sync()[1]);
    }

    public function test_a_free_course_does_not_hide_a_subscription_that_ended(): void {
        global $DB;
        $learner = $this->known('expiring');
        $this->enrol($learner, 20);
        $this->visit($learner, time());
        $DB->insert_record('nit_sub_purchase', (object) ['subscriptionid' => 1, 'userid' => $learner->id, 'status' => 'active',
            'timeactivated' => time() - 10 * DAYSECS, 'expires_at' => time() - HOURSECS, 'timecreated' => time() - 10 * DAYSECS]);
        $this->sync();
        $this->assertSame('churned', $this->deals[900]['dealstage']);
    }

    public function test_nothing_runs_until_it_is_switched_on(): void {
        set_config('enabled', 0, 'local_nit_crm');
        $learner = $this->known('paid');
        $this->enrol($learner, 20);
        [$result, $names] = $this->sync();
        $this->assertSame(0, $result['checked']);
        $this->assertSame([], $names);
    }
}
