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
 * Stops follow-up messages, from the link in the message. No log-in: the link is signed.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$token = required_param('t', PARAM_ALPHANUMEXT);
$userid = \local_nit_leads\leads::user_of_token($token);

$PAGE->set_context(context_system::instance());
$PAGE->set_url('/local/nit_leads/stop.php', ['t' => $token]);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('stop_title', 'local_nit_leads'));

if (!$userid || !core_user::get_user($userid, 'id')) {
    throw new moodle_exception('stop_invalid', 'local_nit_leads');
}
// A button, not the link itself: mail scanners open links.
$done = optional_param('confirm', 0, PARAM_BOOL) && $_SERVER['REQUEST_METHOD'] === 'POST';
if ($done) {
    set_user_preference(\local_nit_leads\leads::PREF_STOP, 1, $userid);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('stop_title', 'local_nit_leads'));
if ($done) {
    echo $OUTPUT->notification(get_string('stop_done', 'local_nit_leads'), 'success');
} else {
    echo html_writer::tag('p', get_string('stop_text', 'local_nit_leads'));
    echo $OUTPUT->single_button(new moodle_url($PAGE->url, ['confirm' => 1]), get_string('stop_button', 'local_nit_leads'), 'post');
}
echo $OUTPUT->footer();
