<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Site-wide admin-only Google grant; never request Gmail or write scopes. */
class JMPAI_GSC_OAuth {
	const CONNECTION = 'jmpai_gsc_oauth_connection';
	const CLIENT = 'jmpai_gsc_oauth_client';
	public static function callback_url() { return admin_url( 'admin-post.php?action=jmpai_gsc_oauth_callback', 'https' ); }
	private static function error( $message ) { return new WP_Error( 'jmpai_gsc_oauth', $message ); }
	private static function server( $name ) {
		$key = 'JMPAI_GSC_' . $name; $value = defined( $key ) ? constant( $key ) : getenv( $key );
		return is_string( $value ) ? trim( $value ) : '';
	}
	private static function key() { return hash( 'sha256', wp_salt( 'auth' ) . '|jmpai-gsc-v1', true ); }
	public static function seal( $value ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) { return false; }
		$iv = random_bytes( 12 ); $tag = '';
		$data = openssl_encrypt( wp_json_encode( $value ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return false === $data ? false : base64_encode( $iv . $tag . $data );
	}
	public static function open( $value ) {
		if ( ! is_string( $value ) || ! function_exists( 'openssl_decrypt' ) ) { return array(); }
		$raw = base64_decode( $value, true );
		if ( false === $raw || strlen( $raw ) < 29 ) { return array(); }
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		$data = $plain ? json_decode( $plain, true ) : null;
		return is_array( $data ) ? $data : array();
	}
	public static function client() {
		$id = self::server( 'CLIENT_ID' ); $secret = self::server( 'CLIENT_SECRET' );
		if ( $id && $secret ) { return array( 'id' => $id, 'secret' => $secret ); }
		return self::open( get_option( self::CLIENT, '' ) );
	}
	public static function client_ready() { $c = self::client(); return ! empty( $c['id'] ) && ! empty( $c['secret'] ); }
	public static function server_client() { return (bool) ( self::server( 'CLIENT_ID' ) && self::server( 'CLIENT_SECRET' ) ); }
	public static function connection() { return self::open( get_option( self::CONNECTION, '' ) ); }
	public static function has_connection() { return '' !== get_option( self::CONNECTION, '' ); }
	public static function value( $name ) {
		$c = self::connection(); $client = self::client();
		return array( 'CLIENT_ID' => $client['id'] ?? '', 'CLIENT_SECRET' => $client['secret'] ?? '', 'REFRESH_TOKEN' => $c['refresh'] ?? '', 'PROPERTY' => $c['property'] ?? '' )[ $name ] ?? '';
	}
	public static function save_client( $id, $secret ) {
		if ( ! current_user_can( 'manage_options' ) || self::server_client() || ! preg_match( '/^[a-zA-Z0-9._-]{8,250}\.apps\.googleusercontent\.com$/D', $id ) || ! preg_match( '/^[a-zA-Z0-9._-]{8,250}$/D', $secret ) ) { return self::error( 'شناسه یا رمز OAuth معتبر نیست، یا تنظیم سرور اولویت دارد.' ); }
		$sealed = self::seal( array( 'id' => $id, 'secret' => $secret ) );
		if ( false === $sealed ) { return self::error( 'رمزنگاری OpenSSL در سرور در دسترس نیست.' ); }
		update_option( self::CLIENT, $sealed, false ); self::forget();
		return true;
	}
	private static function forget() {
		// An explicit local disconnect must not silently fall back to another legacy account.
		update_option( self::CONNECTION, 'disconnected', false );
		JMPAI_GSC_Monitor::configure( false );
	}
	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) { return self::error( 'دسترسی غیرمجاز.' ); }
		// Local disconnect. User can revoke the grant in Google Account independently.
		self::forget(); return true;
	}
	private static function bounce( $status ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'jmp-ai-gsc', 'gsc_oauth' => $status ), admin_url( 'admin.php' ) ) ); exit;
	}
	/** Only iMP-owned/preconfigured client ID and this site's callback; no third-party client or relay. */
	public static function authorization_url( $client_id, $state, $verifier, $hint = '' ) {
		$args = array( 'client_id' => $client_id, 'response_type' => 'code', 'redirect_uri' => self::callback_url(), 'scope' => JMPAI_GSC::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent select_account', 'state' => $state, 'code_challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), 'code_challenge_method' => 'S256' );
		if ( $hint && is_email( $hint ) ) { $args['login_hint'] = $hint; }
		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}
	public static function start() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'دسترسی غیرمجاز.' ); }
		check_admin_referer( 'jmpai_gsc_oauth_start' );
		if ( ! self::client_ready() || ! is_ssl() ) { self::bounce( 'setup' ); }
		$client = self::client(); $state = bin2hex( random_bytes( 32 ) ); $verifier = bin2hex( random_bytes( 32 ) );
		set_transient( 'jmpai_gsc_state_' . get_current_user_id(), array( 'state' => $state, 'verifier' => $verifier, 'session' => hash( 'sha256', wp_get_session_token() ) ), 600 );
		$hint = isset( $_POST['google_email'] ) && is_string( $_POST['google_email'] ) ? sanitize_email( wp_unslash( $_POST['google_email'] ) ) : '';
		$url = self::authorization_url( $client['id'], $state, $verifier, $hint );
		wp_redirect( $url ); exit; // Fixed Google origin.
	}
	public static function callback() {
		if ( ! current_user_can( 'manage_options' ) || ! is_ssl() ) { wp_die( 'دسترسی غیرمجاز.' ); }
		$key = 'jmpai_gsc_state_' . get_current_user_id(); $saved = get_transient( $key );
		$state = isset( $_GET['state'] ) && is_string( $_GET['state'] ) ? wp_unslash( $_GET['state'] ) : '';
		if ( ! is_array( $saved ) || ! hash_equals( $saved['state'], $state ) || ! hash_equals( $saved['session'], hash( 'sha256', wp_get_session_token() ) ) ) { self::bounce( 'state' ); }
		delete_transient( $key );
		$code = isset( $_GET['code'] ) && is_string( $_GET['code'] ) ? wp_unslash( $_GET['code'] ) : '';
		if ( ! $code || strlen( $code ) > 4096 || isset( $_GET['error'] ) ) { self::bounce( 'denied' ); }
		$client = self::client();
		$r = wp_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 20, 'redirection' => 0, 'body' => array( 'client_id' => $client['id'] ?? '', 'client_secret' => $client['secret'] ?? '', 'code' => $code, 'code_verifier' => $saved['verifier'], 'grant_type' => 'authorization_code', 'redirect_uri' => self::callback_url() ) ) );
		$data = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! is_array( $data ) || JMPAI_GSC::SCOPE !== ( $data['scope'] ?? '' ) || empty( $data['refresh_token'] ) || ! is_string( $data['refresh_token'] ) ) { self::bounce( 'token' ); }
		$sealed = self::seal( array( 'refresh' => $data['refresh_token'], 'property' => '' ) );
		if ( false === $sealed ) { self::bounce( 'token' ); }
		update_option( self::CONNECTION, $sealed, false ); JMPAI_GSC_Monitor::configure( false ); self::bounce( 'connected' );
	}
	public static function properties() {
		if ( ! current_user_can( 'manage_options' ) ) { return self::error( 'دسترسی غیرمجاز.' ); }
		if ( ! self::value( 'REFRESH_TOKEN' ) ) { return array(); }
		$token = JMPAI_GSC::token(); if ( is_wp_error( $token ) ) { return $token; }
		$r = wp_remote_get( 'https://www.googleapis.com/webmasters/v3/sites', array( 'timeout' => 20, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $token ), 'limit_response_size' => 1048576 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { return self::error( 'فهرست پروژه‌های سرچ کنسول دریافت نشد.' ); }
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $data ) ) { return self::error( 'پاسخ پروژه‌ها معتبر نیست.' ); }
		return self::filter_properties( $data );
	}
	public static function filter_properties( $data ) {
		$out = array();
		foreach ( (array) ( $data['siteEntry'] ?? array() ) as $p ) {
			if ( ! is_array( $p ) ) { continue; }
			$url = $p['siteUrl'] ?? ''; $level = $p['permissionLevel'] ?? '';
			if ( is_string( $url ) && in_array( $level, array( 'siteOwner', 'siteFullUser', 'siteRestrictedUser' ), true ) && JMPAI_GSC::valid_property( $url ) ) { $out[ $url ] = $level; }
		}
		return $out;
	}
	public static function select( $property ) {
		if ( ! current_user_can( 'manage_options' ) ) { return self::error( 'دسترسی غیرمجاز.' ); }
		$list = self::properties(); if ( is_wp_error( $list ) ) { return $list; }
		if ( ! isset( $list[ $property ] ) ) { return self::error( 'این Property در حساب متصل مجاز نیست.' ); }
		$c = self::connection(); $c['property'] = $property; $sealed = self::seal( $c );
		if ( false === $sealed ) { return self::error( 'ذخیره پروژه ناموفق بود.' ); }
		update_option( self::CONNECTION, $sealed, false ); JMPAI_GSC_Monitor::configure( false ); return true;
	}
}
