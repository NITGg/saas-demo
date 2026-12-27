<?php
// Site home sections for the IH Cairo demo: key => HTML. $t(en, ar) returns a {mlang} string.
// Copy: brand-landing-dashboards-spec.md §3. Teachers and quotes are labelled "Sample" on the page.
// The placement test does not exist yet, so the first button opens the courses.

defined('MOODLE_INTERNAL') || die();

return function (callable $t): array {
    $sample = '<span class="ih-tag">' . $t('Sample', 'نموذج') . '</span>';

    $css = <<<'CSS'
<style>
.ih{--ih-p:var(--nit-brand-primary);--ih-a:var(--nit-brand-accent);--ih-ink:#1E2257;--ih-mut:#565B82;--ih-line:#DFE1F0;--ih-soft:#F5F6FC;
  color:var(--ih-ink);font-family:"Segoe UI",system-ui,-apple-system,Roboto,Tahoma,sans-serif;line-height:1.7;text-align:start}
.ih *{box-sizing:border-box}
.ih-in{max-width:1160px;margin:0 auto;padding:clamp(56px,7vw,96px) 24px}
.ih h1,.ih h2,.ih h3,.ih p{margin:0}
.ih h2{font-size:clamp(27px,3.2vw,38px);line-height:1.35;font-weight:700;color:var(--ih-ink);max-width:22em;text-wrap:balance}
.ih h3{font-size:19px;line-height:1.5;font-weight:700;color:var(--ih-ink)}
.ih-lead{margin-top:12px!important;color:var(--ih-mut);font-size:17px;max-width:60ch}
.ih-soft{background:var(--ih-soft)}
.ih-btn{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:12px 28px;border-radius:10px;font-weight:700;font-size:16px;text-decoration:none!important;transition:background-color .15s,border-color .15s}
.ih-btn:focus-visible,.ih summary:focus-visible{outline:3px solid var(--ih-a);outline-offset:3px}
.ih-btn-a{background:var(--ih-a);color:#1E2257!important}.ih-btn-a:hover{background:#A6D42B}
.ih-btn-o{border:1.5px solid rgba(255,255,255,.55);color:#fff!important}.ih-btn-o:hover{border-color:#fff;background:rgba(255,255,255,.1)}
.ih-btn-p{background:var(--ih-p);color:#fff!important}.ih-btn-p:hover{background:#2F3795}
.ih-tag{display:inline-block;padding:1px 10px;border-radius:6px;background:#FFF3D6;color:#6B4A00;font-size:13px;font-weight:600}
.ih-hero{background:var(--ih-p);color:#fff}
.ih-hero .ih-in{display:grid;grid-template-columns:1.15fr 1fr;gap:clamp(36px,6vw,80px);align-items:center}
.ih-hero h1{font-size:clamp(34px,4.8vw,56px);line-height:1.25;font-weight:700;color:#fff;text-wrap:balance}
.ih-hero p.ih-lead{color:#E3E5FA;font-size:18px}
.ih-cta{display:flex;flex-wrap:wrap;gap:12px;margin-top:32px}
.ih-card{background:#fff;color:var(--ih-ink);border-radius:18px;padding:clamp(24px,3vw,34px)}
.ih-phrase{font-size:clamp(42px,5vw,62px);line-height:1.5;font-weight:700;color:var(--ih-p);text-align:center;margin-top:14px}
.ih-say{text-align:center;color:var(--ih-mut);font-size:17px}
.ih-wave{display:flex;align-items:center;justify-content:center;gap:5px;height:64px;margin:20px 0 16px;direction:ltr}
.ih-wave i{width:6px;border-radius:3px;background:var(--ih-a)}
.ih-rec{display:flex;align-items:center;gap:12px;padding-top:16px;border-top:1px solid var(--ih-line);font-size:15px;color:var(--ih-mut)}
.ih-rec b{flex:0 0 14px;height:14px;border-radius:50%;background:#D43D3D}
.ih-three{display:grid;grid-template-columns:repeat(3,1fr);gap:clamp(24px,3vw,44px);margin-top:40px}
.ih-three p{color:var(--ih-mut);margin-top:8px}
.ih-three svg{width:34px;height:34px;color:var(--ih-p);margin-bottom:14px;display:block}
.ih-steps{list-style:none;counter-reset:s;padding:0;margin:40px 0 0;display:grid;grid-template-columns:repeat(4,1fr);gap:28px}
.ih-steps li{counter-increment:s;border-top:3px solid var(--ih-p);padding-top:18px}
.ih-steps li::before{content:counter(s);display:block;font-size:30px;line-height:1.2;font-weight:700;color:var(--ih-p);margin-bottom:8px}
.ih-steps p{color:var(--ih-mut);margin-top:6px}
.ih-courses{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:24px;margin-top:36px}
.ih-course{display:flex;flex-direction:column;height:100%;border:1px solid var(--ih-line);border-radius:14px;overflow:hidden;background:#fff;color:var(--ih-ink)!important;text-decoration:none!important;transition:border-color .15s}
.ih-course:hover{border-color:var(--ih-p)}
.ih-course-img{aspect-ratio:16/9;background:#E4E6F7 center/cover no-repeat}
.ih-course-b{padding:20px;display:flex;flex-direction:column;gap:10px;flex:1}
.ih-course-f{display:flex;justify-content:space-between;align-items:center;margin-top:auto;padding-top:12px;font-weight:700;color:var(--ih-p)}
.ih-empty{margin-top:36px;border:1.5px dashed #B9BDDF;border-radius:14px;padding:32px 24px;color:var(--ih-mut);text-align:center}
.ih-person{display:flex;gap:16px;align-items:flex-start;background:#fff;border:1px solid var(--ih-line);border-radius:14px;padding:22px}
.ih-person .ih-av{flex:0 0 56px;height:56px;border-radius:50%;background:var(--ih-p);color:#fff;display:grid;place-items:center;font-size:26px;font-weight:700;line-height:1}
.ih-person p{font-size:15px;margin:2px 0 8px}
.ih-quote{border-inline-start:3px solid var(--ih-a);padding-inline-start:20px}
.ih-quote p{color:var(--ih-ink);font-size:18px;margin:10px 0 8px}.ih-quote small{color:var(--ih-mut);font-size:15px}
.ih-faq{max-width:820px;margin-top:28px}
.ih-faq details{border-bottom:1px solid var(--ih-line)}
.ih-faq summary{cursor:pointer;list-style:none;display:flex;justify-content:space-between;gap:16px;padding:18px 0;font-weight:700;font-size:17px}
.ih-faq summary::-webkit-details-marker{display:none}
.ih-faq summary::after{content:"+";font-size:24px;line-height:1.2;color:var(--ih-p)}
.ih-faq details[open] summary::after{content:"−"}
.ih-faq p{padding:0 0 20px;color:var(--ih-mut);max-width:65ch}
.ih-eyebrow{color:#C6E488;font-weight:700;font-size:16px;margin-bottom:12px!important}
.ih-soon{margin-top:24px}.ih-course-soon{background:var(--ih-soft);border-style:dashed}.ih-course-soon:hover{border-color:var(--ih-line)}
.ih-course-soon p{color:var(--ih-mut)}.ih-course-soon .ih-course-f{color:var(--ih-mut)}
.ih-level{align-self:flex-start;min-width:44px;text-align:center;padding:3px 10px;border-radius:8px;background:var(--ih-p);color:#fff;font-weight:700}
.ih-lines{display:flex;flex-wrap:wrap;gap:8px 24px;margin-top:14px!important}.ih-lines a{color:#fff;text-decoration:underline;text-underline-offset:3px}
.ih-contact{background:var(--ih-ink);color:#fff}
.ih-contact .ih-in{display:flex;justify-content:space-between;align-items:center;gap:32px;flex-wrap:wrap;padding-block:clamp(44px,5vw,68px)}
.ih-contact h2{color:#fff}.ih-contact .ih-lead{color:#D3D6F1}
@media (max-width:900px){.ih-hero .ih-in{grid-template-columns:1fr}.ih-three{grid-template-columns:1fr}.ih-steps{grid-template-columns:1fr 1fr}}
@media (max-width:520px){.ih-steps{grid-template-columns:1fr}.ih-cta .ih-btn{flex:1 1 100%}}
@media (prefers-reduced-motion:reduce){.ih *{transition:none!important}}
</style>
CSS;

    $wave = '';
    foreach ([16, 30, 48, 26, 58, 40, 20, 52, 34, 62, 28, 44, 18, 36, 54, 24, 14] as $h) {
        $wave .= '<i style="height:' . $h . 'px"></i>';
    }
    $icon = fn(string $d): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';

    $out = [];

    $out['hero'] = $css . '<div class="ih ih-hero" data-nit-section="hero"><div class="ih-in"><div>'
        . '<p class="ih-eyebrow">' . $t('International House Cairo · Online', 'إنترناشونال هاوس القاهرة · أونلاين') . '</p>'
        . '<h1>' . $t('Learn Arabic with world-class teachers, from anywhere.', 'تعلّم العربية مع معلّمين من الطراز العالمي، من أي مكان.') . '</h1>'
        . '<p class="ih-lead">' . $t('Live classes, speaking practice with instant feedback, and a certificate from IH Cairo. Modern Standard Arabic and Egyptian colloquial, from A1.',
            'حصص مباشرة، وتدريب على المحادثة مع تغذية راجعة فورية، وشهادة من IH Cairo. الفصحى والعامية المصرية، من مستوى A1.') . '</p>'
        . '<div class="ih-cta"><a class="ih-btn ih-btn-a" href="/course/index.php">' . $t('Browse courses', 'استعرض الدورات') . '</a>'
        . '<a class="ih-btn ih-btn-o" href="#ih-how">' . $t('How it works', 'كيف تتعلم معنا') . '</a></div></div>'
        . '<div class="ih-card"><h3>' . $t('Listen, then say it', 'استمع ثم انطق') . '</h3>'
        . '<div class="ih-phrase" lang="ar" dir="rtl">أهلًا وسهلًا</div>'
        . '<div class="ih-say">' . $t('<span dir="ltr">ahlan wa sahlan</span>: welcome', '<span dir="ltr">ahlan wa sahlan</span>') . '</div>'
        . '<div class="ih-wave" aria-hidden="true">' . $wave . '</div>'
        . '<div class="ih-rec"><b aria-hidden="true"></b><span>' . $t('Record your voice and compare it with the model.', 'سجّل صوتك وقارنه بالنطق الصحيح.') . '</span></div>'
        . '</div></div></div>';

    $out['about'] = '<div class="ih" data-nit-section="about" id="ih-about"><div class="ih-in">'
        . '<h2>' . $t('Why learn with us', 'لماذا تتعلّم معنا') . '</h2><div class="ih-three">'
        . '<div>' . $icon('<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>')
        . '<h3>' . $t('Speak from day one', 'تتكلّم من أول يوم') . '</h3><p>' . $t('Record yourself, read aloud and get pronunciation feedback inside every lesson.', 'سجّل صوتك، اقرأ بصوت عالٍ، واحصل على ملاحظات على نطقك داخل كل درس.') . '</p></div>'
        . '<div>' . $icon('<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 8l2 2 4-4"/>')
        . '<h3>' . $t('Real teachers, live', 'معلّمون حقيقيون، مباشرة') . '</h3><p>' . $t('Weekly Zoom classes with IH Cairo teachers, plus feedback on your recordings.', 'حصص أسبوعية على Zoom مع معلّمي IH Cairo، وملاحظات على تسجيلاتك.') . '</p></div>'
        . '<div>' . $icon('<path d="M4 19V5a2 2 0 0 1 2-2h9l5 5v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M8 13l3 3 5-6"/>')
        . '<h3>' . $t('Learn the Arabic people actually speak', 'تعلّم العربية التي يتكلّمها الناس فعلًا') . '</h3><p>' . $t('MSA for reading and formal use, Egyptian colloquial for the street.', 'الفصحى للقراءة والمواقف الرسمية، والعامية المصرية للشارع.') . '</p></div>'
        . '</div></div></div>';

    $steps = [
        [$t('Find your level', 'حدّد مستواك'), $t('Take the placement test.', 'ابدأ باختبار تحديد المستوى.')],
        [$t('Choose and pay', 'اختر وادفع'), $t('Choose your level and pay securely.', 'اختر مستواك وادفع بأمان.')],
        [$t('Learn', 'تعلّم'), $t('Lessons, speaking tasks, live classes.', 'دروس ومهام محادثة وحصص مباشرة.')],
        [$t('Get certified', 'احصل على شهادتك'), $t('Earn your IH Cairo certificate.', 'احصل على شهادة IH Cairo.')],
    ];
    $li = '';
    foreach ($steps as [$h, $p]) {
        $li .= "<li><h3>$h</h3><p>$p</p></li>";
    }
    $out['how'] = '<div class="ih ih-soft" data-nit-section="how" id="ih-how"><div class="ih-in"><h2>'
        . $t('How it works', 'كيف تتعلّم معنا') . '</h2><ol class="ih-steps">' . $li . '</ol></div></div>';

    $soon = '';
    foreach ([
        ['A2', $t('Arabic A2', 'العربية A2'), $t('Everyday conversations and longer texts.', 'محادثات يومية ونصوص أطول.')],
        ['B1', $t('Arabic B1', 'العربية B1'), $t('Express opinions and follow the news.', 'التعبير عن الرأي ومتابعة الأخبار.')],
        ['ع', $t('Egyptian Colloquial Survival', 'أساسيات العامية المصرية'), $t('4 weeks of spoken Arabic for daily life.', '4 أسابيع من العربية المحكية للحياة اليومية.')],
    ] as [$badge, $name, $line]) {
        $soon .= "<div class=\"ih-course ih-course-soon\"><div class=\"ih-course-b\"><span class=\"ih-level\">$badge</span><h3>$name</h3><p>$line</p><div class=\"ih-course-f\">"
            . $t('Coming soon', 'قريبًا') . '</div></div></div>';
    }
    $out['courses'] = '<div class="ih" data-nit-section="courses" id="ih-courses"><div class="ih-in"><h2>' . $t('Courses by level', 'الدورات حسب المستوى') . '</h2>'
        . '<div class="ih-courses" data-nit-courses="" data-limit="6" data-cta-label="' . $t('View course', 'عرض الدورة') . '" data-continue-label="' . $t('Continue', 'متابعة') . '" data-free-label="' . $t('Free', 'مجانًا') . '" data-enrolled-label="' . $t('Enrolled', 'مسجّل') . '">'
        . '<div data-nit-course-card="" style="display:none"><a class="ih-course" href="{{url}}"><div class="ih-course-img" data-nit-course-image=""></div>'
        . '<div class="ih-course-b"><h3>{{fullname}}</h3><div>{{teacher}}</div><div class="ih-course-f"><span>{{pricebadge}}</span><span>{{cta}}</span></div></div></a></div></div>'
        . '<div class="ih-courses ih-soon">' . $soon . '</div></div></div>';

    $people = '';
    foreach ([['S', 'Sara H.', $t('Modern Standard Arabic, 12 years', 'العربية الفصحى، 12 سنة خبرة')], ['O', 'Omar K.', $t('Egyptian colloquial, 8 years', 'العامية المصرية، 8 سنوات خبرة')], ['N', 'Nour A.', $t('Media Arabic, 10 years', 'عربية الإعلام، 10 سنوات خبرة')]] as [$letter, $name, $role]) {
        $people .= '<div class="ih-person"><span class="ih-av" aria-hidden="true">' . $letter . '</span><div><h3 dir=\"auto\">' . $name . "</h3><p>$role</p>$sample</div></div>";
    }
    $out['teachers'] = '<div class="ih ih-soft" data-nit-section="teachers"><div class="ih-in"><h2>' . $t('Meet your teachers', 'تعرّف على معلّميك') . '</h2><div class="ih-three">' . $people . '</div></div></div>';

    $quotes = '';
    foreach ([
        [$t('“Two weeks in and I ordered my coffee in Arabic.”', '«بعد أسبوعين طلبت قهوتي بالعربي.»'), $t('Tom, UK', 'توم، بريطانيا')],
    ] as [$q, $who]) {
        $quotes .= "<div class=\"ih-quote\">$sample<p>$q</p><small>$who</small></div>";
    }
    $out['testimonials'] = '<div class="ih" data-nit-section="testimonials"><div class="ih-in"><h2>' . $t('What learners say', 'آراء المتعلمين') . '</h2><div class="ih-three">' . $quotes . '</div></div></div>';

    $faq = '';
    foreach ([
        [$t('Which Arabic do you teach?', 'أي عربية تدرّسون؟'), $t('Modern Standard Arabic for reading and formal use, and Egyptian colloquial for daily conversation.', 'الفصحى للقراءة والمواقف الرسمية، والعامية المصرية للمحادثة اليومية.')],
        [$t('Do I need to be in Cairo?', 'هل يجب أن أكون في القاهرة؟'), $t('No. Lessons and live classes are online: you need a computer or phone with a microphone.', 'لا. الدروس والحصص المباشرة أونلاين، ويكفيك حاسوب أو هاتف به ميكروفون.')],
        [$t('How are classes scheduled?', 'كيف تُجدول الحصص؟'), $t('Live classes are weekly, and their dates appear in your course calendar.', 'الحصص المباشرة أسبوعية، وتظهر مواعيدها في تقويم الدورة.')],
        [$t('How do payments work?', 'كيف يتم الدفع؟'), $t('You pay online from the course page, and the course opens once the payment is confirmed.', 'تدفع أونلاين من صفحة الدورة، وتُفتح الدورة بعد تأكيد الدفع.')],
        [$t('Will I get a certificate?', 'هل أحصل على شهادة؟'), $t('Yes, when you complete the course activities and pass its quizzes.', 'نعم، عند إكمال أنشطة الدورة واجتياز اختباراتها.')],
        [$t('Can I try before paying?', 'هل يمكنني التجربة قبل الدفع؟'), $t('Write to us and we will tell you what is open to try and help you find your level.', 'راسلنا لنخبرك بالمتاح للتجربة ونساعدك على تحديد مستواك.')],
    ] as [$q, $a]) {
        $faq .= "<details><summary>$q</summary><p>$a</p></details>";
    }
    $out['faq'] = '<div class="ih ih-soft" data-nit-section="faq" id="ih-faq"><div class="ih-in"><h2>' . $t('Common questions', 'الأسئلة الشائعة') . '</h2><div class="ih-faq">' . $faq . '</div></div></div>';

    $out['contact'] = '<div class="ih ih-contact" data-nit-section="contact" id="ih-contact"><div class="ih-in"><div><h2>' . $t('Not sure which level fits you?', 'لست متأكدًا من مستواك؟') . '</h2><p class="ih-lead">'
        . $t('Send us a message and we will help you choose.', 'أرسل لنا رسالة وسنساعدك على الاختيار.') . '</p><p class="ih-lines"><a href="tel:+201200006184" dir="ltr">+20 120 000 6184</a><a href="mailto:info@ihcairoeg.com" dir="ltr">info@ihcairoeg.com</a></p></div><a class="ih-btn ih-btn-a" href="/user/contactsitesupport.php">' . $t('Contact us', 'تواصل معنا') . '</a></div></div>';

    return $out;
};
