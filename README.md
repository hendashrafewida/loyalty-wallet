# WalaaPass — نظام كروت الولاء الرقمية على Apple Wallet و Google Wallet

منصة SaaS متكاملة للمحلات والمطاعم والكافيهات لإصدار كروت ولاء ذكية تعمل مباشرة داخل **Apple Wallet** و **Google Wallet** و **Web Card PWA** بدون تحميل أي تطبيق من العميل.

## التشغيل السريع على Laragon
1. افتح PowerShell داخل مجلد المشروع.
2. شغّل الخادم بالأمر التالي؛ يختار PHP 8.3 ويفعّل ZIP للـCLI ولطلبات الويب:
   ```bash
   .\start-local.ps1
   ```
   افتح `http://127.0.0.1:8000` على نفس الكمبيوتر. يمكن تحديد PHP مختلف عبر متغير `LARAGON_PHP`.
3. لتشغيل المهام المجدولة:
   ```bash
   F:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe artisan loyalty:run-automations
   ```
4. لتشغيل الاختبارات:
   ```bash
   F:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe vendor/bin/phpunit
   ```

### تجربة QR والموقع من الهاتف
- يجب أن يفتح الهاتف رابط QR على عنوان الكمبيوتر في الشبكة، وليس `localhost` أو `127.0.0.1`.
- تحديد الموقع والكاميرا والإشعارات يحتاج اتصال HTTPS موثوقاً. استخدم نطاقاً وشهادة SSL صالحة، واضبط `APP_URL` عليه قبل طباعة QR.
- تنبيه الموقع في بطاقة الويب يعمل بموافقة العميل أثناء بقاء صفحة البطاقة مفتوحة. التنبيه في الخلفية يعتمد على دعم وإعداد محفظة Apple/Google الأصلية؛ ملفات Sandbox للمعاينة وليست بطاقات إنتاج موقعة.
- رفع شعار المتجر وإحداثيات الفرع وبرنامج الولاء تتم من حساب المدير `/admin` عبر نموذج «إضافة عميل جديد».

## حسابات التجربة (كلمة المرور: `password`)
- **تاجر كافيه أرابيكا (أختام):** `owner@arabica.test` — صفحة العميل: `/join/arabica-cafe` — شاشة الكاشير: `/cashier/arabica-cafe` (PIN: `1234`)
- **تاجر برجر ستيشن (نقاط):** `owner@burgerstation.test` — صفحة العميل: `/join/burger-station` — شاشة الكاشير: `/cashier/burger-station` (PIN: `1234`)
- **مدير المنصة (Super Admin):** `admin@walaapass.test` — `/admin`

## التحويل للإطلاق الفعلي (Production)
من لوحة التاجر -> **شهادات Apple و Google** (`/merchant/settings`) أو عبر ملف `.env`:
- **Apple Wallet:** ارفع شهادة Pass Type ID (`.p12`) + Apple WWDR CA (`.pem`) وأدخل `Pass Type Identifier` و `Team ID`.
- **Google Wallet:** ارفع ملف `service-account.json` من Google Cloud وأدخل `Google Issuer ID`.
- الإشعارات الأصلية في الخلفية تتطلب إعداد هذه الشهادات وحسابات المحفظة على نطاق HTTPS عام، وموافقة العميل على الإشعارات والموقع.
