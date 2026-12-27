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
namespace local_nit_assistant\chat;

use local_nit_assistant\config;
use local_nit_assistant\runtime\state;

/**
 * Tutor chats keep no message text in the database unless the academy turns
 * that on (tutor_logbodies): the row stays (time, tokens, model) with empty
 * content, and the text the model needs to follow the conversation lives in a
 * cache that expires (db/caches.php, tutorchat). Messages for a team member,
 * and theirs, are always kept — somebody has to read them.
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bodies {
    /** Text of an idle tutor chat is dropped after this long (seconds). */
    public const TTL = 2 * HOURSECS;

    /**
     * Is the text of this conversation's messages stored?
     *
     * @param \stdClass $conv needs mode and status
     * @return bool
     */
    public static function kept(\stdClass $conv): bool {
        return $conv->mode !== 'tutor' || ($conv->status ?? state::OPEN) !== state::OPEN || config::tutor_logs_bodies();
    }

    /**
     * Remember a message's text for the rest of the chat.
     *
     * @param int $convid
     * @param int $messageid
     * @param string $text
     * @return void
     */
    public static function remember(int $convid, int $messageid, string $text): void {
        $cache = self::cache();
        $cache->set($convid, [$messageid => $text] + ($cache->get($convid) ?: []));
    }

    /**
     * Put the remembered text into rows stored without it; rows whose text has expired are left out.
     *
     * @param int $convid
     * @param \stdClass[] $rows message rows with id and content
     * @return \stdClass[]
     */
    public static function fill(int $convid, array $rows): array {
        if (!array_filter($rows, static fn(\stdClass $r): bool => $r->content === '')) {
            return $rows;
        }
        $texts = self::cache()->get($convid) ?: [];
        foreach ($rows as $r) {
            if ($r->content === '') {
                $r->content = $texts[(int) $r->id] ?? '';
            }
        }
        return array_filter($rows, static fn(\stdClass $r): bool => $r->content !== '');
    }

    /**
     * Forget a conversation's text.
     *
     * @param int $convid
     * @return void
     */
    public static function forget(int $convid): void {
        self::cache()->delete($convid);
    }

    /**
     * Remove expired text (an expired cache entry nobody reads again would stay on disk).
     *
     * @param int $now
     * @return int conversations cleared
     */
    public static function cleanup(int $now): int {
        global $DB;
        $ids = $DB->get_fieldset_select(
            'local_nit_asst_conv',
            'id',
            "mode = 'tutor' AND lastmessageat < ? AND lastmessageat > ?",
            [$now - self::TTL, $now - WEEKSECS]
        );
        self::cache()->delete_many($ids);
        return count($ids);
    }

    /**
     * The cache.
     *
     * @return \cache
     */
    private static function cache(): \cache {
        return \cache::make('local_nit_assistant', 'tutorchat');
    }
}
