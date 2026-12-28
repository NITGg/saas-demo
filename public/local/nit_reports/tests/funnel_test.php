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

use local_nit_finance\local\wallets;

/**
 * The sales funnel: who counts in each step.
 *
 * @package    local_nit_reports
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_reports\report\funnel
 */
final class funnel_test extends \advanced_testcase {

    /** @var \stdClass */
    private $course;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        if (!$DB->get_manager()->table_exists('nit_wallet_txn') || !$DB->get_manager()->table_exists('local_payments_transactions')) {
            $this->markTestSkipped('local_nit_finance / local_payments are not installed.');
        }
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
    }

    protected function tearDown(): void {
        $_GET = [];
        parent::tearDown();
    }

    /**
     * A learner with a real-looking address (the generator's are @example.com, a test domain).
     *
     * @param string $name
     * @param bool $enrol enrol them in the course
     * @return int
     */
    private function learner(string $name, bool $enrol): int {
        $id = (int) $this->getDataGenerator()->create_user(['email' => $name . '@learners.eg'])->id;
        if ($enrol) {
            $this->getDataGenerator()->enrol_user($id, $this->course->id, 'student');
        }
        return $id;
    }

    /**
     * A gateway payment.
     *
     * @param int $userid
     * @param string $status
     * @param string $itemtype
     */
    private function payment(int $userid, string $status = 'completed', string $itemtype = 'course'): void {
        global $DB;
        static $n = 0;
        $n++;
        $DB->insert_record('local_payments_transactions', (object) [
            'userid' => $userid, 'courseid' => $itemtype === 'course' ? $this->course->id : 0, 'provider_id' => 0,
            'order_id' => 'F' . $n, 'idempotency_key' => 'fk' . $n, 'amount' => 100, 'currency' => 'EGP',
            'status' => $status, 'country' => 'EG', 'metadata' => json_encode(['item_type' => $itemtype]),
            'expires_at' => 0, 'timecreated' => time(), 'timemodified' => time()]);
    }

    /**
     * The funnel's cards.
     *
     * @param array $get request parameters
     * @return array<string, int> step => learners
     */
    private function steps(array $get = []): array {
        $_GET = $get;
        $cards = (new report\funnel(filters::from_request(), scope::for_user()))->summary();
        $out = [];
        foreach ($cards as $card) {
            $out[substr($card['id'], strlen('funnel_'))] = (int) $card['value'];
        }
        return $out;
    }

    public function test_each_learner_counts_once_in_the_steps_they_reached(): void {
        $this->learner('registered', false);
        $this->learner('enrolled', true);
        // Paid twice, in two courses: one learner.
        $buyer = $this->learner('buyer', true);
        $this->getDataGenerator()->enrol_user($buyer, $this->getDataGenerator()->create_course()->id, 'student');
        $this->payment($buyer);
        $this->payment($buyer);
        // Money that is not a purchase: refunded, failed, a wallet top-up.
        $refunded = $this->learner('refunded', true);
        $this->payment($refunded, 'refunded');
        $this->payment($refunded, 'failed');
        $this->payment($this->learner('topup', true), 'completed', 'wallet_topup');
        // Paid for a package, no course.
        $this->payment($this->learner('package', false), 'completed', 'package');

        // From the wallet: one kept the course, one had it refunded less a fee.
        $ref = ['itemtype' => 'course', 'itemid' => (int) $this->course->id, 'purchaseid' => 1];
        $wallet = $this->learner('wallet', true);
        wallets::move(wallets::STUDENT, $wallet, 10000, wallets::KIND_TOPUP);
        wallets::move(wallets::STUDENT, $wallet, -10000, wallets::KIND_PURCHASE, $ref);
        $walletback = $this->learner('walletback', true);
        $ref['purchaseid'] = 2;
        wallets::move(wallets::STUDENT, $walletback, 10000, wallets::KIND_TOPUP);
        wallets::move(wallets::STUDENT, $walletback, -10000, wallets::KIND_PURCHASE, $ref);
        wallets::move(wallets::STUDENT, $walletback, 9000, wallets::KIND_REFUND, $ref);

        $this->assertSame(['registered' => 8, 'enrolled' => 6, 'paid' => 2, 'paidonly' => 1], $this->steps());
    }

    public function test_staff_deleted_unconfirmed_and_test_accounts_are_left_out(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $this->payment($this->learner('real', true));

        $this->payment((int) $gen->create_and_enrol($this->course, 'student', ['email' => 'demo@example.com'])->id);
        $gen->create_and_enrol($this->course, 'editingteacher', ['email' => 'teacher@learners.eg']);
        $deleted = $this->learner('deleted', true);
        $this->payment($deleted);
        delete_user($DB->get_record('user', ['id' => $deleted]));
        $DB->set_field('user', 'confirmed', 0, ['id' => $this->learner('unconfirmed', false)]);
        $this->assertSame(['registered' => 1, 'enrolled' => 1, 'paid' => 1, 'paidonly' => 0], $this->steps());

        // One address and an ending can be listed too; a part of a domain name is not a match.
        $this->learner('tester', false);
        set_config('testemails', "tester@learners.eg\n.com, arners.eg", 'local_nit_reports');
        $this->assertSame(1, $this->steps()['registered']);
        // With nothing listed they all count.
        set_config('testemails', '', 'local_nit_reports');
        $this->assertSame(3, $this->steps()['registered']);
    }

    public function test_the_period_is_the_registration_date(): void {
        global $DB;
        $old = $this->learner('january', true);
        $DB->set_field('user', 'timecreated', make_timestamp(2026, 1, 15), ['id' => $old]);
        $this->payment($old); // Paid today.
        $this->learner('today', true);

        $january = ['from' => '2026-01-01', 'to' => '2026-01-31'];
        $this->assertSame(['registered' => 1, 'enrolled' => 1, 'paid' => 1, 'paidonly' => 0], $this->steps($january));
        $rows = (new report\funnel(filters::from_request(), scope::for_user()))->rows(0, 0)['rows'];
        $this->assertSame(['2026-01'], array_column($rows, 'month'));
        $this->assertSame(0, $this->steps(['from' => '2026-01-16', 'to' => '2026-01-31'])['registered']);
    }

    public function test_only_site_wide_viewers_open_it(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertArrayHasKey('funnel', registry::for_scope(scope::for_user()));
        $this->assertArrayNotHasKey('funnel', registry::for_scope(scope::for_user((int) $teacher->id)));
    }
}
