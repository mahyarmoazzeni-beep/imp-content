<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Immutable, explicitly saved Search Console report snapshots. No OAuth secrets are stored. */
class JMPAI_GSC_Reports {
	const MAX_JSON_BYTES = 4194304;
	private static function table() { return JMPAI_DB::table( 'gsc_reports' ); }
	private static function property_key() { return hash( 'sha256', 'sitekit' === JMPAI_GSC::source() ? 'sitekit|' . get_current_user_id() . '|' . JMPAI_GSC::property() : JMPAI_GSC::property() ); }
	private static function allowed() { return current_user_can( 'manage_options' ) && '' !== JMPAI_GSC::property() && ( 'sitekit' !== JMPAI_GSC::source() || JMPAI_Site_Kit::can_read() ); }

	/** A content hash makes identical snapshots idempotent; changed data creates a new record. */
	public static function save( $report, $page, $days ) {
		global $wpdb;
		if ( ! self::allowed() && ! ( class_exists( 'JMPAI_GSC_Monitor' ) && JMPAI_GSC_Monitor::in_context() && '' !== JMPAI_GSC::property() ) ) { return new WP_Error( 'jmpai_gsc_archive_forbidden', 'دسترسی غیرمجاز.' ); }
		if ( ! in_array( $days, array( 7, 28, 90 ), true ) || ( '' !== $page && ! JMPAI_GSC::valid_page( $page ) ) || ! is_array( $report ) || ! isset( $report['periods']['current']['startDate'], $report['periods']['current']['endDate'], $report['periods']['previous']['startDate'], $report['periods']['previous']['endDate'], $report['rows'], $report['current_count'], $report['previous_count'] ) || ! is_array( $report['rows'] ) || count( $report['rows'] ) > 2 * JMPAI_GSC::ROW_LIMIT ) {
			return new WP_Error( 'jmpai_gsc_archive_invalid', 'گزارش برای ذخیره معتبر نیست.' );
		}
		// Only server-generated report fields are accepted from the admin flow; no raw HTTP responses.
		$data = array( 'periods' => $report['periods'], 'rows' => $report['rows'], 'current_count' => (int) $report['current_count'], 'previous_count' => (int) $report['previous_count'] );
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || strlen( $json ) > self::MAX_JSON_BYTES ) { return new WP_Error( 'jmpai_gsc_archive_size', 'حجم گزارش برای ذخیره بیش از حد مجاز است.' ); }
		$hash = hash( 'sha256', self::property_key() . '|' . $days . '|' . $page . '|' . $json );
		$lookup = $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE report_hash = %s AND property_hash = %s', $hash, self::property_key() );
		$existing = (int) $wpdb->get_var( $lookup );
		if ( $existing ) { return array( 'id' => $existing, 'duplicate' => true ); }
		$result = $wpdb->insert( self::table(), array( 'property_hash' => self::property_key(), 'report_hash' => $hash, 'page_url' => $page, 'window_days' => $days, 'current_start' => $data['periods']['current']['startDate'], 'current_end' => $data['periods']['current']['endDate'], 'report_json' => $json, 'user_id' => get_current_user_id(), 'created_at' => current_time( 'mysql' ) ), array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' ) );
		if ( false !== $result && $wpdb->insert_id ) { return array( 'id' => (int) $wpdb->insert_id, 'duplicate' => false ); }
		// A simultaneous identical save can hit the UNIQUE index; return the existing snapshot.
		$existing = (int) $wpdb->get_var( $lookup );
		return $existing ? array( 'id' => $existing, 'duplicate' => true ) : new WP_Error( 'jmpai_gsc_archive_failed', 'ذخیره گزارش ناموفق بود. گزارش دریافتی همچنان قابل مشاهده است.' );
	}

	public static function recent() {
		global $wpdb;
		if ( ! self::allowed() ) { return array(); }
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id,page_url,window_days,current_start,current_end,user_id,created_at FROM ' . self::table() . ' WHERE property_hash = %s ORDER BY id DESC LIMIT 50', self::property_key() ) );
	}

	public static function get( $id ) {
		global $wpdb;
		if ( ! self::allowed() || $id <= 0 ) { return null; }
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id,page_url,window_days,report_json,created_at FROM ' . self::table() . ' WHERE id = %d AND property_hash = %s', $id, self::property_key() ) );
		if ( ! $row ) { return null; }
		$data = json_decode( $row->report_json, true );
		if ( ! is_array( $data ) || ! isset( $data['periods'], $data['rows'], $data['current_count'], $data['previous_count'] ) ) { return null; }
		return array( 'id' => (int) $row->id, 'page_url' => $row->page_url, 'days' => (int) $row->window_days, 'created_at' => $row->created_at, 'report' => $data );
	}
}
