<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * اسکنر سایت، نقشه لینک داخلی و موتور جلوگیری از هم‌پوشانی محتوایی.
 */
class JMPAI_Site_Scanner {

	private static function normalize_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = strtr( $text, array( 'ي' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه', 'ؤ' => 'و', 'إ' => 'ا', 'أ' => 'ا' ) );
		$text = mb_strtolower( $text, 'UTF-8' );
		$text = preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function tokens( $text ) {
		$stop = array( 'و','در','به','از','که','این','را','با','برای','است','یک','های','ها','تا','یا','هم','بر','می','شود','شده','کرد','آن','چه','چرا','چگونه','بهترین','راهنمای','معرفی','خرید','قیمت' );
		$words = preg_split( '/\s+/u', self::normalize_text( $text ) );
		$out = array();
		foreach ( $words as $word ) {
			$word = trim( $word );
			if ( mb_strlen( $word, 'UTF-8' ) < 3 || in_array( $word, $stop, true ) ) { continue; }
			$out[ $word ] = true;
		}
		return array_keys( $out );
	}

	public static function similarity( $a, $b ) {
		$na = self::normalize_text( $a );
		$nb = self::normalize_text( $b );
		if ( '' === $na || '' === $nb ) { return 0.0; }
		if ( $na === $nb ) { return 1.0; }
		$ta = self::tokens( $na );
		$tb = self::tokens( $nb );
		if ( empty( $ta ) || empty( $tb ) ) { return 0.0; }
		$inter = count( array_intersect( $ta, $tb ) );
		$union = count( array_unique( array_merge( $ta, $tb ) ) );
		$jaccard = $union ? $inter / $union : 0;
		$containment = min( count( $ta ), count( $tb ) ) ? $inter / min( count( $ta ), count( $tb ) ) : 0;
		similar_text( $na, $nb, $char_pct );
		$char = max( 0, min( 1, $char_pct / 100 ) );
		return round( ( 0.50 * $jaccard ) + ( 0.30 * $containment ) + ( 0.20 * $char ), 4 );
	}

	public static function scan() {
		global $wpdb;
		$table = JMPAI_DB::table( 'links' );
		$types = array( 'post', 'page' );
		if ( post_type_exists( 'product' ) ) { $types[] = 'product'; }
		$query = new WP_Query( array(
			'post_type' => $types,
			'post_status' => array( 'publish', 'future', 'draft' ),
			'posts_per_page' => 1000,
			'no_found_rows' => true,
			'fields' => 'ids',
		) );
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$count = 0;
		foreach ( $query->posts as $pid ) {
			$post = get_post( $pid );
			if ( ! $post ) { continue; }
			$excerpt = wp_trim_words( wp_strip_all_tags( $post->post_excerpt ?: $post->post_content ), 55, '' );
			$keywords = self::extract_keywords( $post->post_title . ' ' . $excerpt );
			$wpdb->insert( $table, array(
				'post_id' => $pid,
				'url' => get_permalink( $pid ) ?: '',
				'title' => $post->post_title,
				'post_type' => $post->post_type,
				'excerpt' => $excerpt,
				'keywords' => implode( ', ', $keywords ),
				'updated_at' => current_time( 'mysql' ),
			) );
			$count++;
		}
		update_option( 'jmpai_last_scan', current_time( 'mysql' ) );
		return array( 'count' => $count );
	}

	private static function ensure_index() {
		global $wpdb;
		$table = JMPAI_DB::table( 'links' );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$last = get_option( 'jmpai_last_scan', '' );
		$stale = ! $last || ( strtotime( $last ) < time() - DAY_IN_SECONDS );
		if ( 0 === $count || $stale ) { self::scan(); }
	}

	public static function extract_keywords( $text ) {
		$tokens = self::tokens( $text );
		return array_slice( $tokens, 0, 12 );
	}

	public static function relevant_links( $topic, $limit = 12 ) {
		global $wpdb;
		self::ensure_index();
		$table = JMPAI_DB::table( 'links' );
		$rows = $wpdb->get_results( "SELECT post_id,url,title,post_type,excerpt,keywords FROM {$table} ORDER BY id DESC LIMIT 900", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$scored = array();
		$topic_tokens = self::tokens( $topic );
		foreach ( $rows as $row ) {
			$post_id = (int) ( $row['post_id'] ?? 0 );
			if ( ! $post_id || 'publish' !== get_post_status( $post_id ) || empty( $row['url'] ) || empty( $row['title'] ) ) { continue; }
			$title_score   = self::similarity( $topic, $row['title'] );
			$keyword_score = self::similarity( $topic, $row['keywords'] ?? '' );
			$excerpt_score = self::similarity( $topic, $row['excerpt'] ?? '' );
			$score = ( 0.58 * $title_score ) + ( 0.27 * $keyword_score ) + ( 0.15 * $excerpt_score );
			$candidate_tokens = self::tokens( ( $row['title'] ?? '' ) . ' ' . ( $row['keywords'] ?? '' ) . ' ' . ( $row['excerpt'] ?? '' ) );
			$shared_tokens = count( array_intersect( $topic_tokens, $candidate_tokens ) );
			// بدون واژه مشترک معنادار، فقط شباهت بسیار قوی عنوان پذیرفته شود.
			if ( 0 === $shared_tokens && $title_score < 0.32 ) { continue; }
			if ( $shared_tokens >= 2 ) { $score += min( 0.14, $shared_tokens * 0.035 ); }
			// تطابق عبارت کامل یا چند واژه مهم در عنوان ارزش بیشتری از شباهت کاراکتری دارد.
			$nt = self::normalize_text( $topic );
			$nh = self::normalize_text( $row['title'] );
			if ( $nt && $nh && ( false !== mb_stripos( $nh, $nt, 0, 'UTF-8' ) || false !== mb_stripos( $nt, $nh, 0, 'UTF-8' ) ) ) { $score += 0.16; }
			if ( $score < 0.065 ) { continue; }
			$row['_score'] = round( min( 1, $score ), 4 );
			$scored[] = $row;
		}
		usort( $scored, function( $a, $b ) { return $b['_score'] <=> $a['_score']; } );
		$out = array_slice( $scored, 0, max( 1, (int) $limit ) );
		foreach ( $out as &$row ) { unset( $row['_score'] ); }
		unset( $row );
		return $out;
	}

	/**
	 * موضوعات واقعاً مشابه، با امتیاز ۰ تا ۱.
	 */
	public static function find_duplicates( $title, $limit = 8, $exclude_queue_id = 0 ) {
		global $wpdb;
		self::ensure_index();
		$title = trim( (string) $title );
		if ( '' === $title ) { return array(); }
		$table = JMPAI_DB::table( 'links' );
		$rows = $wpdb->get_results( "SELECT post_id,url,title,post_type,excerpt,keywords FROM {$table} ORDER BY id DESC LIMIT 1500", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out = array();
		foreach ( $rows as $row ) {
			$score = self::similarity( $title, $row['title'] . ' ' . $row['keywords'] );
			if ( $score < 0.43 ) { continue; }
			$row['source'] = 'site';
			$row['similarity'] = $score;
			$row['similarity_percent'] = (int) round( $score * 100 );
			$out[] = $row;
		}

		// موضوع‌های در انتظار/در حال تولید هم بررسی می‌شوند تا دو کار موازی مشابه وارد صف نشود.
		$qtable = JMPAI_DB::table( 'queue' );
		$qrows = $wpdb->get_results( "SELECT id,title,content_type,status FROM {$qtable} WHERE status IN ('pending','processing','paused') ORDER BY id DESC LIMIT 1000", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $qrows as $qrow ) {
			if ( $exclude_queue_id && (int) $qrow['id'] === (int) $exclude_queue_id ) { continue; }
			$score = self::similarity( $title, $qrow['title'] );
			if ( $score < 0.43 ) { continue; }
			$out[] = array(
				'post_id' => 0,
				'queue_id' => (int) $qrow['id'],
				'url' => '',
				'title' => $qrow['title'],
				'post_type' => $qrow['content_type'],
				'excerpt' => 'موضوع موجود در صف تولید (' . $qrow['status'] . ')',
				'keywords' => '',
				'source' => 'queue',
				'similarity' => $score,
				'similarity_percent' => (int) round( $score * 100 ),
			);
		}
		usort( $out, function( $a, $b ) { return $b['similarity'] <=> $a['similarity']; } );
		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	public static function duplicate_blocker( $title, $exclude_queue_id = 0 ) {
		$items = self::find_duplicates( $title, 8, $exclude_queue_id );
		$threshold = (float) JMPAI_Settings::get( 'duplicate_threshold', 78 ) / 100;
		$blocking = array_values( array_filter( $items, function( $item ) use ( $threshold ) { return (float) $item['similarity'] >= $threshold; } ) );
		if ( empty( $blocking ) ) { return true; }
		$names = array_map( function( $item ) {
			$prefix = ( $item['source'] ?? 'site' ) === 'queue' ? 'صف: ' : '';
			return $prefix . $item['title'] . ' (' . $item['similarity_percent'] . '٪)';
		}, $blocking );
		return new WP_Error( 'jmpai_duplicate', 'این موضوع با محتوای موجود یا آیتم دیگری در صف هم‌پوشانی زیادی دارد و برای جلوگیری از کنیبالیزیشن تولید نشد: ' . implode( '، ', $names ) . '. زاویه، مخاطب یا کلمه کلیدی طولانی‌تری انتخاب کنید.' );
	}

	private static function anchor_candidates( $row ) {
		$candidates = array();
		$title = trim( wp_strip_all_tags( $row['title'] ?? '' ) );
		if ( $title ) {
			$candidates[] = $title;
			foreach ( preg_split( '/[:|؛\-–—]/u', $title, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
				$part = trim( preg_replace( '/^(?:آموزش|راهنمای(?:\s+جامع)?|خرید|قیمت|معرفی|بررسی)\s+/u', '', $part ) );
				if ( mb_strlen( $part, 'UTF-8' ) >= 4 ) { $candidates[] = $part; }
			}
		}
		foreach ( preg_split( '/[،,]+/u', (string) ( $row['keywords'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) as $keyword ) {
			$keyword = trim( $keyword );
			if ( mb_strlen( $keyword, 'UTF-8' ) >= 4 ) { $candidates[] = $keyword; }
		}
		$candidates = array_values( array_unique( array_filter( $candidates ) ) );
		usort( $candidates, function( $a, $b ) { return mb_strlen( $b, 'UTF-8' ) <=> mb_strlen( $a, 'UTF-8' ); } );
		return array_slice( $candidates, 0, 6 );
	}

	public static function auto_link( $html, $topic, $max = 6, $exclude_post_id = 0 ) {
		$links = self::relevant_links( $topic, 30 );
		if ( empty( $links ) ) { return $html; }
		$word_count = count( preg_split( '/\s+/u', trim( wp_strip_all_tags( (string) $html ) ), -1, PREG_SPLIT_NO_EMPTY ) );
		$max = min( max( 1, (int) floor( max( 120, $word_count ) / 180 ) ), max( 1, (int) $max ) );
		$done = 0;
		foreach ( $links as $link ) {
			if ( $done >= $max ) { break; }
			if ( $exclude_post_id && (int) ( $link['post_id'] ?? 0 ) === (int) $exclude_post_id ) { continue; }
			$url = trim( (string) ( $link['url'] ?? '' ) );
			if ( ! $url || false !== strpos( $html, $url ) ) { continue; }
			$candidates = self::anchor_candidates( $link );
			if ( empty( $candidates ) ) { continue; }
			$parts = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
			$in_a = false; $in_heading = false; $linked = false;
			foreach ( $parts as $index => $part ) {
				if ( '' === $part ) { continue; }
				if ( '<' === $part[0] ) {
					$lc = strtolower( $part );
					if ( 0 === strpos( $lc, '<a' ) ) { $in_a = true; }
					elseif ( 0 === strpos( $lc, '</a' ) ) { $in_a = false; }
					elseif ( preg_match( '/^<h[1-6]/i', $lc ) ) { $in_heading = true; }
					elseif ( preg_match( '#^</h[1-6]#i', $lc ) ) { $in_heading = false; }
					continue;
				}
				if ( $in_a || $in_heading || $linked || mb_strlen( trim( $part ), 'UTF-8' ) < 35 ) { continue; }
				foreach ( $candidates as $anchor ) {
					if ( false === mb_stripos( $part, $anchor, 0, 'UTF-8' ) ) { continue; }
					$parts[ $index ] = preg_replace( '/' . preg_quote( $anchor, '/' ) . '/iu', '<a href="' . esc_url( $url ) . '">' . esc_html( $anchor ) . '</a>', $part, 1 );
					$linked = true;
					break;
				}
			}
			if ( $linked ) { $html = implode( '', $parts ); $done++; }
		}
		return $html;
	}

	public static function last_scan() {
		return get_option( 'jmpai_last_scan', '' );
	}
}
