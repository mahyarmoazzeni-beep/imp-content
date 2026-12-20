<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Read-only Google Search Console adapter. Credentials live outside the plugin. */
class JMPAI_GSC {
	const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
	const ROW_LIMIT = 500;

	private static function config( $name ) {
		if ( class_exists( 'JMPAI_GSC_OAuth' ) && JMPAI_GSC_OAuth::has_connection() ) { return JMPAI_GSC_OAuth::value( $name ); }
		$key = 'JMPAI_GSC_' . $name;
		$value = defined( $key ) ? constant( $key ) : getenv( $key );
		return is_string( $value ) ? trim( $value ) : '';
	}

	public static function direct_configured() {
		return self::config( 'CLIENT_ID' ) && self::config( 'CLIENT_SECRET' ) && self::config( 'REFRESH_TOKEN' ) && self::valid_property( self::config( 'PROPERTY' ) );
	}
	public static function source() {
		if ( ! class_exists( 'JMPAI_Site_Kit' ) ) { return 'direct'; }
		$mode = get_option( 'jmpai_gsc_source', 'auto' );
		return 'direct' === $mode || ( 'auto' === $mode && self::direct_configured() ) ? 'direct' : 'sitekit';
	}
	public static function set_source( $mode ) {
		if ( ! current_user_can( 'manage_options' ) || ! in_array( $mode, array( 'direct', 'sitekit' ), true ) ) { return new WP_Error( 'jmpai_gsc_source', 'منبع معتبر نیست.' ); }
		if ( 'direct' === $mode && ! self::direct_configured() && ! JMPAI_GSC_OAuth::client_ready() ) { return new WP_Error( 'jmpai_gsc_source', 'اتصال مستقیم از پیش آماده نشده است.' ); }
		update_option( 'jmpai_gsc_source', $mode, false ); JMPAI_GSC_Monitor::configure( false ); return true;
	}
	public static function property() { return 'sitekit' === self::source() ? JMPAI_Site_Kit::property() : self::config( 'PROPERTY' ); }

	public static function configured() {
		return 'sitekit' === self::source() ? '' !== JMPAI_Site_Kit::property() : self::direct_configured();
	}

	public static function valid_property( $value ) { return is_string( $value ) && ( preg_match( '/^sc-domain:[a-z0-9.-]+$/iD', $value ) || self::valid_page( $value ) ); }

	public static function valid_page( $url ) {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20]/', $url ) ) { return false; }
		$p = parse_url( $url );
		return is_array( $p ) && in_array( $p['scheme'] ?? '', array( 'https', 'http' ), true ) && ! empty( $p['host'] ) && ! isset( $p['user'] ) && ! isset( $p['pass'] ) && ! isset( $p['fragment'] );
	}

	/** The reporting periods are inclusive, equal in length, and avoid recent incomplete days. */
	public static function periods( $days, $today = null ) {
		if ( ! in_array( $days, array( 7, 28, 90 ), true ) ) { return new WP_Error( 'jmpai_gsc_period', 'بازه زمانی نامعتبر است.' ); }
		$today = $today ?: new DateTimeImmutable( 'today', new DateTimeZone( 'America/Los_Angeles' ) );
		$end = $today->modify( '-3 days' );
		$start = $end->modify( '-' . ( $days - 1 ) . ' days' );
		return array( 'current' => array( 'startDate' => $start->format( 'Y-m-d' ), 'endDate' => $end->format( 'Y-m-d' ) ), 'previous' => array( 'startDate' => $start->modify( '-' . $days . ' days' )->format( 'Y-m-d' ), 'endDate' => $start->modify( '-1 day' )->format( 'Y-m-d' ) ) );
	}

	private static function error( $code, $status = 0 ) {
		// Never forward a remote response body, request headers, or credentials into the UI/logs.
		$message = 'دریافت اطلاعات سرچ کنسول ناموفق بود. تنظیمات، سطح دسترسی و اتصال سرور را بررسی کنید.';
		if ( 429 === $status ) { $message = 'محدودیت درخواست گوگل؛ بعداً دوباره تلاش کنید.'; }
		return new WP_Error( $code, $message . ( $status ? ' (HTTP ' . $status . ')' : '' ) );
	}

	public static function token() {
		$r = wp_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 20, 'redirection' => 0, 'body' => array( 'client_id' => self::config( 'CLIENT_ID' ), 'client_secret' => self::config( 'CLIENT_SECRET' ), 'refresh_token' => self::config( 'REFRESH_TOKEN' ), 'grant_type' => 'refresh_token' ) ) );
		if ( is_wp_error( $r ) ) { return self::error( 'jmpai_gsc_token' ); }
		$status = (int) wp_remote_retrieve_response_code( $r );
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $status || ! is_array( $data ) || empty( $data['access_token'] ) || ! is_string( $data['access_token'] ) || preg_match( '/[\x00-\x20]/', $data['access_token'] ) ) { return self::error( 'jmpai_gsc_token', $status ); }
		if ( isset( $data['scope'] ) ) {
			$scopes = preg_split( '/\s+/', trim( (string) $data['scope'] ) );
			if ( array( self::SCOPE ) !== array_values( array_unique( $scopes ) ) ) { return new WP_Error( 'jmpai_gsc_scope', 'مجوز OAuth باید فقط خواندن Search Console باشد.' ); }
		}
		return $data['access_token'];
	}

	private static function query( $token, $period, $page ) {
		$body = $period + array( 'type' => 'web', 'dataState' => 'final', 'dimensions' => array( $page ? 'query' : 'page' ), 'rowLimit' => self::ROW_LIMIT, 'startRow' => 0 );
		if ( $page ) { $body['dimensionFilterGroups'] = array( array( 'filters' => array( array( 'dimension' => 'page', 'operator' => 'equals', 'expression' => $page ) ) ) ); }
		$url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( self::property() ) . '/searchAnalytics/query';
		$r = wp_remote_post( $url, array( 'timeout' => 25, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
		if ( is_wp_error( $r ) ) { return self::error( 'jmpai_gsc_query' ); }
		$status = (int) wp_remote_retrieve_response_code( $r );
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $status || ! is_array( $data ) || isset( $data['error'] ) || ( isset( $data['rows'] ) && ! is_array( $data['rows'] ) ) ) { return self::error( 'jmpai_gsc_query', $status ); }
		return $data['rows'] ?? array();
	}

	private static function index( $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['keys'][0] ) || ! is_string( $row['keys'][0] ) || '' === $row['keys'][0] ) { continue; }
			foreach ( array( 'clicks', 'impressions', 'position' ) as $key ) { if ( ! isset( $row[ $key ] ) || ! is_numeric( $row[ $key ] ) || ! is_finite( (float) $row[ $key ] ) || $row[ $key ] < 0 ) { continue 2; } }
			$impressions = (float) $row['impressions']; $clicks = (float) $row['clicks'];
			$out[ $row['keys'][0] ] = array( 'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $impressions > 0 ? 100 * $clicks / $impressions : null, 'position' => (float) $row['position'] );
		}
		return $out;
	}

	/** Transparent review tiers, not a Google ranking score. */
	public static function review_plan( $row ) {
		$reason = $row['reason'] ?? 'review';
		$now = $row['current'] ?? null; $old = $row['previous'] ?? null;
		if ( 'decline' === $reason && $now && $old && $old['clicks'] > 0 ) {
			$loss = $old['clicks'] - $now['clicks'];
			$priority = $loss >= 20 && $loss / $old['clicks'] >= 0.3 ? 'high' : 'medium';
			return array( 'priority' => $priority, 'action' => 'افت مشاهده‌شده را با روند نمایش، تغییر موقعیت، اینتنت و وضعیت ایندکس بررسی کنید؛ عنوان و متن را فقط در صورت نیاز تغییر دهید.' );
		}
		if ( 'ctr' === $reason && $now ) {
			return array( 'priority' => $now['impressions'] >= 500 ? 'medium' : 'low', 'action' => 'تناسب کوئری، عنوان، توضیحات و ظاهر واقعی نتیجه جستجو را بررسی کنید؛ اسنیپت را بی‌دلیل تغییر ندهید.' );
		}
		if ( 'missing' === $reason ) { return array( 'priority' => 'unknown', 'action' => 'برای مقایسه معتبر، گزارش دقیق‌تری از همین URL یا کوئری دریافت کنید؛ نبود داده معادل صفر نیست.' ); }
		return array( 'priority' => 'routine', 'action' => 'پایش دوره‌ای؛ در نبود شواهد کافی تغییر محتوایی پیشنهاد نمی‌شود.' );
	}

	/** Unreturned rows are unknown, not zero. Opportunities are review candidates, not diagnoses. */
	public static function compare( $current, $previous ) {
		$a = self::index( $current ); $b = self::index( $previous ); $out = array();
		foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $key ) {
			$now = $a[ $key ] ?? null; $old = $b[ $key ] ?? null;
			$delta = $now && $old ? $now['clicks'] - $old['clicks'] : null;
			$reason = 'review';
			if ( null === $delta ) { $reason = 'missing'; }
			elseif ( $old['clicks'] >= 10 && $delta <= -5 && $delta / $old['clicks'] <= -0.2 && $old['impressions'] >= 100 ) { $reason = 'decline'; }
			elseif ( $now['impressions'] >= 100 && $now['position'] >= 4 && $now['position'] <= 20 && $now['ctr'] !== null && $now['ctr'] < 2 ) { $reason = 'ctr'; }
			$row = array( 'key' => (string) $key, 'current' => $now, 'previous' => $old, 'delta_clicks' => $delta, 'reason' => $reason );
			$out[] = $row + self::review_plan( $row );
		}
		$rank = array( 'high' => 0, 'medium' => 1, 'low' => 2, 'routine' => 3, 'unknown' => 4 );
		usort( $out, function( $x, $y ) use ( $rank ) {
			return ( $rank[ $x['priority'] ] <=> $rank[ $y['priority'] ] ) ?: ( ( $x['delta_clicks'] ?? 0 ) <=> ( $y['delta_clicks'] ?? 0 ) ) ?: strcmp( $x['key'], $y['key'] );
		} );
		return $out;
	}

	public static function report( $days, $page = '' ) {
		if ( ! current_user_can( 'manage_options' ) && ! ( class_exists( 'JMPAI_GSC_Monitor' ) && JMPAI_GSC_Monitor::in_context() ) ) { return new WP_Error( 'jmpai_gsc_forbidden', 'دسترسی غیرمجاز.' ); }
		if ( ! self::configured() ) { return new WP_Error( 'jmpai_gsc_config', 'اتصال سرچ کنسول هنوز تنظیم نشده است.' ); }
		if ( $page && ! self::valid_page( $page ) ) { return new WP_Error( 'jmpai_gsc_url', 'URL کامل و معتبر وارد کنید.' ); }
		$periods = self::periods( $days ); if ( is_wp_error( $periods ) ) { return $periods; }
		if ( 'sitekit' === self::source() ) {
			$now = JMPAI_Site_Kit::query( $periods['current'], $page ); if ( is_wp_error( $now ) ) { return $now; }
			$old = JMPAI_Site_Kit::query( $periods['previous'], $page ); if ( is_wp_error( $old ) ) { return $old; }
		} else {
			$token = self::token(); if ( is_wp_error( $token ) ) { return $token; }
			$now = self::query( $token, $periods['current'], $page ); if ( is_wp_error( $now ) ) { return $now; }
			$old = self::query( $token, $periods['previous'], $page ); if ( is_wp_error( $old ) ) { return $old; }
		}
		return array( 'periods' => $periods, 'rows' => self::compare( $now, $old ), 'current_count' => count( $now ), 'previous_count' => count( $old ) );
	}
}
