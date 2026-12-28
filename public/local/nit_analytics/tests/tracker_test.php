<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_nit_analytics;

/**
 * Consent gating, page settings for the loader, UTM capture (session + cookie) and sign-up attribution.
 *
 * @package    local_nit_analytics
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_analytics\tracker
 * @covers     \local_nit_analytics\observer
 */
final class tracker_test extends \advanced_testcase {

    /** @var array Consent cookie for "accepted". */
    const GRANTED = [tracker::CONSENT_COOKIE => 'granted'];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    protected function tearDown(): void {
        unset($_COOKIE[tracker::CONSENT_COOKIE]);
        parent::tearDown();
    }

    /**
     * Valid ids are accepted (case-insensitively); malformed ones — including script injection —
     * are dropped and never reach the page.
     *
     * @return void
     */
    public function test_ids_are_validated(): void {
        set_config('ga4_id', 'g-abc123xyz', 'local_nit_analytics');
        set_config('gtm_id', "GTM-12';alert(1)//", 'local_nit_analytics');
        set_config('meta_pixel_id', '1234567890', 'local_nit_analytics');

        $this->assertSame('G-ABC123XYZ', tracker::id('ga4_id'));
        $this->assertSame('', tracker::id('gtm_id'));
        $this->assertSame('1234567890', tracker::id('meta_pixel_id'));

        $html = tracker::head_html();
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringContainsString('"gtm":""', $html, 'a rejected GTM id never reaches the page');

        foreach (['GTM-', 'G-ABCD12', 'GTM-AB CD', 'UA-12345-1', "GTM-ABCD12\n<script>"] as $bad) {
            set_config('gtm_id', $bad, 'local_nit_analytics');
            $this->assertSame('', tracker::id('gtm_id'), $bad);
        }
        set_config('gtm_id', ' gtm-abcd12 ', 'local_nit_analytics');
        $this->assertSame('GTM-ABCD12', tracker::id('gtm_id'));
    }

    /**
     * The <head> HTML the hook adds for the current user and page.
     *
     * @param string $choice consent cookie value, '' = not answered
     * @return string
     */
    private function head(string $choice): string {
        global $PAGE;
        unset($_COOKIE[tracker::CONSENT_COOKIE]);
        if ($choice !== '') {
            $_COOKIE[tracker::CONSENT_COOKIE] = $choice;
        }
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_pagelayout('standard');
        $hook = new \core\hook\output\before_standard_head_html_generation($PAGE->get_renderer('core'));
        local\hook_callbacks::before_standard_head_html_generation($hook);
        return $hook->get_output();
    }

    /**
     * Before consent the page names no tracker address and carries no event; the event goes out on
     * the first page after consent, once.
     *
     * @covers \local_nit_analytics\local\hook_callbacks
     * @covers \local_nit_analytics\queue
     * @return void
     */
    public function test_nothing_emitted_without_consent(): void {
        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
        $user = $this->getDataGenerator()->create_user(); // A sign-up: nobody is logged in.
        $this->setUser($user);

        foreach (['', 'yes please'] as $choice) {
            $html = $this->head($choice);
            $this->assertStringContainsString('js/consent.js', $html);
            $this->assertStringContainsString('"events":[]', $html);
            $this->assertStringNotContainsString('googletagmanager', $html);
            $this->assertStringNotContainsString('sign_up', $html, 'only the exact value "granted" counts');
        }

        $this->assertStringContainsString('"event":"sign_up"', $this->head('granted'));
        $this->assertStringNotContainsString('sign_up', $this->head('granted'), 'a reload does not send it again');
    }

    /**
     * A refusal drops what was waiting: accepting later does not bring it back.
     *
     * @return void
     */
    public function test_refusal_drops_waiting_events(): void {
        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertStringNotContainsString('sign_up', $this->head('denied'));
        $this->assertStringNotContainsString('sign_up', $this->head('granted'));
    }

    /**
     * The loader script holds the only tracker addresses, and loads nothing before its consent check.
     *
     * @return void
     */
    public function test_loader_checks_consent_first(): void {
        $js = file_get_contents(__DIR__ . '/../js/consent.js');
        $gate = strpos($js, "if (loaded || choice() !== 'granted') { return; }");
        $this->assertNotFalse($gate);
        foreach (['googletagmanager.com/gtm.js', 'googletagmanager.com/gtag/js', 'connect.facebook.net'] as $address) {
            $this->assertGreaterThan($gate, strpos($js, $address), $address);
        }
    }

    /**
     * No ids configured, frames and popups, the mobile app, admins: no banner and no script.
     *
     * @return void
     */
    public function test_pages_without_banner(): void {
        global $SESSION;
        $this->setGuestUser();
        $this->assertFalse(tracker::page_eligible('standard'), 'nothing to ask when there is no tracker');

        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
        foreach (['standard', 'login', 'frontpage', 'nit_fullwidth'] as $layout) {
            $this->assertTrue(tracker::page_eligible($layout), $layout);
        }
        $this->assertFalse(tracker::page_eligible('popup'));
        $this->assertFalse(tracker::page_eligible('embedded', 'mod-page-view'));
        $this->assertTrue(tracker::page_eligible('embedded', 'local-academy-register'), 'the sign-up page');

        $SESSION->theme_nit_appembed = 1;
        $this->assertFalse(tracker::page_eligible('standard'), 'the app web view');
        unset($SESSION->theme_nit_appembed);
        \core_useragent::instance(true, 'Mozilla/5.0 (Linux; Android 14) MoodleMobile 4.4.0');
        $this->assertFalse(tracker::page_eligible('standard'), 'the app user agent');
        \core_useragent::instance(true, 'Mozilla/5.0 (X11; Linux x86_64)');
        $this->assertTrue(tracker::page_eligible('standard'), 'a normal browser again');

        $this->setAdminUser();
        $this->assertFalse(tracker::page_eligible('standard'));
        set_config('trackadmins', 1, 'local_nit_analytics');
        $this->assertTrue(tracker::page_eligible('standard'));
    }

    /**
     * The banner is printed right after <body> (not in the footer, which Boost hides inside the "?"
     * popover): three equal choices, nothing pre-ticked, hidden until the script needs it.
     *
     * @covers \local_nit_analytics\local\hook_callbacks
     * @return void
     */
    public function test_banner_is_printed_at_top_of_body(): void {
        global $PAGE;
        $this->setGuestUser();
        $PAGE->set_url('/');
        $PAGE->set_pagelayout('frontpage');

        $hook = new \core\hook\output\before_standard_top_of_body_html_generation($PAGE->get_renderer('core'));
        local\hook_callbacks::before_standard_top_of_body_html_generation($hook);
        $this->assertSame('', $hook->get_output(), 'no banner without a tracker');

        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
        local\hook_callbacks::before_standard_top_of_body_html_generation($hook);
        $html = $hook->get_output();
        $this->assertStringContainsString('id="nit-consent-open"', $html, 'the permanent settings button');
        foreach (['granted', 'denied', 'choose'] as $choice) {
            $this->assertStringContainsString('class="nit-consent-btn" data-consent="' . $choice . '"', $html);
        }
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*\schecked/', $html);
        $this->assertStringNotContainsString('<iframe', $html);

        $callbacks = \core\hook\manager::get_instance()->get_callbacks_for_hook(
            \core\hook\output\before_standard_top_of_body_html_generation::class);
        $ours = array_filter($callbacks, fn($c) => strpos((string) ($c['callback'] ?? ''), 'local_nit_analytics') !== false);
        $this->assertNotEmpty($ours, 'the top-of-body callback must be registered');
    }

    /**
     * Events reach the page only for a visitor who accepted, safely encoded, with the value Meta takes.
     *
     * @return void
     */
    public function test_head_events(): void {
        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
        $events = [['event' => 'purchase', 'key' => 'flex-7', 'data' => ['transaction_id' => 'flex-7',
            'value' => 1500.5, 'currency' => 'EGP', 'item_name' => '</script><script>alert(1)']]];
        $this->assertStringNotContainsString('flex-7', tracker::head_html($events), 'no consent, no event');

        $html = tracker::head_html($events, [], self::GRANTED);
        $this->assertStringContainsString('"transaction_id":"flex-7","value":1500.5,"currency":"EGP"', $html);
        $this->assertStringContainsString('"meta":{"value":30.01,"currency":"USD"}', $html,
            'Meta gets USD at the default 50 EGP per dollar');
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    /**
     * Meta values: EGP is converted to USD at the admin rate; other currencies and rate 0 pass through.
     *
     * @return void
     */
    public function test_meta_money(): void {
        $this->assertSame([10.0, 'USD'], tracker::meta_money(500, 'EGP'), 'default 50 EGP per USD');
        set_config('egp_per_usd', '48.5', 'local_nit_analytics');
        $this->assertSame([10.31, 'USD'], tracker::meta_money(500, 'EGP'));
        $this->assertSame([350.0, 'SAR'], tracker::meta_money(350, 'SAR'));
        set_config('egp_per_usd', '0', 'local_nit_analytics');
        $this->assertSame([500.0, 'EGP'], tracker::meta_money(500, 'EGP'), '0 turns conversion off');
    }

    /**
     * With consent, the session's attribution is written to the 90-day cookie once.
     *
     * @return void
     */
    public function test_attribution_cookie_written_once(): void {
        $utm = ['utm_source' => 'facebook'];
        $this->assertStringContainsString('"utm":""', tracker::head_html([], $utm), 'not without consent');
        $this->assertStringNotContainsString('"utm":""', tracker::head_html([], $utm, self::GRANTED));

        $already = self::GRANTED + [tracker::UTM_COOKIE => json_encode($utm)];
        $this->assertStringContainsString('"utm":""', tracker::head_html([], $utm, $already));
    }

    /**
     * First touch wins within a session; a landing with UTM is logged once; values are cleaned.
     *
     * @return void
     */
    public function test_capture_keeps_first_touch_and_logs_landing(): void {
        global $DB;
        $session = new \stdClass();
        tracker::capture(['id' => 5], [], $session);
        $this->assertObjectNotHasProperty('local_nit_analytics_utm', $session, 'no UTM, nothing kept');

        tracker::capture([
            'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => str_repeat('x', 150),
            'utm_term' => '<b>english</b>', 'gclid' => 'abc',
        ], [], $session);
        tracker::capture(['utm_source' => 'google'], [], $session);

        $utm = $session->local_nit_analytics_utm;
        $this->assertSame('facebook', $utm['utm_source']);
        $this->assertSame(100, \core_text::strlen($utm['utm_campaign']));
        $this->assertSame('english', $utm['utm_term']);
        $this->assertArrayNotHasKey('gclid', $utm);
        $this->assertSame(1, $DB->count_records(funnel::LANDING_TABLE), 'one landing per visit');
        $this->assertSame(1, $DB->count_records(funnel::LANDING_TABLE, ['source' => 'facebook', 'medium' => 'cpc']));
    }

    /**
     * A visitor returning in a new session is attributed from the cookie, not counted as a new
     * landing, and keeps the original source even if the new link has another.
     *
     * @return void
     */
    public function test_returning_visitor_attributed_from_cookie(): void {
        global $DB;
        $session = new \stdClass();
        $cookies = [tracker::UTM_COOKIE => json_encode(['utm_source' => 'tiktok', 'evil' => 'x'])];
        tracker::capture(['utm_source' => 'google'], $cookies, $session);
        $this->assertSame(['utm_source' => 'tiktok'], $session->local_nit_analytics_utm);
        $this->assertSame(0, $DB->count_records(funnel::LANDING_TABLE));

        $broken = new \stdClass();
        tracker::capture([], [tracker::UTM_COOKIE => '{not json'], $broken);
        $this->assertObjectNotHasProperty('local_nit_analytics_utm', $broken, 'a bad cookie is ignored');
    }

    /**
     * A Google Ads auto-tagged visit (gclid / gbraid / wbraid, no UTM) counts as google / cpc;
     * explicit UTM wins over the click id; junk click ids are ignored.
     *
     * @return void
     */
    public function test_google_ads_click_id_counts_as_google_cpc(): void {
        global $DB;
        foreach (['gclid', 'gbraid', 'wbraid'] as $key) {
            $session = new \stdClass();
            tracker::capture([$key => 'Cj0KCQjw-abc_123XYZ'], [], $session);
            $this->assertSame(['utm_source' => 'google', 'utm_medium' => 'cpc'], $session->local_nit_analytics_utm, $key);
        }
        $this->assertSame(3, $DB->count_records(funnel::LANDING_TABLE, ['source' => 'google', 'medium' => 'cpc']));

        $tagged = new \stdClass();
        tracker::capture(['gclid' => 'Cj0KCQjw-abc_123XYZ', 'utm_source' => 'newsletter', 'utm_medium' => 'email'],
            [], $tagged);
        $this->assertSame('newsletter', $tagged->local_nit_analytics_utm['utm_source'], 'explicit UTM wins');

        $junk = new \stdClass();
        tracker::capture(['gclid' => '<script>'], [], $junk);
        $this->assertObjectNotHasProperty('local_nit_analytics_utm', $junk);
    }

    /**
     * A Facebook / Instagram click (fbclid, no UTM) counts as meta / social; UTM wins.
     *
     * @return void
     */
    public function test_meta_click_id_counts_as_meta_social(): void {
        $session = new \stdClass();
        tracker::capture(['fbclid' => 'IwAR3xYz_abc-123456'], [], $session);
        $this->assertSame(['utm_source' => 'meta', 'utm_medium' => 'social'], $session->local_nit_analytics_utm);

        $tagged = new \stdClass();
        tracker::capture(['fbclid' => 'IwAR3xYz_abc-123456', 'utm_source' => 'ig', 'utm_medium' => 'paid_social',
            'utm_campaign' => 'oct'], [], $tagged);
        $this->assertSame('ig', $tagged->local_nit_analytics_utm['utm_source'], 'UTM from Meta Ads wins');
    }

    /**
     * The link builder makes clean UTM links to pages of this site only.
     *
     * @return void
     */
    public function test_campaign_url(): void {
        global $CFG;
        $url = tracker::campaign_url('/local/academy/course.php?id=3', 'Google', 'CPC', 'Oct English', 'Video A');
        $this->assertSame($CFG->wwwroot . '/local/academy/course.php?id=3&utm_source=google&utm_medium=cpc'
            . '&utm_campaign=oct_english&utm_content=video_a', $url);

        $this->assertSame($CFG->wwwroot . '/?utm_source=facebook&utm_medium=paid_social&utm_campaign=x',
            tracker::campaign_url('', 'facebook', 'paid social', 'x'));
        $this->assertStringStartsWith($CFG->wwwroot . '/?', tracker::campaign_url('https://evil.example/', 'a', 'b', 'c'),
            'external pages are not allowed');
        $this->assertSame('', tracker::campaign_url('/', 'google', '', 'oct'), 'medium is required');

        // A built link is captured as the same campaign.
        $session = new \stdClass();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        tracker::capture($params, [], $session);
        $this->assertSame('oct_english', $session->local_nit_analytics_utm['utm_campaign']);
    }

    /**
     * A self sign-up stores the session's UTM on the account and fires the conversion once.
     *
     * @return void
     */
    public function test_signup_records_attribution_and_pending_event(): void {
        global $SESSION;
        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
        $SESSION->local_nit_analytics_utm = ['utm_source' => 'facebook', 'utm_campaign' => 'oct'];

        $user = $this->getDataGenerator()->create_user(); // Fires user_created; nobody is logged in.

        $this->assertSame('facebook', get_user_preferences('local_nit_analytics_utm_source', null, $user->id));
        $this->assertSame('oct', get_user_preferences('local_nit_analytics_utm_campaign', null, $user->id));
        $this->assertNull(get_user_preferences('local_nit_analytics_utm_medium', null, $user->id));
        $this->assertSame([['event' => 'sign_up', 'key' => '', 'data' => []]], queue::flush((int) $user->id, true));
        $this->assertSame([], queue::flush((int) $user->id, true), 'the conversion fires only once');
    }

    /**
     * An account an admin creates is not a marketing sign-up.
     *
     * @return void
     */
    public function test_admin_created_account_is_not_a_signup(): void {
        global $SESSION;
        set_config('gtm_id', 'GTM-ABCD12', 'local_nit_analytics');
        $SESSION->local_nit_analytics_utm = ['utm_source' => 'facebook'];
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $this->assertNull(get_user_preferences('local_nit_analytics_utm_source', null, $user->id));
        $this->assertSame([], queue::flush((int) $user->id, true));
    }
}
