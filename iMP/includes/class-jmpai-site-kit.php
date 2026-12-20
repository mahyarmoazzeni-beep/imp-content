<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read reports through Site Kit's authenticated WordPress REST route. No token copying or user impersonation. */
class JMPAI_Site_Kit {
	const ROUTE = '/google-site-kit/v1/modules/search-console/data/searchanalytics';
	private static $verified = array();
	public static function available() { return defined( 'GOOGLESITEKIT_VERSION' ); }
	public static function property() {
		if ( ! self::available() ) { return ''; }
		$settings = get_option( 'googlesitekit_search-console_settings', array() );
		$p = is_array( $settings ) ? ( $settings['propertyID'] ?? '' ) : '';
		return JMPAI_GSC::valid_property( $p ) ? $p : '';
	}
	private static function key() { return get_current_user_id() . '|' . self::property(); }
	public static function query( $period, $page = '', $limit = 500 ) {
		if ( ! current_user_can( 'manage_options' ) || ! get_current_user_id() || ! self::property() ) { return new WP_Error( 'jmpai_sitekit_auth', 'ابتدا Site Kit را با حساب Google همین مدیر متصل کنید.' ); }
		if ( $page && ! JMPAI_GSC::valid_page( $page ) ) { return new WP_Error( 'jmpai_sitekit_url', 'URL معتبر نیست.' ); }
		$req = new WP_REST_Request( 'GET', self::ROUTE );
		$params = array( 'startDate' => $period['startDate'], 'endDate' => $period['endDate'], 'dimensions' => $page ? 'query' : 'page', 'limit' => max( 1, min( 500, (int) $limit ) ) );
		if ( $page ) { $params['url'] = $page; }
		$req->set_query_params( $params );
		$res = rest_do_request( $req );
		if ( is_wp_error( $res ) || 200 !== (int) $res->get_status() ) { self::$verified[ self::key() ] = false; return new WP_Error( 'jmpai_sitekit_read', 'Site Kit داده را ارائه نکرد؛ اتصال حساب، مجوز پروژه و نسخه افزونه را بررسی کنید.' ); }
		$json = wp_json_encode( $res->get_data() );
		if ( ! is_string( $json ) || strlen( $json ) > 2097152 ) { return new WP_Error( 'jmpai_sitekit_response', 'پاسخ Site Kit بیش از حد یا نامعتبر است.' ); }
		$rows = json_decode( $json, true );
		if ( null === $rows && 'null' === $json ) { $rows = array(); }
		if ( ! is_array( $rows ) || ( $rows && array_keys( $rows ) !== range( 0, count( $rows ) - 1 ) ) || count( $rows ) > $params['limit'] ) { return new WP_Error( 'jmpai_sitekit_response', 'ساختار پاسخ Site Kit تغییر کرده است.' ); }
		self::$verified[ self::key() ] = true;
		return $rows;
	}
	/** Recheck the actual Site Kit permission each request before showing stored reports. */
	public static function can_read() {
		if ( ! current_user_can( 'manage_options' ) || ! self::property() ) { return false; }
		$key = self::key();
		if ( array_key_exists( $key, self::$verified ) ) { return self::$verified[ $key ]; }
		$period = JMPAI_GSC::periods( 7 )['current'];
		$result = self::query( $period, '', 1 );
		return self::$verified[ $key ] = ! is_wp_error( $result );
	}
}
