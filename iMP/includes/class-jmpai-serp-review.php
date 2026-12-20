<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Public competitor URL inspection only. */
class JMPAI_Serp_Review {
	public static function inspect( $url ) {
		if ( ! current_user_can( 'manage_options' ) || ! JMPAI_GSC::valid_page( $url ) ) { return new WP_Error( 'jmpai_serp_url', 'URL یا دسترسی نامعتبر است.' ); }
		// WordPress safe HTTP validates public URL/host. Do not follow redirects or process remote scripts.
		$r = wp_safe_remote_get( $url, array( 'timeout' => 12, 'redirection' => 0, 'limit_response_size' => 524288, 'reject_unsafe_urls' => true ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { return new WP_Error( 'jmpai_serp_inspect', 'صفحه عمومی قابل دریافت نبود؛ نتیجه را دستی بررسی کنید.' ); }
		$type = wp_remote_retrieve_header( $r, 'content-type' );
		if ( ! is_string( $type ) || false === stripos( $type, 'text/html' ) ) { return new WP_Error( 'jmpai_serp_html', 'پاسخ HTML نیست.' ); }
		$html = wp_remote_retrieve_body( $r );
		if ( strlen( $html ) >= 524288 ) { return new WP_Error( 'jmpai_serp_truncated', 'صفحه بیش از سقف بررسی است؛ محتوای ناقص تحلیل نمی‌شود.' ); }
		$result = JMPAI_Editorial_Audit::extract( $html, $url );
		return is_wp_error( $result ) ? $result : $result + array( 'source_url' => $url, 'retrieved_at' => current_time( 'mysql' ) );
	}
}
