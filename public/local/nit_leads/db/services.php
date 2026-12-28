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
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_nit_leads_send_to_hubspot' => [
        'classname' => \local_nit_leads\external\send_to_hubspot::class,
        'description' => 'Sends a lead to HubSpot.',
        'type' => 'write',
        'capabilities' => 'moodle/site:config',
        // Moodle refuses functions with a login check in cron, where tool_trigger runs. The function checks
        // the capability itself, and is not open to AJAX.
        'loginrequired' => false,
        'ajax' => false,
    ],
];
