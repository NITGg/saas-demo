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

/**
 * Web service functions.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Moodle refuses functions with a login check in cron, where tool_trigger runs. Both functions check the capability
// themselves, and are not open to AJAX.
$functions = [
    'local_nit_crm_event' => [
        'classname' => \local_nit_crm\external\event::class,
        'description' => 'Tells HubSpot that a learner registered, was enrolled, paid or completed a course.',
        'type' => 'write',
        'capabilities' => 'moodle/site:config',
        'loginrequired' => false,
        'ajax' => false,
    ],
    'local_nit_crm_whatsapp' => [
        'classname' => \local_nit_crm\external\whatsapp::class,
        'description' => 'Sends a WhatsApp template to a learner who agreed to it.',
        'type' => 'write',
        'capabilities' => 'moodle/site:config',
        'loginrequired' => false,
        'ajax' => false,
    ],
];
