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
 * Event: a learner showed interest in a course and did not buy it.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_nit_leads\event;

use local_nit_leads\leads;

/**
 * Event: a learner (relateduserid) showed interest in a course and did not buy it.
 *
 * Made for automations (tool_trigger, MoodleConnect), so "other" carries what a message needs.
 *
 * @property-read array $other {
 *      - string stage: viewed, or checkout when a payment was begun
 *      - string stagetext: the stage in words, Arabic and English (for staff)
 *      - string coursename: course name in the learner's language
 *      - string courseurl: the course page
 *      - string stopurl: lets the learner stop these messages
 * }
 */
class course_not_purchased extends \core\event\base {
    protected function init() {
        $this->data['objecttable'] = leads::TABLE;
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Builds the event for one lead.
     *
     * @param \stdClass $lead row of local_nit_leads
     * @return self
     */
    public static function create_from_lead(\stdClass $lead): self {
        $context = \context_course::instance($lead->courseid);
        $stage = $lead->timecheckout ? 'checkout' : 'viewed';
        $previous = force_current_language(\core_user::get_user($lead->userid, 'id, lang', MUST_EXIST)->lang);
        $name = format_string(get_course($lead->courseid)->fullname, true, ['context' => $context]);
        force_current_language($previous);
        return self::create([
            'context' => $context,
            'objectid' => $lead->id,
            'relateduserid' => $lead->userid,
            'other' => [
                'stage' => $stage,
                'stagetext' => implode(' · ', array_unique(array_map(static fn($lang) => get_string_manager()->get_string(
                    'stage_' . $stage, 'local_nit_leads', null, $lang), ['ar', 'en']))),
                'coursename' => $name,
                'courseurl' => (new \moodle_url('/local/academy/course.php', ['id' => $lead->courseid]))->out(false),
                'stopurl' => leads::stop_url((int) $lead->userid)->out(false),
            ],
        ]);
    }

    public static function get_name() {
        return get_string('event_course_not_purchased', 'local_nit_leads');
    }

    public function get_description() {
        return "The user with id '{$this->relateduserid}' showed interest in the course with id '{$this->courseid}' "
            . "(stage: {$this->other['stage']}) and did not buy it.";
    }

    public static function get_objectid_mapping() {
        return \core\event\base::NOT_MAPPED;
    }

    public static function get_other_mapping() {
        return false;
    }

    /**
     * Fields of "other" for MoodleConnect's mapping screen (local_mc_plugin\local\dynamic_inspector).
     *
     * @return array
     */
    public static function get_mc_other_fields(): array {
        return array_fill_keys(['stage', 'stagetext', 'coursename', 'courseurl', 'stopurl'], ['type' => 'string']);
    }
}
