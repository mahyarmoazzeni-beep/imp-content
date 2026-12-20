<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * مدیریت دیتابیس افزونه.
 */
class JMPAI_DB {

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'jmpai_' . $name;
	}

	/**
	 * ساخت جداول.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		$history = self::table( 'history' );
		$queue   = self::table( 'queue' );
		$links   = self::table( 'links' );

		$sql_history = "CREATE TABLE {$history} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			content_type VARCHAR(20) NOT NULL DEFAULT 'article',
			title TEXT NOT NULL,
			payload LONGTEXT NULL,
			generated LONGTEXT NULL,
			seo_score INT(3) NOT NULL DEFAULT 0,
			post_id BIGINT(20) UNSIGNED NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'draft',
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY user_id (user_id),
			KEY post_id (post_id)
		) {$charset};";

		$sql_queue = "CREATE TABLE {$queue} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			content_type VARCHAR(20) NOT NULL DEFAULT 'article',
			title TEXT NOT NULL,
			payload LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			attempts INT(2) NOT NULL DEFAULT 0,
			result_post_id BIGINT(20) UNSIGNED NULL,
			error TEXT NULL,
			scheduled_at DATETIME NULL,
			next_run_at DATETIME NULL,
			last_provider VARCHAR(30) NULL,
			job_mode VARCHAR(30) NOT NULL DEFAULT 'generate',
			priority INT(3) NOT NULL DEFAULT 10,
			paused_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			processed_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY status (status),
			KEY next_run_at (next_run_at),
			KEY scheduled_at (scheduled_at),
			KEY job_mode (job_mode),
			KEY priority (priority)
		) {$charset};";

		$sql_links = "CREATE TABLE {$links} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT(20) UNSIGNED NOT NULL,
			url TEXT NOT NULL,
			title TEXT NOT NULL,
			post_type VARCHAR(20) NOT NULL DEFAULT 'post',
			excerpt TEXT NULL,
			keywords TEXT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY post_id (post_id)
		) {$charset};";

		$versions = self::table( 'content_versions' );
		$sql_versions = "CREATE TABLE {$versions} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			target_type VARCHAR(20) NOT NULL,
			target_id BIGINT(20) UNSIGNED NOT NULL,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			before_json LONGTEXT NOT NULL,
			after_json LONGTEXT NULL,
			changed_fields LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			finished_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY target (target_type,target_id),
			KEY created_at (created_at)
		) {$charset};";
		$gsc_reports = self::table( 'gsc_reports' );
		$sql_gsc_reports = "CREATE TABLE {$gsc_reports} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			property_hash CHAR(64) NOT NULL,
			report_hash CHAR(64) NOT NULL,
			page_url TEXT NOT NULL,
			window_days SMALLINT UNSIGNED NOT NULL,
			current_start DATE NOT NULL,
			current_end DATE NOT NULL,
			report_json LONGTEXT NOT NULL,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY report_hash (report_hash),
			KEY property_recent (property_hash,id)
		) {$charset};";
		dbDelta( $sql_gsc_reports );
		dbDelta( $sql_versions );
		dbDelta( $sql_history );
		dbDelta( $sql_queue );
		dbDelta( $sql_links );
	}

	/**
	 * افزودن رکورد تاریخچه.
	 */
	public static function add_history( $args ) {
		global $wpdb;
		$defaults = array(
			'user_id'      => get_current_user_id(),
			'content_type' => 'article',
			'title'        => '',
			'payload'      => '',
			'generated'    => '',
			'seo_score'    => 0,
			'post_id'      => null,
			'status'       => 'draft',
			'created_at'   => current_time( 'mysql' ),
		);
		$data = wp_parse_args( $args, $defaults );
		$wpdb->insert( self::table( 'history' ), $data );
		return $wpdb->insert_id;
	}

	public static function get_history( $user_id = null, $limit = 50 ) {
		global $wpdb;
		$t = self::table( 'history' );
		if ( $user_id ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d ORDER BY id DESC LIMIT %d", $user_id, $limit )
			);
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} ORDER BY id DESC LIMIT %d", $limit ) );
	}

	public static function get_history_item( $id ) {
		global $wpdb;
		$t = self::table( 'history' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
	}
}
