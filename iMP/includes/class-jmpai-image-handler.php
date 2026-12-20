<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * مدیریت تصاویر: درج در کتابخانه، تبدیل به WebP، فشرده‌سازی، درج هوشمند.
 */
class JMPAI_Image_Handler {

	/**
	 * ذخیره یک تصویر base64 یا URL در کتابخانه رسانه و تبدیل به WebP.
	 *
	 * @param string $data  data-uri یا URL تصویر.
	 * @param string $alt   متن جایگزین.
	 * @param int    $parent  شناسه پست والد.
	 * @return array|WP_Error { id, url }
	 */
	public static function sideload( $data, $alt = '', $parent = 0 ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam();
		$bytes = false;

		if ( preg_match( '#^data:image/[^;]+;base64,(.+)$#', $data, $m ) ) {
			$bytes = base64_decode( $m[1] );
		} elseif ( filter_var( $data, FILTER_VALIDATE_URL ) ) {
			$resp = wp_remote_get( $data, array( 'timeout' => 60 ) );
			if ( ! is_wp_error( $resp ) ) {
				$bytes = wp_remote_retrieve_body( $resp );
			}
		}

		if ( ! $bytes ) {
			return new WP_Error( 'jmpai_img', __( 'دریافت تصویر ناموفق بود.', 'jmp-ai' ) );
		}

		file_put_contents( $tmp, $bytes );

		$enable_webp = JMPAI_Settings::get( 'enable_webp', 1 );
		$quality     = (int) JMPAI_Settings::get( 'webp_quality', 80 );
		$ext         = 'jpg';
		$final_path  = $tmp;

		if ( $enable_webp && self::can_webp() ) {
			$webp_path = $tmp . '.webp';
			if ( self::to_webp( $tmp, $webp_path, $quality ) ) {
				@unlink( $tmp );
				$final_path = $webp_path;
				$ext        = 'webp';
			}
		}

		$filename  = sanitize_title( $alt ?: 'jmp-ai-image' ) . '-' . wp_generate_password( 5, false ) . '.' . $ext;
		$file_arr  = array(
			'name'     => $filename,
			'tmp_name' => $final_path,
		);

		$id = media_handle_sideload( $file_arr, $parent, $alt );
		if ( is_wp_error( $id ) ) {
			@unlink( $final_path );
			return $id;
		}
		if ( $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		return array( 'id' => $id, 'url' => wp_get_attachment_url( $id ) );
	}

	private static function can_webp() {
		return ( function_exists( 'imagewebp' ) ) || ( extension_loaded( 'imagick' ) && in_array( 'WEBP', \Imagick::queryFormats(), true ) );
	}

	private static function to_webp( $src, $dest, $quality ) {
		if ( extension_loaded( 'imagick' ) ) {
			try {
				$img = new \Imagick( $src );
				$img->setImageFormat( 'webp' );
				$img->setImageCompressionQuality( $quality );
				$img->writeImage( $dest );
				$img->clear();
				return file_exists( $dest );
			} catch ( \Exception $e ) {
				// سقوط به GD.
			}
		}
		if ( function_exists( 'imagewebp' ) ) {
			$info = @getimagesize( $src );
			if ( ! $info ) {
				return false;
			}
			switch ( $info['mime'] ) {
				case 'image/jpeg': $im = @imagecreatefromjpeg( $src ); break;
				case 'image/png':  $im = @imagecreatefrompng( $src ); break;
				default:           $im = false;
			}
			if ( ! $im ) {
				return false;
			}
			$ok = imagewebp( $im, $dest, $quality );
			imagedestroy( $im );
			return $ok;
		}
		return false;
	}

	/**
	 * درج هوشمند تصاویر در محتوا بر اساس position (شماره پاراگراف).
	 *
	 * @param string $html
	 * @param array  $images  هر آیتم: { url, alt, position }
	 * @return string
	 */
	public static function insert_into_content( $html, $images, $type = 'article' ) {
		if ( empty( $images ) ) {
			return $html;
		}
		// تقسیم بر اساس پاراگراف‌ها/هدینگ‌ها.
		$blocks = preg_split( '/(<\/(?:p|h2|h3)>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		// بازسازی بلوک‌ها.
		$rebuilt = array();
		for ( $i = 0; $i < count( $blocks ); $i += 2 ) {
			$rebuilt[] = ( $blocks[ $i ] ?? '' ) . ( $blocks[ $i + 1 ] ?? '' );
		}

		usort( $images, function( $a, $b ) { return (int) ( $a['position'] ?? 99 ) - (int) ( $b['position'] ?? 99 ); } );
		$gallery = array();
		foreach ( $images as $img ) {
			if ( empty( $img['url'] ) ) { continue; }
			// تصاویر گالری تک‌تک درج نمی‌شوند.
			if ( isset( $img['role'] ) && 'gallery' === $img['role'] ) {
				$gallery[] = $img;
				continue;
			}
			$pos = max( 0, min( max( 0, count( $rebuilt ) - 1 ), (int) ( $img['position'] ?? 1 ) - 1 ) );
			$caption = sanitize_text_field( $img['caption'] ?? '' );
			$fig = '<figure class="jmpai-image wp-block-image size-large">';
			$fig .= '<img src="' . esc_url( $img['url'] ) . '" alt="' . esc_attr( $img['alt'] ?? '' ) . '" title="' . esc_attr( $img['title'] ?? '' ) . '" loading="lazy" decoding="async" />';
			if ( $caption ) { $fig .= '<figcaption class="wp-element-caption">' . esc_html( $caption ) . '</figcaption>'; }
			$fig .= '</figure>';
			if ( empty( $rebuilt ) ) { $rebuilt[] = $fig; } else { $rebuilt[ $pos ] .= $fig; }
		}
		$out = implode( '', $rebuilt );

		// در نوشته‌ها گالری در انتهای محتوا درج می‌شود؛ در محصول به گالری ووکامرس می‌رود.
		if ( ! empty( $gallery ) && 'product' !== $type ) {
			$out .= self::gallery_block( $gallery );
		}
		return $out;
	}

	/**
	 * ساخت بلوک گالری سازگار با گوتنبرگ (با لایت‌باکس پیش‌فرض وردپرس).
	 *
	 * @param array $images
	 * @return string
	 */
	public static function gallery_block( $images ) {
		$images = array_values( array_filter( (array) $images, function( $i ) { return ! empty( $i['url'] ); } ) );
		if ( empty( $images ) ) {
			return '';
		}
		$cols = count( $images ) >= 3 ? 3 : count( $images );
		$ids  = array();
		$figs = '';
		foreach ( $images as $img ) {
			$aid = absint( $img['attachment_id'] ?? 0 );
			if ( $aid ) { $ids[] = $aid; }
			$cls = $aid ? ' class="wp-image-' . $aid . '"' : '';
			$cap = sanitize_text_field( $img['caption'] ?? '' );
			$figs .= '<figure class="wp-block-image size-large">';
			$figs .= '<img src="' . esc_url( $img['url'] ) . '" alt="' . esc_attr( $img['alt'] ?? '' ) . '"' . $cls . ' loading="lazy" decoding="async" />';
			if ( $cap ) { $figs .= '<figcaption class="wp-element-caption">' . esc_html( $cap ) . '</figcaption>'; }
			$figs .= '</figure>';
		}
		$attrs = wp_json_encode( array( 'columns' => $cols, 'linkTo' => 'none', 'ids' => $ids ) );
		return "\n<!-- wp:gallery " . $attrs . " -->\n"
			. '<figure class="wp-block-gallery has-nested-images columns-' . $cols . ' is-cropped jmpai-gallery">'
			. $figs . "</figure>\n<!-- /wp:gallery -->\n";
	}
}
