<?php
// Applies the A1 demo course set-up: category, bilingual name, lesson 2 locked until the
// lesson 1 quiz is passed, the Arabic/English certificate and the price. Safe to re-run.
//
//   php pm/ih-cairo/design/course.php
//
// Data only (what a manager could set on the course pages): no code is changed.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
\core\session\manager::set_user(get_admin());

$ml = fn(string $en, string $ar): string => '{mlang en}' . $en . '{mlang}{mlang ar}' . $ar . '{mlang}';
$course = $DB->get_record('course', ['shortname' => 'A1-DEMO'], '*', MUST_EXIST);

// 1. Category and course details.
$category = $DB->get_record('course_categories', ['idnumber' => 'ih-arabic']);
if (!$category) {
    $category = \core_course_category::create((object) ['name' => $ml('Arabic for non-native speakers', 'العربية للناطقين بغيرها'),
        'idnumber' => 'ih-arabic', 'parent' => 0]);
}
update_course((object) ['id' => $course->id, 'category' => $category->id,
    'fullname' => $ml('Arabic for Beginners A1', 'العربية للمبتدئين A1'),
    'summary' => '<p>' . $ml('Greet people, introduce yourself and hold your first short conversations. Reading, listening, voice practice and a quiz in every lesson.',
        'ألقِ التحية وعرّف بنفسك وأجرِ أولى محادثاتك القصيرة. قراءة واستماع وتدريب صوتي واختبار في كل درس.') . '</p>',
    'summaryformat' => FORMAT_HTML, 'enablecompletion' => 1]);
if ($empty = $DB->get_record('course_categories', ['name' => 'Category 1'])) {
    if (!$DB->record_exists('course', ['category' => $empty->id])) {
        \core_course_category::get($empty->id)->update(['visible' => 0]);
    }
}
$fs = get_file_storage();
$coursectx = context_course::instance($course->id)->id;
$fs->delete_area_files($coursectx, 'course', 'overviewfiles');
$fs->create_file_from_pathname(['contextid' => $coursectx, 'component' => 'course', 'filearea' => 'overviewfiles',
    'itemid' => 0, 'filepath' => '/', 'filename' => 'course-a1.svg'], __DIR__ . '/course-a1.svg');
cli_writeln('+ category, name, summary, picture');

// 2. Sections: lesson 2 opens after the lesson 1 quiz is passed; section 3 holds the certificate.
$quizzes = $DB->get_records_sql("SELECT cs.section, cm.id FROM {course_modules} cm
    JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz' JOIN {course_sections} cs ON cs.id = cm.section
    WHERE cm.course = ? AND cm.deletioninprogress = 0", [$course->id]);
$passed = fn(int $cmid): array => ['type' => 'completion', 'cm' => $cmid, 'e' => COMPLETION_COMPLETE_PASS];
$rule = fn(array $conditions): string => json_encode(['op' => '&', 'c' => $conditions,
    'showc' => array_fill(0, count($conditions), true)]);
$section = fn(int $n): stdClass => $DB->get_record('course_sections', ['course' => $course->id, 'section' => $n], '*', MUST_EXIST);
course_update_section($course->id, $section(2), ['availability' => $rule([$passed((int) $quizzes[1]->id)])]);
course_update_section($course->id, $section(3), ['name' => $ml('Your certificate', 'شهادتك')]);
if ($last = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 4])) {
    if (trim((string) $last->sequence) === '') {
        course_update_section($course->id, $last, ['visible' => 0]); // Empty: lesson 3 comes from IH Cairo.
    }
}
cli_writeln('+ lesson 2 locked, certificate section');

// 3. Certificate.
$certrule = $rule([$passed((int) $quizzes[1]->id), $passed((int) $quizzes[2]->id)]);
$certname = $ml('Course certificate', 'شهادة الدورة');
$cert = $DB->get_record('customcert', ['course' => $course->id]);
if (!$cert) {
    [$module, , , , $data] = prepare_new_moduleinfo_data($course, 'customcert', 3);
    $data->name = $certname;
    $data->intro = '';
    $data->introformat = FORMAT_HTML;
    $data->introeditor = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];
    $data->availabilityconditionsjson = $certrule;
    $data->completion = COMPLETION_TRACKING_AUTOMATIC;
    $data->completionview = 1;
    $data->requiredtime = 0;
    $data->emailstudents = 1;
    $data->emailteachers = 0;
    $data->emailothers = '';
    $data->verifyany = 1;
    $data->deliveryoption = 'I';
    $data = add_moduleinfo($data, $course);
    $cert = $DB->get_record('customcert', ['id' => $data->instance], '*', MUST_EXIST);
}
$DB->set_field('customcert', 'name', $certname, ['id' => $cert->id]);
// 'verifyany' + site setting: the QR code opens for anyone who has it.
set_config('verifyallcertificates', 1, 'customcert');

$page = $DB->get_record('customcert_pages', ['templateid' => $cert->templateid], '*', IGNORE_MULTIPLE);
$DB->update_record('customcert_pages', (object) ['id' => $page->id, 'width' => 297, 'height' => 210,
    'leftmargin' => 0, 'rightmargin' => 0, 'timemodified' => time()]);
$DB->delete_records('customcert_elements', ['pageid' => $page->id]); // This script owns the layout.

$certctx = context_module::instance(get_coursemodule_from_instance('customcert', $cert->id)->id);
$fs = get_file_storage();
$file = ['contextid' => $certctx->id, 'component' => 'mod_customcert', 'filearea' => 'image', 'itemid' => 0, 'filepath' => '/', 'filename' => 'ih-logo.png'];
if (!$fs->file_exists(...array_values($file))) {
    $fs->create_file_from_pathname($file, __DIR__ . '/ih-logo.png');
}
$ink = '#1E2257';
$muted = '#565B82';
$font = 'freeserif'; // Joins Arabic letters correctly in the PDF.
$text = fn(string $value, int $size, string $colour, string $f = 'freeserif'): array =>
    ['text' => $value, 'font' => $f, 'fontsize' => $size, 'colour' => $colour, 'width' => 260];
$style = fn(int $size, string $colour): array => ['font' => $font, 'fontsize' => $size, 'colour' => $colour, 'width' => 260];
$elements = [
    ['border', 'Frame', ['width' => 3, 'colour' => '#3B44B5'], 0, 0],
    ['image', 'Logo', ['contextid' => $certctx->id, 'filearea' => 'image', 'itemid' => 0, 'filepath' => '/',
        'filename' => 'ih-logo.png', 'width' => 62, 'height' => 18, 'alphachannel' => 1], 117, 16],
    ['text', 'Title AR', $text('شهادة إتمام', 34, '#3B44B5'), 148, 42],
    ['text', 'Title EN', $text('Certificate of Completion', 20, '#3B44B5'), 148, 58],
    // One language per line: the PDF library reverses the words of a mixed line.
    ['text', 'Intro AR', $text('نشهد بأن', 14, $muted), 148, 71],
    ['text', 'Intro EN', $text('This certifies that', 13, $muted), 148, 78],
    ['studentname', 'Learner', $style(30, $ink), 148, 86],
    ['text', 'Did AR', $text('قد أتمّ بنجاح دورة', 14, $muted), 148, 102],
    ['text', 'Did EN', $text('has successfully completed', 13, $muted), 148, 109],
    ['text', 'Course AR', $text('العربية للمبتدئين A1', 22, $ink), 148, 117],
    ['text', 'Course EN', $text('Arabic for Beginners A1', 17, $ink), 148, 129],
    ['date', 'Date', ['dateitem' => '-1', 'dateformat' => 'strftimedate'] + $style(14, $muted), 148, 141],
    ['qrcode', 'QR', ['width' => 26, 'height' => 26], 135, 152],
    ['code', 'Code', $style(11, $muted), 148, 179],
    ['text', 'Sample AR', $text('نموذج للعرض فقط', 10, '#6B4A00'), 148, 186],
    ['text', 'Sample EN', $text('Demo sample', 10, '#6B4A00'), 148, 191],
];
foreach ($elements as $i => [$type, $name, $payload, $x, $y]) {
    $DB->insert_record('customcert_elements', (object) ['pageid' => $page->id, 'name' => $name, 'element' => $type,
        'data' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'posx' => $x, 'posy' => $y,
        'refpoint' => in_array($type, ['border', 'image', 'qrcode'], true) ? 0 : 1,
        'alignment' => in_array($type, ['border', 'image', 'qrcode'], true) ? 'L' : 'C',
        'sequence' => $i + 1, 'timecreated' => time(), 'timemodified' => time()]);
}
cli_writeln('+ certificate');

// 4. The course is complete when both lesson quizzes are complete.
foreach ($quizzes as $q) {
    if (!$DB->record_exists('course_completion_criteria', ['course' => $course->id, 'moduleinstance' => $q->id])) {
        $DB->insert_record('course_completion_criteria', (object) ['course' => $course->id,
            'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY, 'module' => 'quiz', 'moduleinstance' => $q->id]);
    }
}
cli_writeln('+ course completion');

// 5. Price: 1,500 EGP. The gateway stays off until the test keys are typed in.
$price = ['courseid' => $course->id, 'country' => '*', 'currency' => 'EGP', 'price' => 1500, 'is_default' => 1,
    'is_active' => 1, 'created_by' => get_admin()->id, 'timemodified' => time()];
if ($id = $DB->get_field('local_payments_course_prices', 'id', ['courseid' => $course->id, 'is_default' => 1], IGNORE_MULTIPLE)) {
    $DB->update_record('local_payments_course_prices', (object) (['id' => $id] + $price));
} else {
    $DB->insert_record('local_payments_course_prices', (object) ($price + ['timecreated' => time()]));
}
cli_writeln('+ price 1,500 EGP');

rebuild_course_cache($course->id, true);
purge_all_caches();
\theme_nit\local\editor::prewarm_theme_css();
cli_writeln('Done.');
