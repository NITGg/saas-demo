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
namespace local_nit_assistant\tutor;

use local_nit_assistant\tools\sales\helper;

/**
 * Where a learner is in a course: what the Arabic tutor may know about them.
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class learner {
    /** Level when the course has no cefr_level custom field. */
    public const DEFAULT_LEVEL = 'A1';

    /**
     * Level, course and lesson reached. No name, email or grade.
     *
     * @param int $userid
     * @param int $courseid a course the user may access (access::tutor_course())
     * @param string $lang ar | en
     * @return array ['level' => string, 'course' => string, 'lesson' => int, 'lessonname' => string]
     */
    public static function profile(int $userid, int $courseid, string $lang): array {
        $course = get_course($courseid);
        $lesson = self::lesson($userid, $courseid);
        $section = get_fast_modinfo($course, $userid)->get_section_info($lesson);
        return [
            'level' => self::level($courseid),
            'course' => helper::ml($course->fullname, $lang),
            'lesson' => $lesson,
            'lessonname' => $section ? helper::ml((string) $section->name, $lang) : '',
        ];
    }

    /**
     * The lesson reached: the highest section with an activity the user completed, 1 before that.
     *
     * @param int $userid
     * @param int $courseid
     * @return int
     */
    public static function lesson(int $userid, int $courseid): int {
        global $DB;
        return max(1, (int) $DB->get_field_sql(
            "SELECT MAX(s.section)
               FROM {course_modules_completion} c
               JOIN {course_modules} cm ON cm.id = c.coursemoduleid
               JOIN {course_sections} s ON s.id = cm.section
              WHERE cm.course = :course AND c.userid = :userid AND c.completionstate IN (1, 2) AND s.component IS NULL",
            ['course' => $courseid, 'userid' => $userid]
        ));
    }

    /**
     * The course's CEFR level (custom field cefr_level).
     *
     * @param int $courseid
     * @return string
     */
    private static function level(int $courseid): string {
        foreach (\core_course\customfield\course_handler::create()->get_instance_data($courseid, true) as $data) {
            if ($data->get_field()->get('shortname') === 'cefr_level') {
                $value = trim(strip_tags((string) $data->export_value()));
                return $value !== '' ? $value : self::DEFAULT_LEVEL;
            }
        }
        return self::DEFAULT_LEVEL;
    }
}
