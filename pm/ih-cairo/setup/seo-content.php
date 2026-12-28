<?php
/**
 * Writes the public content of the IH Cairo demo into local_nit_pages: the two articles of
 * pm/ih-cairo/articles, and the pages Pricing, About, Contact, Privacy and Terms (Arabic and
 * English) plus the heading of the Articles page. All page texts are marked as samples.
 *
 * Safe to run again: it updates only what it wrote itself, or the ready-made text of the plugin
 * and of design/apply.php. Anything edited on the site since is skipped, unless --force.
 * What is new is published. What exists keeps its state, so a page someone turned into a draft
 * stays one, unless --publish.
 * Run it AFTER design/apply.php, which rewrites Privacy and Terms and drafts About, Contact and
 * Articles every time: after running apply.php again, run this with --publish.
 *
 *   docker exec -u www-data <app container> php /var/www/html/pm/ih-cairo/setup/seo-content.php
 *       --whatsapp=NUMBER  WhatsApp number, international format with the country code
 *                          (default: the site's phone settings)
 *       --email=ADDRESS    contact address (default: the site's support address)
 *       --community        also create the "Community" course: one forum visitors can read
 *       --publish          publish these pages and articles even if they are drafts now
 *       --force            overwrite these pages and articles even if they were edited
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/blocklib.php');
require_once($CFG->dirroot . '/course/lib.php');

use local_nit_pages\article_manager;
use local_nit_pages\page_manager;

[$options, $unknown] = cli_get_params(['whatsapp' => '', 'email' => '', 'community' => false, 'publish' => false,
    'force' => false, 'help' => false], ['h' => 'help']);
if ($unknown) {
    cli_error('Unknown option: ' . implode(' ', $unknown));
}
if ($options['help']) {
    cli_writeln('Options: --whatsapp=NUMBER --email=ADDRESS --community --publish --force. See the top of this file.');
    exit(0);
}

$ml = fn(string $en, string $ar): string => '{mlang en}' . $en . '{mlang}{mlang ar}' . $ar . '{mlang}';
$hash = fn(array $texts): string => md5(implode("\n", array_map('strval', $texts)));

// Contact details: from the options, or from the site's settings. Never written here.
$whatsapp = '';
foreach ([$options['whatsapp'], get_config('theme_nit', 'support_phone'), get_config('theme_nit', 'contact_phone'),
        get_config('local_multitopics', 'whatsapp_phone')] as $number) {
    $digits = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $number));
    if ($digits === '') {
        continue;
    }
    if ($digits[0] !== '0' && strlen($digits) >= 8 && strlen($digits) <= 15) {
        $whatsapp = $digits;
        break;
    }
    cli_writeln("! WhatsApp number skipped, it has no country code: $number");
}
$email = trim((string) ($options['email'] ?: get_config('theme_nit', 'support_email') ?: ($CFG->supportemail ?? '')));
if ($email !== '' && !validate_email($email)) {
    cli_error("Not an email address: $email");
}

// ---- Articles ----
foreach (glob(__DIR__ . '/../articles/*.html') as $file) {
    [$head, $body] = explode("\n---\n", str_replace("\r\n", "\n", file_get_contents($file)), 2);
    $meta = [];
    foreach (explode("\n", trim($head)) as $line) {
        [$name, $value] = explode(':', $line, 2);
        $meta[trim($name)] = trim($value);
    }
    $key = 'ihseo_article_' . str_replace('-', '_', $meta['slug']);
    $texts = fn($a) => $hash([$a->title_ar, $a->title_en, $a->summary_ar, $a->summary_en, $a->body_ar, $a->body_en]);
    $old = article_manager::get_article_by_slug($meta['slug']);
    if ($old && !$options['force'] && get_config('local_nit_pages', $key) !== $texts($old)) {
        cli_writeln("- article {$meta['slug']}: edited on the site, skipped (--force overwrites it)");
        continue;
    }
    // Written in one language: the lists of both languages show its own title.
    $data = ['title_ar' => $meta['title'], 'title_en' => $meta['title'], 'summary_ar' => $meta['description'],
        'summary_en' => $meta['description'], 'body_ar' => '', 'body_en' => ''];
    $data['body_' . $meta['lang']] = trim($body);
    $data['status'] = $old && !$options['publish'] ? $old->status : article_manager::STATUS_PUBLISHED;
    // No author: nobody is signed in here, so the byline is the platform's team.
    $new = article_manager::save_article($data + ($old ? (array) $old : ['slug' => $meta['slug']]));
    set_config($key, $texts($new), 'local_nit_pages');
    cli_writeln('+ article ' . $new->slug . ' (' . $new->status . ')');
}

// ---- Pages ----
$notice = '<p style="background:#FFF3D6;color:#6B4A00;border-radius:10px;padding:12px 16px">%s</p>';
$sample = sprintf($notice, $ml('Sample text for the demo. IH Cairo will replace it with its own.',
    'نص نموذجي للنسخة التجريبية، وستستبدله IH Cairo بنصّها.'));
$legalsample = sprintf($notice, $ml('Placeholder, not a legal text. IH Cairo must replace it with a version its legal adviser approved before real learners sign up.',
    'نص مؤقت وليس نصًا قانونيًا. على IH Cairo أن تستبدله بنص يعتمده مستشارها القانوني قبل تسجيل متعلمين حقيقيين.'));
$section = fn(string $title, string $inside): string => '<div dir="auto" style="padding:clamp(48px,6vw,80px) 24px">'
    . '<div style="max-width:860px;margin:0 auto;font-size:17px;line-height:1.8">'
    . '<h1 style="font-size:clamp(28px,4vw,40px);font-weight:700;margin:0 0 16px">' . $title . '</h1>' . $inside . '</div></div>';
$parts = function(array $list): string {
    $html = '';
    foreach ($list as [$title, $text]) {
        $html .= '<h2 style="font-size:21px;font-weight:700;margin:32px 0 6px">' . $title . '</h2><p style="margin:0">' . $text . '</p>';
    }
    return $html;
};

$cell = fn(string $tag, string $text): string => "<$tag style=\"padding:12px 16px;border-bottom:1px solid #E2E8F0;text-align:start\">$text</$tag>";
$prices = '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;margin:24px 0"><thead><tr>'
    . $cell('th', $ml('Plan', 'الباقة')) . $cell('th', $ml('What it covers', 'ماذا تشمل')) . $cell('th', $ml('Price', 'السعر'))
    . '</tr></thead><tbody>';
foreach ([
    [$ml('Monthly', 'شهرية'), $ml('Self-study lessons, one month', 'دروس الدراسة الذاتية لمدة شهر')],
    [$ml('Term', 'فصل دراسي'), $ml('Self-study lessons, one term', 'دروس الدراسة الذاتية لمدة فصل دراسي')],
    [$ml('Yearly', 'سنوية'), $ml('Self-study lessons, one year', 'دروس الدراسة الذاتية لمدة سنة')],
    [$ml('Add-on: group classes', 'إضافة: حصص جماعية'), $ml('Live online classes with a teacher and other learners', 'حصص مباشرة أونلاين مع معلّم ومتعلمين آخرين')],
    [$ml('Add-on: private lessons', 'إضافة: حصص خاصة'), $ml('One-to-one lessons with a teacher', 'حصص فردية مع معلّم')],
] as [$plan, $covers]) {
    $prices .= '<tr>' . $cell('td', "<strong>$plan</strong>") . $cell('td', $covers) . $cell('td', '—') . '</tr>';
}
$prices .= '</tbody></table></div>';

$contact = [];
if ($whatsapp !== '') {
    $contact[] = [$ml('WhatsApp', 'واتساب'), '<a href="https://wa.me/' . $whatsapp . '" rel="noopener" dir="ltr">+' . $whatsapp . '</a>'];
}
if ($email !== '') {
    $contact[] = [$ml('Email', 'البريد الإلكتروني'), '<a href="mailto:' . s($email) . '" dir="ltr">' . s($email) . '</a>'];
}
if ((int) ($CFG->supportavailability ?? 0) === CONTACT_SUPPORT_ANYONE) {
    $contact[] = [$ml('Contact form', 'نموذج التواصل'),
        '<a href="/user/contactsitesupport.php">' . $ml('Write to us', 'اكتب إلينا') . '</a>'];
}
if (!$contact) {
    cli_writeln('! No WhatsApp number or email: the Contact page says they are coming. Give --whatsapp and --email.');
    $contact[] = [$ml('Coming soon', 'قريبًا'), $ml('The contact details will be added here.', 'ستُضاف بيانات التواصل هنا.')];
}

$pages = [
    'pricing' => [
        'title' => ['Pricing', 'الأسعار'],
        'slug' => ['pricing', 'الأسعار'],
        'desc' => ['Plans for learning Arabic online: monthly, term or yearly self-study, with group classes and private lessons as add-ons.',
            'باقات تعلّم العربية أونلاين: دراسة ذاتية شهرية أو فصلية أو سنوية، مع حصص جماعية وحصص خاصة كإضافات.'],
        'html' => $sample . '<p>' . $ml('Choose how long you want to study for, then add live classes if you need them.',
            'اختر المدة التي تريد أن تدرسها، ثم أضف الحصص المباشرة إن احتجت إليها.') . '</p>' . $prices
            . '<p>' . $ml('The plans are examples and the prices are not set yet.', 'هذه الباقات أمثلة، ولم تُحدَّد الأسعار بعد.') . '</p>',
    ],
    'about' => [
        'title' => ['About us', 'من نحن'],
        'desc' => ['IH Cairo Online Arabic Academy: Arabic lessons for speakers of other languages, with self-study and live classes in one place.',
            'أكاديمية IH Cairo للعربية أونلاين: دروس عربية للناطقين بغيرها، تجمع الدراسة الذاتية والحصص المباشرة في مكان واحد.'],
        'html' => $sample . $parts([
            [$ml('What this is', 'ما هذا الموقع؟'), $ml('An online place to learn Arabic as a foreign language. You study the lessons at your own pace, practise, and join live classes with a teacher.',
                'مكان على الإنترنت لتعلّم العربية لغةً أجنبية. تدرس الدروس في الوقت الذي يناسبك، وتتدرّب، وتحضر حصصًا مباشرة مع معلّم.')],
            [$ml('How you learn', 'كيف تتعلّم؟'), $ml('Each lesson brings listening, reading, new words and practice together. You can record yourself speaking and get feedback on it.',
                'يجمع كل درس بين الاستماع والقراءة والكلمات الجديدة والتدريب. ويمكنك تسجيل صوتك وأنت تتكلم والحصول على ملاحظات عليه.')],
            [$ml('Who we are', 'من نحن؟'), $ml('IH Cairo will write about its history and its teachers here.', 'ستكتب IH Cairo هنا عن تاريخها ومعلّميها.')],
        ]),
    ],
    'contact' => [
        'title' => ['Contact us', 'تواصل معنا'],
        'desc' => ['Questions about the courses, your level or your account? Here is how to reach IH Cairo Online Arabic Academy.',
            'لديك سؤال عن الدورات أو مستواك أو حسابك؟ هذه طرق التواصل مع أكاديمية IH Cairo للعربية أونلاين.'],
        'html' => '<p>' . $ml('Ask us about the courses, your level or your account.', 'اسألنا عن الدورات أو مستواك أو حسابك.') . '</p>'
            . $parts($contact),
    ],
    'privacy' => [
        'title' => ['Privacy Policy', 'سياسة الخصوصية'],
        'desc' => ['What data IH Cairo Online Arabic Academy keeps about you, how recordings are used, and the choices you have. Placeholder text.',
            'البيانات التي تحتفظ بها أكاديمية IH Cairo للعربية أونلاين، وكيف تُستخدم التسجيلات، والاختيارات المتاحة لك. نص مؤقت.'],
        'html' => $legalsample . $parts([
            [$ml('What we collect', 'ما الذي نجمعه'), $ml('Your name, email, first language and Arabic level when you sign up. While you learn: your answers, grades, progress, attendance and the voice recordings you submit.',
                'اسمك وبريدك الإلكتروني ولغتك الأم ومستواك في العربية عند التسجيل. وأثناء التعلّم: إجاباتك ودرجاتك وتقدّمك وحضورك والتسجيلات الصوتية التي ترسلها.')],
            [$ml('Why we use it', 'لماذا نستخدمه'), $ml('To run your account and courses, give you feedback on your work and issue your certificate.',
                'لتشغيل حسابك ودوراتك، وإعطائك ملاحظات على عملك، وإصدار شهادتك.')],
            [$ml('Recordings and your consent', 'التسجيلات وموافقتك'), $ml('Live classes may be recorded with sound, picture and chat. [IH Cairo to confirm: how learners are told and asked for consent before a recording starts, who can watch it, how long it is kept, and what a learner who does not agree can do. For learners under age, a parent or guardian gives consent.]',
                'قد تُسجَّل الحصص المباشرة بالصوت والصورة والمحادثة. [على IH Cairo أن تحدّد: كيف يُبلَّغ المتعلمون وتُطلب موافقتهم قبل بدء التسجيل، ومن يمكنه مشاهدته، ومدة الاحتفاظ به، وما المتاح لمن لا يوافق. وبالنسبة إلى القاصرين تكون الموافقة من ولي الأمر.]')],
            [$ml('Outside services', 'الخدمات الخارجية'), $ml('Some activities use outside services: speech tools for recordings, video for live classes, a payment provider for card payments and an AI provider for the assistant. Card details are entered with the payment provider, not stored here.',
                'تستخدم بعض الأنشطة خدمات خارجية: أدوات صوتية للتسجيلات، وخدمة فيديو للحصص المباشرة، ومزوّد دفع لمدفوعات البطاقات، ومزوّد ذكاء اصطناعي للمساعد. تُدخل بيانات البطاقة لدى مزوّد الدفع ولا تُحفظ هنا.')],
            [$ml('Your choices', 'اختياراتك'), $ml('You can ask to see, correct or delete your data, or take back your consent, through the contact page.',
                'يمكنك طلب الاطلاع على بياناتك أو تصحيحها أو حذفها، أو سحب موافقتك، من صفحة التواصل.')],
        ]),
    ],
    'terms' => [
        'title' => ['Terms of Use', 'شروط الاستخدام'],
        'desc' => ['The rules for using IH Cairo Online Arabic Academy: your account, course content, live classes, recordings and payments. Placeholder text.',
            'قواعد استخدام أكاديمية IH Cairo للعربية أونلاين: حسابك ومحتوى الدورات والحصص المباشرة والتسجيلات والمدفوعات. نص مؤقت.'],
        'html' => $legalsample . $parts([
            [$ml('Your account', 'حسابك'), $ml('Keep your password private and your details correct.', 'حافظ على سرية كلمة السر وصحة بياناتك.')],
            [$ml('Course content', 'محتوى الدورات'), $ml('Lessons are for your own learning. Please do not copy or share them.', 'الدروس لتعلّمك الشخصي، فلا تنسخها أو تشاركها.')],
            [$ml('Live classes and recording', 'الحصص المباشرة والتسجيل'), $ml('A class may be recorded only as the Privacy Policy describes and with the consent it asks for. Learners may not record a class, or share a recording, without permission from everyone in it.',
                'لا تُسجَّل الحصة إلا كما توضّح سياسة الخصوصية وبالموافقة التي تطلبها. ولا يجوز للمتعلم تسجيل الحصة أو مشاركة تسجيلها دون إذن من كل الموجودين فيها.')],
            [$ml('Payments and refunds', 'المدفوعات والاسترداد'), $ml('This demo uses test payments only: no real money is taken. [IH Cairo to add its payment and refund rules.]',
                'تستخدم هذه النسخة التجريبية مدفوعات اختبارية فقط، ولا يُخصم أي مبلغ حقيقي. [على IH Cairo إضافة قواعد الدفع والاسترداد.]')],
        ]),
    ],
    // The plugin lists the articles below this heading.
    'articles' => [
        'title' => ['Articles', 'المقالات'],
        'desc' => ['Short articles for people learning Arabic: where to start, common mistakes and how the varieties of Arabic differ.',
            'مقالات قصيرة لمتعلمي العربية: من أين تبدأ، والأخطاء الشائعة، والفرق بين مستويات العربية.'],
        'html' => '<p>' . $ml('Short reads for people learning Arabic.', 'قراءات قصيرة لمتعلمي العربية.') . '</p>',
    ],
];

page_manager::ensure_default_pages();
foreach ($pages as $key => $def) {
    $texts = fn($p) => $hash([$p->title_ar, $p->title_en, $p->seo_desc_ar, $p->seo_desc_en,
        page_manager::get_source_html((int) $p->id)]);
    $old = page_manager::get_page_by_default_key($key) ?? page_manager::get_page_by_slug($key);
    $stored = get_config('local_nit_pages', "ihseo_page_$key");
    if ($old && !$options['force'] && $stored !== $texts($old)) {
        // Not as this script left it: only the ready-made texts may be replaced.
        $html = page_manager::get_source_html((int) $old->id);
        $readymade = $html !== null && $old->default_key === $key && ($html === '' || $html === page_manager::generate_starter_html($key)
            || preg_match('/Bassthalk|بسطتهالك/ui', $html)
            || str_contains($html, 'Sample text for the demo. IH Cairo will replace it with its own.'));
        if (!$readymade) {
            cli_writeln("- page $key: edited on the site, skipped (--force overwrites it)");
            continue;
        }
    }
    $data = ['title_en' => $def['title'][0], 'title_ar' => $def['title'][1],
        'seo_desc_en' => $def['desc'][0], 'seo_desc_ar' => $def['desc'][1]];
    // First time: published. Later the state is whatever it was left in.
    $data['status'] = $old && $stored && !$options['publish'] ? $old->status : page_manager::STATUS_PUBLISHED;
    $page = page_manager::save_page($data + ($old ? (array) $old
        : ['slug_en' => $def['slug'][0], 'slug_ar' => $def['slug'][1]]));
    page_manager::set_source_html((int) $page->id, $section($ml(...$def['title']), $def['html']));
    set_config("ihseo_page_$key", $texts($page), 'local_nit_pages');
    cli_writeln("+ page $key ({$page->status})");
}

// ---- Community ----
if ($options['community']) {
    \core\session\manager::set_user(get_admin());
    $course = $DB->get_record('course', ['idnumber' => 'ih-community']);
    if (!$course) {
        $course = create_course((object) [
            'category' => \core_course_category::get_default()->id,
            'fullname' => $ml('Community', 'مجتمع المتعلمين'),
            'shortname' => 'COMMUNITY',
            'idnumber' => 'ih-community',
            'summary' => $ml('Questions and answers about learning Arabic. Anyone can read; enrolled learners can write.',
                'أسئلة وإجابات عن تعلّم العربية. القراءة متاحة للجميع، والكتابة للمتعلمين المسجلين.'),
            'summaryformat' => FORMAT_HTML,
            'format' => 'topics',
            'numsections' => 0,
            'newsitems' => 0,
        ]);
        cli_writeln("+ course COMMUNITY (id {$course->id})");
    }
    // Reading without an account: guest access with no password.
    $guest = enrol_get_plugin('guest');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', IGNORE_MULTIPLE);
    if (!$instance) {
        $guest->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED]);
    } else if ((int) $instance->status !== ENROL_INSTANCE_ENABLED) {
        $guest->update_status($instance, ENROL_INSTANCE_ENABLED);
    }
    if (!$DB->record_exists('course_modules', ['course' => $course->id, 'idnumber' => 'ih-community-forum',
            'deletioninprogress' => 0])) {
        $forum = create_module((object) [
            'modulename' => 'forum',
            'course' => $course->id,
            'section' => 0,
            'visible' => 1,
            'cmidnumber' => 'ih-community-forum',
            'name' => $ml('Ask about Arabic', 'اسأل عن العربية'),
            'introeditor' => ['text' => $ml('Ask about a word, a rule or how to study.', 'اسأل عن كلمة أو قاعدة أو طريقة للمذاكرة.'),
                'format' => FORMAT_HTML, 'itemid' => 0],
            'type' => 'general',
            'forcesubscribe' => 0,
            'assessed' => 0,
            'scale' => 0,
            'grade_forum' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
        ]);
        cli_writeln("+ forum (cm {$forum->coursemodule})");
    }
    cli_writeln('  Learners need an enrolment in it to write: add a self-enrolment or cohort method to the course.');
    if (!enrol_is_enabled('guest')) {
        cli_writeln('! The "Guest access" enrolment plugin is off: nobody can read the forum without an enrolment.');
    }
    if (empty($CFG->autologinguests)) {
        cli_writeln('! "Auto-login guests" is off: visitors get the login page first and must press "Access as a guest".');
    }
    if (empty($CFG->guestloginbutton) && empty($CFG->autologinguests)) {
        cli_writeln('! The guest login button is hidden as well: visitors have no way in.');
    }
    if (empty($CFG->opentowebcrawlers)) {
        cli_writeln('! "Open to search engines" is off: search engines cannot read the forum.');
    }
}

if (!empty($CFG->forcelogin)) {
    cli_writeln('! "Force users to log in" is on: check that visitors can open the pages.');
}
cli_writeln('Sitemap: ' . (new moodle_url('/theme/nit/sitemap.php'))->out(false));
