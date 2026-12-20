<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Evidence-oriented editorial checks. No prediction of ranking or AI citations. */
class JMPAI_Editorial_Audit {
	public static function extract( $html, $url = '' ) {
		if ( ! class_exists( 'DOMDocument' ) || ! is_string( $html ) || strlen( $html ) > 2097152 ) { return new WP_Error( 'jmpai_audit_html', 'HTML برای بررسی آماده نیست.' ); }
		$doc = new DOMDocument(); $prior = libxml_use_internal_errors( true );
		try { $ok = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ); } finally { libxml_clear_errors(); libxml_use_internal_errors( $prior ); }
		if ( ! $ok ) { return new WP_Error( 'jmpai_audit_parse', 'خواندن HTML ناموفق بود.' ); }
		$title = $doc->getElementsByTagName( 'title' )->item( 0 ); $description = ''; $robots = ''; $canonical = ''; $schemas = array(); $invalid_schema = 0; $headings = array(); $external = array(); $missing_alt = 0;
		foreach ( $doc->getElementsByTagName( 'meta' ) as $m ) { if ( 'description' === strtolower( $m->getAttribute( 'name' ) ) ) { $description = $m->getAttribute( 'content' ); break; } }
		foreach ( $doc->getElementsByTagName( 'meta' ) as $m ) { if ( 'robots' === strtolower( $m->getAttribute( 'name' ) ) ) { $robots = mb_substr( $m->getAttribute( 'content' ), 0, 300 ); break; } }
		foreach ( $doc->getElementsByTagName( 'link' ) as $l ) { if ( 'canonical' === strtolower( $l->getAttribute( 'rel' ) ) ) { $canonical = $l->getAttribute( 'href' ); break; } }
		foreach ( $doc->getElementsByTagName( 'script' ) as $script ) { if ( 'application/ld+json' !== strtolower( $script->getAttribute( 'type' ) ) ) { continue; } $json = json_decode( $script->textContent, true ); if ( ! is_array( $json ) ) { $invalid_schema++; continue; } self::schema_types( $json, $schemas ); }
		$xpath = new DOMXPath( $doc );
		foreach ( $xpath->query( '//h1|//h2|//h3' ) as $h ) { if ( count( $headings ) >= 60 ) { break; } $headings[] = array( 'tag' => $h->tagName, 'text' => mb_substr( trim( $h->textContent ), 0, 200 ) ); }
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
		$internal_links = 0; $external_links = 0;
		foreach ( $doc->getElementsByTagName( 'a' ) as $a ) {
			$href = trim( $a->getAttribute( 'href' ) );
			if ( '' === $href || '#' === substr( $href, 0, 1 ) || preg_match( '/^(mailto|tel|javascript|data):/i', $href ) ) { continue; }
			if ( 0 === strpos( $href, '//' ) ) { $href = 'https:' . $href; }
			if ( JMPAI_GSC::valid_page( $href ) ) {
				$h = strtolower( (string) parse_url( $href, PHP_URL_HOST ) );
				if ( $h && $h !== $host ) { $external_links++; if ( count( $external ) < 30 ) { $external[ $h ] = true; } }
				else { $internal_links++; }
			} elseif ( ! preg_match( '/^[a-z][a-z0-9+.-]*:/i', $href ) ) { $internal_links++; }
		}
		// Prefer a main/article container; count visible server-rendered words, not menu/script text.
		$root = $xpath->query( '//main|//article' )->item( 0 ) ?: $doc->getElementsByTagName( 'body' )->item( 0 );
		$words = 0; if ( $root ) {
			$nodes = $xpath->query( './/text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::nav or ancestor::footer or ancestor::header or ancestor::aside or ancestor::*[@hidden])]', $root );
			foreach ( $nodes as $n ) { $words += preg_match_all( '/[\p{L}\p{N}]+(?:[\x{200C}’-][\p{L}\p{N}]+)*/u', $n->nodeValue, $unused ) ?: 0; }
		}
		foreach ( $doc->getElementsByTagName( 'img' ) as $img ) { if ( ! $img->hasAttribute( 'alt' ) ) { $missing_alt++; } } // Empty alt can be legitimate for decorative images.
		$first = $doc->getElementsByTagName( 'p' )->item( 0 );
		return array( 'title' => $title ? mb_substr( trim( $title->textContent ), 0, 300 ) : '', 'description' => mb_substr( $description, 0, 500 ), 'canonical' => mb_substr( $canonical, 0, 2048 ), 'h1_count' => $doc->getElementsByTagName( 'h1' )->length, 'headings' => $headings, 'first_paragraph_chars' => $first ? mb_strlen( trim( $first->textContent ) ) : 0, 'external_domains' => array_keys( $external ), 'missing_alt' => $missing_alt, 'schema_types' => array_values( array_unique( $schemas ) ), 'invalid_schema' => $invalid_schema, 'robots' => $robots, 'word_count' => $words, 'image_count' => $doc->getElementsByTagName( 'img' )->length, 'internal_links' => $internal_links, 'external_links' => $external_links );
	}
	private static function schema_types( $node, &$types, $depth = 0 ) {
		if ( $depth > 12 || ! is_array( $node ) || count( $types ) >= 50 ) { return; }
		foreach ( (array) ( $node['@type'] ?? array() ) as $t ) { if ( is_string( $t ) && ! in_array( $t, $types, true ) && count( $types ) < 50 ) { $types[] = mb_substr( $t, 0, 100 ); } }
		foreach ( $node as $value ) { if ( is_array( $value ) ) { self::schema_types( $value, $types, $depth + 1 ); } }
	}
	private static function stored_meta( $id ) {
		return (string) ( get_post_meta( $id, '_yoast_wpseo_metadesc', true ) ?: get_post_meta( $id, 'rank_math_description', true ) );
	}
	private static function findings( $f ) {
		$out = array();
		if ( ! trim( $f['stored_meta'] ) ) { $out[] = array( 'label' => 'متا', 'evidence' => 'متای اختصاصی در یواست یا Rank Math ثبت نشده است.', 'action' => 'متای خروجی صفحه را بررسی کنید؛ ممکن است قالب آن را تولید کند.' ); }
		if ( $f['word_count'] >= 300 && ! in_array( 'h2', array_column( $f['headings'], 'tag' ), true ) ) { $out[] = array( 'label' => 'ساختار', 'evidence' => 'در متن نسبتاً طولانی H2 مشاهده نشد.', 'action' => 'در صورت نیاز بخش‌های موضوعی را با H2 مشخص کنید.' ); }
		if ( $f['h1_count'] ) { $out[] = array( 'label' => 'H1', 'evidence' => $f['h1_count'] . ' تگ H1 داخل متن ذخیره شده است.', 'action' => 'H1 تولیدشده توسط قالب را هم بررسی کنید؛ عنوان موفق را بی‌دلیل تغییر ندهید.' ); }
		if ( $f['missing_alt'] ) { $out[] = array( 'label' => 'تصاویر', 'evidence' => $f['missing_alt'] . ' تصویر فاقد ویژگی alt است.', 'action' => 'برای تصاویر اطلاعاتی توضیح واقعی و برای تصاویر تزئینی alt خالی در نظر بگیرید.' ); }
		if ( $f['invalid_schema'] ) { $out[] = array( 'label' => 'اسکیما', 'evidence' => $f['invalid_schema'] . ' قطعه JSON-LD قابل خواندن نیست.', 'action' => 'ساختار JSON و خروجی واقعی اسکیما را بررسی کنید.' ); }
		return $out;
	}
	public static function quick_for_post( $id ) {
		if ( ! current_user_can( 'edit_post', $id ) ) { return null; }
		$p = get_post( $id );
		if ( ! $p || strlen( $p->post_content ) > 262144 ) { return null; }
		$f = self::for_post( $id );
		if ( is_wp_error( $f ) ) { return null; }
		return array( 'count' => count( $f['findings'] ), 'labels' => array_column( $f['findings'], 'label' ) );
	}

	public static function for_post( $id ) {
		if ( $id <= 0 || ! current_user_can( 'edit_post', $id ) ) { return new WP_Error( 'jmpai_audit_denied', 'مجوز مشاهده این محتوا وجود ندارد.' ); }
		$post = get_post( $id ); if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page', 'product' ), true ) ) { return new WP_Error( 'jmpai_audit_post', 'محتوای انتخاب‌شده معتبر نیست.' ); }
		$f = self::extract( (string) $post->post_content, get_permalink( $id ) ); if ( is_wp_error( $f ) ) { return $f; }
		$f['stored_title'] = $post->post_title;
		$f['stored_seo_title'] = (string) get_post_meta( $id, '_yoast_wpseo_title', true );
		$f['stored_meta'] = self::stored_meta( $id );
		$f['findings'] = self::findings( $f );
		$f['scope'] = 'HTML ذخیره‌شده در وردپرس؛ خروجی قالب، ایندکس گوگل، رتبه و داده سرچ کنسول در این بررسی اندازه‌گیری نشده‌اند.';
		return $f + array( 'checks' => array(
			array( 'name' => 'SEO: عنوان و اینتنت', 'state' => trim( $post->post_title ) ? 'observed' : 'review', 'note' => 'عنوان ذخیره‌شده را با اینتنت واقعی و داده سرچ کنسول مقایسه کنید؛ عدم تغییر پیش‌فرض است.' ),
			array( 'name' => 'AEO: پاسخ مستقیم', 'state' => $f['first_paragraph_chars'] ? 'manual' : 'review', 'note' => 'طول پاراگراف اول صرفاً نشانه ساختاری است؛ وضوح جواب باید توسط بازبین بررسی شود.' ),
			array( 'name' => 'GEO / اعتماد و منابع', 'state' => $f['external_domains'] ? 'manual' : 'review', 'note' => 'دامنه‌های منبع مشاهده‌شده را از نظر ارتباط و اعتبار بررسی کنید؛ نبود لینک خارجی همیشه ایراد نیست.' ),
			array( 'name' => 'ساختار و اسکیما', 'state' => $f['invalid_schema'] ? 'review' : 'manual', 'note' => 'فقط JSON-LD داخل HTML ذخیره‌شده بررسی شده است؛ اسکیما تولیدشده توسط قالب و افزونه سئو باید جداگانه تست شود.' ),
			array( 'name' => 'دسترس‌پذیری تصاویر', 'state' => $f['missing_alt'] ? 'review' : 'observed', 'note' => 'فقط نبود ویژگی alt تشخیص داده می‌شود؛ درستی توضیح تصویر نیازمند بازبینی انسانی است.' ),
		) );
	}
}
