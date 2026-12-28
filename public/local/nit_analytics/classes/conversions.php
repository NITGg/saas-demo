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
 * Purchase conversions: one row per paid purchase (course, Flex package, subscription), kept for the
 * funnel report, plus the "purchase" event queued for the buyer's next page.
 *
 * Payment plugins call record_purchase() (guarded by class_exists, so they work without this
 * plugin); course payments arrive through the local_payments payment_completed observer.
 *
 * @package    local_nit_analytics
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class conversions {
    /** @var string Table of recorded purchases. */
    const TABLE = 'local_nit_analytics_conv';

    /** @var string[] Known purchase kinds. */
    const KINDS = ['course', 'flex', 'subscription'];

    /**
     * Record a paid purchase once (kind + ref is unique). The browser event is queued only when the
     * buyer paid themselves — not for a package an admin assigned to them. A gateway webhook has no
     * signed-in user at all: that is the buyer's own payment too.
     *
     * @param int $userid buyer
     * @param string $kind one of KINDS
     * @param int $amountminor amount paid, minor units (piastres / halalas / cents)
     * @param string $currency ISO code, e.g. EGP
     * @param string $ref unique reference within the kind (transaction / purchase id)
     * @param bool $byuser the buyer did it (queues the browser purchase event)
     * @return bool false when already recorded, free, or invalid
     */
    public static function record_purchase(int $userid, string $kind, int $amountminor, string $currency,
            string $ref, bool $byuser): bool {
        global $DB;
        $currency = strtoupper(trim($currency));
        if ($userid <= 0 || $amountminor <= 0 || $ref === '' || !in_array($kind, self::KINDS, true)
                || !preg_match('/^[A-Z]{3}$/', $currency)) {
            return false;
        }
        $ref = \core_text::substr($ref, 0, 100);
        if ($DB->record_exists(self::TABLE, ['kind' => $kind, 'ref' => $ref])) {
            return false;
        }
        $DB->insert_record(self::TABLE, (object) [
            'userid' => $userid,
            'kind' => $kind,
            'amount_minor' => $amountminor,
            'currency' => $currency,
            'ref' => $ref,
            'timecreated' => time(),
        ]);
        $webhook = !isloggedin() && (!CLI_SCRIPT || (defined('PHPUNIT_TEST') && PHPUNIT_TEST));
        if ($byuser || $webhook) {
            queue::add($userid, 'purchase', $kind . '-' . $ref, [
                'transaction_id' => $kind . '-' . $ref,
                'value' => round($amountminor / 100, 2),
                'currency' => $currency,
            ] + self::item($kind, $ref));
        }
        return true;
    }

    /**
     * Record a purchase made by the current user if they are the buyer (helper for payment plugins).
     *
     * @param int $userid buyer
     * @param string $kind
     * @param float $amountmajor amount in major units (e.g. 150.50 EGP)
     * @param string $currency
     * @param string $ref
     * @return bool
     */
    public static function record_purchase_major(int $userid, string $kind, float $amountmajor, string $currency,
            string $ref): bool {
        global $USER;
        return self::record_purchase($userid, $kind, (int) round($amountmajor * 100), $currency, $ref,
            isset($USER->id) && (int) $USER->id === $userid);
    }

    /**
     * What a recorded purchase bought.
     *
     * @param string $kind one of KINDS
     * @param string $ref the purchase reference
     * @return array {item_id, item_name}, or [] when unknown
     */
    private static function item(string $kind, string $ref): array {
        global $DB;
        try {
            if ($kind === 'flex' && class_exists('\local_nit_flex\api\purchase')) {
                $p = $DB->get_record_sql('SELECT k.id, k.name FROM {nit_package_purchase} p
                    JOIN {nit_package} k ON k.id = p.packageid WHERE p.id = ?', [(int) $ref]);
                return $p ? self::item_data('package', (int) $p->id, $p->name) : [];
            }
            if ($kind === 'subscription' && class_exists('\local_nit_subscriptions\subscription_purchase_manager')) {
                $s = $DB->get_record_sql('SELECT s.id, s.name FROM {nit_sub_purchase} p
                    JOIN {nit_subscription} s ON s.id = p.subscriptionid WHERE p.id = ?', [(int) $ref]);
                return $s ? self::item_data('subscription', (int) $s->id, $s->name) : [];
            }
            if ($kind === 'course' && ctype_digit($ref) && class_exists('\local_payments\manager')) {
                $tx = $DB->get_record('local_payments_transactions', ['id' => (int) $ref], 'id, metadata');
                return $tx ? self::transaction_item($tx) : [];
            }
            // Bought from the wallet (local_nit_finance): fin-<purchase id>-<time>.
            if ($kind === 'course' && preg_match('/^fin-(\d+)-\d+$/', $ref, $m)
                    && class_exists('\local_nit_finance\local\purchases')) {
                $p = $DB->get_record('nit_purchase', ['id' => (int) $m[1]], 'id, itemtype, itemid');
                if ($p && $p->itemtype === 'cm') {
                    $cm = get_coursemodule_from_id('', (int) $p->itemid);
                    return $cm ? self::item_data('lesson', (int) $cm->id, $cm->name) : [];
                }
                $name = $p ? $DB->get_field('course', 'fullname', ['id' => $p->itemid]) : false;
                return $name !== false ? self::item_data('course', (int) $p->itemid, $name) : [];
            }
        } catch (\Throwable $e) {
            debugging('local_nit_analytics: item not found: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return [];
    }

    /**
     * What a local_payments transaction is for.
     *
     * @param \stdClass $transaction with metadata
     * @return array {item_id, item_name}, or [] for a wallet top-up (its item id is the user) or unknown
     */
    public static function transaction_item(\stdClass $transaction): array {
        $meta = json_decode((string) $transaction->metadata, true) ?: [];
        $type = (string) ($meta['item_type'] ?? '');
        if (!in_array($type, ['course', 'package', 'subscription'], true) || empty($meta['item_id'])) {
            return [];
        }
        return self::item_data($type, (int) $meta['item_id'], (string) ($meta[$type . '_name'] ?? ''));
    }

    /**
     * The item fields of an event.
     *
     * @param string $type course | lesson | package | subscription
     * @param int $id
     * @param string $name
     * @return array
     */
    private static function item_data(string $type, int $id, string $name): array {
        return ['item_id' => $type . '-' . $id, 'item_name' => format_string($name, true,
            ['context' => \context_system::instance(), 'escape' => false])];
    }

    /**
     * A course payment completed (local_payments).
     *
     * @param \core\event\base $event \local_payments\event\payment_completed
     * @return void
     */
    public static function payment_completed(\core\event\base $event): void {
        try {
            $other = $event->other ?? [];
            self::record_purchase((int) $event->userid, 'course', (int) round(((float) ($other['amount'] ?? 0)) * 100),
                (string) ($other['currency'] ?? ''), (string) $event->objectid, true);
        } catch (\Throwable $e) {
            debugging('local_nit_analytics: could not record course purchase: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
