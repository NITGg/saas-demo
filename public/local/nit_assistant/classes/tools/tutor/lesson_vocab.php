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
namespace local_nit_assistant\tools\tutor;

use local_nit_assistant\chat\access;
use local_nit_assistant\tools\context;
use local_nit_assistant\tools\tool;
use local_nit_assistant\tutor\learner;
use local_nit_assistant\tutor\vocabulary;

/**
 * Looks a word up in the glossary of the course the learner is in, so the
 * answer matches what the teacher taught.
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lesson_vocab extends tool {
    /** Words listed when nothing matches. */
    private const LISTED = 40;

    /**
     * {@inheritDoc}
     */
    public function name(): string {
        return 'lesson_vocab';
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string {
        return 'The words taught in this course, from its glossary: Arabic, vowelled form, transliteration, English '
            . 'and an example, with the lesson each belongs to. Pass a word (Arabic, English or transliteration) '
            . 'before you explain or translate it. If nothing matches it returns the words taught up to the '
            . 'learner\'s lesson: use those for examples and exercises.';
    }

    /**
     * {@inheritDoc}
     */
    public function modes(): array {
        return ['tutor'];
    }

    /**
     * {@inheritDoc}
     */
    public function schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                'lesson' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Prefer this lesson'],
            ],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function run(context $ctx, array $input): array {
        if (!access::can_study($ctx->userid, $ctx->courseid)) {
            return self::fail('not_authorized', 'The user is not in this course.');
        }
        $entries = vocabulary::entries($ctx->courseid, $ctx->userid);
        $reached = learner::lesson($ctx->userid, $ctx->courseid);
        $inlesson = array_filter($entries, static fn(array $e): bool => $e['lesson'] === ($input['lesson'] ?? null));
        // A lesson the word is not in must not make it look untaught: search the whole course then.
        $found = vocabulary::search($inlesson, $input['query']) ?: vocabulary::search($entries, $input['query']);
        if ($found) {
            // Said outright: left to compare the numbers itself, the model called lesson 1 words "later".
            return self::ok(['entries' => array_map(static fn(array $e): array => $e + [
                'already_taught' => $e['lesson'] === null || $e['lesson'] <= $reached,
            ], $found)]);
        }
        $known = array_filter($entries, static fn(array $e): bool => $e['lesson'] === null || $e['lesson'] <= $reached);
        return self::ok([
            'entries' => [],
            'note' => 'Not in the course glossary: say it is not a word from their lessons yet.',
            'words_taught' => array_slice(array_map(
                static fn(array $e): string => ($e['vowelled'] ?: $e['ar']) . ' = ' . $e['en'],
                array_values($known)
            ), 0, self::LISTED),
        ]);
    }
}
