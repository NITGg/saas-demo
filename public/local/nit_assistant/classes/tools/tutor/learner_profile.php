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

/**
 * The signed-in learner's level and the lesson they reached in the course they are in.
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class learner_profile extends tool {
    /**
     * {@inheritDoc}
     */
    public function name(): string {
        return 'learner_profile';
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string {
        return 'The learner\'s level (CEFR), course, the lesson they reached and the language they write in. '
            . 'It has no grades: for a grade, point them to the course\'s gradebook.';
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
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    /**
     * {@inheritDoc}
     */
    public function run(context $ctx, array $input): array {
        if (!access::can_study($ctx->userid, $ctx->courseid)) {
            return self::fail('not_authorized', 'The user is not in this course.');
        }
        return self::ok(learner::profile($ctx->userid, $ctx->courseid, $ctx->lang) + ['lang' => $ctx->lang]);
    }
}
