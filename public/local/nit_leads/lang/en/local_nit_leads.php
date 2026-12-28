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
 * English strings.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['delay'] = 'Waiting time';
$string['delay_desc'] = 'How long after the last look, or the last unpaid checkout, a learner counts as not having bought the course.';
$string['enabled'] = 'Follow interest in courses';
$string['enabled_desc'] = 'Notes which signed-in learners look at a course page or begin to pay. If they do not buy, the event "Interested, did not buy" is fired once per learner and course. The messages themselves are set up in Event Trigger or MoodleConnect.';
$string['event_course_not_purchased'] = 'Interested, did not buy';
$string['hubspot_failed'] = 'HubSpot did not accept the lead ({$a->status}): {$a->message}';
$string['hubspot_nokey'] = 'The HubSpot key is missing: Site administration > Plugins > Local plugins > Course leads.';
$string['hubspotkey'] = 'HubSpot service key';
$string['hubspotkey_desc'] = 'From HubSpot: Development > Keys > Service keys, with read and write access to contacts and deals. Stored encrypted and not shown again. A lead is sent by a "Webservice Function" step in Event Trigger: function local_nit_leads_send_to_hubspot, parameters {"leadid": {objectid}}.';
$string['hubspotsource'] = 'HubSpot property for the source';
$string['hubspotsource_desc'] = 'Internal name of a single-line text property of deals, for example moodle_source. Each lead gets "Moodle - viewed" (looked at the course) or "Moodle - checkout" (began to pay), so the sales team can tell these leads from others. Make the property in HubSpot first: with a name that does not exist there, HubSpot refuses the lead. Empty: nothing is sent.';
$string['pluginname'] = 'Course leads';
$string['privacy:metadata'] = 'Courses a learner looked at or began to pay for, without buying them yet.';
$string['privacy:metadata:courseid'] = 'The course';
$string['privacy:metadata:hubspot'] = 'When the site sends leads to HubSpot, the academy\'s sales team follows them up there.';
$string['privacy:metadata:hubspot:email'] = 'The learner\'s email address';
$string['privacy:metadata:hubspot:name'] = 'The learner\'s name';
$string['privacy:metadata:hubspotdeal'] = 'The number of this lead in HubSpot';
$string['privacy:metadata:stop'] = 'Whether the learner asked not to receive follow-up messages about courses.';
$string['privacy:metadata:timecheckout'] = 'When the learner last began a payment they did not finish';
$string['privacy:metadata:timesent'] = 'When the interest was reported for follow-up';
$string['privacy:metadata:timeviewed'] = 'When the learner last looked at the course page';
$string['privacy:metadata:userid'] = 'The learner';
$string['stage_checkout'] = 'Began to pay and did not finish';
$string['stage_viewed'] = 'Looked at the course page';
$string['stop_button'] = 'Stop these messages';
$string['stop_done'] = 'Done. We will not send you follow-up messages about courses.';
$string['stop_invalid'] = 'This link is not valid.';
$string['stop_text'] = 'You will no longer receive messages about courses you looked at. Messages about courses you study are not affected.';
$string['stop_title'] = 'Follow-up messages';
$string['task_find_leads'] = 'Find learners who did not buy a course';
