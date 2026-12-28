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
namespace local_nit_assistant\tutor;

/**
 * The words taught in a course, read from its glossary. pm/ih-cairo/setup/course-glossary.php
 * writes entries as concept + spans (nit-v-ar, nit-v-tr, nit-v-en, nit-v-ex, nit-v-exen, nit-v-note) in a category per
 * lesson ("Lesson 1"); an entry a teacher typed by hand is returned with its plain definition.
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class vocabulary {
    /** Most entries read from a course. */
    private const MAX = 1000;

    /**
     * All approved entries of the glossaries this user can see in the course.
     *
     * @param int $courseid
     * @param int $userid
     * @return array list of ['lesson' => ?int, 'ar', 'vowelled', 'translit', 'en', 'example', 'example_en', 'note']
     */
    public static function entries(int $courseid, int $userid): array {
        global $DB;
        $ids = [];
        foreach (get_fast_modinfo($courseid, $userid)->get_instances_of('glossary') as $cm) {
            if ($cm->uservisible) {
                $ids[] = (int) $cm->instance;
            }
        }
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT e.id, e.concept, e.definition,
                    (SELECT MIN(gc.name)
                       FROM {glossary_entries_categories} ec
                       JOIN {glossary_categories} gc ON gc.id = ec.categoryid
                      WHERE ec.entryid = e.id) AS category
               FROM {glossary_entries} e
              WHERE e.glossaryid {$insql} AND e.approved = 1
           ORDER BY e.id",
            $params,
            0,
            self::MAX
        );
        $out = [];
        foreach ($rows as $r) {
            $field = static fn(string $class): string => preg_match(
                '~<span[^>]*class="' . $class . '"[^>]*>(.*?)</span>~su',
                $r->definition,
                $m
            ) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5)) : '';
            $en = $field('nit-v-en');
            $out[] = [
                'lesson' => preg_match('/\d+/', (string) $r->category, $m) ? (int) $m[0] : null,
                'ar' => $r->concept,
                'vowelled' => $field('nit-v-ar'),
                'translit' => $field('nit-v-tr'),
                'en' => $en !== '' ? $en : trim(html_to_text($r->definition, 0, false)),
                'example' => $field('nit-v-ex'),
                'example_en' => $field('nit-v-exen'),
                'note' => $field('nit-v-note'),
            ];
        }
        return $out;
    }

    /**
     * The entries that match a word or phrase, best first.
     *
     * @param array $entries from entries()
     * @param string $query Arabic (vowelled or not), English or transliteration
     * @param int $max
     * @return array
     */
    public static function search(array $entries, string $query, int $max = 5): array {
        $words = self::words($query);
        foreach ($words as $w) {
            if (preg_match('/^و(?:ال)?(\p{Arabic}{2,})$/u', $w, $m)) {
                $words[] = $m[1]; // "and" is written joined to the next word.
            }
        }
        $scored = [];
        foreach ($entries as $i => $e) {
            $headwords = self::words("{$e['ar']} {$e['vowelled']} {$e['en']} {$e['translit']}");
            $example = self::words("{$e['example']} {$e['example_en']} {$e['note']}");
            $score = 0;
            foreach ($words as $w) {
                $score += in_array($w, $headwords, true) ? 3 : (in_array($w, $example, true) ? 1 : 0);
            }
            if ($score) {
                $scored[$i] = $score;
            }
        }
        arsort($scored); // Stable: equal scores keep the course's order.
        return array_map(static fn(int $i): array => $entries[$i], array_slice(array_keys($scored), 0, $max));
    }

    /**
     * Words of a text in a comparable form: no vowel marks or accents, one shape of alef, ya and
     * ta marbuta, no Arabic article, lower case, without very common English words.
     *
     * @param string $text
     * @return string[]
     */
    private static function words(string $text): array {
        // Decomposed, every vowel mark, hamza seat and Latin accent is a mark (Mn) of its own.
        $text = preg_replace('/\p{Mn}|[ʿʾـ]/u', '', \Normalizer::normalize($text, \Normalizer::FORM_D));
        $text = strtr(\core_text::strtolower($text), ['ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_map(static fn(string $w): string => preg_replace('/^ال(?=\p{Arabic}{2})/u', '', $w), $words);
        return array_values(array_unique(array_diff($words, ['a', 'an', 'the', 'in', 'at', 'to', 'is', 'of', 'i', 'am', 'm', 'f'])));
    }
}
