<?php
/**
 * Imports the lessons' vocabulary (setup/vocabulary/lesson-NN.csv) into the course glossary
 * «قاموس الدورة · Course glossary», which the Arabic tutor (local_nit_assistant, lesson_vocab) looks
 * words up in. Safe to run again: it updates the entries it made and never touches other entries.
 *
 *   docker exec -u www-data <app container> php /var/www/html/pm/ih-cairo/setup/course-glossary.php [course shortname]
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/glossary/lib.php');

const GLOSSARY_IDNUMBER = 'nit-course-glossary';

\core\session\manager::set_user(get_admin());
$course = $DB->get_record('course', ['shortname' => $argv[1] ?? 'A1-DEMO'], '*', MUST_EXIST);

$cm = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => GLOSSARY_IDNUMBER, 'deletioninprogress' => 0]);
if (!$cm) {
    $info = create_module((object) [
        'modulename' => 'glossary',
        'course' => $course->id,
        'section' => 0,
        'visible' => 1,
        'cmidnumber' => GLOSSARY_IDNUMBER,
        'name' => 'قاموس الدورة · Course glossary',
        'introeditor' => ['text' => '<p>كلمات الدروس مع النطق والمعنى ومثال لكل كلمة.<br>The words of the lessons, with '
            . 'pronunciation, meaning and an example each.</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
        'displayformat' => 'dictionary',
        'mainglossary' => 0,
        'usedynalink' => 0, // No links inside quizzes and pages.
        'defaultapproval' => 1,
        'allowduplicatedentries' => 1, // A word may come back in a later lesson.
        'allowcomments' => 0,
        'entbypage' => 30,
        'showalphabet' => 0, // The alphabet index is the interface language's.
        'showspecial' => 0,
        'showall' => 1,
        'assessed' => 0,
        'scale' => 0,
        'completion' => COMPLETION_TRACKING_NONE,
    ]);
    $glossaryid = (int) $info->instance;
    echo "created the glossary (cm {$info->coursemodule})\n";
} else {
    $glossaryid = (int) $cm->instance;
    echo "glossary found (cm {$cm->id})\n";
}

$count = ['added' => 0, 'updated' => 0];
foreach (glob(__DIR__ . '/vocabulary/lesson-*.csv') as $file) {
    $lesson = (int) substr(basename($file, '.csv'), strlen('lesson-'));
    $handle = fopen($file, 'r');
    $head = fgetcsv($handle, null, ',', '"', '');
    $category = ['glossaryid' => $glossaryid, 'name' => "Lesson {$lesson} · الدرس {$lesson}"];
    $categoryid = $DB->get_field('glossary_categories', 'id', $category)
        ?: $DB->insert_record('glossary_categories', (object) ($category + ['usedynalink' => 0]));
    while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
        if (count($line) !== count($head)) {
            cli_error(basename($file) . ': wrong number of columns in "' . implode(',', $line) . '"');
        }
        $w = array_combine($head, $line);
        $ltr = static fn(string $class, string $text): string => '<span class="' . $class . '" dir="ltr">' . s($text) . '</span>';
        $definition = '<p><span class="nit-v-ar" lang="ar" dir="rtl">' . s($w['arabic_vowelled']) . '</span><br>'
            . $ltr('nit-v-tr', $w['transliteration']) . '<br>' . $ltr('nit-v-en', $w['english']) . '</p>'
            . '<p><span class="nit-v-ex" lang="ar" dir="rtl">' . s($w['example_ar']) . '</span><br>'
            . $ltr('nit-v-exen', $w['example_en']) . '</p>'
            . ($w['reply_or_note'] !== '' ? '<p><span class="nit-v-note" dir="auto">' . s($w['reply_or_note']) . '</span></p>' : '');
        $entry = $DB->get_record_sql(
            'SELECT e.*
               FROM {glossary_entries} e
               JOIN {glossary_entries_categories} ec ON ec.entryid = e.id
              WHERE ec.categoryid = ? AND e.concept = ?',
            [$categoryid, $w['arabic']],
            IGNORE_MULTIPLE
        );
        if ($entry) {
            if ($entry->definition !== $definition) {
                $DB->update_record('glossary_entries', (object) ['id' => $entry->id, 'definition' => $definition,
                    'timemodified' => time()]);
                $count['updated']++;
            }
            continue;
        }
        $entryid = $DB->insert_record('glossary_entries', (object) [
            'glossaryid' => $glossaryid, 'userid' => $USER->id, 'concept' => $w['arabic'], 'definition' => $definition,
            'definitionformat' => FORMAT_HTML, 'definitiontrust' => 0, 'attachment' => '', 'timecreated' => time(),
            'timemodified' => time(), 'teacherentry' => 1, 'sourceglossaryid' => 0, 'usedynalink' => 0, 'casesensitive' => 0,
            'fullmatch' => 0, 'approved' => 1,
        ]);
        $DB->insert_record('glossary_entries_categories', (object) ['categoryid' => $categoryid, 'entryid' => $entryid]);
        $count['added']++;
    }
    fclose($handle);
}
rebuild_course_cache($course->id, true);
echo "entries: {$count['added']} added, {$count['updated']} updated, "
    . $DB->count_records('glossary_entries', ['glossaryid' => $glossaryid]) . " in total\n";
