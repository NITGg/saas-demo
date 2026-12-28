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
 * English strings.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['comeback_body'] = 'We have not seen you for a while. Your next step is waiting: {$a}.';
$string['comeback_link'] = 'Continue';
$string['comeback_subject'] = 'Continue where you stopped: {$a}';
$string['consent_agree'] = 'I agree to WhatsApp messages';
$string['consent_no'] = 'We do not send you WhatsApp messages. If you agree, the academy may write to you there about your studies and its offers. You can stop this here at any time.';
$string['consent_nophone'] = 'Your profile has no phone number we can use. Add it there with the country code, for example +20 100 123 4567.';
$string['consent_phone'] = 'Number in your profile: {$a}';
$string['consent_stop'] = 'Stop WhatsApp messages';
$string['consent_title'] = 'WhatsApp messages';
$string['consent_yes'] = 'You agreed to receive WhatsApp messages from the academy.';
$string['customproperties'] = 'Custom properties exist in HubSpot';
$string['customproperties_desc'] = 'Tick only after making these contact properties in HubSpot (Settings > Properties), with exactly these internal names: moodle_user_id (number), arabic_level (dropdown with the values A1, A2, B1), last_activity_at (date), subscription_ends_at (date). If one is missing, HubSpot refuses the whole request.';
$string['enabled'] = 'Follow learners over time';
$string['enabled_desc'] = 'Every hour: learners who stay away are moved to "At risk" and invited to continue; those whose access ends soon to "Expiring" and reminded; those whose access ended to "Churned / Renewed". The HubSpot key is the one in the settings of Course leads. What happens on registration, payment and completion is set up in Event Trigger, and does not depend on this.';
$string['ending_body'] = 'Your access ends on {$a}. Renew it to keep your place and go on learning.';
$string['ending_link'] = 'My courses';
$string['ending_subject'] = 'Your access ends on {$a}';
$string['event_command_received'] = 'Outside command received';
$string['expiry_warning_days'] = 'Days before the end';
$string['expiry_warning_days_desc'] = 'How long before a subscription or an enrolment ends the learner counts as expiring. When the subscription reminders, or the enrolment method, already warn the learner, no second message is sent.';
$string['inactivity_days'] = 'Days without a visit';
$string['inactivity_days_desc'] = 'After this many days without opening the site, a learner with an unfinished course counts as at risk.';
$string['inboundsecret'] = 'Secret for outside commands';
$string['inboundsecret_desc'] = 'Lets another system extend an enrolment through {$a}. Use a long random text and give it to that system only. Stored encrypted and not shown again. While it is empty, every command is refused. The format is in the plugin\'s README.md.';
$string['messageprovider:comeback'] = 'Invitation to continue a course';
$string['messageprovider:ending'] = 'Access to a course or subscription ends soon';
$string['nostage'] = 'The first deal pipeline in HubSpot has no stage named "{$a}".';
$string['pluginname'] = 'Learner lifecycle in HubSpot';
$string['privacy:metadata:command'] = 'The command';
$string['privacy:metadata:consent'] = 'Whether the learner agreed to receive WhatsApp messages.';
$string['privacy:metadata:contactid'] = 'The number of the learner in HubSpot';
$string['privacy:metadata:courseid'] = 'The course';
$string['privacy:metadata:dealid'] = 'The number of the learner\'s deal in HubSpot';
$string['privacy:metadata:dealname'] = 'The name of that deal';
$string['privacy:metadata:hubspot'] = 'The academy\'s sales team follows learners in HubSpot.';
$string['privacy:metadata:hubspot:amount'] = 'What the learner paid for courses';
$string['privacy:metadata:hubspot:email'] = 'The learner\'s email address';
$string['privacy:metadata:hubspot:lastaccess'] = 'The day of the learner\'s last visit';
$string['privacy:metadata:hubspot:level'] = 'The Arabic level of a course the learner completed';
$string['privacy:metadata:hubspot:name'] = 'The learner\'s name';
$string['privacy:metadata:local_nit_crm'] = 'Where the learner is in the sales pipeline, and what we wrote to them about.';
$string['privacy:metadata:local_nit_crm_command'] = 'Commands about the learner that came from another system.';
$string['privacy:metadata:result'] = 'What the command did';
$string['privacy:metadata:stage'] = 'The stage the learner is in';
$string['privacy:metadata:timechecked'] = 'When the learner was last looked at';
$string['privacy:metadata:timecreated'] = 'When this was added';
$string['privacy:metadata:timeending'] = 'The end of access the learner was warned of';
$string['privacy:metadata:timeidle'] = 'The last visit before the absence we wrote about';
$string['privacy:metadata:timestage'] = 'When the stage last changed';
$string['privacy:metadata:userid'] = 'The learner';
$string['privacy:metadata:whatsapp'] = 'WhatsApp messages to learners who agreed are sent through Meta.';
$string['privacy:metadata:whatsapp:phone'] = 'The learner\'s phone number';
$string['task_sync_lifecycle'] = 'Follow learners who stay away or whose access ends';
$string['whatsapp_template'] = 'The WhatsApp template "{$a}" is not in the list in the settings of this plugin.';
$string['whatsapptemplates'] = 'WhatsApp templates';
$string['whatsapptemplates_desc'] = 'Names of the approved templates that may be sent, separated by commas or spaces. Add the language after a colon: class_reminder:ar class_reminder:en. Without one, en_US is used. Templates with variables are not supported. They are sent by a "Webservice Function" step in Event Trigger, function local_nit_crm_whatsapp, only to learners who agreed on their preferences page. The number and the token are in the settings of the assistant.';
