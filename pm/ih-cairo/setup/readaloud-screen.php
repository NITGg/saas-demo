<?php
// The "Read aloud" screens made clear for learners. Safe to re-run.
//
//   php pm/ih-cairo/setup/readaloud-screen.php
//
// 1. Both activities show the evaluation and the marked words after reading, and the machine
//    evaluation counts as the grade (a teacher's own evaluation still replaces it).
// 2. The two presses of the recorder (microphone test, then the recording) are explained above it.
// 3. Arabic wording for the learner's side of ReadAloud, which its Arabic language pack lacks.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use mod_readaloud\constants;

$steps = '<div class="nit-rec-steps">'
    . '<p dir="rtl">🎤 <strong>١.</strong> اضغط زر الميكروفون وقل أي كلمة: هذا <strong>اختبار للميكروفون فقط</strong> (٤ ثوانٍ).</p>'
    . '<p dir="rtl">🔴 <strong>٢.</strong> عندما يصبح الزر أصفر اضغطه <strong>مرة ثانية</strong> ليبدأ التسجيل، ثم اقرأ النص واضغط زر الإيقاف.</p>'
    . '<p dir="ltr">🎤 <strong>1.</strong> Press the microphone and say anything: this is <strong>only a microphone test</strong> (4 seconds).</p>'
    . '<p dir="ltr">🔴 <strong>2.</strong> When the button turns yellow, press it <strong>again</strong> to start recording. Read the text, then press stop.</p>'
    . '</div>'
    . '<p class="nit-rec-live">🔴 نسجّل الآن: اقرأ النص ثم اضغط زر الإيقاف بالأسفل · Recording: read, then press stop below</p>';

foreach ($DB->get_records('readaloud') as $readaloud) {
    // Everything from our steps on is ours: replaced on a re-run.
    $welcome = preg_replace('~<div class="nit-rec-steps">.*$~s', '', (string) $readaloud->welcome);
    $DB->update_record('readaloud', (object) [
        'id' => $readaloud->id,
        'welcome' => $welcome . $steps,
        'humanpostattempt' => constants::POSTATTEMPT_EVALERRORS,
        'machgrademethod' => constants::MACHINEGRADE_HYBRID,
        'timemodified' => time(),
    ]);
    cli_writeln("+ ReadAloud {$readaloud->id}: evaluation shown, steps explained");
}

$strings = [
    'welcomemenu' => 'اختر من الخيارات التالية.',
    'previewreading' => 'استمع',
    'previewhelp' => 'استمع إلى قراءة النص. لا تحتاج إلى القراءة بصوتك.',
    'landrreading' => 'تدرّب',
    'landrhelp' => 'استمع، ثم كرّر بعد كل جملة وراجع نطقك.',
    'startreading' => 'اقرأ وسجّل',
    'normalhelp' => 'اقرأ النص بصوت عالٍ وبسرعتك الطبيعية، واحصل على التقييم.',
    'notgradedyet' => 'وصل تسجيلك ✅ لا تحتاج إلى فعل شيء الآن. نقيّم قراءتك، وستظهر النتيجة هنا خلال دقائق.',
    'evaluatedmessage' => 'هذه نتيجة آخر قراءة لك:',
    'hiddenevaluationmessage' => 'وصل تسجيلك. شكرًا لك.',
    'secs_till_check' => 'سنبحث عن النتيجة بعد (ثانية): ',
    'checking' => ' … نبحث عن النتيجة … ',
    'waiting' => 'جارٍ التقييم …',
    'fullreport' => 'اعرض الكلمات التي أخطأت فيها',
    'fullreportnoeval' => 'اعرض النص',
    'returnmenu' => 'عودة إلى القائمة',
    'returntomenu' => 'عودة إلى القائمة',
    'backtotop' => 'اعرض النتيجة',
    'reattempt' => 'حاول مرة أخرى',
    'wpm' => 'السرعة',
    'unit_wpm' => 'كلمة في الدقيقة',
    'accuracy' => 'الدقة',
    'accuracy_p' => 'الدقة (%)',
    'unit_percent' => 'بالمئة',
    'grade' => 'الدرجة',
    'grade_p' => 'الدرجة (%)',
    'totalwords' => 'الكلمات المقروءة',
    'unit_words' => 'كلمة',
    'myattemptssummary' => 'ملخص محاولاتك ({$a})',
    'summaryexplainer' => 'متوسط نتائجك وأعلاها في هذا النشاط.',
    'averages' => 'المتوسط',
    'highest' => 'الأعلى',
    'progresschart' => 'تقدّمك',
    'chartexplainer' => 'نتائجك في كل محاولة لقراءة هذا النص.',
    'playbutton' => 'تشغيل',
    'stopbutton' => 'إيقاف',
    'done' => 'تم',
    'confirm_cancel_recording' => 'هل تريد إلغاء التسجيل والخروج من هذه المحاولة؟',
];
$file = make_writable_directory($CFG->langlocalroot . '/ar_local') . '/readaloud.php';
$string = [];
if (is_file($file)) {
    include($file); // Keep any other customised string.
}
$english = get_string_manager()->load_component_strings('mod_readaloud', 'en', true, true);
foreach (array_diff_key($strings, $english) as $id => $unused) {
    cli_problem("- no such ReadAloud text any more, skipped: {$id}");
}
$string = array_merge($string, array_intersect_key($strings, $english));
$php = "<?php\ndefined('MOODLE_INTERNAL') || die();\n";
foreach ($string as $id => $text) {
    $php .= '$string[' . var_export($id, true) . '] = ' . var_export($text, true) . ";\n";
}
file_put_contents($file, $php);
get_string_manager()->reset_caches();
rebuild_course_cache(0, true);
theme_reset_all_caches();
cli_writeln('+ Arabic wording (' . count($string) . ' texts)');
