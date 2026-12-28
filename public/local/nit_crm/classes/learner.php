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

namespace local_nit_crm;

/**
 * Who counts as a learner.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner {
    /**
     * An account that may be put in HubSpot or written to. An id that never existed is an error.
     *
     * @param int $userid
     * @param int $courseid course the event is about, 0 for none; its teachers are not learners
     * @return \stdClass|null null for a guest, an administrator, a teacher, or a deleted or suspended account
     */
    public static function get(int $userid, int $courseid = 0): ?\stdClass {
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        if ($user->deleted || $user->suspended || isguestuser($user) || is_siteadmin($user)) {
            return null;
        }
        if ($courseid && has_capability('moodle/course:update', \context_course::instance($courseid), $user)) {
            return null;
        }
        return $user;
    }
}
