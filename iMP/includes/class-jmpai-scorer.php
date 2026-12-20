<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * موتور امتیازدهی AI-SEO قبل از انتشار.
 */
class JMPAI_Scorer {

	/**
	 * امتیازدهی محتوای تولیدشده و ارائه علت‌های قابل‌فهم برای افت امتیاز.
	 *
	 * @param array $data { title, content_html, faq, yoast }
	 * @return array { total, breakdown[], issues[], minimum, passed }
	 */
	public static function score( $data ) {
		$html      = $data['content_html'] ?? ( $data['long_description'] ?? '' );
		$text      = wp_strip_all_tags( $html );
		$title     = trim( wp_strip_all_tags( $data['title'] ?? '' ) );
		$yoast     = isset( $data['yoast'] ) && is_array( $data['yoast'] ) ? $data['yoast'] : array();
		$seo_title = trim( wp_strip_all_tags( $yoast['seo_title'] ?? $title ) );
		$kw        = trim( wp_strip_all_tags( $yoast['focus_keyword'] ?? '' ) );
		$faq       = isset( $data['faq'] ) && is_array( $data['faq'] ) ? $data['faq'] : array();
		$related   = self::keyword_list( $yoast['related_keywords'] ?? array() );
		$synonyms  = self::keyword_list( $yoast['synonyms'] ?? array() );
		$issues    = array();
		$b         = array();

		// 1) عنوان سئو: طول مناسب و حضور عبارت کلیدی کانونی.
		$len_t    = mb_strlen( $seo_title, 'UTF-8' );
		$kw_in_t  = $kw && self::contains_phrase( $seo_title, $kw );
		$title_sc = 0;
		if ( $len_t >= 30 && $len_t <= 65 ) {
			$title_sc += 10;
		} elseif ( $seo_title ) {
			$title_sc += 5;
			$issues[] = 'طول عنوان سئو بهتر است حدود ۳۰ تا ۶۵ کاراکتر باشد.';
		} else {
			$issues[] = 'عنوان سئو تکمیل نشده است.';
		}
		if ( $kw_in_t ) {
			$title_sc += 5;
		} else {
			$issues[] = 'عبارت کلیدی کانونی در عنوان سئو استفاده نشده است.';
		}
		$b['title'] = array( 'label' => 'سئو عنوان', 'score' => min( 15, $title_sc ), 'max' => 15 );

		// 2) عبارت کلیدی: چگالی وزنی، مقدمه و تیترهای میانی.
		$words       = max( 1, self::word_count( $text ) );
		$kw_words    = max( 1, self::word_count( $kw ) );
		$kw_freq     = $kw ? self::phrase_count( $text, $kw ) : 0;
		$density     = ( ( $kw_freq * $kw_words ) / $words ) * 100;
		$intro_text  = mb_substr( $text, 0, 900, 'UTF-8' );
		$in_intro    = $kw && self::contains_phrase( $intro_text, $kw );
		$headings    = '';
		if ( preg_match_all( '#<h[2-3][^>]*>(.*?)</h[2-3]>#isu', $html, $hm ) ) {
			$headings = wp_strip_all_tags( implode( ' ', $hm[1] ) );
		}
		$in_heading = $kw && self::contains_phrase( $headings, $kw );
		$key_sc = 0;
		if ( $density >= 0.35 && $density <= 2.5 ) {
			$key_sc += 8;
		} elseif ( $density > 0 && $density < 3.5 ) {
			$key_sc += 4;
			$issues[] = 'چگالی عبارت کلیدی کانونی پایین یا خارج از بازه طبیعی است.';
		} else {
			$issues[] = $kw ? 'عبارت کلیدی کانونی در متن به اندازه کافی استفاده نشده است.' : 'عبارت کلیدی کانونی تعیین نشده است.';
		}
		if ( $in_intro ) {
			$key_sc += 4;
		} else {
			$issues[] = 'عبارت کلیدی کانونی در مقدمه مقاله دیده نمی‌شود.';
		}
		if ( $in_heading ) {
			$key_sc += 3;
		} else {
			$issues[] = 'بهتر است عبارت کلیدی یا شکل طبیعی آن در حداقل یکی از تیترهای H2/H3 بیاید.';
		}
		$b['density'] = array( 'label' => 'عبارت کلیدی', 'score' => min( 15, $key_sc ), 'max' => 15, 'note' => round( $density, 2 ) . '%، ' . $kw_freq . ' بار' );

		// 3) خوانایی (تعداد پاراگراف و تیتر).
		$paras    = substr_count( strtolower( $html ), '<p' );
		$h_count  = substr_count( strtolower( $html ), '<h2' ) + substr_count( strtolower( $html ), '<h3' );
		$read_sc  = 0;
		$read_sc += $paras >= 4 ? 8 : ( $paras >= 2 ? 5 : 2 );
		$read_sc += $h_count >= 3 ? 7 : ( $h_count >= 1 ? 4 : 0 );
		if ( $paras < 4 ) { $issues[] = 'تعداد پاراگراف‌های مستقل برای خوانایی بهتر کافی نیست.'; }
		if ( $h_count < 3 ) { $issues[] = 'ساختار تیترهای H2/H3 مقاله نیاز به تکمیل دارد.'; }
		$b['readability'] = array( 'label' => 'خوانایی', 'score' => min( 15, $read_sc ), 'max' => 15 );

		// 4) کیفیت FAQ.
		$faq_count = 0;
		foreach ( $faq as $item ) {
			if ( ! empty( $item['q'] ) && ! empty( $item['a'] ) ) { $faq_count++; }
		}
		$faq_sc = $faq_count >= 4 ? 15 : $faq_count * 3;
		if ( $faq_count < 3 ) { $issues[] = 'برای پوشش بهتر نیت کاربران، حداقل ۳ تا ۴ پرسش متداول کامل پیشنهاد می‌شود.'; }
		$b['faq'] = array( 'label' => 'کیفیت FAQ', 'score' => min( 15, $faq_sc ), 'max' => 15 );

		// 5) قدرت CTR.
		$power  = preg_match( '/[0-9۰-۹]|بهترین|راهنما|کامل|چگونه|مقایسه|قیمت|کاربردی|مهم/u', $seo_title );
		$ctr_sc = $power ? 10 : 5;
		if ( ! $power ) { $issues[] = 'عنوان سئو می‌تواند با یک مزیت، عدد یا واژه ترغیب‌کننده CTR بیشتری بگیرد.'; }
		$b['ctr'] = array( 'label' => 'قدرت CTR', 'score' => $ctr_sc, 'max' => 10 );

		// 6) لینک‌سازی داخلی.
		$any_link = preg_match_all( '#<a\s+[^>]*href=["\'][^"\']+["\'][^>]*>#i', $html, $lm );
		$link_sc  = $any_link >= 2 ? 15 : $any_link * 7;
		if ( $any_link < 2 ) { $issues[] = 'حداقل دو لینک داخلی مرتبط با انکرتکست طبیعی در متن لازم است.'; }
		$b['links'] = array( 'label' => 'لینک‌سازی داخلی', 'score' => min( 15, $link_sc ), 'max' => 15, 'note' => $any_link . ' لینک' );

		// 7) مناسب AI Overview / ChatGPT / Gemini.
		$ai_sc  = 0;
		$ai_sc += $faq_count >= 3 ? 8 : 3;
		$ai_sc += false !== stripos( $html, '<table' ) ? 4 : 0;
		$ai_sc += ! empty( $yoast['meta_description'] ) ? 3 : 0;
		if ( false === stripos( $html, '<table' ) ) { $issues[] = 'در موضوعات قابل مقایسه، یک جدول کاربردی می‌تواند ساختار محتوا را تقویت کند.'; }
		$b['ai_fit'] = array( 'label' => 'مناسب هوش مصنوعی‌ها', 'score' => min( 15, $ai_sc ), 'max' => 15 );

		// 8) تکمیل فیلدهای Yoast Premium، چکیده و نامک.
		$meta    = trim( (string) ( $yoast['meta_description'] ?? '' ) );
		$excerpt = trim( (string) ( $data['excerpt'] ?? '' ) );
		$slug    = trim( (string) ( $yoast['slug'] ?? '' ) );
		$seo_sc  = 0;
		if ( mb_strlen( $meta, 'UTF-8' ) >= 120 && mb_strlen( $meta, 'UTF-8' ) <= 160 ) { $seo_sc += 4; }
		elseif ( $meta ) { $seo_sc += 2; $issues[] = 'توضیحات متا بهتر است حدود ۱۲۰ تا ۱۶۰ کاراکتر باشد.'; }
		else { $issues[] = 'توضیحات متا تکمیل نشده است.'; }
		if ( mb_strlen( $excerpt, 'UTF-8' ) >= 80 && mb_strlen( $excerpt, 'UTF-8' ) <= 220 ) { $seo_sc += 2; }
		elseif ( $excerpt ) { $seo_sc += 1; $issues[] = 'چکیده محتوا طول مناسبی ندارد.'; }
		else { $issues[] = 'چکیده محتوا تکمیل نشده است.'; }
		if ( self::valid_slug( $slug ) ) { $seo_sc += 2; }
		else { $issues[] = 'نامک باید کوتاه، خوانا و متشکل از واژه‌های اصلی موضوع باشد.'; }
		if ( count( $related ) >= 4 ) { $seo_sc += 2; }
		else { $issues[] = 'حداقل ۴ عبارت کلیدی مرتبط برای Yoast Premium لازم است.'; }
		if ( count( $synonyms ) >= 1 ) { $seo_sc += 2; }
		else { $issues[] = 'مترادف‌های عبارت کلیدی کانونی تکمیل نشده‌اند.'; }
		$b['seo_fields'] = array( 'label' => 'فیلدهای Yoast Premium', 'score' => min( 12, $seo_sc ), 'max' => 12, 'note' => count( $related ) . ' عبارت مرتبط' );

		// 9) سئوی تصاویر در HTML پیش‌نمایش.
		preg_match_all( '#<img[^>]*>#i', $html, $imgs );
		$img_total = count( $imgs[0] ?? array() );
		$img_good  = 0;
		foreach ( $imgs[0] ?? array() as $tag ) {
			if ( preg_match( '#alt=["\']([^"\']{12,150})["\']#iu', $tag ) ) { $img_good++; }
		}
		$img_sc = 0 === $img_total ? 3 : (int) round( 8 * ( $img_good / max( 1, $img_total ) ) );
		if ( $img_total > 0 && $img_good < $img_total ) { $issues[] = 'برای همه تصاویر، ALT طبیعی و توصیفی ثبت نشده است.'; }
		$b['images'] = array( 'label' => 'سئوی تصاویر', 'score' => min( 8, $img_sc ), 'max' => 8, 'note' => $img_good . '/' . $img_total . ' ALT مناسب' );

		$total = 0;
		$max   = 0;
		foreach ( $b as $item ) {
			$total += $item['score'];
			$max   += $item['max'];
		}
		$normalized = (int) round( ( $total / max( 1, $max ) ) * 100 );
		$issues     = array_values( array_unique( array_filter( $issues ) ) );

		return array(
			'total'     => $normalized,
			'breakdown' => array_values( $b ),
			'issues'    => $issues,
			'minimum'   => 60,
			'passed'    => $normalized >= 60,
		);
	}

	private static function keyword_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n،,]+/u', $value );
		}
		if ( ! is_array( $value ) ) { return array(); }
		$out = array();
		foreach ( $value as $item ) {
			$item = trim( wp_strip_all_tags( is_scalar( $item ) ? (string) $item : '' ) );
			if ( $item ) { $out[] = $item; }
		}
		return array_values( array_unique( $out ) );
	}

	private static function normalize_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = strtr( $text, array( 'ي' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه', '‌' => ' ' ) );
		$text = mb_strtolower( $text, 'UTF-8' );
		$text = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function contains_phrase( $text, $phrase ) {
		$text   = self::normalize_text( $text );
		$phrase = self::normalize_text( $phrase );
		return '' !== $phrase && false !== mb_stripos( $text, $phrase, 0, 'UTF-8' );
	}

	private static function phrase_count( $text, $phrase ) {
		$text   = self::normalize_text( $text );
		$phrase = self::normalize_text( $phrase );
		if ( '' === $text || '' === $phrase ) { return 0; }
		return mb_substr_count( $text, $phrase, 'UTF-8' );
	}

	private static function valid_slug( $slug ) {
		$slug = rawurldecode( trim( (string) $slug ) );
		if ( '' === $slug || mb_strlen( $slug, 'UTF-8' ) > 90 ) { return false; }
		if ( preg_match( '/\s/u', $slug ) ) { return false; }
		$parts = array_values( array_filter( explode( '-', trim( $slug, '-' ) ) ) );
		return count( $parts ) >= 2 && count( $parts ) <= 8;
	}

	private static function word_count( $text ) {
		if ( preg_match_all( '/[\p{L}\p{N}]+/u', wp_strip_all_tags( (string) $text ), $m ) ) {
			return count( $m[0] );
		}
		return str_word_count( wp_strip_all_tags( (string) $text ) );
	}
}
