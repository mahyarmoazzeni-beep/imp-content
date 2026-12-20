<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * صف هیبریدی تولید و انتشار.
 * هر بار فقط یک آیتم پردازش می‌شود؛ خطاها سه دقیقه بعد تکرار می‌شوند.
 */
class JMPAI_Queue {
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) { self::$instance = new self(); }
		return self::$instance;
	}

	private function __construct() {
		add_action( 'jmpai_process_queue', array( $this, 'process' ) );
	}

	public static function add( $cfg, $offset_minutes = 0 ) {
		global $wpdb;
		$offset_minutes = max( 0, (int) $offset_minutes );
		$next_run = wp_date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + ( $offset_minutes * MINUTE_IN_SECONDS ) );
		$publish_at = self::normalize_datetime( $cfg['publish_at'] ?? '' );
		$job_mode = ! empty( $cfg['prepared_data'] ) ? 'publish' : 'generate';
		$wpdb->insert( JMPAI_DB::table( 'queue' ), array(
			'user_id' => get_current_user_id(),
			'content_type' => $cfg['content_type'] ?? 'article',
			'title' => sanitize_text_field( $cfg['title'] ?? '' ),
			'payload' => wp_json_encode( $cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'status' => 'pending',
			'attempts' => 0,
			'scheduled_at' => $publish_at ?: null,
			'next_run_at' => $next_run,
			'last_provider' => '',
			'job_mode' => $job_mode,
			'priority' => isset( $cfg['priority'] ) ? (int) $cfg['priority'] : ( 'publish' === $job_mode ? 1 : 10 ),
			'created_at' => current_time( 'mysql' ),
		) );
		return (int) $wpdb->insert_id;
	}

	public static function items( $limit = 100 ) {
		global $wpdb;
		$t = JMPAI_DB::table( 'queue' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} ORDER BY id DESC LIMIT %d", max( 1, (int) $limit ) ) );
	}

	public static function control( $id, $action ) {
		global $wpdb;
		$t = JMPAI_DB::table( 'queue' );
		$id = absint( $id );
		if ( ! $id ) { return false; }
		switch ( $action ) {
			case 'delete':
				return false !== $wpdb->delete( $t, array( 'id' => $id ), array( '%d' ) );
			case 'pause':
				return false !== $wpdb->update( $t, array( 'status' => 'paused', 'paused_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
			case 'resume':
				return false !== $wpdb->update( $t, array( 'status' => 'pending', 'paused_at' => null, 'next_run_at' => current_time( 'mysql' ), 'error' => '' ), array( 'id' => $id ) );
			case 'retry':
				return false !== $wpdb->update( $t, array( 'status' => 'pending', 'attempts' => 0, 'next_run_at' => current_time( 'mysql' ), 'error' => '', 'paused_at' => null ), array( 'id' => $id ) );
		}
		return false;
	}

	private static function normalize_datetime( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) { return ''; }
		$raw = str_replace( 'T', ' ', $raw );
		$ts = strtotime( $raw );
		return $ts ? wp_date( 'Y-m-d H:i:s', $ts ) : '';
	}

	private function retry_or_fail( $item, $message ) {
		global $wpdb;
		$t = JMPAI_DB::table( 'queue' );
		$attempts = max( 1, (int) $item->attempts );
		$max_attempts = (int) JMPAI_Settings::get( 'queue_max_attempts', 3 );
		if ( $attempts >= $max_attempts ) {
			$wpdb->update( $t, array( 'status' => 'failed', 'error' => sanitize_textarea_field( $message ), 'processed_at' => current_time( 'mysql' ) ), array( 'id' => $item->id ) );
			return;
		}
		$next = wp_date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + ( (int) JMPAI_Settings::get( 'queue_retry_minutes', 3 ) * MINUTE_IN_SECONDS ) );
		$wpdb->update( $t, array( 'status' => 'pending', 'error' => sanitize_textarea_field( $message ), 'next_run_at' => $next ), array( 'id' => $item->id ) );
	}

	public function process() {
		// Do not start a queued job while files are being replaced or a recovery is pending.
		if ( get_option( 'jmpai_update_pending' ) || get_option( 'jmpai_update_install_lock' ) ) {
			return;
		}
		// جلوگیری از اجرای هم‌زمان دو Worker توسط WP-Cron یا درخواست‌های موازی.
		if ( get_transient( 'jmpai_queue_worker_lock' ) ) {
			return;
		}
		set_transient( 'jmpai_queue_worker_lock', 1, 55 );

		global $wpdb;
		$t = JMPAI_DB::table( 'queue' );
		$now = current_time( 'mysql' );
		$item = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE status='pending' AND (next_run_at IS NULL OR next_run_at='0000-00-00 00:00:00' OR next_run_at<=%s) ORDER BY priority ASC,id ASC LIMIT 1",
			$now
		) );
		if ( ! $item ) { delete_transient( 'jmpai_queue_worker_lock' ); return; }

		$wpdb->update( $t, array( 'status' => 'processing', 'attempts' => (int) $item->attempts + 1, 'error' => '' ), array( 'id' => $item->id ) );
		$cfg = json_decode( $item->payload, true );
		if ( ! is_array( $cfg ) ) { $cfg = array(); }
		$publish_at = self::normalize_datetime( $cfg['publish_at'] ?? $item->scheduled_at ?? '' );
		$status = $publish_at ? ( strtotime( $publish_at ) > current_time( 'timestamp' ) ? 'future' : 'publish' ) : 'draft';

		if ( ! empty( $cfg['prepared_data'] ) && is_array( $cfg['prepared_data'] ) ) {
			$data = $cfg['prepared_data'];
		} else {
			$unique = JMPAI_Site_Scanner::duplicate_blocker( $cfg['title'] ?? '', (int) $item->id );
			if ( is_wp_error( $unique ) ) {
				$wpdb->update( $t, array( 'status' => 'failed', 'error' => sanitize_textarea_field( $unique->get_error_message() ), 'processed_at' => current_time( 'mysql' ) ), array( 'id' => $item->id ) );
				delete_transient( 'jmpai_queue_worker_lock' );
				return;
			}
			$data = JMPAI_Generator::generate( $cfg );
			if ( is_wp_error( $data ) ) { $this->retry_or_fail( $item, $data->get_error_message() ); delete_transient( 'jmpai_queue_worker_lock' ); return; }
		}
		if ( $publish_at ) { $data['_scheduled_at'] = $publish_at; }
		if ( ! empty( $cfg['post_type'] ) ) { $data['_post_type'] = sanitize_key( $cfg['post_type'] ); }
		if ( ! empty( $cfg['use_elementor'] ) ) { $data['_use_elementor'] = 1; }
		$images = ( ! empty( $cfg['prepared_images'] ) && is_array( $cfg['prepared_images'] ) ) ? $cfg['prepared_images'] : array();
		$saved = JMPAI_Generator::save( $data, $status, $images );
		if ( is_wp_error( $saved ) ) { $this->retry_or_fail( $item, $saved->get_error_message() ); delete_transient( 'jmpai_queue_worker_lock' ); return; }

		$provider = is_array( $data ) ? sanitize_text_field( $data['_provider'] ?? '' ) : '';
		$wpdb->update( $t, array(
			'status' => 'done',
			'result_post_id' => $saved['post_id'],
			'last_provider' => $provider,
			'processed_at' => current_time( 'mysql' ),
		), array( 'id' => $item->id ) );

		if ( ! empty( $cfg['cluster']['id'] ) && class_exists( 'JMPAI_Cluster' ) ) {
			JMPAI_Cluster::register_post( $cfg['cluster']['id'], $cfg['cluster'], $saved['post_id'] );
		}
		delete_transient( 'jmpai_queue_worker_lock' );
	}
}
