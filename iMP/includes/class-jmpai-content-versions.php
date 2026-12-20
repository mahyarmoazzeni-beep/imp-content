<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Snapshot selected stored content fields before and after each optimizer attempt. */
class JMPAI_Content_Versions {
	const MAX_JSON_BYTES = 4194304;

	private static function table() { return JMPAI_DB::table( 'content_versions' ); }

	public static function can_edit( $type, $id ) {
		return $id > 0 && in_array( $type, array( 'post', 'category' ), true ) && current_user_can( 'category' === $type ? 'edit_term' : 'edit_post', $id );
	}

	/** Allowlisted fields only: never record provider settings, API keys or request payloads. */
	public static function snapshot( $type, $id ) {
		if ( ! self::can_edit( $type, $id ) ) { return new WP_Error( 'jmpai_version_forbidden', 'دسترسی به محتوای تاریخچه مجاز نیست.' ); }
		if ( 'category' === $type ) {
			$object = get_term( $id );
			if ( ! $object || is_wp_error( $object ) ) { return new WP_Error( 'jmpai_version_missing', 'دسته‌بندی پیدا نشد.' ); }
			$data = array( 'title' => (string) $object->name, 'content' => (string) $object->description );
			$keys = array( '_yoast_wpseo_focuskw', 'rank_math_focus_keyword', '_yoast_wpseo_metadesc', 'rank_math_description', 'jmpai_content_excerpt', 'jmpai_layout_suggestions', '_jmpai_related_keywords' );
			foreach ( $keys as $key ) { $data[ $key ] = get_term_meta( $id, $key, true ); }
		} else {
			$object = get_post( $id );
			if ( ! $object ) { return new WP_Error( 'jmpai_version_missing', 'محتوا پیدا نشد.' ); }
			$data = array( 'title' => (string) $object->post_title, 'content' => (string) $object->post_content, 'excerpt' => (string) $object->post_excerpt );
			$keys = array( '_yoast_wpseo_focuskw', 'rank_math_focus_keyword', '_aioseo_keywords', '_yoast_wpseo_metadesc', 'rank_math_description', '_jmpai_layout_suggestions', '_yoast_wpseo_focuskeywords', '_jmpai_related_keywords', '_thumbnail_id', '_product_image_gallery', '_jmpai_article_gallery_ids' );
			foreach ( $keys as $key ) { $data[ $key ] = get_post_meta( $id, $key, true ); }
		}
		return $data;
	}

	public static function changed_fields( $before, $after ) {
		$changed = array();
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $key ) {
			if ( ! array_key_exists( $key, $before ) || ! array_key_exists( $key, $after ) || $before[ $key ] !== $after[ $key ] ) { $changed[] = $key; }
		}
		return $changed;
	}

	private static function encode( $data ) {
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $json ) && strlen( $json ) <= self::MAX_JSON_BYTES ? $json : false;
	}

	/** Record a durable before snapshot; do not mutate content if it cannot be saved. */
	public static function run( $type, $id, $callback ) {
		global $wpdb;
		$before = self::snapshot( $type, $id );
		if ( is_wp_error( $before ) ) { return $before; }
		$encoded = self::encode( $before );
		if ( false === $encoded ) { return new WP_Error( 'jmpai_version_too_large', 'نسخه قبل از تغییر قابل ثبت نیست؛ محتوا تغییر نکرد.' ); }
		$inserted = $wpdb->insert( self::table(), array( 'target_type' => $type, 'target_id' => $id, 'user_id' => get_current_user_id(), 'status' => 'pending', 'before_json' => $encoded, 'created_at' => current_time( 'mysql' ) ), array( '%s', '%d', '%d', '%s', '%s', '%s' ) );
		$version_id = (int) $wpdb->insert_id;
		if ( ! $inserted || ! $version_id ) { return new WP_Error( 'jmpai_version_save_failed', 'ثبت نسخه قبل ناموفق بود؛ محتوا تغییر نکرد.' ); }
		$result = false;
		$finished = false;
		try {
			$result = call_user_func( $callback );
		} finally {
			// Failed operations can leave partial changes. Observe actual stored state even on error.
			$after = self::snapshot( $type, $id );
			if ( ! is_wp_error( $after ) ) {
				$after_json = self::encode( $after );
				$changed = self::changed_fields( $before, $after );
				$status = ! $result || is_wp_error( $result ) ? 'failed' : ( $changed ? 'changed' : 'unchanged' );
				if ( false !== $after_json ) {
					$finished = false !== $wpdb->update( self::table(), array( 'after_json' => $after_json, 'changed_fields' => wp_json_encode( $changed ), 'status' => $status, 'finished_at' => current_time( 'mysql' ) ), array( 'id' => $version_id ), array( '%s', '%s', '%s', '%s' ), array( '%d' ) );
				}
			}
		}
		if ( ! $finished ) {
			$warning = 'ثبت نسخه بعد کامل نشد. ممکن است تغییرات ذخیره شده باشند؛ پیش از تکرار عملیات، محتوا و تاریخچه را بررسی کنید.';
			if ( ! is_array( $result ) ) { return new WP_Error( 'jmpai_version_incomplete', $warning ); }
			$result['notice'] = trim( ( $result['notice'] ?? '' ) . ' ' . $warning );
		}
		if ( is_array( $result ) ) { $result['version_id'] = $version_id; }
		return $result;
	}

	/** Admin-only audit view. The specific target must still be editable. */
	public static function recent() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) { return array(); }
		$rows = $wpdb->get_results( 'SELECT id, target_type, target_id, user_id, status, changed_fields, created_at, finished_at FROM ' . self::table() . ' ORDER BY id DESC LIMIT 50' );
		return array_values( array_filter( (array) $rows, function( $row ) { return self::can_edit( $row->target_type, (int) $row->target_id ); } ) );
	}

	public static function get( $id ) {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || $id <= 0 ) { return null; }
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
		return $row && self::can_edit( $row->target_type, (int) $row->target_id ) ? $row : null;
	}
}
