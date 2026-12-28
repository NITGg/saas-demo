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

namespace local_nit_crm\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_nit_crm\inbound;
use local_nit_crm\lifecycle;
use local_nit_crm\whatsapp;

/**
 * Privacy provider. What HubSpot and Meta hold is deleted there, by the academy.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {

    /** Fields of each table that are shown. Those that begin with "time" are dates. */
    private const FIELDS = [
        lifecycle::TABLE => ['contactid', 'dealid', 'dealname', 'stage', 'timestage', 'timeidle', 'timeending', 'timechecked',
            'timecreated'],
        inbound::TABLE => ['command', 'courseid', 'result', 'timecreated'],
    ];

    public static function get_metadata(collection $collection): collection {
        foreach (self::FIELDS as $table => $fields) {
            $strings = ['userid' => 'privacy:metadata:userid'];
            foreach ($fields as $field) {
                $strings[$field] = 'privacy:metadata:' . $field;
            }
            $collection->add_database_table($table, $strings, 'privacy:metadata:' . $table);
        }
        $collection->add_user_preference(whatsapp::PREF_CONSENT, 'privacy:metadata:consent');
        $collection->add_external_location_link('hubspot', [
            'name' => 'privacy:metadata:hubspot:name',
            'email' => 'privacy:metadata:hubspot:email',
            'userid' => 'privacy:metadata:userid',
            'stage' => 'privacy:metadata:stage',
            'amount' => 'privacy:metadata:hubspot:amount',
            'level' => 'privacy:metadata:hubspot:level',
            'lastaccess' => 'privacy:metadata:hubspot:lastaccess',
            'timeending' => 'privacy:metadata:timeending',
        ], 'privacy:metadata:hubspot');
        $collection->add_external_location_link('whatsapp', ['phone' => 'privacy:metadata:whatsapp:phone'],
            'privacy:metadata:whatsapp');
        return $collection;
    }

    public static function export_user_preferences(int $userid) {
        $value = get_user_preferences(whatsapp::PREF_CONSENT, null, $userid);
        if ($value !== null) {
            writer::export_user_preference('local_nit_crm', whatsapp::PREF_CONSENT, transform::yesno($value),
                get_string('privacy:metadata:consent', 'local_nit_crm'));
        }
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        foreach (array_keys(self::FIELDS) as $table) {
            if ($DB->record_exists($table, ['userid' => $userid])) {
                $list->add_user_context($userid);
                break;
            }
        }
        return $list;
    }

    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_USER) {
            foreach (array_keys(self::FIELDS) as $table) {
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}} WHERE userid = :userid",
                    ['userid' => $context->instanceid]);
            }
        }
    }

    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_USER || $context->instanceid != $userid) {
                continue;
            }
            $data = [];
            foreach (self::FIELDS as $table => $fields) {
                foreach ($DB->get_records($table, ['userid' => $userid], 'id') as $row) {
                    $item = [];
                    foreach ($fields as $field) {
                        $item[$field] = str_starts_with($field, 'time') && $row->$field
                            ? transform::datetime($row->$field) : $row->$field;
                    }
                    $data[$table][] = $item;
                }
            }
            writer::with_context($context)->export_data([get_string('pluginname', 'local_nit_crm')], (object) $data);
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context->contextlevel == CONTEXT_USER) {
            self::delete((int) $context->instanceid);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_USER && $context->instanceid == $contextlist->get_user()->id) {
                self::delete((int) $context->instanceid);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_USER && in_array($context->instanceid, $userlist->get_userids())) {
            self::delete((int) $context->instanceid);
        }
    }

    /**
     * Deletes what we keep about a learner. A command stays, without the learner: its signature stops a replay.
     *
     * @param int $userid
     */
    private static function delete(int $userid): void {
        global $DB;
        $DB->delete_records(lifecycle::TABLE, ['userid' => $userid]);
        $DB->set_field(inbound::TABLE, 'userid', null, ['userid' => $userid]);
    }
}
