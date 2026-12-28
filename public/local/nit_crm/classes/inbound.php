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

use local_nit_core\helper\crypto;

/**
 * Commands from outside (webhook.php), signed with a shared secret.
 *
 * Every well-formed command gets the same answer, whether or not the learner exists or anything changed: the answer
 * must not tell who has an account. What really happened is in our table and in the site log.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inbound {
    /** Table of commands received. */
    public const TABLE = 'local_nit_crm_command';

    /** How far the sender's clock may be from ours, seconds. */
    public const WINDOW = 5 * MINSECS;

    /** Longest body accepted, bytes. */
    public const MAXBODY = 10240;

    /** Most days one command may add. */
    private const MAXDAYS = 30;

    /**
     * Checks and carries out one request.
     *
     * @param string $body as received
     * @param string $timestamp header X-NIT-Timestamp: unix time
     * @param string $signature header X-NIT-Signature: "sha256=" + HMAC-SHA256(secret, timestamp + "." + body) in hex
     * @return array HTTP status, answer
     */
    public static function handle(string $body, string $timestamp, string $signature): array {
        global $DB;
        $secret = (string) crypto::config_secret('local_nit_crm', 'inboundsecret');
        if ($secret === '') {
            return [503, ['error' => 'not configured']];
        }
        if (strlen($body) > self::MAXBODY) {
            return [413, ['error' => 'too long']];
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $genuine = hash_equals('sha256=' . $expected, strtolower($signature));
        if (!$genuine || !preg_match('/^\d{1,10}$/', $timestamp) || abs(time() - (int) $timestamp) > self::WINDOW) {
            return [401, ['error' => 'refused']];
        }

        $data = json_decode($body, true);
        $data = is_array($data) ? $data : [];
        $command = $data['command'] ?? '';
        $log = (object) ['signature' => $expected, 'result' => 'received', 'timecreated' => time(),
            'command' => is_string($command) ? \core_text::substr(clean_param($command, PARAM_ALPHANUMEXT), 0, 40) : ''];
        // Kept before anything is done: the same request can never work twice.
        if ($DB->record_exists(self::TABLE, ['signature' => $expected])) {
            return [409, ['error' => 'already received']];
        }
        try {
            $log->id = $DB->insert_record(self::TABLE, $log);
        } catch (\dml_write_exception $e) {
            return [409, ['error' => 'already received']];
        }

        if ($command !== 'extend_enrolment' || !self::valid($data)) {
            self::finish($log, 'invalid');
            return [400, ['error' => 'invalid command']];
        }
        try {
            $user = self::learner($data);
            $log->userid = $user->id ?? null;
            $log->courseid = (int) $data['courseid'];
            $result = $user ? self::extend((int) $user->id, $log->courseid, (int) $data['days']) : 'nolearner';
        } catch (\Throwable $e) {
            $result = 'failed';
            debugging('local_nit_crm: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        self::finish($log, $result);
        return [202, ['status' => 'accepted']];
    }

    /**
     * Whether the parameters have the right form.
     *
     * @param array $data
     * @return bool
     */
    private static function valid(array $data): bool {
        $number = static fn(string $key, int $max): bool =>
            filter_var($data[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]) !== false;
        $byid = isset($data['userid']);
        $byemail = isset($data['email']);
        return $byid !== $byemail
            && ($byid ? $number('userid', PHP_INT_MAX) : is_string($data['email']) && validate_email($data['email']))
            && $number('courseid', PHP_INT_MAX) && $number('days', self::MAXDAYS);
    }

    /**
     * The learner a command is about.
     *
     * @param array $data
     * @return \stdClass|null null when there is none, or several with that email
     */
    private static function learner(array $data): ?\stdClass {
        global $CFG, $DB;
        [$where, $params] = isset($data['userid']) ? ['id = :userid', ['userid' => (int) $data['userid']]]
            : [$DB->sql_equal('email', ':email', false), ['email' => $data['email']]];
        $users = $DB->get_records_select('user', "$where AND deleted = 0 AND suspended = 0 AND mnethostid = :host",
            $params + ['host' => $CFG->mnet_localhost_id], '', 'id', 0, 2);
        return count($users) === 1 ? reset($users) : null;
    }

    /**
     * Adds days to an enrolment that has an end. From today, when it has ended already.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $days
     * @return string what happened, for the log
     */
    private static function extend(int $userid, int $courseid, int $days): string {
        global $CFG, $DB;
        require_once($CFG->libdir . '/enrollib.php');
        $rows = $DB->get_records_sql('SELECT ue.id, ue.enrolid, ue.timeend
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE ue.userid = :userid AND e.courseid = :courseid AND ue.status = :active AND e.status = :enabled
              ORDER BY ue.timeend DESC', ['userid' => $userid, 'courseid' => $courseid,
            'active' => ENROL_USER_ACTIVE, 'enabled' => ENROL_INSTANCE_ENABLED]);
        if (!$rows) {
            return 'notenrolled';
        }
        if (in_array(0, array_map('intval', array_column($rows, 'timeend')), true)) {
            return 'unlimited';
        }
        foreach ($rows as $row) {
            $instance = $DB->get_record('enrol', ['id' => $row->enrolid], '*', MUST_EXIST);
            $plugin = enrol_get_plugin($instance->enrol);
            // Methods that do not let staff change dates (cohort sync, for example) set them again themselves.
            if ($plugin && $plugin->allow_manage($instance)) {
                $plugin->update_user_enrol($instance, $userid, null, null, max(time(), (int) $row->timeend) + $days * DAYSECS);
                return 'extended';
            }
        }
        return 'notmanageable';
    }

    /**
     * Notes how a command ended.
     *
     * @param \stdClass $log
     * @param string $result
     */
    private static function finish(\stdClass $log, string $result): void {
        global $DB;
        $log->result = $result;
        $DB->update_record(self::TABLE, $log);
        event\command_received::create([
            'context' => \context_system::instance(),
            'objectid' => $log->id,
            'relateduserid' => $log->userid ?? null,
            'other' => ['command' => $log->command, 'result' => $result, 'courseid' => $log->courseid ?? 0],
        ])->trigger();
    }
}
