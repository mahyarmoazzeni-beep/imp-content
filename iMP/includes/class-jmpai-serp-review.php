<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Explicit, bounded organic SERP query with an optional individual competitor inspection. */
class JMPAI_Serp_Review {
	private static function key() { $v = defined( 'JMPAI_SERPAPI_KEY' ) ? JMPAI_SERPAPI_KEY : getenv( 'JMPAI_SERPAPI_KEY' ); return is_string( $v ) ? trim( $v ) : ''; }
	public static function configured() { return '' !== self::key(); }
	public static function organic( $data ) {
		$out = array();
		foreach ( (array) ( $data['organic_results'] ?? array() ) as $r ) {
			if ( ! is_array( $r ) || ! isset( $r['position'], $r['link'], $r['title'] ) || ! is_numeric( $r['position'] ) || ! is_string( $r['link'] ) || ! JMPAI_GSC::valid_page( $r['link'] ) || ! is_string( $r['title'] ) ) { continue; }
			$pos = (int) $r['position']; if ( $pos < 1 || $pos > 10 || isset( $out[ $pos ] ) ) { continue; }
			$out[ $pos ] = array( 'position' => $pos, 'url' => $r['link'], 'title' => mb_substr( wp_strip_all_tags( $r['title'] ), 0, 300 ), 'snippet' => mb_substr( wp_strip_all_tags( is_string( $r['snippet'] ?? null ) ? $r['snippet'] : '' ), 0, 500 ) );
		}
		ksort( $out ); return array_values( $out );
	}
	public static function search( $query, $country, $language ) {
		if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'jmpai_serp_denied', 'دسترسی غیرمجاز.' ); }
		if ( ! self::configured() ) { return new WP_Error( 'jmpai_serp_config', 'کلید SerpApi روی سرور تنظیم نشده است.' ); }
		if ( ! is_string( $query ) || '' === trim( $query ) || mb_strlen( $query ) > 200 || ! preg_match( '/^[a-z]{2}$/D', $country ) || ! preg_match( '/^[a-z]{2}$/D', $language ) ) { return new WP_Error( 'jmpai_serp_input', 'عبارت، کشور یا زبان معتبر نیست.' ); }
		$url = 'https://serpapi.com/search.json?' . http_build_query( array( 'engine' => 'google', 'q' => trim( $query ), 'gl' => $country, 'hl' => $language, 'num' => 10, 'device' => 'desktop', 'api_key' => self::key() ), '', '&', PHP_QUERY_RFC3986 );
		$r = wp_remote_get( $url, array( 'timeout' => 25, 'redirection' => 0, 'limit_response_size' => 1048576 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { return new WP_Error( 'jmpai_serp_request', 'دریافت SERP ناموفق بود. اتصال، اعتبار و محدودیت ارائه‌دهنده را بررسی کنید.' ); }
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $data ) || isset( $data['error'] ) || ! isset( $data['organic_results'] ) || ! is_array( $data['organic_results'] ) ) { return new WP_Error( 'jmpai_serp_empty', 'نتیجه ارگانیک قابل پردازش دریافت نشد.' ); }
		$rows = self::organic( $data );
		return array( 'query' => trim( $query ), 'country' => $country, 'language' => $language, 'retrieved_at' => current_time( 'mysql' ), 'source' => 'serpapi', 'results' => $rows );
	}
	/** User-supplied observed organic order. Do not fetch Google result pages or claim independently verified positions. */
	public static function import( $raw, $query, $country, $language ) {
		if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'jmpai_serp_denied', 'دسترسی غیرمجاز.' ); }
		if ( ! is_string( $raw ) || strlen( $raw ) > 25000 || ! is_string( $query ) || '' === trim( $query ) || mb_strlen( $query ) > 200 || ! preg_match( '/^[a-z]{2}$/D', $country ) || ! preg_match( '/^[a-z]{2}$/D', $language ) ) { return new WP_Error( 'jmpai_serp_input', 'عبارت، کشور، زبان یا فهرست معتبر نیست.' ); }
		$rows = array(); $seen = array();
		foreach ( preg_split( '/\R/u', trim( $raw ) ) as $line ) {
			$url = trim( $line ); if ( '' === $url ) { continue; }
			if ( count( $rows ) >= 10 || ! JMPAI_GSC::valid_page( $url ) || isset( $seen[ $url ] ) ) { return new WP_Error( 'jmpai_serp_import', 'حداکثر ۱۰ URL مستقیم و یکتا را هرکدام در یک خط و به ترتیب نتیجه وارد کنید.' ); }
			$seen[ $url ] = true; $rows[] = array( 'position' => count( $rows ) + 1, 'url' => $url, 'title' => parse_url( $url, PHP_URL_HOST ), 'snippet' => '' );
		}
		if ( ! $rows ) { return new WP_Error( 'jmpai_serp_import', 'فهرست URL خالی است.' ); }
		return array( 'query' => trim( $query ), 'country' => $country, 'language' => $language, 'retrieved_at' => current_time( 'mysql' ), 'source' => 'manual', 'results' => $rows );
	}
	public static function ajax_inspect() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => 'دسترسی غیرمجاز.' ), 403 ); }
		check_ajax_referer( 'jmpai_review_bulk', 'nonce' );
		$url = isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? trim( wp_unslash( $_POST['url'] ) ) : '';
		$result = self::inspect( $url );
		if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ) ); }
		wp_send_json_success( $result );
	}
	public static function inspect( $url ) {
		if ( ! current_user_can( 'manage_options' ) || ! JMPAI_GSC::valid_page( $url ) ) { return new WP_Error( 'jmpai_serp_url', 'URL یا دسترسی نامعتبر است.' ); }
		// WordPress safe HTTP validates public URL/host. Do not follow redirects or process remote scripts.
		$r = wp_safe_remote_get( $url, array( 'timeout' => 12, 'redirection' => 0, 'limit_response_size' => 524288, 'reject_unsafe_urls' => true ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { return new WP_Error( 'jmpai_serp_inspect', 'صفحه عمومی قابل دریافت نبود؛ نتیجه را دستی بررسی کنید.' ); }
		$type = wp_remote_retrieve_header( $r, 'content-type' );
		if ( ! is_string( $type ) || false === stripos( $type, 'text/html' ) ) { return new WP_Error( 'jmpai_serp_html', 'پاسخ HTML نیست.' ); }
		$html = wp_remote_retrieve_body( $r );
		if ( strlen( $html ) >= 524288 ) { return new WP_Error( 'jmpai_serp_truncated', 'صفحه بیش از سقف بررسی است؛ محتوای ناقص تحلیل نمی‌شود.' ); }
		return JMPAI_Editorial_Audit::extract( $html, $url );
	}
}
