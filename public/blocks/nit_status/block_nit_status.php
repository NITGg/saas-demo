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

use block_nit_status\status;

/**
 * Academy status: numbers, newest accounts and integration checks, for admins.
 *
 * @package    block_nit_status
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_nit_status extends block_base {
    /** Dot colour per state: green, amber, red, grey. */
    private const DOTS = [status::OK => 'success', status::REACHABLE => 'success', status::WARNING => 'warning', status::ERROR => 'danger',
        status::NOTSETUP => 'warning', status::UNCHECKED => 'secondary', status::MISSING => 'secondary'];

    /**
     * Set the title.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_nit_status');
    }

    /**
     * Where it may be placed.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['my' => true, 'site-index' => true];
    }

    /**
     * The content; empty (so the block is not shown) without the capability.
     *
     * @return stdClass
     */
    public function get_content() {
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object) ['text' => '', 'footer' => ''];
        if (has_capability('block/nit_status:view', context_system::instance())) {
            $this->content->text = $this->tiles() . $this->registrations() . $this->integrations();
        }
        return $this->content;
    }

    /**
     * The number tiles, each linked to its report.
     *
     * @return string
     */
    private function tiles(): string {
        $s = static fn(string $id, $a = null): string => get_string($id, 'block_nit_status', $a);
        $reports = class_exists('\local_nit_reports\registry');
        $report = static fn(string $key, string $core): moodle_url => $reports
            ? new moodle_url('/local/nit_reports/index.php', ['report' => $key]) : new moodle_url($core);
        $n = status::numbers();
        $tiles = [
            [$n['learners'], $s('learners'), new moodle_url('/admin/user.php'), ''],
            [$n['enrolments'], $s('enrolments'), $report('students', '/course/management.php'), ''],
            [$n['completions'], $s('completions'), $report('courses', '/course/management.php'), ''],
        ];
        $revenue = status::revenue();
        if ($revenue !== null) {
            $sums = [];
            foreach ($revenue as $currency => $amount) {
                $sums[] = number_format($amount, 2) . ' ' . s($currency);
            }
            $tiles[] = [$sums ? implode('<br>', $sums) : '0', $s('revenue'), $report('sales', '/local/payments/report.php'),
                status::test_mode() ? html_writer::span($s('testmode'), 'badge bg-warning text-dark') : ''];
        }
        $html = '';
        foreach ($tiles as [$value, $label, $url, $badge]) {
            $html .= html_writer::link(
                $url,
                html_writer::div($value, 'h4 mb-1', ['dir' => 'auto']) . html_writer::div($label, 'small text-muted') . $badge,
                ['class' => 'border rounded p-3 flex-fill text-reset text-decoration-none']
            );
        }
        return html_writer::div($html, 'd-flex flex-wrap gap-2 mb-4');
    }

    /**
     * The newest accounts.
     *
     * @return string
     */
    private function registrations(): string {
        $rows = '';
        foreach (status::registrations() as $user) {
            $rows .= html_writer::tag(
                'li',
                html_writer::link(new moodle_url('/user/profile.php', ['id' => $user->id]), fullname($user))
                    . html_writer::span(userdate($user->timecreated, get_string('strftimedateshort', 'langconfig')), 'small text-muted'),
                ['class' => 'd-flex justify-content-between gap-3 py-1']
            );
        }
        return html_writer::tag('h6', get_string('registrations', 'block_nit_status'))
            . html_writer::tag('ul', $rows, ['class' => 'list-unstyled mb-4']);
    }

    /**
     * The integrations with their state.
     *
     * @return string
     */
    private function integrations(): string {
        global $OUTPUT;
        $s = static fn(string $id, $a = null): string => get_string($id, 'block_nit_status', $a);
        $links = [
            'poodll' => new moodle_url('/admin/settings.php', ['section' => 'filtersettingpoodll']),
            'moodleconnect' => new moodle_url('/admin/settings.php', ['section' => 'local_mc_plugin']),
            'kashier' => new moodle_url('/local/nit_reports/index.php', ['report' => 'sales']),
            'ai' => new moodle_url('/local/nit_assistant/usage.php'),
            'cron' => new moodle_url('/admin/tool/task/scheduledtasks.php'),
        ];
        $rows = '';
        foreach (status::integrations() as $id => $i) {
            $name = $s('int_' . $id);
            $linked = isset($links[$id]) && $i['state'] !== status::MISSING;
            $detail = $s('state_' . $i['state']);
            if ($i['note'] !== '') {
                $detail .= ' · ' . $s($i['note'], $i['time'] ? userdate($i['time'], get_string('strftimedatetimeshort', 'langconfig'))
                    : '');
            }
            $dot = html_writer::span('', 'd-inline-block rounded-circle bg-' . self::DOTS[$i['state']],
                ['style' => 'width:.7em;height:.7em', 'aria-hidden' => 'true']);
            $rows .= html_writer::tag(
                'li',
                html_writer::span($dot . ' ' . ($linked ? html_writer::link($links[$id], $name) : $name))
                    . html_writer::span($detail, 'small text-muted text-end'),
                ['class' => 'd-flex justify-content-between gap-3 py-1']
            );
        }
        return html_writer::tag('h6', $s('integrations')) . html_writer::tag('ul', $rows, ['class' => 'list-unstyled mb-2'])
            . $OUTPUT->single_button(new moodle_url('/blocks/nit_status/check.php'), $s('checknow'), 'post');
    }
}
