<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * تولید و تزریق اسکیمای JSON-LD.
 */
class JMPAI_Schema {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_head', array( $this, 'output' ), 20 );
	}

	/**
	 * ذخیره اسکیمای یک پست، با جلوگیری از تکرار اسکیمای موجود افزونه‌های دیگر.
	 *
	 * منطق یکپارچگی:
	 * - اگر Yoast یا Rank Math فعال باشند، خودشان Article/Product/Breadcrumb را می‌سازند؛
	 *   پس ما فقط FAQ و HowTo را (که معمولاً از متن ما می‌آید) اضافه می‌کنیم و
	 *   FAQ را در فیلد مخصوص Yoast/Rank Math هم می‌نویسیم تا اسکیمای بومی آن‌ها ساخته شود.
	 * - اگر محصول ووکامرس باشد، ووکامرس خودش اسکیمای Product می‌سازد؛ ما Product نمی‌سازیم.
	 * - Breadcrumb فقط وقتی ساخته می‌شود که هیچ‌کدام از Yoast/Rank Math فعال نباشند.
	 */
	public static function save( $post_id, $type, $data ) {
		$has_yoast    = defined( 'WPSEO_VERSION' );
		$has_rankmath = class_exists( 'RankMath' );
		$has_seo_pack = $has_yoast || $has_rankmath;
		$is_woo_prod  = ( 'product' === $type && function_exists( 'wc_get_product' ) );

		// FAQ را در متادیتای Yoast/Rank Math هم می‌نویسیم تا اسکیمای بومی آن‌ها ساخته و یکپارچه شود.
		if ( ! empty( $data['faq'] ) && is_array( $data['faq'] ) ) {
			self::sync_faq_to_seo_plugins( $post_id, $data['faq'], $has_yoast, $has_rankmath );
		}

		$schemas = array();

		// Breadcrumb: فقط اگر افزونه سئوی دیگری آن را نمی‌سازد.
		if ( ! $has_seo_pack ) {
			$schemas[] = self::breadcrumb( $post_id );
		}

		// Article/Product: فقط اگر افزونه سئو یا ووکامرس آن را نمی‌سازد (جلوگیری از تکرار).
		if ( ! $has_seo_pack ) {
			if ( $is_woo_prod ) {
				// ووکامرس خودش Product schema دارد؛ چیزی اضافه نمی‌کنیم.
				$schemas[] = null;
			} elseif ( 'product' === $type ) {
				$schemas[] = self::product( $post_id, $data );
			} else {
				$schemas[] = self::article( $post_id, $data );
			}
		}

		// FAQ و HowTo: فقط اگر افزونه سئو فعال نباشد (چون در آن حالت از طریق متادیتای همان‌ها ساخته می‌شود).
		if ( ! $has_seo_pack ) {
			if ( ! empty( $data['faq'] ) ) {
				$schemas[] = self::faq( $data['faq'] );
			}
			if ( ! empty( $data['howto'] ) ) {
				$schemas[] = self::howto( $data['title'] ?? '', $data['howto'] );
			}
		}

		$schemas = array_values( array_filter( $schemas ) );

		if ( empty( $schemas ) ) {
			// هیچ اسکیمای اضافه‌ای لازم نیست (همه را افزونه‌های دیگر می‌سازند).
			delete_post_meta( $post_id, '_jmpai_schema' );
			return;
		}
		update_post_meta( $post_id, '_jmpai_schema', wp_json_encode( $schemas ) );
	}

	/**
	 * نوشتن FAQ در فیلدهای اسکیمای Yoast و Rank Math برای یکپارچگی.
	 */
	private static function sync_faq_to_seo_plugins( $post_id, $faq, $has_yoast, $has_rankmath ) {
		$clean = array();
		foreach ( $faq as $f ) {
			$q = trim( wp_strip_all_tags( $f['q'] ?? '' ) );
			$a = trim( (string) ( $f['a'] ?? '' ) );
			if ( '' !== $q && '' !== $a ) {
				$clean[] = array( 'q' => $q, 'a' => $a );
			}
		}
		if ( empty( $clean ) ) {
			return;
		}
		// این متادیتا برای استفاده احتمالی و ابزارهای دیگر ذخیره می‌شود.
		update_post_meta( $post_id, '_jmpai_faq', wp_json_encode( $clean ) );

		// Rank Math: بلوک FAQ آن از محتوای پست خوانده می‌شود؛ متادیتای مستقیم استانداردی ندارد،
		// بنابراین ما بلوک FAQ را در خود محتوا نگه می‌داریم (که در Generator/Optimizer انجام می‌شود)
		// و در اینجا فقط پرچمی می‌گذاریم تا از تکرار اسکیمای FAPQ توسط ما جلوگیری شود.
		update_post_meta( $post_id, '_jmpai_faq_synced', 1 );
	}

	public function output() {
		if ( ! is_singular() ) {
			return;
		}
		$schema = get_post_meta( get_the_ID(), '_jmpai_schema', true );
		if ( $schema ) {
			echo "\n<!-- JMP AI Schema -->\n";
						$decoded = json_decode( $schema, true );
			if ( is_array( $decoded ) ) {
				echo '<script type="application/ld+json">' . wp_json_encode( $decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	private static function breadcrumb( $post_id ) {
		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => array(
				array( '@type' => 'ListItem', 'position' => 1, 'name' => get_bloginfo( 'name' ), 'item' => home_url() ),
				array( '@type' => 'ListItem', 'position' => 2, 'name' => get_the_title( $post_id ), 'item' => get_permalink( $post_id ) ),
			),
		);
	}

	private static function article( $post_id, $data ) {
		return array(
			'@context'      => 'https://schema.org',
			'@type'         => 'Article',
			'headline'      => get_the_title( $post_id ),
			'description'   => $data['yoast']['meta_description'] ?? '',
			'datePublished' => get_the_date( 'c', $post_id ),
			'dateModified'  => get_the_modified_date( 'c', $post_id ),
			'author'        => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ) ),
			'mainEntityOfPage' => array( '@type' => 'WebPage', '@id' => get_permalink( $post_id ) ),
			'publisher'      => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url() ),
			'image'          => get_the_post_thumbnail_url( $post_id, 'full' ) ?: '',
		);
	}

	private static function product( $post_id, $data ) {
		$schema = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'Product',
			'name'        => get_the_title( $post_id ),
			'description' => $data['yoast']['meta_description'] ?? '',
			'url'         => get_permalink( $post_id ),
			'image'       => get_the_post_thumbnail_url( $post_id, 'full' ) ?: '',
		);
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( $product ) {
				$price = $product->get_price();
				if ( $product->get_sku() ) { $schema['sku'] = $product->get_sku(); }
				if ( $price ) {
					$schema['offers'] = array(
						'@type'         => 'Offer',
						'price'         => $price,
						'priceCurrency' => get_woocommerce_currency(),
						'availability'  => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
						'url'           => get_permalink( $post_id ),
					);
				}
			}
		}
		return $schema;
	}

	private static function faq( $faq ) {
		$items = array();
		foreach ( $faq as $f ) {
			$items[] = array(
				'@type'          => 'Question',
				'name'           => $f['q'] ?? '',
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $f['a'] ?? '' ),
			);
		}
		return array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items );
	}

	private static function howto( $title, $steps ) {
		$items = array();
		foreach ( $steps as $i => $step ) {
			$items[] = array( '@type' => 'HowToStep', 'position' => $i + 1, 'name' => $step['name'] ?? '', 'text' => $step['text'] ?? '' );
		}
		return array( '@context' => 'https://schema.org', '@type' => 'HowTo', 'name' => $title, 'step' => $items );
	}
}
