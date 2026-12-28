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
 * Leads: who showed interest in a course, and who of them did not buy.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_nit_leads;

use local_payments\status_machine;

/**
 * Leads: who showed interest in a course, and who of them did not buy.
 */
class leads {
    /** Table of leads. */
    const TABLE = 'local_nit_leads';

    /** User preference of learners who asked not to be contacted. */
    const PREF_STOP = 'local_nit_leads_stop';

    /** Interest older than this is no longer followed up. */
    const MAXAGE = 30 * DAYSECS;

    /** Payment states that mean the learner did not pay. */
    const UNPAID = [status_machine::PENDING, status_machine::FAILED, status_machine::CANCELLED,
        status_machine::EXPIRED, status_machine::TIMED_OUT];

    /**
     * The current user looked at a course page they have not bought. Visitors and staff are not leads.
     *
     * @param \stdClass $course
     */
    public static function viewed(\stdClass $course): void {
        global $USER;
        $context = \context_course::instance($course->id);
        if (!get_config('local_nit_leads', 'enabled') || !isloggedin() || isguestuser()
                || \core\session\manager::is_loggedinas()
                || is_enrolled($context) || has_capability('moodle/course:update', $context)) {
            return;
        }
        self::touch((int) $USER->id, (int) $course->id, 'timeviewed', time());
    }

    /**
     * Fires course_not_purchased, once per learner and course, for those whose waiting time is over.
     *
     * @return int how many
     */
    public static function process(): int {
        global $DB;
        if (!get_config('local_nit_leads', 'enabled')) {
            return 0;
        }
        self::collect_checkouts();
        $sent = 0;
        foreach (self::due() as $lead) {
            // First, so that a failure further on can never contact the learner twice.
            $DB->set_field(self::TABLE, 'timesent', time(), ['id' => $lead->id]);
            event\course_not_purchased::create_from_lead($lead)->trigger();
            $sent++;
        }
        return $sent;
    }

    /**
     * A link that lets a learner stop these messages without logging in.
     *
     * @param int $userid
     * @return \moodle_url
     */
    public static function stop_url(int $userid): \moodle_url {
        return new \moodle_url('/local/nit_leads/stop.php', ['t' => $userid . '-' . self::signature($userid)]);
    }

    /**
     * The learner a stop link belongs to.
     *
     * @param string $token
     * @return int user id, 0 when the link is not genuine
     */
    public static function user_of_token(string $token): int {
        [$userid, $signature] = explode('-', $token, 2) + ['', ''];
        return hash_equals(self::signature((int) $userid), $signature) ? (int) $userid : 0;
    }

    /**
     * Unpaid checkouts are leads too; they may have started in the app, without the course page.
     */
    private static function collect_checkouts(): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(self::UNPAID, SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_sql("SELECT userid, courseid, MAX(timecreated) AS lasttry
                  FROM {local_payments_transactions}
                 WHERE status $in AND timecreated > :oldest AND courseid > 1 AND userid > 0
              GROUP BY userid, courseid", $params + ['oldest' => time() - self::MAXAGE]);
        foreach ($rows as $row) {
            self::touch((int) $row->userid, (int) $row->courseid, 'timecheckout', (int) $row->lasttry);
        }
        $rows->close();
    }

    /**
     * Leads to report now: waited long enough, still no purchase or enrolment, may be contacted.
     *
     * @return \stdClass[]
     */
    private static function due(): array {
        global $DB;
        $delay = max(0, (int) get_config('local_nit_leads', 'delay'));
        [$notin, $params] = $DB->get_in_or_equal(array_merge(self::UNPAID, [status_machine::DUPLICATE]),
            SQL_PARAMS_NAMED, 'st', false);
        return $DB->get_records_sql("SELECT l.*
                  FROM {" . self::TABLE . "} l
                  JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1
                  JOIN {course} c ON c.id = l.courseid AND c.visible = 1
                 WHERE l.timesent = 0
                   AND l.timeviewed <= :cut1 AND l.timecheckout <= :cut2
                   AND (l.timeviewed > :old1 OR l.timecheckout > :old2)
                   AND NOT EXISTS (SELECT 1 FROM {local_payments_transactions} t
                                    WHERE t.userid = l.userid AND t.courseid = l.courseid AND t.status $notin)
                   AND NOT EXISTS (SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                    WHERE ue.userid = l.userid AND e.courseid = l.courseid)
                   AND NOT EXISTS (SELECT 1 FROM {user_preferences} p WHERE p.userid = l.userid AND p.name = :stop)
              ORDER BY l.id", $params + [
            'cut1' => time() - $delay, 'cut2' => time() - $delay,
            'old1' => time() - self::MAXAGE, 'old2' => time() - self::MAXAGE,
            'stop' => self::PREF_STOP,
        ]);
    }

    /**
     * Notes the latest time of one kind of interest.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $field timeviewed or timecheckout
     * @param int $time
     */
    private static function touch(int $userid, int $courseid, string $field, int $time): void {
        global $DB;
        $key = ['userid' => $userid, 'courseid' => $courseid];
        if (!$DB->record_exists(self::TABLE, $key)) {
            try {
                $DB->insert_record(self::TABLE, (object) ($key + [$field => $time]));
                return;
            } catch (\dml_write_exception $e) {
                // The same learner in a second tab was first: update that row.
                unset($e);
            }
        }
        $DB->set_field(self::TABLE, $field, $time, $key);
    }

    /**
     * Signature of a learner's stop link.
     *
     * @param int $userid
     * @return string
     */
    private static function signature(int $userid): string {
        $secret = get_config('local_nit_leads', 'secret');
        if (!$secret) {
            $secret = random_string(40);
            set_config('secret', $secret, 'local_nit_leads');
        }
        return substr(hash_hmac('sha256', (string) $userid, $secret), 0, 32);
    }
}
