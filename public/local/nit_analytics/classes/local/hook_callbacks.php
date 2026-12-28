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

namespace local_nit_analytics\local;

use local_nit_analytics\queue;
use local_nit_analytics\tracker;

/**
 * Output hooks: capture UTM on every page; the consent script with its events; the cookie banner.
 *
 * @package    local_nit_analytics
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {

    /**
     * Capture first-touch UTM, then add the consent script to <head>. Once the visitor has
     * answered, their waiting events go with it (accepted) or are dropped (refused).
     *
     * @param \core\hook\output\before_standard_head_html_generation $hook
     * @return void
     */
    public static function before_standard_head_html_generation(
            \core\hook\output\before_standard_head_html_generation $hook): void {
        global $PAGE, $SESSION, $USER;
        if (during_initial_install()) {
            return;
        }
        // Attribution is kept even without trackers or consent (server-side, no cookie), so the
        // funnel report still knows sign-up sources.
        if (isset($SESSION) && (!isloggedin() || isguestuser())) {
            tracker::capture($_GET, $_COOKIE, $SESSION);
        }
        if (!tracker::page_eligible((string) $PAGE->pagelayout, (string) $PAGE->pagetype)) {
            return;
        }
        $choice = tracker::consent_choice($_COOKIE);
        $events = [];
        if ($choice !== '' && isloggedin() && !isguestuser()) {
            try {
                $events = queue::flush((int) $USER->id, $choice === 'granted');
            } catch (\Throwable $e) {
                debugging('local_nit_analytics: could not read events: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $hook->add_html(tracker::head_html($events, (array) ($SESSION->local_nit_analytics_utm ?? []), $_COOKIE));
    }

    /**
     * Right after <body>: the cookie banner and the "Cookie settings" button (js/consent.js shows
     * the right one). Printed here, not in the footer: Boost-based themes put
     * footer HTML inside the hidden "?" popover, where nobody would see it.
     *
     * @param \core\hook\output\before_standard_top_of_body_html_generation $hook
     * @return void
     */
    public static function before_standard_top_of_body_html_generation(
            \core\hook\output\before_standard_top_of_body_html_generation $hook): void {
        global $PAGE;
        if (tracker::page_eligible((string) $PAGE->pagelayout, (string) $PAGE->pagetype)) {
            $hook->add_html($hook->renderer->render_from_template('local_nit_analytics/consent_banner', []));
        }
    }
}
