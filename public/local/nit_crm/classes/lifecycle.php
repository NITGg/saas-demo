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

use local_nit_leads\hubspot;
use local_nit_leads\leads;
use local_payments\status_machine;

/**
 * Where each learner is in the sales pipeline, kept the same in HubSpot.
 *
 * One deal per learner, not per course: the stages (Active learner, At risk, Expiring, Churned) describe the person,
 * and Moodle knows site access per person, not per course. "Registered" also comes before any course is known. A deal
 * that local_nit_leads already made for the learner (for this course first, else the latest) is taken over instead of
 * making another. local_nit_leads can still add a deal of its own later, when the learner looks at one more course and
 * does not buy; if they buy it after all, that deal is moved to "Customer (paid)" too, so nobody calls a buyer.
 *
 * Before a deal is moved its present stage is read from HubSpot. A deal that someone moved out of our stages, or
 * deleted, is theirs and is left alone. Only deals whose id we keep are ever changed.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lifecycle {
    /** Our table: one row per learner. */
    public const TABLE = 'local_nit_crm';

    /** Registered, has not paid. */
    public const LEAD = 'lead';
    /** Paid. */
    public const PAID = 'paid';
    /** Finished a course, or came back. */
    public const ACTIVE = 'active';
    /** Stays away. */
    public const ATRISK = 'atrisk';
    /** Access ends soon. */
    public const EXPIRING = 'expiring';
    /** Access ended. */
    public const CHURNED = 'churned';

    /** Stage => its name in HubSpot. */
    public const LABELS = [
        self::LEAD => hubspot::STAGE_LEAD,
        self::PAID => 'Customer (paid)',
        self::ACTIVE => 'Active learner',
        self::ATRISK => 'At risk',
        self::EXPIRING => 'Expiring',
        self::CHURNED => 'Churned / Renewed',
    ];

    /** @var string[]|null stage => id in HubSpot, once read */
    private ?array $stageids = null;

    /**
     * Something happened to a learner. The same event may come again, late, or before an earlier one.
     *
     * @param string $event registered, enrolled, paid or completed
     * @param \stdClass $user
     * @param \stdClass|null $course
     * @return \stdClass the learner's row
     */
    public function event(string $event, \stdClass $user, ?\stdClass $course): \stdClass {
        return $this->locked((int) $user->id, function () use ($event, $user, $course): \stdClass {
            $row = $this->ensure_deal($user, (int) ($course->id ?? 0));
            if ($event === 'completed') {
                $level = self::level($course);
                $this->update_contact($row, $level === null ? [] : ['arabic_level' => $level]);
                $this->move($row, self::ACTIVE, [self::LEAD, self::PAID]);
            } else if ($event === 'paid' || $event === 'enrolled') {
                $payment = self::payment((int) $user->id, (int) $course->id);
                if ($payment || $event === 'paid') {
                    $this->paid($row, $course, $payment);
                }
            }
            return $row;
        });
    }

    /**
     * Moves a learner's deal because of time, not an event.
     *
     * @param int $userid
     * @param string $to stage
     * @param array $properties custom properties of the contact
     */
    public function transition(int $userid, string $to, array $properties = []): void {
        $this->locked($userid, function () use ($userid, $to, $properties): void {
            global $DB;
            $row = $DB->get_record(self::TABLE, ['userid' => $userid], '*', MUST_EXIST);
            // The contact first: the stage is what tells the next run that all is done.
            $this->update_contact($row, $properties);
            $this->move($row, $to, array_keys(self::LABELS));
        });
    }

    /**
     * Runs something while no other process works on the same learner.
     *
     * @param int $userid
     * @param callable $work
     * @return mixed what it returns
     */
    private function locked(int $userid, callable $work): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('local_nit_crm')->get_lock('user' . $userid, 30);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /**
     * The learner's row, with a contact and a deal in HubSpot.
     *
     * @param \stdClass $user
     * @param int $courseid course the event is about, 0 for none
     * @return \stdClass
     */
    private function ensure_deal(\stdClass $user, int $courseid): \stdClass {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['userid' => $user->id]);
        if (!$row) {
            $id = $DB->insert_record(self::TABLE, (object) ['userid' => $user->id, 'stage' => self::LEAD,
                'timestage' => time(), 'timecreated' => time()]);
            $row = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        }
        if (!$row->contactid) {
            $row->contactid = hubspot::contact($user,
                get_config('local_nit_crm', 'customproperties') ? ['moodle_user_id' => (int) $user->id] : []);
            $DB->update_record(self::TABLE, $row);
        }
        if (!$row->dealid) {
            $row->dealid = $this->unfinished_deal($row) ?? self::lead_deal((int) $user->id, $courseid)
                ?? $this->new_deal($row, $user);
            $DB->update_record(self::TABLE, $row);
        }
        return $row;
    }

    /**
     * Adds a deal in the lead stage.
     *
     * @param \stdClass $row
     * @param \stdClass $user
     * @return string id
     */
    private function new_deal(\stdClass $row, \stdClass $user): string {
        global $DB;
        // Saved before it is sent, so that a try whose answer got lost can be found again. The id makes it unique.
        $row->dealname = shorten_text(fullname($user), 200) . ' · Moodle #' . $user->id;
        $DB->update_record(self::TABLE, $row);
        return hubspot::create_deal($row->contactid, $row->dealname, self::LABELS[self::LEAD],
            (new \moodle_url('/user/profile.php', ['id' => $user->id]))->out(false));
    }

    /**
     * The deal of an earlier try that HubSpot did make, although its answer never came.
     *
     * @param \stdClass $row
     * @return string|null id
     */
    private function unfinished_deal(\stdClass $row): ?string {
        if (!$row->dealname) {
            return null;
        }
        $found = hubspot::call('POST', '/crm/v3/objects/deals/search', ['limit' => 1, 'filterGroups' => [['filters' => [
            ['propertyName' => 'dealname', 'operator' => 'EQ', 'value' => $row->dealname],
        ]]]]);
        return isset($found['results'][0]['id']) ? (string) $found['results'][0]['id'] : null;
    }

    /**
     * A deal local_nit_leads made for the learner: the one for this course, else the latest.
     *
     * @param int $userid
     * @param int $courseid
     * @param bool $any whether another course's deal will do
     * @return string|null id
     */
    private static function lead_deal(int $userid, int $courseid, bool $any = true): ?string {
        global $DB;
        $deals = $DB->get_records_select_menu(leads::TABLE, 'userid = :userid AND hubspotdeal IS NOT NULL',
            ['userid' => $userid], 'id DESC', 'courseid, hubspotdeal');
        return $deals[$courseid] ?? ($any && $deals ? reset($deals) : null);
    }

    /**
     * The learner paid for a course.
     *
     * @param \stdClass $row
     * @param \stdClass $course
     * @param \stdClass|null $payment the latest one for this course, when there is one in local_payments
     */
    private function paid(\stdClass $row, \stdClass $course, ?\stdClass $payment): void {
        $from = [self::LEAD];
        // Someone whose access ran out, or was about to, and who has paid since then: a renewal. An old payment is not.
        if ($payment && $payment->timemodified > $row->timestage) {
            array_push($from, self::EXPIRING, self::CHURNED);
        }
        $this->move($row, self::PAID, $from,
            $payment ? ['amount' => self::total((int) $row->userid, $payment->currency)] : []);

        $other = self::lead_deal((int) $row->userid, (int) $course->id, false);
        if ($other !== null && $other !== $row->dealid) {
            $this->push($other, self::PAID, [self::LEAD]);
        }
    }

    /**
     * Moves the learner's deal and notes the stage it is in now.
     *
     * @param \stdClass $row
     * @param string $to
     * @param string[] $from stages it may be moved out of
     * @param array $properties more properties of the deal
     */
    private function move(\stdClass $row, string $to, array $from, array $properties = []): void {
        global $DB;
        // Null: the deal is the sales team's now. We still note our stage, or the task would try again every hour.
        $stage = $this->push($row->dealid, $to, $from, $properties)
            ?? (in_array($row->stage, $from, true) ? $to : $row->stage);
        if ($stage !== $row->stage) {
            $row->stage = $stage;
            $row->timestage = time();
            $DB->update_record(self::TABLE, $row);
        }
    }

    /**
     * Changes a deal in HubSpot.
     *
     * @param string $dealid
     * @param string $to
     * @param string[] $from stages it may be moved out of
     * @param array $properties
     * @return string|null the stage it is in now; null when it is gone or in a stage that is not ours: then nothing changed
     */
    private function push(string $dealid, string $to, array $from, array $properties = []): ?string {
        $stages = $this->stage_ids();
        $path = '/crm/v3/objects/deals/' . rawurlencode($dealid);
        try {
            $deal = hubspot::call('GET', $path . '?properties=dealstage');
        } catch (\moodle_exception $e) {
            if ((int) ($e->a->status ?? 0) === 404) {
                return null;
            }
            throw $e;
        }
        $stage = array_search((string) ($deal['properties']['dealstage'] ?? ''), $stages, true);
        if ($stage === false) {
            return null;
        }
        if ($stage !== $to && in_array($stage, $from, true)) {
            $stage = $to;
            $properties['dealstage'] = $stages[$to];
        }
        if ($properties) {
            hubspot::call('PATCH', $path, ['properties' => $properties]);
        }
        return $stage;
    }

    /**
     * Ids of our stages in the first sales pipeline, the one local_nit_leads uses. All must exist: hubspot::stage()
     * answers a missing name with the first stage, which would move deals backwards.
     *
     * @return string[] stage => id
     */
    private function stage_ids(): array {
        if ($this->stageids === null) {
            [$pipeline] = hubspot::stage(self::LABELS[self::LEAD]);
            $ids = [];
            foreach (hubspot::call('GET', "/crm/v3/pipelines/deals/{$pipeline}/stages")['results'] as $stage) {
                $ids[\core_text::strtolower(trim($stage['label']))] = (string) $stage['id'];
            }
            $stageids = [];
            foreach (self::LABELS as $key => $label) {
                $stageids[$key] = $ids[\core_text::strtolower($label)]
                    ?? throw new \moodle_exception('nostage', 'local_nit_crm', '', $label);
            }
            $this->stageids = $stageids;
        }
        return $this->stageids;
    }

    /**
     * Sets custom properties of the contact. HubSpot refuses the whole request when one does not exist there.
     *
     * @param \stdClass $row
     * @param array $properties
     */
    private function update_contact(\stdClass $row, array $properties): void {
        if ($properties && get_config('local_nit_crm', 'customproperties')) {
            hubspot::call('PATCH', '/crm/v3/objects/contacts/' . rawurlencode($row->contactid),
                ['properties' => $properties + ['moodle_user_id' => (int) $row->userid]]);
        }
    }

    /**
     * The learner's latest completed payment for a course.
     *
     * @param int $userid
     * @param int $courseid
     * @return \stdClass|null
     */
    private static function payment(int $userid, int $courseid): ?\stdClass {
        global $DB;
        $rows = $DB->get_records('local_payments_transactions', ['userid' => $userid, 'courseid' => $courseid,
            'status' => status_machine::COMPLETED], 'timemodified DESC, id DESC', 'id, currency, timemodified', 0, 1);
        return reset($rows) ?: null;
    }

    /**
     * All the learner has paid for courses in one currency. A total stays right when events repeat or change places.
     *
     * @param int $userid
     * @param string $currency
     * @return string
     */
    private static function total(int $userid, string $currency): string {
        global $DB;
        return number_format((float) $DB->get_field_sql('SELECT SUM(amount) FROM {local_payments_transactions}
                WHERE userid = :userid AND currency = :currency AND status = :status AND courseid > :site', [
            'userid' => $userid, 'currency' => $currency, 'status' => status_machine::COMPLETED, 'site' => SITEID,
        ]), 2, '.', '');
    }

    /**
     * The Arabic level a course is for, when its short or full name says exactly one of those HubSpot knows.
     *
     * @param \stdClass $course
     * @return string|null
     */
    private static function level(\stdClass $course): ?string {
        foreach ([$course->shortname, $course->fullname] as $name) {
            preg_match_all('/(?<![A-Za-z0-9])(?:A1|A2|B1)(?![A-Za-z0-9])/', $name, $found);
            $levels = array_unique($found[0]);
            if ($levels) {
                return count($levels) === 1 ? reset($levels) : null;
            }
        }
        return null;
    }
}
