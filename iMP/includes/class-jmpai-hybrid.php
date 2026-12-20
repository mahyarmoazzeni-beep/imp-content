<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * بازبینی ترکیبی محتوا با چند ارائه‌دهنده مستقل.
 * هر ارائه‌دهنده فقط یک بار فراخوانی می‌شود و چرخش کلیدهای همان سرویس
 * بر عهده JMPAI_AI_Client است.
 */
class JMPAI_Hybrid {

	public static function enabled() {
		return ! empty( JMPAI_Settings::get( 'hybrid_review_enabled', 0 ) );
	}

	/**
	 * فهرست ارائه‌دهنده‌های فعال، به‌جز موارد اعلام‌شده.
	 */
	public static function providers( $exclude = array() ) {
		$client = new JMPAI_AI_Client();
		return $client->configured_providers( is_array( $exclude ) ? $exclude : array( $exclude ) );
	}

	/**
	 * پرامپت بازبینی یک خروجی تولید محتوا.
	 */
	public static function generation_prompt( $data, $content_type = 'article', $length = 'medium', $index = 1, $total = 1 ) {
		$content_type = 'product' === $content_type ? 'product' : 'article';
		$role_focuses = array(
			'کنترل سئو، نیت جستجو، کامل‌بودن ساختار و تکمیل دقیق همه فیلدهای Yoast Premium',
			'ویرایش حرفه‌ای فارسی، حذف تکرار و کلیشه، تنوع طبیعی جمله‌ها و یکدست‌کردن لحن انسانی و تخصصی',
			'کنترل منطقی، پوشش کمبودها، FAQ، جدول، لینک‌های داخلی، متا، اسکیما و جلوگیری از ادعاهای بدون پشتوانه',
		);
		$focus = $role_focuses[ ( max( 1, (int) $index ) - 1 ) % count( $role_focuses ) ];
		$system = JMPAI_Prompt_Builder::base_system();
		$system .= "\nتو ویراستار نهایی مستقلی هستی. خروجی یک مدل دیگر را با دقت بررسی و بهتر می‌کنی، اما موضوع اصلی، اطلاعات معتبر، لینک‌ها، تصاویر و ساختار HTML را بی‌دلیل حذف یا عوض نمی‌کنی.";
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$user  = "مرحله بازبینی {$index} از {$total}. تمرکز ویژه این مرحله: {$focus}.\n";
		$user .= "نوع محتوا: {$content_type} | طول هدف: {$length}\n\n";
		$user .= "نسخه فعلی به‌صورت JSON:\n{$json}\n\n";
		$user .= "همین JSON را به نسخه نهایی بهتر تبدیل کن و فقط JSON خام معتبر برگردان. قوانین قطعی:\n";
		$user .= "- بدنه را کوتاه نکن؛ اگر کمبود دارد با محتوای مفید و مرتبط تکمیل کن.\n";
		$user .= "- لینک‌های داخلی معتبر، تصاویر، figure، جدول‌ها و بخش‌های کاربردی موجود را حفظ کن.\n";
		$user .= "- هیچ واقعیت، آمار، قیمت یا ادعای قابل‌بررسی را بدون منبع و اطمینان اختراع نکن.\n";
		$user .= "- متن فارسی باید روان، طبیعی و ویرایش‌شده باشد؛ از عبارت‌های کلیشه‌ای، تکرار واژه‌ها، مقدمه‌های مصنوعی و الگوهای یکسان جمله‌بندی دوری کن.\n";
		$user .= "- عنوان، مقدمه، حداقل یک تیتر، متن و جمع‌بندی با کلمه کلیدی کانونی هماهنگ باشند، اما از تکرار افراطی جلوگیری شود.\n";
		$user .= "- yoast.focus_keyword، seo_title، meta_description، slug، related_keywords، synonyms، social_title، social_description و canonical_url را کامل و سازگار نگه دار.\n";
		$user .= "- نامک کوتاه، خوانا و معنادار باشد؛ عبارات مرتبط واقعی و غیرتکراری باشند.\n";
		$user .= "- FAQ، چکیده، Schema، ALT/پرامپت تصاویر، لینک‌سازی و جدول در صورت نیاز کامل شوند.\n";
		$user .= "- هدف امتیاز AI-SEO حداقل ۶۰ است، اما امتیاز باید با بهبود واقعی متن حاصل شود نه پرکردن صوری فیلدها.\n";
		$user .= "- درباره فرایند تولید، مدل‌ها یا هوش مصنوعی هیچ توضیحی داخل محتوا ننویس.\n";
		$user .= "- کلیدها و ساختار اصلی JSON را حفظ کن و هیچ متن یا بک‌تیک خارج از JSON نده.";

		$body_key = 'product' === $content_type ? 'long_description' : 'content_html';
		$words = self::word_count( $data[ $body_key ] ?? '' );
		$max_tokens = min( 16000, max( 4096, (int) ( $words * 3.0 ) + 2200 ) );
		return array(
			'system' => $system,
			'user'   => $user,
			'opts'   => array(
				'json'        => true,
				'temperature' => 0.32,
				'max_tokens'  => $max_tokens,
				'timeout'     => 220,
				'retries'     => 1,
				'task'        => 'hybrid',
			),
		);
	}

	/**
	 * پرامپت بازبینی تحلیل «آپدیت محتوا».
	 */
	public static function optimizer_prompt( $base_prompt, $analysis, $index = 1, $total = 1 ) {
		$system = $base_prompt['system'] ?? JMPAI_Prompt_Builder::base_system();
		$system .= "\nتو بازبین مستقل تحلیل بهینه‌سازی محتوا هستی و باید کمبودهای تحلیل قبلی را جبران کنی.";
		$current = wp_json_encode( $analysis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$user  = ( $base_prompt['user'] ?? '' ) . "\n\n";
		$user .= "تحلیل فعلی یک مدل دیگر:\n{$current}\n\n";
		$user .= "این مرحله بازبینی {$index} از {$total} است. تحلیل را اصلاح و کامل کن و فقط یک JSON کامل با همان کلیدهای خواسته‌شده برگردان.\n";
		$is_product = 'product' === sanitize_key( $base_prompt['target_type'] ?? '' );
		if ( $is_product ) {
			$user .= "این مورد قطعاً یک محصول ووکامرس است، نه مقاله و نه راهنمای عمومی. better_title باید عنوان همان محصول باشد و واژه‌هایی مثل «در این مقاله»، «راهنمای جامع محصولات» یا عنوان جمعی نسازد. better_topic باید نام/مدل همان محصول باشد. suggested_table فقط جدول مشخصات واقعی موجود در داده‌های محصول باشد و FAQ فقط درباره خرید، کاربرد، سازگاری، استفاده، نگهداری و محدودیت‌های همین محصول نوشته شود. هیچ قیمت، ویژگی، مدل یا مشخصه‌ای را اختراع نکن.\n";
		} else {
			$user .= "این مورد مقاله/برگه است؛ ساختار آموزشی و موضوعی آن را حفظ کن و آن را به صفحه محصول تبدیل نکن.\n";
		}
		$user .= "عنوان، موضوع، متا، چکیده، چیدمان، محتوای تکمیلی، FAQ، جدول، لینک‌های داخلی، عبارت‌های مرتبط و ALT تصاویر را واقعاً بررسی کن. موارد درست تحلیل فعلی را حفظ کن و فقط بخش‌های ناقص یا ضعیف را بهتر کن. متن پیشنهادی باید فارسی طبیعی، غیرتکراری، کاربردی و قابل اعمال باشد. هیچ کلید لازم را خالی نگذار مگر واقعاً موردی وجود نداشته باشد.";
		return array(
			'system' => $system,
			'user'   => $user,
			'opts'   => array(
				'json'        => true,
				'temperature' => 0.28,
				'max_tokens'  => 3400,
				'timeout'     => 220,
				'retries'     => 1,
				'task'        => 'hybrid_optimizer',
			),
		);
	}

	/**
	 * بازبینی سمت سرور برای صف و مسیرهای غیرتعاملی.
	 */
	public static function review_generation( $data, $cfg = array(), $initial_provider = '' ) {
		if ( ! self::enabled() || ! is_array( $data ) ) { return $data; }
		$type   = ( $cfg['content_type'] ?? ( $data['_type'] ?? 'article' ) ) === 'product' ? 'product' : 'article';
		$length = sanitize_text_field( $cfg['length'] ?? 'medium' );
		$providers = self::providers( $initial_provider ? array( $initial_provider ) : array() );
		if ( empty( $providers ) ) { return $data; }

		$client = new JMPAI_AI_Client();
		$current = $data;
		$used = array();
		$errors = array();
		$total = count( $providers );
		foreach ( $providers as $i => $provider ) {
			$prompt = self::generation_prompt( $current, $type, $length, $i + 1, $total );
			$opts = $prompt['opts'];
			$opts['only_provider'] = $provider;
			$res = $client->complete_provider( $provider, $prompt['system'], $prompt['user'], $opts );
			if ( empty( $res['success'] ) ) {
				$errors[] = strtoupper( $provider ) . ': ' . ( $res['error'] ?? 'خطای نامشخص' );
				continue;
			}
			$revised = JMPAI_AI_Client::extract_json( $res['content'] );
			if ( ! is_array( $revised ) ) {
				$errors[] = strtoupper( $provider ) . ': خروجی JSON قابل پردازش نبود.';
				continue;
			}
			$revised = JMPAI_Generator::normalize( $revised, $type, $current['title'] ?? '', $length );
			if ( ! self::valid_generation_revision( $current, $revised, $type ) ) {
				$errors[] = strtoupper( $provider ) . ': نسخه بازبینی‌شده ناقص یا بیش از حد کوتاه بود و نادیده گرفته شد.';
				continue;
			}
			$current = $revised;
			$used[] = $provider;
		}
		$current['_provider'] = sanitize_key( $initial_provider ?: ( $data['_provider'] ?? '' ) );
		$current['_hybrid_providers'] = array_values( array_unique( array_merge( (array) ( $data['_hybrid_providers'] ?? array() ), $used ) ) );
		if ( $errors ) { $current['_hybrid_errors'] = array_slice( $errors, -6 ); }
		return JMPAI_Generator::refresh_score( JMPAI_Generator::ensure_seo_quality( $current ) );
	}

	/**
	 * بازبینی سمت سرور تحلیل آپدیت محتوا.
	 */
	public static function review_optimizer( $analysis, $post_id, $target_type = 'post', $user_context = '', $initial_provider = '' ) {
		if ( ! self::enabled() || ! is_array( $analysis ) ) { return $analysis; }
		$base = JMPAI_Optimizer::analyze_prompt( $post_id, $target_type, $user_context );
		if ( is_wp_error( $base ) ) { return $analysis; }
		$providers = self::providers( $initial_provider ? array( $initial_provider ) : array() );
		if ( empty( $providers ) ) { return $analysis; }
		$client = new JMPAI_AI_Client();
		$current = $analysis;
		$used = array();
		$total = count( $providers );
		foreach ( $providers as $i => $provider ) {
			$prompt = self::optimizer_prompt( $base, $current, $i + 1, $total );
			$opts = $prompt['opts'];
			$opts['only_provider'] = $provider;
			$res = $client->complete_provider( $provider, $prompt['system'], $prompt['user'], $opts );
			if ( empty( $res['success'] ) ) { continue; }
			$revised = JMPAI_AI_Client::extract_json( $res['content'] );
			if ( ! is_array( $revised ) ) { continue; }
			$current = self::merge_optimizer_analysis( $current, $revised );
			$used[] = $provider;
		}
		$current['_hybrid_providers'] = $used;
		return $current;
	}

	public static function merge_optimizer_analysis( $base, $new ) {
		$base = is_array( $base ) ? $base : array();
		$new  = is_array( $new ) ? $new : array();
		$scalar = array( 'better_title', 'better_topic', 'better_meta', 'content_excerpt', 'layout_suggestions', 'add_content', 'suggested_table', 'image_recommendation', 'notes' );
		foreach ( $scalar as $key ) {
			if ( isset( $new[ $key ] ) && '' !== trim( (string) $new[ $key ] ) ) { $base[ $key ] = $new[ $key ]; }
		}
		foreach ( array( 'new_faq', 'internal_links', 'related_keywords', 'image_alts' ) as $key ) {
			if ( ! empty( $new[ $key ] ) && is_array( $new[ $key ] ) ) {
				$base[ $key ] = self::merge_unique_items( (array) ( $base[ $key ] ?? array() ), $new[ $key ], $key );
			}
		}
		if ( ! empty( $new['image_alt_summary'] ) && is_array( $new['image_alt_summary'] ) ) { $base['image_alt_summary'] = $new['image_alt_summary']; }
		return $base;
	}

	private static function merge_unique_items( $a, $b, $type ) {
		$out = array();
		$seen = array();
		foreach ( array_merge( $a, $b ) as $item ) {
			if ( 'related_keywords' === $type ) {
				$key = mb_strtolower( trim( wp_strip_all_tags( (string) $item ) ), 'UTF-8' );
			} elseif ( is_array( $item ) ) {
				$key = '';
				if ( 'new_faq' === $type ) { $key = mb_strtolower( trim( (string) ( $item['q'] ?? '' ) ), 'UTF-8' ); }
				elseif ( 'internal_links' === $type ) { $key = trim( (string) ( $item['url'] ?? $item['anchor'] ?? '' ) ); }
				elseif ( 'image_alts' === $type ) { $key = (string) ( $item['attachment_id'] ?? $item['src'] ?? '' ); }
			} else { $key = md5( serialize( $item ) ); }
			if ( '' === $key || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true;
			$out[] = $item;
		}
		$limits = array( 'new_faq' => 8, 'internal_links' => 8, 'related_keywords' => 12, 'image_alts' => 20 );
		return array_slice( $out, 0, $limits[ $type ] ?? 12 );
	}

	private static function valid_generation_revision( $before, $after, $type ) {
		$key = 'product' === $type ? 'long_description' : 'content_html';
		$before_words = self::word_count( $before[ $key ] ?? '' );
		$after_words  = self::word_count( $after[ $key ] ?? '' );
		if ( $after_words < 120 ) { return false; }
		if ( $before_words > 0 && $after_words < (int) floor( $before_words * 0.68 ) ) { return false; }
		return ! empty( $after['title'] ) && ! empty( $after[ $key ] );
	}

	private static function word_count( $html ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $html ) ) );
		return '' === $text ? 0 : count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
	}
}
