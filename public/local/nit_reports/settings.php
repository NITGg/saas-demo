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
 * Admin tree: Site administration → Plugins → Local plugins → Reports.
 *
 * @package    local_nit_reports
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig || has_capability('local/nit_reports:view', context_system::instance())) {
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_nit_reports',
        get_string('reports', 'local_nit_reports'),
        new moodle_url('/local/nit_reports/index.php'),
        'local/nit_reports:view'
    ));
}

if ($hassiteconfig) {
    $reportsettings = new admin_settingpage('local_nit_reports_settings', get_string('reportsettings', 'local_nit_reports'));
    $reportsettings->add(new admin_setting_configtextarea('local_nit_reports/testemails',
        get_string('testemails', 'local_nit_reports'), get_string('testemails_desc', 'local_nit_reports'),
        \local_nit_reports\report\funnel::TESTEMAILS, PARAM_RAW_TRIMMED));
    $ADMIN->add('localplugins', $reportsettings);
}

// Site administration → Local plugins: keep our pages in the agreed order.
if (class_exists('\local_academy\local\admin_order')) {
    \local_academy\local\admin_order::apply($ADMIN);
}
