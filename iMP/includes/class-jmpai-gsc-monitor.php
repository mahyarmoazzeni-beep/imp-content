<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Explicitly enabled daily read-only monitor; never edits a post or enqueues generation. */
class JMPAI_GSC_Monitor {
	const HOOK = 'jmpai_gsc_daily_monitor';
	const OPTION = 'jmpai_gsc_monitor_enabled';
	private static $running = false;
	public static function in_context() { return self::$running && wp_doing_cron(); }
	public static function enabled() { return (bool) get_option( self::OPTION, false ); }
	public static function sync() {
		if ( self::enabled() && 'direct' === JMPAI_GSC::source() && JMPAI_GSC::configured() ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK ); }
		} elseif ( wp_next_scheduled( self::HOOK ) ) { wp_clear_scheduled_hook( self::HOOK ); }
	}
	public static function configure( $enabled ) {
		if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'jmpai_monitor_denied', 'دسترسی غیرمجاز.' ); }
		if ( $enabled && 'sitekit' === JMPAI_GSC::source() ) { return new WP_Error( 'jmpai_monitor_sitekit', 'Site Kit تنها در نشست مدیر گزارش می‌دهد؛ پایش پس‌زمینه در این حالت فعال نیست.' ); }
		if ( $enabled && ! JMPAI_GSC::configured() ) { return new WP_Error( 'jmpai_monitor_config', 'ابتدا اتصال سرچ کنسول را تنظیم کنید.' ); }
		update_option( self::OPTION, (bool) $enabled, false ); self::sync();
		if ( $enabled && ! wp_next_scheduled( self::HOOK ) ) { return new WP_Error( 'jmpai_monitor_schedule', 'زمان‌بندی ثبت نشد؛ وضعیت WP-Cron را بررسی کنید.' ); }
		return true;
	}
	public static function run() {
		if ( 'direct' !== JMPAI_GSC::source() || ! wp_doing_cron() || ! self::enabled() || ! JMPAI_GSC::configured() || get_option( 'jmpai_update_pending' ) || get_option( 'jmpai_update_install_lock' ) ) { return; }
		// Best-effort duplicate worker suppression; archive hash prevents identical records.
		if ( get_transient( 'jmpai_gsc_monitor_lock' ) ) { return; }
		set_transient( 'jmpai_gsc_monitor_lock', 1, 180 );
		self::$running = true;
		try {
			$report = JMPAI_GSC::report( 28 );
			$saved = is_wp_error( $report ) ? $report : JMPAI_GSC_Reports::save( $report, '', 28 );
			$state = array( 'property_hash' => hash( 'sha256', JMPAI_GSC::property() ), 'time' => current_time( 'mysql' ), 'ok' => ! is_wp_error( $saved ) );
			if ( is_wp_error( $saved ) ) { $state['error'] = $saved->get_error_code(); }
			else { $state['report_id'] = $saved['id']; }
			update_option( 'jmpai_gsc_monitor_last', $state, false );
		} finally { self::$running = false; delete_transient( 'jmpai_gsc_monitor_lock' ); }
	}
	public static function last() {
		if ( 'direct' !== JMPAI_GSC::source() || ! current_user_can( 'manage_options' ) ) { return array(); }
		$s = get_option( 'jmpai_gsc_monitor_last', array() );
		return is_array( $s ) && ( $s['property_hash'] ?? '' ) === hash( 'sha256', JMPAI_GSC::property() ) ? $s : array();
	}
	public static function suggestions() {
		$s = self::last();
		// A failed refresh must not be presented as a fresh review queue.
		if ( empty( $s['ok'] ) || empty( $s['report_id'] ) ) { return array(); }
		$r = JMPAI_GSC_Reports::get( (int) $s['report_id'] );
		if ( ! $r || '' !== $r['page_url'] ) { return array(); }
		return array_slice( array_values( array_filter( $r['report']['rows'], function( $row ) { return in_array( $row['priority'] ?? '', array( 'high', 'medium' ), true ); } ) ), 0, 30 );
	}
}
