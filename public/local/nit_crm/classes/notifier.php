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
 * Messages to learners, in their language and by the channels they chose.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /**
     * Invites a learner who stays away to go on where they stopped.
     *
     * @param int $userid
     */
    public static function idle(int $userid): void {
        self::send($userid, 'comeback', static function () use ($userid): array {
            return self::next_step($userid);
        });
    }

    /**
     * Tells a learner that their access ends soon.
     *
     * @param int $userid
     * @param int $end
     */
    public static function ending(int $userid, int $end): void {
        self::send($userid, 'ending', static function (\stdClass $user) use ($end): array {
            return [userdate($end, get_string('strftimedaydate', 'langconfig'), \core_date::get_user_timezone($user)),
                new \moodle_url('/my/courses.php')];
        });
    }

    /**
     * Sends one message.
     *
     * @param int $userid
     * @param string $name message provider, and start of its strings
     * @param callable $details gives the text for {$a} and the link; called in the learner's language
     */
    private static function send(int $userid, string $name, callable $details): void {
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        $old = force_current_language($user->lang ?: get_newuser_language());
        try {
            [$about, $url] = $details($user);
            $body = get_string($name . '_body', 'local_nit_crm', $about);
            $link = get_string($name . '_link', 'local_nit_crm');

            $message = new \core\message\message();
            $message->component = 'local_nit_crm';
            $message->name = $name;
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = get_string($name . '_subject', 'local_nit_crm', $about);
            $message->fullmessage = $body . "\n\n" . $link . ': ' . $url->out(false);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = \html_writer::tag('p', s($body))
                . \html_writer::tag('p', \html_writer::link($url, $link));
            $message->smallmessage = $body;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $link;
            message_send($message);
        } finally {
            force_current_language($old);
        }
    }

    /**
     * The first activity a learner has not completed, in the course they opened last.
     *
     * @param int $userid
     * @return array its name and address; the course's when no activity is left
     */
    private static function next_step(int $userid): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $done = $DB->get_records_select_menu('course_completions', 'userid = ? AND timecompleted > 0', [$userid], '',
            'course, timecompleted');
        $courses = array_diff_key(enrol_get_users_courses($userid, true, 'enablecompletion'), $done);
        if (!$courses) {
            return [format_string(get_site()->fullname), new \moodle_url('/my/courses.php')];
        }
        $seen = $DB->get_records_menu('user_lastaccess', ['userid' => $userid], 'timeaccess DESC', 'courseid, timeaccess');
        $courseid = array_key_first(array_intersect_key($seen, $courses)) ?? array_key_first($courses);

        $course = get_course($courseid);
        $completion = new \completion_info($course);
        foreach (get_fast_modinfo($course, $userid)->get_cms() as $cm) {
            if ($cm->uservisible && $cm->url && $cm->is_visible_on_course_page() && $completion->is_enabled($cm)
                    && $completion->get_data($cm, false, $userid)->completionstate == COMPLETION_INCOMPLETE) {
                return [html_to_text($cm->get_formatted_name(), 0, false), $cm->url];
            }
        }
        $name = format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]);
        return [html_to_text($name, 0, false), new \moodle_url('/course/view.php', ['id' => $course->id])];
    }
}
