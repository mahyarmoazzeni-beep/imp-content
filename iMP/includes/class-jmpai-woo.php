<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * اتصال به ووکامرس.
 */
class JMPAI_Woo {

	/**
	 * ساخت محصول.
	 *
	 * @return int|WP_Error
	 */
	public static function create_product( $data, $html, $status ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'jmpai_woo', __( 'ووکامرس فعال نیست.', 'jmp-ai' ) );
		}

		$product = new WC_Product_Simple();
		$product->set_name( wp_strip_all_tags( $data['title'] ?? '' ) );
		$product->set_description( $html );
		$product->set_short_description( $data['short_description'] ?? '' );
		$product->set_status( $status );
		$product->set_slug( sanitize_title( $data['yoast']['slug'] ?? ( $data['title'] ?? '' ) ) );

		$price = isset( $data['price'] ) ? preg_replace( '/[^0-9.]/', '', (string) $data['price'] ) : '';
		if ( '' !== $price ) {
			$product->set_regular_price( $price );
			$product->set_price( $price );
		}

		// ویژگی‌ها.
		if ( ! empty( $data['attributes'] ) && is_array( $data['attributes'] ) ) {
			$attributes = array();
			foreach ( $data['attributes'] as $attr ) {
				$a = new WC_Product_Attribute();
				$a->set_name( $attr['name'] ?? '' );
				$a->set_options( array( $attr['value'] ?? '' ) );
				$a->set_visible( true );
				$attributes[] = $a;
			}
			$product->set_attributes( $attributes );
		}

		$product_id = $product->save();
		if ( ! $product_id ) {
			return new WP_Error( 'jmpai_woo', __( 'ذخیره محصول ناموفق بود.', 'jmp-ai' ) );
		}

		if ( 'future' === $status && ! empty( $data['_scheduled_at'] ) ) {
			wp_update_post( array(
				'ID' => $product_id,
				'post_status' => 'future',
				'post_date' => $data['_scheduled_at'],
				'post_date_gmt' => get_gmt_from_date( $data['_scheduled_at'] ),
			) );
		}

		// دسته‌بندی محصول در JMPAI_Generator::save و بعد از انتخاب کاربر تنظیم می‌شود.
		// اینجا دسته پیشنهادی هوش مصنوعی را خودکار ایجاد نمی‌کنیم تا کاربر قبل از انتشار تأیید کند.

		// تگ‌ها.
		if ( ! empty( $data['tags'] ) && is_array( $data['tags'] ) ) {
			wp_set_object_terms( $product_id, $data['tags'], 'product_tag' );
		}

		return $product_id;
	}
}
