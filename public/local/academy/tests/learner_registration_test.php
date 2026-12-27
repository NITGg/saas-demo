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

namespace local_academy;

use local_academy\local\invalid_registration;
use local_academy\local\learner_registration;
use local_academy\local\registration;

/**
 * Tests for the short sign-up form of a language academy.
 *
 * @package    local_academy
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_academy\local\learner_registration
 */
final class learner_registration_test extends \advanced_testcase {

    /**
     * A complete, valid submission.
     *
     * @return array
     */
    private function valid(): array {
        return ['firstname' => 'Tom', 'lastname' => 'Reed', 'email' => 'Tom.Reed@Example.com',
            'password' => 'Test@1234', 'nativelanguage' => 'fr', 'level' => 'A1'];
    }

    /**
     * Saved profile answers of a user: shortname => text.
     *
     * @param int $userid
     * @return array
     */
    private function answers(int $userid): array {
        global $DB;
        return $DB->get_records_sql_menu('SELECT f.shortname, d.data FROM {user_info_data} d
            JOIN {user_info_field} f ON f.id = d.fieldid WHERE d.userid = ? ORDER BY f.shortname', [$userid]);
    }

    public function test_school_form_stays_the_default(): void {
        $this->resetAfterTest();
        $this->assertFalse(learner_registration::active());
        set_config('registrationform', 'school', 'local_academy');
        $this->assertFalse(learner_registration::active());
        set_config('registrationform', 'language', 'local_academy');
        $this->assertTrue(learner_registration::active());
    }

    public function test_register_saves_the_answers_and_waits_for_the_email(): void {
        $this->resetAfterTest();
        set_config('registrationform', 'language', 'local_academy');
        set_config('registerauth', 'email');
        $sink = $this->redirectEmails();

        $user = learner_registration::register($this->valid(), true);

        $this->assertSame('tom.reed@example.com', $user->email);
        $this->assertSame('tom.reed@example.com', $user->username);
        $this->assertSame('', $user->phone1);
        $this->assertEquals(0, $user->confirmed);
        $this->assertTrue(validate_internal_user_password($user, 'Test@1234'));
        $answers = $this->answers((int) $user->id);
        $this->assertSame('French', $answers['nativelanguage']);
        $this->assertStringContainsString('{mlang en}A1 · Beginner{mlang}', $answers['arabiclevel']);
        // No school question is asked or stored.
        $this->assertSame(['arabiclevel', 'nativelanguage'], array_keys(array_filter($answers, 'strlen')));
        $this->assertCount(1, $sink->get_messages());
        $this->assertSame(AUTH_CONFIRM_OK, get_auth_plugin('email')->user_confirm($user->username, $user->secret));
    }

    public function test_every_missing_answer_is_reported(): void {
        $this->resetAfterTest();
        $errors = learner_registration::validate(learner_registration::clean([]), false);
        $this->assertSame(['firstname', 'lastname', 'email', 'password', 'nativelanguage', 'level', 'agree'],
            array_keys($errors));
    }

    /**
     * One wrong answer gives one error, on its own field.
     *
     * @dataProvider wrong_answers
     * @param string $field
     * @param string $value
     */
    public function test_wrong_answers_are_refused(string $field, string $value): void {
        global $DB;
        $this->resetAfterTest();
        set_config('registrationform', 'language', 'local_academy');
        $this->getDataGenerator()->create_user(['email' => 'taken@example.com']);
        $before = $DB->count_records('user');
        try {
            learner_registration::register([$field => $value] + $this->valid(), true);
            $this->fail('accepted');
        } catch (invalid_registration $e) {
            $this->assertSame([$field], array_keys($e->errors));
        }
        $this->assertSame($before, $DB->count_records('user'));
    }

    /**
     * Wrong answers.
     *
     * @return array
     */
    public static function wrong_answers(): array {
        return [
            'digits in the name' => ['firstname', 'T0m'],
            'not an email' => ['email', 'tom@'],
            'email of another account' => ['email', 'TAKEN@example.com'],
            'weak password' => ['password', 'weak'],
            'language not in the list' => ['nativelanguage', 'zzz'],
            'level not in the list' => ['level', 'C9'],
        ];
    }

    public function test_a_one_letter_name_is_accepted(): void {
        $this->resetAfterTest();
        $data = learner_registration::clean(['lastname' => 'O'] + $this->valid());
        $this->assertSame([], learner_registration::validate($data, true));
    }

    public function test_closed_registration_is_refused(): void {
        $this->resetAfterTest();
        set_config('registration', 0, 'local_academy');
        $this->expectExceptionMessage(get_string('err_registrationdisabled', 'local_academy'));
        learner_registration::register($this->valid(), true);
    }

    public function test_the_per_address_limit_counts_learners_too(): void {
        $this->resetAfterTest();
        set_config('registrationform', 'language', 'local_academy');
        for ($i = 0; $i < registration::MAX_PER_HOUR; $i++) {
            registration::throttle();
        }
        $this->expectExceptionMessage(get_string('err_toomanyregistrations', 'local_academy'));
        learner_registration::register($this->valid(), true);
    }

    public function test_profile_fields_are_made_once_and_only_for_the_language_form(): void {
        global $DB;
        $this->resetAfterTest();
        $count = fn(): int => $DB->count_records_select('user_info_field', "shortname IN ('nativelanguage', 'arabiclevel')");
        learner_registration::ensure_fields();
        $this->assertSame(0, $count());
        set_config('registrationform', 'language', 'local_academy');
        learner_registration::ensure_fields();
        learner_registration::ensure_fields();
        $this->assertSame(2, $count());
    }

    public function test_form_keeps_the_answers_but_never_the_password(): void {
        $this->resetAfterTest();
        $data = learner_registration::template_data($this->valid() + ['agree' => true], ['email' => 'Bad']);
        $inputs = array_column($data['inputs'], null, 'name');
        $this->assertSame('Tom', $inputs['firstname']['value']);
        $this->assertSame('', $inputs['password']['value']);
        $this->assertSame('Bad', $inputs['email']['error']);
        $this->assertTrue($data['agreed']);
        $selected = array_filter($data['selects'][0]['options'], fn(array $o): bool => $o['selected']);
        $this->assertSame(['fr'], array_column($selected, 'value'));
    }
}
