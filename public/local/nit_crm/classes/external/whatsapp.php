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

/**
 * Sends a WhatsApp template to a learner who agreed. Made for the "Webservice Function" step of tool_trigger.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whatsapp extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'The learner'),
            'template' => new external_value(PARAM_ALPHANUMEXT, 'Name of a template allowed in the settings'),
        ]);
    }

    /**
     * Sends the template.
     *
     * @param int $userid
     * @param string $template
     * @return array
     */
    public static function execute(int $userid, string $template): array {
        ['userid' => $userid, 'template' => $template] = self::validate_parameters(
            self::execute_parameters(), ['userid' => $userid, 'template' => $template]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        $user = learner::get($userid);
        return ['status' => $user ? \local_nit_crm\whatsapp::send($user, $template) : 'skipped'];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'sent, noconsent, nophone or skipped'),
        ]);
    }
}
