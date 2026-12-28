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

namespace local_nit_crm\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_nit_crm\learner;
use local_nit_crm\lifecycle;

/**
 * Tells HubSpot what a learner did. Made for the "Webservice Function" step of tool_trigger.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class event extends external_api {
    /** Events known. */
    private const EVENTS = ['registered', 'enrolled', 'paid', 'completed'];

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'event' => new external_value(PARAM_ALPHA, implode(', ', self::EVENTS)),
            'userid' => new external_value(PARAM_INT, 'The learner'),
            'courseid' => new external_value(PARAM_INT, 'The course; not needed for registered', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Handles the event.
     *
     * @param string $event
     * @param int $userid
     * @param int $courseid
     * @return array
     */
    public static function execute(string $event, int $userid, int $courseid = 0): array {
        ['event' => $event, 'userid' => $userid, 'courseid' => $courseid] = self::validate_parameters(
            self::execute_parameters(), ['event' => $event, 'userid' => $userid, 'courseid' => $courseid]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        if (!in_array($event, self::EVENTS, true)) {
            throw new \invalid_parameter_exception('Unknown event: ' . $event);
        }
        // A registration is not about a course: tool_trigger gives 0 there, or the site's own.
        $course = null;
        if ($event !== 'registered') {
            if ($courseid <= SITEID) {
                throw new \invalid_parameter_exception('This event needs a course');
            }
            $course = get_course($courseid);
        }
        $user = learner::get($userid, (int) ($course->id ?? 0));
        if (!$user) {
            return ['status' => 'skipped', 'stage' => '', 'dealid' => ''];
        }
        $row = (new lifecycle())->event($event, $user, $course);
        return ['status' => 'done', 'stage' => $row->stage, 'dealid' => $row->dealid];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'done, or skipped for staff, guests and closed accounts'),
            'stage' => new external_value(PARAM_ALPHA, 'Stage of the learner now'),
            'dealid' => new external_value(PARAM_ALPHANUMEXT, 'Deal in HubSpot'),
        ]);
    }
}
