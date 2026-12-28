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

namespace local_nit_leads;

use local_nit_core\helper\crypto;

/**
 * Puts a lead into HubSpot: the learner as a contact, the course as a deal in the sales pipeline.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hubspot {
    /** Address of the API. */
    private const API = 'https://api.hubapi.com';

    /** Stage of someone who has not bought yet. */
    public const STAGE_LEAD = 'Lead (trial)';

    /** HubSpot's id of the link from a deal to a contact. */
    private const DEAL_TO_CONTACT = 3;

    /**
     * Sends one lead. A lead that already has a deal is left alone, so running it again never makes a second one.
     *
     * @param \stdClass $lead row of local_nit_leads
     * @return string id of the deal
     */
    public static function send(\stdClass $lead): string {
        global $DB;
        if ($lead->hubspotdeal) {
            return $lead->hubspotdeal;
        }
        $user = \core_user::get_user($lead->userid, '*', MUST_EXIST);
        \core_user::require_active_user($user);
        // One language, not the raw {mlang} text.
        $course = format_string(get_course($lead->courseid)->fullname, true,
            ['context' => \context_course::instance($lead->courseid)]);

        // Off until its name is set: HubSpot refuses a deal with a property it does not have.
        $source = (string) get_config('local_nit_leads', 'hubspotsource');
        $stage = $lead->timecheckout ? 'checkout' : 'viewed';

        $dealid = self::create_deal(
            self::contact($user),
            fullname($user) . ' - ' . $course,
            self::STAGE_LEAD,
            get_string('stage_' . $stage, 'local_nit_leads') . "\n"
                . (new \moodle_url('/local/academy/course.php', ['id' => $lead->courseid]))->out(false),
            $source === '' ? [] : [$source => 'Moodle - ' . $stage]
        );
        $DB->set_field(leads::TABLE, 'hubspotdeal', $dealid, ['id' => $lead->id]);
        return $dealid;
    }

    /**
     * Adds the learner as a contact, or updates the contact with the same email.
     *
     * @param \stdClass $user
     * @param array $properties more HubSpot properties; they must exist there
     * @return string contact id
     */
    public static function contact(\stdClass $user, array $properties = []): string {
        $answer = self::call('POST', '/crm/v3/objects/contacts/batch/upsert', ['inputs' => [[
            'id' => $user->email,
            'idProperty' => 'email',
            'properties' => ['email' => $user->email, 'firstname' => $user->firstname, 'lastname' => $user->lastname]
                + $properties,
        ]]]);
        return (string) $answer['results'][0]['id'];
    }

    /**
     * Adds a deal for a contact.
     *
     * @param string $contactid
     * @param string $name
     * @param string $stage label of the stage
     * @param string $description
     * @param array $properties more HubSpot properties; they must exist there
     * @return string deal id
     */
    public static function create_deal(string $contactid, string $name, string $stage, string $description = '',
            array $properties = []): string {
        [$pipelineid, $stageid] = self::stage($stage);
        $deal = self::call('POST', '/crm/v3/objects/deals', [
            'properties' => ['dealname' => $name, 'pipeline' => $pipelineid, 'dealstage' => $stageid,
                'description' => $description] + $properties,
            'associations' => [[
                'to' => ['id' => $contactid],
                'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => self::DEAL_TO_CONTACT]],
            ]],
        ]);
        return (string) $deal['id'];
    }

    /**
     * A stage of the first sales pipeline by its name; the first stage when the team has none of that name.
     *
     * @param string $label
     * @return string[] pipeline id, stage id
     */
    public static function stage(string $label): array {
        $sorted = static function (string $path): array {
            $rows = self::call('GET', $path)['results'];
            usort($rows, static fn($a, $b): int => $a['displayOrder'] <=> $b['displayOrder']);
            return $rows;
        };
        $pipeline = (string) $sorted('/crm/v3/pipelines/deals')[0]['id'];
        $stages = $sorted("/crm/v3/pipelines/deals/{$pipeline}/stages");
        $clean = static fn(string $text): string => \core_text::strtolower(trim($text));
        foreach ($stages as $stage) {
            if ($clean($stage['label']) === $clean($label)) {
                return [$pipeline, (string) $stage['id']];
            }
        }
        return [$pipeline, (string) $stages[0]['id']];
    }

    /**
     * One request.
     *
     * @param string $method
     * @param string $path
     * @param array|null $body
     * @return array the answer
     */
    public static function call(string $method, string $path, ?array $body = null): array {
        $key = crypto::config_secret('local_nit_leads', 'hubspotkey');
        if ($key === null) {
            throw new \moodle_exception('hubspot_nokey', 'local_nit_leads');
        }
        $response = \core\di::get(\core\http_client::class)->request($method, self::API . $path, [
            'headers' => ['Authorization' => 'Bearer ' . $key],
            'http_errors' => false,
            'timeout' => 20,
        ] + ($body === null ? [] : ['json' => $body]));
        $status = $response->getStatusCode();
        $answer = json_decode((string) $response->getBody(), true);
        // 207 is "some of the batch failed"; we send one.
        if ($status < 200 || $status > 299 || $status === 207 || !is_array($answer)) {
            throw new \moodle_exception('hubspot_failed', 'local_nit_leads', '',
                (object) ['status' => $status, 'message' => s($answer['message'] ?? '')]);
        }
        return $answer;
    }
}
