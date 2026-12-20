<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * تبدیل محتوای HTML به ساختار ویجت‌های المنتور (قابل ادیت).
 */
class JMPAI_Elementor {

	public static function active() {
		return defined( 'ELEMENTOR_VERSION' );
	}

	private static function uid() {
		return substr( md5( uniqid( '', true ) ), 0, 7 );
	}

	private static function widget( $type, $settings ) {
		return array(
			'id'       => self::uid(),
			'elType'   => 'widget',
			'widgetType' => $type,
			'settings' => $settings,
			'elements' => array(),
		);
	}

	private static function section( $widgets ) {
		$col = array(
			'id'       => self::uid(),
			'elType'   => 'column',
			'settings' => array( '_column_size' => 100 ),
			'elements' => $widgets,
		);
		return array(
			'id'       => self::uid(),
			'elType'   => 'section',
			'settings' => array(),
			'elements' => array( $col ),
		);
	}

	/** گالری استاندارد Elementor (بدون وابستگی به Pro). */
	private static function gallery_widget( $image_ids ) {
		$gallery = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'absint', (array) $image_ids ) ) ) ) as $id ) {
			$url = wp_get_attachment_url( $id );
			if ( $url ) { $gallery[] = array( 'id' => $id, 'url' => $url ); }
		}
		if ( ! $gallery ) { return null; }
		return self::widget( 'image-gallery', array( 'gallery' => $gallery, 'gallery_columns' => '3', 'gallery_link' => 'file' ) );
	}

	/** افزودن گالری اختصاصی iMP به انتهای صفحه Elementor بدون دست زدن به ویجت‌های موجود. */
	public static function sync_gallery( $post_id, $image_ids ) {
		if ( ! self::active() ) { return false; }
		$widget = self::gallery_widget( $image_ids );
		if ( ! $widget ) { return false; }
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		$data = json_decode( (string) $raw, true );
		if ( ! is_array( $data ) ) { return false; } // محافظت از طرح‌های ناسازگار یا خراب
		$owned = (string) get_post_meta( $post_id, '_jmpai_gallery_elementor_section', true );
		$found = false;
		foreach ( $data as &$section ) {
			if ( ! empty( $owned ) && isset( $section['id'] ) && $section['id'] === $owned && isset( $section['elements'][0]['elements'] ) ) {
				$section['elements'][0]['elements'] = array( $widget );
				$found = true;
				break;
			}
		}
		unset( $section );
		if ( ! $found ) {
			$section = self::section( array( $widget ) );
			$section['settings']['jmpai_gallery_managed'] = 'yes';
			$owned = $section['id'];
			$data[] = $section;
		}
		$encoded = wp_json_encode( $data );
		if ( ! $encoded ) { return false; }
		update_post_meta( $post_id, '_elementor_data', wp_slash( $encoded ) );
		update_post_meta( $post_id, '_jmpai_gallery_elementor_section', $owned );
		if ( class_exists( '\Elementor\Plugin' ) ) {
			$elementor = \Elementor\Plugin::instance();
			if ( isset( $elementor->files_manager ) && method_exists( $elementor->files_manager, 'clear_cache' ) ) {
				$elementor->files_manager->clear_cache();
			}
		}
		return true;
	}

	/**
	 * ساخت ساختار المنتور از HTML + FAQ.
	 *
	 * @return string JSON برای متای _elementor_data.
	 */
	public static function build( $html, $faq = array() ) {
		$widgets = array();

		// سازگاری هاست‌های فاقد ext-dom: متن/گالری همچنان در Elementor قابل نمایش و ویرایش می‌ماند.
		if ( ! class_exists( 'DOMDocument' ) ) {
			return wp_json_encode( array( self::section( array( self::widget( 'text-editor', array( 'editor' => $html ) ) ) ) ) );
		}
		// تقسیم HTML به بلوک‌های معنایی.
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?><div id="jmpai-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		$root = $dom->getElementById( 'jmpai-root' );

		if ( $root ) {
			foreach ( $root->childNodes as $node ) {
				if ( XML_ELEMENT_NODE !== $node->nodeType ) {
					continue;
				}
				$tag  = strtolower( $node->nodeName );
				$inner = '';
				foreach ( $node->childNodes as $c ) {
					$inner .= $dom->saveHTML( $c );
				}
				$outer = $dom->saveHTML( $node );

				if ( in_array( $tag, array( 'h1', 'h2', 'h3', 'h4' ), true ) ) {
					$widgets[] = self::widget( 'heading', array(
						'title'       => wp_strip_all_tags( $inner ),
						'header_size'  => $tag,
					) );
				} elseif ( 'figure' === $tag && false !== strpos( (string) $node->getAttribute( 'class' ), 'wp-block-gallery' ) ) {
					$ids = array();
					foreach ( $node->getElementsByTagName( 'img' ) as $img_node ) {
						if ( preg_match( '/wp-image-(\d+)/', (string) $img_node->getAttribute( 'class' ), $match ) ) { $ids[] = (int) $match[1]; }
						elseif ( function_exists( 'attachment_url_to_postid' ) ) { $ids[] = (int) attachment_url_to_postid( $img_node->getAttribute( 'src' ) ); }
					}
					$widget = self::gallery_widget( $ids );
					if ( $widget ) { $widgets[] = $widget; }
					else { $widgets[] = self::widget( 'text-editor', array( 'editor' => $outer ) ); }
				} elseif ( 'figure' === $tag || 'img' === $tag ) {
					if ( preg_match( '/src=["\']([^"\']+)["\']/', $outer, $m ) ) {
						$widgets[] = self::widget( 'image', array(
							'image' => array( 'url' => $m[1] ),
						) );
					}
				} elseif ( 'table' === $tag ) {
					$widgets[] = self::widget( 'text-editor', array( 'editor' => $outer ) );
				} else {
					$widgets[] = self::widget( 'text-editor', array( 'editor' => $outer ) );
				}
			}
		}

		// FAQ به‌صورت آکاردئون.
		if ( ! empty( $faq ) ) {
			$tabs = array();
			foreach ( $faq as $item ) {
				$tabs[] = array(
					'_id'         => self::uid(),
					'tab_title'   => $item['q'] ?? '',
					'tab_content' => '<p>' . ( $item['a'] ?? '' ) . '</p>',
				);
			}
			$widgets[] = self::widget( 'accordion', array( 'tabs' => $tabs ) );
		}

		$data = array( self::section( $widgets ) );
		return wp_json_encode( $data );
	}

	/**
	 * اعمال داده المنتور روی یک پست.
	 */
	public static function apply( $post_id, $html, $faq = array() ) {
		if ( ! self::active() ) {
			return false;
		}
		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_data', wp_slash( self::build( $html, $faq ) ) );
		update_post_meta( $post_id, '_elementor_version', ELEMENTOR_VERSION );
		// قالب فعلی سایت حفظ می‌شود تا هدر و فوتر قالب حذف نشود.
		if ( ! get_post_meta( $post_id, '_wp_page_template', true ) ) {
			update_post_meta( $post_id, '_wp_page_template', 'default' );
		}
		return true;
	}
}
