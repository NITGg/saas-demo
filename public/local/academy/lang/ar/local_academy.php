<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify it under
// the terms of the GNU General Public License as published by the Free
// Software Foundation, either version 3 of the License, or (at your option)
// any later version. See <http://www.gnu.org/licenses/>.

/**
 * Arabic strings for local_academy (only those that differ from English).
 *
 * @package    local_academy
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['academic_page'] = 'الأنظمة الدراسية والشعب';
$string['academic_structure'] = 'الأنظمة الدراسية والشعب';
$string['academic_structure_desc'] = 'اختيارات قائمتي "النظام الدراسي" و"الشعبة" — في صفحة إعدادات الكورس (مجموعة "custom fields") وفي ملف الطالب وصفحة التسجيل. لكل نظام دراسي شعبه الخاصة: لما يتختار النظام، قائمة الشعبة بتعرض شعبه هو بس. الحفظ بيحدّث كل القوائم، والكورس اللي اختياره اتشال من القائمة بيفقد الاختيار ده.';
$string['academic_system'] = 'النظام الدراسي';
$string['academic_divisions'] = 'شعبه (شعبة في كل سطر)';
$string['academic_divisions_hint'] = 'شعبة في كل سطر';
$string['academic_add'] = 'إضافة نظام دراسي';
$string['academic_remove'] = 'حذف';
$string['academic_nosystems'] = 'أضف نظامًا دراسيًا واحدًا على الأقل.';
$string['academic_nodivisions'] = 'النظام الدراسي "{$a}" لازم يكون له شعبة واحدة على الأقل.';
$string['academic_years_categories'] = '<strong>الصفوف الدراسية</strong> هي تصنيفات الكورسات (كل المستويات) — تضيفها أو تعدّل اسمها أو ترتيبها من <a href="{$a}">إدارة الكورسات والتصنيفات</a>. صف الكورس هو التصنيف اللي هو فيه، وحقل "الصف الدراسي" للطالب بيعرض التصنيفات تلقائيًا.';

// صفحة المدرس (local/academy/teacher.php).
$string['teacherpage_title'] = 'صفحة المدرس : {$a}';
$string['teacherpage_notteacher'] = 'صفحة المدرس دي مش متاحة.';
$string['teacherpage_years'] = 'الصفوف';
$string['teacherpage_courses'] = 'الكورسات';
$string['teacherpage_coursecount'] = 'عدد الكورسات';
$string['teacherpage_yearcount'] = 'عدد الصفوف';
$string['teacherpage_studentcount'] = 'عدد الطلاب';
$string['teacherpage_about'] = 'عن المدرس';
$string['teacherpage_heading1'] = 'كورسات';
$string['teacherpage_heading2'] = 'المدرس';
$string['teacherpage_all'] = 'الكل';
$string['teacherpage_enter'] = 'الدخول للكورس';
$string['teacherpage_subscribe'] = 'الإشتراك في الكورس !';
$string['teacherpage_free'] = 'اشترك ببلاش';
$string['teacherpage_more'] = '... عرض باقي التفاصيل';
$string['teacherpage_less'] = 'إخفاء التفاصيل';
$string['teacherpage_created'] = 'تاريخ الإنشاء';
$string['teacherpage_modified'] = 'آخر تحديث';
$string['teacherpage_empty'] = 'لا توجد كورسات لهذا الصف حاليًا.';
$string['teacherpage_rating'] = 'التقييم';
$string['teacherpage_nreviews'] = '{$a} تقييم';
$string['teacherpage_ratebtn'] = 'قيّم المدرس';
$string['teacherpage_reviews1'] = 'آراء';
$string['teacherpage_reviews2'] = 'الطلاب';
$string['subjectpage_title'] = 'صفحة المادة : {$a}';
$string['subjectpage_notfound'] = 'صفحة المادة دي مش متاحة.';
$string['subjectpage_teachers'] = 'المدرسين';
$string['subjectpage_teachercount'] = 'عدد المدرسين';
$string['subjectpage_teachersh1'] = 'مدرسين';
$string['subjectpage_heading2'] = 'المادة';
$string['subjectpage_coursesh1'] = 'كورسات';
$string['subjectpage_noteachers'] = 'لسه مفيش مدرسين ظاهرين هنا';
$string['subjectpage_noteachers_desc'] = 'أول ما يتضاف مدرسين للمادة دي هتلاقيهم في المكان ده. تقدر تتصفح الكورسات المتاحة.';
$string['subjectpage_browse'] = 'تصفح الكورسات';

// Mobile API errors.
$string['err_postrequired']     = 'هذا الإجراء يتطلب POST';
$string['err_authrequired']     = 'يجب تسجيل الدخول';
$string['err_invalidtoken']     = 'انتهت الجلسة، برجاء تسجيل الدخول مرة أخرى';
$string['err_permissiondenied'] = 'غير مسموح';
$string['err_unknownfunction']  = 'دالة غير معروفة';
$string['err_internal']         = 'حدث خطأ داخلي. برجاء المحاولة لاحقًا.';
$string['err_nopermission']     = 'ليست لديك صلاحية لعرض هذا.';
$string['err_teachernotfound']  = 'المدرس غير موجود.';
$string['err_siteunavailable']  = 'الأكاديمية غير متاحة حاليًا. برجاء التواصل مع إدارة الأكاديمية.';
$string['err_invalidjson']      = 'المعامل "{$a}" يجب أن يكون JSON صحيحًا.';
$string['err_requiredfield']    = 'الحقل "{$a}" مطلوب.';
$string['err_invalidphone']     = 'يرجى إدخال رقم هاتف صحيح (مثال: 01012345678).';
$string['err_invalidlanguage']  = 'لغة غير معروفة.';
$string['err_invalidoption']    = 'اختيار غير صحيح في "{$a}".';
$string['err_divisionmismatch'] = 'هذه الشعبة لا تتبع النظام الدراسي المختار.';
$string['err_invalidnationalid'] = 'الرقم القومي 14 رقم.';
$string['err_nationalidtaken'] = 'هذا الرقم القومي مسجّل بالفعل في حساب آخر.';
$string['err_phonetaken'] = 'رقم الهاتف هذا مسجّل بالفعل في حساب آخر.';
$string['err_namedigits'] = 'الاسم لا يمكن أن يحتوي على أرقام.';
$string['err_nameshort'] = 'الاسم يجب أن يتكون من حرفين على الأقل.';
$string['err_textshort'] = 'يجب إدخال حرفين على الأقل.';
$string['err_coursenotfound']   = 'الكورس غير موجود.';
$string['err_notenrolled']      = 'أنت غير مشترك في هذا الكورس.';
$string['err_sebrequired']      = 'لا يمكن أداء هذا الاختبار إلا من خلال متصفح الامتحان الآمن (Safe Exam Browser).';
$string['err_quizaccessprevented'] = 'لا يمكنك بدء هذا الاختبار الآن: {$a}';
$string['appexamattempt']       = 'تم أداء هذه المحاولة في وضع الامتحان بتطبيق أندرويد، وليس في متصفح الامتحان الآمن (Safe Exam Browser).';
$string['err_lessonlocked']     = 'أكمل الدروس السابقة أولًا.';
$string['err_lessonforsale']    = 'يجب شراء هذا الدرس أولًا.';
$string['err_coursenotfree']    = 'هذا الكورس ليس مجانيًا.';
$string['err_enrolfailed']      = 'تعذّر تسجيلك في هذا الكورس.';
$string['err_invalidemail']     = 'يرجى إدخال بريد إلكتروني صحيح.';
$string['err_toomanyrequests']  = 'طلبات كثيرة. برجاء الانتظار بضع دقائق ثم المحاولة.';
$string['err_otpexpired']       = 'انتهت صلاحية الكود. اطلب كودًا جديدًا.';
$string['err_otplocked']        = 'محاولات خاطئة كثيرة. اطلب كودًا جديدًا.';
$string['err_otpinvalid']       = 'الكود غير صحيح.';
$string['err_resetexpired']     = 'انتهت جلسة استعادة كلمة المرور. ابدأ من جديد.';
$string['err_weakpassword']     = 'كلمة المرور الجديدة لا تستوفي الشروط.';
$string['err_wrongpassword']    = 'كلمة المرور الحالية غير صحيحة.';
$string['err_authnochange']     = 'لا يمكن تغيير كلمة مرور هذا الحساب هنا (يسجل الدخول بجوجل).';

// تسجيل الطالب (register.php + register_student في التطبيق).
$string['reg_firstname'] = 'الاسم الأول';
$string['reg_secondname'] = 'الاسم الثاني';
$string['reg_thirdname'] = 'الاسم الثالث';
$string['reg_lastname'] = 'الاسم الأخير';
$string['reg_phone'] = 'رقم الهاتف';
$string['reg_grade'] = 'الصف الدراسي';
$string['reg_national'] = 'رقم الطالب القومي';
$string['reg_fatherphone'] = 'رقم هاتف الأب';
$string['reg_motherphone'] = 'رقم هاتف الأم';
$string['reg_school'] = 'اسم المدرسة';
$string['reg_guardianjob'] = 'مهنة ولي الأمر';
$string['reg_studysystem'] = 'النظام الدراسي';
$string['reg_governorate'] = 'المحافظة';
$string['reg_division'] = 'الشعبة الدراسية';
$string['reg_religion'] = 'مادة التربية الدينية';
$string['reg_gender'] = 'النوع';
$string['reg_email'] = 'البريد الإلكتروني';
$string['reg_password'] = 'كلمة السر';
$string['reg_required'] = 'هذا الحقل مطلوب';
$string['reg_invalidchoice'] = 'اختر من القائمة.';
$string['reg_emailtaken'] = 'يوجد حساب بهذا البريد الإلكتروني بالفعل. سجّل الدخول.';
$string['reg_mustagree'] = 'لازم توافق على الشروط والأحكام';
$string['reg_success'] = 'تم إنشاء حسابك بنجاح. أهلًا بيك!';
$string['reg_failed'] = 'برجاء تصحيح الحقول المحددة.';
$string['reg_sessionexpired'] = 'انتهت جلستك قبل إرسال الطلب، فلم يُنشأ الحساب. بياناتك محفوظة: اكتب كلمة السر مرة أخرى واضغط «طلب انشاء حساب».';
$string['err_registrationdisabled'] = 'التسجيل مغلق في هذه الأكاديمية.';
$string['err_invalidregistration'] = 'برجاء تصحيح الحقول المحددة.';
$string['err_toomanyregistrations'] = 'تم إنشاء حسابات كثيرة من نفس الشبكة. حاول مرة أخرى بعد ساعة.';
$string['reg_passwordmismatch'] = 'كلمتا السر غير متطابقتين';
$string['registration_heading'] = 'تسجيل الطلاب';
$string['registration_enabled'] = 'السماح للطلاب بإنشاء حساب';
$string['filelessons_heading'] = 'دروس الملفات';
$string['filelessonmaxmb'] = 'أكبر حجم للملف (ميجابايت)';
$string['filelessonmaxmb_desc'] = 'أكبر ملف يقدر المدرس يرفعه في درس ملف أو مجلد. الملفات المسموحة: PDF وWord وExcel وPowerPoint والصور (JPG وPNG وWEBP)، ويتم التحقق منها من محتواها. مدير الموقع غير مقيّد.';
$string['err_filelessontype'] = 'لا يمكن رفع "{$a->file}": الملفات المسموحة هي {$a->types}.';
$string['err_filelessonfake'] = '"{$a->file}" ليس ملف {$a->type} حقيقي.';
$string['err_filelessonsize'] = '"{$a->file}" حجمه كبير: أكبر حجم مسموح {$a->max}.';
$string['registration_enabled_desc'] ='يفتح صفحة التسجيل (/local/academy/register.php) والتسجيل من التطبيق. الحساب الجديد يتفعّل فورًا والطالب يدخل بالإيميل. مستقل عن إعداد "التسجيل الذاتي" في Moodle.';

// Strings that were missing in Arabic (English pages showed through).
$string['pluginname'] = 'الأكاديمية';
$string['academy:manageplatform'] = 'إدارة منصة الأكاديمية';
$string['messageprovider:welcome'] = 'رسالة الترحيب';
$string['welcome_subject'] = 'أهلاً بك في {$a}!';
$string['welcome_small'] = 'أهلاً بك في {$a}!';
$string['welcome_body'] = 'أهلاً {$a->name}،

أهلاً بك في {$a->site}! حسابك أصبح مفعّلاً.

تقدر تتصفح الكورسات وتشترك وتبدأ التعلم على طول. سعداء بانضمامك لينا.';
$string['otp_subject'] = '{$a}: كود استعادة كلمة السر';
$string['otp_body'] = 'أهلاً {$a->name}،

كود استعادة كلمة السر الخاص بك على {$a->site} هو: {$a->code}

الكود صالح لمدة {$a->mins} دقيقة. لو ماطلبتش الكود ده تقدر تتجاهل الرسالة.';
$string['notenrolled'] = 'أنت غير مشترك في هذا الكورس';
$string['invalidquizanswer'] = 'هذه الإجابة لا تناسب السؤال ({$a}).';
$string['player_heading'] = 'مشغّل الكورس';
$string['player_heading_desc'] = 'طريقة تنقّل الطالب داخل الكورس في المشغّل (كل أنواع الدروس بتفتح في نفس الإطار).';
$string['player_markcomplete'] = 'إظهار زر "تم الإنجاز"';
$string['player_markcomplete_desc'] = 'للدروس ذات الإكمال اليدوي، يظهر زر "تم الإنجاز" في رأس المشغّل (وينتقل للدرس التالي).';
$string['player_lockorder'] = 'قفل الدروس بالترتيب';
$string['player_lockorder_desc'] = 'الدرس يفتح فقط بعد إكمال كل الدروس السابقة التي تتبع الإكمال. الدروس المقفولة يظهر بجانبها قفل في المنهج.';
$string['player_markcomplete_btn'] = 'تم الإنجاز';
$string['player_completed'] = 'مكتمل';
$string['player_locked'] = 'أكمل الدروس السابقة أولاً';
$string['player_lesson'] = 'الدرس';
$string['player_of'] = 'من';
$string['player_hidecurriculum'] = 'إخفاء المنهج';
$string['player_showcurriculum'] = 'إظهار المنهج';
$string['studentmessaging'] = 'منع المراسلة بين الطلاب';
$string['studentmessaging_desc'] = 'لا يستطيع الطلاب مراسلة بعضهم أو إرسال طلبات إضافة لبعضهم، على الموقع والتطبيق. يظل الطالب قادرًا على مراسلة معلميه، ويستطيع المعلمون والمشرفون والأدمن مراسلة أي شخص. المعلم/المشرف هنا هو كل من لديه صلاحية moodle/site:messageanyuser (المعلم، المعلم غير المحرر، المدير). لا تتأثر محادثات المجموعات التي يفعّلها المعلم لمجموعة داخل الكورس.';
$string['studentmessaging_blocked'] = 'لا يمكنك إرسال رسائل إلى طلاب آخرين.';

// Account page: change photo (classes/local/account_photo.php).
$string['photo_failed'] = 'تعذّر حفظ الصورة. اختر الصورة مرة أخرى.';
$string['photo_notallowed'] = 'لا يمكنك تغيير صورتك على هذا الموقع.';
$string['photo_toobig'] = 'الصورة أكبر من المسموح (الحد {$a}).';
$string['photo_notimage'] = 'اختر صورة بصيغة JPG أو PNG أو GIF أو WebP.';

// تسجيل متعلم اللغة (النموذج القصير).
$string['registrationform'] = 'نموذج تسجيل الطالب';
$string['registrationform_desc'] = 'أكاديمية لغات: الاسم والبريد وكلمة السر واللغة الأم ومستوى العربية في صفحة التسجيل على الموقع. التسجيل من التطبيق يظل بحقول المدرسة.';
$string['registrationform_school'] = 'مدرسة (الصف، الرقم القومي، ولي الأمر)';
$string['registrationform_language'] = 'أكاديمية لغات (نموذج قصير)';
$string['learner_title'] = 'أنشئ حسابك';
$string['learner_subtitle'] = 'ابدأ تعلّم العربية خلال دقائق.';
$string['learner_nativelanguage'] = 'لغتك الأم';
$string['learner_level'] = 'مستواك في العربية';
$string['learner_choose'] = 'اختر…';
$string['learner_agree'] = 'أوافق على <a href="{$a}" target="_blank" rel="noopener">سياسة الخصوصية</a>';
$string['learner_mustagree'] = 'يرجى الموافقة على سياسة الخصوصية للمتابعة.';
$string['learner_submit'] = 'إنشاء الحساب';
$string['learner_haveaccount'] = 'لديك حساب بالفعل؟';
$string['learner_login'] = 'سجّل الدخول';
