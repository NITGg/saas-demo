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

namespace block_nit_status;

/**
 * The status block counts the right people and never claims a check nobody made.
 *
 * @package    block_nit_status
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_nit_status\status::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_nit_status::class)]
final class status_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    public function test_numbers_count_active_learners_not_staff_or_ended_enrolments(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        [$one, $two] = [$gen->create_course(), $gen->create_course()];
        $learner = $gen->create_and_enrol($one);
        $gen->enrol_user($learner->id, $two->id, 'student');
        $gen->create_and_enrol($one, 'editingteacher');
        $suspended = $gen->create_user();
        $gen->enrol_user($suspended->id, $one->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $ended = $gen->create_user();
        $gen->enrol_user($ended->id, $one->id, 'student', 'manual', 0, time() - DAYSECS);
        $DB->insert_record('course_completions', (object) ['userid' => $learner->id, 'course' => $one->id,
            'timecompleted' => time() - DAYSECS]);
        $DB->insert_record('course_completions', (object) ['userid' => $learner->id, 'course' => $two->id,
            'timecompleted' => time() - 40 * DAYSECS]);
        $this->assertSame(['learners' => 1, 'enrolments' => 2, 'completions' => 1], status::numbers());
    }

    public function test_revenue_adds_completed_payments_only_per_currency(): void {
        global $DB;
        foreach ([['EGP', 100, 'completed'], ['EGP', 50.5, 'completed'], ['GBP', 20, 'completed'], ['EGP', 999, 'failed'],
            ['EGP', 999, 'refunded']] as $i => [$currency, $amount, $state]) {
            $DB->insert_record('local_payments_transactions', (object) ['userid' => 2, 'courseid' => 2, 'provider_id' => 1,
                'order_id' => "O{$i}", 'idempotency_key' => "K{$i}", 'amount' => $amount, 'currency' => $currency,
                'status' => $state, 'timecreated' => time(), 'timemodified' => time()]);
        }
        $this->assertEquals(['EGP' => 150.5, 'GBP' => 20.0], status::revenue());
    }

    public function test_no_state_is_claimed_without_a_check(): void {
        set_config('cpapiuser', '', 'filter_poodll');
        set_config('cpapisecret', '', 'filter_poodll');
        $this->assertSame(status::NOTSETUP, status::integrations()['poodll']['state']);

        set_config('cpapiuser', 'someone', 'filter_poodll');
        set_config('cpapisecret', 'secret', 'filter_poodll');
        $this->assertSame(status::UNCHECKED, status::integrations()['poodll']['state'], 'keys alone prove nothing');
        status::record('poodll', true);
        $this->assertSame(status::OK, status::integrations()['poodll']['state']);
        status::record('poodll', false);
        $this->assertSame(status::ERROR, status::integrations()['poodll']['state']);

        if (!\core_component::get_component_directory('mod_zoom')) {
            $this->assertSame(status::MISSING, status::integrations()['zoom']['state']);
        }
        set_config('site_key', 'k', 'local_mc_plugin');
        set_config('site_secret', 's', 'local_mc_plugin');
        status::record('moodleconnect', true);
        $this->assertSame(status::REACHABLE, status::integrations()['moodleconnect']['state'], 'its keys were not tested');
    }

    public function test_cron_state_follows_the_last_run(): void {
        unset_config('lastcronstart', 'tool_task');
        $this->assertSame(status::ERROR, status::integrations()['cron']['state']);
        set_config('lastcronstart', time() - 5, 'tool_task');
        set_config('lastcroninterval', 60, 'tool_task');
        $this->assertSame(status::OK, status::integrations()['cron']['state']);
        set_config('lastcronstart', time() - 2 * DAYSECS, 'tool_task');
        $this->assertSame(status::ERROR, status::integrations()['cron']['state']);
    }

    public function test_only_those_allowed_see_anything(): void {
        $block = block_instance('nit_status');
        $this->setUser($this->getDataGenerator()->create_user(['firstname' => 'Newest']));
        $this->assertSame('', $block->get_content()->text);
        $this->setAdminUser();
        $this->assertStringContainsString('Newest', block_instance('nit_status')->get_content()->text);
    }

    public function test_the_kashier_mode_follows_its_setting(): void {
        $this->resetAfterTest();
        if (!class_exists('\paymentprovider_kashier\gateway')) {
            $this->markTestSkipped('Kashier is not installed.');
        }
        set_config('payment_mode', 'test', 'paymentprovider_kashier');
        $this->assertTrue(status::test_mode());
        set_config('payment_mode', 'live', 'paymentprovider_kashier');
        $this->assertFalse(status::test_mode());
    }
}
