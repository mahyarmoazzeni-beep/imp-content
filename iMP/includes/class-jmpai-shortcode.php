<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * شورت‌کد نمایش استودیو در صفحه مجزا (فرانت).
 * استفاده: [jmp_ai_studio]
 */
class JMPAI_Shortcode {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'jmp_ai_studio', array( $this, 'render' ) );
	}

	public function render( $atts ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '<div class="jmpai-front-locked">' . esc_html__( 'برای استفاده از این بخش باید وارد شوید و دسترسی ویرایش داشته باشید.', 'jmp-ai' ) . '</div>';
		}

		// بارگذاری دارایی‌ها در فرانت.
		wp_enqueue_media();
		wp_enqueue_style( 'jmpai-admin', JMPAI_URL . 'assets/css/admin.css', array(), JMPAI_VERSION );
		wp_enqueue_script( 'jmpai-ai-client', JMPAI_URL . 'assets/js/ai-client.js', array( 'jquery' ), JMPAI_VERSION, true );
		wp_enqueue_script( 'jmpai-admin', JMPAI_URL . 'assets/js/admin.js', array( 'jquery', 'wp-util', 'jmpai-ai-client' ), JMPAI_VERSION, true );
		wp_localize_script(
			'jmpai-admin',
			'JMPAI',
			array(
				'ajax_url'  => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'jmpai_nonce' ),
				'site_url'  => home_url(),
				'has_woo'   => class_exists( 'WooCommerce' ),
				'i18n'      => array(
					'generating' => __( 'در حال تولید…', 'jmp-ai' ),
					'scanning'   => __( 'در حال اسکن سایت…', 'jmp-ai' ),
					'error'      => __( 'خطایی رخ داد.', 'jmp-ai' ),
					'suggesting' => __( 'در حال پیشنهاد موضوع…', 'jmp-ai' ),
					'no_title'   => __( 'لطفاً ابتدا یک عنوان یا موضوع وارد کنید.', 'jmp-ai' ),
					'confirm_pub' => __( 'محتوا منتشر شود؟', 'jmp-ai' ),
				),
			)
		);
		wp_localize_script( 'jmpai-ai-client', 'JMPAI_AI', JMPAI_Plugin::ai_config() );

		ob_start();
		echo '<div class="jmpai-front-wrap">';
		include JMPAI_PATH . 'templates/studio.php';
		echo '</div>';
		return ob_get_clean();
	}
}
