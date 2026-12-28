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
 * Arabic strings.
 *
 * @package    local_nit_leads
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['delay'] = 'مدة الانتظار';
$string['delay_desc'] = 'المدة بعد آخر زيارة لصفحة الكورس، أو آخر محاولة دفع لم تكتمل، حتى يُعد الطالب مهتمًا لم يشترِ.';
$string['enabled'] = 'متابعة المهتمين بالكورسات';
$string['enabled_desc'] = 'يسجّل الطلاب المسجّلين دخولهم الذين فتحوا صفحة كورس أو بدأوا الدفع. إن لم يشتروا يُطلق حدث «مهتم ولم يشترِ» مرة واحدة لكل طالب وكورس. أما الرسائل نفسها فتُضبط في Event Trigger أو MoodleConnect.';
$string['event_course_not_purchased'] = 'مهتم ولم يشترِ';
$string['hubspot_failed'] = 'لم يقبل HubSpot العميل ({$a->status}): {$a->message}';
$string['hubspot_nokey'] = 'مفتاح HubSpot غير موجود: إدارة الموقع > الإضافات > الإضافات المحلية > المهتمون بالكورسات.';
$string['hubspotkey'] = 'مفتاح HubSpot (Service key)';
$string['hubspotkey_desc'] = 'من HubSpot: Development > Keys > Service keys، بصلاحية قراءة وكتابة contacts وdeals. يُحفظ مشفّرًا ولا يظهر مرة أخرى. يُرسَل العميل بخطوة Webservice Function في Event Trigger: الدالة local_nit_leads_send_to_hubspot والمعاملات {"leadid": {objectid}}.';
$string['hubspotsource'] = 'خانة مصدر العميل في HubSpot';
$string['hubspotsource_desc'] = 'الاسم الداخلي (Internal name) لخانة نص من سطر واحد على الـ deals، مثل moodle_source. يُكتب فيها «Moodle - viewed» لمن فتح صفحة الكورس، أو «Moodle - checkout» لمن بدأ الدفع، ليميّز فريق المبيعات هؤلاء العملاء عن غيرهم. أنشئ الخانة في HubSpot أولًا: إن لم يكن الاسم موجودًا هناك فسيرفض HubSpot العميل. اتركها فارغة لعدم الإرسال.';
$string['pluginname'] = 'المهتمون بالكورسات';
$string['privacy:metadata'] = 'الكورسات التي فتحها الطالب أو بدأ دفع ثمنها ولم يشترها بعد.';
$string['privacy:metadata:courseid'] = 'الكورس';
$string['privacy:metadata:hubspot'] = 'عند إرسال المهتمين إلى HubSpot يتابعهم فريق مبيعات الأكاديمية هناك.';
$string['privacy:metadata:hubspot:email'] = 'البريد الإلكتروني للطالب';
$string['privacy:metadata:hubspot:name'] = 'اسم الطالب';
$string['privacy:metadata:hubspotdeal'] = 'رقم هذا المهتم في HubSpot';
$string['privacy:metadata:stop'] = 'هل طلب الطالب إيقاف رسائل متابعة الكورسات.';
$string['privacy:metadata:timecheckout'] = 'آخر مرة بدأ فيها الطالب دفعًا لم يكتمل';
$string['privacy:metadata:timesent'] = 'وقت الإبلاغ عن الاهتمام للمتابعة';
$string['privacy:metadata:timeviewed'] = 'آخر مرة فتح فيها الطالب صفحة الكورس';
$string['privacy:metadata:userid'] = 'الطالب';
$string['stage_checkout'] = 'بدأ الدفع ولم يكمله';
$string['stage_viewed'] = 'فتح صفحة الكورس';
$string['stop_button'] = 'أوقف هذه الرسائل';
$string['stop_done'] = 'تم. لن نرسل إليك رسائل متابعة عن الكورسات.';
$string['stop_invalid'] = 'هذا الرابط غير صالح.';
$string['stop_text'] = 'لن تصلك رسائل عن الكورسات التي فتحتها. رسائل الكورسات التي تدرسها لن تتأثر.';
$string['stop_title'] = 'رسائل المتابعة';
$string['task_find_leads'] = 'البحث عن طلاب لم يشتروا الكورس';
