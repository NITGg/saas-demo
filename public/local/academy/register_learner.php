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
 * The language learner's sign-up page. Included by register.php when
 * local_academy/registrationform is "language"; never opened directly.
 *
 * @package    local_academy
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use local_academy\local\invalid_registration;
use local_academy\local\learner_registration;

$PAGE->set_pagelayout('login'); // The log-in page's design.
$PAGE->set_title(get_string('learner_title', 'local_academy'));

if (!\local_academy\local\registration::enabled()) {
    throw new \moodle_exception('err_registrationdisabled', 'local_academy');
}

$old = [];
$errors = [];
if (data_submitted()) {
    $raw = [];
    foreach (learner_registration::FIELDS as $name) {
        $raw[$name] = optional_param($name, '', PARAM_RAW);
    }
    $agreed = (bool) optional_param('agree', 0, PARAM_BOOL);
    try {
        if (!confirm_sesskey()) {
            throw new \moodle_exception('reg_sessionexpired', 'local_academy');
        }
        $newuser = learner_registration::register($raw, $agreed);
        if (empty($newuser->confirmed)) {
            $PAGE->set_title(get_string('emailconfirm'));
            echo $OUTPUT->header();
            echo $OUTPUT->render_from_template('local_academy/learner_confirm', [
                'message' => get_string('emailconfirmsent', '', s($newuser->email)),
                'homeurl' => (new moodle_url('/'))->out(false),
            ]);
            echo $OUTPUT->footer();
            die;
        }
        complete_user_login($newuser);
        redirect(new moodle_url('/'), get_string('reg_success', 'local_academy'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    } catch (invalid_registration $e) {
        $errors = $e->errors;
    } catch (\moodle_exception $e) {
        $errors = ['_form' => $e->getMessage()];
    }
    $old = learner_registration::clean($raw);
    unset($old['password']);
    $old['agree'] = $agreed;
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_academy/register_learner', learner_registration::template_data($old, $errors));
echo $OUTPUT->footer();
