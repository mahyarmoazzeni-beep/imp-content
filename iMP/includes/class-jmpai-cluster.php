<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * تولید خوشه محتوایی (Hub & Spoke): مقاله مادر + مقالات مکمل با لینک‌سازی متقابل.
 */
class JMPAI_Cluster {

	/**
	 * گام ۱: طراحی نقشه خوشه (بدون تولید کامل) برای تأیید کاربر.
	 *
	 * @param string $topic
	 * @return array|WP_Error { mother, spokes[], category, tags[] }
	 */
	/**
	 * فقط پرامپت طراحی خوشه (برای ارسال client-side).
	 *
	 * @return array [ $system, $user ]
	 */
	public static function plan_prompt( $topic ) {
		$sys = JMPAI_Prompt_Builder::base_system();
		$user  = "برای موضوع «{$topic}» یک نقشه خوشه محتوایی (Hub & Spoke) طراحی کن.\n";
		$user .= "یک «مقاله مادر» جامع که نقش هاب را دارد و دقیقاً ۵ «مقاله مکمل» (spoke) که هرکدام یک زیرموضوع تخصصی را پوشش می‌دهند و باید به مقاله مادر و در صورت ارتباط به یکدیگر لینک شوند.\n";
		$user .= "همچنین یک دسته‌بندی پیشنهادی و چند تگ مشترک پیشنهاد بده.\n\n";
		$user .= "خروجی فقط JSON:\n";
		$user .= '{"mother":{"title":"...","focus_keyword":"..."},"spokes":[{"title":"...","focus_keyword":"...","links_to_siblings":[0,2]}],"category":"...","tags":["..."]}';
		$user .= "\n\nمهم: فقط و فقط JSON خام و معتبر برگردان. هیچ متن یا بک‌تیک (```) قبل یا بعد نگذار. پاسخ با { شروع و با } تمام شود.";
		return array( $sys, $user );
	}

	/**
	 * نقشه پشتیبان سریع؛ وقتی سرویس AI موقتاً 503/timeout می‌دهد رابط متوقف نمی‌شود.
	 */
	public static function fallback_plan( $topic ) {
		$topic = trim( sanitize_text_field( $topic ) );
		$base  = $topic ?: __( 'موضوع اصلی', 'jmp-ai' );
		$mother = sprintf( __( 'راهنمای جامع %s؛ از مفاهیم پایه تا نکات کاربردی', 'jmp-ai' ), $base );
		$patterns = array(
			__( '%s چیست؟ آشنایی با مفاهیم و اصول پایه', 'jmp-ai' ),
			__( 'کاربردها، مزایا و محدودیت‌های %s', 'jmp-ai' ),
			__( 'آموزش گام‌به‌گام %s و روش اجرای درست', 'jmp-ai' ),
			__( 'اشتباهات رایج در %s و راه‌های جلوگیری از آن‌ها', 'jmp-ai' ),
			__( 'مقایسه روش‌ها و انتخاب بهترین راهکار برای %s', 'jmp-ai' ),
		);
		$spokes = array();
		foreach ( $patterns as $i => $pattern ) {
			$siblings = array_values( array_filter( array( $i - 1, $i + 1 ), function( $n ) { return $n >= 0 && $n <= 4; } ) );
			$spokes[] = array(
				'title'             => sprintf( $pattern, $base ),
				'focus_keyword'     => $base,
				'links_to_siblings' => $siblings,
			);
		}
		$words = preg_split( '/\s+/u', $base, -1, PREG_SPLIT_NO_EMPTY );
		$category = implode( ' ', array_slice( $words, 0, 5 ) );
		return array(
			'mother'   => array( 'title' => $mother, 'focus_keyword' => $base ),
			'spokes'   => $spokes,
			'category' => $category ?: $base,
			'tags'     => array_values( array_unique( array_filter( array( $base, 'آموزش ' . $base, 'راهنمای ' . $base ) ) ) ),
			'_fallback'=> true,
		);
	}

	public static function plan( $topic ) {
		list( $sys, $user ) = self::plan_prompt( $topic );

		$client = new JMPAI_AI_Client();
		$res    = $client->complete( $sys, $user, array( 'json' => true, 'max_tokens' => 2048, 'timeout' => 180, 'retries' => 0, 'task' => 'cluster', 'direct_curl' => true ) );
		if ( ! $res['success'] ) {
			return new WP_Error( 'jmpai_cluster', $res['error'] );
		}
		$data = JMPAI_AI_Client::extract_json( $res['content'] );
		if ( ! $data || empty( $data['mother'] ) ) {
			return new WP_Error( 'jmpai_cluster', __( 'طراحی خوشه ناموفق بود.', 'jmp-ai' ) );
		}
		return $data;
	}

	/**
	 * گام ۲: صف‌بندی کل خوشه برای تولید.
	 * ابتدا مقاله مادر، سپس مکمل‌ها — با متادیتای خوشه تا لینک‌سازی پس از تولید انجام شود.
	 *
	 * @param array $plan خروجی plan() (احتمالاً ویرایش‌شده توسط کاربر).
	 * @return array { cluster_id, queued }
	 */
	public static function enqueue_plan( $plan ) {
		$cluster_id = 'cl_' . wp_generate_password( 8, false );
		$queued     = 0;
		$blocked    = array();
		$plan       = is_array( $plan ) ? $plan : array();

		$mother_title = sanitize_text_field( $plan['mother']['title'] ?? '' );
		$mother_allowed = false;
		if ( $mother_title ) {
			$duplicate = JMPAI_Site_Scanner::duplicate_blocker( $mother_title );
			if ( is_wp_error( $duplicate ) ) {
				$blocked[] = array( 'title' => $mother_title, 'reason' => $duplicate->get_error_message() );
			} else {
				$mother_cfg = array(
					'content_type' => 'article',
					'mode'         => 'advanced',
					'title'        => $mother_title,
					'template'     => 'standard',
					'length'       => 'long',
					'goal'         => 'general',
					'want_table'   => 1,
					'want_specs'   => 1,
					'want_faq'     => 1,
					'want_proscons'=> 0,
					'image_count'  => 2,
					'cluster'      => array(
						'id'       => $cluster_id,
						'role'     => 'mother',
						'category' => $plan['category'] ?? '',
						'tags'     => $plan['tags'] ?? array(),
					),
				);
				JMPAI_Queue::add( $mother_cfg );
				$queued++;
				$mother_allowed = true;
			}
		}

		if ( $mother_allowed ) foreach ( (array) ( $plan['spokes'] ?? array() ) as $i => $spoke ) {
			$spoke_title = sanitize_text_field( $spoke['title'] ?? '' );
			if ( ! $spoke_title ) { continue; }
			$duplicate = JMPAI_Site_Scanner::duplicate_blocker( $spoke_title );
			if ( is_wp_error( $duplicate ) ) {
				$blocked[] = array( 'title' => $spoke_title, 'reason' => $duplicate->get_error_message() );
				continue;
			}
			$spoke_cfg = array(
				'content_type' => 'article',
				'mode'         => 'advanced',
				'title'        => $spoke_title,
				'template'     => 'standard',
				'length'       => 'medium',
				'goal'         => 'general',
				'want_table'   => 1,
				'want_specs'   => 0,
				'want_faq'     => 1,
				'want_proscons'=> 0,
				'image_count'  => 2,
				'cluster'      => array(
					'id'         => $cluster_id,
					'role'       => 'spoke',
					'index'      => $i,
					'mother'     => $mother_title,
					'category'   => $plan['category'] ?? '',
					'tags'       => $plan['tags'] ?? array(),
				),
			);
			JMPAI_Queue::add( $spoke_cfg );
			$queued++;
		}

		set_transient( 'jmpai_cluster_' . $cluster_id, array( 'plan' => $plan, 'posts' => array(), 'expected' => $queued ), DAY_IN_SECONDS * 7 );
		return array( 'cluster_id' => $cluster_id, 'queued' => $queued, 'blocked' => $blocked );
	}

	/**
	 * ثبت پست تولیدشده در خوشه و انجام لینک‌سازی متقابل وقتی کامل شد.
	 *
	 * @param string $cluster_id
	 * @param array  $cluster_meta متای خوشه آیتم صف.
	 * @param int    $post_id
	 */
	public static function register_post( $cluster_id, $cluster_meta, $post_id ) {
		$store = get_transient( 'jmpai_cluster_' . $cluster_id );
		if ( ! $store ) {
			return;
		}
		$role  = $cluster_meta['role'] ?? 'spoke';
		$key   = ( 'mother' === $role ) ? 'mother' : 'spoke_' . ( $cluster_meta['index'] ?? 0 );
		$store['posts'][ $key ] = $post_id;

		// دسته و تگ.
		if ( ! empty( $cluster_meta['category'] ) ) {
			$term = term_exists( $cluster_meta['category'], 'category' );
			if ( ! $term ) {
				$term = wp_insert_term( $cluster_meta['category'], 'category' );
			}
			if ( ! is_wp_error( $term ) ) {
				wp_set_post_categories( $post_id, array( (int) $term['term_id'] ), true );
			}
		}
		if ( ! empty( $cluster_meta['tags'] ) ) {
			wp_set_post_tags( $post_id, $cluster_meta['tags'], true );
		}

		set_transient( 'jmpai_cluster_' . $cluster_id, $store, DAY_IN_SECONDS * 7 );

		// اگر همه (۱ مادر + ۵ مکمل) آماده شد، لینک‌سازی کن.
		$expected = isset( $store['expected'] ) ? max( 1, (int) $store['expected'] ) : ( 1 + count( $store['plan']['spokes'] ) );
		if ( count( $store['posts'] ) >= $expected ) {
			self::interlink( $store );
			delete_transient( 'jmpai_cluster_' . $cluster_id );
		}
	}

	/**
	 * لینک‌سازی متقابل بین اعضای خوشه.
	 */
	private static function interlink( $store ) {
		$mother_id = $store['posts']['mother'] ?? 0;
		if ( ! $mother_id ) {
			return;
		}
		$mother_link = '<a href="' . get_permalink( $mother_id ) . '">' . get_the_title( $mother_id ) . '</a>';

		// جعبه لینک به مکمل‌ها در انتهای مقاله مادر.
		$spoke_links = array();
		foreach ( $store['plan']['spokes'] as $i => $spoke ) {
			$sid = $store['posts'][ 'spoke_' . $i ] ?? 0;
			if ( $sid ) {
				$spoke_links[ $i ] = '<a href="' . get_permalink( $sid ) . '">' . get_the_title( $sid ) . '</a>';
			}
		}
		if ( $spoke_links ) {
			$box = '<div class="jmpai-cluster-box"><h3>مقالات مرتبط در این مجموعه</h3><ul><li>' . implode( '</li><li>', $spoke_links ) . '</li></ul></div>';
			self::append_content( $mother_id, $box );
		}

		// هر مکمل: لینک به مادر + خواهرها.
		foreach ( $store['plan']['spokes'] as $i => $spoke ) {
			$sid = $store['posts'][ 'spoke_' . $i ] ?? 0;
			if ( ! $sid ) {
				continue;
			}
			$links = array( 'بازگشت به راهنمای اصلی: ' . $mother_link );
			$sibs  = $spoke['links_to_siblings'] ?? array();
			foreach ( $sibs as $sib_idx ) {
				if ( isset( $spoke_links[ $sib_idx ] ) && $sib_idx != $i ) {
					$links[] = $spoke_links[ $sib_idx ];
				}
			}
			$box = '<div class="jmpai-cluster-box"><h3>ادامه مطلب</h3><ul><li>' . implode( '</li><li>', $links ) . '</li></ul></div>';
			self::append_content( $sid, $box );
		}
	}

	private static function append_content( $post_id, $html ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $post->post_content . "\n\n" . $html,
			)
		);
	}
}
