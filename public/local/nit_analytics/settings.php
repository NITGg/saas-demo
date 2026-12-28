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
 * Admin settings: tracker ids, and the sign-ups-by-source report.
 *
 * @package    local_nit_analytics
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_nit_analytics', get_string('pluginname', 'local_nit_analytics'));
    if ($ADMIN->fulltree) {
        // The same formats as tracker::ID_PATTERNS, or empty (admin settings take no regex flags).
        foreach ([
            'gtm_id' => '/^([Gg][Tt][Mm]-[A-Za-z0-9]{4,12})?$/',
            'ga4_id' => '/^([Gg]-[A-Za-z0-9]{4,20})?$/',
            'meta_pixel_id' => '/^([0-9]{6,20})?$/',
        ] as $key => $pattern) {
            $settings->add(new admin_setting_configtext('local_nit_analytics/' . $key,
                get_string($key, 'local_nit_analytics'), get_string($key . '_desc', 'local_nit_analytics'),
                '', $pattern, 24));
        }
        $settings->add(new admin_setting_configtext('local_nit_analytics/egp_per_usd',
            get_string('egp_per_usd', 'local_nit_analytics'), get_string('egp_per_usd_desc', 'local_nit_analytics'),
            '50', PARAM_FLOAT, 8));
        $settings->add(new admin_setting_configcheckbox('local_nit_analytics/trackadmins',
            get_string('trackadmins', 'local_nit_analytics'), get_string('trackadmins_desc', 'local_nit_analytics'), 0));
    }
    $ADMIN->add('localplugins', $settings);
}

$ADMIN->add('reports', new admin_externalpage(
    'local_nit_analytics_report',
    get_string('funnelreport', 'local_nit_analytics'),
    new moodle_url('/local/nit_analytics/report.php'),
    'local/nit_analytics:viewreport'
));
$ADMIN->add('reports', new admin_externalpage(
    'local_nit_analytics_links',
    get_string('linksheading', 'local_nit_analytics'),
    new moodle_url('/local/nit_analytics/links.php'),
    'local/nit_analytics:viewreport'
));
