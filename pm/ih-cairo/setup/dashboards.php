<?php
/**
 * Dashboards (/my), spec §5:
 * - puts the "Academy status" block at the top of the block dashboard. Learners and teachers never see that
 *   dashboard (theme/nit/layout/mydashboard.php draws theirs), and the block is empty without
 *   block/nit_status:view, so only admins see it;
 * - takes "Private files" and "Online users" off the default dashboard, as the spec asks.
 * Safe to run again.
 *
 *   docker exec -u www-data <app container> php /var/www/html/pm/ih-cairo/setup/dashboards.php
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/my/lib.php');

\core\session\manager::set_user(get_admin());

// The default dashboard, and the pages of admins who already made theirs (they no longer follow the default).
$pages = $DB->get_records_select('my_pages', "userid IS NULL AND private = 1 AND name = '__default'");
foreach (get_admins() as $admin) {
    $pages += $DB->get_records('my_pages', ['userid' => $admin->id, 'private' => 1, 'name' => '__default']);
}
foreach ($pages as $page) {
    $context = $page->userid ? context_user::instance($page->userid) : context_system::instance();
    $where = ['parentcontextid' => $context->id, 'pagetypepattern' => 'my-index', 'subpagepattern' => $page->id];
    if (!$page->userid) {
        foreach (['private_files', 'online_users'] as $name) {
            foreach ($DB->get_records('block_instances', $where + ['blockname' => $name]) as $block) {
                blocks_delete_instance($block);
                echo "default dashboard: {$name} removed\n";
            }
        }
    }
    $label = $page->userid ? "dashboard of user {$page->userid}" : 'default dashboard';
    if ($DB->record_exists('block_instances', $where + ['blockname' => 'nit_status'])) {
        echo "{$label}: status block already there\n";
        continue;
    }
    $moodlepage = new moodle_page();
    $moodlepage->set_context($context);
    $moodlepage->set_pagelayout('mydashboard');
    $moodlepage->set_pagetype('my-index');
    $moodlepage->set_subpage($page->id);
    $moodlepage->blocks->add_region('content', false);
    $moodlepage->blocks->add_block('nit_status', 'content', -10, false, 'my-index', $page->id);
    echo "{$label}: status block added\n";
}
