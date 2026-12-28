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
 * Arabic strings.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['comeback_body'] = 'لم نرك منذ فترة. خطوتك التالية في انتظارك: {$a}.';
$string['comeback_link'] = 'أكمل الآن';
$string['comeback_subject'] = 'أكمل من حيث توقفت: {$a}';
$string['consent_agree'] = 'أوافق على رسائل واتساب';
$string['consent_no'] = 'لا نرسل إليك رسائل واتساب. إن وافقت فقد تراسلك الأكاديمية عليه بشأن دراستك وعروضها، ويمكنك إيقاف ذلك من هنا في أي وقت.';
$string['consent_nophone'] = 'لا يوجد في ملفك الشخصي رقم هاتف يمكننا استخدامه. أضفه هناك مع رمز الدولة، مثل ‎+20 100 123 4567.';
$string['consent_phone'] = 'الرقم المسجّل في ملفك: {$a}';
$string['consent_stop'] = 'أوقف رسائل واتساب';
$string['consent_title'] = 'رسائل واتساب';
$string['consent_yes'] = 'وافقت على استقبال رسائل واتساب من الأكاديمية.';
$string['customproperties'] = 'الحقول المخصصة موجودة في HubSpot';
$string['customproperties_desc'] = 'فعّل هذا الخيار فقط بعد إنشاء حقول العميل التالية في HubSpot (Settings > Properties) بهذه الأسماء الداخلية نفسها: moodle_user_id (رقم)، arabic_level (قائمة بالقيم A1 وA2 وB1)، last_activity_at (تاريخ)، subscription_ends_at (تاريخ). إن نقص أحدها يرفض HubSpot الطلب كله.';
$string['enabled'] = 'متابعة الطلاب بمرور الوقت';
$string['enabled_desc'] = 'كل ساعة: يُنقل الطالب المنقطع إلى «At risk» وتصله دعوة للإكمال، ومن يقترب انتهاء وصوله إلى «Expiring» ويصله تذكير، ومن انتهى وصوله إلى «Churned / Renewed». مفتاح HubSpot هو الموجود في إعدادات «المهتمون بالكورسات». أما ما يحدث عند التسجيل والدفع وإتمام الكورس فيُضبط في Event Trigger ولا يتوقف على هذا الخيار.';
$string['ending_body'] = 'ينتهي وصولك يوم {$a}. جدّده لتحافظ على مكانك وتكمل التعلّم.';
$string['ending_link'] = 'كورساتي';
$string['ending_subject'] = 'ينتهي وصولك يوم {$a}';
$string['event_command_received'] = 'وصول أمر خارجي';
$string['expiry_warning_days'] = 'عدد الأيام قبل الانتهاء';
$string['expiry_warning_days_desc'] = 'المدة قبل انتهاء الاشتراك أو التسجيل التي يُعد فيها الطالب على وشك الانتهاء. إن كانت تذكيرات الاشتراكات أو طريقة التسجيل تنبّه الطالب بالفعل فلن تُرسل رسالة ثانية.';
$string['inactivity_days'] = 'عدد الأيام بلا زيارة';
$string['inactivity_days_desc'] = 'بعد هذا العدد من الأيام دون فتح الموقع يُعد الطالب الذي لم يُنهِ كورسه معرّضًا للانقطاع.';
$string['inboundsecret'] = 'سر الأوامر الخارجية';
$string['inboundsecret_desc'] = 'يسمح لنظام آخر بتمديد تسجيل طالب عبر {$a}. استخدم نصًا عشوائيًا طويلًا ولا تعطه إلا لذلك النظام. يُحفظ مشفّرًا ولا يظهر مرة أخرى. ما دام فارغًا تُرفض كل الأوامر. الصيغة موجودة في ملف README.md الخاص بالإضافة.';
$string['messageprovider:comeback'] = 'دعوة لإكمال الكورس';
$string['messageprovider:ending'] = 'اقتراب انتهاء الوصول إلى كورس أو اشتراك';
$string['nostage'] = 'لا توجد مرحلة باسم «{$a}» في أول pipeline للصفقات في HubSpot.';
$string['pluginname'] = 'رحلة الطالب في HubSpot';
$string['privacy:metadata:command'] = 'الأمر';
$string['privacy:metadata:consent'] = 'هل وافق الطالب على استقبال رسائل واتساب.';
$string['privacy:metadata:contactid'] = 'رقم الطالب في HubSpot';
$string['privacy:metadata:courseid'] = 'الكورس';
$string['privacy:metadata:dealid'] = 'رقم صفقة الطالب في HubSpot';
$string['privacy:metadata:dealname'] = 'اسم هذه الصفقة';
$string['privacy:metadata:hubspot'] = 'يتابع فريق مبيعات الأكاديمية الطلاب في HubSpot.';
$string['privacy:metadata:hubspot:amount'] = 'ما دفعه الطالب مقابل الكورسات';
$string['privacy:metadata:hubspot:email'] = 'البريد الإلكتروني للطالب';
$string['privacy:metadata:hubspot:lastaccess'] = 'يوم آخر زيارة للطالب';
$string['privacy:metadata:hubspot:level'] = 'مستوى العربية لكورس أتمّه الطالب';
$string['privacy:metadata:hubspot:name'] = 'اسم الطالب';
$string['privacy:metadata:local_nit_crm'] = 'مرحلة الطالب في مسار المبيعات، وما راسلناه بشأنه.';
$string['privacy:metadata:local_nit_crm_command'] = 'أوامر تخص الطالب وصلت من نظام آخر.';
$string['privacy:metadata:result'] = 'نتيجة الأمر';
$string['privacy:metadata:stage'] = 'مرحلة الطالب';
$string['privacy:metadata:timechecked'] = 'آخر وقت فُحصت فيه حالة الطالب';
$string['privacy:metadata:timecreated'] = 'وقت الإضافة';
$string['privacy:metadata:timeending'] = 'موعد انتهاء الوصول الذي نُبّه إليه الطالب';
$string['privacy:metadata:timeidle'] = 'آخر زيارة قبل الانقطاع الذي راسلناه بشأنه';
$string['privacy:metadata:timestage'] = 'وقت آخر تغيير للمرحلة';
$string['privacy:metadata:userid'] = 'الطالب';
$string['privacy:metadata:whatsapp'] = 'تُرسل رسائل واتساب إلى الطلاب الموافقين عبر Meta.';
$string['privacy:metadata:whatsapp:phone'] = 'رقم هاتف الطالب';
$string['task_sync_lifecycle'] = 'متابعة الطلاب المنقطعين ومن ينتهي وصولهم';
$string['whatsapp_template'] = 'قالب واتساب «{$a}» غير موجود في القائمة في إعدادات هذه الإضافة.';
$string['whatsapptemplates'] = 'قوالب واتساب';
$string['whatsapptemplates_desc'] = 'أسماء القوالب المعتمدة المسموح بإرسالها، تفصل بينها فواصل أو مسافات. أضف اللغة بعد نقطتين: class_reminder:ar class_reminder:en. بدونها تُستخدم en_US. القوالب ذات المتغيرات غير مدعومة. تُرسل بخطوة Webservice Function في Event Trigger بالدالة local_nit_crm_whatsapp، وللطلاب الذين وافقوا من صفحة تفضيلاتهم فقط. الرقم والتوكن في إعدادات المساعد.';
