<?php
// Has Poodll prepare the two ReadAloud passages again (model voice timings, speech model) - what
// opening each activity's settings and pressing Save does. Needed once after the keys are set.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/readaloud/lib.php');

\core\session\manager::set_user(get_admin());
foreach ($DB->get_records('readaloud') as $readaloud) {
    $cm = get_coursemodule_from_instance('readaloud', $readaloud->id, $readaloud->course, false, MUST_EXIST);
    $readaloud->instance = $readaloud->id;
    $readaloud->coursemodule = $cm->id;
    // The form's editors and picture, as the form would send them back unchanged.
    $context = context_module::instance($cm->id);
    foreach (readaloud_get_editornames() as $editor) {
        $readaloud = file_prepare_standard_editor($readaloud, $editor, readaloud_editor_no_files_options($context),
            $context, 'mod_readaloud', $editor, 0);
    }
    $draft = 0;
    file_prepare_draft_area($draft, $context->id, 'mod_readaloud', 'passagepicture', 0, readaloud_picturefile_options($context));
    $picture = $readaloud->passagepicture;
    $readaloud->passagepicture = $draft;
    readaloud_update_instance($readaloud);
    $DB->set_field('readaloud', 'passagepicture', $picture, ['id' => $readaloud->id]);
    $now = $DB->get_record('readaloud', ['id' => $readaloud->id]);
    $words = count(json_decode((string) $now->modelaudiomatches, true) ?: []);
    cli_writeln("ReadAloud {$now->id}: " . ($words ? "OK, voice timings for {$words} words" : 'FAILED, no voice timings'));
}
rebuild_course_cache(0, true);
