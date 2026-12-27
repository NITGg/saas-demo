<?php
// Applies the IH Cairo demo brand and Site home to this Moodle. Safe to re-run
// (for example after importing another database).
//
//   php pm/ih-cairo/design/apply.php
//
// Settings and nit_section blocks only: no core or theme file is changed.
// Values and wording: pm/ih-cairo/brand-landing-dashboards-spec.md.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/adminlib.php');
\core\session\manager::set_user(get_admin());

const IH_PRIMARY = '#3B44B5';
const IH_ACCENT  = '#95C11F';
const IH_INK     = '#1E2257';

$ml = fn(string $en, string $ar): string => '{mlang en}' . $en . '{mlang}{mlang ar}' . $ar . '{mlang}';

// 1. Languages and the {mlang} filter.
if (!get_string_manager()->translation_exists('ar', false)) {
    $controller = new \tool_langimport\controller();
    $controller->install_languagepacks('ar');
}
filter_set_global_state('multilang2', TEXTFILTER_ON);
filter_set_applies_to_strings('multilang2', true);
cli_writeln('+ Arabic pack and {mlang} filter');

// 2. Site name and access.
$DB->set_field('course', 'fullname', $ml('IH Cairo Online Arabic Academy', 'أكاديمية IH Cairo للعربية أونلاين'), ['id' => SITEID]);
$DB->set_field('course', 'shortname', 'IH Cairo', ['id' => SITEID]);
set_config('theme', 'nit');
set_config('enablemyhome', 1); // Off sends every visitor to the login page.
set_config('registerauth', 'email');
set_config('registrationform', 'language', 'local_academy');
\local_academy\local\learner_registration::ensure_fields();
set_config('supportavailability', CONTACT_SUPPORT_ANYONE);
set_config('frontpage', '');
set_config('frontpageloggedin', '');
cli_writeln('+ site name, theme, sign-up');

// 3. Brand settings (local_nit_core) and the theme palettes.
set_config('brand_primary', IH_PRIMARY, 'local_nit_core');
set_config('brand_accent', IH_ACCENT, 'local_nit_core');
set_config('brand_font', 'sans', 'local_nit_core');
\theme_nit\local\editor::save_palette([
    'primary' => IH_PRIMARY, 'onprimary' => '#ffffff', 'accent' => IH_ACCENT, 'secondary' => IH_INK,
    'background' => '#ffffff', 'surface' => '#f5f6fc', 'text' => IH_INK,
], false);
// Links sit on white, where the green is unreadable: use the indigo.
set_config('brandcolour_g1_accenttext', IH_PRIMARY, 'theme_nit');
// Group 18 colours the navbar, the login page and the site footer.
$g18 = [
    'primary' => IH_PRIMARY, 'onprimary' => '#ffffff', 'accent' => IH_PRIMARY, 'accenttext' => IH_PRIMARY,
    'accentwords' => IH_PRIMARY, 'btnprimaryborder' => IH_PRIMARY,
    'btnprimaryhoverbg' => '#2f3795', 'btnprimaryhoverborder' => '#2f3795',
    'secondary' => IH_PRIMARY, 'btnsecondaryborder' => '#7c83d6',
    'btnsecondaryhoverbg' => '#2f3795', 'btnsecondaryhoverborder' => '#7c83d6',
    'btnoutlinehoverborder' => IH_PRIMARY,
    'checkcheckedbg' => IH_ACCENT, 'checkcheckedborder' => IH_ACCENT,
    'navbarbackground1' => IH_INK, 'navbarbackground2' => IH_INK,
    'footerheading' => IH_INK, 'footericon' => IH_PRIMARY, 'textprimary' => IH_INK,
    'hovertext' => IH_PRIMARY, 'bthsignupbg' => IH_ACCENT, 'bthsignuptext' => IH_INK,
    'bthhelpbg' => IH_PRIMARY, 'bthloginimagebg' => IH_PRIMARY, 'bthregisterimagebg' => IH_PRIMARY,
    'bthregisteraccent' => IH_PRIMARY, 'bthregisterprogress' => IH_ACCENT, 'bthfieldicon' => IH_PRIMARY,
    'bthprogresstrack' => '#dfe1f4', 'bthprogressfill' => IH_ACCENT,
    // Course details page.
    'bthcourseaccent' => IH_PRIMARY, 'bthcoursechevron' => IH_PRIMARY, 'bthcourseprice' => IH_INK,
    'bthcoursecta' => IH_PRIMARY, 'bthcourseopen' => IH_PRIMARY, 'bthcourseopentext' => '#ffffff',
    'bthcoursepart' => '#eef6dc', 'bthcoursepagebg' => '#f5f6fc', 'bthcourserow' => '#f5f6fc',
];
foreach ($g18 as $role => $hex) {
    set_config('brandcolour_g18_' . $role, strtolower($hex), 'theme_nit');
}
// One look: a visitor whose device is in dark mode sees the same brand colours.
set_config('nit_mode_groups', json_encode(['light' => 'g1', 'dark' => 'g1']), 'theme_nit');
cli_writeln('+ palettes');

// 4. Logo and favicon, as published on ihcairoeg.com.
$fs = get_file_storage();
$ctxid = context_system::instance()->id;
foreach ([['theme_nit', 'brandlogo'], ['core_admin', 'logo'], ['core_admin', 'logocompact'], ['core_admin', 'favicon']] as [$component, $area]) {
    $file = $area === 'favicon' ? 'ih-favicon.svg' : 'ih-logo.png';
    $fs->delete_area_files($ctxid, $component, $area, 0);
    $fs->create_file_from_pathname(['contextid' => $ctxid, 'component' => $component, 'filearea' => $area,
        'itemid' => 0, 'filepath' => '/', 'filename' => $file], __DIR__ . '/' . $file);
    set_config($area, '/' . $file, $component);
}
cli_writeln('+ logo');

// 5. Navbar links and site footer.
set_config('navmenu_bar', json_encode([
    ['name' => $ml('Home', 'الرئيسية'), 'url' => '/', 'show' => 'all'],
    ['name' => $ml('Courses', 'الدورات'), 'url' => '/course/index.php', 'show' => 'all'],
    ['name' => $ml('How it works', 'كيف تتعلم معنا'), 'url' => '/#ih-how', 'show' => 'all'],
    ['name' => $ml('Questions', 'الأسئلة الشائعة'), 'url' => '/#ih-faq', 'show' => 'all'],
], JSON_UNESCAPED_UNICODE), 'theme_nit');
set_config('footer_description', $ml('Your Arabic classroom, anywhere.', 'فصلك العربي، في أي مكان.'), 'theme_nit');
set_config('footer_pages', json_encode([
    ['name' => $ml('Courses', 'الدورات'), 'url' => '/course/index.php', 'show' => 'all'],
    ['name' => $ml('About IH Cairo', 'عن IH Cairo'), 'url' => 'https://ihcairoeg.com/about-ih-cairo/', 'show' => 'all'],
    ['name' => $ml('Teacher training', 'تدريب المعلّمين'), 'url' => 'https://ihcairoeg.com/teacher-training/', 'show' => 'all'],
    ['name' => $ml('Privacy', 'الخصوصية'), 'url' => '/local/nit_pages/page.php?p=privacy', 'show' => 'all'],
    ['name' => $ml('Contact us', 'تواصل معنا'), 'url' => '/user/contactsitesupport.php', 'show' => 'all'],
], JSON_UNESCAPED_UNICODE), 'theme_nit');
cli_writeln('+ navbar and footer');

// Privacy and terms pages (local_nit_pages). The other ready-made pages describe another academy: draft them.
\local_nit_pages\page_manager::ensure_default_pages();
$legal = [
    'privacy' => [$ml('Privacy Policy', 'سياسة الخصوصية'), [
        [$ml('What we collect', 'ما الذي نجمعه'), $ml('Your name, email, first language and Arabic level when you sign up. While you learn: your answers, grades, progress, and the voice recordings you submit.', 'اسمك وبريدك الإلكتروني ولغتك الأم ومستواك في العربية عند التسجيل. وأثناء التعلّم: إجاباتك ودرجاتك وتقدّمك والتسجيلات الصوتية التي ترسلها.')],
        [$ml('Why we use it', 'لماذا نستخدمه'), $ml('To run your account and courses, give you feedback on your work and issue your certificate.', 'لتشغيل حسابك ودوراتك، وإعطائك ملاحظات على عملك، وإصدار شهادتك.')],
        [$ml('Outside services', 'الخدمات الخارجية'), $ml('Some activities use outside services: speech tools for recordings, a payment provider for card payments and an AI provider for the assistant. Card details are entered with the payment provider, not stored here.', 'تستخدم بعض الأنشطة خدمات خارجية: أدوات صوتية للتسجيلات، ومزوّد دفع لمدفوعات البطاقات، ومزوّد ذكاء اصطناعي للمساعد. تُدخل بيانات البطاقة لدى مزوّد الدفع ولا تُحفظ هنا.')],
        [$ml('Your choices', 'اختياراتك'), $ml('You can ask to see, correct or delete your data through the contact page.', 'يمكنك طلب الاطلاع على بياناتك أو تصحيحها أو حذفها من صفحة التواصل.')],
    ]],
    'terms' => [$ml('Terms and Conditions', 'الشروط والأحكام'), [
        [$ml('Your account', 'حسابك'), $ml('Keep your password private and your details correct.', 'حافظ على سرية كلمة السر وصحة بياناتك.')],
        [$ml('Course content', 'محتوى الدورات'), $ml('Lessons are for your own learning. Please do not copy or share them.', 'الدروس لتعلّمك الشخصي، فلا تنسخها أو تشاركها.')],
        [$ml('Payments', 'المدفوعات'), $ml('This demo uses test payments only: no real money is taken.', 'تستخدم هذه النسخة التجريبية مدفوعات اختبارية فقط، ولا يُخصم أي مبلغ حقيقي.')],
    ]],
];
foreach ($legal as $key => [$title, $parts]) {
    $html = '<div dir="auto" style="padding:clamp(48px,6vw,80px) 24px;color:' . IH_INK . '"><div style="max-width:760px;margin:0 auto;font-size:17px;line-height:1.8">'
        . '<h1 style="font-size:clamp(28px,4vw,40px);font-weight:700;margin:0 0 16px">' . $title . '</h1>'
        . '<p style="background:#FFF3D6;color:#6B4A00;border-radius:10px;padding:12px 16px">'
        . $ml('Sample text for the demo. IH Cairo will replace it with its own.', 'نص نموذجي للنسخة التجريبية، وستستبدله IH Cairo بنصّها.') . '</p>';
    foreach ($parts as [$h, $p]) {
        $html .= '<h2 style="font-size:21px;font-weight:700;margin:32px 0 6px">' . $h . '</h2><p style="margin:0">' . $p . '</p>';
    }
    $html .= '</div></div>';
    $page = \local_nit_pages\page_manager::get_page_by_default_key($key);
    $DB->update_record('nit_pages', (object) ['id' => $page->id, 'timemodified' => time(),
        'seo_desc_en' => 'IH Cairo Online Arabic Academy', 'seo_desc_ar' => 'أكاديمية IH Cairo للعربية أونلاين']);
    $DB->set_field('block_instances', 'configdata', base64_encode(serialize((object) ['mode' => 'html', 'htmltext' => $html,
        'width' => 'full', 'alignment' => 'stretch', 'plain' => 1, 'showtitle' => 0])),
        ['pagetypepattern' => 'local-nit_pages-page', 'subpagepattern' => (string) $page->id, 'blockname' => 'nit_section']);
}
foreach (['about', 'contact', 'faq', 'articles'] as $key) {
    $DB->set_field('nit_pages', 'status', \local_nit_pages\page_manager::STATUS_DRAFT, ['default_key' => $key]);
}
foreach (['privacy_en', 'privacy_ar', 'terms_en', 'terms_ar'] as $name) {
    unset_config($name, 'local_multitopics');
}

// Log-in wording: Moodle's language customisation files (what Site admin > Language customisation writes).
foreach ([
    'en' => ['Welcome back', 'Sign in with your email and password.'],
    'ar' => ['أهلًا بعودتك', 'سجّل الدخول ببريدك الإلكتروني وكلمة السر.'],
] as $lang => [$title, $sub]) {
    $file = make_writable_directory($CFG->langlocalroot . '/' . $lang . '_local') . '/theme_nit.php';
    $string = [];
    if (is_file($file)) {
        include($file); // Keep any other customised string.
    }
    $string['bth_loginheading'] = $title;
    $string['bth_loginsubtitle'] = $sub;
    $php = "<?php\ndefined('MOODLE_INTERNAL') || die();\n";
    foreach ($string as $id => $text) {
        $php .= '$string[' . var_export($id, true) . '] = ' . var_export($text, true) . ";\n";
    }
    file_put_contents($file, $php);
}
get_string_manager()->reset_caches();
cli_writeln('+ legal pages and log-in wording');

// 6. Hide art made for another academy (login side picture) and the app band:
// IH Cairo has neither yet.
$style = '<style id="ih-brand">.nit-navbar .nit-navbar-logo{background:#fff;border-radius:10px;padding:6px 12px}.nit-auth-side img,.nit-reg-side img{display:none!important}'
    . '.nit-auth-side,.nit-reg-side{background:' . IH_PRIMARY . ';display:grid;place-items:center}'
    . '.nit-auth-side::before,.nit-reg-side::before{content:"أهلًا وسهلًا";color:#fff;font:700 clamp(44px,6vw,88px)/1.4 "Segoe UI",Tahoma,sans-serif;text-align:center}'
    // The hero colour runs up behind the floating navbar.
    . 'body.nit-frontpage:not(.editing) .nit-region-fullwidth-top{margin-top:-100px!important}'
    . 'body.nit-frontpage:not(.editing) .ih-hero{padding-top:72px}'
    . '@media (max-width:767px){body.nit-frontpage:not(.editing) .ih-hero{padding-top:104px}}'
    . '.ih[id],.ih [id]{scroll-margin-top:110px}@media (max-width:767px){.ih[id]{scroll-margin-top:130px}}'
    // The parent dashboard is a school feature; IH Cairo teaches adults.
    . '.nit-auth .btn-secondary-auth[href*="parent"]{display:none!important}'
    . '[data-region="download-apps"]{display:none!important}</style>';
$head = preg_replace('~<style id="ih-brand">.*?</style>~s', '', (string) get_config('core', 'additionalhtmlhead'));
set_config('additionalhtmlhead', trim($head . "\n" . $style));

// 7. Site home sections.
$sections = (require(__DIR__ . '/sections.php'))($ml);
$ctx = context_course::instance(SITEID);
$existing = $DB->get_records('block_instances', ['blockname' => 'nit_section', 'pagetypepattern' => 'site-index']);
$weight = 0;
$used = [];
foreach ($sections as $key => $html) {
    $row = null;
    foreach ($existing as $bi) {
        $cfg = $bi->configdata ? unserialize_object(base64_decode($bi->configdata)) : new stdClass();
        if (!isset($used[$bi->id]) && str_contains((string) ($cfg->htmltext ?? $cfg->text ?? ''), 'data-nit-section="' . $key . '"')) {
            $row = $bi;
            break;
        }
    }
    $config = (object) ['mode' => 'html', 'htmltext' => $html, 'width' => 'full', 'plain' => 1, 'align' => 'stretch', 'showtitle' => 0];
    $data = (object) ['defaultregion' => 'fullwidth-top', 'defaultweight' => $weight++,
        'configdata' => base64_encode(serialize($config)), 'timemodified' => time()];
    if ($row) {
        $data->id = $row->id;
        $DB->update_record('block_instances', $data);
        $DB->delete_records('block_positions', ['blockinstanceid' => $row->id, 'contextid' => $ctx->id, 'pagetype' => 'site-index']);
    } else {
        $data->blockname = 'nit_section';
        $data->parentcontextid = $ctx->id;
        $data->showinsubcontexts = 0;
        $data->requiredbytheme = 0;
        $data->pagetypepattern = 'site-index';
        $data->timecreated = time();
        $data->id = $DB->insert_record('block_instances', $data);
        context_block::instance($data->id);
    }
    $used[$data->id] = true;
    cli_writeln("  section $key: " . ($row ? 'updated' : 'created') . " (block {$data->id})");
}
// Other front-page sections (from another template) are hidden, never deleted.
foreach ($existing as $bi) {
    if (!isset($used[$bi->id])) {
        \theme_nit\local\template_applier::set_section_visible((int) $bi->id, false);
        cli_writeln("  other section block {$bi->id}: hidden");
    }
}

theme_reset_all_caches();
purge_all_caches();
\theme_nit\local\editor::prewarm_theme_css(); // So the first visitor never gets the old colours.
cli_writeln('Done.');
