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

/**
 * Where a learner agrees to WhatsApp messages, or stops them.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new moodle_exception('noguest');
}
$url = new moodle_url('/local/nit_crm/whatsapp.php');
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('consent_title', 'local_nit_crm'));

$agree = optional_param('agree', null, PARAM_BOOL);
if ($agree !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    set_user_preference(\local_nit_crm\whatsapp::PREF_CONSENT, (int) $agree);
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$agreed = (bool) get_user_preferences(\local_nit_crm\whatsapp::PREF_CONSENT, 0);
$phone = \local_nit_crm\whatsapp::phone((string) $USER->phone1);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('consent_title', 'local_nit_crm'));
echo html_writer::tag('p', get_string($agreed ? 'consent_yes' : 'consent_no', 'local_nit_crm'));
echo html_writer::tag('p', $phone === '' ? get_string('consent_nophone', 'local_nit_crm')
    : get_string('consent_phone', 'local_nit_crm', html_writer::tag('bdi', s($phone), ['dir' => 'ltr'])));
echo $OUTPUT->single_button(new moodle_url($url, ['agree' => (int) !$agreed]),
    get_string($agreed ? 'consent_stop' : 'consent_agree', 'local_nit_crm'), 'post');
echo $OUTPUT->footer();
