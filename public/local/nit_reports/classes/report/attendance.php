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

namespace local_nit_reports\report;

use local_nit_reports\data;
use local_nit_reports\scope;

/**
 * Live attendance: who was really in the call, from the attendance log of the Jitsi rooms
 * (jitsi_presence), for the courses in scope — so a teacher sees their own courses.
 *
 * One row per live session (a room linked to a session of local_academysessions), or per room
 * and day for a room with no session. A session nobody entered has no log and is not here: the
 * managers' "Live lessons & attendance" report lists every planned session. The rooms of private
 * lessons are left out, as the course that holds them is shared by all teachers.
 *
 * Expected: the students invited to the session; for a room with no session, the current
 * students of the course plus anyone else who came.
 *
 * @package    local_nit_reports
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attendance extends base {

    /** @var array|null the sessions, newest first (see sessions()) */
    private $sessions = null;

    public static function key(): string {
        return 'attendance';
    }

    public static function level(): string {
        return scope::TEACHING;
    }

    public static function available(): bool {
        global $DB;
        return $DB->get_manager()->table_exists('jitsi_presence');
    }

    public function columns(): array {
        return [
            'session' => self::str('col_session'),
            'course' => get_string('course'),
            'teacher' => self::str('col_teacher'),
            'start' => self::str('col_start'),
            'expected' => self::str('col_expected'),
            'attended' => self::str('col_attended'),
            'absent' => self::str('col_absent'),
            'avgminutes' => self::str('col_avgminutes'),
        ];
    }

    public function sortable(): array {
        return array_fill_keys(array_keys($this->columns()), true);
    }

    /**
     * The sessions matching the filters, newest first.
     *
     * @return \stdClass[] name, coursename, start, hosts (user ids), expected, attended, absent (numbers),
     *         seconds (average stay of the ones who attended)
     */
    private function sessions(): array {
        global $DB;
        if ($this->sessions !== null) {
            return $this->sessions;
        }
        $live = $DB->get_manager()->table_exists('academy_live_sessions');
        [$where, $params] = $this->course_where('j.course');
        [$period, $pparams] = $this->f->period_sql('p.joined_at');
        $params += $pparams + ['lessons' => (int) get_config('local_nit_lessons', 'lessons_courseid')];
        $name = $live ? "COALESCE(ls.title, j.name)" : 'j.name';
        $search = '1 = 1';
        if ($this->f->q !== '') {
            $search = $DB->sql_like($name, ':aq', false);
            $params['aq'] = '%' . $DB->sql_like_escape($this->f->q) . '%';
        }
        $rs = $DB->get_recordset_sql("SELECT p.id, p.jitsiid, p.userid, p.host, p.joined_at, p.last_seen, p.left_at,
                    j.course, $name AS name, c.fullname AS coursename, " . ($live ? 'ls.id' : 'NULL') . " AS sessionid
               FROM {jitsi_presence} p
               JOIN {jitsi} j ON j.id = p.jitsiid
               JOIN {course} c ON c.id = j.course "
            . ($live ? 'LEFT JOIN {academy_live_sessions} ls ON ls.jitsiid = j.id' : '') . "
              WHERE $where AND $period AND $search AND j.course <> :lessons
           ORDER BY p.joined_at, p.id", $params);
        $list = [];
        foreach ($rs as $r) {
            $key = $r->sessionid ? 's' . $r->sessionid
                : 'r' . $r->jitsiid . '-' . userdate((int) $r->joined_at, '%Y-%m-%d', 99, false);
            $list[$key] = $list[$key] ?? (object) ['name' => $r->name, 'coursename' => $r->coursename,
                'courseid' => (int) $r->course, 'sessionid' => (int) $r->sessionid, 'start' => (int) $r->joined_at,
                'hosts' => [], 'stay' => []];
            if ($r->host) {
                $list[$key]->hosts[(int) $r->userid] = (int) $r->userid;
            } else {
                // Still open: up to the last sign of life.
                $end = (int) $r->left_at ?: max((int) $r->last_seen, (int) $r->joined_at);
                $list[$key]->stay[(int) $r->userid] = ($list[$key]->stay[(int) $r->userid] ?? 0) + $end - (int) $r->joined_at;
            }
        }
        $rs->close();

        // Who was expected.
        $invited = $students = [];
        if ($ids = array_filter(array_map(fn($s) => $s->sessionid, $list))) {
            foreach ($DB->get_records_list('academy_session_students', 'sessionid', array_values($ids), '',
                    'id, sessionid, userid') as $r) {
                $invited[(int) $r->sessionid][(int) $r->userid] = true;
            }
        }
        if ($courses = array_values(array_unique(array_map(fn($s) => $s->courseid, $list)))) {
            [$in, $cparams] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED, 'ac');
            [$members, $mparams] = data::members_sql(data::student_roles(), "c.id $in", $cparams);
            $rs = $DB->get_recordset_sql($members, $mparams);
            foreach ($rs as $r) {
                $students[(int) $r->courseid][(int) $r->userid] = true;
            }
            $rs->close();
        }
        foreach ($list as $s) {
            $came = array_diff_key($s->stay, $s->hosts);
            if ($s->sessionid) {
                $expected = $invited[$s->sessionid] ?? [];
                $came = array_intersect_key($came, $expected);
            } else {
                $expected = ($students[$s->courseid] ?? []) + $came;
            }
            $s->expected = count($expected);
            $s->attended = count($came);
            $s->absent = $s->expected - $s->attended;
            $s->seconds = $came ? array_sum($came) / count($came) : 0;
        }
        $this->sessions = array_reverse(array_values($list));
        return $this->sessions;
    }

    public function summary(): array {
        $sessions = $this->sessions();
        $expected = array_sum(array_column($sessions, 'expected'));
        return [
            ['id' => 'card_sessions', 'label' => self::str('card_sessions'), 'value' => self::num(count($sessions))],
            ['id' => 'card_attendance', 'label' => self::str('card_attendance'), 'value' => $expected
                ? self::pct(100 * array_sum(array_column($sessions, 'attended')) / $expected) : '—'],
        ];
    }

    public function rows(int $page, int $perpage): array {
        $sessions = $this->sessions();
        $names = data::user_names(array_merge([], ...array_map(fn($s) => array_values($s->hosts), $sessions)));
        $rows = [];
        foreach ($sessions as $s) {
            $rows[] = [
                'session' => self::cname($s->name),
                'course' => self::cname($s->coursename),
                'teacher' => implode('، ', array_map(fn($id) => $names[$id] ?? '', $s->hosts)) ?: '—',
                'start' => self::date($s->start, true),
                'expected' => self::num($s->expected),
                'attended' => self::num($s->attended)
                    . ($s->expected ? ' (' . self::pct(100 * $s->attended / $s->expected) . ')' : ''),
                'absent' => self::num($s->absent),
                'avgminutes' => $s->attended ? self::str('minutes', (int) round($s->seconds / MINSECS)) : '—',
                '_sort' => ['start' => $s->start, 'expected' => $s->expected, 'attended' => $s->attended,
                    'absent' => $s->absent, 'avgminutes' => $s->seconds],
            ];
        }
        return $this->finish($rows, $page, $perpage);
    }
}
