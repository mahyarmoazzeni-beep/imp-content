<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * هماهنگ‌کننده تولید محتوا.
 */
class JMPAI_Generator {

	/**
	 * تولید محتوای خام (بدون ذخیره) — برای پیش‌نمایش.
	 *
	 * @param array $cfg
	 * @return array|WP_Error
	 */
	public static function generate( $cfg ) {
		$type = ( $cfg['content_type'] ?? 'article' ) === 'product' ? 'product' : 'article';
		$unique = JMPAI_Site_Scanner::duplicate_blocker( $cfg['title'] ?? '' );
		if ( is_wp_error( $unique ) ) { return $unique; }
		$site_links = JMPAI_Site_Scanner::relevant_links( $cfg['title'] ?? '', 16 );
		$targeted = isset( $cfg['targeted'] ) && is_array( $cfg['targeted'] ) ? $cfg['targeted'] : array();
		list( $sys, $user ) = 'product' === $type
			? JMPAI_Prompt_Builder::product( $cfg, $site_links, $targeted )
			: JMPAI_Prompt_Builder::article( $cfg, $site_links, $targeted );
		list( $min_words, $max_words ) = JMPAI_Prompt_Builder::length_range( $cfg['length'] ?? 'medium' );
		$client = new JMPAI_AI_Client();
		$opts = array(
			'json' => true,
			'temperature' => 0.45,
			'max_tokens' => min( 16000, max( 4096, (int) ( $max_words * 3.2 ) + 1800 ) ),
			'timeout' => 300,
			'retries' => 0,
			'task' => 'generation',
			'direct_curl' => true,
		);
		if ( ! empty( $cfg['user_images'] ) ) { $opts['images'] = $cfg['user_images']; }
		$res = $client->complete( $sys, $user, $opts );
		if ( ! $res['success'] ) { return new WP_Error( 'jmpai_ai', $res['error'] ); }
		$generation_provider = sanitize_key( $res['provider'] ?? '' );
		$data = JMPAI_AI_Client::extract_json( $res['content'] );
		if ( ! $data ) { $data = JMPAI_AI_Client::fallback_content_data( $res['content'], $type, $cfg['title'] ?? '' ); }
		$data = self::normalize( $data, $type, $cfg['title'] ?? '', $cfg['length'] ?? 'medium' );

		// یک تلاش ترمیم خودکار برای خروجی ناقص، FAQ-محور یا کوتاه.
		if ( ! empty( $data['_needs_repair'] ) || ! empty( $data['_needs_seo_repair'] ) ) {
			$body = 'product' === $type ? ( $data['long_description'] ?? '' ) : ( $data['content_html'] ?? '' );
			$seo_issues = ! empty( $data['_score']['issues'] ) && is_array( $data['_score']['issues'] ) ? implode( ' | ', $data['_score']['issues'] ) : '';
			$repair_user = "خروجی قبلی ناقص، بدچینش یا از نظر سئو ضعیف بود. آن را از ابتدا بازنویسی کن و فقط JSON کامل بده. FAQ در ابتدای متن نباشد. بدنه باید بین {$min_words} و {$max_words} کلمه و دارای مقدمه، بخش‌های اصلی و جمع‌بندی باشد. عبارت کلیدی کانونی کوتاه و واقعی باشد و به شکل طبیعی در عنوان سئو، مقدمه، حداقل یک تیتر، متن، جمع‌بندی و متا بیاید. ۵ تا ۸ عبارت کلیدی مرتبط و ۲ تا ۵ مترادف بده. نامک کوتاه و خوانا باشد. چکیده، شبکه‌های اجتماعی، FAQ، لینک‌ها و پرامپت تصاویر هم کامل باشند.
عنوان: " . ( $data['title'] ?? $cfg['title'] ?? '' ) . "
مشکلات سئوی تشخیص‌داده‌شده: " . ( $seo_issues ?: 'خروجی نیازمند بهینه‌سازی کامل است.' ) . "
خروجی ناقص قبلی: " . mb_substr( wp_strip_all_tags( $body ), 0, 5000, 'UTF-8' );
			$repair = $client->complete( $sys, $repair_user . "
ساختار JSON را دقیقاً مطابق درخواست اولیه حفظ کن.", $opts );
			if ( $repair['success'] ) {
				$fixed = JMPAI_AI_Client::extract_json( $repair['content'] );
				if ( is_array( $fixed ) ) {
					$data = self::normalize( $fixed, $type, $cfg['title'] ?? '', $cfg['length'] ?? 'medium' );
					$generation_provider = sanitize_key( $repair['provider'] ?? $generation_provider );
				}
			}
		}
		$data['_provider'] = $generation_provider;
		if ( class_exists( 'JMPAI_Hybrid' ) && JMPAI_Hybrid::enabled() ) {
			$data = JMPAI_Hybrid::review_generation( $data, $cfg, $generation_provider );
		}
		return $data;
	}

	/**
	 * نرمال‌سازی خروجی AI تا حتی اگر بعضی فیلدها ناقص باشند، پیش‌نمایش/ذخیره خراب نشود.
	 */
	public static function normalize( $data, $type = 'article', $fallback_title = '', $length = 'medium' ) {
		if ( ! is_array( $data ) ) { $data = array(); }
		$data['_type'] = 'product' === $type ? 'product' : 'article';
		$data['title'] = trim( wp_strip_all_tags( $data['title'] ?? $fallback_title ?: __( 'محتوای تولیدشده', 'jmp-ai' ) ) );
		$data['faq'] = isset( $data['faq'] ) && is_array( $data['faq'] ) ? array_values( $data['faq'] ) : array();
		$data['image_prompts'] = isset( $data['image_prompts'] ) && is_array( $data['image_prompts'] ) ? array_values( $data['image_prompts'] ) : array();
		$data['linking_plan'] = isset( $data['linking_plan'] ) && is_array( $data['linking_plan'] ) ? array_values( $data['linking_plan'] ) : array();
		$data['tags'] = isset( $data['tags'] ) && is_array( $data['tags'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $data['tags'] ) ) ) : array();
		$data['schema'] = isset( $data['schema'] ) && is_array( $data['schema'] ) ? $data['schema'] : array();
		// فیلدهای سفارشی JetEngine پیشنهادشده توسط AI (بدون تغییر تا مرحله تأیید کاربر).
		$data['jet_fields'] = isset( $data['jet_fields'] ) && is_array( $data['jet_fields'] ) ? $data['jet_fields'] : array();

		if ( 'product' === $data['_type'] ) {
			$data['price'] = isset( $data['price'] ) ? sanitize_text_field( $data['price'] ) : '';
			$data['short_description'] = wp_kses_post( $data['short_description'] ?? '' );
			$data['long_description'] = self::clean_html( $data['long_description'] ?? ( $data['content_html'] ?? '' ) );
			$data['long_description'] = self::move_leading_faq_to_end( $data['long_description'] );
			$data['attributes'] = isset( $data['attributes'] ) && is_array( $data['attributes'] ) ? $data['attributes'] : array();
			$body_html = $data['long_description'];
		} else {
			$data['content_html'] = self::clean_html( $data['content_html'] ?? ( $data['long_description'] ?? '' ) );
			$data['content_html'] = self::move_leading_faq_to_end( $data['content_html'] );
			$data['howto'] = isset( $data['howto'] ) && is_array( $data['howto'] ) ? $data['howto'] : array();
			$body_html = $data['content_html'];
		}
		if ( '' === trim( wp_strip_all_tags( $body_html ) ) ) {
			$body_html = '<p>' . esc_html( $data['title'] ) . '</p>';
			if ( 'product' === $data['_type'] ) { $data['long_description'] = $body_html; } else { $data['content_html'] = $body_html; }
		}

		$data['excerpt'] = self::excerpt_text( $data['excerpt'] ?? '', $body_html, $data['title'] );
		$data['yoast'] = isset( $data['yoast'] ) && is_array( $data['yoast'] ) ? $data['yoast'] : array();
		$data = self::ensure_seo_quality( $data, $body_html );
		$body_html = 'product' === $data['_type'] ? ( $data['long_description'] ?? '' ) : ( $data['content_html'] ?? '' );
		list( $min_words, $max_words ) = JMPAI_Prompt_Builder::length_range( $length );
		$data['_word_count'] = self::word_count( $body_html );
		$data['_length_min'] = $min_words;
		$data['_length_max'] = $max_words;
		$data['_needs_repair'] = $data['_word_count'] < (int) floor( $min_words * 0.72 ) || self::starts_with_faq( $body_html );
		$data = self::refresh_score( $data );
		return $data;
	}


	private static function clean_html( $html ) {
		$html = (string) $html;
		$html = preg_replace( '/^\s*```(?:html)?\s*/iu', '', $html );
		$html = preg_replace( '/\s*```\s*$/u', '', $html );
		$html = preg_replace( '#<(script|style|iframe)[^>]*>.*?</\\1>#is', '', $html );
		return trim( wp_kses_post( $html ) );
	}

	private static function word_count( $html ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) );
		if ( '' === $text ) { return 0; }
		return count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
	}

	private static function starts_with_faq( $html ) {
		$text = mb_substr( trim( wp_strip_all_tags( $html ) ), 0, 180, 'UTF-8' );
		return (bool) preg_match( '/^(پرسش(?:‌| )?های متداول|سوالات متداول|FAQ)/iu', $text );
	}

	private static function move_leading_faq_to_end( $html ) {
		if ( ! self::starts_with_faq( $html ) ) { return $html; }
		if ( preg_match( '#^\s*(<h[2-3][^>]*>\s*(?:پرسش(?:‌| )?های متداول|سوالات متداول|FAQ).*?</h[2-3]>.*?)(?=<h2[^>]*>(?!\s*(?:پرسش|سوالات|FAQ)))#isu', $html, $m ) ) {
			$faq = $m[1];
			$rest = trim( substr( $html, strlen( $m[0] ) ) );
			return $rest . "\n\n" . $faq;
		}
		return $html;
	}

	private static function excerpt_text( $excerpt, $html, $title ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $excerpt ) ) );
		if ( ! $text ) { $text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) ); }
		if ( mb_strlen( $text, 'UTF-8' ) > 180 ) { $text = mb_substr( $text, 0, 177, 'UTF-8' ); $text = preg_replace( '/\s+\S*$/u', '', $text ) . '...'; }
		if ( mb_strlen( $text, 'UTF-8' ) < 80 ) { $text = trim( $title . '؛ ' . $text ); }
		return sanitize_text_field( $text );
	}

	private static function meta_text( $meta, $html, $focus, $title ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $meta ) ) );
		if ( ! $text ) { $text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) ); }
		if ( $focus && false === mb_stripos( $text, $focus, 0, 'UTF-8' ) ) { $text = $focus . '؛ ' . $text; }
		if ( mb_strlen( $text, 'UTF-8' ) < 120 ) { $text .= '؛ جزئیات، نکات کاربردی و راهنمای کامل را در این صفحه بخوانید.'; }
		if ( mb_strlen( $text, 'UTF-8' ) > 155 ) { $text = mb_substr( $text, 0, 152, 'UTF-8' ); $text = preg_replace( '/\s+\S*$/u', '', $text ) . '...'; }
		return sanitize_text_field( $text ?: $title );
	}

	private static function clean_slug( $slug, $title, $focus = '' ) {
		$slug = rawurldecode( trim( (string) $slug ) );
		$slug = strtr( $slug, array( 'ي' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه', '‌' => '-' ) );
		$slug = mb_strtolower( $slug, 'UTF-8' );
		$slug = preg_replace( '/[^\p{L}\p{N}]+/u', '-', $slug );
		$slug = trim( preg_replace( '/-+/u', '-', $slug ), '-' );

		$parts = array_values( array_filter( explode( '-', $slug ) ) );
		$looks_good = $slug && count( $parts ) >= 2 && count( $parts ) <= 7 && mb_strlen( $slug, 'UTF-8' ) <= 80;
		if ( $looks_good && preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
			$letters = preg_replace( '/[^a-z]/', '', $slug );
			$vowels  = preg_replace( '/[^aeiou]/', '', $letters );
			if ( strlen( $letters ) >= 8 && ( strlen( $vowels ) / max( 1, strlen( $letters ) ) ) < 0.18 ) {
				$looks_good = false;
			}
		}
		if ( $looks_good ) {
			return sanitize_text_field( $slug );
		}

		$source = trim( $focus ?: $title );
		$source = rawurldecode( wp_strip_all_tags( $source ) );
		$source = strtr( $source, array( 'ي' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه', '‌' => ' ' ) );
		$source = preg_split( '/[:|؛،,\-–—]/u', $source )[0] ?? $source;
		$source = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $source );
		$words = preg_split( '/\s+/u', trim( $source ), -1, PREG_SPLIT_NO_EMPTY );
		$stop = array( 'در', 'از', 'به', 'برای', 'با', 'و', 'یا', 'که', 'یک', 'این', 'آن', 'های', 'را', 'روی', 'تا', 'چیست', 'چگونه' );
		$clean = array();
		foreach ( $words as $word ) {
			$word = trim( $word );
			if ( ! $word || in_array( $word, $stop, true ) ) { continue; }
			$clean[] = $word;
			if ( count( $clean ) >= 6 ) { break; }
		}
		if ( count( $clean ) < 2 ) {
			$clean = array_slice( $words, 0, 6 );
		}
		$slug = trim( preg_replace( '/-+/u', '-', implode( '-', $clean ) ), '-' );
		return sanitize_text_field( $slug ?: 'content-' . wp_generate_password( 6, false, false ) );
	}

	/**
	 * تکمیل قطعی داده‌های Yoast Premium و اصلاح محلی مشکلات رایج خروجی AI.
	 */
	public static function ensure_seo_quality( $data, $html = '' ) {
		if ( ! is_array( $data ) ) { $data = array(); }
		if ( empty( $data['yoast'] ) || ! is_array( $data['yoast'] ) ) { $data['yoast'] = array(); }
		$type = ( $data['_type'] ?? 'article' ) === 'product' ? 'product' : 'article';
		$key  = 'product' === $type ? 'long_description' : 'content_html';
		if ( '' === trim( (string) $html ) ) { $html = (string) ( $data[ $key ] ?? '' ); }
		$title = trim( wp_strip_all_tags( $data['title'] ?? '' ) );
		$yoast = $data['yoast'];

		$focus = self::derive_focus_keyword( $yoast['focus_keyword'] ?? '', $title );
		$yoast['focus_keyword'] = $focus;
		$related = self::normalize_keyword_list( $yoast['related_keywords'] ?? array(), $focus, 8 );
		$related = self::fill_related_keywords( $related, $focus, $title, $data['tags'] ?? array() );
		$yoast['related_keywords'] = array_slice( $related, 0, 8 );
		$synonyms = self::normalize_keyword_list( $yoast['synonyms'] ?? array(), '', 6 );
		$yoast['synonyms'] = self::fill_synonyms( $synonyms, $focus, $title );
		$yoast['seo_title'] = self::normalize_seo_title( $yoast['seo_title'] ?? '', $title, $focus );
		$yoast['meta_description'] = self::meta_text( $yoast['meta_description'] ?? '', $html, $focus, $title );
		$yoast['slug'] = self::clean_slug( $yoast['slug'] ?? '', $title, $focus );
		$yoast['social_title'] = self::normalize_seo_title( $yoast['social_title'] ?? $yoast['seo_title'], $title, $focus );
		$yoast['social_description'] = self::meta_text( $yoast['social_description'] ?? $yoast['meta_description'], $html, $focus, $title );
		$yoast['canonical_url'] = esc_url_raw( $yoast['canonical_url'] ?? '' );

		if ( 'article' === $type ) {
			$html = self::ensure_focus_keyword_usage( $html, $focus );
		}
		$data[ $key ] = $html;
		$data['excerpt'] = self::excerpt_text( $data['excerpt'] ?? '', $html, $title );
		$data['yoast'] = $yoast;
		if ( empty( $data['schema'] ) || ! is_array( $data['schema'] ) ) { $data['schema'] = array(); }
		$data['schema']['type'] = $data['schema']['type'] ?? ( 'product' === $type ? 'Product' : 'Article' );
		$data['schema']['headline'] = $data['schema']['headline'] ?? $title;
		return $data;
	}

	/** ثبت دوباره امتیاز، علت‌ها و پرچم ترمیم سئو. */
	public static function refresh_score( $data ) {
		$data['_score'] = JMPAI_Scorer::score( $data );
		$data['_seo_issues'] = $data['_score']['issues'] ?? array();
		$data['_needs_seo_repair'] = (int) ( ( $data['_score']['total'] ?? 0 ) < 60 );
		return $data;
	}

	private static function derive_focus_keyword( $candidate, $title ) {
		$candidate = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $candidate ) ) );
		$candidate = preg_replace( '/^[\s،,؛;:.!\-]+|[\s،,؛;:.!\-]+$/u', '', $candidate );
		$words = preg_split( '/\s+/u', $candidate, -1, PREG_SPLIT_NO_EMPTY );
		if ( $candidate && count( $words ) >= 2 && count( $words ) <= 7 && mb_strlen( $candidate, 'UTF-8' ) <= 75 ) {
			return sanitize_text_field( $candidate );
		}
		$base = preg_split( '/[:|؛\-–—]/u', (string) $title )[0] ?? $title;
		$base = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $base ) ) );
		$words = preg_split( '/\s+/u', $base, -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $words ) > 7 ) { $words = array_slice( $words, 0, 6 ); }
		$base = implode( ' ', $words );
		return sanitize_text_field( $base ?: $title );
	}

	private static function normalize_keyword_list( $value, $exclude = '', $limit = 8 ) {
		if ( is_string( $value ) ) { $value = preg_split( '/[\r\n،,]+/u', $value ); }
		if ( ! is_array( $value ) ) { $value = array(); }
		$exclude_key = self::keyword_key( $exclude );
		$out = array();
		$seen = array();
		foreach ( $value as $item ) {
			$item = trim( wp_strip_all_tags( is_scalar( $item ) ? (string) $item : '' ) );
			$item = preg_replace( '/^[\s،,؛;:.!\-]+|[\s،,؛;:.!\-]+$/u', '', $item );
			$key = self::keyword_key( $item );
			if ( ! $item || ! $key || $key === $exclude_key || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true;
			$out[] = sanitize_text_field( $item );
			if ( count( $out ) >= $limit ) { break; }
		}
		return $out;
	}

	private static function fill_related_keywords( $related, $focus, $title, $tags ) {
		$candidates = array();
		if ( is_array( $tags ) ) { $candidates = array_merge( $candidates, $tags ); }
		$parts = preg_split( '/[:|؛]/u', (string) $title, -1, PREG_SPLIT_NO_EMPTY );
		$candidates = array_merge( $candidates, $parts );
		if ( $focus ) {
			$candidates[] = 'آموزش ' . $focus;
			$candidates[] = 'راهنمای ' . $focus;
			$candidates[] = 'روش‌های ' . $focus;
			$candidates[] = 'نکات ' . $focus;
			$candidates[] = $focus . ' چیست';
			$candidates[] = 'بهترین روش ' . $focus;
		}
		$merged = array_merge( $related, $candidates );
		return self::normalize_keyword_list( $merged, $focus, 8 );
	}

	private static function fill_synonyms( $synonyms, $focus, $title ) {
		$candidates = $synonyms;
		$plain = str_replace( '‌', ' ', $focus );
		if ( $plain && self::keyword_key( $plain ) !== self::keyword_key( $focus ) ) { $candidates[] = $plain; }
		$base = preg_split( '/[:|؛\-–—]/u', (string) $title )[0] ?? $title;
		if ( self::keyword_key( $base ) !== self::keyword_key( $focus ) ) { $candidates[] = trim( $base ); }
		if ( $focus ) {
			$candidates[] = 'روش ' . $focus;
			$candidates[] = 'اصول ' . $focus;
		}
		return array_slice( self::normalize_keyword_list( $candidates, $focus, 6 ), 0, 6 );
	}

	private static function normalize_seo_title( $seo_title, $title, $focus ) {
		$out = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $seo_title ) ) );
		if ( ! $out ) { $out = $title; }
		if ( $focus && ! self::contains_keyword( $out, $focus ) ) { $out = $focus . ' | ' . $out; }
		if ( mb_strlen( $out, 'UTF-8' ) < 30 ) { $out .= ' | راهنمای کامل و کاربردی'; }
		if ( mb_strlen( $out, 'UTF-8' ) > 65 ) {
			$out = mb_substr( $out, 0, 65, 'UTF-8' );
			$out = preg_replace( '/\s+\S*$/u', '', $out );
		}
		return sanitize_text_field( preg_replace( '/^[\s|؛،,\-]+|[\s|؛،,\-]+$/u', '', $out ) );
	}

	private static function ensure_focus_keyword_usage( $html, $focus ) {
		if ( ! $focus || ! trim( wp_strip_all_tags( $html ) ) ) { return $html; }
		$text = wp_strip_all_tags( $html );
		$intro = mb_substr( $text, 0, 900, 'UTF-8' );
		if ( ! self::contains_keyword( $intro, $focus ) ) {
			$sentence = '<p>در این راهنما، <strong>' . esc_html( $focus ) . '</strong> را از جنبه‌های کاربردی بررسی می‌کنیم تا نکات اصلی روشن و قابل اجرا باشد.</p>';
			if ( preg_match( '#</p>#i', $html ) ) { $html = preg_replace( '#</p>#i', '</p>' . $sentence, $html, 1 ); }
			else { $html = $sentence . $html; }
		}
		if ( self::keyword_occurrences( wp_strip_all_tags( $html ), $focus ) < 2 ) {
			$sentence = '<p>در نهایت، اجرای درست ' . esc_html( $focus ) . ' زمانی نتیجه بهتری می‌دهد که نکات گفته‌شده متناسب با شرایط واقعی و به‌صورت مرحله‌ای اجرا شوند.</p>';
			$html = self::insert_before_conclusion( $html, $sentence );
		}
		return $html;
	}

	private static function contains_keyword( $text, $focus ) {
		return false !== mb_stripos( self::keyword_key( $text ), self::keyword_key( $focus ), 0, 'UTF-8' );
	}

	private static function keyword_occurrences( $text, $focus ) {
		$key = self::keyword_key( $focus );
		return $key ? mb_substr_count( self::keyword_key( $text ), $key, 'UTF-8' ) : 0;
	}

	private static function keyword_key( $text ) {
		$text = strtr( wp_strip_all_tags( (string) $text ), array( 'ي' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه', '‌' => ' ' ) );
		$text = mb_strtolower( $text, 'UTF-8' );
		return trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text ) );
	}


	/**
	 * ساخت FAQ پشتیبان وقتی هوش مصنوعی FAQ را خالی برمی‌گرداند.
	 *
	 * @param array  $data
	 * @param string $user_faqs
	 * @return array
	 */
	public static function ensure_faq( $data, $user_faqs = '' ) {
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( ! isset( $data['faq'] ) || ! is_array( $data['faq'] ) ) {
			$data['faq'] = array();
		}
		$title = wp_strip_all_tags( $data['title'] ?? __( 'این موضوع', 'jmp-ai' ) );
		$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $user_faqs ) ) );
		foreach ( $lines as $q ) {
			$data['faq'][] = array(
				'q' => wp_strip_all_tags( $q ),
				'a' => 'پاسخ این پرسش باید بر اساس محتوای همین مقاله بررسی شود. پیشنهاد می‌شود هنگام ویرایش نهایی، جزئیات اختصاصی کسب‌وکار یا محصول به آن اضافه شود.',
			);
		}
		if ( count( $data['faq'] ) < 4 ) {
			$defaults = array(
				array( 'q' => $title . ' برای چه کسانی مناسب است؟', 'a' => 'این محتوا برای کاربرانی مناسب است که می‌خواهند با دید کامل‌تر، مزایا، کاربردها و نکات مهم این موضوع را بررسی کنند.' ),
				array( 'q' => 'مهم‌ترین نکته در انتخاب یا استفاده از ' . $title . ' چیست؟', 'a' => 'مهم‌ترین نکته این است که نیاز واقعی، بودجه، کیفیت، تجربه کاربران و شرایط استفاده را هم‌زمان بررسی کنید.' ),
				array( 'q' => 'آیا ' . $title . ' ارزش بررسی بیشتر دارد؟', 'a' => 'بله، اگر این موضوع با نیاز شما مرتبط باشد، مقایسه دقیق ویژگی‌ها و مطالعه بخش‌های راهنما می‌تواند تصمیم‌گیری را ساده‌تر کند.' ),
				array( 'q' => 'چطور بهترین نتیجه را از ' . $title . ' بگیریم؟', 'a' => 'برای بهترین نتیجه، ابتدا نیاز خود را مشخص کنید، سپس گزینه‌های مرتبط را مقایسه کنید و در نهایت براساس کیفیت، کاربرد و پشتیبانی تصمیم بگیرید.' ),
			);
			foreach ( $defaults as $f ) {
				if ( count( $data['faq'] ) >= 4 ) {
					break;
				}
				$data['faq'][] = $f;
			}
		}
		return $data;
	}

	/**
	 * افزودن FAQ به انتهای محتوای HTML اگر داخل متن نیست.
	 *
	 * @param string $html
	 * @param array  $faq
	 * @return string
	 */
	public static function append_faq_html( $html, $faq ) {
		if ( empty( $faq ) || ! is_array( $faq ) ) {
			return $html;
		}
		if ( false !== stripos( $html, 'پرسش‌های متداول' ) || false !== stripos( $html, '<h2>FAQ' ) || false !== stripos( $html, '<h2>faq' ) ) {
			return $html;
		}
		$box = "\n\n<h2>پرسش‌های متداول</h2>";
		foreach ( array_slice( $faq, 0, 8 ) as $f ) {
			$q = esc_html( wp_strip_all_tags( $f['q'] ?? '' ) );
			$a = esc_html( wp_strip_all_tags( $f['a'] ?? '' ) );
			if ( ! $q || ! $a ) {
				continue;
			}
			$box .= '<h3>' . $q . '</h3><p>' . $a . '</p>';
		}
		return $html . $box;
	}

	/**
	 * ساخت پرامپت تصویر پشتیبان اگر AI آرایه image_prompts را خالی داد.
	 *
	 * @param array $data
	 * @param int   $count
	 * @return array
	 */
	public static function ensure_image_prompts( $data, $count = 2 ) {
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( ! isset( $data['image_prompts'] ) || ! is_array( $data['image_prompts'] ) ) {
			$data['image_prompts'] = array();
		}
		$original_count = count( $data['image_prompts'] );
		$count = max( 2, min( 8, (int) $count ) );
		$title = wp_strip_all_tags( $data['title'] ?? 'Persian SEO content' );
		$type  = $data['_type'] ?? 'article';
		$body  = wp_strip_all_tags( (string) ( $data['content_html'] ?? $data['long_description'] ?? '' ) );
		$hint  = mb_substr( $body, 0, 220, 'UTF-8' );
		for ( $i = count( $data['image_prompts'] ); $i < $count; $i++ ) {
			if ( 'product' === $type ) {
				$prompt = ( 0 === $i ? 'Premium hero product photography' : 'Professional product lifestyle/supporting photography' ) . ' for "' . $title . '", based on this Persian WooCommerce product page context: ' . $hint . ', realistic product shot, accurate materials, clean commercial background, soft studio lighting, detailed composition, no text, no watermark, 16:9 aspect ratio';
				$alt = ( 0 === $i ? 'تصویر شاخص محصول ' : 'تصویر تکمیلی محصول ' ) . $title;
			} else {
				$prompt = ( 0 === $i ? 'Realistic hero editorial image' : 'Detailed supporting editorial image' ) . ' for "' . $title . '", based on this Persian SEO article context: ' . $hint . ', natural light, clean composition, realistic photography, no text, no watermark, 16:9 aspect ratio';
				$alt = ( 0 === $i ? 'تصویر شاخص مقاله ' : 'تصویر تکمیلی مقاله ' ) . $title;
			}
			$data['image_prompts'][] = array(
				'prompt'   => $prompt,
				'alt'      => $alt,
				'position' => max( 1, $i + 1 ),
			);
		}
		if ( 0 === $original_count && ! empty( $data['image_prompts'] ) ) { $data['_fallback_image_prompts'] = 1; }
		return $data;
	}

	/**
	 * اطمینان از درج لینک‌های هدفمند انتخاب‌شده توسط کاربر.
	 * اگر AI لینکی را جا انداخت، یک بخش مرتبط و تمیز به انتهای محتوا اضافه می‌شود.
	 *
	 * @param string $html
	 * @param array  $targeted
	 * @return string
	 */
	public static function enforce_targeted_links( $html, $targeted, $linking_plan = array(), $topic = '' ) {
		if ( empty( $targeted ) || ! is_array( $targeted ) ) {
			return $html;
		}

		$plan_by_url = array();
		if ( is_array( $linking_plan ) ) {
			foreach ( $linking_plan as $p ) {
				if ( ! is_array( $p ) || empty( $p['url'] ) ) { continue; }
				$plan_by_url[ trim( (string) $p['url'] ) ] = $p;
			}
		}

		$topic = wp_strip_all_tags( $topic ?: __( 'این موضوع', 'jmp-ai' ) );

		foreach ( $targeted as $t ) {
			$url_raw = isset( $t['url'] ) ? trim( (string) $t['url'] ) : '';
			if ( ! $url_raw ) { continue; }
			// اگر لینک از قبل در متن هست، رد شو.
			if ( false !== strpos( $html, $url_raw ) ) { continue; }

			$title  = wp_strip_all_tags( $t['title'] ?? '' );
			$plan   = $plan_by_url[ $url_raw ] ?? array();
			$anchor = wp_strip_all_tags( $plan['anchor_text'] ?? '' );
			if ( ! $anchor ) { $anchor = $title ?: __( 'این مطلب مرتبط', 'jmp-ai' ); }
			$excerpt = wp_strip_all_tags( $t['excerpt'] ?? '' );
			$reason  = wp_strip_all_tags( $plan['reason'] ?? '' );
			$desc    = $reason ?: ( $excerpt ?: sprintf( 'این منبع با موضوع %s ارتباط معنایی دارد.', $topic ) );

			$html = self::insert_contextual_link( $html, $url_raw, $anchor, $desc, $topic );
		}

		return $html;
	}

	/**
	 * درج یک لینک به‌صورت درون‌متنی و طبیعی:
	 * ۱) اگر انکرتکست (یا بخشی از آن) در یک پاراگراف موجود یافت شد، همان‌جا لینک می‌شود.
	 * ۲) در غیر این صورت، یک جمله طبیعی مرتبط به یک پاراگراف موجود مناسب افزوده می‌شود.
	 * ۳) اگر هیچ پاراگراف مناسبی نبود، جمله قبل از نتیجه‌گیری درج می‌شود.
	 */
	public static function insert_contextual_link( $html, $url_raw, $anchor, $desc = '', $topic = '' ) {
		$url = esc_url( $url_raw );
		if ( ! $url || ! $anchor ) { return $html; }

		$parts = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$in_a = false; $in_heading = false;

		// تلاش ۱: تطبیق دقیق انکرتکست در یک پاراگراف واقعی.
		foreach ( $parts as $index => $part ) {
			if ( '' === $part ) { continue; }
			if ( isset( $part[0] ) && '<' === $part[0] ) {
				$lc = strtolower( $part );
				if ( 0 === strpos( $lc, '<a' ) ) { $in_a = true; }
				elseif ( 0 === strpos( $lc, '</a' ) ) { $in_a = false; }
				elseif ( preg_match( '/^<h[1-6]/i', $lc ) ) { $in_heading = true; }
				elseif ( preg_match( '#^</h[1-6]#i', $lc ) ) { $in_heading = false; }
				continue;
			}
			if ( $in_a || $in_heading || mb_strlen( trim( $part ), 'UTF-8' ) < 45 ) { continue; }
			if ( false !== mb_stripos( $part, $anchor, 0, 'UTF-8' ) ) {
				$parts[ $index ] = preg_replace( '/' . preg_quote( $anchor, '/' ) . '/u', '<a href="' . $url . '">' . esc_html( $anchor ) . '</a>', $part, 1 );
				return implode( '', $parts );
			}
		}

		// تلاش ۲: افزودن یک جمله طبیعی به انتهای یک پاراگراف مرتبط (طولانی‌ترین پاراگراف که کلمه‌ای از موضوع/انکر دارد).
		$sentence = ' برای اطلاعات بیشتر در همین زمینه، <a href="' . $url . '">' . esc_html( $anchor ) . '</a>' . ( $desc ? ' ' . esc_html( rtrim( $desc, '.۔' ) ) . '.' : ' را ببینید.' );
		$keywords = array_filter( preg_split( '/\s+/u', $topic . ' ' . $anchor ) );
		$best_idx = -1; $best_len = 0; $close_p = false;
		foreach ( $parts as $index => $part ) {
			if ( '' === $part ) { continue; }
			if ( isset( $part[0] ) && '<' === $part[0] ) {
				$lc = strtolower( $part );
				if ( preg_match( '#^</p#i', $lc ) ) { $close_p = $index; }
				continue;
			}
			$len = mb_strlen( trim( $part ), 'UTF-8' );
			if ( $len < 60 ) { continue; }
			$score = 0;
			foreach ( $keywords as $kw ) {
				if ( mb_strlen( $kw, 'UTF-8' ) >= 3 && false !== mb_stripos( $part, $kw, 0, 'UTF-8' ) ) { $score++; }
			}
			// پاراگراف مرتبط و به‌قدر کافی طولانی را انتخاب کن.
			if ( $score > 0 && $len > $best_len ) { $best_len = $len; $best_idx = $index; }
		}
		if ( $best_idx >= 0 ) {
			// جمله را به انتهای متن همان پاراگراف اضافه کن (قبل از تگ بسته‌شدن بعدی).
			$parts[ $best_idx ] = rtrim( $parts[ $best_idx ] ) . $sentence;
			return implode( '', $parts );
		}

		// تلاش ۳: پاراگراف مستقل قبل از نتیجه‌گیری.
		$fallback = '<p>در همین زمینه، <a href="' . $url . '">' . esc_html( $anchor ) . '</a>' . ( $desc ? ' ' . esc_html( rtrim( $desc, '.۔' ) ) . '.' : ' می‌تواند مفید باشد.' ) . '</p>';
		return self::insert_before_conclusion( $html, $fallback );
	}

	/**
	 * درج HTML قبل از نتیجه‌گیری در صورت امکان؛ در غیر این صورت انتهای محتوا.
	 */
	public static function insert_before_conclusion( $html, $insert ) {
		if ( ! $insert ) { return $html; }
		$patterns = array(
			'/(<h2[^>]*>\s*(?:نتیجه\s*گیری|جمع\s*بندی|سخن\s*پایانی)[^<]*<\/h2>)/iu',
			'/(<h3[^>]*>\s*(?:نتیجه\s*گیری|جمع\s*بندی|سخن\s*پایانی)[^<]*<\/h3>)/iu',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $html ) ) {
				return preg_replace( $pattern, $insert . '$1', $html, 1 );
			}
		}
		return $html . $insert;
	}


	/**
	 * اجبار اجرای linking_plan هوش مصنوعی: اگر AI فقط برنامه لینک‌دهی را داد ولی لینک HTML در متن ذخیره نشد، افزونه خودش درج می‌کند.
	 */
	public static function enforce_linking_plan( $html, $plan, $topic = '' ) {
		if ( empty( $plan ) || ! is_array( $plan ) ) { return $html; }
		$items = array();
		foreach ( $plan as $p ) {
			if ( ! is_array( $p ) || empty( $p['url'] ) ) { continue; }
			$url = trim( (string) $p['url'] );
			if ( ! $url || false !== strpos( $html, $url ) ) { continue; }
			$anchor = wp_strip_all_tags( $p['anchor_text'] ?? '' );
			$reason = wp_strip_all_tags( $p['reason'] ?? '' );
			if ( ! $anchor ) { $anchor = wp_parse_url( $url, PHP_URL_HOST ) ?: __( 'لینک مرتبط', 'jmp-ai' ); }
			$items[] = array( 'url' => $url, 'anchor' => $anchor, 'reason' => $reason );
		}
		if ( empty( $items ) ) { return $html; }
		$topic = wp_strip_all_tags( $topic ?: __( 'این موضوع', 'jmp-ai' ) );
		$box = "\n\n<h2>مسیرهای پیشنهادی مرتبط</h2>";
		foreach ( array_slice( $items, 0, 6 ) as $it ) {
			$desc = $it['reason'] ?: sprintf( 'این صفحه با موضوع %s ارتباط مستقیم دارد و برای تکمیل مسیر مطالعه یا خرید کاربر مفید است.', $topic );
			$box .= '<p>برای بررسی دقیق‌تر، <a href="' . esc_url( $it['url'] ) . '">' . esc_html( $it['anchor'] ) . '</a> را هم ببینید. ' . esc_html( $desc ) . '</p>';
		}
		return self::insert_before_conclusion( $html, $box );
	}

	/**
	 * لینک‌دهی هوشمند پشتیبان بر اساس اسکن سایت: اگر AI لینک‌سازی نکرد، چند پاراگراف مرتبط اضافه می‌کند.
	 */
	public static function enforce_scanned_internal_links( $html, $topic, $exclude_urls = array(), $max = 3 ) {
		$existing_count = substr_count( $html, '<a ' );
		if ( $existing_count >= 2 ) { return $html; }
		$links = JMPAI_Site_Scanner::relevant_links( $topic, 12 );
		if ( empty( $links ) ) { return $html; }
		$exclude = array();
		foreach ( (array) $exclude_urls as $u ) { $exclude[ trim( (string) $u ) ] = true; }
		$box = "\n\n<h2>مطالعه پیشنهادی مرتبط</h2>";
		$added = 0;
		foreach ( $links as $l ) {
			$url = trim( (string) ( $l['url'] ?? '' ) );
			$title = wp_strip_all_tags( $l['title'] ?? '' );
			if ( ! $url || ! $title || isset( $exclude[ $url ] ) || false !== strpos( $html, $url ) ) { continue; }
			$anchor = $title;
			$box .= '<p>برای کامل‌تر شدن مسیر مطالعه درباره ' . esc_html( wp_strip_all_tags( $topic ) ) . '، صفحه <a href="' . esc_url( $url ) . '">' . esc_html( $anchor ) . '</a> می‌تواند به کاربر کمک کند تا موضوع را از زاویه‌ای مرتبط‌تر بررسی کند.</p>';
			$added++;
			if ( $added >= $max ) { break; }
		}
		if ( ! $added ) { return $html; }
		return self::insert_before_conclusion( $html, $box );
	}

	/**
	 * حذف فیگورهای درج‌شده توسط پیش‌نمایش تا هنگام ذخیره دوباره تکرار نشوند.
	 */
	public static function strip_preview_images( $html ) {
		$html = preg_replace_callback( '#<!--\s*wp:gallery\b[^>]*-->[\s\S]*?<!--\s*/wp:gallery\s*-->#i', function( $m ) { return false !== strpos( $m[0], 'jmpai-gallery' ) ? '' : $m[0]; }, (string) $html );
		return preg_replace( '#<figure[^>]*class=["\'][^"\']*jmpai-image[^"\']*["\'][^>]*>.*?</figure>#is', '', $html );
	}

	/**
	 * ذخیره قطعی HTML نهایی در post_content بدون از دست رفتن تگ‌های <a>.
	 * بعضی فیلترها/ذخیره‌سازها در بعضی هاست‌ها یا نقش‌های کاربری، HTML پیش‌نمایش را
	 * هنگام wp_insert_post/wp_update_post تغییر می‌دهند. این مرحله بعد از ساخت پست،
	 * همان HTML نهایی لینک‌دار را مستقیم در دیتابیس می‌نشاند و کش پست را پاک می‌کند.
	 */
	private static function force_store_post_content( $post_id, $html ) {
		global $wpdb;
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return false;
		}
		$html = (string) $html;
		$wpdb->update(
			$wpdb->posts,
			array( 'post_content' => $html ),
			array( 'ID' => $post_id ),
			array( '%s' ),
			array( '%d' )
		);
		clean_post_cache( $post_id );
		update_post_meta( $post_id, '_jmpai_final_content_hash', md5( $html ) );
		preg_match_all( '#<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>#i', $html, $m );
		$links = array();
		if ( ! empty( $m[1] ) ) {
			$links = array_values( array_unique( array_map( 'esc_url_raw', $m[1] ) ) );
		}
		update_post_meta( $post_id, '_jmpai_saved_links', $links );
		update_post_meta( $post_id, '_jmpai_saved_link_count', count( $links ) );
		return true;
	}

	/**
	 * هماهنگ‌سازی توضیحات متا قبل از ذخیره.
	 */
	private static function normalize_seo_fields( $data, $html ) {
		$data = self::ensure_seo_quality( $data, $html );
		return self::refresh_score( $data );
	}


	/**
	 * ذخیره متادیتای سئویی تصاویر انتخاب‌شده: ALT، عنوان، کپشن و توضیح.
	 */
	private static function apply_image_seo_meta( $images, $fallback_title = '' ) {
		if ( empty( $images ) || ! is_array( $images ) ) { return; }
		foreach ( $images as $idx => $img ) {
			$att_id = absint( $img['attachment_id'] ?? 0 );
			if ( ! $att_id || 'attachment' !== get_post_type( $att_id ) ) { continue; }
			$alt = sanitize_text_field( $img['alt'] ?? '' );
			if ( ! $alt ) {
				$alt = trim( ( 0 === (int) $idx ? 'تصویر شاخص ' : 'تصویر تکمیلی ' ) . wp_strip_all_tags( $fallback_title ) );
			}
			$title = sanitize_text_field( $img['title'] ?? $alt );
			$caption = sanitize_text_field( $img['caption'] ?? '' );
			$description = sanitize_textarea_field( $img['description'] ?? '' );
			if ( $alt ) { update_post_meta( $att_id, '_wp_attachment_image_alt', $alt ); }
			$update = array( 'ID' => $att_id );
			if ( $title ) { $update['post_title'] = $title; }
			if ( $caption ) { $update['post_excerpt'] = $caption; }
			if ( $description ) { $update['post_content'] = $description; }
			if ( count( $update ) > 1 ) { wp_update_post( wp_slash( $update ) ); }
		}
	}

	/**
	 * ذخیره/انتشار محتوای (احتمالاً ویرایش‌شده توسط کاربر).
	 *
	 * @param array  $data    داده نهایی.
	 * @param string $status  draft|publish|future.
	 * @param array  $images  تصاویر تولیدشده برای درج { url, alt, position }.
	 * @return array|WP_Error { post_id, edit_link, view_link }
	 */
	public static function save( $data, $status = 'draft', $images = array() ) {
		$type = $data['_type'] ?? 'article';
		$post_type_override = sanitize_key( $data['_post_type'] ?? '' );

		// منبع اصلی ذخیره باید همان HTML نهایی پیش‌نمایش باشد؛ چون کاربر ممکن است
		// لینک‌ها/متن را در پیش‌نمایش ببیند یا ویرایش کند. اگر این فیلد از Ajax آمد،
		// بر content_html/long_description اولویت دارد تا لینک‌ها بعد از انتشار حذف نشوند.
		$html = isset( $data['_final_content_html'] ) && trim( (string) $data['_final_content_html'] ) !== ''
			? (string) $data['_final_content_html']
			: ( $data['content_html'] ?? ( $data['long_description'] ?? '' ) );
		$html = self::strip_preview_images( $html );

		// درج هوشمند تصاویر.
		if ( ! empty( $images ) ) {
			$html = JMPAI_Image_Handler::insert_into_content( $html, $images, $type );
		}

		// درج FAQ در خود محتوای قابل نمایش، نه فقط اسکیما.
		$html = self::append_faq_html( $html, $data['faq'] ?? array() );

		// اجبار اجرای برنامه لینک‌دهی هوشمند AI و سپس لینک‌های هدفمند کاربر.
		$html = self::enforce_linking_plan( $html, $data['linking_plan'] ?? array(), $data['title'] ?? '' );

		// اجبار درج لینک‌های هدفمند انتخاب‌شده توسط کاربر، حتی اگر AI فراموش کرده باشد.
		if ( ! empty( $data['_targeted'] ) && is_array( $data['_targeted'] ) ) {
			$html = self::enforce_targeted_links( $html, $data['_targeted'], $data['linking_plan'] ?? array(), $data['title'] ?? '' );
		}

		// لینک‌دهی داخلی خودکار بر اساس عناوین موجود سایت.
		$topic = $data['title'] ?? '';
		if ( ! empty( $data['yoast']['focus_keyword'] ) ) {
			$topic .= ' ' . $data['yoast']['focus_keyword'];
		}
		$exclude_urls = array();
		if ( ! empty( $data['_targeted'] ) && is_array( $data['_targeted'] ) ) {
			foreach ( $data['_targeted'] as $t ) { if ( ! empty( $t['url'] ) ) { $exclude_urls[] = $t['url']; } }
		}
		// لینک‌دهی خودکار فقط اگر کاربر خاموشش نکرده باشد (پیش‌فرض روشن).
		$auto_link_on = ! isset( $data['_auto_link'] ) || ! empty( $data['_auto_link'] );
		if ( $auto_link_on ) {
			$html = self::enforce_scanned_internal_links( $html, $topic, $exclude_urls, 3 );
			$html = JMPAI_Site_Scanner::auto_link( $html, $topic, 6 );
		}

		// متاهای سئو باید بر اساس HTML نهایی لینک‌دار/تصویر‌دار ذخیره شوند.
		$data = self::normalize_seo_fields( $data, $html );

		if ( 'product' === $type && class_exists( 'WooCommerce' ) ) {
			$post_id = JMPAI_Woo::create_product( $data, $html, $status );
		} else {
			$post_arr = array(
				'post_title'   => wp_strip_all_tags( $data['title'] ?? '' ),
				'post_content' => wp_slash( $html ),
				'post_excerpt' => sanitize_text_field( $data['excerpt'] ?? '' ),
				'post_status'  => $status,
				'post_type'    => ( 'page' === $post_type_override ) ? 'page' : 'post',
				'post_name'    => self::clean_slug( $data['yoast']['slug'] ?? '', $data['title'] ?? '', $data['yoast']['focus_keyword'] ?? '' ),
			);
			if ( 'future' === $status && ! empty( $data['_scheduled_at'] ) ) {
				$post_arr['post_date'] = $data['_scheduled_at'];
				$post_arr['post_date_gmt'] = get_gmt_from_date( $data['_scheduled_at'] );
			}
			$post_id = wp_insert_post( $post_arr, true );
		}

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		if ( 'future' === $status && ! empty( $data['_scheduled_at'] ) ) {
			wp_update_post( array(
				'ID' => $post_id,
				'post_status' => 'future',
				'post_date' => $data['_scheduled_at'],
				'post_date_gmt' => get_gmt_from_date( $data['_scheduled_at'] ),
			) );
		}

		// اطمینان نهایی: همان HTML لینک‌دار و تصویر‌دار در post_content واقعی ذخیره شود.
		wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $html ) ) );
		self::force_store_post_content( $post_id, $html );

		// دسته‌بندی انتخاب‌شده/ایجادشده توسط کاربر قبل از انتشار.
		$taxonomy = ( 'product' === $type && taxonomy_exists( 'product_cat' ) ) ? 'product_cat' : 'category';
		$term_ids = array();
		if ( ! empty( $data['_selected_terms'] ) && is_array( $data['_selected_terms'] ) ) {
			$term_ids = array_values( array_filter( array_map( 'absint', $data['_selected_terms'] ) ) );
		}
		if ( ! empty( $data['_create_category'] ) ) {
			$new_name = sanitize_text_field( $data['_create_category'] );
			$term = term_exists( $new_name, $taxonomy );
			if ( ! $term ) { $term = wp_insert_term( $new_name, $taxonomy ); }
			if ( ! is_wp_error( $term ) ) { $term_ids[] = (int) ( is_array( $term ) ? $term['term_id'] : $term ); }
		}
		if ( empty( $term_ids ) && ! empty( $data['suggested_category'] ) ) {
			$term = term_exists( sanitize_text_field( $data['suggested_category'] ), $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) { $term_ids[] = (int) ( is_array( $term ) ? $term['term_id'] : $term ); }
		}
		if ( ! empty( $term_ids ) ) { wp_set_object_terms( $post_id, array_unique( $term_ids ), $taxonomy, false ); }
		if ( 'product' !== $type && ! empty( $data['tags'] ) && is_array( $data['tags'] ) && taxonomy_exists( 'post_tag' ) ) {
			wp_set_object_terms( $post_id, array_values( array_filter( array_map( 'sanitize_text_field', $data['tags'] ) ) ), 'post_tag', false );
		}

		// تصویر شاخص: تصویری که نقش featured دارد، وگرنه اولین تصویر.
		$featured_id = 0;
		$gallery_ids = array();
		if ( ! empty( $images ) && is_array( $images ) ) {
			usort( $images, function( $a, $b ) { return (int) ( $a['position'] ?? 99 ) - (int) ( $b['position'] ?? 99 ); } );
			// اول تصویر با نقش صریح featured.
			foreach ( $images as $img ) {
				if ( empty( $img['attachment_id'] ) ) { continue; }
				if ( isset( $img['role'] ) && 'featured' === $img['role'] ) {
					$featured_id = absint( $img['attachment_id'] );
					break;
				}
			}
			// اگر نقشی مشخص نشده بود، اولین تصویر.
			if ( ! $featured_id ) {
				foreach ( $images as $img ) {
					if ( ! empty( $img['attachment_id'] ) ) { $featured_id = absint( $img['attachment_id'] ); break; }
				}
			}
			// تصاویر گالری (به‌جز تصویر شاخص تا تکراری نشود).
			foreach ( $images as $img ) {
				if ( empty( $img['attachment_id'] ) ) { continue; }
				if ( ! isset( $img['role'] ) || 'gallery' !== $img['role'] ) { continue; }
				$aid = absint( $img['attachment_id'] );
				if ( $aid && $aid !== $featured_id ) { $gallery_ids[] = $aid; }
			}
			$gallery_ids = array_values( array_unique( $gallery_ids ) );
		}
		if ( $featured_id ) {
			set_post_thumbnail( $post_id, $featured_id );
		}

		// گالری محصول ووکامرس.
		if ( 'product' === $type && ! empty( $gallery_ids ) && class_exists( 'WooCommerce' ) ) {
			update_post_meta( $post_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
			// اطمینان از اتصال پیوست‌ها به محصول برای مدیریت بهتر رسانه.
			foreach ( $gallery_ids as $aid ) {
				$att = get_post( $aid );
				if ( $att && (int) $att->post_parent !== (int) $post_id ) {
					wp_update_post( array( 'ID' => $aid, 'post_parent' => $post_id ) );
				}
			}
			update_post_meta( $post_id, '_jmpai_gallery_count', count( $gallery_ids ) );
		}

		// ذخیره ALT/TITLE/CAPTION تصاویر انتخاب‌شده در Media Library.
		self::apply_image_seo_meta( $images, $data['title'] ?? '' );

		// یواست + اسکیما.
		JMPAI_Yoast::apply( $post_id, $data['yoast'] ?? array() );
		JMPAI_Schema::save( $post_id, $type, $data );

		// فیلدهای سفارشی JetEngine (مقادیر تأییدشده/ویرایش‌شده توسط کاربر).
		if ( class_exists( 'JMPAI_JetEngine' ) && JMPAI_JetEngine::is_active() ) {
			$jet_values = $data['_jet_values'] ?? ( $data['jet_fields'] ?? array() );
			if ( ! empty( $jet_values ) && is_array( $jet_values ) ) {
				$jet_pt = $data['_jet_post_type'] ?? '';
				if ( ! $jet_pt ) {
					$jet_pt = get_post_type( $post_id ) ?: ( 'product' === $type ? 'product' : 'post' );
				}
				$defs  = JMPAI_JetEngine::fields_for( $jet_pt );
				$count = JMPAI_JetEngine::save_values( $post_id, $jet_values, $defs );
				if ( $count ) {
					update_post_meta( $post_id, '_jmpai_jet_saved_count', $count );
				}
			}
		}

		// المنتور فقط در صورت درخواست صریح کاربر (تا قالب پیش‌فرض سایت با هدر/فوتر حفظ شود).
		if ( ! empty( $data['_use_elementor'] ) && JMPAI_Elementor::active() ) {
			JMPAI_Elementor::apply( $post_id, $html, array() );
		}

		// آخرین قفل ذخیره: بعد از همه عملیات جانبی، دوباره دقیقاً همان HTML نهایی
		// را در post_content می‌نشانیم. این برای سایت‌هایی که هوک‌های save_post یا
		// صفحه‌سازها محتوا را بازنویسی می‌کنند ضروری است.
		self::force_store_post_content( $post_id, $html );

		// تاریخچه.
		JMPAI_DB::add_history(
			array(
				'content_type' => $type,
				'title'        => $data['title'] ?? '',
				'payload'      => wp_json_encode( $data ),
				'generated'    => $html,
				'seo_score'    => $data['_score']['total'] ?? 0,
				'post_id'      => $post_id,
				'status'       => $status,
			)
		);

		$link_count = (int) get_post_meta( $post_id, '_jmpai_saved_link_count', true );
		return array(
			'post_id'    => $post_id,
			'edit_link'  => get_edit_post_link( $post_id, 'raw' ),
			'view_link'  => get_permalink( $post_id ),
			'link_count' => $link_count,
		);
	}
}
