<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * تحلیل استراتژی محتوایی کل سایت.
 */
class JMPAI_Strategy {

	/**
	 * جمع‌آوری آمار سایت + تحلیل هوش مصنوعی.
	 *
	 * @return array|WP_Error
	 */
	/**
	 * فقط پرامپت تحلیل استراتژی (برای client-side).
	 *
	 * @return array { system, user, stats }
	 */
	public static function analyze_prompt() {
		if ( ! JMPAI_Site_Scanner::last_scan() ) {
			JMPAI_Site_Scanner::scan();
		}
		$stats = self::collect_stats();

		$sys  = JMPAI_Prompt_Builder::base_system();
		$user  = "بر اساس داده‌های واقعی سایت زیر، یک تحلیل استراتژی محتوایی ارائه بده.\n\n";
		$user .= "آمار سایت:\n";
		$user .= "- تعداد مقالات: {$stats['posts']}\n";
		$user .= "- تعداد برگه‌ها: {$stats['pages']}\n";
		if ( $stats['has_woo'] ) {
			$user .= "- تعداد محصولات: {$stats['products']}\n";
			$user .= "- دسته‌های محصول بدون توضیحات: {$stats['empty_cats']}\n";
		}
		$user .= "- مقالات کوتاه (زیر ۳۰۰ کلمه): {$stats['thin']}\n";
		$user .= "- مقالاتی که بیش از ۱۸۰ روز ویرایش نشده‌اند: {$stats['stale']}\n\n";
		$user .= "عناوین موجود سایت:\n";
		foreach ( $stats['titles'] as $t ) {
			$user .= "- {$t}\n";
		}
		$user .= "\nبا توجه به این داده‌ها، خروجی فقط JSON بده:\n";
		$user .= '{"content_gaps":["موضوعاتی که سایت کم دارد"],"weak_descriptions":["محصولات/دسته‌هایی که نیاز به توضیح بهتر دارند"],"update_needed":["عناوینی که باید آپدیت شوند"],"suggested_clusters":[{"mother":"موضوع مادر","spokes":["مکمل۱","مکمل۲"]}],"priority_actions":["۳ تا ۵ اقدام اولویت‌دار"]}';
		$user .= "\n\nمهم: فقط و فقط JSON خام و معتبر برگردان. هیچ متن یا بک‌تیک (```) قبل یا بعد نگذار. پاسخ با { شروع و با } تمام شود.";

		return array( 'system' => $sys, 'user' => $user, 'stats' => $stats );
	}

	public static function analyze() {
		$p     = self::analyze_prompt();
		$stats = $p['stats'];

		$client = new JMPAI_AI_Client();
		$res    = $client->complete( $p['system'], $p['user'], array( 'json' => true, 'max_tokens' => 3072, 'timeout' => 180, 'retries' => 0, 'task' => 'strategy', 'direct_curl' => true ) );
		if ( ! $res['success'] ) {
			return new WP_Error( 'jmpai_strategy', $res['error'] );
		}
		$data = JMPAI_AI_Client::extract_json( $res['content'] );
		if ( ! $data ) {
			return new WP_Error( 'jmpai_strategy', __( 'تحلیل قابل پردازش نبود.', 'jmp-ai' ) );
		}
		$data['_stats'] = $stats;
		return $data;
	}

	/**
	 * جمع‌آوری آمار واقعی سایت.
	 */
	private static function collect_stats() {
		$posts    = wp_count_posts( 'post' );
		$pages     = wp_count_posts( 'page' );
		$has_woo   = class_exists( 'WooCommerce' );
		$products  = $has_woo ? wp_count_posts( 'product' ) : null;

		// مقالات کم‌حجم و کهنه.
		$thin  = 0;
		$stale = 0;
		$titles = array();
		$q = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
			)
		);
		$threshold = strtotime( '-180 days' );
		foreach ( $q->posts as $p ) {
			$titles[] = $p->post_title;
			if ( self::word_count( $p->post_content ) < 300 ) {
				$thin++;
			}
			if ( strtotime( $p->post_modified ) < $threshold ) {
				$stale++;
			}
		}
		$titles = array_slice( $titles, 0, 60 );

		// دسته‌های محصول بدون توضیحات.
		$empty_cats = 0;
		if ( $has_woo ) {
			$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
			if ( ! is_wp_error( $cats ) ) {
				foreach ( $cats as $c ) {
					if ( empty( trim( $c->description ) ) ) {
						$empty_cats++;
					}
				}
			}
		}

		return array(
			'posts'      => (int) $posts->publish,
			'pages'      => (int) $pages->publish,
			'products'   => $has_woo ? (int) $products->publish : 0,
			'has_woo'    => $has_woo,
			'thin'       => $thin,
			'stale'      => $stale,
			'empty_cats' => $empty_cats,
			'titles'     => $titles,
		);
	}
	private static function word_count( $text ) {
		if ( preg_match_all( '/[\p{L}\p{N}]+/u', wp_strip_all_tags( (string) $text ), $m ) ) {
			return count( $m[0] );
		}
		return str_word_count( wp_strip_all_tags( (string) $text ) );
	}

}
