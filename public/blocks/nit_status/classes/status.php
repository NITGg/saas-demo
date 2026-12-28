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
 * The academy's numbers and the state of its integrations. A state is only ever what was really
 * looked at: "not installed", "not set up" and "not checked" are answers too.
 *
 * @package    block_nit_status
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class status {
    /** Checked and working. */
    public const OK = 'ok';
    /** The server answered; whether our keys work there was not tested. */
    public const REACHABLE = 'reachable';
    /** Works, with something to know (live payments, cron late, events blocked). */
    public const WARNING = 'warning';
    /** Checked and failing. */
    public const ERROR = 'error';
    /** Installed, keys missing. */
    public const NOTSETUP = 'notsetup';
    /** Installed and set up; nobody has checked yet. */
    public const UNCHECKED = 'unchecked';
    /** The plugin is not on this site. */
    public const MISSING = 'missing';

    /** The checks that call another server: run by an admin, never by showing the page. */
    private const REMOTE = ['poodll', 'moodleconnect'];

    /**
     * Learners, active enrolments, completions in the last 30 days.
     *
     * @param int|null $now
     * @return array ['learners' => int, 'enrolments' => int, 'completions' => int]
     */
    public static function numbers(?int $now = null): array {
        global $DB;
        $now ??= time();
        $enrolled = "FROM {user_enrolments} ue
                     JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
                     JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0
                     JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = " . CONTEXT_COURSE . "
                    WHERE ue.status = 0 AND ue.timestart <= :now1 AND (ue.timeend = 0 OR ue.timeend > :now2)
                      AND EXISTS (SELECT 1
                                    FROM {role_assignments} ra
                                    JOIN {role} r ON r.id = ra.roleid AND r.archetype = 'student'
                                   WHERE ra.userid = u.id AND ra.contextid = ctx.id)";
        $params = ['now1' => $now, 'now2' => $now];
        return [
            'learners' => $DB->count_records_sql("SELECT COUNT(DISTINCT ue.userid) {$enrolled}", $params),
            'enrolments' => $DB->count_records_sql("SELECT COUNT(ue.id) {$enrolled}", $params),
            'completions' => $DB->count_records_select('course_completions', 'timecompleted > ?', [$now - 30 * DAYSECS]),
        ];
    }

    /**
     * Completed payments per currency, all time.
     *
     * @return array|null currency => amount; null when local_payments is not installed
     */
    public static function revenue(): ?array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_payments_transactions')) {
            return null;
        }
        return array_map('floatval', $DB->get_records_sql_menu(
            "SELECT currency, SUM(amount) FROM {local_payments_transactions} WHERE status = 'completed' GROUP BY currency"
        ));
    }

    /**
     * The newest accounts.
     *
     * @return \stdClass[] user records: id, names, timecreated
     */
    public static function registrations(): array {
        global $CFG, $DB;
        $names = implode(', ', \core_user\fields::get_name_fields());
        return array_values($DB->get_records_select(
            'user',
            'deleted = 0 AND id <> ?',
            [$CFG->siteguest],
            'timecreated DESC, id DESC',
            "id, timecreated, {$names}",
            0,
            10
        ));
    }

    /**
     * Is the Kashier gateway in test mode?
     *
     * @return bool|null null when it is not installed
     */
    public static function test_mode(): ?bool {
        $class = '\paymentprovider_kashier\gateway';
        if (!class_exists($class)) {
            return null;
        }
        $record = (object) ['name' => 'kashier', 'plugin_name' => 'paymentprovider_kashier'];
        return (new $class($record))->get_mode() === 'test';
    }

    /**
     * State of every integration, from what is stored — no request leaves the site here.
     *
     * @return array id => ['state' => one of the constants, 'time' => ?int when it was seen, 'note' => string id or '']
     */
    public static function integrations(): array {
        return [
            'poodll' => self::remote('poodll', self::installed('filter_poodll'), self::poodll_keys() !== null),
            'moodleconnect' => self::remote(
                'moodleconnect',
                self::installed('local_mc_plugin'),
                get_config('local_mc_plugin', 'site_key') && get_config('local_mc_plugin', 'site_secret')
            ),
            'kashier' => self::kashier(),
            'ai' => self::ai(),
            'cron' => self::cron(),
            'zoom' => self::remote('zoom', self::installed('mod_zoom'), true),
        ];
    }

    /**
     * Ask Poodll and MoodleConnect now and remember their answer.
     *
     * @return void
     */
    public static function check_now(): void {
        foreach (self::integrations() as $id => $was) {
            if (!in_array($id, self::REMOTE, true) || in_array($was['state'], [self::MISSING, self::NOTSETUP], true)) {
                continue;
            }
            try {
                $ok = $id === 'poodll' ? self::poodll_answers() : self::moodleconnect_answers();
            } catch (\Throwable $e) {
                debugging("block_nit_status: {$id} check failed: " . $e->getMessage(), DEBUG_DEVELOPER);
                $ok = false;
            }
            self::record($id, $ok);
        }
    }

    /**
     * Remember the result of a check.
     *
     * @param string $id
     * @param bool $ok
     * @return void
     */
    public static function record(string $id, bool $ok): void {
        set_config('check_' . $id, json_encode(['ok' => $ok, 'time' => time()]), 'block_nit_status');
    }

    /**
     * State of an integration that has to be asked: the last answer, if any.
     *
     * @param string $id
     * @param bool $installed
     * @param mixed $setup are its keys there?
     * @return array
     */
    private static function remote(string $id, bool $installed, mixed $setup): array {
        if (!$installed) {
            return self::state(self::MISSING);
        }
        if (!$setup) {
            return self::state(self::NOTSETUP);
        }
        $last = json_decode((string) get_config('block_nit_status', 'check_' . $id), true);
        if (!$last) {
            return self::state(self::UNCHECKED);
        }
        $ok = $id === 'moodleconnect' ? self::REACHABLE : self::OK;
        return self::state($last['ok'] ? $ok : self::ERROR, (int) $last['time'], 'seen_checked');
    }

    /**
     * Kashier: its mode, and the last payment that really went through.
     *
     * @return array
     */
    private static function kashier(): array {
        global $DB;
        $test = self::test_mode();
        if ($test === null) {
            return self::state(self::MISSING);
        }
        if (!$DB->record_exists('local_payments_providers', ['name' => 'kashier', 'enabled' => 1])) {
            return self::state(self::NOTSETUP);
        }
        $last = (int) $DB->get_field_sql(
            "SELECT MAX(t.timemodified)
               FROM {local_payments_transactions} t
               JOIN {local_payments_providers} p ON p.id = t.provider_id
              WHERE p.name = 'kashier' AND t.status = 'completed'"
        );
        if (!$test) {
            return self::state(self::WARNING, $last, 'kashier_live');
        }
        return $last ? self::state(self::OK, $last, 'seen_payment') : self::state(self::UNCHECKED, null, 'testmode');
    }

    /**
     * The AI provider: whichever came last, an answer or an error.
     *
     * @return array
     */
    private static function ai(): array {
        global $DB;
        if (!class_exists('\local_nit_assistant\config')) {
            return self::state(self::MISSING);
        }
        if (!\local_nit_assistant\config::usable()) {
            return self::state(self::NOTSETUP);
        }
        $answer = (int) $DB->get_field_sql('SELECT MAX(timecreated) FROM {local_nit_asst_event}');
        $error = (int) (\local_nit_assistant\config::last_error()['time'] ?? 0);
        if (!$answer && !$error) {
            return self::state(self::UNCHECKED);
        }
        return $error > $answer ? self::state(self::ERROR, $error, 'seen_error') : self::state(self::OK, $answer, 'seen_answer');
    }

    /**
     * Moodle's own cron check.
     *
     * @return array
     */
    private static function cron(): array {
        $last = (int) get_config('tool_task', 'lastcronstart');
        if (!$last) {
            return self::state(self::ERROR, null, 'cron_never');
        }
        $state = match ((new \tool_task\check\cronrunning())->get_result()->get_status()) {
            \core\check\result::OK => self::OK,
            \core\check\result::CRITICAL, \core\check\result::ERROR => self::ERROR,
            default => self::WARNING,
        };
        return self::state($state, $last, 'seen_run');
    }

    /**
     * Poodll's account, if its keys are set.
     *
     * @return array|null [user, secret]
     */
    private static function poodll_keys(): ?array {
        $user = trim((string) get_config('filter_poodll', 'cpapiuser'));
        $secret = trim((string) get_config('filter_poodll', 'cpapisecret'));
        return $user !== '' && $secret !== '' ? [$user, $secret] : null;
    }

    /**
     * Does Poodll give a new token for our keys?
     *
     * @return bool
     */
    private static function poodll_answers(): bool {
        [$user, $secret] = self::poodll_keys();
        $token = (new \filter_poodll\licensemanager())->fetch_token($user, $secret, true);
        return is_object($token) && !empty($token->token);
    }

    /**
     * Can this server reach MoodleConnect? (Its keys are not tested: only sending an event does that.)
     *
     * @return bool
     */
    private static function moodleconnect_answers(): bool {
        global $CFG;
        require_once($CFG->dirroot . '/local/mc_plugin/lib.php');
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->head(local_mc_plugin_get_api_url(), [], ['CURLOPT_TIMEOUT' => 10, 'CURLOPT_CONNECTTIMEOUT' => 5]);
        $code = (int) ($curl->get_info()['http_code'] ?? 0);
        return !$curl->get_errno() && $code > 0 && $code < 500;
    }

    /**
     * Is a plugin installed?
     *
     * @param string $component
     * @return bool
     */
    private static function installed(string $component): bool {
        return \core_component::get_component_directory($component) !== null && get_config($component, 'version') !== false;
    }

    /**
     * One state.
     *
     * @param string $state
     * @param int|null $time
     * @param string $note
     * @return array
     */
    private static function state(string $state, ?int $time = null, string $note = ''): array {
        return ['state' => $state, 'time' => $time ?: null, 'note' => $note];
    }
}
