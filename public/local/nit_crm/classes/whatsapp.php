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

use local_academy\local\student_rules;
use local_nit_assistant\whatsapp\cloud;

/**
 * WhatsApp templates to learners who agreed, from the academy's number (set up in local_nit_assistant).
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whatsapp {
    /** User preference: 1 when the learner agreed to WhatsApp messages. */
    public const PREF_CONSENT = 'local_nit_crm_whatsapp';

    /** Language of a template when the setting gives none; that of Meta's hello_world. */
    private const DEFAULT_LANG = 'en_US';

    /**
     * Sends a template.
     *
     * @param \stdClass $user
     * @param string $template
     * @return string sent, noconsent or nophone
     */
    public static function send(\stdClass $user, string $template): string {
        $lang = self::language($template, $user->lang);
        if ($lang === null) {
            throw new \moodle_exception('whatsapp_template', 'local_nit_crm', '', s($template));
        }
        if (!get_user_preferences(self::PREF_CONSENT, 0, $user->id)) {
            return 'noconsent';
        }
        $phone = self::phone((string) $user->phone1);
        if ($phone === '') {
            return 'nophone';
        }
        $cloud = cloud::instance() ?? throw new \moodle_exception('error_wanotset', 'local_nit_assistant');
        $cloud->send_template($phone, $template, $lang);
        return 'sent';
    }

    /**
     * A phone number with its country code. phone2 is not used: only phone1 is checked to be the learner's own.
     *
     * @param string $phone as typed in the profile
     * @return string +201001234567; '' when there is none, or its country is not clear
     */
    public static function phone(string $phone): string {
        $phone = student_rules::ascii_digits(trim($phone));
        if (!student_rules::valid_phone($phone)) {
            return '';
        }
        $digits = preg_replace('/\D+/', '', $phone);
        // Not normalize_phone(): made for comparing, it puts Egypt's code before foreign numbers too.
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } else if (!str_starts_with($phone, '+') && !preg_match('/^(?:20)?0?1[0125]\d{8}$/', $digits)) {
            return '';
        }
        if (preg_match('/^(?:20)?0?(1[0125]\d{8})$/', $digits, $m)) {
            $digits = student_rules::COUNTRY_CODE . $m[1];
        }
        return '+' . $digits;
    }

    /**
     * Language to send an allowed template in: the learner's when the setting has it, else the first one listed.
     *
     * @param string $template
     * @param string $userlang
     * @return string|null null when the template is not allowed
     */
    private static function language(string $template, string $userlang): ?string {
        $setting = get_config('local_nit_crm', 'whatsapptemplates');
        $found = null;
        foreach (preg_split('/[\s,]+/', $setting === false ? 'hello_world' : $setting, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            [$name, $lang] = explode(':', $entry, 2) + [1 => self::DEFAULT_LANG];
            if ($name !== $template) {
                continue;
            }
            if (substr($lang, 0, 2) === substr($userlang, 0, 2)) {
                return $lang;
            }
            $found ??= $lang;
        }
        return $found;
    }
}
