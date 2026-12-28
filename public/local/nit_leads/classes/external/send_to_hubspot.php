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

namespace local_nit_leads\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_nit_leads\hubspot;
use local_nit_leads\leads;

/**
 * Sends a lead to HubSpot. Made for the "Webservice Function" step of tool_trigger, so that the key stays in this plugin.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_to_hubspot extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'leadid' => new external_value(PARAM_INT, 'Lead: {objectid} of the event "Interested, did not buy"'),
        ]);
    }

    /**
     * Sends the lead.
     *
     * @param int $leadid
     * @return array
     */
    public static function execute(int $leadid): array {
        global $DB;
        ['leadid' => $leadid] = self::validate_parameters(self::execute_parameters(), ['leadid' => $leadid]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        return ['dealid' => hubspot::send($DB->get_record(leads::TABLE, ['id' => $leadid], '*', MUST_EXIST))];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['dealid' => new external_value(PARAM_ALPHANUMEXT, 'Deal in HubSpot')]);
    }
}
