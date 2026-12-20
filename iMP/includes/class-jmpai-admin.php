<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * منوها و صفحات ادمین.
 */
class JMPAI_Admin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
	}

	public function menu() {
		add_menu_page(
			__( 'iMP', 'jmp-ai' ),
			__( 'iMP', 'jmp-ai' ),
			'edit_posts',
			'jmp-ai',
			array( $this, 'render_studio' ),
			'dashicons-superhero-alt',
			30
		);
		add_submenu_page( 'jmp-ai', __( 'استودیو تولید', 'jmp-ai' ), __( 'استودیو تولید', 'jmp-ai' ), 'edit_posts', 'jmp-ai', array( $this, 'render_studio' ) );
		add_submenu_page( 'jmp-ai', __( 'صف تولید', 'jmp-ai' ), __( 'صف تولید', 'jmp-ai' ), 'edit_posts', 'jmp-ai-queue', array( $this, 'render_queue' ) );
		add_submenu_page( 'jmp-ai', __( 'خوشه محتوایی', 'jmp-ai' ), __( 'خوشه محتوایی', 'jmp-ai' ), 'edit_posts', 'jmp-ai-cluster', array( $this, 'render_cluster' ) );
		add_submenu_page( 'jmp-ai', __( 'آپدیت محتوای قدیمی', 'jmp-ai' ), __( 'آپدیت محتوا', 'jmp-ai' ), 'edit_posts', 'jmp-ai-optimizer', array( $this, 'render_optimizer' ) );
		add_submenu_page( 'jmp-ai', __( 'استراتژی محتوایی', 'jmp-ai' ), __( 'استراتژی محتوایی', 'jmp-ai' ), 'edit_posts', 'jmp-ai-strategy', array( $this, 'render_strategy' ) );
		add_submenu_page( 'jmp-ai', __( 'تاریخچه', 'jmp-ai' ), __( 'تاریخچه', 'jmp-ai' ), 'edit_posts', 'jmp-ai-history', array( $this, 'render_history' ) );
		add_submenu_page( 'jmp-ai', 'سرچ کنسول', 'سرچ کنسول', 'manage_options', 'jmp-ai-gsc', array( $this, 'render_gsc' ) );
		add_submenu_page( 'jmp-ai', 'تاریخچه تغییرات محتوا', 'نسخه‌های محتوا', 'manage_options', 'jmp-ai-content-versions', array( $this, 'render_content_versions' ) );
		add_submenu_page( 'jmp-ai', __( 'تنظیمات', 'jmp-ai' ), __( 'تنظیمات', 'jmp-ai' ), 'manage_options', 'jmp-ai-settings', array( $this, 'render_settings' ) );
		JMPAI_Updater::instance()->menu();
	}

	public function render_studio() {
		include JMPAI_PATH . 'templates/studio.php';
	}

	public function render_queue() {
		$items = JMPAI_Queue::items();
		include JMPAI_PATH . 'templates/queue.php';
	}

	public function render_cluster() {
		include JMPAI_PATH . 'templates/cluster.php';
	}

	public function render_optimizer() {
		include JMPAI_PATH . 'templates/optimizer.php';
	}

	public function render_strategy() {
		include JMPAI_PATH . 'templates/strategy.php';
	}

	public function render_history() {
		$history = JMPAI_DB::get_history( null, 50 );
		include JMPAI_PATH . 'templates/history.php';
	}

	public function render_gsc() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'دسترسی غیرمجاز.' ); }
		$days = 28; $page_url = ''; $report = null; $saved = null; $archive = null; $archive_missing = false;
		if ( isset( $_POST['jmpai_gsc_run'] ) ) {
			check_admin_referer( 'jmpai_gsc_report' );
			$days = isset( $_POST['days'] ) && is_scalar( $_POST['days'] ) ? absint( $_POST['days'] ) : 0;
			$page_url = isset( $_POST['page_url'] ) && is_string( $_POST['page_url'] ) ? trim( wp_unslash( $_POST['page_url'] ) ) : '';
			$report = JMPAI_GSC::report( $days, $page_url );
			if ( is_array( $report ) && isset( $_POST['jmpai_gsc_save'] ) && '1' === $_POST['jmpai_gsc_save'] ) { $saved = JMPAI_GSC_Reports::save( $report, $page_url, $days ); }
		} elseif ( isset( $_GET['gsc_report_id'] ) && is_scalar( $_GET['gsc_report_id'] ) ) {
			$archive = JMPAI_GSC_Reports::get( absint( $_GET['gsc_report_id'] ) );
			if ( $archive ) { $report = $archive['report']; $days = $archive['days']; $page_url = $archive['page_url']; } else { $archive_missing = true; }
		}
		$archives = JMPAI_GSC_Reports::recent();
		include JMPAI_PATH . 'templates/gsc.php';
	}

	public function render_content_versions() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'دسترسی غیرمجاز.' ); }
		$versions = JMPAI_Content_Versions::recent();
		$selected = isset( $_GET['version_id'] ) && is_scalar( $_GET['version_id'] ) ? absint( $_GET['version_id'] ) : 0;
		$version = $selected ? JMPAI_Content_Versions::get( $selected ) : null;
		include JMPAI_PATH . 'templates/content-versions.php';
	}

	public function render_settings() {
		include JMPAI_PATH . 'templates/settings.php';
	}
}
