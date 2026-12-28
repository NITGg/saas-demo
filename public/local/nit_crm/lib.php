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
 * Callbacks.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * The learner's own choice about WhatsApp.
 *
 * @return array
 */
function local_nit_crm_user_preferences(): array {
    return [
        \local_nit_crm\whatsapp::PREF_CONSENT => [
            'type' => PARAM_INT,
            'null' => NULL_NOT_ALLOWED,
            'default' => 0,
            'choices' => [0, 1],
            'permissioncallback' => [core_user::class, 'is_current_user'],
        ],
    ];
}

/**
 * Puts that choice among the user's preferences, once the academy has a WhatsApp number.
 *
 * @param navigation_node $navigation
 * @param stdClass $user
 * @param context $usercontext
 * @param stdClass $course
 * @param context $coursecontext
 */
function local_nit_crm_extend_navigation_user_settings($navigation, $user, $usercontext, $course, $coursecontext): void {
    global $PAGE, $USER;
    if ($USER->id == $user->id && $PAGE->url->compare(new moodle_url('/user/preferences.php'), URL_MATCH_BASE)
            && \local_nit_assistant\whatsapp\cloud::config()) {
        $navigation->add(get_string('consent_title', 'local_nit_crm'), new moodle_url('/local/nit_crm/whatsapp.php'),
            navigation_node::TYPE_SETTING);
    }
}
