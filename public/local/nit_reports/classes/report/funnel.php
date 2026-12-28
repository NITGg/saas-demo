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

namespace local_nit_reports\report;

use local_nit_reports\data;
use local_nit_reports\scope;

/**
 * Sales funnel: registered → enrolled → paid, one row per month of registration.
 *
 * The period picks the learners by the day they REGISTERED (a cohort); enrolling and paying
 * count whenever they happened since, so a recent month keeps growing. Each step is a number
 * of distinct learners and a part of the step before it:
 *  - registered: a confirmed student account (data::student_accounts_sql(): no deleted, guest,
 *    teacher, manager or admin account) that is not a test account (setting "testemails");
 *  - enrolled: of those, holds an enrolment in at least one course now, in any state (active,
 *    suspended or ended). An enrolment that was removed leaves no record and does not count;
 *  - paid: of those, has at least one purchase above zero that was not refunded: online
 *    (completed or partly refunded, wallet top-ups left out) or from wallet balance. A fully
 *    refunded purchase does not count, even when a fee was kept. Codes, cash and free access
 *    do not count: no payment by the learner is recorded.
 * Learners who paid (a package, for example) without an enrolment are outside the steps and
 * get their own card, so they are not lost.
 *
 * @package    local_nit_reports
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class funnel extends base {

    /** Default of the "testemails" setting: domains reserved for examples and tests. */
    public const TESTEMAILS = "example.com\nexample.org\nexample.net\n.invalid\n.test";

    /** @var array|null month (Y-m) => registered, enrolled, paid, paidonly */
    private $months = null;

    public static function key(): string {
        return 'funnel';
    }

    public static function level(): string {
        return scope::SITE;
    }

    public function filters(): array {
        return ['period'];
    }

    public function columns(): array {
        return [
            'month' => self::str('col_regmonth'),
            'registered' => self::str('funnel_registered'),
            'enrolled' => self::str('funnel_enrolled'),
            'enrolledpct' => self::str('col_enrolledpct'),
            'paid' => self::str('funnel_paid'),
            'paidpct' => self::str('col_paidpct'),
        ];
    }

    public function sortable(): array {
        return array_fill_keys(array_keys($this->columns()), true);
    }

    /**
     * Condition: the address is not one of the test accounts of the setting. An entry with
     * a name before the @ is one address; "example.com" is a domain; ".test" is an ending.
     *
     * @param string $column
     * @return array{0:string, 1:array}
     */
    private static function not_test_sql(string $column): array {
        global $DB;
        $setting = get_config('local_nit_reports', 'testemails');
        $entries = preg_split('/[\s,;]+/', $setting === false ? self::TESTEMAILS : $setting, -1, PREG_SPLIT_NO_EMPTY);
        $where = ['1 = 1'];
        $params = [];
        foreach (array_unique($entries) as $i => $entry) {
            $prefix = strpos($entry, '@') > 0 ? '' : ($entry[0] === '.' || $entry[0] === '@' ? '%' : '%@');
            $where[] = $DB->sql_like($column, ":tm$i", false, true, true);
            $params["tm$i"] = $prefix . $DB->sql_like_escape($entry);
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Condition: the user u holds a purchase that was paid and not refunded.
     *
     * @return array{0:string, 1:array}
     */
    private static function paid_sql(): array {
        global $DB;
        $dbman = $DB->get_manager();
        $any = ['1 = 0'];
        $params = [];
        if ($dbman->table_exists('local_payments_transactions')) {
            [$in, $params] = $DB->get_in_or_equal(sales::PAID, SQL_PARAMS_NAMED, 'fp');
            $any[] = "EXISTS (SELECT 1 FROM {local_payments_transactions} t
                               WHERE t.userid = u.id AND t.amount > 0 AND t.status $in
                                 AND (t.metadata IS NULL OR " . $DB->sql_like('t.metadata', ':ftopup', true, true, true) . "))";
            $params['ftopup'] = sales::TOPUP_LIKE;
        }
        if ($dbman->table_exists('nit_wallet_txn')) {
            // A refund request gives the price back less a fee; a package refund is an adjustment, whole or in part.
            $any[] = "EXISTS (SELECT 1 FROM {nit_wallet_txn} wt
                                JOIN {nit_wallet} w ON w.id = wt.walletid AND w.ownertype = 'student'
                               WHERE w.userid = u.id AND wt.kind = 'purchase' AND wt.amount_minor < 0
                                 AND NOT EXISTS (SELECT 1 FROM {nit_wallet_txn} r
                                                  WHERE r.walletid = wt.walletid AND r.purchaseid = wt.purchaseid
                                                    AND r.itemtype = wt.itemtype AND r.purchaseid > 0
                                                    AND (r.kind = 'refund'
                                                         OR (r.kind = 'adjustment' AND r.amount_minor >= -wt.amount_minor))))";
        }
        return ['(' . implode(' OR ', $any) . ')', $params];
    }

    /**
     * The steps per month of registration, oldest first.
     *
     * @return array month (Y-m, viewer's timezone) => ['registered', 'enrolled', 'paid', 'paidonly']
     */
    private function months(): array {
        global $DB;
        if ($this->months !== null) {
            return $this->months;
        }
        [$accounts, $params] = data::student_accounts_sql();
        [$nottest, $tparams] = self::not_test_sql('u.email');
        [$paid, $pparams] = self::paid_sql();
        [$period, $fparams] = $this->f->period_sql('u.timecreated');
        $rs = $DB->get_recordset_sql("SELECT u.id, u.timecreated, CASE WHEN $paid THEN 1 ELSE 0 END AS paid,
                    CASE WHEN EXISTS (SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                       WHERE ue.userid = u.id AND e.courseid <> " . SITEID . ") THEN 1 ELSE 0 END AS enrolled
               FROM {user} u
              WHERE $accounts AND $nottest AND $period
           ORDER BY u.timecreated, u.id", $pparams + $params + $tparams + $fparams);
        $this->months = [];
        foreach ($rs as $r) {
            $month = userdate((int) $r->timecreated, '%Y-%m', 99, false);
            $this->months[$month] = $this->months[$month] ?? ['registered' => 0, 'enrolled' => 0, 'paid' => 0, 'paidonly' => 0];
            $this->months[$month]['registered']++;
            $this->months[$month]['enrolled'] += (int) $r->enrolled;
            $this->months[$month]['paid'] += $r->enrolled && $r->paid ? 1 : 0;
            $this->months[$month]['paidonly'] += !$r->enrolled && $r->paid ? 1 : 0;
        }
        $rs->close();
        return $this->months;
    }

    /**
     * A step over the whole period.
     *
     * @param string $step
     * @return int
     */
    private function total(string $step): int {
        return array_sum(array_column($this->months(), $step));
    }

    public function summary(): array {
        $registered = $this->total('registered');
        $cards = [];
        foreach (['registered', 'enrolled', 'paid', 'paidonly'] as $step) {
            $n = $this->total($step);
            $share = in_array($step, ['enrolled', 'paid'], true) && $registered
                ? ' (' . self::pct(100 * $n / $registered) . ')' : '';
            $cards[] = ['id' => 'funnel_' . $step, 'label' => self::str('funnel_' . $step), 'value' => self::num($n) . $share];
        }
        return $cards;
    }

    public function chart(): ?\core\chart_base {
        if (!$this->total('registered')) {
            return null;
        }
        $steps = ['registered', 'enrolled', 'paid'];
        $chart = new \core\chart_bar();
        $chart->set_horizontal(true);
        $chart->set_title(self::str('report_funnel'));
        $chart->add_series(new \core\chart_series(self::str('card_students'), array_map(fn($s) => $this->total($s), $steps)));
        $chart->set_labels(array_map(fn($s) => self::str('funnel_' . $s), $steps));
        return $chart;
    }

    public function rows(int $page, int $perpage): array {
        $rows = [];
        foreach (array_reverse($this->months(), true) as $month => $m) {
            $rows[] = [
                'month' => $month,
                'registered' => self::num($m['registered']),
                'enrolled' => self::num($m['enrolled']),
                'enrolledpct' => self::pct(100 * $m['enrolled'] / $m['registered']),
                'paid' => self::num($m['paid']),
                'paidpct' => self::pct(100 * $m['paid'] / $m['registered']),
                '_sort' => ['registered' => $m['registered'], 'enrolled' => $m['enrolled'], 'paid' => $m['paid'],
                    'enrolledpct' => $m['enrolled'] / $m['registered'], 'paidpct' => $m['paid'] / $m['registered']],
            ];
        }
        return $this->finish($rows, $page, $perpage);
    }
}
