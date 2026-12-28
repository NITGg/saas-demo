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
 * What a learner may open now, and when that ends: course enrolments and subscriptions together.
 *
 * Access is over when a subscription or a limited enrolment ended and nothing was kept: no other limited access, no
 * course paid for, no enrolment made after that end. A free course they were already in does not count as staying.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** @var bool enrolled in a course that is not finished */
    public bool $studying = false;

    /** @var bool has any access now */
    public bool $active = false;

    /** @var int newest enrolment they can use, unix time */
    public int $since = 0;

    /** @var int the next end of something, 0 when nothing ends */
    public int $ending = 0;

    /** @var bool whether another part of the site reminds the learner of that end */
    public bool $reminded = false;

    /** @var int the last end that has passed, 0 when none */
    public int $ended = 0;

    /** @var bool whether they lost what they had */
    public bool $over = false;

    /**
     * Reads a learner's access.
     *
     * @param int $userid
     * @param int $now
     */
    public function __construct(int $userid, int $now) {
        global $DB;
        // Subscriptions: only one is needed, so the longest counts.
        $plans = [];
        $planend = null;
        foreach ($DB->get_records('nit_sub_purchase', ['userid' => $userid]) as $plan) {
            $end = (int) $plan->expires_at;
            if (!in_array($plan->status, ['active', 'expired'], true)) {
                continue;
            }
            $plans[$end] = true;
            if ($end > 0 && $end <= $now) {
                $this->ended = max($this->ended, $end);
            } else if ($plan->status === 'active') {
                $planend = $planend === 0 || $end === 0 ? 0 : max((int) $planend, $end);
            }
        }
        $kept = $planend !== null;
        $this->active = $kept;

        // Enrolments: the longest of each course.
        $courses = [];
        $unlimited = [];
        $rows = $DB->get_records_sql('SELECT ue.id, ue.status, ue.timestart, ue.timeend, ue.timecreated, e.courseid,
                       e.status AS methodstatus, e.expirynotify, cc.timecompleted
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
             LEFT JOIN {course_completions} cc ON cc.userid = ue.userid AND cc.course = e.courseid
                 WHERE ue.userid = :userid AND e.courseid <> :site', ['userid' => $userid, 'site' => SITEID]);
        foreach ($rows as $row) {
            $end = (int) $row->timeend;
            if ($end > 0 && $end <= $now) {
                $this->ended = max($this->ended, $end);
                continue;
            }
            if ($row->status != ENROL_USER_ACTIVE || $row->methodstatus != ENROL_INSTANCE_ENABLED) {
                continue;
            }
            $this->active = true;
            $this->studying = $this->studying || !$row->timecompleted;
            $this->since = max($this->since, (int) $row->timecreated, (int) $row->timestart);
            if ($end === 0) {
                $unlimited[(int) $row->courseid] = max($unlimited[$row->courseid] ?? 0, (int) $row->timecreated);
            } else if (isset($plans[$end])) {
                // Given by a subscription, and ends with it.
                $kept = true;
            } else {
                $kept = true;
                if ($end > ($courses[$row->courseid][0] ?? 0)) {
                    // 2: Moodle itself tells the learner (enrolment method, "Notify before enrolment expires").
                    $courses[$row->courseid] = [$end, $row->expirynotify == 2];
                }
            }
        }

        // The first end to come.
        $ends = array_values(array_diff_key($courses, $unlimited));
        if ($planend) {
            $ends[] = [$planend, self::plan_reminders()];
        }
        sort($ends);
        [$this->ending, $this->reminded] = $ends[0] ?? [0, false];

        if ($this->ended && !$kept) {
            foreach ($unlimited as $courseid => $created) {
                $kept = $kept || $created > $this->ended || $DB->record_exists('local_payments_transactions',
                    ['userid' => $userid, 'courseid' => $courseid, 'status' => \local_payments\status_machine::COMPLETED]);
            }
            $this->over = !$kept;
        }
    }

    /**
     * Whether local_nit_subscriptions warns before a subscription ends.
     *
     * @return bool
     */
    private static function plan_reminders(): bool {
        $settings = \local_nit_subscriptions\reminder_manager::get_settings();
        return $settings['enabled'] && $settings['days'] && max($settings['days']) > 0;
    }
}
