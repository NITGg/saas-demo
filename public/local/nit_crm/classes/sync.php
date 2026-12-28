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
 * The part of the lifecycle that no event tells: learners who stay away, whose access ends soon, or ended.
 *
 * The learner's message does not wait for HubSpot. What it was about (the last visit, or the end date) is saved first,
 * so a failure further on can never send it twice; the deal is tried again in the next run, as its stage is not noted.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync {
    /** Learners looked at in one run. The rest come first in the next. */
    public const MAXCHECKED = 2000;

    /** Deals changed in one run. */
    public const MAXMOVED = 100;

    /**
     * Goes through the learners we have a deal for.
     *
     * @return array checked, moved (int) and errors (string[], by user id)
     */
    public static function run(): array {
        global $DB;
        $result = ['checked' => 0, 'moved' => 0, 'errors' => []];
        if (!get_config('local_nit_crm', 'enabled')) {
            return $result;
        }
        $crm = new lifecycle();
        $rows = $DB->get_records_sql('SELECT r.*, u.lastaccess
                  FROM {' . lifecycle::TABLE . '} r
                  JOIN {user} u ON u.id = r.userid AND u.deleted = 0 AND u.suspended = 0
                 WHERE r.dealid IS NOT NULL
              ORDER BY r.timechecked, r.id', null, 0, self::MAXCHECKED);
        foreach ($rows as $row) {
            if ($result['moved'] + count($result['errors']) >= self::MAXMOVED) {
                break;
            }
            $result['checked']++;
            try {
                $DB->set_field(lifecycle::TABLE, 'timechecked', time(), ['id' => $row->id]);
                $result['moved'] += (int) self::check($crm, $row);
            } catch (\Throwable $e) {
                $result['errors'][$row->userid] = $e->getMessage();
            }
        }
        return $result;
    }

    /**
     * One learner.
     *
     * @param lifecycle $crm
     * @param \stdClass $row with lastaccess
     * @return bool whether the deal was moved
     */
    private static function check(lifecycle $crm, \stdClass $row): bool {
        $now = time();
        $access = new access((int) $row->userid, $now);
        $lastseen = max((int) $row->lastaccess, $access->since);
        $properties = $row->lastaccess ? ['last_activity_at' => gmdate('Y-m-d', (int) $row->lastaccess)] : [];

        if ($access->over || (!$access->active && !in_array($row->stage, [lifecycle::LEAD, lifecycle::CHURNED], true))) {
            $stage = lifecycle::CHURNED;
        } else if ($access->ending && $access->ending <= $now + self::days('expiry_warning_days') * DAYSECS) {
            $stage = lifecycle::EXPIRING;
            $properties['subscription_ends_at'] = gmdate('Y-m-d', $access->ending);
            if ((int) $row->timeending !== $access->ending) {
                self::remember($row, 'timeending', $access->ending);
                if (!$access->reminded) {
                    notifier::ending((int) $row->userid, $access->ending);
                }
            }
        } else if ($access->studying && $lastseen <= $now - self::days('inactivity_days') * DAYSECS) {
            $stage = lifecycle::ATRISK;
            if ((int) $row->timeidle !== $lastseen) {
                self::remember($row, 'timeidle', $lastseen);
                notifier::idle((int) $row->userid);
            }
        } else if ($access->active && in_array($row->stage,
                [lifecycle::ATRISK, lifecycle::EXPIRING, lifecycle::CHURNED], true)) {
            $stage = lifecycle::ACTIVE;
        } else {
            return false;
        }
        if ($stage === $row->stage) {
            return false;
        }
        $crm->transition((int) $row->userid, $stage, $properties);
        return true;
    }

    /**
     * Notes what the learner is being told about.
     *
     * @param \stdClass $row
     * @param string $field
     * @param int $value
     */
    private static function remember(\stdClass $row, string $field, int $value): void {
        global $DB;
        $DB->set_field(lifecycle::TABLE, $field, $value, ['id' => $row->id]);
    }

    /**
     * A setting in days, at least one.
     *
     * @param string $name
     * @return int
     */
    private static function days(string $name): int {
        $value = get_config('local_nit_crm', $name);
        return max(1, (int) ($value === false ? 3 : $value));
    }
}
