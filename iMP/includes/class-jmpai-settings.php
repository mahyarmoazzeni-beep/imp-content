<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * مدیریت تنظیمات افزونه.
 */
class JMPAI_Settings {

	private static $instance = null;
	const OPTION = 'jmpai_settings';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	public static function defaults() {
		return array(
			// ارائه‌دهنده‌ها.
			'primary_provider' => 'gapgpt',
			'gapgpt_keys'      => '',
			'gapgpt_base'      => 'https://api.gapgpt.app/v1',
			'gapgpt_model'     => 'gpt-4o',
			'openai_keys'      => '',
			'openai_model'     => 'gpt-4o',
			'gemini_keys'      => '',
			'gemini_model'     => 'gemini-2.5-flash',
			'openmodel_keys'   => '',
			'openmodel_base'   => 'https://api.openmodel.ai/v1',
			'openmodel_model'  => 'deepseek-chat',
			// برند و لحن.
			'brand_name'       => '',
			'brand_tone'       => 'professional', // professional|shop|friendly|expert
			'banned_words'     => '',
			'competitive_adv'  => '',
			// تصویر.
			'webp_quality'     => 80,
			'enable_webp'      => 1,
			// لینک‌دهی خارجی فقط ویکی‌پدیا.
			'external_wiki_only' => 1,
			// حالت اتصال.
			'connection_mode'  => 'browser', // browser = اتصال تعاملی از مرورگر؛ صف همیشه از اتصال سرور و مسیرهای جایگزین استفاده می‌کند.
			'cors_proxy'       => '',
			'allow_server'     => 1,
			// جلوگیری از محتوای موازی و تنظیمات صف.
			'duplicate_threshold' => 78,
			'queue_retry_minutes' => 3,
			'queue_max_attempts'  => 3,
			// بازبینی ترکیبی با همه ارائه‌دهنده‌های فعال پس از تولید/تحلیل.
			'hybrid_review_enabled' => 0,
		);
	}

	public static function get_all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( $saved, self::defaults() );
	}

	public static function get( $key, $fallback = '' ) {
		$all = self::get_all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $fallback;
	}

	public function register() {
		register_setting(
			'jmpai_settings_group',
			self::OPTION,
			array( 'sanitize_callback' => array( $this, 'sanitize' ) )
		);
	}

	public function sanitize( $input ) {
		$out = self::get_all();
		$text_fields = array( 'primary_provider', 'gapgpt_base', 'gapgpt_model', 'openai_model', 'gemini_model', 'openmodel_base', 'openmodel_model', 'brand_name', 'brand_tone', 'connection_mode' );
		foreach ( $text_fields as $f ) {
			if ( isset( $input[ $f ] ) ) {
				$out[ $f ] = sanitize_text_field( $input[ $f ] );
			}
		}
		$textarea_fields = array( 'gapgpt_keys', 'openai_keys', 'gemini_keys', 'openmodel_keys', 'banned_words', 'competitive_adv' );
		foreach ( $textarea_fields as $f ) {
			if ( isset( $input[ $f ] ) ) {
				$out[ $f ] = sanitize_textarea_field( $input[ $f ] );
			}
		}
		$out['webp_quality']       = isset( $input['webp_quality'] ) ? max( 10, min( 100, (int) $input['webp_quality'] ) ) : 80;
		$out['enable_webp']        = empty( $input['enable_webp'] ) ? 0 : 1;
		$out['external_wiki_only'] = empty( $input['external_wiki_only'] ) ? 0 : 1;
		$out['cors_proxy']         = isset( $input['cors_proxy'] ) ? esc_url_raw( trim( $input['cors_proxy'] ), array( 'http', 'https' ) ) : '';
		// اجازه می‌دهیم {url} در پروکسی باقی بماند (esc_url_raw آن را حذف نمی‌کند چون encode می‌شود)؛ بازگردانی:
		if ( isset( $input['cors_proxy'] ) && strpos( $input['cors_proxy'], '{url}' ) !== false ) {
			$out['cors_proxy'] = trim( $input['cors_proxy'] );
		}
		$out['allow_server']       = empty( $input['allow_server'] ) ? 0 : 1;
		$out['duplicate_threshold'] = isset( $input['duplicate_threshold'] ) ? max( 55, min( 95, (int) $input['duplicate_threshold'] ) ) : 78;
		$out['queue_retry_minutes'] = isset( $input['queue_retry_minutes'] ) ? max( 1, min( 30, (int) $input['queue_retry_minutes'] ) ) : 3;
		$out['queue_max_attempts'] = isset( $input['queue_max_attempts'] ) ? max( 1, min( 10, (int) $input['queue_max_attempts'] ) ) : 3;
		$out['hybrid_review_enabled'] = empty( $input['hybrid_review_enabled'] ) ? 0 : 1;
		return $out;
	}
}
