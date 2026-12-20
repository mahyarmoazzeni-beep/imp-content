<?php
/**
 * Plugin Name: iMP
 * Plugin URI:  https://promptall.ir
 * Description: موتور حرفه‌ای تولید و بهینه‌سازی مقاله، محصول و برگه با صف هیبریدی، سئوی سازگار با Yoast Premium، لینک‌سازی داخلی، تصاویر و جلوگیری از محتوای مشابه؛ با GapGPT، Gemini، OpenAI و DeepSeek/OpenModel.
 * Version: 22.7.3
 * Author:      Amir2v & امید قدسی زاده
 * Author URI:  https://promptall.ir
 * Text Domain: jmp-ai
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License:     GPL-2.0+
 *
 * طراحی و توسعه: امید قدسی زاده & Amir2v
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Polyfillهای سبک برای هاست‌هایی که افزونه mbstring فعال نیست.
 * وردپرس معمولاً روی UTF-8 اجرا می‌شود؛ این توابع از خطای Fatal جلوگیری می‌کنند.
 */
if ( ! function_exists( 'mb_strlen' ) ) {
	function mb_strlen( $string, $encoding = null ) {
		if ( preg_match_all( '/./us', (string) $string, $matches ) ) { return count( $matches[0] ); }
		return strlen( (string) $string );
	}
}
if ( ! function_exists( 'mb_substr' ) ) {
	function mb_substr( $string, $start, $length = null, $encoding = null ) {
		$chars = preg_split( '//u', (string) $string, -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $chars ) { return null === $length ? substr( (string) $string, $start ) : substr( (string) $string, $start, $length ); }
		$slice = null === $length ? array_slice( $chars, $start ) : array_slice( $chars, $start, $length );
		return implode( '', $slice );
	}
}
if ( ! function_exists( 'mb_strtolower' ) ) {
	function mb_strtolower( $string, $encoding = null ) { return strtolower( (string) $string ); }
}
if ( ! function_exists( 'mb_stripos' ) ) {
	function mb_stripos( $haystack, $needle, $offset = 0, $encoding = null ) { return stripos( (string) $haystack, (string) $needle, $offset ); }
}
if ( ! function_exists( 'mb_substr_count' ) ) {
	function mb_substr_count( $haystack, $needle, $encoding = null ) { return substr_count( (string) $haystack, (string) $needle ); }
}

define( 'JMPAI_VERSION', '22.7.3' );
define( 'JMPAI_FILE', __FILE__ );
define( 'JMPAI_PATH', plugin_dir_path( __FILE__ ) );
define( 'JMPAI_URL', plugin_dir_url( __FILE__ ) );
define( 'JMPAI_BASENAME', plugin_basename( __FILE__ ) );
define( 'JMPAI_DB_VERSION', '22.7.1' );

/**
 * بارگذار خودکار کلاس‌ها (PSR-ish).
 * نام کلاس: JMPAI_Image_Handler  ->  includes/class-jmpai-image-handler.php
 */
spl_autoload_register(
	function ( $class ) {
		if ( strpos( $class, 'JMPAI_' ) !== 0 ) {
			return;
		}
		$slug = strtolower( str_replace( '_', '-', substr( $class, 6 ) ) );
		$file = JMPAI_PATH . 'includes/class-jmpai-' . $slug . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * اجرای افزونه.
 */
final class JMPAI_Plugin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->boot();
	}

	private function boot() {
		// راه‌اندازی هسته‌ها.
		JMPAI_Settings::instance();
		JMPAI_Admin::instance();
		JMPAI_Updater::instance();
		JMPAI_Ajax::instance();
		JMPAI_Shortcode::instance();
		JMPAI_Queue::instance();
		JMPAI_Schema::instance();
		add_action( 'admin_post_jmpai_gsc_oauth_start', array( 'JMPAI_GSC_OAuth', 'start' ) );
		add_action( 'admin_post_jmpai_gsc_oauth_callback', array( 'JMPAI_GSC_OAuth', 'callback' ) );
		add_action( 'wp_ajax_jmpai_review_inspect', array( 'JMPAI_Serp_Review', 'ajax_inspect' ) );
		add_action( JMPAI_GSC_Monitor::HOOK, array( 'JMPAI_GSC_Monitor', 'run' ) );

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'jmp-ai', false, dirname( JMPAI_BASENAME ) . '/languages' );
	}

	public function enqueue_admin( $hook ) {
		// فقط در صفحات افزونه.
		if ( strpos( $hook, 'jmp-ai' ) === false ) {
			return;
		}
		wp_enqueue_media();

		wp_enqueue_style(
			'jmpai-admin',
			JMPAI_URL . 'assets/css/admin.css',
			array(),
			file_exists( JMPAI_PATH . 'assets/css/admin.css' ) ? filemtime( JMPAI_PATH . 'assets/css/admin.css' ) : JMPAI_VERSION
		);

		wp_enqueue_script(
			'jmpai-ai-client',
			JMPAI_URL . 'assets/js/ai-client.js',
			array( 'jquery' ),
			file_exists( JMPAI_PATH . 'assets/js/ai-client.js' ) ? filemtime( JMPAI_PATH . 'assets/js/ai-client.js' ) : JMPAI_VERSION,
			true
		);

		wp_enqueue_script(
			'jmpai-admin',
			JMPAI_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-util', 'jmpai-ai-client' ),
			file_exists( JMPAI_PATH . 'assets/js/admin.js' ) ? filemtime( JMPAI_PATH . 'assets/js/admin.js' ) : JMPAI_VERSION,
			true
		);

		wp_localize_script(
			'jmpai-admin',
			'JMPAI',
			array(
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'jmpai_nonce' ),
				'rest_root'  => esc_url_raw( rest_url() ),
				'site_url'   => home_url(),
				'has_woo'    => class_exists( 'WooCommerce' ),
				'has_yoast'  => defined( 'WPSEO_VERSION' ),
				'has_elementor' => defined( 'ELEMENTOR_VERSION' ),
				'i18n'       => array(
					'generating'  => __( 'در حال تولید…', 'jmp-ai' ),
					'scanning'    => __( 'در حال اسکن سایت…', 'jmp-ai' ),
					'error'       => __( 'خطایی رخ داد. دوباره تلاش کنید.', 'jmp-ai' ),
					'suggesting'  => __( 'در حال پیشنهاد موضوع…', 'jmp-ai' ),
					'no_title'    => __( 'لطفاً ابتدا یک عنوان یا موضوع وارد کنید.', 'jmp-ai' ),
					'confirm_pub' => __( 'محتوا منتشر شود؟', 'jmp-ai' ),
				),
			)
		);

		if ( false !== strpos( $hook, 'jmp-ai-serp-review' ) ) { wp_enqueue_script( 'jmpai-review', JMPAI_URL . 'assets/js/review.js', array( 'jmpai-admin' ), JMPAI_VERSION, true ); }

		// پیکربندی موتور AI سمت مرورگر (کلیدها برای استفاده از کانکشن خود کاربر).
		wp_localize_script( 'jmpai-ai-client', 'JMPAI_AI', self::ai_config() );
	}

	/**
	 * پیکربندی موتور AI برای مرورگر.
	 * چون فقط ادمین با دسترسی به این صفحه می‌رسد، کلیدها در اینجا قابل قبول است.
	 */
	public static function ai_config() {
		$s = JMPAI_Settings::get_all();
		return array(
			'primary_provider' => $s['primary_provider'],
			'keys'             => array(
				'gapgpt' => $s['gapgpt_keys'],
				'openai' => $s['openai_keys'],
				'gemini' => $s['gemini_keys'],
				'openmodel' => $s['openmodel_keys'] ?? '',
			),
			'models'           => array(
				'gapgpt' => $s['gapgpt_model'],
				'openai' => $s['openai_model'],
				'gemini' => $s['gemini_model'],
				'openmodel' => $s['openmodel_model'] ?? 'deepseek-chat',
			),
			'gapgpt_base'      => $s['gapgpt_base'],
			'openmodel_base'   => $s['openmodel_base'] ?? 'https://api.openmodel.ai/v1',
			'cors_proxy'       => $s['cors_proxy'],
			'allow_server'     => ! empty( $s['allow_server'] ),
			'connection_mode'  => $s['connection_mode'],
			'hybrid_review'     => ! empty( $s['hybrid_review_enabled'] ),
		);
	}
}

/**
 * فعال‌سازی: ساخت جداول.
 */
function jmpai_activate() {
	require_once JMPAI_PATH . 'includes/class-jmpai-db.php';
	JMPAI_DB::install();
	if ( ! wp_next_scheduled( 'jmpai_process_queue' ) ) {
		wp_schedule_event( time() + 60, 'jmpai_minute', 'jmpai_process_queue' );
	}
	add_option( 'jmpai_db_version', JMPAI_DB_VERSION );
}
register_activation_hook( __FILE__, 'jmpai_activate' );

function jmpai_deactivate() {
	wp_clear_scheduled_hook( JMPAI_GSC_Monitor::HOOK );
	wp_clear_scheduled_hook( 'jmpai_process_queue' );
	delete_transient( 'jmpai_queue_worker_lock' );
}
register_deactivation_hook( __FILE__, 'jmpai_deactivate' );

// زمان‌بندی سفارشی برای صف.
add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['jmpai_minute'] = array(
			'interval' => 60,
			'display'  => __( 'هر دقیقه (iMP)', 'jmp-ai' ),
		);
		return $s;
	}
);

// به‌روزرسانی دیتابیس در صورت تغییر نسخه.
add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'jmpai_db_version' ) !== JMPAI_DB_VERSION ) {
			require_once JMPAI_PATH . 'includes/class-jmpai-db.php';
			JMPAI_DB::install();
			update_option( 'jmpai_db_version', JMPAI_DB_VERSION );
		}
		JMPAI_GSC_Monitor::sync();
		// اگر افزونه بدون deactivate/activate به‌روزرسانی شد، Cron صف را خودترمیم کن.
		if ( ! wp_next_scheduled( 'jmpai_process_queue' ) ) {
			wp_schedule_event( time() + 60, 'jmpai_minute', 'jmpai_process_queue' );
		}
	},
	20
);

JMPAI_Plugin::instance();
