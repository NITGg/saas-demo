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
 * Privacy provider: courses a learner showed interest in, and their wish not to be contacted.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_nit_leads\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_nit_leads\leads;

/**
 * Privacy provider: courses a learner showed interest in, and their wish not to be contacted.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {

    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(leads::TABLE, [
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'timeviewed' => 'privacy:metadata:timeviewed',
            'timecheckout' => 'privacy:metadata:timecheckout',
            'timesent' => 'privacy:metadata:timesent',
            'hubspotdeal' => 'privacy:metadata:hubspotdeal',
        ], 'privacy:metadata');
        $collection->add_user_preference(leads::PREF_STOP, 'privacy:metadata:stop');
        $collection->add_external_location_link('hubspot', [
            'email' => 'privacy:metadata:hubspot:email',
            'name' => 'privacy:metadata:hubspot:name',
            'course' => 'privacy:metadata:courseid',
        ], 'privacy:metadata:hubspot');
        return $collection;
    }

    public static function export_user_preferences(int $userid) {
        $value = get_user_preferences(leads::PREF_STOP, null, $userid);
        if ($value !== null) {
            writer::export_user_preference('local_nit_leads', leads::PREF_STOP, transform::yesno($value),
                get_string('privacy:metadata:stop', 'local_nit_leads'));
        }
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT ctx.id FROM {context} ctx JOIN {' . leads::TABLE . '} l ON l.courseid = ctx.instanceid
                              WHERE ctx.contextlevel = :level AND l.userid = :userid',
            ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        return $list;
    }

    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_COURSE) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {' . leads::TABLE . '} WHERE courseid = :courseid',
                ['courseid' => $context->instanceid]);
        }
    }

    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            $lead = $context->contextlevel == CONTEXT_COURSE ? $DB->get_record(leads::TABLE,
                ['userid' => $contextlist->get_user()->id, 'courseid' => $context->instanceid]) : false;
            if ($lead) {
                $time = static fn($value) => $value ? transform::datetime($value) : null;
                writer::with_context($context)->export_data([get_string('pluginname', 'local_nit_leads')], (object) [
                    'timeviewed' => $time($lead->timeviewed),
                    'timecheckout' => $time($lead->timecheckout),
                    'timesent' => $time($lead->timesent),
                    'hubspotdeal' => $lead->hubspotdeal,
                ]);
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->delete_records(leads::TABLE, ['courseid' => $context->instanceid]);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_COURSE) {
                $DB->delete_records(leads::TABLE,
                    ['userid' => $contextlist->get_user()->id, 'courseid' => $context->instanceid]);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_COURSE && $userlist->get_userids()) {
            [$in, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
            $DB->delete_records_select(leads::TABLE, "courseid = :courseid AND userid $in",
                $params + ['courseid' => $context->instanceid]);
        }
    }
}
