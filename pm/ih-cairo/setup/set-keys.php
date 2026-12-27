<?php
// Puts the demo's service keys into this site. The keys come in on STDIN (the keys.md file) and are
// never printed. Test payments only. Run by the site owner:
//   php pm/ih-cairo/setup/set-keys.php [--no-check] < keys.md

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_nit_core\helper\crypto;

$keys = [];
$section = '';
foreach (preg_split('/\R/', stream_get_contents(STDIN)) as $line) {
    if (preg_match('/^##\s*\d+\.\s*(\w+)/', $line, $m)) {
        $section = strtolower($m[1]);
    } else if ($section && preg_match('/^\|\s*([A-Za-z ]+?)\s*(?:\([^|]*\))?\s*\|\s*`([^`]+)`\s*\|/', $line, $m)) {
        $value = trim($m[2]);
        if ($value !== '' && trim($value, '.') !== '') {
            $keys[$section][strtolower($m[1])] = $value;
        }
    }
}
$need = [
    'poodll' => ['api username', 'secret key'],
    'kashier' => ['merchant id', 'api key', 'secret key'],
    'gemini' => ['api key'],
];
foreach ($need as $service => $names) {
    foreach ($names as $name) {
        if (empty($keys[$service][$name])) {
            cli_error("Missing in the file: {$service} / {$name}. Nothing was changed.");
        }
    }
}
if (!crypto::is_configured()) {
    cli_error('$CFG->nit_crypto_key is missing or has the wrong format in config.php. Nothing was changed.');
}

// Poodll: the filter, then every activity that keeps its own copy.
set_config('cpapiuser', $keys['poodll']['api username'], 'filter_poodll');
set_config('cpapisecret', $keys['poodll']['secret key'], 'filter_poodll');
foreach (['mod_readaloud', 'mod_minilesson', 'mod_solo', 'mod_wordcards', 'qtype_cloudpoodll', 'tiny_poodll'] as $plugin) {
    if (get_config($plugin, 'version')) {
        set_config('apiuser', $keys['poodll']['api username'], $plugin);
        set_config('apisecret', $keys['poodll']['secret key'], $plugin);
    }
}
cli_writeln('+ Poodll');

// Kashier: the TEST credentials and mode; the live ones are not touched.
set_config('payment_mode', 'test', 'paymentprovider_kashier');
set_config('test_merchant_id', $keys['kashier']['merchant id'], 'paymentprovider_kashier');
set_config('test_api_key', crypto::encrypt($keys['kashier']['api key']), 'paymentprovider_kashier');
set_config('test_secret_key', crypto::encrypt($keys['kashier']['secret key']), 'paymentprovider_kashier');
$DB->set_field('local_payments_providers', 'enabled', 1, ['name' => 'kashier']);
cli_writeln('+ Kashier (test mode, enabled)');

// The assistant on Gemini, with a small daily limit.
set_config('provider', 'gemini', 'local_nit_assistant');
set_config('geminikey', crypto::encrypt($keys['gemini']['api key']), 'local_nit_assistant');
if ((float) get_config('local_nit_assistant', 'dailybudget') <= 0) {
    set_config('dailybudget', '1', 'local_nit_assistant');
}
set_config('enabled', 1, 'local_nit_assistant');
cli_writeln('+ Assistant (Gemini, up to 1 USD a day)');
purge_all_caches();

if (in_array('--no-check', $argv, true)) {
    exit(0);
}
cli_writeln('Checking with the services...');
$token = \mod_readaloud\utils::fetch_token($keys['poodll']['api username'], $keys['poodll']['secret key'], true);
cli_writeln('Poodll: ' . ($token ? 'OK' : 'REFUSED - check the username and secret'));
$ai = \local_nit_assistant\llm\check::run();
cli_writeln('Gemini: ' . ($ai['ok'] ? "OK ({$ai['model']})" : 'FAILED - ' . str_replace($keys['gemini']['api key'], '***', $ai['error'])));
cli_writeln('Kashier: saved; proven only by a test payment.');
