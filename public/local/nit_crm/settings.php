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
 * Settings.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_nit_crm', new lang_string('pluginname', 'local_nit_crm'));
    $settings->add(new admin_setting_configcheckbox('local_nit_crm/enabled',
        new lang_string('enabled', 'local_nit_crm'), new lang_string('enabled_desc', 'local_nit_crm'), 0));
    foreach (['inactivity_days', 'expiry_warning_days'] as $name) {
        $settings->add(new admin_setting_configtext('local_nit_crm/' . $name,
            new lang_string($name, 'local_nit_crm'), new lang_string($name . '_desc', 'local_nit_crm'), 3, '/^[1-9]\d{0,2}$/'));
    }
    $settings->add(new admin_setting_configcheckbox('local_nit_crm/customproperties',
        new lang_string('customproperties', 'local_nit_crm'), new lang_string('customproperties_desc', 'local_nit_crm'), 0));
    $settings->add(new \local_nit_assistant\admin\setting_secret('local_nit_crm/inboundsecret',
        new lang_string('inboundsecret', 'local_nit_crm'),
        new lang_string('inboundsecret_desc', 'local_nit_crm', $CFG->wwwroot . '/local/nit_crm/webhook.php'), ''));
    $settings->add(new admin_setting_configtext('local_nit_crm/whatsapptemplates',
        new lang_string('whatsapptemplates', 'local_nit_crm'), new lang_string('whatsapptemplates_desc', 'local_nit_crm'),
        'hello_world', '/^[a-z0-9_]+(:[A-Za-z_]+)?([\s,]+[a-z0-9_]+(:[A-Za-z_]+)?)*$|^$/', 60));
    $ADMIN->add('localplugins', $settings);
}
