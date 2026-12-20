# اتصال مستقیم iMP به Google Search Console (نسخه 22.7.5)
کاربر پس از آماده‌سازی یک‌باره سرویس فقط روی **Connect to Google Search Console** کلیک می‌کند، حساب Google را انتخاب می‌کند، اجازه خواندن را می‌دهد و Property مورد نظر را در iMP انتخاب می‌کند. ایمیل اختیاری فقط login_hint است؛ رمز جیمیل دریافت نمی‌شود. Site Kit لازم نیست.

## آماده‌سازی یک‌باره توسط مالک برنامه
- پروژه اختصاصی iMP در Google Cloud، فعال بودن Search Console API و OAuth consent screen.
- OAuth client از نوع Web application با callback دقیق محیط TST:
  `https://tst.sepiaweb.ir/wp-admin/admin-post.php?action=jmpai_gsc_oauth_callback`
- اگر برنامه در حالت Testing است حساب مجاز را در test users اضافه کنید؛ مجوزهای Testing ممکن است محدود و کوتاه‌مدت باشند. برای استفاده عمومی الزامات Google برای انتشار و تأیید را رعایت کنید.
- شناسه و رمز اختصاصی همین برنامه را در محیط سرور یا wp-config.php (قبل از خط پایان تنظیمات) قرار دهید؛ هرگز در ZIP یا GitHub قرار ندهید:
  ```php
  define( 'JMPAI_GSC_CLIENT_ID', 'YOUR_IMP_CLIENT_ID' );
  define( 'JMPAI_GSC_CLIENT_SECRET', 'YOUR_IMP_CLIENT_SECRET' );
  ```
- اگر Client اختصاصی قبلاً در iMP ذخیره شده است، همان تنظیم رمزنگاری‌شده نیز قابل استفاده است.
- برای سایر دامنه‌ها باید callback همان نصب در Google ثبت شود. برنامه callback را به صورت HTTPS از admin_url وردپرس می‌سازد.
- تنها scope درخواستی: https://www.googleapis.com/auth/webmasters.readonly. PKCE S256 و state محدود به نشست مدیر. Refresh token در دیتابیس به صورت رمزنگاری‌شده ذخیره می‌شود.
- بدون Client اختصاصی واقعی اتصال ممکن نیست؛ دکمه در این وضعیت غیرفعال است. از شناسه یا callback دیگر افزونه‌ها استفاده نکنید.
- گزارش‌های قدیمی Site Kit حذف نمی‌شوند اما در اتصال مستقیم نمایش داده نمی‌شوند. قطع اتصال محلی، توکن را از iMP حذف می‌کند؛ برای لغو مجوز در Google از بخش دسترسی برنامه‌های ثالث حساب استفاده کنید.
- آزمون CI با پاسخ‌های شبیه‌سازی‌شده Google انجام می‌شود؛ ورود واقعی با حساب و Client اختصاصی باید روی TST آزمایش شود.
