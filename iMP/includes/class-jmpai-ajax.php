<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * مدیریت تمام درخواست‌های AJAX.
 */
class JMPAI_Ajax {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$actions = array( 'suggest_titles', 'scan_site', 'generate', 'save', 'upload_image', 'add_queue', 'get_history', 'restore_history', 'cluster_plan', 'cluster_enqueue', 'opt_candidates', 'opt_analyze', 'opt_apply', 'strategy_analyze', 'build_prompt', 'search_content', 'server_complete', 'finalize', 'prepare_suggest', 'prepare_cluster', 'prepare_optimize', 'prepare_strategy', 'test_connection', 'get_categories', 'prepare_image_alt', 'prepare_image_prompts', 'prepare_repair', 'prepare_hybrid_review', 'queue_control', 'opt_local_analyze', 'opt_finalize', 'cluster_local_plan', 'prepare_template_review', 'save_custom_template', 'delete_custom_template', 'get_custom_templates', 'jet_post_types', 'prepare_jet_repair', 'save_jet_repair', 'clear_jet_repair' );
		foreach ( $actions as $a ) {
			add_action( 'wp_ajax_jmpai_' . $a, array( $this, $a ) );
		}
	}

	private function guard() {
		if ( ! check_ajax_referer( 'jmpai_nonce', 'nonce', false ) || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'jmp-ai' ) ), 403 );
		}
	}

	/**
	 * پیشنهاد عناوین.
	 */
	public function suggest_titles() {
		$this->guard();
		$title = sanitize_text_field( $_POST['title'] ?? '' );
		$type  = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
		$links = JMPAI_Site_Scanner::relevant_links( $title ?: '', 15 );
		list( $sys, $user ) = JMPAI_Prompt_Builder::title_suggestions( $title, $links, $type );

		$client = new JMPAI_AI_Client();
		$res    = $client->complete( $sys, $user, array( 'json' => true, 'max_tokens' => 1024, 'timeout' => 150, 'retries' => 0, 'task' => 'strategy', 'direct_curl' => true ) );
		if ( ! $res['success'] ) {
			wp_send_json_error( array( 'message' => $res['error'] ) );
		}
		$suggestions = JMPAI_AI_Client::extract_suggestions( $res['content'] );
		wp_send_json_success( array( 'suggestions' => $suggestions ) );
	}

	/**
	 * اسکن سایت.
	 */
	public function scan_site() {
		$this->guard();
		$result = JMPAI_Site_Scanner::scan();
		wp_send_json_success( array(
			'count'     => $result['count'],
			'last_scan' => JMPAI_Site_Scanner::last_scan(),
			'message'   => sprintf( __( '%d لینک با موفقیت اسکن شد.', 'jmp-ai' ), $result['count'] ),
		) );
	}

	/**
	 * تولید محتوا (پیش‌نمایش).
	 */
	public function generate() {
		$this->guard();
		$cfg = $this->sanitize_cfg( $_POST );

		// اگر قالب از نوع محصول است، نوع محتوا را هماهنگ کن.
		if ( ! empty( $cfg['template'] ) && class_exists( 'JMPAI_Templates' ) ) {
			if ( 'product' === JMPAI_Templates::type_of( $cfg['template'] ) ) {
				$cfg['content_type'] = 'product';
			}
		}

		// جلوگیری قطعی از تولید موضوع مشابه با محتوای سایت یا آیتم‌های فعال صف.
		$dupes = JMPAI_Site_Scanner::find_duplicates( $cfg['title'] ?? '' );
		$unique = JMPAI_Site_Scanner::duplicate_blocker( $cfg['title'] ?? '' );
		if ( is_wp_error( $unique ) ) {
			wp_send_json_error( array( 'message' => $unique->get_error_message(), 'duplicates' => $dupes, 'code' => 'duplicate_topic' ) );
		}
		$data  = JMPAI_Generator::generate( $cfg );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'message' => $data->get_error_message() ) );
		}
		wp_send_json_success( array( 'data' => $data, 'duplicates' => $dupes ) );
	}

	/**
	 * ذخیره/انتشار.
	 */
	public function save() {
		$this->guard();
		$data   = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true );
		$status = in_array( $_POST['status'] ?? 'draft', array( 'draft', 'publish', 'future' ), true ) ? $_POST['status'] : 'draft';
		$images = json_decode( wp_unslash( $_POST['images'] ?? '[]' ), true );
		$targeted = $this->get_targeted_links( $_POST );
		if ( ! empty( $targeted ) ) {
			$data['_targeted'] = $targeted;
		}
		$selected_terms = json_decode( wp_unslash( $_POST['selected_terms'] ?? '[]' ), true );
		if ( is_array( $selected_terms ) ) {
			$data['_selected_terms'] = array_map( 'absint', $selected_terms );
		}
		$data['_create_category'] = sanitize_text_field( $_POST['create_category'] ?? '' );
		// مقادیر فیلدهای سفارشی JetEngine (پس از ویرایش کاربر در پیش‌نمایش).
		$jet_values = json_decode( wp_unslash( $_POST['jet_values'] ?? '{}' ), true );
		if ( is_array( $jet_values ) && ! empty( $jet_values ) ) {
			$data['_jet_values'] = $jet_values;
		}
		$data['_jet_post_type'] = sanitize_key( $_POST['jet_post_type'] ?? '' );
		// لینک‌دهی خودکار (پیش‌فرض روشن)؛ اگر کاربر خاموش کرده باشد فقط لینک‌های دستی/هدفمند اعمال می‌شوند.
		$data['_auto_link'] = isset( $_POST['auto_link'] ) ? ( ! empty( $_POST['auto_link'] ) ? 1 : 0 ) : 1;
		$scheduled_at = sanitize_text_field( $_POST['scheduled_at'] ?? '' );
		if ( $scheduled_at ) {
			$data['_scheduled_at'] = $scheduled_at;
		}

		// HTML دقیق همان پیش‌نمایش قابل ویرایش را جداگانه بگیر تا هنگام JSON/ذخیره،
		// نسخه بدون لینک یا نسخه قدیمی state جایگزین آن نشود.
		$final_html = wp_unslash( $_POST['final_content_html'] ?? '' );
		if ( is_string( $final_html ) && trim( $final_html ) !== '' ) {
			$data['_final_content_html'] = $final_html;
		}

		if ( empty( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'داده‌ای برای ذخیره نیست.', 'jmp-ai' ) ) );
		}
		$result = JMPAI_Generator::save( $data, $status, is_array( $images ) ? $images : array() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * درج تصویر آپلودی کاربر در کتابخانه (با WebP).
	 */
	public function upload_image() {
		$this->guard();
		$data_uri = wp_unslash( $_POST['image'] ?? '' );
		$alt      = sanitize_text_field( $_POST['alt'] ?? '' );
		$res      = JMPAI_Image_Handler::sideload( $data_uri, $alt );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		wp_send_json_success( array( 'attachment_id' => $res['id'], 'url' => $res['url'] ) );
	}

	/**
	 * افزودن به صف.
	 */
	public function add_queue() {
		$this->guard();

		// حالت ۱: ارسال محتوای آماده از مرحله آخر استودیو به صف زمان‌بندی.
		$prepared = json_decode( wp_unslash( $_POST['prepared_data'] ?? '' ), true );
		if ( is_array( $prepared ) && ! empty( $prepared['title'] ) ) {
			$type = ( ! empty( $prepared['_type'] ) && 'product' === $prepared['_type'] ) ? 'product' : 'article';
			$images = json_decode( wp_unslash( $_POST['images'] ?? '[]' ), true );
			$prepared['_targeted'] = $this->get_targeted_links( $_POST );
			$selected_terms = json_decode( wp_unslash( $_POST['selected_terms'] ?? '[]' ), true );
			$prepared['_selected_terms'] = is_array( $selected_terms ) ? array_values( array_filter( array_map( 'absint', $selected_terms ) ) ) : array();
			$prepared['_create_category'] = sanitize_text_field( $_POST['create_category'] ?? '' );
			$final_html = wp_unslash( $_POST['final_content_html'] ?? '' );
			if ( is_string( $final_html ) && trim( $final_html ) !== '' ) { $prepared['_final_content_html'] = $final_html; }
			$cfg = array(
				'content_type'   => $type,
				'post_type'      => sanitize_key( $prepared['_post_type'] ?? ( 'product' === $type ? 'product' : 'post' ) ),
				'use_elementor'  => ! empty( $prepared['_use_elementor'] ) ? 1 : 0,
				'title'          => sanitize_text_field( $prepared['title'] ),
				'prepared_data'  => $prepared,
				'prepared_images'=> is_array( $images ) ? $images : array(),
				'publish_at'     => sanitize_text_field( $_POST['publish_at'] ?? '' ),
				'queue_source'   => 'studio',
			);
			$id = JMPAI_Queue::add( $cfg );
			wp_send_json_success( array( 'queued' => 1, 'id' => $id, 'items' => JMPAI_Queue::items() ) );
		}

		// حالت ۲: افزودن گروهی از صفحه صف. هر خط می‌تواند با نوع شروع شود:
		// article|عنوان، product|عنوان، page|عنوان، یا فقط عنوان با نوع پیش‌فرض انتخاب‌شده.
		$lines = array_filter( array_map( 'trim', explode( "\n", wp_unslash( $_POST['titles'] ?? '' ) ) ) );
		$default_type = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product', 'page' ), true ) ? $_POST['content_type'] : 'article';
		$publish_at = sanitize_text_field( $_POST['publish_at'] ?? '' );
		$ids = array();
		$blocked = array();
		foreach ( $lines as $index => $line ) {
			$type = $default_type;
			$title = $line;
			if ( preg_match( '/^(article|post|product|page|مقاله|محصول|برگه)\s*[|:،-]\s*(.+)$/iu', $line, $m ) ) {
				$raw_type = strtolower( $m[1] );
				$title = trim( $m[2] );
				if ( in_array( $raw_type, array( 'product', 'محصول' ), true ) ) { $type = 'product'; }
				elseif ( in_array( $raw_type, array( 'page', 'برگه' ), true ) ) { $type = 'page'; }
				else { $type = 'article'; }
			}
			if ( ! $title ) { continue; }
			$unique = JMPAI_Site_Scanner::duplicate_blocker( $title );
			if ( is_wp_error( $unique ) ) {
				$blocked[] = array( 'title' => $title, 'message' => $unique->get_error_message() );
				continue;
			}
			$is_product = ( 'product' === $type );
			$cfg = array(
				'content_type' => $is_product ? 'product' : 'article',
				'post_type'     => ( 'page' === $type ) ? 'page' : ( $is_product ? 'product' : 'post' ),
				'mode'          => 'advanced',
				'title'         => sanitize_text_field( $title ),
				'length'        => $is_product ? 'short' : 'medium',
				'goal'          => $is_product ? 'commercial' : 'general',
				'template'      => $is_product ? 'product_simple' : 'standard',
				'want_table'    => 1,
				'want_specs'    => 1,
				'want_proscons' => 1,
				'want_faq'      => 1,
				'image_count'   => 2,
				'user_images'   => array(),
				'targeted'      => array(),
				'publish_at'    => $publish_at,
			);
			$ids[] = JMPAI_Queue::add( $cfg, $index );
		}
		wp_send_json_success( array( 'queued' => count( $ids ), 'blocked' => $blocked, 'items' => JMPAI_Queue::items() ) );
	}

	/** کنترل آیتم صف: توقف، ادامه، تلاش مجدد و حذف. */
	public function queue_control() {
		$this->guard();
		$id = absint( $_POST['id'] ?? 0 );
		$action = sanitize_key( $_POST['queue_action'] ?? '' );
		if ( ! in_array( $action, array( 'pause', 'resume', 'retry', 'delete' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'عملیات صف نامعتبر است.', 'jmp-ai' ) ) );
		}
		if ( ! JMPAI_Queue::control( $id, $action ) ) {
			wp_send_json_error( array( 'message' => __( 'انجام عملیات صف ناموفق بود.', 'jmp-ai' ) ) );
		}
		wp_send_json_success( array( 'items' => JMPAI_Queue::items(), 'message' => __( 'صف به‌روزرسانی شد.', 'jmp-ai' ) ) );
	}

	/**
	 * دریافت تاریخچه.
	 */
	public function get_history() {
		$this->guard();
		wp_send_json_success( array( 'history' => JMPAI_DB::get_history( null, 50 ) ) );
	}

	public function restore_history() {
		$this->guard();
		$id   = (int) ( $_POST['id'] ?? 0 );
		$item = JMPAI_DB::get_history_item( $id );
		if ( ! $item ) {
			wp_send_json_error( array( 'message' => __( 'یافت نشد.', 'jmp-ai' ) ) );
		}
		wp_send_json_success( array( 'data' => json_decode( $item->payload, true ) ) );
	}

	/**
	 * طراحی نقشه خوشه محتوایی.
	 */
	public function cluster_plan() {
		$this->guard();
		$topic = sanitize_text_field( $_POST['topic'] ?? '' );
		if ( ! $topic ) {
			wp_send_json_error( array( 'message' => __( 'موضوع لازم است.', 'jmp-ai' ) ) );
		}
		$plan = JMPAI_Cluster::plan( $topic );
		if ( is_wp_error( $plan ) ) {
			wp_send_json_error( array( 'message' => $plan->get_error_message() ) );
		}
		wp_send_json_success( array( 'plan' => $plan ) );
	}

	/**
	 * صف‌بندی کل خوشه (نقشه ممکن است ویرایش‌شده باشد).
	 */
	public function cluster_enqueue() {
		$this->guard();
		$plan = json_decode( wp_unslash( $_POST['plan'] ?? '{}' ), true );
		if ( empty( $plan['mother'] ) || empty( $plan['spokes'] ) ) {
			wp_send_json_error( array( 'message' => __( 'نقشه خوشه نامعتبر است.', 'jmp-ai' ) ) );
		}
		$res = JMPAI_Cluster::enqueue_plan( $plan );
		wp_send_json_success( $res );
	}

	/**
	 * فهرست پست‌های قابل آپدیت.
	 */
	public function opt_candidates() {
		$this->guard();
		$type     = sanitize_text_field( $_POST['ctype'] ?? 'post' );
		$page     = max( 1, (int) ( $_POST['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $_POST['per_page'] ?? 20 ) ) );
		$search   = sanitize_text_field( $_POST['q'] ?? '' );
		$result   = JMPAI_Optimizer::candidates( $per_page, $type, $page, $search );
		foreach ( $result['items'] as &$item ) {
			if ( 'post' === $item['type'] ) { $item['seo_summary'] = JMPAI_Editorial_Audit::quick_for_post( (int) $item['id'] ); }
		}
		unset( $item );
		wp_send_json_success( array(
			'candidates' => $result['items'],
			'total'      => $result['total'],
			'pages'      => $result['pages'],
			'page'       => $result['page'],
			'per_page'   => $result['per_page'],
		) );
	}

	/**
	 * تحلیل یک پست قدیمی.
	 */
	public function opt_analyze() {
		$this->guard();
		$pid = (int) ( $_POST['post_id'] ?? 0 );
		$res = JMPAI_Optimizer::analyze( $pid );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		wp_send_json_success( array( 'analysis' => $res ) );
	}

	/**
	 * تحلیل محتوایی پشتیبان بدون تماس AI؛ وقتی همه مسیرهای Gemini/ChatGPT/GapGPT ناموفق باشند.
	 */
	public function opt_local_analyze() {
		$this->guard();
		$target_type = sanitize_key( $_POST['target_type'] ?? 'post' );
		$user_context = sanitize_textarea_field( $_POST['user_context'] ?? '' );
		$res = JMPAI_Optimizer::local_analysis( sanitize_text_field( $_POST['post_id'] ?? '0' ), $target_type, $user_context );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		wp_send_json_success( array( 'analysis' => $res ) );
	}


	/**
	 * پارس و اعتبارسنجی تحلیل AI برای آپدیت محتوا.
	 * فقط پس از دریافت پاسخ معتبر AI اجرا می‌شود و بخش‌های ناقص را با داده واقعی تکمیل می‌کند.
	 */
	public function opt_finalize() {
		$this->guard();
		$raw          = wp_unslash( $_POST['raw'] ?? '' );
		$post_id      = sanitize_text_field( $_POST['post_id'] ?? '0' );
		$target_type  = sanitize_key( $_POST['target_type'] ?? 'post' );
		$user_context = sanitize_textarea_field( $_POST['user_context'] ?? '' );
		$provider     = sanitize_key( $_POST['provider'] ?? '' );
		$data = JMPAI_AI_Client::extract_json( $raw );
		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'پاسخ هوش مصنوعی برای تحلیل محتوا قابل پردازش نبود.', 'jmp-ai' ) ) );
		}
		$data = JMPAI_Optimizer::normalize_analysis( $data, $post_id, $target_type, $user_context );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'message' => $data->get_error_message() ) );
		}
		if ( $provider ) { $data['_provider'] = $provider; }
		wp_send_json_success( array( 'analysis' => $data ) );
	}

	/**
	 * اعمال پیشنهادهای انتخابی.
	 */
	public function opt_apply() {
		$this->guard();
		$raw_id = sanitize_text_field( $_POST['post_id'] ?? '0' );
		$apply = json_decode( wp_unslash( $_POST['apply'] ?? '{}' ), true );
		$result = JMPAI_Optimizer::apply( $raw_id, is_array( $apply ) ? $apply : array() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		if ( ! $result ) {
			wp_send_json_error( array( 'message' => __( 'اعمال تغییرات ناموفق بود.', 'jmp-ai' ) ) );
		}
		$applied = is_array( $result ) ? ( $result['applied'] ?? array() ) : array();
		if ( empty( $applied ) ) {
			wp_send_json_error( array( 'message' => __( 'هیچ موردی برای اعمال انتخاب نشده بود.', 'jmp-ai' ) ) );
		}
		if ( 0 === strpos( $raw_id, 'term:' ) ) {
			$term_id = absint( substr( $raw_id, 5 ) );
			$term = get_term( $term_id );
			$edit = $term && ! is_wp_error( $term ) ? get_edit_term_link( $term_id, $term->taxonomy ) : '';
			$view = $term && ! is_wp_error( $term ) ? get_term_link( $term ) : '';
			wp_send_json_success( array( 'edit_link' => is_wp_error( $edit ) ? '' : $edit, 'view_link' => is_wp_error( $view ) ? '' : $view, 'applied' => $applied, 'content_changed' => ! empty( $result['content_changed'] ), 'notice' => $result['notice'] ?? '' ) );
		}
		$pid = absint( $raw_id );
		wp_send_json_success( array( 'edit_link' => get_edit_post_link( $pid, 'raw' ), 'view_link' => get_permalink( $pid ), 'applied' => $applied, 'content_changed' => ! empty( $result['content_changed'] ), 'notice' => $result['notice'] ?? '' ) );
	}

	/**
	 * تحلیل استراتژی محتوایی سایت.
	 */
	public function strategy_analyze() {
		$this->guard();
		$res = JMPAI_Strategy::analyze();
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		wp_send_json_success( array( 'strategy' => $res ) );
	}

	/* ===================================================================
	 * معماری client-side: سرور پرامپت می‌سازد، مرورگر به AI وصل می‌شود،
	 * سرور پاسخ را پارس/امتیازدهی/ذخیره می‌کند.
	 * =================================================================== */

	/**
	 * تست اتصال: یک درخواست واقعی و ساده به AI می‌زند و نتیجه دقیق را برمی‌گرداند.
	 * برای عیب‌یابی — نشان می‌دهد سرور به AI دسترسی دارد یا نه و خطای دقیق چیست.
	 */
	public function test_connection() {
		$this->guard();
		$requested = sanitize_key( $_POST['provider'] ?? '' );
		$client    = new JMPAI_AI_Client();
		$providers = $requested ? array( $requested ) : $client->configured_providers();
		if ( empty( $providers ) ) {
			wp_send_json_error( array( 'message' => 'هیچ کلید API فعالی در تنظیمات وارد نشده است.', 'stage' => 'no_key' ) );
		}

		$results  = array();
		$ok_count = 0;
		foreach ( $providers as $provider ) {
			$start = microtime( true );
			$res = $client->complete_provider( $provider, 'You are a connection test.', 'فقط بنویس: سلام', array(
				'only_provider'       => $provider,
				'max_tokens'          => 32,
				'temperature'         => 0,
				'timeout'             => 90,
				'direct_curl'         => true,
				'task'                => 'connection_test',
				'ignore_key_cooldown' => true,
			) );
			$ms      = (int) ( ( microtime( true ) - $start ) * 1000 );
			$success = ! empty( $res['success'] );
			if ( $success ) { $ok_count++; }
			$message = $success ? 'اتصال موفق' : self::short_connection_error( $res['error'] ?? '' );
			$results[] = array(
				'provider' => $provider,
				'success'  => $success,
				'ms'       => $ms,
				'message'  => $message,
				'model'    => $res['model'] ?? '',
				'key_index'=> (int) ( $res['key_index'] ?? 0 ),
				'key_count'=> (int) ( $res['key_count'] ?? 0 ),
			);
		}

		if ( 0 === $ok_count ) {
			$mode = JMPAI_Settings::get( 'connection_mode', 'browser' );
			$message = 'تست اتصال از سرور پاسخ موفق نگرفت.';
			if ( 'browser' === $mode ) {
				$message .= ' حالت اصلی افزونه روی «اتصال از مرورگر» است؛ بنابراین این نتیجه به‌تنهایی به معنی خراب‌بودن کلیدها نیست.';
			}
			wp_send_json_error( array( 'message' => $message, 'results' => $results, 'stage' => 'ai_call', 'connection_mode' => $mode ) );
		}
		wp_send_json_success( array(
			'message' => sprintf( '%d سرویس از %d سرویس با موفقیت پاسخ داد.', $ok_count, count( $providers ) ),
			'status'  => $ok_count === count( $providers ) ? 'all_ok' : 'partial',
			'provider' => 1 === count( $results ) ? $results[0]['provider'] : 'multi',
			'ms' => array_sum( wp_list_pluck( $results, 'ms' ) ),
			'results' => $results,
		) );
	}

	private static function short_connection_error( $message ) {
		$msg = strtolower( (string) $message );
		if ( false !== strpos( $msg, '429' ) || false !== strpos( $msg, 'quota' ) || false !== strpos( $msg, 'rate limit' ) ) { return 'سهمیه یکی از کلیدها تمام شده یا موقتاً محدود شده است'; }
		if ( false !== strpos( $msg, '401' ) || false !== strpos( $msg, '403' ) || false !== strpos( $msg, 'invalid api key' ) || false !== strpos( $msg, 'unauthorized' ) ) { return 'کلید API نامعتبر یا بدون دسترسی است'; }
		if ( false !== strpos( $msg, 'no channel available' ) ) { return 'کانال مدل انتخاب‌شده فعلاً در دسترس نیست'; }
		if ( false !== strpos( $msg, '404' ) ) { return 'مدل یا مسیر API در دسترس نیست'; }
		if ( false !== strpos( $msg, 'timeout' ) || false !== strpos( $msg, 'timed out' ) || false !== strpos( $msg, 'curl error 28' ) ) { return 'مهلت پاسخ سرویس تمام شد'; }
		$plain = trim( wp_strip_all_tags( (string) $message ) );
		return $plain ? mb_substr( $plain, 0, 180, 'UTF-8' ) : 'پاسخ معتبری دریافت نشد';
	}

	/**
	 * ساخت پرامپت برای تولید محتوا (مرورگر آن را به AI می‌فرستد).
	 */
	public function build_prompt() {
		$this->guard();
		$cfg = $this->sanitize_cfg( $_POST );
		if ( ! $cfg['title'] ) {
			wp_send_json_error( array( 'message' => __( 'عنوان لازم است.', 'jmp-ai' ) ) );
		}
		if ( ! empty( $cfg['template'] ) && class_exists( 'JMPAI_Templates' ) && 'product' === JMPAI_Templates::type_of( $cfg['template'] ) ) {
			$cfg['content_type'] = 'product';
		}

		// جلوگیری قطعی از تولید موضوع موازی/بسیار مشابه قبل از مصرف API.
		$unique = JMPAI_Site_Scanner::duplicate_blocker( $cfg['title'] );
		if ( is_wp_error( $unique ) ) {
			wp_send_json_error( array(
				'message' => $unique->get_error_message(),
				'duplicates' => JMPAI_Site_Scanner::find_duplicates( $cfg['title'], 8 ),
				'code' => 'duplicate_topic',
			) );
		}

		$site_links = JMPAI_Site_Scanner::relevant_links( $cfg['title'], 16 );
		$targeted = $this->get_targeted_links( $_POST );

		// فیلدهای سفارشی JetEngine برای post type هدف.
		$jet_fields = array();
		if ( class_exists( 'JMPAI_JetEngine' ) && JMPAI_JetEngine::is_active() ) {
			$target_pt = sanitize_key( $_POST['jet_post_type'] ?? '' );
			if ( ! $target_pt ) {
				$target_pt = ( 'product' === $cfg['content_type'] ) ? 'product' : 'post';
			}
			$jet_fields = JMPAI_JetEngine::fields_for( $target_pt );
			if ( ! empty( $jet_fields ) ) {
				$cfg['jet_fields'] = $jet_fields;
			}
		}

		if ( 'product' === $cfg['content_type'] ) {
			list( $sys, $user ) = JMPAI_Prompt_Builder::product( $cfg, $site_links, $targeted );
		} else {
			list( $sys, $user ) = JMPAI_Prompt_Builder::article( $cfg, $site_links, $targeted );
		}
		list( $min_words, $max_words ) = JMPAI_Prompt_Builder::length_range( $cfg['length'] ?? 'medium' );
		$max_tokens = min( 16000, max( 4096, (int) ( $max_words * 3.2 ) + 1800 ) );
		wp_send_json_success( array(
			'system' => $sys,
			'user' => $user,
			'opts' => array(
					'json' => true,
					'temperature' => 0.45,
					'max_tokens' => $max_tokens,
					'images' => $cfg['user_images'],
					'timeout' => 300,
					'retries' => 0,
					'task' => 'generation',
					'direct_curl' => true,
					'preferred_provider' => sanitize_key( JMPAI_Settings::get( 'primary_provider', 'gapgpt' ) ),
					'hybrid_failover' => ! empty( JMPAI_Settings::get( 'hybrid_review_enabled', 0 ) ) ? 1 : 0,
				),
			'cfg' => $cfg,
			'jet_fields' => $jet_fields,
			'duplicates' => array(),
			'length_range' => array( $min_words, $max_words ),
		) );
	}

	/**
	 * استخراج لینک‌های هدفمند انتخاب‌شده از ورودی.
	 */
	private function get_targeted_links( $post ) {
		// نسخه‌های قبلی فقط ID می‌فرستادند. در بعضی سایت‌ها/کش‌ها ID درست می‌رسید اما
		// هنگام ساخت پرامپت یا finalize خالی می‌شد. این نسخه علاوه بر ID، خود آبجکت
		// انتخاب‌شده‌ها را هم می‌پذیرد تا لینک هدفمند هرگز از بین نرود.
		$raw_links = json_decode( wp_unslash( $post['targeted_links'] ?? '[]' ), true );
		$out       = array();

		if ( is_array( $raw_links ) && ! empty( $raw_links ) ) {
			foreach ( array_slice( $raw_links, 0, 20 ) as $item ) {
				if ( ! is_array( $item ) ) { continue; }
				$pid   = absint( $item['id'] ?? 0 );
				$title = sanitize_text_field( $item['title'] ?? '' );
				$url   = esc_url_raw( $item['url'] ?? '' );
				$type  = sanitize_key( $item['type'] ?? 'post' );
				if ( $pid ) {
					$p = get_post( $pid );
					if ( $p && 'publish' === $p->post_status ) {
						$title = $p->post_title ?: $title;
						$url   = get_permalink( $pid ) ?: $url;
						$type  = $p->post_type ?: $type;
						$excerpt = wp_trim_words( wp_strip_all_tags( $p->post_content ), 25, '' );
					} else {
						$excerpt = '';
					}
				} else {
					$excerpt = '';
				}
				if ( $url ) {
					$out[ md5( $url ) ] = array(
						'id'      => $pid,
						'title'   => $title ?: $url,
						'url'     => $url,
						'type'    => $type,
						'excerpt' => $excerpt,
					);
				}
			}
		}

		$ids = json_decode( wp_unslash( $post['targeted_ids'] ?? '[]' ), true );
		if ( is_array( $ids ) ) {
			foreach ( array_slice( $ids, 0, 20 ) as $pid ) {
				$pid = absint( $pid );
				$p   = get_post( $pid );
				if ( ! $p || 'publish' !== $p->post_status ) { continue; }
				$url = get_permalink( $pid );
				$out[ md5( $url ) ] = array(
					'id'      => $pid,
					'title'   => $p->post_title,
					'url'     => $url,
					'type'    => $p->post_type,
					'excerpt' => wp_trim_words( wp_strip_all_tags( $p->post_content ), 25, '' ),
				);
			}
		}

		return array_values( $out );
	}

	/**
	 * پارس، امتیازدهی و آماده‌سازی پاسخ خام AI که از مرورگر آمده.
	 */
	public function finalize() {
		$this->guard();
		$raw  = wp_unslash( $_POST['raw'] ?? '' );
		$type = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
		$length = sanitize_text_field( $_POST['length'] ?? ( 'product' === $type ? 'short' : 'medium' ) );
		$title = sanitize_text_field( $_POST['fallback_title'] ?? '' );
		$data = JMPAI_AI_Client::extract_json( $raw );
		if ( ! $data ) { $data = JMPAI_AI_Client::fallback_content_data( $raw, $type, $title ); }
		$data = JMPAI_Generator::normalize( $data, $type, $title, $length );
		$provider = sanitize_key( $_POST['provider'] ?? '' );
		if ( $provider ) { $data['_provider'] = $provider; }
		$hybrid_providers = json_decode( wp_unslash( $_POST['hybrid_providers'] ?? '[]' ), true );
		if ( is_array( $hybrid_providers ) ) { $data['_hybrid_providers'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', $hybrid_providers ) ) ) ); }
		$want_faq = ! empty( $_POST['want_faq'] );
		$user_faqs = sanitize_textarea_field( $_POST['user_faqs'] ?? '' );
		if ( $want_faq ) {
			$data = JMPAI_Generator::ensure_faq( $data, $user_faqs );
			if ( 'product' === $type ) { $data['long_description'] = JMPAI_Generator::append_faq_html( $data['long_description'] ?? '', $data['faq'] ); }
			else { $data['content_html'] = JMPAI_Generator::append_faq_html( $data['content_html'] ?? '', $data['faq'] ); }
		}
		$data = JMPAI_Generator::ensure_image_prompts( $data, (int) ( $_POST['image_count'] ?? 2 ) );
		$targeted = $this->get_targeted_links( $_POST );
		$data['_targeted'] = $targeted;
		$html_key = 'product' === $type ? 'long_description' : 'content_html';
		$data[ $html_key ] = JMPAI_Generator::enforce_linking_plan( $data[ $html_key ] ?? '', $data['linking_plan'] ?? array(), $data['title'] ?? '' );
		$data[ $html_key ] = JMPAI_Generator::enforce_targeted_links( $data[ $html_key ], $targeted, $data['linking_plan'] ?? array(), $data['title'] ?? '' );
		$topic = trim( ( $data['title'] ?? '' ) . ' ' . ( $data['yoast']['focus_keyword'] ?? '' ) );
		$exclude = array_values( array_filter( wp_list_pluck( $targeted, 'url' ) ) );
		$data[ $html_key ] = JMPAI_Generator::enforce_scanned_internal_links( $data[ $html_key ], $topic, $exclude, 3 );
		$data[ $html_key ] = JMPAI_Site_Scanner::auto_link( $data[ $html_key ], $topic, 6 );
		$data = JMPAI_Generator::ensure_seo_quality( $data, $data[ $html_key ] );
		$data = JMPAI_Generator::refresh_score( $data );
		wp_send_json_success( array( 'data' => $data ) );
	}

	/**
	 * جستجوی محتوای سایت برای بخش لینک هدفمند (مقالات/برگه‌ها/محصولات).
	 */
	public function search_content() {
		$this->guard();
		$type    = $_POST['ctype'] ?? 'post'; // post | page | product | category
		$term    = sanitize_text_field( $_POST['q'] ?? '' );
		$limit   = max( 1, min( 100, (int) ( $_POST['per_page'] ?? 50 ) ) );

		// دسته‌بندی‌ها (ترم‌ها) — شامل دسته مقاله و دسته محصول.
		if ( 'category' === $type ) {
			$taxes = array( 'category' );
			if ( class_exists( 'WooCommerce' ) ) {
				$taxes[] = 'product_cat';
			}
			$terms = get_terms( array(
				'taxonomy'   => $taxes,
				'hide_empty' => false,
				'number'     => $limit,
				'search'     => $term,
				'orderby'    => 'count',
				'order'      => 'DESC',
			) );
			$out = array();
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $t ) {
					$link = get_term_link( $t );
					$out[] = array(
						'id'    => 'term:' . $t->term_id,
						'title' => $t->name . ( 'product_cat' === $t->taxonomy ? ' (دسته محصول)' : '' ),
						'url'   => is_wp_error( $link ) ? '' : $link,
						'type'  => 'category',
						'date'  => sprintf( '%d مورد', (int) $t->count ),
					);
				}
			}
			wp_send_json_success( array( 'items' => $out ) );
		}

		$allowed = array( 'post', 'page' );
		if ( class_exists( 'WooCommerce' ) ) {
			$allowed[] = 'product';
		}
		if ( ! in_array( $type, $allowed, true ) ) {
			$type = 'post';
		}

		$args = array(
			'post_type'      => $type,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( $term ) {
			$args['s'] = $term;
		}
		$q   = new WP_Query( $args );
		$out = array();
		foreach ( $q->posts as $p ) {
			$out[] = array(
				'id'    => $p->ID,
				'title' => $p->post_title,
				'url'   => get_permalink( $p->ID ),
				'type'  => $p->post_type,
				'date'  => get_the_date( 'Y-m-d', $p->ID ),
			);
		}
		wp_send_json_success( array( 'items' => $out ) );
	}

	/**
	 * Fallback: سرور مستقیم به AI وصل می‌شود (اگر سرور به اینترنت دسترسی داشته باشد).
	 */
	public function server_complete() {
		$this->guard();
		if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 420 ); }
		ignore_user_abort( true );
		$system = wp_unslash( $_POST['system'] ?? '' );
		$user   = wp_unslash( $_POST['user'] ?? '' );
		$opts   = json_decode( wp_unslash( $_POST['opts'] ?? '{}' ), true );
		$opts   = is_array( $opts ) ? $opts : array();

		// در حالت «از سرور» حتماً cURL مستقیم استفاده شود تا فیلترهای عمومی هاست
		// (که گاهی timeout را روی ۱۰ تا ۱۲ ثانیه می‌گذارند) روی درخواست AI اثر نگذارد.
		$opts['direct_curl'] = true;
		$opts['timeout']     = max( 180, min( 360, (int) ( $opts['timeout'] ?? 300 ) ) );
		$opts['retries']     = max( 0, min( 1, (int) ( $opts['retries'] ?? 0 ) ) );

		$client = new JMPAI_AI_Client();
		$res    = $client->complete( $system, $user, $opts );

		// کلاینت در همین درخواست، ابتدا پرووایدر اصلی و سپس تمام پرووایدرها و کلیدهای فعال دیگر را امتحان می‌کند.

		if ( empty( $res['success'] ) ) {
			$details = array_values( array_filter( (array) ( $res['errors'] ?? array() ) ) );
			$message = self::friendly_ai_failure_message( $details, (string) ( $res['error'] ?? '' ) );
			wp_send_json_error( array( 'message' => $message, 'details' => array_slice( $details, -6 ) ) );
		}
		wp_send_json_success( array( 'content' => $res['content'], 'provider' => $res['provider'], 'model' => $res['model'] ?? '' ) );
	}

	/** نقشه پشتیبان خوشه بدون تماس خارجی. */
	public function cluster_local_plan() {
		$this->guard();
		$topic = sanitize_text_field( $_POST['topic'] ?? '' );
		if ( ! $topic ) { wp_send_json_error( array( 'message' => __( 'موضوع لازم است.', 'jmp-ai' ) ) ); }
		wp_send_json_success( array( 'plan' => JMPAI_Cluster::fallback_plan( $topic ), 'fallback' => true ) );
	}

	/**
	 * آماده‌سازی پرامپت پیشنهاد عنوان (برای ارسال client-side).
	 */
	public function prepare_suggest() {
		$this->guard();
		$title = sanitize_text_field( $_POST['title'] ?? '' );
		$type  = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
		$links = JMPAI_Site_Scanner::relevant_links( $title ?: '', 15 );
		list( $sys, $user ) = JMPAI_Prompt_Builder::title_suggestions( $title, $links, $type );
		// پیشنهاد محصول باید سبک و محصول‌محور باشد تا با Gemini/GapGPT کمتر خطا بدهد.
		$max_tokens = ( 'product' === $type ) ? 900 : 1200;
		wp_send_json_success( array( 'system' => $sys, 'user' => $user, 'opts' => array( 'json' => true, 'max_tokens' => $max_tokens, 'temperature' => 0.45 ), 'content_type' => $type ) );
	}

	/**
	 * ساخت ALT/TITLE/CAPTION برای تصویر انتخاب‌شده بر اساس پرامپت و محتوای نهایی.
	 */
	public function prepare_image_alt() {
		$this->guard();
		$title = sanitize_text_field( $_POST['title'] ?? '' );
		$type  = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
		$prompt = sanitize_textarea_field( $_POST['prompt'] ?? '' );
		$filename = sanitize_text_field( $_POST['filename'] ?? '' );
		$current_name = sanitize_text_field( $_POST['image_title'] ?? '' );
		$current_alt = sanitize_text_field( $_POST['image_alt'] ?? '' );
		$current_caption = sanitize_text_field( $_POST['image_caption'] ?? '' );
		$pos = max( 1, (int) ( $_POST['position'] ?? 1 ) );
		$context = wp_strip_all_tags( wp_unslash( $_POST['content_excerpt'] ?? '' ) );
		$context = mb_substr( $context, 0, 1200, 'UTF-8' );
		$kind = ( 'product' === $type ) ? 'صفحه محصول ووکامرس' : 'مقاله';
		$sys = JMPAI_Prompt_Builder::base_system();
		$user = "برای یک تصویر انتخاب‌شده در {$kind} فارسی، متن‌های سئویی تصویر بساز.
";
		$user .= "عنوان محتوا/محصول: {$title}
";
		$user .= "شماره تصویر: {$pos}
";
		$user .= "پرامپت/هدف تصویر: {$prompt}
";
		$user .= "نام فایل تصویر: {$filename}\nنام فعلی در رسانه: {$current_name}\nALT فعلی: {$current_alt}\nکپشن موجود: {$current_caption}\n";
		$user .= "خلاصه متن نهایی: {$context}

";
		$user .= "نام/title کوتاه و طبیعی فارسی (نه نام فایل یا عنوان پر از کلمات کلیدی) و ALT فارسی، دقیق و توصیفی حدود ۶۰ تا ۱۲۵ کاراکتر بساز. ممکن است تصویر کوچک‌شده همراه درخواست ارسال شده باشد؛ اگر تصویر را دریافت کردی ویژگی‌های قابل مشاهده را دقیق توصیف کن و اگر تصویری دریافت نکردی صرفاً از اطلاعات متنی استفاده کن و جزئیات را حدس نزن. متن‌ها را مناسب همان مقاله/محصول و نقش تصویر بنویس.
";
		$user .= 'خروجی فقط JSON: {"alt":"...","title":"...","caption":"...","description":"..."}';
		wp_send_json_success( array( 'system' => $sys, 'user' => $user, 'opts' => array( 'json' => true, 'max_tokens' => 700, 'temperature' => 0.35, 'timeout' => 150, 'retries' => 0, 'task' => 'image_alt', 'direct_curl' => true ) ) );
	}


	/** ساخت پرامپت ترمیم خروجی ناقص/کوتاه. */
	public function prepare_repair() {
		$this->guard();
		$data = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true );
		$type = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
		$length = sanitize_text_field( $_POST['length'] ?? ( 'product' === $type ? 'short' : 'medium' ) );
		$title = sanitize_text_field( $_POST['title'] ?? ( $data['title'] ?? '' ) );
		list( $min, $max ) = JMPAI_Prompt_Builder::length_range( $length );
		$cfg = $this->sanitize_cfg( $_POST );
		$cfg['title'] = $title;
		$cfg['content_type'] = $type;
		$cfg['length'] = $length;
		$links = JMPAI_Site_Scanner::relevant_links( $title, 16 );
		$targeted = $this->get_targeted_links( $_POST );
		list( $system, $base ) = 'product' === $type ? JMPAI_Prompt_Builder::product( $cfg, $links, $targeted ) : JMPAI_Prompt_Builder::article( $cfg, $links, $targeted );
		$html = 'product' === $type ? ( $data['long_description'] ?? '' ) : ( $data['content_html'] ?? '' );
		$seo_issues = ! empty( $data['_score']['issues'] ) && is_array( $data['_score']['issues'] ) ? implode( ' | ', $data['_score']['issues'] ) : '';
		$user = "خروجی قبلی ناقص، کوتاه، بدچینش یا از نظر سئو ضعیف بوده است. کل خروجی را از ابتدا بازنویسی کن. FAQ هرگز ابتدای بدنه نباشد. بدنه واقعی بین {$min} و {$max} کلمه باشد. امتیاز هدف حداقل ۶۰ از ۱۰۰ است. عبارت کلیدی کوتاه در عنوان سئو، مقدمه، حداقل یک تیتر، متن، جمع‌بندی و متا بیاید. ۵ تا ۸ عبارت مرتبط، ۲ تا ۵ مترادف، نامک کوتاه و فیلدهای شبکه اجتماعی را کامل کن. فقط JSON معتبر مطابق ساختار زیر بده.
مشکلات تشخیص‌داده‌شده: " . ( $seo_issues ?: 'نیاز به بازبینی کامل سئو دارد.' ) . "
" . $base . "
نمونه ناقص قبلی برای تشخیص مشکل:
" . mb_substr( wp_strip_all_tags( $html ), 0, 5000, 'UTF-8' );
		$max_tokens = min( 16000, max( 4096, (int) ( $max * 3.2 ) + 1800 ) );
		wp_send_json_success( array( 'system' => $system, 'user' => $user, 'opts' => array( 'json' => true, 'temperature' => 0.35, 'max_tokens' => $max_tokens, 'timeout' => 300, 'retries' => 0, 'task' => 'repair', 'direct_curl' => true ) ) );
	}

	/**
	 * آماده‌سازی پرامپت بازبینی هیبریدی برای تولید محتوا یا آپدیت محتوا.
	 */
	public function prepare_hybrid_review() {
		$this->guard();
		if ( ! class_exists( 'JMPAI_Hybrid' ) || ! JMPAI_Hybrid::enabled() ) {
			wp_send_json_success( array( 'enabled' => false ) );
		}
		$mode     = sanitize_key( $_POST['mode'] ?? 'generation' );
		$provider = sanitize_key( $_POST['provider'] ?? '' );
		$index    = max( 1, (int) ( $_POST['reviewer_index'] ?? 1 ) );
		$total    = max( 1, (int) ( $_POST['reviewer_total'] ?? 1 ) );
		$data     = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true );
		$data     = is_array( $data ) ? $data : array();

		if ( 'optimizer' === $mode ) {
			$post_id      = sanitize_text_field( $_POST['post_id'] ?? '0' );
			$target_type  = sanitize_key( $_POST['target_type'] ?? 'post' );
			$user_context = sanitize_textarea_field( $_POST['user_context'] ?? '' );
			$base = JMPAI_Optimizer::analyze_prompt( $post_id, $target_type, $user_context );
			if ( is_wp_error( $base ) ) { wp_send_json_error( array( 'message' => $base->get_error_message() ) ); }
			$prompt = JMPAI_Hybrid::optimizer_prompt( $base, $data, $index, $total );
		} else {
			$type   = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
			$length = sanitize_text_field( $_POST['length'] ?? 'medium' );
			$prompt = JMPAI_Hybrid::generation_prompt( $data, $type, $length, $index, $total );
		}
		if ( $provider ) {
			$prompt['opts']['only_provider'] = $provider;
			$prompt['opts']['preferred_provider'] = $provider;
		}
		$prompt['enabled'] = true;
		$prompt['provider'] = $provider;
		wp_send_json_success( $prompt );
	}

	/** ساخت پرامپت‌های تصویر اختصاصی بر اساس متن نهایی. */
	public function prepare_image_prompts() {
		$this->guard();
		$title = sanitize_text_field( $_POST['title'] ?? '' );
		$type = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
		$content = wp_kses_post( wp_unslash( $_POST['content'] ?? '' ) );
		$count = max( 2, min( 8, (int) ( $_POST['image_count'] ?? 2 ) ) );
		list( $system, $user ) = JMPAI_Prompt_Builder::image_prompts( $title, $type, $content, $count );
		wp_send_json_success( array( 'system' => $system, 'user' => $user, 'opts' => array( 'json' => true, 'temperature' => 0.5, 'max_tokens' => 1800, 'timeout' => 180, 'retries' => 0, 'task' => 'image_prompts', 'direct_curl' => true ) ) );
	}


	/**
	 * دسته‌بندی‌های موجود برای انتخاب قبل از انتشار.
	 */
	public function get_categories() {
		$this->guard();
		$type = in_array( $_POST['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['content_type'] : 'article';
		$tax  = ( 'product' === $type && taxonomy_exists( 'product_cat' ) ) ? 'product_cat' : 'category';
		$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 200 ) );
		$out = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$out[] = array( 'id' => (int) $t->term_id, 'name' => $t->name, 'count' => (int) $t->count );
			}
		}
		wp_send_json_success( array( 'taxonomy' => $tax, 'items' => $out ) );
	}

	/**
	 * آماده‌سازی پرامپت خوشه (client-side).
	 */
	public function prepare_cluster() {
		$this->guard();
		$topic = sanitize_text_field( $_POST['topic'] ?? '' );
		if ( ! $topic ) {
			wp_send_json_error( array( 'message' => __( 'موضوع لازم است.', 'jmp-ai' ) ) );
		}
		list( $sys, $user ) = JMPAI_Cluster::plan_prompt( $topic );
		wp_send_json_success( array( 'system' => $sys, 'user' => $user, 'opts' => array( 'json' => true, 'max_tokens' => 1400, 'temperature' => 0.35, 'timeout' => 180, 'retries' => 1, 'task' => 'cluster' ) ) );
	}

	/**
	 * آماده‌سازی پرامپت آنالیز یک پست قدیمی (client-side).
	 */
	public function prepare_optimize() {
		$this->guard();
		$raw_id = sanitize_text_field( $_POST['post_id'] ?? '0' );
		$target_type = sanitize_key( $_POST['target_type'] ?? 'post' );
		$user_context = sanitize_textarea_field( $_POST['user_context'] ?? '' );
		$res = JMPAI_Optimizer::analyze_prompt( $raw_id, $target_type, $user_context );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		$actual_target_type = sanitize_key( $res['target_type'] ?? $target_type );
		wp_send_json_success( array(
			'system' => $res['system'],
			'user' => $res['user'],
			'opts' => array(
				'json' => true,
				'max_tokens' => 3200,
				'temperature' => 0.3,
				'timeout' => 240,
				'retries' => 0,
				'task' => 'optimizer',
				'direct_curl' => true,
				'preferred_provider' => sanitize_key( JMPAI_Settings::get( 'primary_provider', 'gapgpt' ) ),
				'hybrid_failover' => ! empty( JMPAI_Settings::get( 'hybrid_review_enabled', 0 ) ) ? 1 : 0,
			),
			'post_id' => $res['post_id'],
			'target_type' => $actual_target_type,
			'content_kind' => ( 'product' === $actual_target_type ? 'product' : ( 'category' === $actual_target_type ? 'category' : 'article' ) ),
			'user_context' => $user_context,
		) );
	}

	/**
	 * آماده‌سازی پرامپت استراتژی محتوایی (client-side).
	 */
	public function prepare_strategy() {
		$this->guard();
		$res = JMPAI_Strategy::analyze_prompt();
		wp_send_json_success( array( 'system' => $res['system'], 'user' => $res['user'], 'opts' => array( 'json' => true, 'max_tokens' => 3072 ), 'stats' => $res['stats'] ) );
	}


	/** پیام کوتاه و قابل‌فهم فقط پس از شکست تمام پرووایدرهای فعال. */
	private static function friendly_ai_failure_message( $details, $last_error = '' ) {
		$all = implode( ' | ', array_merge( (array) $details, array( (string) $last_error ) ) );
		$all_lc = strtolower( $all );
		$reasons = array();
		if ( false !== strpos( $all_lc, '429' ) || false !== strpos( $all_lc, 'quota' ) || false !== strpos( $all_lc, 'rate limit' ) ) { $reasons[] = 'سهمیه یا محدودیت یکی از سرویس‌ها تمام شده است'; }
		if ( false !== strpos( $all_lc, '401' ) || false !== strpos( $all_lc, '403' ) || false !== strpos( $all_lc, 'unauthorized' ) || false !== strpos( $all_lc, 'invalid api key' ) ) { $reasons[] = 'یک یا چند کلید API معتبر نیست'; }
		if ( false !== strpos( $all_lc, 'no channel available' ) || false !== strpos( $all_lc, '404' ) ) { $reasons[] = 'مدل یا کانال انتخاب‌شده در یکی از سرویس‌ها در دسترس نیست'; }
		if ( false !== strpos( $all_lc, 'timeout' ) || false !== strpos( $all_lc, 'timed out' ) || false !== strpos( $all_lc, 'curl error 28' ) ) { $reasons[] = 'پاسخ یک یا چند سرویس در زمان مقرر نرسید'; }
		$base = 'تمام پرووایدرها و کلیدهای فعال بررسی شدند، اما هیچ پاسخ معتبری دریافت نشد.';
		if ( $reasons ) { $base .= ' علت‌های احتمالی: ' . implode( '؛ ', array_values( array_unique( $reasons ) ) ) . '.'; }
		return $base;
	}

	/**
	 * ساخت پرامپت بررسی و بهبود دستور قالب سفارشی توسط هوش مصنوعی.
	 * پرامپت کاربر را می‌گیرد و آن را به یک «دستور قالب» حرفه‌ای و سازگار با
	 * ساختار JSON افزونه تبدیل می‌کند تا خروجی درست تولید شود.
	 */
	public function prepare_template_review() {
		$this->guard();
		$label       = sanitize_text_field( $_POST['label'] ?? '' );
		$type        = in_array( $_POST['type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['type'] : 'article';
		$user_prompt = sanitize_textarea_field( $_POST['prompt'] ?? '' );

		if ( '' === $label || mb_strlen( $user_prompt ) < 10 ) {
			wp_send_json_error( array( 'message' => 'نام قالب و توضیح آن را کامل وارد کنید.' ) );
		}

		$body_field = 'product' === $type ? 'long_description' : 'content_html';
		$system  = JMPAI_Prompt_Builder::base_system();
		$system .= "\nتو یک مهندس پرامپت حرفه‌ای هستی که «دستور قالب» تولید محتوا می‌سازی.";

		$user  = "کاربر می‌خواهد یک قالب محتوای سفارشی به نام «{$label}» بسازد (نوع: " . ( 'product' === $type ? 'محصول ووکامرس' : 'مقاله' ) . ").\n";
		$user .= "توضیح/خواسته کاربر درباره این قالب:\n«{$user_prompt}»\n\n";
		$user .= "یک «دستور قالب» دقیق، حرفه‌ای و فارسی بنویس که وقتی به مدل تولید محتوا داده شود، ساختار و سبک خواسته‌شده را دقیقاً بسازد. این دستور باید:\n";
		$user .= "- ساختار بخش‌های محتوا را مشخص کند (مقدمه، تیترها، جدول، FAQ و…).\n";
		$user .= "- با خروجی JSON افزونه سازگار باشد؛ یعنی محتوای اصلی در فیلد {$body_field} به‌صورت HTML باشد.\n";
		$user .= "- لحن و هدف را روشن کند و از کلی‌گویی پرهیز کند.\n";
		$user .= "- اگر آموزشی/مرحله‌ای است، اشاره کند که آرایه howto در JSON پر شود.\n\n";
		$user .= "خروجی فقط JSON معتبر با این ساختار:\n";
		$user .= '{"instruction":"متن کامل دستور قالب به فارسی","icon":"یک ایموجی مناسب","summary":"توضیح یک‌خطی درباره کاربرد این قالب"}';
		$user .= "\nهیچ متن یا بک‌تیک خارج از JSON نده.";

		wp_send_json_success( array(
			'system' => $system,
			'user'   => $user,
			'opts'   => array( 'json' => true, 'max_tokens' => 1500, 'temperature' => 0.4, 'timeout' => 150, 'retries' => 0, 'task' => 'generation', 'direct_curl' => true, 'preferred_provider' => sanitize_key( JMPAI_Settings::get( 'primary_provider', 'gapgpt' ) ) ),
			'label'  => $label,
			'type'   => $type,
		) );
	}

	/**
	 * ذخیره قالب سفارشی پس از بررسی AI (یا مستقیم اگر کاربر بررسی را رد کند).
	 */
	public function save_custom_template() {
		$this->guard();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'دسترسی کافی ندارید.' ) );
		}
		$label       = sanitize_text_field( $_POST['label'] ?? '' );
		$type        = in_array( $_POST['type'] ?? 'article', array( 'article', 'product' ), true ) ? $_POST['type'] : 'article';
		$instruction = wp_kses_post( wp_unslash( $_POST['instruction'] ?? '' ) );
		$icon        = sanitize_text_field( $_POST['icon'] ?? '✨' );

		$key = JMPAI_Templates::save_custom( $label, $type, $instruction, $icon );
		if ( is_wp_error( $key ) ) {
			wp_send_json_error( array( 'message' => $key->get_error_message() ) );
		}
		wp_send_json_success( array( 'key' => $key, 'templates' => JMPAI_Templates::custom_templates() ) );
	}

	/**
	 * حذف قالب سفارشی.
	 */
	public function delete_custom_template() {
		$this->guard();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'دسترسی کافی ندارید.' ) );
		}
		$key = sanitize_text_field( $_POST['key'] ?? '' );
		$ok  = JMPAI_Templates::delete_custom( $key );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => 'قالب یافت نشد.' ) );
		}
		wp_send_json_success( array( 'templates' => JMPAI_Templates::custom_templates() ) );
	}

	/**
	 * فهرست قالب‌های سفارشی.
	 */
	public function get_custom_templates() {
		$this->guard();
		wp_send_json_success( array( 'templates' => JMPAI_Templates::custom_templates() ) );
	}

	/**
	 * ساخت پرامپت برای کشف/ترمیم ساختار فیلدهای JetEngine توسط هوش مصنوعی.
	 * وقتی پارس معمولی فیلدی پیدا نکرد، ساختار خام را به AI می‌دهیم تا فیلدها را استخراج کند.
	 */
	public function prepare_jet_repair() {
		$this->guard();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'دسترسی کافی ندارید.' ) );
		}
		if ( ! class_exists( 'JMPAI_JetEngine' ) || ! JMPAI_JetEngine::is_active() ) {
			wp_send_json_error( array( 'message' => 'JetEngine فعال نیست.' ) );
		}
		$post_type = sanitize_key( $_POST['jet_post_type'] ?? '' );
		if ( ! $post_type ) {
			wp_send_json_error( array( 'message' => 'نوع محتوا مشخص نشده است.' ) );
		}

		$raw = JMPAI_JetEngine::raw_structure( $post_type );
		if ( ! $raw || '[]' === $raw || '{}' === $raw ) {
			wp_send_json_error( array( 'message' => 'ساختاری از JetEngine برای تحلیل پیدا نشد. مطمئن شوید فیلدها در JetEngine ساخته شده‌اند.' ) );
		}

		$allowed = 'text, textarea, wysiwyg, number, select, radio, checkbox, switcher, date, time, colorpicker, iconpicker';

		$system  = JMPAI_Prompt_Builder::base_system();
		$system .= "\nتو یک متخصص وردپرس و JetEngine هستی که ساختار داده را تحلیل می‌کند.";

		$user  = "ساختار خام تنظیمات JetEngine یک سایت وردپرسی زیر آمده است. وظیفه تو استخراج فهرست فیلدهای سفارشی مربوط به post type «{$post_type}» است.\n\n";
		$user .= "ساختار خام (JSON):\n{$raw}\n\n";
		$user .= "راهنما:\n";
		$user .= "- کلیدهای meta_fields یا fields معمولاً حاوی فیلدها هستند.\n";
		$user .= "- allowed_post_type یا post_type مشخص می‌کند فیلد به کدام نوع محتوا مربوط است. فقط فیلدهای «{$post_type}» را بردار.\n";
		$user .= "- sample_meta_keys کلیدهای متای واقعی یک پست همین نوع است؛ برای تأیید نام فیلدها از آن کمک بگیر.\n";
		$user .= "- name باید همان کلید متای واقعی باشد (بدون تغییر).\n";
		$user .= "- type را فقط یکی از این‌ها بگذار: {$allowed}. اگر نوع فیلد رسانه/گالری/تکرارشونده بود، آن فیلد را کلاً حذف کن چون قابل پر شدن با متن نیست.\n";
		$user .= "- اگر فیلد select یا radio است، مقادیر مجاز را در options بده.\n";
		$user .= "- اگر مطمئن نیستی فیلدی به این نوع محتوا مربوط است، آن را نیاور. حدس نزن و فیلد از خودت نساز.\n\n";
		$user .= "خروجی فقط JSON معتبر:\n";
		$user .= '{"fields":[{"name":"کلید_متا","title":"عنوان فارسی فیلد","type":"text","options":[{"value":"...","label":"..."}],"description":""}],"notes":"توضیح کوتاه درباره آنچه یافتی"}';
		$user .= "\nهیچ متن یا بک‌تیک خارج از JSON نده. اگر هیچ فیلدی نیافتی، آرایه fields را خالی بگذار.";

		wp_send_json_success( array(
			'system'    => $system,
			'user'      => $user,
			'opts'      => array( 'json' => true, 'max_tokens' => 2500, 'temperature' => 0.2, 'timeout' => 180, 'retries' => 0, 'task' => 'generation', 'direct_curl' => true, 'preferred_provider' => sanitize_key( JMPAI_Settings::get( 'primary_provider', 'gapgpt' ) ) ),
			'post_type' => $post_type,
		) );
	}

	/**
	 * ذخیره فیلدهای استخراج‌شده توسط هوش مصنوعی.
	 */
	public function save_jet_repair() {
		$this->guard();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'دسترسی کافی ندارید.' ) );
		}
		$post_type = sanitize_key( $_POST['jet_post_type'] ?? '' );
		$fields    = json_decode( wp_unslash( $_POST['fields'] ?? '[]' ), true );
		if ( ! $post_type || ! is_array( $fields ) ) {
			wp_send_json_error( array( 'message' => 'داده نامعتبر است.' ) );
		}
		$count = JMPAI_JetEngine::save_repaired( $post_type, $fields );
		wp_send_json_success( array(
			'saved'  => $count,
			'fields' => JMPAI_JetEngine::fields_for( $post_type ),
		) );
	}

	/**
	 * پاک کردن فیلدهای ترمیم‌شده.
	 */
	public function clear_jet_repair() {
		$this->guard();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'دسترسی کافی ندارید.' ) );
		}
		JMPAI_JetEngine::clear_repaired( sanitize_key( $_POST['jet_post_type'] ?? '' ) );
		wp_send_json_success( array( 'cleared' => true ) );
	}

	/**
	 * فهرست post typeهایی که فیلد JetEngine دارند (برای انتخاب هدف).
	 */
	public function jet_post_types() {
		$this->guard();
		if ( ! class_exists( 'JMPAI_JetEngine' ) || ! JMPAI_JetEngine::is_active() ) {
			wp_send_json_success( array( 'types' => array(), 'active' => false ) );
		}
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( in_array( $pt->name, array( 'attachment' ), true ) ) {
				continue;
			}
			$fields = JMPAI_JetEngine::fields_for( $pt->name );
			$out[] = array(
				'name'  => $pt->name,
				'label' => $pt->labels->singular_name ?? $pt->name,
				'count' => count( $fields ),
			);
		}
		wp_send_json_success( array( 'types' => $out, 'active' => true ) );
	}

	/**
	 * پاک‌سازی پیکربندی ورودی.
	 */
	private function sanitize_cfg( $post ) {
		$images = json_decode( wp_unslash( $post['user_images'] ?? '[]' ), true );
		return array(
			'content_type' => in_array( $post['content_type'] ?? 'article', array( 'article', 'product' ), true ) ? $post['content_type'] : 'article',
			'mode'         => in_array( $post['mode'] ?? 'easy', array( 'easy', 'advanced' ), true ) ? $post['mode'] : 'easy',
			'title'        => sanitize_text_field( $post['title'] ?? '' ),
			'length'       => sanitize_text_field( $post['length'] ?? 'medium' ),
			'goal'         => sanitize_text_field( $post['goal'] ?? 'general' ),
			'template'     => sanitize_text_field( $post['template'] ?? 'standard' ),
			'must_include' => sanitize_textarea_field( $post['must_include'] ?? '' ),
			'must_exclude' => sanitize_textarea_field( $post['must_exclude'] ?? '' ),
			'user_faqs'    => sanitize_textarea_field( $post['user_faqs'] ?? '' ),
			'price'         => sanitize_text_field( $post['price'] ?? '' ),
			'use_elementor' => ! empty( $post['use_elementor'] ) ? 1 : 0,
			'post_type'     => sanitize_key( $post['post_type'] ?? '' ),
			'want_faq'     => ! empty( $post['want_faq'] ) ? 1 : 0,
			'image_count'  => max( 2, (int) ( $post['image_count'] ?? 2 ) ),
			'want_table'   => ! empty( $post['want_table'] ) ? 1 : 0,
			'want_specs'   => ! empty( $post['want_specs'] ) ? 1 : 0,
			'want_proscons'=> ! empty( $post['want_proscons'] ) ? 1 : 0,
			// لینک‌دهی خودکار: پیش‌فرض روشن؛ اگر کاربر در حالت پیشرفته خاموش کند فقط لینک‌های دستی اعمال می‌شوند.
			'auto_link'    => isset( $post['auto_link'] ) ? ( ! empty( $post['auto_link'] ) ? 1 : 0 ) : 1,
			// توضیح تکمیلی کاربر برای قالب در همین تولید.
			'template_note' => sanitize_textarea_field( $post['template_note'] ?? '' ),
			'user_images'  => is_array( $images ) ? array_slice( $images, 0, 6 ) : array(),
			'targeted'     => $this->get_targeted_links( $post ),
		);
	}
}
