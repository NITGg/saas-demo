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
 * Settings.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_nit_leads', new lang_string('pluginname', 'local_nit_leads'));
    $settings->add(new admin_setting_configcheckbox('local_nit_leads/enabled',
        new lang_string('enabled', 'local_nit_leads'), new lang_string('enabled_desc', 'local_nit_leads'), 0));
    $settings->add(new admin_setting_configduration('local_nit_leads/delay',
        new lang_string('delay', 'local_nit_leads'), new lang_string('delay_desc', 'local_nit_leads'), DAYSECS));
    $settings->add(new \local_nit_assistant\admin\setting_secret('local_nit_leads/hubspotkey',
        new lang_string('hubspotkey', 'local_nit_leads'), new lang_string('hubspotkey_desc', 'local_nit_leads'), ''));
    $settings->add(new admin_setting_configtext('local_nit_leads/hubspotsource',
        new lang_string('hubspotsource', 'local_nit_leads'), new lang_string('hubspotsource_desc', 'local_nit_leads'),
        '', PARAM_ALPHANUMEXT));
    $ADMIN->add('localplugins', $settings);
}
