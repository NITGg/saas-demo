<?php
// Adds the two email workflows of setup/workflows/ to Event Trigger (tool_trigger) and switches them on.
// Safe to re-run: a workflow with the same name is left alone.
//
//   php pm/ih-cairo/setup/tool-trigger.php
//
// Needed because the plugin's own "Import a workflow" and "Add workflow step" buttons do nothing on
// Moodle 5.2: they load core/modal_factory, which this Moodle version no longer has.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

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
purge_all_caches();
