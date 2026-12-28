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

namespace local_nit_analytics;

/**
 * Conversion events waiting for the learner's next page.
 *
 * Sign-ups, purchases and completed lessons happen where no page is rendered (observers, the
 * gateway's server-to-server webhook), so they wait here per user. The learner's next page with a
 * consent choice empties the queue: accepted = the events go to the browser, refused = dropped.
 * Events older than a day are never sent.
 *
 * @package    local_nit_analytics
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class queue {
    /** @var string Table of waiting events. */
    const TABLE = 'local_nit_analytics_queue';

    /** @var int Events older than this are dropped, seconds. */
    const MAX_AGE = DAYSECS;

    /** @var string User preference: the last payment transaction already seen as a started checkout. */
    const PREF_LASTTX = 'local_nit_analytics_lasttx';

    /** @var array<string,string[]> Event => the only data it may carry. Nothing here identifies a person. */
    const EVENTS = [
        'sign_up' => [],
        'begin_checkout' => ['value', 'currency', 'item_id', 'item_name'],
        'purchase' => ['transaction_id', 'value', 'currency', 'item_id', 'item_name'],
        'lesson_complete' => ['lesson_id', 'lesson_name', 'course_id'],
    ];

    /**
     * Queue an event for a user. Ignored when no tracker is configured, for guests, and when the
     * same event is already waiting.
     *
     * @param int $userid
     * @param string $event key of EVENTS
     * @param string $key what makes this event unique for the user, e.g. course-77
     * @param array $data fields not listed in EVENTS are dropped
     * @return void
     */
    public static function add(int $userid, string $event, string $key = '', array $data = []): void {
        global $DB;
        if ($userid <= 0 || isguestuser($userid) || !isset(self::EVENTS[$event]) || !tracker::configured()) {
            return;
        }
        $key = \core_text::substr($key, 0, 120);
        if ($DB->record_exists(self::TABLE, ['userid' => $userid, 'event' => $event, 'eventkey' => $key])) {
            return;
        }
        $DB->insert_record(self::TABLE, (object) [
            'userid' => $userid,
            'event' => $event,
            'eventkey' => $key,
            'data' => json_encode(self::clean($event, $data)),
            'timecreated' => time(),
        ]);
    }

    /**
     * Empty the user's queue. Call only once the visitor has answered the banner.
     *
     * @param int $userid
     * @param bool $consent true = return the events to send, false = drop them
     * @return array[] each {event, key, data}, oldest first
     */
    public static function flush(int $userid, bool $consent): array {
        global $DB;
        $since = time() - self::MAX_AGE;
        $events = self::started_checkouts($userid, $since);
        $rows = $DB->get_records(self::TABLE, ['userid' => $userid], 'id');
        if ($rows) {
            $DB->delete_records_list(self::TABLE, 'id', array_keys($rows));
            // Also what other learners left behind and will never be sent.
            $DB->delete_records_select(self::TABLE, 'timecreated < :since', ['since' => $since]);
        }
        if (!$consent) {
            return [];
        }
        foreach ($rows as $row) {
            if ((int) $row->timecreated >= $since) {
                $events[] = ['event' => $row->event, 'key' => (string) $row->eventkey,
                    'data' => (array) json_decode((string) $row->data, true), 'time' => (int) $row->timecreated];
            }
        }
        // The sort is stable: a checkout stays before the purchase made in the same second.
        usort($events, fn($a, $b) => $a['time'] <=> $b['time']);
        return array_map(function (array $e): array {
            unset($e['time']);
            return $e;
        }, $events);
    }

    /**
     * Checkouts the user started since the last call. local_payments fires no event when a checkout
     * starts, but every one leaves a transaction. Wallet top-ups are not a sale and are skipped.
     *
     * @param int $userid
     * @param int $since
     * @return array[] each {event, key, data, time}
     */
    private static function started_checkouts(int $userid, int $since): array {
        global $DB;
        if (!class_exists('\local_payments\manager')) {
            return [];
        }
        $rows = $DB->get_records_select('local_payments_transactions',
            'userid = :userid AND id > :last AND timecreated >= :since', [
                'userid' => $userid,
                'last' => (int) get_user_preferences(self::PREF_LASTTX, 0, $userid),
                'since' => $since,
            ], 'id', 'id, amount, currency, metadata, checkout_url, timecreated');
        if (!$rows) {
            return [];
        }
        set_user_preference(self::PREF_LASTTX, max(array_keys($rows)), $userid);
        $events = [];
        foreach ($rows as $row) {
            $item = conversions::transaction_item($row);
            if (!$item || (string) $row->checkout_url === '') {
                continue; // Not a sale, or the gateway never opened.
            }
            $events[] = ['event' => 'begin_checkout', 'key' => (string) $row->id, 'time' => (int) $row->timecreated,
                'data' => self::clean('begin_checkout', ['value' => round((float) $row->amount, 2),
                    'currency' => (string) $row->currency] + $item)];
        }
        return $events;
    }

    /**
     * Keep only the fields an event may carry.
     *
     * @param string $event
     * @param array $data
     * @return array
     */
    private static function clean(string $event, array $data): array {
        return array_intersect_key($data, array_flip(self::EVENTS[$event]));
    }
}
