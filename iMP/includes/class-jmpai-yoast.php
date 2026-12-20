<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * نگاشت کامل متادیتای سئو برای Yoast Premium و افزونه‌های رایج سئو.
 */
class JMPAI_Yoast {

	/**
	 * ذخیره متاهای سئو برای Yoast Premium، Rank Math و AIOSEO.
	 */
	public static function apply( $post_id, $yoast ) {
		if ( empty( $yoast ) || ! is_array( $yoast ) ) {
			return;
		}

		$focus      = sanitize_text_field( $yoast['focus_keyword'] ?? '' );
		$title      = sanitize_text_field( $yoast['seo_title'] ?? get_the_title( $post_id ) );
		$desc       = self::normalize_meta_description( $yoast['meta_description'] ?? '', $focus, $title );
		$social_t   = sanitize_text_field( $yoast['social_title'] ?? $title );
		$social_d   = self::normalize_meta_description( $yoast['social_description'] ?? $desc, $focus, $social_t );
		$canonical  = esc_url_raw( $yoast['canonical_url'] ?? '' );
		$related    = self::normalize_list( $yoast['related_keywords'] ?? array(), $focus, 8 );
		$synonyms   = self::normalize_list( $yoast['synonyms'] ?? array(), '', 6 );
		$post_type  = get_post_type( $post_id );
		$article_ty = 'product' === $post_type ? 'None' : 'Article';

		// Yoast SEO / Yoast SEO Premium.
		if ( $focus ) { update_post_meta( $post_id, '_yoast_wpseo_focuskw', $focus ); }
		if ( $desc ) { update_post_meta( $post_id, '_yoast_wpseo_metadesc', $desc ); }
		if ( $title ) { update_post_meta( $post_id, '_yoast_wpseo_title', $title ); }
		if ( $canonical ) { update_post_meta( $post_id, '_yoast_wpseo_canonical', $canonical ); }
		update_post_meta( $post_id, '_yoast_wpseo_schema_page_type', 'WebPage' );
		update_post_meta( $post_id, '_yoast_wpseo_schema_article_type', $article_ty );
		update_post_meta( $post_id, '_yoast_wpseo_opengraph-title', $social_t ?: $title );
		update_post_meta( $post_id, '_yoast_wpseo_opengraph-description', $social_d ?: $desc );
		update_post_meta( $post_id, '_yoast_wpseo_twitter-title', $social_t ?: $title );
		update_post_meta( $post_id, '_yoast_wpseo_twitter-description', $social_d ?: $desc );
		update_post_meta( $post_id, '_yoast_wpseo_twitter-card-type', 'summary_large_image' );

		// عبارت‌های کلیدی مرتبط در قالب مورد استفاده Yoast Premium.
		$focus_keywords = array();
		foreach ( $related as $word ) {
			$focus_keywords[] = array(
				'keyword' => $word,
				'score'   => '',
			);
		}
		if ( $focus_keywords ) {
			update_post_meta( $post_id, '_yoast_wpseo_focuskeywords', wp_json_encode( $focus_keywords, JSON_UNESCAPED_UNICODE ) );
		} else {
			delete_post_meta( $post_id, '_yoast_wpseo_focuskeywords' );
		}
		// Yoast Premium یک آرایه JSON هم‌تراز با عبارت اصلی و عبارات مرتبط نگه می‌دارد.
		// خانه اول مترادف‌های عبارت اصلی و خانه‌های بعدی مترادف عبارات مرتبط هستند.
		$synonym_text  = implode( ', ', $synonyms );
		$synonym_slots = array( $synonym_text );
		foreach ( $related as $unused ) { $synonym_slots[] = ''; }
		update_post_meta( $post_id, '_yoast_wpseo_keywordsynonyms', wp_json_encode( $synonym_slots, JSON_UNESCAPED_UNICODE ) );
		// این کلید در برخی نسخه‌ها/اتصال‌دهنده‌های جدید Yoast برای مترادف عبارت اصلی خوانده می‌شود.
		if ( $synonym_text ) {
			update_post_meta( $post_id, '_yoast_wpseo_focuskw_synonyms', $synonym_text );
		} else {
			delete_post_meta( $post_id, '_yoast_wpseo_focuskw_synonyms' );
		}

		// تصویر شبکه‌های اجتماعی از تصویر شاخص.
		$thumb_id = get_post_thumbnail_id( $post_id );
		if ( $thumb_id ) {
			$image_url = wp_get_attachment_image_url( $thumb_id, 'full' );
			if ( $image_url ) {
				update_post_meta( $post_id, '_yoast_wpseo_opengraph-image', esc_url_raw( $image_url ) );
				update_post_meta( $post_id, '_yoast_wpseo_opengraph-image-id', $thumb_id );
				update_post_meta( $post_id, '_yoast_wpseo_twitter-image', esc_url_raw( $image_url ) );
				update_post_meta( $post_id, '_yoast_wpseo_twitter-image-id', $thumb_id );
			}
		}

		// اگر دسته‌ای انتخاب شده، اولین دسته به‌عنوان دسته اصلی Yoast ثبت شود.
		$taxonomy = 'product' === $post_type && taxonomy_exists( 'product_cat' ) ? 'product_cat' : 'category';
		$terms    = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			update_post_meta( $post_id, '_yoast_wpseo_primary_' . $taxonomy, (int) reset( $terms ) );
		}

		// Rank Math.
		if ( $focus ) { update_post_meta( $post_id, 'rank_math_focus_keyword', implode( ',', array_merge( array( $focus ), $related ) ) ); }
		if ( $desc ) { update_post_meta( $post_id, 'rank_math_description', $desc ); }
		if ( $title ) { update_post_meta( $post_id, 'rank_math_title', $title ); }
		update_post_meta( $post_id, 'rank_math_facebook_title', $social_t ?: $title );
		update_post_meta( $post_id, 'rank_math_facebook_description', $social_d ?: $desc );
		update_post_meta( $post_id, 'rank_math_twitter_title', $social_t ?: $title );
		update_post_meta( $post_id, 'rank_math_twitter_description', $social_d ?: $desc );

		// All in One SEO.
		if ( $desc ) { update_post_meta( $post_id, '_aioseo_description', $desc ); }
		if ( $title ) { update_post_meta( $post_id, '_aioseo_title', $title ); }

		// نسخه کامل داده برای عیب‌یابی و مهاجرت بدون از دست رفتن فیلدها.
		update_post_meta(
			$post_id,
			'_jmpai_yoast_payload',
			array(
				'focus_keyword'     => $focus,
				'related_keywords'  => $related,
				'synonyms'          => $synonyms,
				'seo_title'         => $title,
				'meta_description'  => $desc,
				'social_title'      => $social_t,
				'social_description'=> $social_d,
				'canonical_url'     => $canonical,
			)
		);
	}

	private static function normalize_list( $value, $exclude = '', $limit = 8 ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n،,]+/u', $value );
		}
		if ( ! is_array( $value ) ) { return array(); }
		$out = array();
		$seen = array();
		$exclude_key = self::key( $exclude );
		foreach ( $value as $item ) {
			$item = sanitize_text_field( is_scalar( $item ) ? (string) $item : '' );
			$item = preg_replace( '/^[\s،,؛;.\-]+|[\s،,؛;.\-]+$/u', '', $item );
			$key = self::key( $item );
			if ( ! $item || ! $key || $key === $exclude_key || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true;
			$out[] = $item;
			if ( count( $out ) >= $limit ) { break; }
		}
		return $out;
	}

	private static function key( $value ) {
		$value = strtr( (string) $value, array( 'ي' => 'ی', 'ك' => 'ک', '‌' => ' ' ) );
		$value = mb_strtolower( $value, 'UTF-8' );
		return trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $value ) );
	}

	private static function normalize_meta_description( $desc, $focus, $title ) {
		$desc  = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $desc ) ) );
		$focus = trim( wp_strip_all_tags( (string) $focus ) );
		$title = trim( wp_strip_all_tags( (string) $title ) );

		if ( ! $desc ) { $desc = $title; }
		if ( $focus && false === mb_stripos( self::key( $desc ), self::key( $focus ), 0, 'UTF-8' ) ) {
			$desc = $focus . '؛ ' . $desc;
		}
		if ( mb_strlen( $desc, 'UTF-8' ) < 120 ) {
			$desc .= '؛ نکات کاربردی، پاسخ پرسش‌های مهم و راهنمای کامل را در این صفحه بخوانید.';
		}
		if ( mb_strlen( $desc, 'UTF-8' ) > 155 ) {
			$desc = mb_substr( $desc, 0, 152, 'UTF-8' );
			$desc = preg_replace( '/\s+\S*$/u', '', $desc ) . '...';
		}
		return sanitize_text_field( $desc );
	}
}
