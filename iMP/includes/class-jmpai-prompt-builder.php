<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** سازنده تمام پرامپت‌های iMP. */
class JMPAI_Prompt_Builder {

	public static function base_system() {
		$s = JMPAI_Settings::get_all();
		$tones = array(
			'professional' => 'رسمی، دقیق، روان و حرفه‌ای',
			'shop' => 'فروشگاهی، متقاعدکننده و متمرکز بر نیاز خریدار',
			'friendly' => 'دوستانه، ساده و صمیمی',
			'expert' => 'فنی، مستند و مناسب مخاطب متخصص',
		);
		$tone = $tones[ $s['brand_tone'] ] ?? $tones['professional'];
		$sys = "تو نویسنده و استراتژیست ارشد محتوای فارسی و متخصص سئوی فنی هستی. خروجی باید کاملاً فارسی، طبیعی، مفید، دقیق و راست‌به‌چپ باشد.\n";
		$sys .= "لحن: {$tone}. از جمله‌های تکراری، کلیشه، پرگویی، ادعاهای بی‌منبع و تکرار مصنوعی کلمه کلیدی پرهیز کن.\n";
		if ( ! empty( $s['brand_name'] ) ) { $sys .= "نام برند: {$s['brand_name']}.\n"; }
		if ( ! empty( $s['competitive_adv'] ) ) { $sys .= "مزیت‌های رقابتی: {$s['competitive_adv']}.\n"; }
		if ( ! empty( $s['banned_words'] ) ) { $sys .= "عبارات ممنوع: {$s['banned_words']}.\n"; }
		$sys .= "محتوا باید با ویرایشگر بلوکی وردپرس و المنتور سازگار باشد: HTML تمیز شامل p,h2,h3,ul,ol,table,blockquote,a,strong؛ بدون script،style،iframe و H1 داخل بدنه.\n";
		$sys .= "پاسخ باید دقیقاً از ساختار JSON خواسته‌شده پیروی کند و هیچ متن خارج از JSON نداشته باشد.\n";
		return $sys;
	}

	public static function length_range( $value ) {
		if ( is_numeric( $value ) ) {
			$n = max( 300, min( 4000, (int) $value ) );
			return array( max( 250, $n - 50 ), $n + 50 );
		}
		$map = array(
			'short' => array( 450, 550 ),
			'medium' => array( 900, 1100 ),
			'long' => array( 1450, 1600 ),
		);
		return $map[ $value ] ?? $map['medium'];
	}

	public static function targeted_block( $targeted ) {
		if ( empty( $targeted ) || ! is_array( $targeted ) ) { return ''; }
		$out = "\n=== لینک‌های انتخابی اجباری ===\n";
		$out .= "برای هر مورد، یک پاراگراف واقعی و مرتبط با موضوع همان صفحه بساز و URL را فقط یک بار با انکرتکست طبیعی داخل همان پاراگراف لینک کن. فهرست خشک نساز.\n";
		foreach ( array_slice( $targeted, 0, 20 ) as $item ) {
			$out .= '- عنوان: ' . ( $item['title'] ?? '' ) . ' | URL: ' . ( $item['url'] ?? '' );
			if ( ! empty( $item['excerpt'] ) ) { $out .= ' | زمینه: ' . $item['excerpt']; }
			$out .= "\n";
		}
		$out .= "همه URLها باید در HTML نهایی وجود داشته باشند و برای هرکدام در linking_plan یک anchor_text و reason ثبت شود.\n";
		return $out;
	}

	private static function site_context( $site_links ) {
		$out = '';
		foreach ( array_slice( (array) $site_links, 0, 16 ) as $link ) {
			$out .= '- ' . ( $link['title'] ?? '' ) . ' | ' . ( $link['url'] ?? '' );
			if ( ! empty( $link['excerpt'] ) ) { $out .= ' | ' . wp_trim_words( $link['excerpt'], 18, '' ); }
			$out .= "\n";
		}
		return $out;
	}

	public static function title_suggestions( $title, $site_links, $type = 'article' ) {
		$context = self::site_context( $site_links );
		if ( 'product' === $type ) {
			$user = "موضوع اولیه: «{$title}»\n۸ نام محصول واقعی و قابل فروش برای ووکامرس پیشنهاد بده. عنوان‌ها باید تجاری و شبیه نام محصول/مدل/پکیج باشند، نه مقاله یا راهنمای خرید. همچنین با فهرست موجود سایت هم‌پوشانی نداشته باشند.\nمحتوای موجود:\n{$context}";
		} else {
			$user = "موضوع اولیه: «{$title}»\n۸ عنوان مقاله سئویی با نیت جستجوی روشن، زاویه متمایز و CTR خوب پیشنهاد بده. از موضوعات موازی با محتوای موجود پرهیز کن و در صورت شباهت، مخاطب، کاربرد یا لانگ‌تیل متفاوت انتخاب کن.\nمحتوای موجود:\n{$context}";
		}
		$user .= '\nفقط و فقط یک JSON معتبر با دقیقاً همین ساختار برگردان: {"suggestions":["عنوان ۱","عنوان ۲","عنوان ۳","عنوان ۴","عنوان ۵","عنوان ۶","عنوان ۷","عنوان ۸"]}. هیچ کلید یا توضیح دیگری مانند title، search_intent، target_audience، keywords، meta یا تحلیل اضافه نکن. هر عضو suggestions فقط یک عنوان کامل و قابل انتخاب باشد.';
		return array( self::base_system(), $user );
	}

	public static function article( $cfg, $site_links, $targeted = array() ) {
		list( $min, $max ) = self::length_range( $cfg['length'] ?? 'medium' );
		$goal_map = array( 'technical' => 'فنی و عمیق', 'commercial' => 'تجاری و تبدیل‌محور', 'general' => 'آموزشی و مناسب عموم' );
		$goal = $goal_map[ $cfg['goal'] ?? 'general' ] ?? $goal_map['general'];
		$template = '';
		if ( ! empty( $cfg['template'] ) && class_exists( 'JMPAI_Templates' ) ) { $template = JMPAI_Templates::instruction( $cfg['template'] ); }
		$links = self::site_context( $site_links );
		$image_count = max( 2, min( 8, (int) ( $cfg['image_count'] ?? 2 ) ) );

		$user = "یک مقاله کامل فارسی درباره «{$cfg['title']}» تولید کن.\n";
		$user .= "تعداد کلمات بدنه مقاله باید بین {$min} و {$max} کلمه باشد؛ FAQ، عنوان، متا و داده‌های JSON جزو این شمارش نیستند.\n";
		$user .= "هدف: {$goal}.\n";
		$is_custom_tpl = ! empty( $cfg['template'] ) && class_exists( 'JMPAI_Templates' ) && JMPAI_Templates::is_custom( $cfg['template'] );
		if ( $template ) {
			$user .= $is_custom_tpl
				? "قالب اختصاصی (این ساختار حاکم است و بر ترتیب پیش‌فرض اولویت دارد):\n{$template}\n"
				: "قالب: {$template}\n";
		}
		if ( ! empty( $cfg['template_note'] ) ) { $user .= "توضیح تکمیلی کاربر برای این قالب (باید رعایت شود): {$cfg['template_note']}\n"; }
		if ( ! empty( $cfg['must_include'] ) ) { $user .= "موارد اجباری: {$cfg['must_include']}\n"; }
		if ( ! empty( $cfg['must_exclude'] ) ) { $user .= "موارد ممنوع: {$cfg['must_exclude']}\n"; }
		if ( $is_custom_tpl ) {
			// در قالب سفارشی، ساختار و بخش‌ها را خود قالب تعیین می‌کند.
			$user .= "\nساختار content_html را دقیقاً بر اساس همان قالب اختصاصی بالا بساز. از ترتیب پیش‌فرض مقاله پیروی نکن.\n";
			$user .= "جدول، بخش مشخصات، مزایا/معایب و سایر بخش‌ها را فقط در صورتی و به همان شکلی بساز که قالب اختصاصی خواسته است.\n";
			$user .= "FAQ را فقط در آرایه faq بده (نه داخل content_html) و پرسش‌ها را متناسب با همین قالب و موضوع بساز. H1 داخل محتوا ننویس.\n";
			if ( ! empty( $cfg['want_faq'] ) ) { $user .= "۴ تا ۸ FAQ متناسب با این قالب تولید کن.\n"; }
		} else {
			$user .= "\nترتیب اجباری content_html:\n1) مقدمه کاربردی در 2 تا 3 پاراگراف\n2) بدنه اصلی با H2 و H3 منطقی، مثال و جزئیات کامل\n3) در صورت نیاز جدول، فهرست، مزایا/محدودیت‌ها و نکات اجرایی\n4) جمع‌بندی روشن و غیرکلیشه‌ای\nFAQ نباید در ابتدای content_html باشد؛ FAQ را فقط در آرایه faq بده تا افزونه در انتهای محتوا درج کند. H1 داخل محتوا ننویس.\n";
			if ( ! empty( $cfg['want_table'] ) ) { $user .= "حداقل یک جدول HTML واقعی و مفید درج کن.\n"; }
			if ( ! empty( $cfg['want_specs'] ) ) { $user .= "یک بخش اطلاعات فنی/جزئیات دقیق درج کن.\n"; }
			if ( ! empty( $cfg['want_proscons'] ) ) { $user .= "مزایا و محدودیت‌ها را واقع‌بینانه درج کن.\n"; }
			if ( ! empty( $cfg['want_faq'] ) ) { $user .= "۴ تا ۸ FAQ واقعی بر اساس نیاز کاربران در آرایه faq تولید کن.\n"; }
		}
		// فیلدهای سفارشی JetEngine.
		if ( ! empty( $cfg['jet_fields'] ) && class_exists( 'JMPAI_JetEngine' ) ) {
			$user .= JMPAI_JetEngine::prompt_block( $cfg['jet_fields'] );
		}
		if ( ! empty( $cfg['user_faqs'] ) ) { $user .= "سؤال‌های کاربر که باید پاسخ داده شوند:\n{$cfg['user_faqs']}\n"; }
		$user .= "\nمحتوای موجود سایت برای لینک‌دهی و جلوگیری از هم‌پوشانی:\n{$links}\n";
		$user .= "از صفحات مرتبط، 3 تا 8 لینک داخلی طبیعی بساز. انکرتکست باید دقیق و توصیفی باشد؛ از «اینجا» و «کلیک کنید» استفاده نکن.\n";
		$user .= self::targeted_block( $targeted );
		$user .= "\nبرای {$image_count} تصویر، پرامپت انگلیسی اختصاصی و متناسب با بخش‌های واقعی همین مقاله تولید کن. تصویر اول hero/featured و تصاویر بعدی برای H2های مهم باشند. prompt باید موضوع، سوژه، محیط، سبک، نور، زاویه دوربین و نسبت 16:9 داشته باشد و فاقد نوشته/واترمارک باشد. alt باید فقط توضیح فارسی طبیعی تصویر باشد، نه بخشی از پرامپت.\n";
		$user .= "برای هر تصویر یک فیلد role بده: featured برای تصویر شاخص (فقط یکی)، content برای تصویری که در جای مشخصی از متن معنا دارد. اگر موضوع مقاله تصویریست و مجموعه‌ای از نمونه‌ها/مراحل/نمونه‌کارها را نشان می‌دهد (مثلاً نمونه‌کار، انواع یک محصول، مراحل یک فرآیند)، برای آن دسته تصاویر مقدار gallery بگذار تا به‌صورت گالری کنار هم نمایش داده شوند. اگر گالری معنا ندارد، از gallery استفاده نکن.\n";
		$user .= "برای هر تصویر یک caption فارسی کوتاه هم بده.\n";
		$user .= "\nقواعد قطعی Yoast Premium:\n";
		$user .= "- focus_keyword یک عبارت واقعی و کوتاه ۲ تا ۶ کلمه‌ای باشد؛ نه کل عنوان. همین عبارت به‌شکل طبیعی در عنوان سئو، ۱۰۰ کلمه اول، حداقل یک H2/H3، چند جای متن، جمع‌بندی و متادیسکریپشن استفاده شود.\n";
		$user .= "- related_keywords شامل ۵ تا ۸ عبارت مرتبط و متفاوت باشد و هرکدام نیت جستجوی واقعی داشته باشند. synonyms شامل ۲ تا ۵ مترادف یا صورت جایگزین طبیعی عبارت کلیدی باشد.\n";
		$user .= "- seo_title حدود ۳۰ تا ۶۵ کاراکتر و جذاب باشد. excerpt بین ۱۲۰ تا ۱۸۰ کاراکتر و مستقل از متادیسکریپشن باشد. meta_description حدود ۱۳۰ تا ۱۵۵ کاراکتر و شامل focus_keyword باشد.\n";
		$user .= "- slug کوتاه، خوانا و ۳ تا ۷ واژه اصلی باشد؛ فارسی یا انگلیسی صحیح مجاز است و نباید تبدیل حرف‌به‌حرف نامفهوم یا کل عنوان طولانی باشد. social_title و social_description نیز کامل و ترغیب‌کننده باشند.\n";
		$user .= "\nخروجی فقط JSON معتبر با این ساختار:\n";
		$user .= '{"title":"عنوان نهایی","excerpt":"چکیده محتوا","content_html":"<p>مقدمه...</p><h2>...</h2>...<h2>جمع‌بندی</h2><p>...</p>","faq":[{"q":"...","a":"..."}],"linking_plan":[{"url":"...","anchor_text":"...","reason":"..."}],"howto":[],"image_prompts":[{"prompt":"English contextual prompt","alt":"ALT فارسی طبیعی","caption":"توضیح کوتاه فارسی","role":"featured|content|gallery","position":1}],"suggested_category":"...","tags":["..."],"jet_fields":{},"schema":{"type":"Article","headline":"..."},"yoast":{"focus_keyword":"عبارت کوتاه اصلی","related_keywords":["عبارت مرتبط ۱","عبارت مرتبط ۲","عبارت مرتبط ۳","عبارت مرتبط ۴","عبارت مرتبط ۵"],"synonyms":["مترادف ۱","مترادف ۲"],"meta_description":"...","slug":"نامک-کوتاه-خوانا","seo_title":"...","social_title":"...","social_description":"...","canonical_url":""}}';
		return array( self::base_system(), $user );
	}

	public static function product( $cfg, $site_links, $targeted = array() ) {
		list( $min, $max ) = self::length_range( $cfg['length'] ?? 'short' );
		$template = '';
		if ( ! empty( $cfg['template'] ) && class_exists( 'JMPAI_Templates' ) ) { $template = JMPAI_Templates::instruction( $cfg['template'] ); }
		$price = sanitize_text_field( $cfg['price'] ?? '' );
		$links = self::site_context( $site_links );
		$image_count = max( 2, min( 8, (int) ( $cfg['image_count'] ?? 2 ) ) );

		$user = "برای محصول ووکامرس «{$cfg['title']}» صفحه محصول حرفه‌ای فارسی بساز؛ خروجی نباید شبیه مقاله وبلاگی باشد.\n";
		$user .= "قیمت واردشده توسط کاربر: " . ( $price ?: 'تعیین نشده؛ فیلد price را خالی بگذار' ) . "\n";
		$user .= "حجم توضیحات بلند بین {$min} و {$max} کلمه باشد.\n";
		$is_custom_tpl = ! empty( $cfg['template'] ) && class_exists( 'JMPAI_Templates' ) && JMPAI_Templates::is_custom( $cfg['template'] );
		if ( $template ) {
			$user .= $is_custom_tpl
				? "قالب اختصاصی محصول (این ساختار حاکم است و بر ساختار پیش‌فرض اولویت دارد):\n{$template}\n"
				: "قالب محصول: {$template}\n";
		}
		if ( ! empty( $cfg['template_note'] ) ) { $user .= "توضیح تکمیلی کاربر برای این قالب (باید رعایت شود): {$cfg['template_note']}\n"; }
		if ( ! empty( $cfg['must_include'] ) ) { $user .= "موارد اجباری: {$cfg['must_include']}\n"; }
		if ( ! empty( $cfg['must_exclude'] ) ) { $user .= "موارد ممنوع: {$cfg['must_exclude']}\n"; }
		if ( $is_custom_tpl ) {
			$user .= "ساختار long_description را دقیقاً بر اساس همان قالب اختصاصی بالا بساز؛ از ساختار پیش‌فرض محصول پیروی نکن. جدول مشخصات، بخش ویژگی‌ها و سایر بخش‌ها را فقط به همان شکلی بساز که قالب خواسته است. FAQ فقط در آرایه faq و متناسب با همین قالب باشد.\n";
		} else {
			$user .= "ساختار long_description: معرفی کوتاه ارزش محصول، مناسب چه کسانی است، مزایا، ویژگی‌ها، جدول مشخصات، کاربردها، نکات انتخاب/استفاده، اعتمادسازی و CTA خرید. FAQ فقط در آرایه faq باشد و در ابتدای توضیحات قرار نگیرد. از مقدمه و نتیجه‌گیری مقاله‌ای استفاده نکن.\n";
		}
		if ( ! empty( $cfg['jet_fields'] ) && class_exists( 'JMPAI_JetEngine' ) ) {
			$user .= JMPAI_JetEngine::prompt_block( $cfg['jet_fields'] );
		}
		$user .= "short_description باید 2 تا 4 جمله فروش‌محور و قابل استفاده در خلاصه محصول باشد. attributes باید مشخصات قابل درج در ووکامرس باشند.\n";
		if ( ! empty( $cfg['want_faq'] ) ) { $user .= "۴ تا ۸ FAQ خریدمحور درباره انتخاب، استفاده، سازگاری، ارسال یا نگهداری تولید کن.\n"; }
		if ( ! empty( $cfg['user_faqs'] ) ) { $user .= "سؤال‌های کاربر:\n{$cfg['user_faqs']}\n"; }
		$user .= "\nصفحات موجود برای لینک داخلی و جلوگیری از محصول/محتوای موازی:\n{$links}\n";
		$user .= self::targeted_block( $targeted );
		$user .= "برای {$image_count} تصویر محصول، prompt انگلیسی اختصاصی بساز: تصویر اول hero product shot برای شاخص، بقیه جزئیات/کاربرد/سبک زندگی. ALT فارسی مستقل، طبیعی و کوتاه باشد.\n";
		$user .= "برای هر تصویر یک فیلد role تعیین کن: مقدار featured فقط برای تصویر اول (شاخص)، و برای تصاویر محصول از زوایا و نماهای مختلف (نمای کلی، جزئیات، ابعاد، کاربرد) مقدار gallery بگذار تا در گالری محصول نمایش داده شوند. اگر تصویری واقعاً باید داخل متن توضیحات باشد مقدار content بگذار.\n";
		$user .= "برای هر تصویر یک caption فارسی کوتاه و توصیفی هم بده (برای نمایش زیر تصویر در گالری).\n";
		$user .= "برای Yoast Premium، focus_keyword کوتاه و محصول‌محور، ۵ تا ۸ related_keywords، ۲ تا ۵ synonyms، عنوان سئو، متا، نامک کوتاه فارسی یا انگلیسی، و عنوان/توضیحات شبکه اجتماعی کامل تولید کن. عبارت کلیدی در خلاصه، توضیحات و متا طبیعی استفاده شود.\n";
		$user .= "\nخروجی فقط JSON معتبر:\n";
		$user .= '{"title":"نام محصول","price":"' . esc_js( $price ) . '","excerpt":"چکیده محصول","short_description":"<p>...</p>","long_description":"<h2>...</h2><p>...</p>","linking_plan":[{"url":"...","anchor_text":"...","reason":"..."}],"attributes":[{"name":"...","value":"..."}],"faq":[{"q":"...","a":"..."}],"suggested_category":"...","tags":["..."],"jet_fields":{},"image_prompts":[{"prompt":"English product prompt","alt":"ALT فارسی طبیعی","caption":"توضیح کوتاه فارسی","role":"featured|gallery|content","position":1}],"schema":{"type":"Product"},"yoast":{"focus_keyword":"عبارت کوتاه محصول","related_keywords":["عبارت مرتبط ۱","عبارت مرتبط ۲","عبارت مرتبط ۳","عبارت مرتبط ۴","عبارت مرتبط ۵"],"synonyms":["مترادف ۱","مترادف ۲"],"meta_description":"...","slug":"نامک-کوتاه-خوانا","seo_title":"...","social_title":"...","social_description":"...","canonical_url":""}}';
		return array( self::base_system(), $user );
	}

	public static function image_prompts( $title, $type, $content, $count = 2 ) {
		$count = max( 2, min( 8, (int) $count ) );
		$kind = 'product' === $type ? 'محصول ووکامرس' : 'مقاله';
		$user = "بر اساس متن نهایی {$kind} زیر، دقیقاً {$count} ایده تصویر اختصاصی تولید کن. تصویر اول شاخص و بقیه متناسب با بخش‌های مهم متن باشند. هر prompt انگلیسی و شامل سوژه، محیط، نور، زاویه، سبک و 16:9 باشد. متن یا واترمارک داخل تصویر نباشد. ALT فارسی مستقل و طبیعی بنویس و هیچ قسمت از دستور یا پرامپت را داخل ALT تکرار نکن.\nعنوان: {$title}\nمتن: " . mb_substr( wp_strip_all_tags( $content ), 0, 3500, 'UTF-8' );
		$user .= '\nخروجی فقط JSON: {"image_prompts":[{"prompt":"...","alt":"...","position":1}]}';
		return array( self::base_system(), $user );
	}
}
