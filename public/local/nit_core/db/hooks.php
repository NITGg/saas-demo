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
 * Hook callback registrations for local_nit_core.
 *
 * @package    local_nit_core
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook'     => \core\hook\output\before_standard_top_of_body_html_generation::class,
        'callback' => 'local_nit_core\hook\output_callbacks::add_welcome_panel',
        'priority' => 0,
    ],
    [
        'hook'     => \core\hook\output\before_standard_top_of_body_html_generation::class,
        'callback' => 'local_nit_core\hook\output_callbacks::add_course_edit_chips',
        'priority' => 0,
    ],
    [
        'hook'     => \core\hook\output\before_standard_top_of_body_html_generation::class,
        'callback' => 'local_nit_core\hook\output_callbacks::add_tool_trigger_modals',
        'priority' => 0,
    ],
];
