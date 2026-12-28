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

namespace theme_nit\local;

/**
 * What the /my dashboard shows besides the course cards: a learner's coming dates, recordings to
 * make, recent grades and certificates; a teacher's courses with what is waiting for them. Always
 * the current user's own data (layout/mydashboard.php).
 *
 * @package    theme_nit
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dashboard {
    /** Rows shown in each panel. */
    private const MAX = 5;

    /** How far ahead "coming up" looks (seconds). */
    private const AHEAD = 30 * DAYSECS;

    /** Speaking activities: module => [attempts table, column with the activity, page where a teacher reviews]. */
    private const SPEAKING = [
        'solo' => ['solo_attempts', 'solo', '/mod/solo/grades.php'],
        'readaloud' => ['readaloud_attempt', 'readaloudid', '/mod/readaloud/grading.php'],
    ];

    /**
     * Dated things in the user's courses: live classes, deadlines, events.
     *
     * @param int[] $courseids the user's courses
     * @return array list of ['name', 'course', 'time', 'url']
     */
    public static function upcoming(array $courseids): array {
        global $CFG, $DB, $USER;
        if (!$courseids) {
            return [];
        }
        require_once($CFG->dirroot . '/calendar/lib.php');
        $groups = $DB->get_fieldset_select('groups_members', 'groupid', 'userid = ?', [$USER->id]);
        $events = calendar_get_legacy_events(time(), time() + self::AHEAD, (int) $USER->id, $groups ?: false, $courseids);
        usort($events, static fn($a, $b): int => $a->timestart <=> $b->timestart);
        $out = [];
        foreach (array_slice($events, 0, self::MAX) as $e) {
            $url = new \moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $e->timestart]);
            if (!empty($e->modulename) && !empty($e->instance)) {
                $cm = get_fast_modinfo($e->courseid)->get_instances_of($e->modulename)[$e->instance] ?? null;
                $url = $cm?->url ?? $url;
            }
            $out[] = ['name' => format_string($e->name), 'course' => self::course_name((int) $e->courseid),
                'time' => (int) $e->timestart, 'url' => $url->out(false)];
        }
        return $out;
    }

    /**
     * Speaking activities (Solo, ReadAloud) the user can open and has not recorded yet.
     *
     * @param int[] $courseids
     * @return array list of ['name', 'course', 'url']
     */
    public static function recordings_to_make(array $courseids): array {
        global $DB, $USER;
        $out = [];
        foreach ($courseids as $courseid) {
            foreach (self::SPEAKING as $mod => [$table, $column]) {
                foreach (get_fast_modinfo($courseid)->get_instances_of($mod) as $cm) {
                    if (count($out) >= self::MAX) {
                        return $out;
                    }
                    if ($cm->uservisible && !$DB->record_exists($table, [$column => $cm->instance, 'userid' => $USER->id])) {
                        $out[] = ['name' => $cm->get_formatted_name(), 'course' => self::course_name($courseid),
                            'url' => $cm->url->out(false)];
                    }
                }
            }
        }
        return $out;
    }

    /**
     * The user's newest grades that they may see.
     *
     * @param int[] $courseids
     * @return array list of ['name', 'course', 'grade', 'url']
     */
    public static function recent_grades(array $courseids): array {
        global $CFG, $DB, $USER;
        require_once($CFG->libdir . '/gradelib.php');
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT g.id
               FROM {grade_grades} g
               JOIN {grade_items} i ON i.id = g.itemid
               JOIN {course} c ON c.id = i.courseid
              WHERE g.userid = :userid AND g.finalgrade IS NOT NULL AND i.itemtype = 'mod' AND c.showgrades = 1
                AND i.courseid {$insql}
           ORDER BY g.timemodified DESC, g.id DESC",
            $params + ['userid' => $USER->id],
            0,
            self::MAX * 4
        );
        $out = [];
        foreach ($rows as $row) {
            $grade = \grade_grade::fetch(['id' => $row->id]);
            $item = $grade->load_grade_item();
            if ($grade->is_hidden() || count($out) >= self::MAX) {
                continue;
            }
            $out[] = [
                'name' => format_string($item->itemname),
                'course' => self::course_name((int) $item->courseid),
                'grade' => grade_format_gradevalue($grade->finalgrade, $item),
                'url' => (new \moodle_url('/grade/report/user/index.php', ['id' => $item->courseid]))->out(false),
            ];
        }
        return $out;
    }

    /**
     * The certificates of the user's courses, issued or not yet.
     *
     * @return array list of ['name', 'course', 'issued', 'url']
     */
    public static function certificates(): array {
        global $USER;
        if (!class_exists('\local_academy\api\courses')) {
            return [];
        }
        return array_map(static fn(array $c): array => [
            'name' => $c['name'], 'course' => $c['coursename'], 'issued' => $c['issued'],
            'url' => (new \moodle_url('/mod/customcert/view.php', ['id' => $c['cmid']]))->out(false),
        ], \local_academy\api\courses::my_certificates((int) $USER->id, ''));
    }

    /**
     * The courses the user teaches (may see everyone's grades in), with their activities to review.
     *
     * @return array list of ['name', 'url', 'learners', 'submissions', 'recordings', 'quizzes', 'reports']; each of the
     *               three lists holds ['name', 'section', 'count', 'url'], reports holds ['id' => string, 'url']
     */
    public static function teaching(): array {
        global $USER;
        $out = [];
        foreach (enrol_get_users_courses($USER->id, true, 'id, fullname, visible') as $course) {
            $context = \context_course::instance($course->id);
            if (!has_capability('moodle/grade:viewall', $context)) {
                continue;
            }
            $modinfo = get_fast_modinfo($course->id);
            $activities = static function (string $mod, callable $count, string $path, array $params = []) use ($modinfo): array {
                $list = [];
                foreach ($modinfo->get_instances_of($mod) as $cm) {
                    if ($cm->uservisible) {
                        $list[] = ['name' => $cm->get_formatted_name(), 'count' => $count((int) $cm->instance),
                            'section' => get_section_name($cm->course, $cm->sectionnum), // Two lessons may each have a "Lesson quiz".
                            'url' => (new \moodle_url($path, ['id' => $cm->id] + $params))->out(false)];
                    }
                }
                return $list;
            };
            $recordings = [];
            foreach (self::SPEAKING as $mod => [$table, $column, $path]) {
                $recordings = array_merge($recordings, $activities($mod, static fn(int $id): int
                    => self::attempts($table, $column, $id), $path));
            }
            $reports = [];
            if (has_capability('report/completion:view', $context)) {
                $reports[] = ['id' => 'completion', 'url' => new \moodle_url('/report/completion/index.php',
                    ['course' => $course->id])];
            }
            if (has_capability('report/progress:view', $context)) {
                $reports[] = ['id' => 'progress', 'url' => new \moodle_url('/report/progress/index.php',
                    ['course' => $course->id])];
            }
            if (get_capability_info('local/nit_reports:viewteaching') && has_capability('local/nit_reports:viewteaching', $context)) {
                $reports[] = ['id' => 'results', 'url' => new \moodle_url('/local/nit_reports/index.php',
                    ['courseid' => $course->id])];
            }
            $out[] = [
                'name' => self::course_name((int) $course->id),
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                'learners' => count_enrolled_users($context, 'mod/quiz:attempt', 0, true),
                'submissions' => $activities('assign', self::to_grade(...), '/mod/assign/view.php', ['action' => 'grading']),
                'recordings' => $recordings,
                'quizzes' => $activities('quiz', static fn(int $id): int => self::attempts('quiz_attempts', 'quiz', $id,
                    "AND a.preview = 0 AND a.state = 'finished'"), '/mod/quiz/report.php', ['mode' => 'overview']),
                'reports' => array_map(static fn(array $r): array => ['id' => $r['id'], 'url' => $r['url']->out(false)], $reports),
            ];
        }
        return $out;
    }

    /**
     * Submitted assignment work without a grade, or handed in again after it was graded.
     *
     * @param int $assignid
     * @return int
     */
    private static function to_grade(int $assignid): int {
        global $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(s.id)
               FROM {assign_submission} s
          LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid
                    AND g.attemptnumber = s.attemptnumber
              WHERE s.assignment = ? AND s.latest = 1 AND s.status = 'submitted'
                AND (g.id IS NULL OR g.grade IS NULL OR g.grade < 0 OR s.timemodified > g.timemodified)",
            [$assignid]
        );
    }

    /**
     * How many learners have an attempt at an activity.
     *
     * @param string $table
     * @param string $column
     * @param int $id
     * @param string $extra more SQL
     * @return int
     */
    private static function attempts(string $table, string $column, int $id, string $extra = ''): int {
        global $DB;
        return $DB->count_records_sql("SELECT COUNT(DISTINCT a.userid) FROM {{$table}} a WHERE a.{$column} = ? {$extra}", [$id]);
    }

    /**
     * A course's name for display.
     *
     * @param int $courseid
     * @return string
     */
    private static function course_name(int $courseid): string {
        return format_string(get_course($courseid)->fullname, true, ['context' => \context_course::instance($courseid)]);
    }
}
