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
 * Keeps HubSpot in step with learners: registered, paid, active, at risk, expiring, churned.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_nit_crm';
$plugin->version   = 2026122800;
$plugin->requires  = 2024100700;
$plugin->supported = [405, 502];
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.1.0';
$plugin->dependencies = [
    'local_nit_leads' => 2026122801, // Talks to HubSpot, and holds its key.
    'local_payments' => ANY_VERSION, // Who paid, and how much.
    'local_nit_subscriptions' => ANY_VERSION, // Subscriptions, and their own reminders.
    'local_nit_core' => ANY_VERSION, // Reads the encrypted secret.
    'local_nit_assistant' => ANY_VERSION, // WhatsApp, and the setting for secrets.
    'local_academy' => ANY_VERSION, // Rules for phone numbers.
];
