<?php
// Adds the two email workflows of setup/workflows/ to Event Trigger (tool_trigger) and switches them on.
// Safe to re-run: a workflow with the same name is left alone.
//
//   php pm/ih-cairo/setup/tool-trigger.php [--sheet=https://script.google.com/macros/s/.../exec]
//
// --sheet adds a third workflow that sends each enrolment to that web app (setup/google-sheet/enrolments.gs).
// It is a workflow of its own, so a failed send is retried without emailing the learner again. Running it
// with another address replaces the old one. The address is a secret: never commit it.
//
// Needed because the plugin's own "Import a workflow" and "Add workflow step" buttons do nothing on
// Moodle 5.2: they load core/modal_factory, which this Moodle version no longer has.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['sheet' => '']);

\core\session\manager::set_user(get_admin());
foreach (glob(__DIR__ . '/workflows/*.json') as $file) {
    $data = \tool_trigger\workflow_process::import_prep(file_get_contents($file));
    if ($DB->record_exists('tool_trigger_workflows', ['name' => $data->workflowname])) {
        cli_writeln('= already there: ' . $data->workflowname);
        continue;
    }
    $data->workflowactive = 1;
    $id = (new \tool_trigger\workflow_process($data))->processform(0, true);
    if (!$id) {
        cli_error('FAILED: ' . $data->workflowname);
    }
    cli_writeln("+ added and active: {$data->workflowname}");
}
if ($options['sheet'] !== '') {
    if (!preg_match('~^https://script\.google\.com/macros/s/[\w-]+/exec$~', $options['sheet'])) {
        cli_error('--sheet must look like https://script.google.com/macros/s/.../exec');
    }
    $name = 'Enrolment to Google Sheet';
    $lookup = fn(string $label, string $class, string $prefix, array $extra): array => ['name' => $label, 'description' => $label,
        'type' => 'lookups', 'stepclass' => "\\tool_trigger\\steps\\lookups\\{$class}", 'outputprefix' => $prefix,
        'stepdesc' => $label, 'typedesc' => 'Lookup'] + $extra;
    $steps = [
        $lookup('Course lookup', 'course_lookup_step', 'course_', ['courseidfield' => 'courseid']),
        $lookup('User lookup', 'user_lookup_step', 'user_', ['useridfield' => 'relateduserid', 'nodeleted' => '1']),
        ['name' => 'Send to sheet', 'description' => 'Send to sheet', 'type' => 'actions',
            'stepclass' => '\tool_trigger\steps\actions\http_post_action_step', 'url' => $options['sheet'], 'httpmethod' => 'POST',
            'httpheaders' => 'Content-Type: application/x-www-form-urlencoded',
            'httpparams' => 'name={user_firstname} {user_lastname}&email={user_email}&course={course_shortname}&when={timecreated}',
            'jsonencode' => '0', 'expectedresponse' => '200', 'stepdesc' => 'HTTP POST', 'typedesc' => 'Action'],
    ];
    foreach ($steps as $i => $step) {
        $steps[$i]['steporder'] = $i;
    }
    foreach ($DB->get_fieldset_select('tool_trigger_workflows', 'id', 'name = ?', [$name]) as $oldid) {
        (new \tool_trigger\workflow_manager())->delete_workflow($oldid);
    }
    $id = (new \tool_trigger\workflow_process((object) ['workflowid' => 0, 'workflowname' => $name,
        'workflowdescription' => ['text' => '<p>Adds a row to a Google Sheet when a learner is enrolled in a course.</p>', 'format' => '1'],
        'eventtomonitor' => '\core\event\user_enrolment_created', 'workflowactive' => 1, 'workflowrealtime' => 0, 'draftmode' => 0,
        'isstepschanged' => 1, 'workflowdebug' => 0, 'stepjson' => json_encode($steps)]))->processform(0, true);
    if (!$id) {
        cli_error("FAILED: {$name}");
    }
    cli_writeln("+ added and active: {$name}");
}
purge_all_caches();
