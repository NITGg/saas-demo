<?php
// Gets the demo ready for testing Poodll in the Moodle app and in our Flutter app. Safe to re-run.
//
//   php pm/ih-cairo/setup/mobile-trial.php [--enrol="Test Test"]
//
// 1. Web services for mobile, frame embedding, embedded-browser login, screenshots allowed.
// 2. The shared pre-login token that getsettings.php publishes. It belongs to an account with no role that
//    cannot sign in, on a service with no functions, so it opens only the pre-login calls. Never printed.
// 3. The Poodll keys (already in the filter) for the voice assignment, voice feedback and speaking question.
// 4. A voice assignment with voice feedback, and a quiz with a speaking question, in lesson 1.
// 5. --enrol: enrols the one account with this full name (or email) as a student of the A1 course.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
[$options] = cli_get_params(['enrol' => '']);
\core\session\manager::set_user(get_admin());

$ml = fn(string $en, string $ar): string => '{mlang en}' . $en . '{mlang}{mlang ar}' . $ar . '{mlang}';
$course = $DB->get_record('course', ['shortname' => 'A1-DEMO'], '*', MUST_EXIST);

// 1. Settings. The core setting class also opens the mobile service, REST and its capability.
set_config('enablewebservices', 1);
$error = (new admin_setting_enablemobileservice('enablemobilewebservice', '', '', 0))->write_setting('1');
if ($error !== '') {
    cli_error($error);
}
set_config('allowframembedding', 1);
set_config('typeoflogin', \tool_mobile\api::LOGIN_VIA_EMBEDDED_BROWSER, 'tool_mobile');
set_config('prevent_screen_recording', 0, 'local_multitopics');
cli_writeln('+ mobile web services, frame embedding, embedded login, screenshots allowed');

// 2. The pre-login token.
$visitor = $DB->get_record('user', ['username' => 'app.visitor', 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0]);
if (!$visitor) {
    $id = user_create_user((object) ['username' => 'app.visitor', 'auth' => 'nologin', 'firstname' => 'App', 'lastname' => 'Visitor',
        'email' => 'app.visitor@example.invalid', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id], false, false);
    $visitor = $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
}
$service = $DB->get_record('external_services', ['shortname' => 'ih_app_visitor']);
if (!$service) {
    $service = (object) ['name' => 'App pre-login (no functions)', 'shortname' => 'ih_app_visitor', 'enabled' => 1,
        'restrictedusers' => 1, 'downloadfiles' => 0, 'uploadfiles' => 0, 'timecreated' => time()];
    $service->id = $DB->insert_record('external_services', $service);
}
$token = $DB->get_field('external_tokens', 'token', ['userid' => $visitor->id, 'externalserviceid' => $service->id], IGNORE_MULTIPLE);
if (!$token) {
    $token = \core_external\util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, $visitor->id, context_system::instance());
}
set_config('admin_token', $token, 'local_multitopics');
set_config('user_token', $token, 'local_multitopics');
cli_writeln('+ pre-login token (no role, no functions)');

// 3. Poodll keys.
$apiuser = (string) get_config('filter_poodll', 'cpapiuser');
$apisecret = (string) get_config('filter_poodll', 'cpapisecret');
if ($apiuser === '' || $apisecret === '') {
    cli_writeln('! Poodll keys are missing: run set-keys.php, then this script again');
} else {
    foreach (['assignsubmission_cloudpoodll', 'assignfeedback_cloudpoodll', 'qtype_cloudpoodll'] as $plugin) {
        set_config('apiuser', $apiuser, $plugin);
        set_config('apisecret', $apisecret, $plugin);
    }
    cli_writeln('+ Poodll keys for the assignment, the feedback and the question');
}

// 4. Activities, found again by their ID number.
$cmof = fn(string $idnumber) => $DB->get_record('course_modules',
    ['course' => $course->id, 'idnumber' => $idnumber, 'deletioninprogress' => 0]);
$base = fn(string $module, string $idnumber, string $name, string $intro): stdClass => (object) [
    'modulename' => $module, 'module' => $DB->get_field('modules', 'id', ['name' => $module], MUST_EXIST),
    'course' => $course->id, 'section' => 1, 'visible' => 1, 'visibleoncoursepage' => 1, 'cmidnumber' => $idnumber,
    'groupmode' => 0, 'groupingid' => 0, 'completion' => COMPLETION_TRACKING_NONE, 'availability' => null,
    'name' => $name, 'introeditor' => ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => 0]];

if (!$cmof('ih-voice-assign')) {
    $sub = 'assignsubmission_cloudpoodll_';
    $fb = 'assignfeedback_cloudpoodll_';
    $data = $base('assign', 'ih-voice-assign', '🎤 واجب صوتي · Voice assignment «عرّف بنفسك» (L1)',
        '<p>' . $ml('Record yourself for about 30 seconds: say hello, your name and where you are from. Your teacher answers with a voice message.',
            'سجّل صوتك نحو 30 ثانية: ألقِ التحية، واذكر اسمك ومن أين أنت. يردّ عليك المدرس برسالة صوتية.') . '</p>');
    foreach (['alwaysshowdescription' => 1, 'submissiondrafts' => 0, 'requiresubmissionstatement' => 0, 'sendnotifications' => 0,
            'sendlatenotifications' => 0, 'sendstudentnotifications' => 0, 'duedate' => 0, 'cutoffdate' => 0, 'gradingduedate' => 0,
            'allowsubmissionsfromdate' => 0, 'grade' => 10, 'gradepass' => 0, 'teamsubmission' => 0, 'requireallteammemberssubmit' => 0,
            'teamsubmissiongroupingid' => 0, 'blindmarking' => 0, 'hidegrader' => 0, 'attemptreopenmethod' => 'manual',
            'maxattempts' => -1, 'markingworkflow' => 0, 'markingallocation' => 0, 'markinganonymous' => 0, 'timelimit' => 0,
            'submissionattachments' => 0, 'activityeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            $sub . 'enabled' => 1, $sub . 'recordertype' => 'audio', $sub . 'recorderskin' => 'onetwothree', $sub . 'timelimit' => 60,
            $sub . 'safesave' => 1, $sub . 'secureplayback' => 0, $sub . 'noaudiofilters' => 0, $sub . 'expiredays' => 365,
            $sub . 'boardsize' => '450x300', $sub . 'language' => 'ar-SA', $sub . 'enabletranscription' => 1, $sub . 'enabletranscode' => 1,
            $sub . 'playertype' => 'transcript', $sub . 'playertypestudent' => 'transcript',
            $fb . 'enabled' => 1, $fb . 'recordertype' => 'audio', $fb . 'recorderskin' => 'onetwothree', $fb . 'timelimit' => 0,
            $fb . 'expiredays' => 365, $fb . 'language' => 'ar-SA', $fb . 'correctionslanguage' => 'ar-SA',
            $fb . 'enabletranscription' => 0, $fb . 'enabletranscode' => 1, $fb . 'playertype' => 'default',
            $fb . 'playertypestudent' => 'default', 'assignfeedback_comments_enabled' => 1] as $name => $value) {
        $data->$name = $value;
    }
    create_module($data);
    cli_writeln('+ voice assignment with voice feedback');
}

$quizcm = $cmof('ih-voice-quiz');
if (!$quizcm) {
    $data = $base('quiz', 'ih-voice-quiz', '🎤 سؤال محادثة · Speaking quiz (L1)',
        '<p>' . $ml('One speaking question. The teacher listens and grades it.', 'سؤال محادثة واحد، يستمع إليه المدرس ويصحّحه.') . '</p>');
    foreach (['timeopen' => 0, 'timeclose' => 0, 'timelimit' => 0, 'overduehandling' => 'autosubmit', 'graceperiod' => 0,
            'preferredbehaviour' => 'deferredfeedback', 'canredoquestions' => 0, 'attempts' => 0, 'attemptonlast' => 0,
            'grademethod' => QUIZ_ATTEMPTLAST, 'decimalpoints' => 2, 'questiondecimalpoints' => -1, 'questionsperpage' => 1,
            'navmethod' => 'free', 'shuffleanswers' => 0, 'sumgrades' => 0, 'grade' => 10, 'gradepass' => 0, 'quizpassword' => '',
            'subnet' => '', 'browsersecurity' => '-', 'delay1' => 0, 'delay2' => 0, 'showuserpicture' => 0, 'showblocks' => 0,
            'feedbacktext' => [['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0]], 'feedbackboundaries' => []] as $name => $value) {
        $data->$name = $value;
    }
    foreach (['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback'] as $f) {
        foreach (['during', 'immediately', 'open', 'closed'] as $when) {
            $data->{$f . $when} = $when === 'during' ? 0 : 1;
        }
    }
    $quizcm = $DB->get_record('course_modules', ['id' => create_module($data)->coursemodule], '*', MUST_EXIST);
    cli_writeln('+ speaking quiz');
}
if (!$DB->record_exists('quiz_slots', ['quizid' => $quizcm->instance])) {
    // The question lives in the quiz's own question bank.
    $context = context_module::instance($quizcm->id);
    $category = question_get_default_category($context->id, true);
    $empty = ['text' => '', 'format' => FORMAT_HTML];
    $form = (object) ['category' => "{$category->id},{$context->id}", 'context' => $context, 'name' => 'Speaking: introduce yourself (L1)',
        'questiontext' => ['text' => '<p>' . $ml('Say hello, then your name and your country.', 'ألقِ التحية، ثم قل اسمك وبلدك.') . '</p>',
            'format' => FORMAT_HTML],
        'generalfeedback' => $empty, 'defaultmark' => 1, 'penalty' => 0, 'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
        'idnumber' => null, 'timelimit' => 60, 'language' => 'ar-SA', 'expiredays' => 365, 'transcriber' => 1, 'transcode' => 1,
        'audioskin' => 'onetwothree', 'videoskin' => 'onetwothree', 'safesave' => 1, 'studentplayer' => 1, 'teacherplayer' => 1,
        'noaudiofilters' => 0, 'responseformat' => 'audio', 'graderinfo' => $empty];
    $question = question_bank::get_qtype('cloudpoodll')->save_question(
        (object) ['qtype' => 'cloudpoodll', 'category' => $category->id], $form);
    $quiz = $DB->get_record('quiz', ['id' => $quizcm->instance], '*', MUST_EXIST);
    $quiz->cmid = $quizcm->id;
    quiz_add_quiz_question($question->id, $quiz);
    \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    cli_writeln('+ speaking question');
}

// 5. The tester's enrolment.
if ($options['enrol'] !== '') {
    $users = $DB->get_records_select('user', 'deleted = 0 AND suspended = 0 AND (' . $DB->sql_concat('firstname', "' '", 'lastname')
        . ' = :fullname OR email = :email)', ['fullname' => $options['enrol'], 'email' => $options['enrol']]);
    if (count($users) !== 1) {
        cli_writeln('! enrolment skipped: ' . count($users) . ' accounts match. Run again with --enrol=<email>');
    } else {
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual', 'status' => ENROL_INSTANCE_ENABLED], '*', MUST_EXIST);
        enrol_get_plugin('manual')->enrol_user($instance, reset($users)->id,
            $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST));
        cli_writeln('+ enrolled as a student');
    }
}
rebuild_course_cache($course->id, true);
purge_all_caches();
cli_writeln('Done. Activities: ' . implode(', ', array_map(fn($i) => $i . ' = cmid ' . $cmof($i)->id, ['ih-voice-assign', 'ih-voice-quiz'])));
