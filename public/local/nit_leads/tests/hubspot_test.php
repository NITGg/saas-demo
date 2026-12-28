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

namespace local_nit_leads;

use GuzzleHttp\Psr7\Response;
use local_nit_leads\external\send_to_hubspot;

/**
 * Leads sent to HubSpot (its answers are faked; nothing leaves the site).
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_leads\hubspot
 * @covers     \local_nit_leads\external\send_to_hubspot
 */
final class hubspot_test extends \advanced_testcase {
    /** @var array requests made */
    private array $requests = [];

    /** @var int */
    private int $leadid;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('hubspotkey', 'test-key', 'local_nit_leads');
        $user = $this->getDataGenerator()->create_user(
            ['firstname' => 'Ahmed', 'lastname' => 'Ali', 'email' => 'ahmed@example.com']
        );
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Arabic A1']);
        $this->leadid = $DB->insert_record(leads::TABLE, (object) ['userid' => $user->id, 'courseid' => $course->id,
            'timeviewed' => time()]);
    }

    /**
     * What HubSpot will answer, in order.
     *
     * @param Response ...$answers
     */
    private function answers(Response ...$answers): void {
        ['mock' => $mock] = $this->get_mocked_http_client($this->requests);
        $mock->append(...$answers);
    }

    /**
     * An answer.
     *
     * @param int $status
     * @param array $body
     * @return Response
     */
    private static function answer(int $status, array $body): Response {
        return new Response($status, [], json_encode($body));
    }

    /**
     * The answers of a send that works. The first pipeline and stage are not the first in the list.
     *
     * @param string $second name of the second stage
     * @return Response[]
     */
    private static function good(string $second = 'Lead (trial)'): array {
        return [
            self::answer(200, ['results' => [['id' => '501']]]),
            self::answer(200, ['results' => [['id' => 'other', 'displayOrder' => 1], ['id' => 'default', 'displayOrder' => 0]]]),
            self::answer(200, ['results' => [['id' => 'second', 'label' => $second, 'displayOrder' => 5],
                ['id' => 'first', 'label' => 'Visitor', 'displayOrder' => 0]]]),
            self::answer(201, ['id' => '900']),
        ];
    }

    /**
     * Body of a request made.
     *
     * @param int $i
     * @return array
     */
    private function body(int $i): array {
        return json_decode((string) $this->requests[$i]['request']->getBody(), true);
    }

    public function test_the_learner_becomes_a_contact_with_a_deal_in_the_lead_stage(): void {
        global $DB;
        $this->answers(...self::good());
        $this->assertSame(['dealid' => '900'], send_to_hubspot::execute($this->leadid));

        $this->assertSame('Bearer test-key', $this->requests[0]['request']->getHeaderLine('Authorization'));
        $this->assertSame('ahmed@example.com', $this->body(0)['inputs'][0]['id']);
        $this->assertSame(['email' => 'ahmed@example.com', 'firstname' => 'Ahmed', 'lastname' => 'Ali'],
            $this->body(0)['inputs'][0]['properties']);
        $this->assertStringContainsString('/pipelines/deals/default/stages', (string) $this->requests[2]['request']->getUri());
        $deal = $this->body(3);
        $this->assertSame('Ahmed Ali - Arabic A1', $deal['properties']['dealname']);
        $this->assertSame('default', $deal['properties']['pipeline']);
        $this->assertSame('second', $deal['properties']['dealstage']);
        $this->assertSame('501', $deal['associations'][0]['to']['id']);
        $this->assertSame('900', $DB->get_field(leads::TABLE, 'hubspotdeal', ['id' => $this->leadid]));
    }

    public function test_the_source_tells_how_far_the_learner_got(): void {
        global $DB;
        set_config('hubspotsource', 'moodle_source', 'local_nit_leads');
        $this->answers(...self::good(), ...self::good());
        send_to_hubspot::execute($this->leadid);
        $this->assertSame('Moodle - viewed', $this->body(3)['properties']['moodle_source']);
        $this->assertSame('Ahmed Ali - Arabic A1', $this->body(3)['properties']['dealname']);

        $DB->update_record(leads::TABLE, (object) ['id' => $this->leadid, 'timecheckout' => time(), 'hubspotdeal' => null]);
        send_to_hubspot::execute($this->leadid);
        $this->assertSame('Moodle - checkout', $this->body(7)['properties']['moodle_source']);
    }

    public function test_no_source_is_sent_until_its_property_is_named(): void {
        $this->answers(...self::good());
        send_to_hubspot::execute($this->leadid);
        $this->assertSame(['dealname', 'pipeline', 'dealstage', 'description'], array_keys($this->body(3)['properties']));
    }

    public function test_without_a_lead_stage_the_first_one_is_used(): void {
        $this->answers(...self::good('Something else'));
        send_to_hubspot::execute($this->leadid);
        $this->assertSame('first', $this->body(3)['properties']['dealstage']);
    }

    public function test_sending_again_makes_no_second_deal(): void {
        $this->answers(...self::good());
        send_to_hubspot::execute($this->leadid);
        $this->assertSame(['dealid' => '900'], send_to_hubspot::execute($this->leadid));
        $this->assertCount(4, $this->requests);
    }

    public function test_a_refusal_is_an_error_and_can_be_tried_again(): void {
        global $DB;
        $this->answers(self::answer(403, ['message' => 'missing scopes']), ...self::good());
        try {
            send_to_hubspot::execute($this->leadid);
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('403', $e->getMessage());
            $this->assertStringContainsString('missing scopes', $e->getMessage());
            $this->assertStringNotContainsString('test-key', $e->getMessage() . $e->debuginfo);
        }
        $this->assertNull($DB->get_field(leads::TABLE, 'hubspotdeal', ['id' => $this->leadid]));
        $this->assertSame(['dealid' => '900'], send_to_hubspot::execute($this->leadid));
    }

    public function test_nothing_is_sent_without_a_key(): void {
        unset_config('hubspotkey', 'local_nit_leads');
        $this->answers();
        try {
            send_to_hubspot::execute($this->leadid);
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertSame('hubspot_nokey', $e->errorcode);
        }
        $this->assertCount(0, $this->requests);
    }

    public function test_only_an_admin_can_send(): void {
        $this->answers();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        send_to_hubspot::execute($this->leadid);
    }
}
