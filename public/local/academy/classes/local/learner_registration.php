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

namespace local_academy\local;

defined('MOODLE_INTERNAL') || die();

/**
 * The short sign-up form of a language academy (local_academy/registrationform = language):
 * name, email, password, first language and Arabic level — no school or national ID questions.
 *
 * The account itself is created by {@see registration::create_account()}, so the
 * confirmation email, the username and the per-address limit are the same.
 *
 * @package    local_academy
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_registration {

    /** The form's fields in order, all required. */
    const FIELDS = ['firstname', 'lastname', 'email', 'password', 'nativelanguage', 'level'];

    /** Level code => [Arabic, English]. */
    const LEVELS = [
        'unknown' => ['لا أعرف بعد', 'Not sure yet'],
        'A1' => ['A1 · مبتدئ', 'A1 · Beginner'],
        'A2' => ['A2 · أساسي', 'A2 · Elementary'],
        'B1' => ['B1 · متوسط', 'B1 · Intermediate'],
    ];

    /** Profile fields the answers are saved in. */
    const PROFILE_LANGUAGE = 'nativelanguage';
    const PROFILE_LEVEL = 'arabiclevel';

    /**
     * Whether the website sign-up page uses this form.
     *
     * @return bool
     */
    public static function active(): bool {
        return get_config('local_academy', 'registrationform') === 'language';
    }

    /**
     * Languages to choose from: code => name in the page language, sorted by name.
     *
     * @return array<string, string>
     */
    public static function languages(): array {
        $out = [];
        foreach (get_string_manager()->get_list_of_languages(null, 'iso6391') as $code => $name) {
            $out[$code] = self::language_name((string) $name);
        }
        \core_collator::asort($out);
        return $out;
    }

    /**
     * Moodle lists a language as "French ‎(fr)‎": keep the name alone.
     *
     * @param string $name
     * @return string
     */
    private static function language_name(string $name): string {
        return trim(preg_replace('/\s*\x{200E}?\([a-z_]+\)\x{200E}?\s*$/u', '', $name));
    }

    /**
     * Create the two profile fields where missing (staff see the answers, other users do not).
     *
     * Also the settings page's update callback, so it does nothing for the school form.
     *
     * @return void
     */
    public static function ensure_fields(): void {
        global $CFG, $DB;
        if (!self::active()) {
            return;
        }
        require_once($CFG->dirroot . '/user/profile/lib.php'); // PROFILE_VISIBLE_PRIVATE.
        [$ar, $en] = user_fields::CATEGORIES['personal'];
        $categoryid = $DB->get_field('user_info_category', 'id', ['name' => user_fields::ml($ar, $en)]);
        if (!$categoryid) {
            user_fields::ensure();
            $categoryid = $DB->get_field('user_info_category', 'id', ['name' => user_fields::ml($ar, $en)], MUST_EXIST);
        }
        $fields = [
            self::PROFILE_LANGUAGE => ['text', user_fields::ml('اللغة الأم', 'First language'), '30'],
            self::PROFILE_LEVEL => ['menu', user_fields::ml('مستوى العربية', 'Arabic level'),
                implode("\n", array_map(static fn(array $l): string => user_fields::ml(...$l), self::LEVELS))],
        ];
        $sort = (int) $DB->get_field('user_info_field', 'MAX(sortorder)', ['categoryid' => $categoryid]);
        foreach ($fields as $shortname => [$type, $name, $param1]) {
            if ($DB->record_exists('user_info_field', ['shortname' => $shortname])) {
                continue;
            }
            $DB->insert_record('user_info_field', (object) [
                'shortname' => $shortname, 'name' => $name, 'datatype' => $type,
                'description' => '', 'descriptionformat' => FORMAT_HTML,
                'categoryid' => $categoryid, 'sortorder' => ++$sort,
                'required' => 0, 'locked' => 0, 'visible' => PROFILE_VISIBLE_PRIVATE,
                'forceunique' => 0, 'signup' => 0, 'defaultdata' => '', 'defaultdataformat' => 0,
                'param1' => $param1,
                'param2' => $type === 'menu' ? null : '2048', 'param3' => $type === 'menu' ? null : '0',
            ]);
        }
    }

    /**
     * Clean the submitted values ('' when missing; the password is never altered).
     *
     * @param array $raw
     * @return array<string, string>
     */
    public static function clean(array $raw): array {
        $out = [];
        foreach (self::FIELDS as $name) {
            $value = (string) ($raw[$name] ?? '');
            $out[$name] = $name === 'password' ? $value : trim(clean_param($value, PARAM_TEXT));
        }
        $out['email'] = \core_text::strtolower($out['email']);
        return $out;
    }

    /**
     * Check a registration.
     *
     * @param array $data cleaned values (see clean())
     * @param bool $agreed whether the privacy policy was accepted
     * @return array<string, string> field => message (empty = valid)
     */
    public static function validate(array $data, bool $agreed): array {
        $errors = [];
        foreach (self::FIELDS as $name) {
            if ($data[$name] === '') {
                $errors[$name] = get_string('reg_required', 'local_academy');
            }
        }
        foreach (['firstname', 'lastname'] as $name) {
            // One-letter names exist in other languages: only digits are refused here.
            if (!isset($errors[$name]) && preg_match('/\d/u', $data[$name])) {
                $errors[$name] = get_string('err_namedigits', 'local_academy');
            }
        }
        if (!isset($errors['email']) && ($error = registration::email_error($data['email'])) !== '') {
            $errors['email'] = $error;
        }
        if (!isset($errors['password']) && ($error = registration::password_error($data['password'])) !== '') {
            $errors['password'] = $error;
        }
        if (!isset($errors['nativelanguage']) && !array_key_exists($data['nativelanguage'], self::languages())) {
            $errors['nativelanguage'] = get_string('reg_invalidchoice', 'local_academy');
        }
        if (!isset($errors['level']) && !array_key_exists($data['level'], self::LEVELS)) {
            $errors['level'] = get_string('reg_invalidchoice', 'local_academy');
        }
        if (!$agreed) {
            $errors['agree'] = get_string('learner_mustagree', 'local_academy');
        }
        return $errors;
    }

    /**
     * Create the learner's account.
     *
     * @param array $raw submitted values (see FIELDS)
     * @param bool $agreed whether the privacy policy was accepted
     * @return \stdClass the new user record (confirmed = 0 while it waits for the email)
     * @throws invalid_registration with the field errors when the data is not valid
     * @throws \moodle_exception when registration is closed or the address made too many accounts
     */
    public static function register(array $raw, bool $agreed): \stdClass {
        if (!registration::enabled()) {
            throw new \moodle_exception('err_registrationdisabled', 'local_academy');
        }
        $data = self::clean($raw);
        $errors = self::validate($data, $agreed);
        if ($errors) {
            throw new invalid_registration($errors);
        }
        self::ensure_fields();
        // The language is saved by its English name, so reports read the same whatever the page language was.
        $english = get_string_manager()->get_list_of_languages('en', 'iso6391')[$data['nativelanguage']];
        return registration::create_account($data, [
            self::PROFILE_LANGUAGE => self::language_name((string) $english),
            self::PROFILE_LEVEL => user_fields::ml(...self::LEVELS[$data['level']]),
        ]);
    }

    /**
     * What the form template needs.
     *
     * @param array $old values to put back after a failed submit (never the password)
     * @param array<string, string> $errors field => message
     * @return array
     */
    public static function template_data(array $old, array $errors): array {
        $isar = strpos(current_language(), 'ar') === 0;
        $levels = [];
        foreach (self::LEVELS as $code => [$ar, $en]) {
            $levels[] = ['value' => $code, 'label' => $isar ? $ar : $en,
                'selected' => ($old['level'] ?? '') === $code];
        }
        $languages = [];
        foreach (self::languages() as $code => $name) {
            $languages[] = ['value' => $code, 'label' => $name, 'selected' => ($old['nativelanguage'] ?? '') === (string) $code];
        }
        $text = static fn(string $name, string $type, string $autocomplete): array => [
            'name' => $name, 'type' => $type, 'autocomplete' => $autocomplete,
            'label' => get_string('reg_' . $name, 'local_academy'),
            'value' => $type === 'password' ? '' : ($old[$name] ?? ''),
            'error' => $errors[$name] ?? '', 'half' => in_array($name, ['firstname', 'lastname'], true),
            'ltr' => in_array($type, ['email', 'password'], true),
        ];
        return [
            'actionurl' => (new \moodle_url('/local/academy/register.php'))->out(false),
            'loginurl' => (new \moodle_url('/login/index.php'))->out(false),
            'sesskey' => sesskey(),
            'inputs' => [
                $text('firstname', 'text', 'given-name'), $text('lastname', 'text', 'family-name'),
                $text('email', 'email', 'email'), $text('password', 'password', 'new-password'),
            ],
            'passwordpolicy' => registration::password_policy_text(),
            'selects' => [
                ['name' => 'nativelanguage', 'label' => get_string('learner_nativelanguage', 'local_academy'),
                    'options' => $languages, 'error' => $errors['nativelanguage'] ?? ''],
                ['name' => 'level', 'label' => get_string('learner_level', 'local_academy'),
                    'options' => $levels, 'error' => $errors['level'] ?? ''],
            ],
            'agreed' => !empty($old['agree']),
            'agreelabel' => get_string('learner_agree', 'local_academy',
                (new \moodle_url('/local/nit_pages/page.php', ['p' => 'privacy']))->out()),
            'agreeerror' => $errors['agree'] ?? '',
            'formerror' => $errors['_form'] ?? ($errors ? get_string('reg_failed', 'local_academy') : ''),
        ];
    }
}
