<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * آپدیت خودکار محتوای قدیمی: تحلیل و پیشنهاد بهبود برای نوشته‌های موجود.
 */
class JMPAI_Optimizer {

	/**
	 * فهرست قدیمی‌ترین/کم‌بازدیدترین پست‌ها برای انتخاب.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function candidates( $limit = 20, $type = 'post', $page = 1, $search = '' ) {
		$allowed = array( 'all', 'post', 'page', 'category' );
		if ( post_type_exists( 'product' ) ) { $allowed[] = 'product'; }
		if ( ! in_array( $type, $allowed, true ) ) { $type = 'post'; }

		$limit  = max( 1, min( 100, (int) $limit ) );
		$page   = max( 1, (int) $page );
		$search = sanitize_text_field( $search );

		if ( 'all' === $type ) {
			$post_types = array( 'post', 'page' );
			if ( post_type_exists( 'product' ) ) { $post_types[] = 'product'; }
			$items = array();
			$qargs = array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'orderby'        => $search ? 'relevance' : 'modified',
				'order'          => $search ? 'DESC' : 'ASC',
				'no_found_rows'  => true,
			);
			if ( $search ) { $qargs['s'] = $search; }
			$q = new WP_Query( $qargs );
			foreach ( $q->posts as $p ) {
				$items[] = array(
					'id'       => $p->ID,
					'title'    => $p->post_title,
					'type'     => $p->post_type,
					'kind'     => $p->post_type,
					'modified' => get_the_modified_date( 'Y-m-d', $p->ID ),
					'words'    => self::word_count( $p->post_content ),
					'edit'     => get_edit_post_link( $p->ID, 'raw' ),
				);
			}
			$taxonomies = array( 'category' );
			if ( taxonomy_exists( 'product_cat' ) ) { $taxonomies[] = 'product_cat'; }
			$targs = array( 'taxonomy' => $taxonomies, 'hide_empty' => false, 'number' => 300, 'orderby' => 'name', 'order' => 'ASC' );
			if ( $search ) { $targs['search'] = $search; }
			$terms = get_terms( $targs );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $t ) {
					$items[] = array(
						'id'       => 'term:' . $t->term_id,
						'term_id'  => (int) $t->term_id,
						'title'    => $t->name,
						'type'     => 'category',
						'kind'     => 'category',
						'modified' => $t->taxonomy,
						'words'    => self::word_count( $t->description ),
						'edit'     => get_edit_term_link( $t->term_id, $t->taxonomy ),
					);
				}
			}
			$total  = count( $items );
			$offset = ( $page - 1 ) * $limit;
			return array(
				'items'    => array_slice( $items, $offset, $limit ),
				'total'    => $total,
				'pages'    => max( 1, (int) ceil( $total / $limit ) ),
				'page'     => $page,
				'per_page' => $limit,
			);
		}

		if ( 'category' === $type ) {
			$taxonomies = array( 'category' );
			if ( taxonomy_exists( 'product_cat' ) ) { $taxonomies[] = 'product_cat'; }
			$args = array(
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'number'     => $limit,
				'offset'     => ( $page - 1 ) * $limit,
				'orderby'    => 'name',
				'order'      => 'ASC',
			);
			$count_args = array( 'taxonomy' => $taxonomies, 'hide_empty' => false, 'fields' => 'count' );
			if ( $search ) { $args['search'] = $search; $count_args['search'] = $search; }
			$terms = get_terms( $args );
			$total = (int) get_terms( $count_args );
			if ( is_wp_error( $terms ) ) { $terms = array(); $total = 0; }
			$out = array();
			foreach ( $terms as $t ) {
				$out[] = array(
					'id'       => 'term:' . $t->term_id,
					'term_id'  => (int) $t->term_id,
					'title'    => $t->name,
					'type'     => 'category',
					'kind'     => 'category',
					'modified' => $t->taxonomy,
					'words'    => self::word_count( $t->description ),
					'edit'     => get_edit_term_link( $t->term_id, $t->taxonomy ),
				);
			}
			return array(
				'items'    => $out,
				'total'    => $total,
				'pages'    => max( 1, (int) ceil( $total / $limit ) ),
				'page'     => $page,
				'per_page' => $limit,
			);
		}

		$qargs = array(
			'post_type'      => $type,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'paged'          => $page,
			'orderby'        => $search ? 'relevance' : 'modified',
			'order'          => $search ? 'DESC' : 'ASC',
			'no_found_rows'  => false,
		);
		if ( $search ) { $qargs['s'] = $search; }
		$q = new WP_Query( $qargs );
		$out = array();
		foreach ( $q->posts as $p ) {
			$out[] = array(
				'id'       => $p->ID,
				'title'    => $p->post_title,
				'type'     => $p->post_type,
				'kind'     => $p->post_type,
				'modified' => get_the_modified_date( 'Y-m-d', $p->ID ),
				'words'    => self::word_count( $p->post_content ),
				'edit'     => get_edit_post_link( $p->ID, 'raw' ),
			);
		}

		$total = (int) $q->found_posts;
		$pages = max( 1, (int) $q->max_num_pages );
		return array(
			'items'    => $out,
			'total'    => $total,
			'pages'    => $pages,
			'page'     => min( $page, $pages ),
			'per_page' => $limit,
		);
	}

	private static function parse_target_id( $raw ) {
		$raw = (string) $raw;
		if ( preg_match( '/^term:(\d+)$/', $raw, $m ) ) {
			return array( 'type' => 'category', 'id' => (int) $m[1] );
		}
		return array( 'type' => 'post', 'id' => (int) $raw );
	}

	/**
	 * تحلیل یک پست و پیشنهاد بهبود.
	 *
	 * @param int $post_id
	 * @return array|WP_Error
	 */
	/**
	 * فقط پرامپت تحلیل یک پست (برای client-side).
	 *
	 * @return array|WP_Error { system, user, post_id }
	 */
	public static function analyze_prompt( $post_id, $target_type = 'post', $user_context = '' ) {
		$parsed = self::parse_target_id( $post_id );
		if ( ! JMPAI_Content_Versions::can_edit( $parsed['type'], $parsed['id'] ) ) { return new WP_Error( 'jmpai_forbidden_target', 'مجوز ویرایش این محتوا وجود ندارد.' ); }
		$context = trim( sanitize_textarea_field( $user_context ) );

		if ( 'category' === $parsed['type'] ) {
			$term_id = $parsed['id'];
			$term = get_term( $term_id );
			if ( ! $term || is_wp_error( $term ) ) { return new WP_Error( 'jmpai_opt', __( 'دسته‌بندی یافت نشد.', 'jmp-ai' ) ); }
			$sys = JMPAI_Prompt_Builder::base_system();
			$desc = wp_strip_all_tags( $term->description );
			$user = "این دسته‌بندی سایت را برای بهبود واقعی سئو و تجربه کاربر تحلیل کن.\nنام دسته‌بندی: {$term->name}\nتاکسونومی: {$term->taxonomy}\nتوضیح فعلی: " . ( $desc ?: 'ندارد' ) . "\n";
			if ( $context ) {
				$user .= "اصلاح قطعی کاربر درباره موضوع درست: {$context}\nاین توضیح منبع حقیقت است؛ موضوع را از روی متن قدیمی دوباره حدس نزن و تمام پیشنهادها را دقیقاً با همین اصلاح هماهنگ کن.\n";
			}
			$user .= "پیشنهاد بده: عنوان بهتر، موضوع دقیق، متادیسکریپشن، توضیح تکمیلی HTML، ۴ تا ۶ FAQ اختصاصی، لینک‌های داخلی واقعی از همان سایت، جدول مرتبط و ALT تصاویر. پاسخ‌های FAQ عمومی و تکراری نباشند. خروجی فقط JSON با کلیدهای better_title, better_topic, better_meta, content_excerpt, layout_suggestions, add_content, new_faq, internal_links, suggested_table, related_keywords, image_alts, image_alt_summary, notes باشد.";
			return array( 'system' => $sys, 'user' => $user, 'post_id' => 'term:' . $term_id, 'target_type' => 'category' );
		}

		$post = get_post( $parsed['id'] );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page', 'product' ), true ) ) { return new WP_Error( 'jmpai_opt', __( 'پست یافت نشد.', 'jmp-ai' ) ); }
		$post_id    = $post->ID;
		$is_product = ( 'product' === $post->post_type );
		$is_page    = ( 'page' === $post->post_type );
		$kind_fa    = $is_product ? 'صفحه محصول ووکامرس' : ( $is_page ? 'برگه' : 'مقاله' );
		$content    = wp_strip_all_tags( $post->post_content );
		$full_words = self::word_count( $content );
		$limit = 'post' === $post->post_type ? 24000 : 5200;
		if ( mb_strlen( $content, 'UTF-8' ) > $limit ) { $content = mb_substr( $content, 0, $limit, 'UTF-8' ) . "\n[متن برای تحلیل کوتاه شده است؛ درباره بخش‌های دیده‌نشده ادعای قطعی نکن.]"; }
		$links      = JMPAI_Site_Scanner::relevant_links( trim( $context . ' ' . $post->post_title ), 12 );
		$links_txt  = '';
		foreach ( $links as $l ) {
			if ( (int) ( $l['post_id'] ?? 0 ) === (int) $post_id || empty( $l['url'] ) ) { continue; }
			$links_txt .= '- ' . wp_strip_all_tags( $l['title'] ?? '' ) . ' : ' . esc_url_raw( $l['url'] ) . "\n";
		}
		if ( ! $links_txt ) { $links_txt = "هیچ لینک مرتبط معتبری در اسکن فعلی پیدا نشد.\n"; }

		$has_table  = ( false !== stripos( $post->post_content, '<table' ) ) ? 'دارد' : 'ندارد';
		$word_count = $full_words;
		$cur_meta   = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
		$images_info = self::image_alt_report( $post_id, $post->post_content );
		$images_txt  = '';
		foreach ( array_slice( $images_info['items'], 0, 15 ) as $img ) {
			$images_txt .= '- attachment_id: ' . (int) ( $img['attachment_id'] ?? 0 ) . ' | src: ' . ( $img['src'] ?? '' ) . ' | alt فعلی: ' . ( ! empty( $img['alt'] ) ? $img['alt'] : 'ندارد' ) . ( ! empty( $img['featured'] ) ? ' | تصویر شاخص' : '' ) . "\n";
		}
		if ( ! $images_txt ) { $images_txt = "تصویری در محتوا یا تصویر شاخص یافت نشد.\n"; }

		$product_context = '';
		if ( $is_product && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( $product ) {
				$attrs = array();
				foreach ( $product->get_attributes() as $attr ) {
					$name = wc_attribute_label( $attr->get_name() );
					$values = $attr->is_taxonomy() ? wc_get_product_terms( $post_id, $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
					if ( $name && ! empty( $values ) ) { $attrs[] = $name . ': ' . implode( '، ', array_map( 'wp_strip_all_tags', (array) $values ) ); }
				}
				$cats = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'names' ) );
				$product_context .= "\nاطلاعات قطعی محصول:\n";
				$product_context .= '- نام: ' . $product->get_name() . "\n";
				$product_context .= '- SKU: ' . ( $product->get_sku() ?: 'ثبت نشده' ) . "\n";
				$product_context .= '- قیمت فعلی: ' . wp_strip_all_tags( $product->get_price_html() ?: 'ثبت نشده' ) . "\n";
				$product_context .= '- وضعیت موجودی: ' . $product->get_stock_status() . "\n";
				$product_context .= '- دسته‌ها: ' . ( ! is_wp_error( $cats ) && $cats ? implode( '، ', $cats ) : 'ثبت نشده' ) . "\n";
				$product_context .= '- ویژگی‌های ثبت‌شده: ' . ( $attrs ? implode( ' | ', $attrs ) : 'ویژگی ثبت‌شده‌ای ندارد' ) . "\n";
				$product_context .= '- توضیح کوتاه فعلی: ' . wp_strip_all_tags( $product->get_short_description() ?: 'ندارد' ) . "\n";
			}
		}

		$sys  = JMPAI_Prompt_Builder::base_system();
		$user = "این {$kind_fa} موجود را برای بهبود سئو، خوانایی و کامل‌بودن تحلیل کن.\n";
		$user .= "عنوان فعلی: «{$post->post_title}»\n";
		if ( $context ) {
			$user .= "اصلاح قطعی کاربر درباره موضوع/محصول درست: {$context}\n";
			$user .= "این اصلاح منبع حقیقت است. هر تشخیص قبلی را کنار بگذار، better_topic را بر پایه همین اصلاح بنویس و تمام FAQ، جدول، متن تکمیلی، کلمات کلیدی، لینک‌ها و ALTها را با آن هماهنگ کن.\n";
		}
		$user .= "توضیحات متای فعلی: «" . ( $cur_meta ?: 'ندارد' ) . "»\n";
		$user .= "تعداد کلمات فعلی: حدود {$word_count}\nجدول در محتوا: {$has_table}\n";
		$user .= "گزارش تصاویر: کل {$images_info['total']}، بدون ALT {$images_info['missing']}، ALT ضعیف {$images_info['weak']}، ALT مناسب {$images_info['good']}\n";
		$user .= "فهرست تصاویر:\n{$images_txt}";
		$user .= $product_context;
		$user .= "\nمتن فعلی:\n{$content}\n\n";
		$user .= "لینک‌های داخلی مجاز و مرتبط از اسکن سایت:\n{$links_txt}\n";

		if ( $is_product ) {
			$user .= "نوع خروجی حتماً محصول‌محور باشد، نه مقاله عمومی. add_content باید توضیحات فروشگاهی مفید شامل معرفی روشن محصول، کاربردها، مزایا، موارد استفاده، نکات انتخاب/استفاده و محدودیت‌های واقعی باشد. suggested_table باید جدول مشخصات محصول با مقادیر واقعیِ داده‌شده باشد و هیچ مشخصه یا عددی را اختراع نکند. FAQ باید ۴ تا ۷ سؤال اختصاصی خرید، کاربرد، سازگاری، استفاده یا نگهداری همین محصول با پاسخ‌های ۲ تا ۴ جمله‌ای و غیرتکراری باشد.\n";
		} elseif ( 'post' === $post->post_type ) {
			$audit = JMPAI_Editorial_Audit::for_post( $post_id );
			if ( ! is_wp_error( $audit ) ) { $user .= "\nشواهد سئوی متن ذخیره‌شده: " . wp_json_encode( $audit, JSON_UNESCAPED_UNICODE ) . "\n"; }
			$user .= "اصل User-first، Search Intent، SEO، AEO، GEO و E-E-A-T را یکپارچه رعایت کن. پاسخ مستقیم، دقت، شکاف موضوعی واقعی، منابع معتبر و تجربه کاربر را بررسی کن. فقط بهبود ضروری و غیرتکراری بده؛ عنوان، متا و H1 موفق را حفظ کن مگر دلیل روشن داری. FAQ، جدول، لینک و متن تکمیلی اجباری نیست؛ در صورت عدم نیاز رشته یا آرایه خالی بده. برای هر توصیه شاهد از متن، محل دقیق درج/اصلاح و اقدام مشخص بنویس. داده SERP، سرچ کنسول، رتبه، کنیبالیزیشن یا صحت منابع بیرونی را بدون شواهد ادعا نکن. تغییرات دقیق داخل متن فقط پیشنهاد هستند؛ افزودن متن توسط برنامه به انتهای مقاله است.\n";
		} else {
			$user .= "نوع خروجی حتماً مقاله/برگه آموزشی باشد. add_content باید بخش‌های دانشی و کاربردی ناقص را تکمیل کند. suggested_table باید جدول موضوعی واقعی برای مقایسه، مراحل، معیارها یا جمع‌بندی نکات همین محتوا باشد. FAQ باید ۴ تا ۷ سؤال مشخص و مرتبط با نیت جستجو، هر پاسخ ۲ تا ۴ جمله و بدون عبارت‌های کلیشه‌ای باشد.\n";
		}
		$user .= "لینک‌های داخلی فقط از فهرست مجاز بالا انتخاب شوند، URL جدید نساز و برای هر لینک anchor طبیعی و قابل درج در متن بده. ALT هر تصویر باید دقیقاً به همان attachment_id یا src مربوط باشد، فارسی و توصیفی و حدود ۴۰ تا ۱۲۵ کاراکتر باشد. نام فایل، پسوند، URL، شناسه دوربین یا تاریخ را هرگز داخل ALT تکرار نکن. اگر از ماهیت دقیق تصویر مطمئن نیستی، نقش تصویر (شاخص، نمای کلی، جزئیات یا کاربرد) را همراه موضوع واقعی صفحه بنویس و رنگ، شیء یا ویژگی مشاهده‌نشده اختراع نکن.\n";
		$user .= "خروجی فقط JSON خام و معتبر با این ساختار باشد:\n";
		$user .= '{"better_title":"...","better_topic":"...","better_meta":"...","content_excerpt":"...","layout_suggestions":"<ul>...</ul>","add_content":"<h2>...</h2><p>...</p>","new_faq":[{"q":"...","a":"..."}],"internal_links":[{"anchor":"...","url":"..."}],"suggested_table":"<table>...</table>","related_keywords":["..."],"image_alts":[{"attachment_id":123,"src":"...","alt":"..."}],"image_alt_summary":{"total":0,"missing":0,"weak":0,"good":0},"image_recommendation":"...","notes":"...","seo_recommendations":[{"finding":"شاهد مشخص","location":"محل دقیق","action":"اقدام پیشنهادی","priority":"high|medium|low"}]}';
		$user .= "\nهیچ متن، توضیح یا بک‌تیک قبل و بعد JSON نگذار. داخل HTML از کوتیشن تکی استفاده کن. پاسخ کامل باشد و از placeholder، پاسخ عمومی، مشخصات ساختگی و لینک نامعتبر استفاده نکند.";

		return array( 'system' => $sys, 'user' => $user, 'post_id' => $post_id, 'target_type' => $post->post_type );
	}


	public static function analyze( $post_id ) {
		$p = self::analyze_prompt( $post_id );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$client = new JMPAI_AI_Client();
		$res    = $client->complete( $p['system'], $p['user'], array( 'json' => true, 'max_tokens' => 3072, 'timeout' => 220, 'retries' => 0, 'task' => 'optimizer', 'direct_curl' => true ) );
		if ( ! $res['success'] ) {
			return new WP_Error( 'jmpai_opt', $res['error'] );
		}
		$data = JMPAI_AI_Client::extract_json( $res['content'] );
		if ( ! $data ) {
			return new WP_Error( 'jmpai_opt', __( 'تحلیل قابل پردازش نبود.', 'jmp-ai' ) );
		}
		$data['post_id'] = $post_id;
		$data['_provider'] = $res['provider'] ?? '';
		$actual_type = sanitize_key( $p['target_type'] ?? 'post' );
		if ( class_exists( 'JMPAI_Hybrid' ) && JMPAI_Hybrid::enabled() ) {
			$data = JMPAI_Hybrid::review_optimizer( $data, $post_id, $actual_type, '', $res['provider'] ?? '' );
		}
		return self::normalize_analysis( $data, $post_id, $actual_type, '' );
	}

	/**
	 * تحلیل محلی بدون AI برای مواقعی که تمام مسیرهای اتصال ناموفق‌اند.
	 */
	public static function local_analysis( $post_id, $target_type = 'post', $user_context = '' ) {
		$parsed = self::parse_target_id( $post_id );
		if ( ! JMPAI_Content_Versions::can_edit( $parsed['type'], $parsed['id'] ) ) { return new WP_Error( 'jmpai_forbidden_target', 'مجوز ویرایش این محتوا وجود ندارد.' ); }
		if ( 'category' === $parsed['type'] ) {
			$term = get_term( $parsed['id'] );
			if ( ! $term || is_wp_error( $term ) ) { return new WP_Error( 'jmpai_opt', __( 'دسته‌بندی یافت نشد.', 'jmp-ai' ) ); }
			$ctx = trim( sanitize_textarea_field( $user_context ) );
			$subject = self::normalize_subject( $ctx ?: $term->name, $term->name );
			$desc_text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $term->description ) ) );
			$intro = $desc_text ?: 'این دسته‌بندی مجموعه‌ای از گزینه‌ها و مطالب مرتبط با ' . $subject . ' را در اختیار کاربر قرار می‌دهد.';
			$table = '<table><thead><tr><th>بخش</th><th>راهنمای انتخاب</th></tr></thead><tbody>'
				. '<tr><td>موضوع اصلی</td><td>' . esc_html( $subject ) . '</td></tr>'
				. '<tr><td>معیار بررسی</td><td>کاربرد، ویژگی‌ها، محدودیت‌ها و تناسب هر گزینه با نیاز کاربر</td></tr>'
				. '<tr><td>گام بعدی</td><td>مقایسه گزینه‌های مرتبط و مطالعه توضیحات کامل هر مورد</td></tr></tbody></table>';
			return array(
				'post_id' => 'term:' . $term->term_id,
				'target_type' => 'category',
				'content_kind' => 'category',
				'better_title' => $term->name,
				'better_topic' => $subject,
				'better_meta' => mb_substr( 'در این دسته‌بندی، گزینه‌ها و مطالب مرتبط با ' . $subject . ' را بررسی و مقایسه کنید و بر اساس کاربرد و نیاز خود انتخاب دقیق‌تری داشته باشید.', 0, 158, 'UTF-8' ),
				'content_excerpt' => wp_trim_words( $intro, 28, '…' ),
				'layout_suggestions' => '<ul><li>ابتدا معرفی کوتاه دسته‌بندی، سپس کاربردها، معیار انتخاب، موارد مرتبط و FAQ نمایش داده شود.</li><li>لینک‌ها داخل توضیحات مرتبط درج شوند.</li></ul>',
				'add_content' => '<h2>راهنمای ' . esc_html( $subject ) . '</h2><p>' . esc_html( $intro ) . '</p><h3>چطور گزینه مناسب را پیدا کنیم؟</h3><p>نیاز اصلی، کاربرد مورد انتظار، ویژگی‌ها، محدودیت‌ها و توضیحات هر مورد را مقایسه کنید و سپس گزینه‌ای را انتخاب کنید که بیشترین تناسب را با شرایط شما دارد.</p>',
				'new_faq' => array(
					array( 'q' => 'در دسته ' . $subject . ' چه مواردی قرار می‌گیرند؟', 'a' => 'مواردی در این دسته قرار می‌گیرند که از نظر موضوع و کاربرد با ' . $subject . ' ارتباط مستقیم دارند. توضیحات هر مورد را بررسی کنید تا تفاوت‌ها و کاربرد دقیق آن مشخص شود.' ),
					array( 'q' => 'برای انتخاب از دسته ' . $subject . ' به چه نکاتی توجه کنیم؟', 'a' => 'کاربرد مورد انتظار، ویژگی‌ها، محدودیت‌ها، شرایط استفاده و تناسب با نیاز خود را مقایسه کنید. انتخاب فقط بر اساس عنوان یا یک ویژگی انجام نشود.' ),
					array( 'q' => 'چطور موارد مشابه در این دسته را مقایسه کنیم؟', 'a' => 'ابتدا معیارهای مهم خود را مشخص کنید و سپس توضیحات، مشخصات و مزایا یا محدودیت‌های هر مورد را کنار هم قرار دهید. لینک‌های مرتبط داخل صفحه نیز برای بررسی عمیق‌تر مفید هستند.' ),
					array( 'q' => 'آیا توضیحات این دسته برای تصمیم‌گیری کافی است؟', 'a' => 'توضیحات دسته دید کلی می‌دهد، اما برای تصمیم نهایی باید صفحه کامل هر محصول یا مطلب را نیز بخوانید. اطلاعات اختصاصی هر مورد مبنای دقیق‌تری برای انتخاب است.' ),
				),
				'internal_links' => self::normalize_internal_links( array(), 0, $subject, 6 ),
				'suggested_table' => $table,
				'related_keywords' => self::local_related_keywords( $subject, $term->name ),
				'image_alts' => array(),
				'image_alt_summary' => array( 'total' => 0, 'missing' => 0, 'weak' => 0, 'good' => 0 ),
				'image_recommendation' => '',
				'notes' => 'تحلیل پشتیبان دسته‌بندی انجام شد.' . ( $ctx ? ' توضیح کاربر در تحلیل لحاظ شد.' : '' ),
			);
		}
		$post = get_post( $parsed['id'] );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page', 'product' ), true ) ) { return new WP_Error( 'jmpai_opt', __( 'پست یافت نشد.', 'jmp-ai' ) ); }
		$post_id      = $post->ID;
		$is_product   = ( 'product' === $post->post_type );
		$content_text = wp_strip_all_tags( $post->post_content );
		$images_info  = self::image_alt_report( $post_id, $post->post_content );
		$context_note = trim( sanitize_textarea_field( $user_context ) );

		$meta = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
		if ( ! $meta ) { $meta = get_post_meta( $post_id, 'rank_math_description', true ); }
		$focus = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
		if ( ! $focus ) { $focus = get_post_meta( $post_id, 'rank_math_focus_keyword', true ); }
		$subject = self::normalize_subject( $context_note ?: ( $focus ?: $post->post_title ), $post->post_title );
		$focus   = self::local_focus_keyword( $subject ?: $post->post_title );

		$links    = JMPAI_Site_Scanner::relevant_links( trim( $subject . ' ' . $post->post_title ), 12 );
		$internal = array();
		foreach ( $links as $l ) {
			if ( (int) ( $l['post_id'] ?? 0 ) === (int) $post_id ) { continue; }
			if ( empty( $l['url'] ) || empty( $l['title'] ) ) { continue; }
			$internal[] = array( 'anchor' => self::natural_anchor( $l['title'], $subject ), 'url' => esc_url_raw( $l['url'] ) );
			if ( count( $internal ) >= 6 ) { break; }
		}

		$image_alts = array();
		foreach ( $images_info['items'] as $index => $img ) {
			$alt = trim( (string) ( $img['alt'] ?? '' ) );
			if ( '' !== $alt && ! self::is_weak_alt_text( $alt ) ) { continue; }
			$image_alts[] = array(
				'attachment_id' => (int) ( $img['attachment_id'] ?? 0 ),
				'src'           => esc_url_raw( $img['src'] ?? '' ),
				'alt'           => self::build_local_alt( $subject, $img['src'] ?? '', $img['attachment_id'] ?? 0, ! empty( $img['featured'] ), $index + 1 ),
			);
		}

		$product = $is_product && function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : false;
		if ( $is_product ) {
			$better_title = self::local_product_title( $post->post_title, $subject, (bool) $context_note );
			$better_meta  = self::local_product_meta( $meta, $subject );
			$excerpt      = self::local_product_excerpt( $product, $subject );
		} else {
			$better_title = self::local_better_title( $post->post_title, $focus, (bool) $context_note );
			$better_meta  = self::local_meta_description( $meta, $post->post_title, $focus, $content_text, (bool) $context_note );
			$excerpt      = self::local_excerpt( $content_text, $post->post_title );
		}
		$related = $is_product ? self::local_product_related_keywords( $subject, $post->post_title ) : self::local_related_keywords( $focus, $post->post_title );

		if ( $is_product ) {
			$add_content = self::local_product_content( $post, $product, $subject );
			$faq         = self::local_product_faq( $post, $product, $subject );
			$table       = self::local_product_table( $post, $product, $subject );
			$layout      = '<ul><li>ابتدا معرفی کوتاه و ارزش پیشنهادی محصول بیاید.</li><li>ویژگی‌ها و کاربردها در بخش‌های مجزا نوشته شوند.</li><li>جدول مشخصات فقط با اطلاعات واقعی محصول تکمیل شود.</li><li>نکات انتخاب/استفاده و FAQ قبل از جمع‌بندی قرار بگیرند.</li><li>لینک‌های داخلی در جمله‌های مرتبط متن درج شوند، نه در یک فهرست جدا و تکراری.</li></ul>';
			$notes       = 'تحلیل محصول‌محور آماده شد؛ جدول مشخصات، FAQ خرید/کاربرد، لینک‌ها و ALT تصاویر براساس داده‌های واقعی محصول ساخته شده‌اند.';
		} else {
			$add_content = self::local_article_content( $post, $subject );
			$faq         = self::local_article_faq( $post->post_content, $subject );
			$table       = self::local_article_table( $post->post_content, $subject );
			$layout      = '<ul><li>مقدمه کوتاه و پاسخ‌محور باشد.</li><li>فهرست مطالب از تیترهای واقعی H2 و H3 ساخته شود.</li><li>هر بخش با مثال یا نکته عملی تکمیل شود.</li><li>جدول موضوعی قبل از FAQ و جمع‌بندی قرار بگیرد.</li><li>لینک‌های داخلی در همان پاراگراف مرتبط درج شوند.</li></ul>';
			$notes       = 'تحلیل مقاله/برگه آماده شد؛ FAQ از تیترها و متن موجود، جدول از ساختار واقعی محتوا و لینک‌ها از اسکن سایت ساخته شده‌اند.';
		}

		if ( $context_note ) { $notes .= ' اصلاح موضوع واردشده توسط کاربر به‌عنوان مرجع قطعی اعمال شد.'; }
		return array(
			'seo_audit'          => 'post' === $post->post_type ? JMPAI_Editorial_Audit::for_post( $post_id ) : null,
			'post_id'            => $post_id,
			'target_type'        => $post->post_type,
			'content_kind'       => $is_product ? 'product' : 'article',
			'better_title'       => $better_title,
			'better_topic'       => $subject,
			'better_meta'        => $better_meta,
			'content_excerpt'    => $excerpt,
			'layout_suggestions' => $layout,
			'add_content'        => $add_content,
			'new_faq'            => $faq,
			'internal_links'     => $internal,
			'suggested_table'    => $table,
			'related_keywords'   => $related,
			'image_alts'         => $image_alts,
			'image_alt_summary'  => array( 'total' => $images_info['total'], 'missing' => $images_info['missing'], 'weak' => $images_info['weak'], 'good' => $images_info['good'] ),
			'image_recommendation' => self::image_recommendation( $is_product, $images_info ),
			'notes'              => $notes,
		);
	}

	/**
	 * اعمال انتخابی پیشنهادها روی پست.
	 *
	 * @param int   $post_id
	 * @param array $apply  کلیدها: title, meta, faq, links, table => مقادیر.
	 * @return bool
	 */
	public static function apply( $post_id, $apply ) {
		$parsed = self::parse_target_id( $post_id );
		if ( $parsed['id'] <= 0 ) { return new WP_Error( 'jmpai_invalid_target', 'شناسه محتوای انتخاب‌شده معتبر نیست.' ); }
		if ( ! JMPAI_Content_Versions::can_edit( $parsed['type'], $parsed['id'] ) ) { return new WP_Error( 'jmpai_forbidden_target', 'شما مجوز ویرایش این محتوا را ندارید.' ); }
		return JMPAI_Content_Versions::run( $parsed['type'], $parsed['id'], function() use ( $post_id, $apply ) {
			return self::apply_changes( $post_id, $apply );
		} );
	}

	private static function apply_changes( $post_id, $apply ) {
		$apply  = is_array( $apply ) ? $apply : array();
		$parsed = self::parse_target_id( $post_id );
		$done   = array();
		if ( $parsed['id'] <= 0 ) {
			return new WP_Error( 'jmpai_invalid_target', 'شناسه محتوای انتخاب‌شده معتبر نیست.' );
		}

		if ( 'category' === $parsed['type'] ) {
			$term = get_term( $parsed['id'] );
			if ( ! $term || is_wp_error( $term ) ) { return false; }
			if ( ! current_user_can( 'edit_term', $term->term_id ) ) {
				return new WP_Error( 'jmpai_forbidden_target', 'شما مجوز ویرایش این دسته‌بندی را ندارید.' );
			}
			$desc = (string) $term->description;
			$original_description = $desc;
			$args = array();
			if ( ! empty( $apply['title'] ) ) { $args['name'] = sanitize_text_field( $apply['title'] ); $done[] = 'عنوان'; }
			if ( ! empty( $apply['topic'] ) ) {
				$topic = sanitize_text_field( $apply['topic'] );
				update_term_meta( $term->term_id, '_yoast_wpseo_focuskw', $topic );
				update_term_meta( $term->term_id, 'rank_math_focus_keyword', $topic );
				$done[] = 'کلمه کلیدی/موضوع';
			}
			if ( ! empty( $apply['excerpt'] ) ) { update_term_meta( $term->term_id, 'jmpai_content_excerpt', sanitize_textarea_field( $apply['excerpt'] ) ); $done[] = 'چکیده'; }
			if ( ! empty( $apply['layout'] ) ) {
				update_term_meta( $term->term_id, 'jmpai_layout_suggestions', wp_kses_post( $apply['layout'] ) );
				$desc = self::apply_layout_structure( $desc, $term->name );
				$done[] = 'ساختار محتوا';
			}
			if ( ! empty( $apply['add_content'] ) ) { $desc = self::upsert_marked_block( $desc, 'additional', wp_kses_post( $apply['add_content'] ) ); $done[] = 'محتوای تکمیلی'; }
			if ( ! empty( $apply['table'] ) ) { $desc = self::upsert_marked_block( $desc, 'table', wp_kses_post( $apply['table'] ) ); $done[] = 'جدول'; }
			if ( ! empty( $apply['faq'] ) && is_array( $apply['faq'] ) ) {
				$html = '<h2>پرسش‌های متداول</h2>';
				foreach ( $apply['faq'] as $f ) { $html .= '<h3>' . esc_html( $f['q'] ?? '' ) . '</h3><p>' . wp_kses_post( $f['a'] ?? '' ) . '</p>'; }
				$desc = self::upsert_marked_block( $desc, 'faq', $html );
				$done[] = 'FAQ';
			}
			if ( ! empty( $apply['links'] ) && is_array( $apply['links'] ) ) {
				$before = $desc;
				$desc = self::apply_internal_links_to_content( $desc, $apply['links'], $apply['topic'] ?? $term->name, 0 );
				if ( $desc !== $before ) { $done[] = 'لینک‌های داخلی درون‌متنی'; }
			}
			if ( ! empty( $apply['manual_links'] ) && is_array( $apply['manual_links'] ) ) {
				$manual = array();
				foreach ( array_slice( $apply['manual_links'], 0, 20 ) as $l ) {
					$url = esc_url_raw( $l['url'] ?? '' ); $anchor = sanitize_text_field( $l['anchor'] ?? '' );
					if ( $url && $anchor ) { $manual[] = array( 'url' => $url, 'anchor' => $anchor ); }
				}
				if ( $manual ) {
					$before = $desc;
					$desc = self::apply_internal_links_to_content( $desc, $manual, $apply['topic'] ?? $term->name, 0 );
					if ( $desc !== $before ) { $done[] = 'لینک‌های دستی درون‌متنی'; }
				}
			}
			if ( ! empty( $apply['related_keywords'] ) && is_array( $apply['related_keywords'] ) ) {
				update_term_meta( $term->term_id, '_jmpai_related_keywords', array_values( array_filter( array_map( 'sanitize_text_field', $apply['related_keywords'] ) ) ) );
				$done[] = 'عبارت‌های کلیدی مرتبط';
			}
			if ( ! empty( $apply['meta'] ) ) {
				$meta = sanitize_text_field( $apply['meta'] );
				update_term_meta( $term->term_id, '_yoast_wpseo_metadesc', $meta );
				update_term_meta( $term->term_id, 'rank_math_description', $meta );
				$done[] = 'توضیحات متا';
			}
			$args['description'] = $desc;
			$r = wp_update_term( $term->term_id, $term->taxonomy, $args );
			if ( is_wp_error( $r ) ) { return $r; }
			$stored_term = get_term( $term->term_id, $term->taxonomy );
			$stored_description = $stored_term && ! is_wp_error( $stored_term ) ? (string) $stored_term->description : $original_description;
			$content_changed = $stored_description !== $original_description;
			if ( $desc !== $original_description && ! $content_changed ) {
				return new WP_Error( 'jmpai_term_description_not_saved', 'ویرایش توضیحات دسته‌بندی در دیتابیس تأیید نشد.' );
			}
			return array( 'success' => true, 'applied' => array_values( array_unique( $done ) ), 'content_changed' => $content_changed );
		}

		$post = get_post( $parsed['id'] );
		if ( ! $post ) { return false; }
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'jmpai_forbidden_target', 'شما مجوز ویرایش این محتوا را ندارید.' );
		}
		$content = (string) $post->post_content;
		$original_content = $content;
		$update  = array( 'ID' => $post->ID );

		if ( ! empty( $apply['title'] ) ) { $update['post_title'] = sanitize_text_field( $apply['title'] ); $done[] = 'عنوان'; }
		if ( ! empty( $apply['topic'] ) ) {
			$topic = sanitize_text_field( $apply['topic'] );
			update_post_meta( $post->ID, '_yoast_wpseo_focuskw', $topic );
			update_post_meta( $post->ID, 'rank_math_focus_keyword', $topic );
			update_post_meta( $post->ID, '_aioseo_keywords', $topic );
			$done[] = 'کلمه کلیدی/موضوع';
		}
		if ( ! empty( $apply['meta'] ) ) {
			$meta = sanitize_text_field( $apply['meta'] );
			update_post_meta( $post->ID, '_yoast_wpseo_metadesc', $meta );
			update_post_meta( $post->ID, 'rank_math_description', $meta );
			$done[] = 'توضیحات متا';
		}
		if ( ! empty( $apply['excerpt'] ) ) { $update['post_excerpt'] = wp_strip_all_tags( $apply['excerpt'] ); $done[] = 'چکیده'; }
		if ( ! empty( $apply['layout'] ) ) {
			update_post_meta( $post->ID, '_jmpai_layout_suggestions', wp_kses_post( $apply['layout'] ) );
			$content = self::apply_layout_structure( $content, $apply['topic'] ?? $post->post_title );
			$done[] = 'ساختار و فهرست مطالب';
		}
		if ( ! empty( $apply['add_content'] ) ) { $content = self::upsert_marked_block( $content, 'additional', wp_kses_post( $apply['add_content'] ) ); $done[] = 'محتوای تکمیلی'; }
		if ( ! empty( $apply['faq'] ) && is_array( $apply['faq'] ) ) {
			$faq_html = '<h2>پرسش‌های متداول</h2>';
			foreach ( $apply['faq'] as $f ) { $faq_html .= '<h3>' . esc_html( $f['q'] ?? '' ) . '</h3><p>' . wp_kses_post( $f['a'] ?? '' ) . '</p>'; }
			$content = self::upsert_marked_block( $content, 'faq', $faq_html );
			JMPAI_Schema::save( $post->ID, $post->post_type, array( 'faq' => $apply['faq'], 'yoast' => array( 'meta_description' => $apply['meta'] ?? '' ) ) );
			$done[] = 'FAQ و اسکیما';
		}
		if ( ! empty( $apply['table'] ) ) { $content = self::upsert_marked_block( $content, 'table', wp_kses_post( $apply['table'] ) ); $done[] = 'جدول'; }
		if ( ! empty( $apply['links'] ) && is_array( $apply['links'] ) ) {
			$before = $content;
			$content = self::apply_internal_links_to_content( $content, $apply['links'], $apply['topic'] ?? $post->post_title, (int) $post->ID );
			if ( $content !== $before ) { $done[] = 'لینک‌های داخلی درون‌متنی'; }
		}
		// لینک‌های دستی انتخاب‌شده توسط کاربر — درون‌متنی و در جای مرتبط (نه فهرست مطالب مرتبط).
		if ( ! empty( $apply['manual_links'] ) && is_array( $apply['manual_links'] ) ) {
			$manual = array();
			foreach ( array_slice( $apply['manual_links'], 0, 20 ) as $l ) {
				$url    = esc_url_raw( $l['url'] ?? '' );
				$anchor = sanitize_text_field( $l['anchor'] ?? '' );
				if ( $url && $anchor ) {
					$manual[] = array( 'url' => $url, 'anchor' => $anchor );
				}
			}
			if ( $manual ) {
				$before  = $content;
				$content = self::apply_internal_links_to_content( $content, $manual, $apply['topic'] ?? $post->post_title, (int) $post->ID );
				if ( $content !== $before ) { $done[] = 'لینک‌های دستی درون‌متنی'; }
			}
		}
		if ( ! empty( $apply['related_keywords'] ) && is_array( $apply['related_keywords'] ) ) {
			$clean = array_values( array_filter( array_map( 'sanitize_text_field', $apply['related_keywords'] ) ) );
			$kw = array();
			foreach ( $clean as $word ) { $kw[] = array( 'keyword' => $word, 'score' => '' ); }
			update_post_meta( $post->ID, '_yoast_wpseo_focuskeywords', wp_json_encode( $kw ) );
			update_post_meta( $post->ID, '_jmpai_related_keywords', $clean );
			$done[] = 'عبارت‌های کلیدی مرتبط';
		}
		if ( ! empty( $apply['image_alts'] ) && is_array( $apply['image_alts'] ) ) {
			$count = self::apply_image_alts( $apply['image_alts'], $content );
			if ( $count || $content !== $post->post_content ) { $done[] = 'ALT تصاویر و HTML (' . $count . ')'; }
		}
		if ( ! empty( $apply['new_images'] ) && is_array( $apply['new_images'] ) ) {
			$image_result = self::apply_new_images( $post, $apply['new_images'], $content );
			if ( ! empty( $image_result['featured'] ) ) { $done[] = 'تصویر شاخص'; }
			if ( ! empty( $image_result['inserted'] ) ) { $done[] = 'تصاویر داخل محتوا (' . (int) $image_result['inserted'] . ')'; }
			if ( ! empty( $image_result['gallery'] ) ) { $done[] = ( 'product' === $post->post_type ? 'گالری محصول (' : 'گالری مقاله (' ) . (int) $image_result['gallery'] . ')'; }
		}

		$content_was_requested = $content !== $original_content;
		if ( $content_was_requested ) {
			// وردپرس ورودی نوشتاری را unslash می‌کند؛ HTML دارای بک‌اسلش باید سالم ذخیره شود.
			$update['post_content'] = wp_slash( $content );
		}
		if ( count( $update ) > 1 ) {
			$result = wp_update_post( $update, true );
			if ( is_wp_error( $result ) ) { return $result; }
			if ( ! $result ) { return new WP_Error( 'jmpai_update_failed', 'وردپرس تغییرات نوشته را ذخیره نکرد.' ); }
		}
		// تأیید بعد از نوشتن؛ قبلاً حتی اگر بدنه مقاله هیچ تغییری نمی‌کرد پیام موفقیت داده می‌شد.
		// Elementor داده نمایشی را در _elementor_data نگه می‌دارد؛ چیدمان قبلی را بازنویسی نکن.
		if ( 'product' !== $post->post_type && ! empty( $image_result['elementor_ids'] ) && 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) && JMPAI_Elementor::active() ) {
			if ( ! JMPAI_Elementor::sync_gallery( $post->ID, $image_result['elementor_ids'] ) ) {
				return new WP_Error( 'jmpai_elementor_gallery', 'گالری مقاله در داده‌های Elementor ثبت نشد. بخش‌های دیگر را بررسی کنید.' );
			}
		}
		$stored_content  = (string) get_post_field( 'post_content', $post->ID, 'raw' );
		$content_changed = $stored_content !== $original_content;
		if ( $content_was_requested && ! $content_changed ) {
			return new WP_Error( 'jmpai_content_not_saved', 'بخشی از اطلاعات ثبت شد، اما متن اصلی نوشته در دیتابیس تغییر نکرد. افزونه‌ها یا فیلترهای ویرایش محتوا را بررسی کنید.' );
		}
		$notice = '';
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			$notice = 'این برگه با Elementor ساخته شده است؛ ممکن است نمای صفحه از داده‌های Elementor خوانده شود، نه از post_content. تغییرات را در ویرایشگر Elementor هم بررسی کنید.';
		}
		return array( 'success' => true, 'applied' => array_values( array_unique( $done ) ), 'content_changed' => $content_changed, 'notice' => $notice );
	}

	private static function upsert_marked_block( $content, $key, $html ) {
		$key = sanitize_key( $key );
		$start = '<!-- jmpai-' . $key . '-start -->';
		$end   = '<!-- jmpai-' . $key . '-end -->';
		$block = $start . "\n" . trim( (string) $html ) . "\n" . $end;
		$pattern = '#\\s*' . preg_quote( $start, '#' ) . '[\\s\\S]*?' . preg_quote( $end, '#' ) . '\\s*#u';
		if ( preg_match( $pattern, $content ) ) { return rtrim( preg_replace( $pattern, "\n\n" . $block . "\n\n", $content, 1 ) ); }
		return rtrim( (string) $content ) . "\n\n" . $block;
	}

	private static function apply_layout_structure( $content, $topic = '' ) {
		$content = (string) $content;
		$content = preg_replace( '/(?:<br\\s*\\/?>(?:\\s|&nbsp;)*){3,}/iu', '<br><br>', $content );
		$content = preg_replace( '/(?:<p>(?:\\s|&nbsp;)*<\\/p>\\s*){2,}/iu', '', $content );
		$headings = array();
		$index = 0;
		$content = preg_replace_callback( '#<h([23])([^>]*)>([\\s\\S]*?)</h\\1>#iu', function( $m ) use ( &$headings, &$index ) {
			$index++;
			$text = trim( wp_strip_all_tags( $m[3] ) );
			if ( ! $text ) { return $m[0]; }
			$id = 'jmpai-section-' . $index;
			$attrs = $m[2];
			if ( preg_match( "/\\sid=[\"'][^\"']+[\"']/iu", $attrs ) ) {
				preg_match( "/\\sid=[\"']([^\"']+)[\"']/iu", $attrs, $im );
				if ( ! empty( $im[1] ) ) { $id = sanitize_html_class( $im[1] ); }
			} else { $attrs .= ' id="' . esc_attr( $id ) . '"'; }
			$headings[] = array( 'level' => (int) $m[1], 'id' => $id, 'text' => $text );
			return '<h' . $m[1] . $attrs . '>' . $m[3] . '</h' . $m[1] . '>';
		}, $content );
		if ( empty( $headings ) ) {
			$heading = trim( sanitize_text_field( $topic ) );
			$content .= "\n\n<h2 id=\"jmpai-section-1\">" . esc_html( $heading ?: 'اطلاعات تکمیلی' ) . '</h2>';
			$headings[] = array( 'level' => 2, 'id' => 'jmpai-section-1', 'text' => $heading ?: 'اطلاعات تکمیلی' );
		}
		$toc = '<nav class="jmpai-toc" aria-label="فهرست مطالب"><strong>فهرست مطالب</strong><ul>';
		foreach ( array_slice( $headings, 0, 20 ) as $h ) { $toc .= '<li class="level-' . (int) $h['level'] . '"><a href="#' . esc_attr( $h['id'] ) . '">' . esc_html( $h['text'] ) . '</a></li>'; }
		$toc .= '</ul></nav>';
		$content = preg_replace( '#\\s*<!-- jmpai-layout-start -->[\\s\\S]*?<!-- jmpai-layout-end -->\\s*#u', '', $content );
		$block = '<!-- jmpai-layout-start -->' . $toc . '<!-- jmpai-layout-end -->';
		if ( preg_match( '#</p>#iu', $content, $m, PREG_OFFSET_CAPTURE ) ) {
			$pos = $m[0][1] + strlen( $m[0][0] );
			return substr( $content, 0, $pos ) . "\n\n" . $block . "\n\n" . substr( $content, $pos );
		}
		return $block . "\n\n" . $content;
	}

	private static function local_focus_keyword( $value ) {
		$value = trim( preg_replace( '/\\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
		$value = preg_split( '/[:|؛،,\\-–—]/u', $value )[0] ?? $value;
		$words = preg_split( '/\\s+/u', trim( $value ), -1, PREG_SPLIT_NO_EMPTY );
		return sanitize_text_field( implode( ' ', array_slice( $words, 0, 6 ) ) );
	}

	private static function local_better_title( $title, $focus, $force_focus = false ) {
		$title = trim( sanitize_text_field( $title ) );
		$len = mb_strlen( $title, 'UTF-8' );
		if ( ! $force_focus && $len >= 35 && $len <= 65 ) { return $title; }
		$base = $focus ?: $title;
		return mb_substr( 'راهنمای جامع ' . $base . ': نکات، روش‌ها و پاسخ به سوالات رایج', 0, 68, 'UTF-8' );
	}

	private static function local_meta_description( $current, $title, $focus, $content, $force_focus = false ) {
		$current = trim( wp_strip_all_tags( (string) $current ) );
		if ( ! $force_focus && mb_strlen( $current, 'UTF-8' ) >= 110 && mb_strlen( $current, 'UTF-8' ) <= 165 ) { return $current; }
		$text = 'در این راهنما با ' . ( $focus ?: $title ) . '، کاربردها، نکات مهم، روش‌های درست و پاسخ به پرسش‌های رایج آشنا می‌شوید تا انتخاب و تصمیم دقیق‌تری داشته باشید.';
		return mb_substr( $text, 0, 158, 'UTF-8' );
	}

	private static function local_product_title( $current_title, $subject, $force_subject = false ) {
		$current_title = trim( sanitize_text_field( $current_title ) );
		$subject = trim( sanitize_text_field( $subject ) );
		if ( ! $force_subject && $current_title && mb_strlen( $current_title, 'UTF-8' ) >= 25 && mb_strlen( $current_title, 'UTF-8' ) <= 68 ) { return $current_title; }
		return mb_substr( 'خرید و بررسی ' . ( $subject ?: $current_title ) . '؛ مشخصات، کاربرد و نکات انتخاب', 0, 68, 'UTF-8' );
	}

	private static function local_product_meta( $current, $subject ) {
		$current = trim( wp_strip_all_tags( (string) $current ) );
		$subject = trim( sanitize_text_field( $subject ) );
		if ( $current && false !== mb_stripos( $current, $subject, 0, 'UTF-8' ) && mb_strlen( $current, 'UTF-8' ) >= 110 && mb_strlen( $current, 'UTF-8' ) <= 165 ) { return $current; }
		return mb_substr( 'مشخصات، کاربردها، مزایا، محدودیت‌ها و نکات مهم انتخاب ' . $subject . ' را بررسی کنید و با اطلاعات واقعی محصول، تصمیم دقیق‌تری برای خرید بگیرید.', 0, 158, 'UTF-8' );
	}

	private static function local_product_excerpt( $product, $subject ) {
		$short = $product ? trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $product->get_short_description() ) ) ) : '';
		if ( $short && false !== mb_stripos( $short, $subject, 0, 'UTF-8' ) ) { return wp_trim_words( $short, 34, '…' ); }
		return 'در این صفحه مشخصات، کاربردها، ویژگی‌های واقعی و نکات مهم انتخاب ' . sanitize_text_field( $subject ) . ' را بررسی می‌کنید.';
	}

	private static function local_excerpt( $content, $title ) {
		$text = trim( preg_replace( '/\\s+/u', ' ', wp_strip_all_tags( (string) $content ) ) );
		if ( ! $text ) { $text = $title; }
		return wp_trim_words( $text, 32, '…' );
	}

	private static function local_related_keywords( $focus, $title ) {
		$candidates = array( $focus, 'آموزش ' . $focus, 'راهنمای ' . $focus, 'کاربردهای ' . $focus, 'مزایای ' . $focus, 'نکات ' . $focus, 'بهترین روش ' . $focus, $title );
		$out = array(); $seen = array();
		foreach ( $candidates as $item ) {
			$item = trim( sanitize_text_field( $item ) );
			$key = mb_strtolower( str_replace( array( ' ', '‌', '-' ), '', $item ), 'UTF-8' );
			if ( ! $item || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true; $out[] = $item;
		}
		return array_slice( $out, 0, 8 );
	}

	private static function local_product_related_keywords( $subject, $title ) {
		$subject = trim( sanitize_text_field( $subject ?: $title ) );
		$candidates = array(
			$subject,
			'خرید ' . $subject,
			'قیمت ' . $subject,
			'مشخصات ' . $subject,
			'ویژگی‌های ' . $subject,
			'کاربرد ' . $subject,
			'بررسی ' . $subject,
			$title,
		);
		$out = array(); $seen = array();
		foreach ( $candidates as $item ) {
			$item = trim( sanitize_text_field( $item ) );
			$key = mb_strtolower( preg_replace( '/[\s‌-]+/u', '', $item ), 'UTF-8' );
			if ( ! $item || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true; $out[] = $item;
		}
		return array_slice( $out, 0, 8 );
	}

	private static function local_table( $focus ) {
		$f = esc_html( $focus ?: 'موضوع صفحه' );
		return '<table><thead><tr><th>بخش</th><th>نکته کلیدی</th><th>پیشنهاد عملی</th></tr></thead><tbody>'
			. '<tr><td>تعریف</td><td>' . $f . '</td><td>تعریف کوتاه و روشن در ابتدای محتوا درج شود.</td></tr>'
			. '<tr><td>کاربرد</td><td>نیاز مخاطب</td><td>کاربردهای واقعی و مثال‌های مرتبط توضیح داده شود.</td></tr>'
			. '<tr><td>انتخاب</td><td>مقایسه گزینه‌ها</td><td>مزایا، محدودیت‌ها، هزینه و پشتیبانی مقایسه شود.</td></tr>'
			. '</tbody></table>';
	}

	/**
	 * گزارش وضعیت ALT تصاویر محتوا و تصویر شاخص با تشخیص شناسه از class/src/srcset.
	 */
	private static function image_alt_report( $post_id, $html ) {
		$items = array();
		$seen  = array();
		$thumb = get_post_thumbnail_id( $post_id );
		if ( $thumb ) {
			$src = wp_get_attachment_image_url( $thumb, 'full' );
			$items[] = array(
				'attachment_id' => (int) $thumb,
				'src'           => $src ?: '',
				'alt'           => (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ),
				'featured'      => 1,
			);
			$seen[ (int) $thumb ] = true;
		}
		// تصاویر گالری محصول در محتوای HTML نیستند؛ آن‌ها را جداگانه نیز بررسی کن.
		if ( 'product' === get_post_type( $post_id ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( $product ) {
				foreach ( (array) $product->get_gallery_image_ids() as $gallery_id ) {
					$gallery_id = absint( $gallery_id );
					if ( ! $gallery_id || isset( $seen[ $gallery_id ] ) ) { continue; }
					$src = wp_get_attachment_image_url( $gallery_id, 'full' );
					$items[] = array(
						'attachment_id' => $gallery_id,
						'src'           => $src ?: '',
						'alt'           => (string) get_post_meta( $gallery_id, '_wp_attachment_image_alt', true ),
						'featured'      => 0,
					);
					$seen[ $gallery_id ] = true;
				}
			}
		}
		if ( preg_match_all( '#<img\b[^>]*>#iu', (string) $html, $m ) ) {
			foreach ( $m[0] as $tag ) {
				$src = '';
				$alt = '';
				if ( preg_match( '#\bsrc=["\']([^"\']+)["\']#i', $tag, $sm ) ) { $src = esc_url_raw( html_entity_decode( $sm[1] ) ); }
				if ( preg_match( '#\balt=["\']([^"\']*)["\']#i', $tag, $am ) ) { $alt = sanitize_text_field( html_entity_decode( $am[1] ) ); }
				$att_id = self::resolve_attachment_id( $src, $tag );
				if ( $att_id && isset( $seen[ $att_id ] ) ) {
					// اگر نسخه داخل متن ALT دقیق‌تری دارد، همان را در گزارش تصویر شاخص هم لحاظ کن.
					if ( $alt ) {
						foreach ( $items as &$existing ) { if ( (int) $existing['attachment_id'] === $att_id && empty( $existing['alt'] ) ) { $existing['alt'] = $alt; } }
						unset( $existing );
					}
					continue;
				}
				if ( $att_id ) { $seen[ $att_id ] = true; }
				if ( $att_id && ! $alt ) { $alt = (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ); }
				$items[] = array( 'attachment_id' => (int) $att_id, 'src' => $src, 'alt' => $alt, 'featured' => 0 );
			}
		}
		$missing = $weak = $good = 0;
		foreach ( $items as $it ) {
			$alt = trim( (string) $it['alt'] );
			if ( '' === $alt ) { $missing++; }
			elseif ( self::is_weak_alt_text( $alt ) ) { $weak++; }
			else { $good++; }
		}
		return array( 'total' => count( $items ), 'missing' => $missing, 'weak' => $weak, 'good' => $good, 'items' => $items );
	}

	/**
	 * ALT را هم در کتابخانه رسانه و هم در تگ img داخل محتوا اعمال می‌کند.
	 */
	private static function apply_image_alts( $alts, &$content = null ) {
		$count = 0;
		$clean = array();
		foreach ( (array) $alts as $it ) {
			if ( ! is_array( $it ) ) { continue; }
			$att_id = absint( $it['attachment_id'] ?? 0 );
			$src    = esc_url_raw( $it['src'] ?? '' );
			$alt    = trim( sanitize_text_field( $it['alt'] ?? '' ) );
			if ( ! $att_id && $src ) { $att_id = self::resolve_attachment_id( $src ); }
			if ( ! $alt || mb_strlen( $alt, 'UTF-8' ) < 20 ) { continue; }
			if ( $att_id && 'attachment' === get_post_type( $att_id ) ) {
				update_post_meta( $att_id, '_wp_attachment_image_alt', $alt );
				$count++;
			}
			$clean[] = array( 'attachment_id' => $att_id, 'src' => $src, 'alt' => $alt );
		}
		if ( null !== $content && ! empty( $clean ) ) { $content = self::update_inline_image_alts( $content, $clean ); }
		return $count;
	}

	private static function build_local_alt( $subject, $src, $attachment_id = 0, $featured = false, $position = 1 ) {
		$subject = trim( sanitize_text_field( $subject ) );
		$label   = self::meaningful_attachment_label( $attachment_id, $src );
		if ( $featured ) {
			$alt = $label && false === mb_stripos( $label, $subject, 0, 'UTF-8' )
				? $label . '؛ تصویر شاخص ' . $subject
				: 'تصویر شاخص ' . $subject;
		} elseif ( $label ) {
			$alt = false !== mb_stripos( $label, $subject, 0, 'UTF-8' ) ? $label : $label . ' مرتبط با ' . $subject;
		} else {
			$roles = array(
				1 => 'نمای کلی',
				2 => 'نمای جزئیات و ویژگی‌ها',
				3 => 'نمونه کاربرد و استفاده',
				4 => 'تصویر توضیحی بخش‌های اصلی',
				5 => 'نمای تکمیلی برای بررسی بهتر',
				6 => 'تصویر راهنمای موضوع',
			);
			$position = max( 1, (int) $position );
			$role = $roles[ ( ( $position - 1 ) % count( $roles ) ) + 1 ];
			$alt  = $role . ' درباره ' . $subject;
		}
		$alt = trim( preg_replace( '/\s+/u', ' ', $alt ) );
		if ( mb_strlen( $alt, 'UTF-8' ) < 30 && $subject ) { $alt .= ' برای معرفی دقیق‌تر موضوع'; }
		return sanitize_text_field( mb_substr( $alt ?: $subject, 0, 125, 'UTF-8' ) );
	}

	/** عنوان رسانه فقط وقتی استفاده می‌شود که واقعاً توصیفی باشد، نه نام فایل دوربین. */
	private static function meaningful_attachment_label( $attachment_id = 0, $src = '' ) {
		$candidates = array();
		if ( $attachment_id ) {
			$candidates[] = wp_get_attachment_caption( (int) $attachment_id );
			$candidates[] = get_the_title( (int) $attachment_id );
		}
		foreach ( $candidates as $candidate ) {
			$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $candidate ) ) );
			if ( ! $text || mb_strlen( $text, 'UTF-8' ) < 6 ) { continue; }
			$lc = mb_strtolower( $text, 'UTF-8' );
			if ( preg_match( '/(?:\.(?:jpe?g|png|webp|gif)|^photo[_ -]|^img[_ -]|^image[_ -]|^dsc[_ -]|^pxl[_ -]|^screenshot|^[a-z0-9_-]{18,}$)/iu', $lc ) ) { continue; }
			if ( preg_match( '/\d{4}[-_ ]\d{1,2}[-_ ]\d{1,2}/u', $lc ) ) { continue; }
			return sanitize_text_field( mb_substr( $text, 0, 80, 'UTF-8' ) );
		}
		return '';
	}

	private static function image_recommendation( $is_product, $report ) {
		$total   = (int) ( $report['total'] ?? 0 );
		$missing = (int) ( $report['missing'] ?? 0 );
		$weak    = (int) ( $report['weak'] ?? 0 );
		if ( 0 === $total ) {
			return $is_product
				? 'این محصول تصویر ندارد. یک تصویر اصلی واضح، چند نمای جزئیات و در صورت امکان یک تصویر از کاربرد واقعی محصول اضافه کنید.'
				: 'این محتوا تصویر ندارد. یک تصویر شاخص مرتبط و یک یا دو تصویر توضیحی در بخش‌های اصلی مقاله اضافه کنید.';
		}
		if ( $missing || $weak ) {
			return sprintf( '%d تصویر بدون ALT و %d تصویر با ALT ضعیف پیدا شد؛ متن جایگزین را بر اساس موضوع و نقش واقعی هر تصویر بازبینی کنید.', $missing, $weak );
		}
		return 'تصاویر این محتوا ALT قابل‌قبول دارند؛ در صورت افزودن تصویر جدید، ALT توصیفی و غیرتکراری ثبت کنید.';
	}


	/**
	 * نرمال‌سازی و تکمیل تحلیل AI با توجه به نوع واقعی محتوا.
	 * داده خوب AI حفظ می‌شود؛ بخش‌های ناقص/کلیشه‌ای با تحلیل محلی و داده‌های واقعی جایگزین می‌شوند.
	 */
	public static function normalize_analysis( $analysis, $post_id, $target_type = 'post', $user_context = '' ) {
		$analysis = is_array( $analysis ) ? $analysis : array();
		$local = self::local_analysis( $post_id, $target_type, $user_context );
		if ( is_wp_error( $local ) ) { return $local; }

		$aliases = array(
			'better_title'       => array( 'seo_title', 'title', 'improved_title' ),
			'better_topic'       => array( 'focus_keyword', 'topic', 'main_keyword' ),
			'better_meta'        => array( 'meta_description', 'description', 'seo_description' ),
			'content_excerpt'    => array( 'excerpt', 'summary' ),
			'layout_suggestions' => array( 'layout', 'structure_suggestions' ),
			'add_content'        => array( 'additional_content', 'content_to_add', 'improved_content' ),
			'new_faq'            => array( 'faq', 'faqs' ),
			'internal_links'     => array( 'links', 'suggested_links' ),
			'suggested_table'    => array( 'table', 'comparison_table', 'specifications_table' ),
			'related_keywords'   => array( 'keywords', 'related_keyphrases' ),
			'image_alts'         => array( 'alts', 'image_alt_suggestions' ),
		);
		foreach ( $aliases as $key => $keys ) {
			if ( isset( $analysis[ $key ] ) && '' !== $analysis[ $key ] && array() !== $analysis[ $key ] ) { continue; }
			foreach ( $keys as $alias ) {
				if ( isset( $analysis[ $alias ] ) && '' !== $analysis[ $alias ] && array() !== $analysis[ $alias ] ) {
					$analysis[ $key ] = $analysis[ $alias ];
					break;
				}
			}
		}

		$is_article = 'post' === ( $local['target_type'] ?? '' );
		$is_product_kind = 'product' === ( $local['content_kind'] ?? '' );
		$manual_subject  = trim( sanitize_textarea_field( $user_context ) );
		// در محصول، موضوع از داده واقعی همان محصول یا اصلاح صریح کاربر می‌آید؛
		// هرگز اجازه نده موضوع حدسی AI محصول را به «راهنما/مقاله عمومی» تبدیل کند.
		$subject_source = $manual_subject;
		if ( '' === $subject_source ) {
			$subject_source = $is_product_kind
				? ( $local['better_topic'] ?? get_the_title( absint( $local['post_id'] ?? $post_id ) ) )
				: ( $analysis['better_topic'] ?? $local['better_topic'] ?? '' );
		}
		$subject = self::normalize_subject( $subject_source, $local['better_topic'] ?? '' );
		if ( trim( sanitize_textarea_field( $user_context ) ) ) {
			// اصلاح دستی کاربر مرجع قطعی است و نباید با حدس مدل بازنویسی شود.
			$analysis['better_topic'] = $subject;
		}

		$scalar_keys = array( 'better_title', 'better_topic', 'better_meta', 'content_excerpt', 'layout_suggestions', 'add_content', 'notes' );
		foreach ( $scalar_keys as $key ) {
			$value = isset( $analysis[ $key ] ) ? trim( (string) $analysis[ $key ] ) : '';
			$min   = in_array( $key, array( 'add_content', 'layout_suggestions' ), true ) ? 60 : 6;
			if ( self::is_generic_text( $value, $min ) ) { $analysis[ $key ] = $is_article ? '' : ( $local[ $key ] ?? '' ); }
		}
		if ( ! $is_article ) { $analysis['better_topic'] = $subject ?: ( $analysis['better_topic'] ?? $local['better_topic'] ?? '' ); }

		$has_manual_context = '' !== trim( sanitize_textarea_field( $user_context ) );
		if ( $has_manual_context ) {
			$relevance_rules = array(
				'better_title'    => 0.035,
				'better_meta'     => 0.025,
				'content_excerpt' => 0.02,
				'add_content'     => 0.018,
			);
			foreach ( $relevance_rules as $key => $threshold ) {
				if ( ! self::relevant_to_subject( $subject, $analysis[ $key ] ?? '', $threshold ) ) {
					$analysis[ $key ] = $is_article ? '' : ( $local[ $key ] ?? '' );
				}
			}
		}

		// نوع واقعی نوشته از خود وردپرس/WooCommerce می‌آید؛ پاسخ مدل اجازه ندارد محصول را به مقاله یا راهنمای عمومی تبدیل کند.
		if ( $is_product_kind ) {
			$product_id    = absint( $local['post_id'] ?? $post_id );
			$product_title = get_the_title( $product_id );
			$ai_title      = trim( (string) ( $analysis['better_title'] ?? '' ) );
			if ( self::is_article_style_product_text( $ai_title )
				|| ( $product_title && ! self::relevant_to_subject( $product_title, $ai_title, 0.035 ) )
				|| false !== mb_stripos( $ai_title, 'محصولات', 0, 'UTF-8' ) ) {
				$analysis['better_title'] = $local['better_title'] ?? $product_title;
			}
			$analysis['better_topic'] = $subject ?: ( $local['better_topic'] ?? $product_title );
			if ( self::is_article_style_product_text( $analysis['better_meta'] ?? '' )
				|| ! self::relevant_to_subject( $analysis['better_topic'], $analysis['better_meta'] ?? '', 0.018 ) ) {
				$analysis['better_meta'] = $local['better_meta'] ?? '';
			}
			if ( self::is_article_style_product_text( $analysis['add_content'] ?? '' )
				|| ! self::relevant_to_subject( $analysis['better_topic'], $analysis['add_content'] ?? '', 0.012 ) ) {
				$analysis['add_content'] = $local['add_content'] ?? '';
			}
			if ( self::is_article_style_product_text( $analysis['content_excerpt'] ?? '' ) ) {
				$analysis['content_excerpt'] = $local['content_excerpt'] ?? '';
			}
			if ( false === mb_stripos( wp_strip_all_tags( (string) ( $analysis['layout_suggestions'] ?? '' ) ), 'محصول', 0, 'UTF-8' ) ) {
				$analysis['layout_suggestions'] = $local['layout_suggestions'] ?? '';
			}
		}

		$faq = self::normalize_faq_items( $analysis['new_faq'] ?? array(), $subject );
		if ( $has_manual_context || $is_product_kind ) {
			$faq = array_values( array_filter( $faq, function( $item ) use ( $subject, $is_product_kind ) {
				$text = ( $item['q'] ?? '' ) . ' ' . ( $item['a'] ?? '' );
				if ( ! self::relevant_to_subject( $subject, $text, 0.018 ) ) { return false; }
				return ! $is_product_kind || ! self::is_article_style_product_text( $text );
			} ) );
		}
		$local_faq = self::normalize_faq_items( $local['new_faq'] ?? array(), $subject );
		// در محصول، FAQهای مبتنی بر داده واقعی ووکامرس مقدم‌اند؛ مدل فقط موارد اختصاصی سالم را تکمیل می‌کند.
		$faq = $is_product_kind
			? self::merge_unique_faq( $local_faq, $faq, 7 )
			: ( $is_article ? $faq : self::merge_unique_faq( $faq, $local_faq, 7 ) );
		$analysis['new_faq'] = $faq;

		$table = (string) ( $analysis['suggested_table'] ?? '' );
		if ( $is_product_kind ) {
			// جدول محصول باید فقط از مقادیر واقعی WooCommerce ساخته شود؛ جدول عمومی مدل کنار گذاشته می‌شود.
			$table = (string) ( $local['suggested_table'] ?? '' );
		} elseif ( ! self::valid_table( $table ) || ( $has_manual_context && ! self::relevant_to_subject( $subject, $table, 0.018 ) ) ) {
			$table = $is_article ? '' : (string) ( $local['suggested_table'] ?? '' );
		}
		$analysis['suggested_table'] = wp_kses_post( $table );

		$links = self::normalize_internal_links( $analysis['internal_links'] ?? array(), $post_id, $subject, 6, ! $is_article );
		if ( ! $is_article && count( $links ) < 2 ) {
			$links = self::normalize_internal_links( array_merge( $links, (array) ( $local['internal_links'] ?? array() ) ), $post_id, $subject, 6 );
		}
		$analysis['internal_links'] = $links;

		$keywords = $analysis['related_keywords'] ?? array();
		if ( is_string( $keywords ) ) { $keywords = preg_split( '/[\r\n،,]+/u', $keywords ); }
		// در محصول، عبارت‌های واقعی محصول مقدم‌اند و عبارت‌های مقاله‌ای/کلیشه‌ای حذف می‌شوند.
		$keywords = $is_product_kind
			? array_merge( (array) ( $local['related_keywords'] ?? array() ), is_array( $keywords ) ? $keywords : array() )
			: array_merge( is_array( $keywords ) ? $keywords : array(), $is_article ? array() : (array) ( $local['related_keywords'] ?? array() ) );
		$clean_keywords = array();
		$seen_keywords  = array();
		foreach ( $keywords as $word ) {
			$word = trim( sanitize_text_field( is_scalar( $word ) ? (string) $word : '' ) );
			if ( $is_product_kind && preg_match( '/^(?:آموزش|راهنمای جامع|بهترین روش|شناخت و بررسی|معرفی و بررسی جامع)\s+/u', $word ) ) { continue; }
			if ( $is_product_kind && ! self::relevant_to_subject( $subject, $word, 0.012 ) ) { continue; }
			$key  = mb_strtolower( preg_replace( '/[\s‌-]+/u', '', $word ), 'UTF-8' );
			if ( ! $word || ! $key || isset( $seen_keywords[ $key ] ) ) { continue; }
			$seen_keywords[ $key ] = true;
			$clean_keywords[] = $word;
			if ( count( $clean_keywords ) >= 10 ) { break; }
		}
		$analysis['related_keywords'] = $clean_keywords;

		$is_category = 'category' === ( $local['target_type'] ?? $target_type );
		if ( $is_category ) {
			$analysis['image_alts'] = array();
			$report = array( 'total' => 0, 'missing' => 0, 'weak' => 0, 'good' => 0 );
		} else {
			$analysis['image_alts'] = self::normalize_image_alt_items( $analysis['image_alts'] ?? array(), $post_id, $subject );
			$report = self::image_alt_report( (int) $post_id, get_post_field( 'post_content', (int) $post_id ) );
		}
		$analysis['image_alt_summary'] = array_intersect_key( $report, array_flip( array( 'total', 'missing', 'weak', 'good' ) ) );
		$ai_recommendation = trim( sanitize_text_field( $analysis['image_recommendation'] ?? '' ) );
		$analysis['image_recommendation'] = $ai_recommendation ?: self::image_recommendation( $is_product_kind, $report );
		foreach ( array( 'layout_suggestions', 'add_content' ) as $html_key ) { $analysis[$html_key] = wp_kses_post( (string) ( $analysis[$html_key] ?? '' ) ); }
		$analysis['seo_audit'] = ! empty( $local['seo_audit'] ) && ! is_wp_error( $local['seo_audit'] ) ? $local['seo_audit'] : null;
		$recommendations = array();
		foreach ( array_slice( (array) ( $analysis['seo_recommendations'] ?? array() ), 0, 12 ) as $rec ) {
			if ( ! is_array( $rec ) ) { continue; }
			$row = array();
			foreach ( array( 'finding', 'location', 'action', 'priority' ) as $key ) { $row[$key] = mb_substr( sanitize_text_field( is_scalar( $rec[$key] ?? null ) ? (string) $rec[$key] : '' ), 0, 600 ); }
			if ( $row['finding'] && $row['location'] && $row['action'] ) { $recommendations[] = $row; }
		}
		$analysis['seo_recommendations'] = $recommendations;
		$analysis['post_id']      = $local['post_id'] ?? $post_id;
		$analysis['target_type']  = $local['target_type'] ?? $target_type;
		$analysis['content_kind'] = $local['content_kind'] ?? ( 'product' === $target_type ? 'product' : 'article' );
		return $analysis;
	}

	private static function normalize_subject( $context, $fallback = '' ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $context ) ) );
		$text = preg_replace( '/^(?:موضوع(?:\s+درست)?|اصلاح موضوع|محصول(?:\s+درست)?|منظور من|این محتوا درباره)\s*[:：-]\s*/u', '', $text );
		if ( ! $text ) { $text = trim( wp_strip_all_tags( (string) $fallback ) ); }
		if ( mb_strlen( $text, 'UTF-8' ) > 140 ) {
			$parts = preg_split( '/[.!؟\n]/u', $text, 2 );
			$text  = trim( $parts[0] ?? $text );
			$text  = mb_substr( $text, 0, 140, 'UTF-8' );
		}
		return sanitize_text_field( $text );
	}

	private static function relevant_to_subject( $subject, $text, $threshold = 0.025 ) {
		$subject = trim( wp_strip_all_tags( (string) $subject ) );
		$text    = trim( wp_strip_all_tags( (string) $text ) );
		if ( ! $subject || ! $text ) { return false; }
		if ( false !== mb_stripos( $text, $subject, 0, 'UTF-8' ) ) { return true; }
		return JMPAI_Site_Scanner::similarity( $subject, $text ) >= (float) $threshold;
	}

	private static function is_generic_text( $text, $min_length = 6 ) {
		$plain = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( mb_strlen( $plain, 'UTF-8' ) < $min_length ) { return true; }
		$bad = array(
			'پاسخ این پرسش باید بر اساس محتوای همین مقاله بررسی شود',
			'هنگام ویرایش نهایی',
			'اطلاعات بیشتری اضافه شود',
			'متن تکمیلی در اینجا',
			'...',
			'لorem ipsum',
			'placeholder',
		);
		foreach ( $bad as $needle ) { if ( false !== mb_stripos( $plain, $needle, 0, 'UTF-8' ) ) { return true; } }
		return false;
	}

	private static function is_article_style_product_text( $text ) {
		$plain = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( '' === $plain ) { return true; }
		$article_markers = array(
			'در این مقاله', 'این مقاله', 'مقاله حاضر', 'راهنمای جامع خرید محصولات',
			'راهنمای جامع محصولات', 'راهنمای خرید محصولات', 'راهنمای کامل محصولات',
			'تعریف و هدف', 'روش اجرا', 'ارزیابی نتیجه', 'موضوع صفحه', 'بخش محتوا',
			'مخاطب باید از آن بگیرد', 'مراحل، ابزارها و نکات عملی', 'نتیجه‌ای که مخاطب',
		);
		foreach ( $article_markers as $marker ) {
			if ( false !== mb_stripos( $plain, $marker, 0, 'UTF-8' ) ) { return true; }
		}
		return false;
	}

	private static function normalize_faq_items( $items, $subject = '' ) {
		if ( ! is_array( $items ) ) { return array(); }
		$out  = array();
		$seen = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) { continue; }
			$q = trim( sanitize_text_field( $item['q'] ?? $item['question'] ?? '' ) );
			$a = trim( wp_strip_all_tags( $item['a'] ?? $item['answer'] ?? '' ) );
			if ( mb_strlen( $q, 'UTF-8' ) < 8 || mb_strlen( $a, 'UTF-8' ) < 45 || self::is_generic_text( $a, 45 ) ) { continue; }
			$key = mb_strtolower( preg_replace( '/[^\p{L}\p{N}]+/u', '', $q ), 'UTF-8' );
			if ( ! $key || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true;
			$out[] = array( 'q' => $q, 'a' => sanitize_textarea_field( $a ) );
			if ( count( $out ) >= 7 ) { break; }
		}
		return $out;
	}

	private static function merge_unique_faq( $first, $second, $limit = 7 ) {
		$out = array(); $seen = array();
		foreach ( array_merge( (array) $first, (array) $second ) as $item ) {
			$key = mb_strtolower( preg_replace( '/[^\p{L}\p{N}]+/u', '', (string) ( $item['q'] ?? '' ) ), 'UTF-8' );
			if ( ! $key || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true; $out[] = $item;
			if ( count( $out ) >= $limit ) { break; }
		}
		return $out;
	}

	private static function valid_table( $html ) {
		$html = (string) $html;
		if ( false === stripos( $html, '<table' ) ) { return false; }
		if ( preg_match_all( '#<tr\b#iu', $html, $rows ) < 3 ) { return false; }
		if ( preg_match_all( '#<(?:th|td)\b#iu', $html, $cells ) < 6 ) { return false; }
		$plain = trim( wp_strip_all_tags( $html ) );
		return ! self::is_generic_text( $plain, 40 );
	}

	private static function normalize_internal_links( $items, $post_id, $subject, $limit = 6, $fill = true ) {
		if ( ! is_array( $items ) ) { $items = array(); }
		$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$out = array(); $seen = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) { continue; }
			$url = esc_url_raw( $item['url'] ?? '' );
			if ( ! $url ) { continue; }
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( $host && $home_host && $host !== $home_host ) { continue; }
			$linked_id = url_to_postid( $url );
			if ( $linked_id && ( (int) $linked_id === (int) $post_id || 'publish' !== get_post_status( $linked_id ) ) ) { continue; }
			$title = $linked_id ? get_the_title( $linked_id ) : '';
			$anchor = self::natural_anchor( $item['anchor'] ?? $item['anchor_text'] ?? $title, $subject );
			if ( ! $anchor ) { continue; }
			$key = md5( untrailingslashit( $url ) );
			if ( isset( $seen[ $key ] ) ) { continue; }
			if ( $linked_id ) {
				$excerpt = wp_trim_words( wp_strip_all_tags( get_post_field( 'post_content', $linked_id ) ), 35, '' );
				$score = JMPAI_Site_Scanner::similarity( $subject, $title . ' ' . $excerpt );
				if ( $score < 0.08 ) { continue; }
			}
			$seen[ $key ] = true;
			$out[] = array( 'anchor' => $anchor, 'url' => $url );
			if ( count( $out ) >= $limit ) { break; }
		}
		if ( $fill && count( $out ) < 2 ) {
			foreach ( JMPAI_Site_Scanner::relevant_links( $subject, 12 ) as $row ) {
				$url = esc_url_raw( $row['url'] ?? '' );
				$rid = (int) ( $row['post_id'] ?? 0 );
				if ( ! $url || $rid === (int) $post_id || 'publish' !== get_post_status( $rid ) ) { continue; }
				$key = md5( untrailingslashit( $url ) );
				if ( isset( $seen[ $key ] ) ) { continue; }
				$seen[ $key ] = true;
				$out[] = array( 'anchor' => self::natural_anchor( $row['title'] ?? '', $subject ), 'url' => $url );
				if ( count( $out ) >= $limit ) { break; }
			}
		}
		return $out;
	}

	private static function natural_anchor( $title, $subject = '' ) {
		$anchor = trim( wp_strip_all_tags( (string) $title ) );
		$anchor = preg_replace( '/^(?:آموزش|راهنمای(?:\s+جامع)?|خرید|قیمت|معرفی|بررسی)\s+/u', '', $anchor );
		if ( mb_strlen( $anchor, 'UTF-8' ) > 70 ) {
			$anchor = preg_split( '/[:|؛\-–—]/u', $anchor )[0] ?? $anchor;
		}
		if ( mb_strlen( $anchor, 'UTF-8' ) < 3 ) { $anchor = trim( wp_strip_all_tags( (string) $subject ) ); }
		return sanitize_text_field( mb_substr( $anchor, 0, 70, 'UTF-8' ) );
	}

	private static function is_weak_alt_text( $alt ) {
		$alt = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $alt ) ) );
		$len = mb_strlen( $alt, 'UTF-8' );
		if ( $len < 25 || $len > 140 ) { return true; }
		$lc = mb_strtolower( $alt, 'UTF-8' );
		if ( preg_match( '/(?:\.(?:jpe?g|png|webp|gif)|photo[_ -]|img[_ -]|image[_ -]|dsc[_ -]|wp-content\/uploads|\d{4}[-_ ]\d{1,2}[-_ ]\d{1,2})/iu', $lc ) ) { return true; }
		return false;
	}

	private static function normalize_image_alt_items( $suggestions, $post_id, $subject ) {
		$report = self::image_alt_report( (int) $post_id, get_post_field( 'post_content', (int) $post_id ) );
		$suggestions = is_array( $suggestions ) ? $suggestions : array();
		$by_id = array(); $by_src = array();
		foreach ( $suggestions as $item ) {
			if ( ! is_array( $item ) ) { continue; }
			$id  = absint( $item['attachment_id'] ?? 0 );
			$src = self::normalize_image_url( $item['src'] ?? '' );
			$alt = trim( sanitize_text_field( $item['alt'] ?? '' ) );
			if ( self::is_weak_alt_text( $alt ) || self::is_generic_text( $alt, 25 ) || ! self::relevant_to_subject( $subject, $alt, 0.018 ) ) { continue; }
			if ( $id ) { $by_id[ $id ] = $alt; }
			if ( $src ) { $by_src[ $src ] = $alt; }
		}
		$out = array();
		foreach ( $report['items'] as $index => $img ) {
			$id   = (int) ( $img['attachment_id'] ?? 0 );
			$src  = esc_url_raw( $img['src'] ?? '' );
			$nurl = self::normalize_image_url( $src );
			$current = trim( (string) ( $img['alt'] ?? '' ) );
			$needs = '' === $current || self::is_weak_alt_text( $current );
			if ( ! $needs ) { continue; }
			$alt = $id && isset( $by_id[ $id ] ) ? $by_id[ $id ] : ( $nurl && isset( $by_src[ $nurl ] ) ? $by_src[ $nurl ] : '' );
			if ( ! $alt ) { $alt = self::build_local_alt( $subject, $src, $id, ! empty( $img['featured'] ), $index + 1 ); }
			if ( $alt ) { $out[] = array( 'attachment_id' => $id, 'src' => $src, 'alt' => $alt ); }
		}
		return $out;
	}

	private static function local_product_content( $post, $product, $subject ) {
		$summary = wp_trim_words( wp_strip_all_tags( $post->post_content ), 55, '…' );
		$short   = $product ? wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), 40, '…' ) : '';
		$html  = '<h2>معرفی و کاربرد ' . esc_html( $subject ) . '</h2>';
		$html .= '<p>' . esc_html( $short ?: ( $summary ?: 'این بخش باید کاربرد اصلی، مخاطب مناسب و ارزش واقعی محصول را شفاف توضیح دهد.' ) ) . '</p>';
		$html .= '<h2>نکات مهم پیش از انتخاب و استفاده</h2><p>پیش از انتخاب این محصول، سازگاری با نیاز واقعی، ویژگی‌های ثبت‌شده، شرایط استفاده، کیفیت، پشتیبانی و محدودیت‌های احتمالی را بررسی کنید. اطلاعاتی که در صفحه محصول ثبت نشده نباید به‌صورت حدسی اضافه شود.</p>';
		$html .= '<h3>برای چه کاربری مناسب است؟</h3><p>این بخش باید با توجه به توضیحات و ویژگی‌های واقعی محصول، کاربردهای مناسب و مواردی را که محصول برای آن‌ها توصیه نمی‌شود روشن کند.</p>';
		return $html;
	}

	private static function local_product_faq( $post, $product, $subject ) {
		$short = $product ? wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), 48, '…' ) : '';
		$cats  = taxonomy_exists( 'product_cat' ) ? wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) ) : array();
		$cat_text = ! is_wp_error( $cats ) && $cats ? implode( '، ', $cats ) : 'دسته‌بندی ثبت‌شده محصول';
		$attrs = array();
		if ( $product ) {
			foreach ( $product->get_attributes() as $attr ) {
				$name = wc_attribute_label( $attr->get_name() );
				if ( $name ) { $attrs[] = $name; }
			}
		}
		$attr_text = $attrs ? implode( '، ', array_slice( $attrs, 0, 6 ) ) : 'ویژگی‌های درج‌شده در جدول مشخصات';
		return array(
			array( 'q' => $subject . ' برای چه کاربردی مناسب است؟', 'a' => $short ?: 'کاربرد مناسب این محصول باید از توضیحات و ویژگی‌های واقعی صفحه مشخص شود. پیش از خرید، نیاز خود را با کاربرد، سازگاری و محدودیت‌های ثبت‌شده محصول تطبیق دهید.' ),
			array( 'q' => 'پیش از خرید ' . $subject . ' چه مواردی را بررسی کنیم؟', 'a' => 'مواردی مانند ' . $attr_text . '، شرایط استفاده، پشتیبانی و تناسب با نیاز خود را بررسی کنید. مشخصات واقعی جدول محصول مبنای تصمیم باشد و به اطلاعات حدسی تکیه نکنید.' ),
			array( 'q' => $subject . ' در چه دسته‌ای قرار می‌گیرد؟', 'a' => 'این محصول در دسته ' . $cat_text . ' قرار گرفته است. بررسی محصولات همان دسته می‌تواند برای مقایسه گزینه‌های نزدیک و انتخاب دقیق‌تر مفید باشد.' ),
			array( 'q' => 'چطور از ' . $subject . ' نتیجه بهتری بگیریم؟', 'a' => 'روش استفاده، نگهداری و محدودیت‌های محصول را مطابق توضیحات واقعی صفحه و راهنمای سازنده رعایت کنید. استفاده متناسب با کاربرد اصلی، عمر و عملکرد محصول را بهتر حفظ می‌کند.' ),
		);
	}

	private static function local_product_table( $post, $product, $subject ) {
		$rows = array();
		$add_row = function( $label, $value ) use ( &$rows ) {
			$label = trim( wp_strip_all_tags( (string) $label ) );
			$value = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
			if ( '' === $label || '' === $value || 'N/A' === $value || 'ثبت نشده' === $value ) { return; }
			foreach ( $rows as $row ) { if ( $row[0] === $label ) { return; } }
			$rows[] = array( $label, $value );
		};

		$add_row( 'نام محصول', $post->post_title );
		if ( $product ) {
			$type_labels = array(
				'simple' => 'محصول ساده', 'variable' => 'محصول متغیر', 'grouped' => 'محصول گروهی',
				'external' => 'محصول خارجی/همکار', 'variation' => 'تنوع محصول',
			);
			$add_row( 'نوع محصول', $type_labels[ $product->get_type() ] ?? $product->get_type() );
			$add_row( 'شناسه محصول (SKU)', $product->get_sku() );

			if ( '' !== (string) $product->get_regular_price() ) {
				$add_row( 'قیمت اصلی', function_exists( 'wc_price' ) ? wc_price( $product->get_regular_price() ) : $product->get_regular_price() );
			}
			if ( '' !== (string) $product->get_sale_price() ) {
				$add_row( 'قیمت فروش ویژه', function_exists( 'wc_price' ) ? wc_price( $product->get_sale_price() ) : $product->get_sale_price() );
			}
			if ( '' !== (string) $product->get_price() && '' === (string) $product->get_regular_price() ) {
				$add_row( 'قیمت فعلی', function_exists( 'wc_price' ) ? wc_price( $product->get_price() ) : $product->get_price() );
			}

			$stock_options = function_exists( 'wc_get_product_stock_status_options' ) ? wc_get_product_stock_status_options() : array();
			$stock_status  = $product->get_stock_status();
			$stock_label   = $stock_options[ $stock_status ] ?? $stock_status;
			$add_row( 'وضعیت موجودی', $stock_label );
			if ( $product->managing_stock() && null !== $product->get_stock_quantity() ) {
				$add_row( 'تعداد موجودی', (string) $product->get_stock_quantity() );
			}
			if ( $product->backorders_allowed() ) { $add_row( 'پیش‌خرید/سفارش معوق', 'فعال' ); }

			$add_row( 'وزن', $product->get_weight() ? wc_format_weight( $product->get_weight() ) : '' );
			$dimensions = wc_format_dimensions( $product->get_dimensions( false ) );
			$add_row( 'ابعاد', $dimensions );

			$cats = taxonomy_exists( 'product_cat' ) ? wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) ) : array();
			if ( ! is_wp_error( $cats ) && $cats ) { $add_row( 'دسته‌بندی', implode( '، ', $cats ) ); }
			$tags = taxonomy_exists( 'product_tag' ) ? wp_get_post_terms( $post->ID, 'product_tag', array( 'fields' => 'names' ) ) : array();
			if ( ! is_wp_error( $tags ) && $tags ) { $add_row( 'برچسب‌ها', implode( '، ', array_slice( $tags, 0, 8 ) ) ); }

			if ( $product->is_virtual() ) { $add_row( 'نوع تحویل', 'محصول مجازی' ); }
			if ( $product->is_downloadable() ) { $add_row( 'قابلیت دانلود', 'دارد' ); }
			if ( $product->get_shipping_class() ) {
				$shipping_term = get_term_by( 'slug', $product->get_shipping_class(), 'product_shipping_class' );
				$add_row( 'کلاس حمل‌ونقل', $shipping_term && ! is_wp_error( $shipping_term ) ? $shipping_term->name : $product->get_shipping_class() );
			}
			if ( $product->get_average_rating() ) {
				$add_row( 'میانگین امتیاز کاربران', $product->get_average_rating() . ' از ۵ (' . (int) $product->get_review_count() . ' دیدگاه)' );
			}

			foreach ( $product->get_attributes() as $attr ) {
				$name   = wc_attribute_label( $attr->get_name() );
				$values = $attr->is_taxonomy()
					? wc_get_product_terms( $post->ID, $attr->get_name(), array( 'fields' => 'names' ) )
					: $attr->get_options();
				if ( $name && ! empty( $values ) ) { $add_row( $name, implode( '، ', array_map( 'wp_strip_all_tags', (array) $values ) ) ); }
				if ( count( $rows ) >= 18 ) { break; }
			}
		}

		// حتی اگر فروشگاه ویژگی‌های کمی ثبت کرده باشد، جدول عمومی مقاله‌ای ساخته نمی‌شود.
		if ( count( $rows ) < 3 ) {
			$add_row( 'موضوع محصول', $subject );
			$add_row( 'وضعیت انتشار', 'محصول منتشرشده در فروشگاه' );
		}

		$html = '<table class="jmpai-product-specs"><thead><tr><th>مشخصه</th><th>مقدار ثبت‌شده</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, 18 ) as $row ) {
			$html .= '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	private static function local_article_content( $post, $subject ) {
		$summary = wp_trim_words( wp_strip_all_tags( $post->post_content ), 70, '…' );
		return '<h2>تکمیل نکات کاربردی درباره ' . esc_html( $subject ) . '</h2><p>' . esc_html( $summary ?: 'این بخش باید تعریف، کاربردها و نکات اصلی موضوع را با مثال‌های قابل اجرا تکمیل کند.' ) . '</p>'
			. '<h3>نکاتی که در اجرای این موضوع باید در نظر گرفت</h3><p>برای کامل‌تر شدن محتوا، شرایط واقعی استفاده، اشتباهات رایج، معیارهای انتخاب و یک جمع‌بندی عملی به متن اضافه شود تا کاربر پس از مطالعه بتواند تصمیم یا اقدام مشخصی انجام دهد.</p>';
	}

	private static function local_article_faq( $html, $subject ) {
		$out = array();
		if ( preg_match_all( '#<h[23][^>]*>(.*?)</h[23]>\s*(?:<p[^>]*>(.*?)</p>)?#isu', (string) $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$heading = trim( wp_strip_all_tags( $match[1] ?? '' ) );
				$answer  = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $match[2] ?? '' ) ) );
				if ( mb_strlen( $heading, 'UTF-8' ) < 5 || mb_strlen( $answer, 'UTF-8' ) < 45 ) { continue; }
				$q = preg_match( '/[؟?]$/u', $heading ) ? $heading : 'در بخش «' . $heading . '» چه نکاتی مطرح می‌شود؟';
				$out[] = array( 'q' => $q, 'a' => wp_trim_words( $answer, 55, '…' ) );
				if ( count( $out ) >= 4 ) { break; }
			}
		}
		$summary = wp_trim_words( wp_strip_all_tags( $html ), 65, '…' );
		$fallback = array(
			array( 'q' => $subject . ' چیست و چرا اهمیت دارد؟', 'a' => $summary ?: 'اهمیت این موضوع به کاربرد آن در حل نیاز اصلی مخاطب برمی‌گردد. تعریف دقیق، شرایط استفاده و نتیجه مورد انتظار باید در متن روشن توضیح داده شود.' ),
			array( 'q' => 'مهم‌ترین مراحل یا نکات ' . $subject . ' کدام‌اند؟', 'a' => 'مراحل باید از آماده‌سازی و انتخاب روش مناسب شروع شوند و با اجرا، ارزیابی نتیجه و اصلاح خطاهای رایج ادامه پیدا کنند. ترتیب دقیق مراحل باید با محتوای همین صفحه هماهنگ باشد.' ),
			array( 'q' => 'چه اشتباهاتی در ' . $subject . ' رایج است؟', 'a' => 'شروع بدون هدف روشن، انتخاب روش نامتناسب و ارزیابی‌نکردن نتیجه از خطاهای رایج هستند. بخش مربوط به خطاها باید با مثال‌های واقعی و راه اصلاح هر مورد تکمیل شود.' ),
			array( 'q' => 'چطور نتیجه ' . $subject . ' را ارزیابی کنیم؟', 'a' => 'معیار ارزیابی باید پیش از اجرا مشخص شود و نتیجه با هدف اولیه، زمان، هزینه و کیفیت خروجی مقایسه گردد. این کار کمک می‌کند اصلاحات بعدی دقیق‌تر انجام شوند.' ),
		);
		return self::merge_unique_faq( self::normalize_faq_items( $out, $subject ), self::normalize_faq_items( $fallback, $subject ), 6 );
	}

	private static function local_article_table( $html, $subject ) {
		$rows = array();
		if ( preg_match_all( '#<h[23][^>]*>(.*?)</h[23]>\s*(?:<p[^>]*>(.*?)</p>)?#isu', (string) $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$heading = trim( wp_strip_all_tags( $match[1] ?? '' ) );
				$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $match[2] ?? '' ) ) );
				if ( ! $heading || ! $text ) { continue; }
				$rows[] = array( $heading, wp_trim_words( $text, 24, '…' ) );
				if ( count( $rows ) >= 6 ) { break; }
			}
		}
		if ( count( $rows ) < 3 ) {
			$rows = array(
				array( 'تعریف و هدف', 'موضوع ' . $subject . ' و نتیجه‌ای که مخاطب باید از آن بگیرد.' ),
				array( 'روش اجرا', 'مراحل، ابزارها و نکات عملی متناسب با موضوع صفحه.' ),
				array( 'ارزیابی نتیجه', 'معیارهای سنجش، خطاهای رایج و روش اصلاح آن‌ها.' ),
			);
		}
		$html_out = '<table class="jmpai-topic-table"><thead><tr><th>بخش محتوا</th><th>خلاصه کاربردی</th></tr></thead><tbody>';
		foreach ( $rows as $row ) { $html_out .= '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td></tr>'; }
		return $html_out . '</tbody></table>';
	}

	private static function normalize_image_url( $src ) {
		$src = esc_url_raw( html_entity_decode( (string) $src ) );
		if ( ! $src ) { return ''; }
		$parts = wp_parse_url( $src );
		$path = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '';
		$path = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $path );
		$path = preg_replace( '/-(?:scaled|rotated)(?=\.[a-z0-9]+$)/i', '', $path );
		return strtolower( $path );
	}

	private static function resolve_attachment_id( $src, $tag = '' ) {
		if ( $tag && preg_match( '/(?:wp-image-|data-attachment-id=["\']|data-id=["\'])(\d+)/i', $tag, $m ) ) {
			$id = absint( $m[1] );
			if ( $id && 'attachment' === get_post_type( $id ) ) { return $id; }
		}
		$src = esc_url_raw( html_entity_decode( (string) $src ) );
		if ( ! $src ) { return 0; }
		$id = attachment_url_to_postid( $src );
		if ( $id ) { return (int) $id; }
		$normalized = self::normalize_image_url( $src );
		$basename = basename( $normalized );
		if ( ! $basename ) { return 0; }
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $basename );
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s ORDER BY post_id DESC LIMIT 1", $like ) );
		return $found && 'attachment' === get_post_type( (int) $found ) ? (int) $found : 0;
	}

	private static function apply_internal_links_to_content( $content, $links, $subject = '', $current_post_id = 0 ) {
		$content = (string) $content;
		$links   = self::normalize_internal_links( $links, absint( $current_post_id ), $subject, 6 );
		$added   = 0;
		foreach ( $links as $link ) {
			$url = esc_url_raw( $link['url'] ?? '' );
			$anchor = sanitize_text_field( $link['anchor'] ?? '' );
			if ( ! $url || ! $anchor || false !== strpos( $content, $url ) ) { continue; }
			$desc = sanitize_text_field( $link['reason'] ?? $link['excerpt'] ?? '' );
			// از همان درج‌کننده درون‌متنی مشترک با تولید محتوا استفاده می‌کنیم.
			$before = $content;
			if ( method_exists( 'JMPAI_Generator', 'insert_contextual_link' ) ) {
				$content = JMPAI_Generator::insert_contextual_link( $content, $url, $anchor, $desc, $subject );
			}
			if ( $content !== $before ) { $added++; }
			if ( $added >= 6 ) { break; }
		}
		return $content;
	}

	private static function apply_new_images( $post, $items, &$content ) {
		$result = array( 'featured' => 0, 'inserted' => 0, 'gallery' => 0, 'elementor_ids' => array() );
		$is_product = 'product' === $post->post_type;
		$gallery_ids = array();
		if ( $is_product && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) { $gallery_ids = array_map( 'absint', (array) $product->get_gallery_image_ids() ); }
		}
		$article_ids = $is_product ? array() : array_values( array_unique( array_filter( array_map( 'absint', (array) get_post_meta( $post->ID, '_jmpai_article_gallery_ids', true ) ) ) ) );
		$insert_index = 0;
		foreach ( array_slice( (array) $items, 0, 40 ) as $item ) {
			if ( ! is_array( $item ) ) { continue; }
			$id = absint( $item['attachment_id'] ?? 0 );
			if ( ! $id || 'attachment' !== get_post_type( $id ) || 0 !== strpos( (string) get_post_mime_type( $id ), 'image/' ) ) { continue; }
			$alt = trim( sanitize_text_field( $item['alt'] ?? '' ) );
			if ( ! $alt || self::is_weak_alt_text( $alt ) ) {
				$alt = self::build_local_alt( get_the_title( $post ), wp_get_attachment_url( $id ), $id, ! empty( $item['featured'] ), $insert_index + 1 );
			}
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			$name = sanitize_text_field( $item['title'] ?? '' );
			$caption = sanitize_text_field( $item['caption'] ?? '' );
			if ( $name || $caption ) {
				$meta_update = array( 'ID' => $id );
				if ( $name ) { $meta_update['post_title'] = $name; }
				if ( $caption ) { $meta_update['post_excerpt'] = $caption; }
				wp_update_post( wp_slash( $meta_update ) );
			}
			if ( ! wp_get_post_parent_id( $id ) ) { wp_update_post( array( 'ID' => $id, 'post_parent' => $post->ID ) ); }
			if ( ! empty( $item['featured'] ) ) {
				set_post_thumbnail( $post->ID, $id );
				$result['featured'] = 1;
			}
			if ( ! empty( $item['gallery'] ) && (int) get_post_thumbnail_id( $post->ID ) !== $id ) {
				if ( $is_product && ! in_array( $id, $gallery_ids, true ) ) {
					$gallery_ids[] = $id;
					$result['gallery']++;
				} elseif ( ! $is_product && ! in_array( $id, $article_ids, true ) ) {
					$article_ids[] = $id;
					$result['gallery']++;
				}
			}
			if ( ! empty( $item['insert'] ) ) {
				$before = $content;
				$content = self::insert_attachment_into_content( $content, $id, $alt, $insert_index );
				if ( $content !== $before ) { $result['inserted']++; $insert_index++; }
			}
		}
		if ( $is_product && isset( $product ) && $product && $result['gallery'] ) {
			$product->set_gallery_image_ids( array_values( array_unique( $gallery_ids ) ) );
			$product->save();
		}
		if ( ! $is_product && $result['gallery'] ) {
			update_post_meta( $post->ID, '_jmpai_article_gallery_ids', $article_ids );
			$media = array();
			foreach ( $article_ids as $id ) {
				if ( 'attachment' !== get_post_type( $id ) || 0 !== strpos( (string) get_post_mime_type( $id ), 'image/' ) ) { continue; }
				$url = wp_get_attachment_image_url( $id, 'large' );
				if ( $url ) {
					$media[] = array( 'attachment_id' => $id, 'url' => $url, 'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ) );
				}
			}
			if ( $media ) {
					$content = self::upsert_marked_block( $content, 'article-gallery', JMPAI_Image_Handler::gallery_block( $media ) );
					$result['elementor_ids'] = array_column( $media, 'attachment_id' );
				}
		}
		return $result;
	}

	private static function insert_attachment_into_content( $content, $attachment_id, $alt, $position = 0 ) {
		$url = wp_get_attachment_image_url( $attachment_id, 'large' );
		if ( ! $url || false !== strpos( (string) $content, 'wp-image-' . (int) $attachment_id ) || false !== strpos( (string) $content, $url ) ) { return $content; }
		$image = wp_get_attachment_image( $attachment_id, 'large', false, array( 'alt' => $alt, 'loading' => 'lazy', 'decoding' => 'async' ) );
		if ( ! $image ) { return $content; }
		$figure = '<figure class="wp-block-image size-large jmpai-added-image">' . $image . '</figure>';
		$target_paragraph = 2 + ( (int) $position * 3 );
		if ( preg_match_all( '#</p>#iu', (string) $content, $matches, PREG_OFFSET_CAPTURE ) && ! empty( $matches[0] ) ) {
			$idx = min( count( $matches[0] ) - 1, max( 0, $target_paragraph - 1 ) );
			$at  = $matches[0][ $idx ][1] + strlen( $matches[0][ $idx ][0] );
			return substr( $content, 0, $at ) . "\n\n" . $figure . "\n\n" . substr( $content, $at );
		}
		return rtrim( (string) $content ) . "\n\n" . $figure;
	}

	private static function update_inline_image_alts( $content, $alts ) {
		$map_id = array(); $map_src = array();
		foreach ( (array) $alts as $item ) {
			if ( ! is_array( $item ) ) { continue; }
			$id = absint( $item['attachment_id'] ?? 0 );
			$src = self::normalize_image_url( $item['src'] ?? '' );
			$alt = sanitize_text_field( $item['alt'] ?? '' );
			if ( ! $alt ) { continue; }
			if ( $id ) { $map_id[ $id ] = $alt; }
			if ( $src ) { $map_src[ $src ] = $alt; }
		}
		return preg_replace_callback( '#<img\b[^>]*>#iu', function( $m ) use ( $map_id, $map_src ) {
			$tag = $m[0]; $src = '';
			if ( preg_match( '#\bsrc=["\']([^"\']+)["\']#i', $tag, $sm ) ) { $src = $sm[1]; }
			$id = self::resolve_attachment_id( $src, $tag );
			$nurl = self::normalize_image_url( $src );
			$alt = $id && isset( $map_id[ $id ] ) ? $map_id[ $id ] : ( $nurl && isset( $map_src[ $nurl ] ) ? $map_src[ $nurl ] : '' );
			if ( ! $alt ) { return $tag; }
			if ( preg_match( '#\balt=["\'][^"\']*["\']#i', $tag ) ) {
				return preg_replace( '#\balt=["\'][^"\']*["\']#i', 'alt="' . esc_attr( $alt ) . '"', $tag, 1 );
			}
			return preg_replace( '#\s*/?>$#', ' alt="' . esc_attr( $alt ) . '"$0', $tag, 1 );
		}, (string) $content );
	}

	private static function word_count( $text ) {
		if ( preg_match_all( '/[\p{L}\p{N}]+/u', wp_strip_all_tags( (string) $text ), $m ) ) {
			return count( $m[0] );
		}
		return str_word_count( wp_strip_all_tags( (string) $text ) );
	}

}
