# تشغيل GA4 وMeta Pixel وClarity من داخل Google Tag Manager

الموقع يحمّل حاوية GTM فقط **بعد** أن يوافق الزائر على كوكيز «التحليلات والتسويق». كل الأدوات الأخرى تضاف من داخل الحاوية، ولا تحتاج أي كود في الموقع.

## 1. في Moodle

Site administration ← Plugins ← Local plugins ← **Marketing analytics (التحليلات التسويقية)**:

- اكتب معرّف الحاوية في خانة GTM بالشكل `GTM-XXXXXXX`، واترك خانتي GA4 وMeta Pixel **فارغتين** (وإلا تُحسب كل زيارة مرتين).
- مدير الموقع لا يُتتبَّع ولا يرى شريط الكوكيز افتراضيًا. جرّب من نافذة خاصة (Incognito) كزائر أو كطالب.

## 2. ما يرسله الموقع

| الحدث | متى | البيانات |
|---|---|---|
| `sign_up` | أول صفحة يفتحها الطالب بعد التسجيل والدخول | لا شيء |
| `begin_checkout` | أول صفحة بعد بدء الدفع (غالبًا صفحة الرجوع من بوابة الدفع) | `ecommerce`: value, currency, items |
| `purchase` | أول صفحة بعد نجاح الدفع، مرة واحدة لكل عملية | `ecommerce`: transaction_id, value, currency, items |
| `lesson_complete` | أول صفحة بعد إكمال الدرس | `lesson_id`, `lesson_name`, `course_id` |

- لا يوجد اسم ولا بريد ولا رقم مستخدم. الحدث الذي يمر عليه يوم، أو يرفض صاحبه الكوكيز، يُحذف.
- من بدأ الدفع ولم يرجع للموقع خلال يوم لا يُحسب في `begin_checkout`.
- مع `begin_checkout` و`purchase` يُرسل أيضًا `meta_value` و`meta_currency`: نفس المبلغ، محوّلًا من الجنيه إلى الدولار بالسعر المكتوب في إعدادات الإضافة، لاستخدامه مع Meta.

## 3. أربعة مشغّلات (Triggers) — مرة واحدة

لكل حدث من الأربعة: **Triggers** ← **New** ← **Trigger Configuration** ← **Custom Event**، ثم اكتب اسم الحدث كما هو في الجدول (مثل `purchase`) واحفظ. ([شرح Google](https://support.google.com/tagmanager/answer/7679219))

## 4. GA4

1. **Tags** ← **New** ← **Tag Configuration** ← **Google Analytics** ← **Google Analytics**، واكتب الـ Tag ID بالشكل `G-XXXXXXX`. في **Triggering** اختر المشغّل من نوع Initialization (كل الصفحات). ([شرح Google](https://support.google.com/tagmanager/answer/9442095))
2. لكل حدث من الأربعة: Tag جديد من نوع **Google Analytics: GA4 Event**، وفيه **Measurement ID** نفسه، و**Event Name** باسم الحدث، والمشغّل الخاص به من الخطوة 3. ([شرح Google](https://support.google.com/tagmanager/answer/13034206))
3. في حدثي `begin_checkout` و`purchase` فقط: **More Settings ← Ecommerce ← Send Ecommerce data**، و**Data Source = Data Layer**. ([شرح Google](https://developers.google.com/analytics/devguides/collection/ga4/ecommerce?client_type=gtm))

## 5. Meta Pixel

1. خذ الكود الأساسي (base code) من **Ads Manager ← Events Manager**. ([شرح Meta](https://developers.facebook.com/docs/meta-pixel/get-started))
2. في GTM: **Tags** ← **New** ← **Tag Configuration** ← **Custom HTML**، والصق الكود **بدون جزء `<noscript>`**. المشغّل: Initialization (كل الصفحات)، حتى يعمل قبل الأحداث. ([شرح Google](https://support.google.com/tagmanager/answer/6107167))
3. أنشئ متغيرين: **Variables** ← **User-Defined Variables** ← **New** ← **Variable Configuration** ← **Data layer**، الأول للاسم `meta_value` والثاني للاسم `meta_currency`، وسمِّ المتغيرين بنفس الاسمين. ([شرح Google](https://support.google.com/tagmanager/answer/7683362))
4. لكل حدث Tag من نوع **Custom HTML** مع مشغّله:

| المشغّل | الكود |
|---|---|
| `sign_up` | `<script>fbq('track', 'CompleteRegistration');</script>` |
| `begin_checkout` | `<script>fbq('track', 'InitiateCheckout', {value: {{meta_value}}, currency: {{meta_currency}}});</script>` |
| `purchase` | `<script>fbq('track', 'Purchase', {value: {{meta_value}}, currency: {{meta_currency}}});</script>` |
| `lesson_complete` | `<script>fbq('trackCustom', 'LessonComplete');</script>` |

أسماء الأحداث من [مرجع Meta](https://developers.facebook.com/docs/meta-pixel/reference)، و`trackCustom` من [هنا](https://developers.facebook.com/docs/meta-pixel/implementation/conversion-tracking). في `Purchase` القيمة والعملة مطلوبتان.

## 6. Microsoft Clarity

1. في GTM: **New Tag** ← **Tag Configuration** ← **Discover more tags in the Community Template Library** ← ابحث عن Clarity واختر **Microsoft Clarity - Official** ← **Add to workspace**.
2. اكتب رقم مشروع Clarity (تجده في رابط المشروع)، والمشغّل **All pages**، ثم احفظ. ([شرح Microsoft](https://learn.microsoft.com/en-us/clarity/third-party-integrations/google-tag-manager))
3. **مهم:** Clarity يسجّل ما يظهر في الصفحة، وقد يظهر فيها اسم الطالب. في Clarity: **Settings ← Masking ← Masking mode ← Strict**، لإخفاء كل النصوص. ([شرح Microsoft](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-masking))

الموقع يرسل إشارة الموافقة (Google Consent Mode) قبل تحميل الحاوية، وClarity [يقرأها تلقائيًا](https://learn.microsoft.com/en-us/clarity/setup-and-installation/cookie-gcm). لا تحتاج أحداث GTM الأربعة مع Clarity.

## 7. النشر

لا يعمل شيء للزوار قبل النشر: **Submit** ← **Publish and Create Version** ← **Publish**.

## 8. الفحص

**قبل الموافقة** (نافذة خاصة جديدة):

1. افتح الموقع، ثم F12 ← Network، واكتب في الفلتر `googletagmanager`، وأعد التحميل: يجب ألا يظهر أي طلب. كرّر مع `facebook` و`clarity`.
2. اضغط «رفض الكل» وافتح صفحة أخرى: النتيجة نفسها.

**بعد الموافقة:**

1. اضغط «إعدادات الكوكيز» ← «قبول الكل»: يظهر طلب `gtm.js`.
2. في GTM اضغط **Preview**، واكتب رابط الموقع، ثم **Connect**: يفتح Tag Assistant ويعرض الأحداث والـ Tags التي عملت. وافق على الكوكيز في النافذة التي تفتح، وإلا لن يتصل. ([شرح Google](https://support.google.com/tagmanager/answer/6107056))
3. في GA4: **Admin** ← **Data display** ← **DebugView**. ([شرح Google](https://support.google.com/analytics/answer/7201382))
4. لـ Meta: إضافة المتصفح **Meta Ads Data Advisor**، وهي الاسم الجديد لـ Meta Pixel Helper. ([شرح Meta](https://developers.facebook.com/docs/meta-pixel/support/pixel-helper))
5. سجّل حسابًا جديدًا وادخل به: يظهر `sign_up`. أعد تحميل الصفحة: لا يتكرر.

**سحب الموافقة:** «إعدادات الكوكيز» ← «رفض الكل»: تُعاد الصفحة بلا طلبات تتبّع، وتختفي كوكيز `_ga` و`_fbp` و`_clck` من F12 ← Application ← Cookies.
