<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * قالب‌های آماده تولید محتوا.
 * هر قالب یک «دستور تکمیلی» به پرامپت اضافه می‌کند که ساختار خروجی را شکل می‌دهد.
 */
class JMPAI_Templates {

	const CUSTOM_OPTION = 'jmpai_custom_templates';

	/**
	 * فهرست قالب‌ها برای نمایش در رابط (شامل قالب‌های سفارشی کاربر).
	 */
	public static function all() {
		$builtin = array(
			'standard'    => array( 'label' => 'مقاله استاندارد', 'type' => 'article', 'icon' => '📄' ),
			'review'      => array( 'label' => 'نقد و بررسی مقاله‌ای', 'type' => 'article', 'icon' => '⭐' ),
			'buying_guide'=> array( 'label' => 'راهنمای خرید مقاله‌ای', 'type' => 'article', 'icon' => '🛍️' ),
			'comparison'  => array( 'label' => 'مقایسه‌ای مقاله‌ای', 'type' => 'article', 'icon' => '⚖️' ),
			'educational' => array( 'label' => 'آموزشی', 'type' => 'article', 'icon' => '🎓' ),
			'landing'     => array( 'label' => 'لندینگ فروش', 'type' => 'article', 'icon' => '🚀' ),
			'product_simple' => array( 'label' => 'محصول فروشگاهی', 'type' => 'product', 'icon' => '🛒' ),
			'product_review' => array( 'label' => 'بررسی محصول', 'type' => 'product', 'icon' => '🔎' ),
			'product_premium'=> array( 'label' => 'محصول پرمیوم', 'type' => 'product', 'icon' => '💎' ),
			'product_category'=> array( 'label' => 'محصول مناسب دسته‌بندی', 'type' => 'product', 'icon' => '🗂️' ),
		);
		foreach ( self::custom_templates() as $key => $tpl ) {
			$builtin[ $key ] = array(
				'label'  => $tpl['label'],
				'type'   => $tpl['type'],
				'icon'   => $tpl['icon'] ?? '✨',
				'custom' => true,
			);
		}
		return $builtin;
	}

	/**
	 * فقط قالب‌های سفارشی کاربر.
	 */
	public static function custom_templates() {
		$saved = get_option( self::CUSTOM_OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * افزودن/به‌روزرسانی یک قالب سفارشی.
	 *
	 * @return string|WP_Error کلید قالب یا خطا.
	 */
	public static function save_custom( $label, $type, $instruction, $icon = '✨', $key = '' ) {
		$label = sanitize_text_field( $label );
		$type  = in_array( $type, array( 'article', 'product' ), true ) ? $type : 'article';
		$instruction = wp_kses_post( trim( $instruction ) );
		$icon  = mb_substr( trim( wp_strip_all_tags( $icon ) ), 0, 4, 'UTF-8' ) ?: '✨';

		if ( '' === $label ) {
			return new WP_Error( 'jmpai_tpl', 'نام قالب لازم است.' );
		}
		if ( mb_strlen( $instruction ) < 20 ) {
			return new WP_Error( 'jmpai_tpl', 'دستور/پرامپت قالب باید کامل‌تر باشد (حداقل ۲۰ کاراکتر).' );
		}

		$custom = self::custom_templates();
		if ( '' === $key ) {
			$key = 'custom_' . substr( md5( $label . microtime() ), 0, 8 );
		}
		$custom[ $key ] = array(
			'label'       => $label,
			'type'        => $type,
			'icon'        => $icon,
			'instruction' => $instruction,
		);
		update_option( self::CUSTOM_OPTION, $custom, false );
		return $key;
	}

	/**
	 * حذف یک قالب سفارشی.
	 */
	public static function delete_custom( $key ) {
		$custom = self::custom_templates();
		if ( isset( $custom[ $key ] ) ) {
			unset( $custom[ $key ] );
			update_option( self::CUSTOM_OPTION, $custom, false );
			return true;
		}
		return false;
	}

	/**
	 * دستور تکمیلی هر قالب.
	 */
	public static function instruction( $template ) {
		// قالب سفارشی؟
		$custom = self::custom_templates();
		if ( isset( $custom[ $template ] ) ) {
			return $custom[ $template ]['instruction'];
		}
		$map = array(
			'standard'     => '',
			'review' => "این یک مقاله «نقد و بررسی» است. ساختار: معرفی محصول/خدمت، مشخصات کلیدی در جدول، تجربه کاربری، نقاط قوت و ضعف به‌صورت مزایا/معایب، امتیاز نهایی از ۱۰، و جمع‌بندی توصیه‌محور (برای چه کسانی مناسب است).",
			'buying_guide' => "این یک «راهنمای خرید» است. ساختار: معیارهای مهم هنگام خرید، مقایسه گزینه‌های موجود در جدول، بازه قیمت، اشتباهات رایج خریداران، پاسخ به سختی‌های پرتکرار خرید، و پیشنهاد نهایی بر اساس نیاز و بودجه.",
			'comparison'   => "این یک مقاله «مقایسه‌ای» است. حتماً یک جدول مقایسه کامل بین گزینه‌ها بساز (هر ردیف یک معیار، هر ستون یک گزینه). در پایان برنده هر سناریوی کاربردی را مشخص کن.",
			'educational'  => "این یک مقاله «آموزشی» گام‌به‌گام است. از ساختار HowTo استفاده کن: مقدمه مفهومی، سپس مراحل شماره‌گذاری‌شده و عملی. برای هر مرحله یک عنوان و توضیح بده. در خروجی JSON آرایه‌ای به نام howto با آیتم‌های {name,text} اضافه کن.",
			'product_simple' => "قالب محصول فروشگاهی: نام محصول، توضیح کوتاه فروش‌محور، مزایای اصلی، ویژگی‌های کلیدی، جدول مشخصات، موارد استفاده، تضمین/اعتمادسازی، FAQ محصول و جمع‌بندی خرید. متن نباید شبیه مقاله آموزشی باشد.",
			'product_review' => "قالب بررسی محصول: معرفی کوتاه محصول، مناسب چه کسانی است، ویژگی‌ها، مزایا و محدودیت‌ها، جدول مشخصات، سناریوهای استفاده، FAQ محصول و دعوت به خرید. متن باید صفحه محصول ووکامرس باشد نه مقاله.",
			'product_premium' => "قالب محصول پرمیوم: تمرکز بر ارزش، کیفیت، تمایز، اعتمادسازی و مزیت رقابتی. شامل توضیح کوتاه، توضیح کامل، مشخصات، مزایا، FAQ و CTA خرید.",
			'product_category' => "قالب محصول برای دسته فروشگاهی: توضیح محصول با تمرکز بر نیاز خریدار، مزایا، مشخصات، کاربردها، FAQ و لینک داخلی به دسته‌ها/محصولات مرتبط.",
			'landing'      => "این یک «صفحه لندینگ فروش» است. ساختار متقاعدکننده: تیتر قدرتمند با وعده ارزش، بیان درد مخاطب، معرفی راه‌حل، مزایای کلیدی (نه ویژگی‌ها)، اثبات اجتماعی/اعتمادسازی، رفع اعتراضات در قالب FAQ، و چند فراخوان به اقدام قوی. لحن ترغیبی و فروش‌محور باشد.",
			'category'     => "این یک «متن توضیح دسته‌بندی» فروشگاهی است. متن باید کوتاه‌تر و سئومحور باشد: معرفی دسته، انواع محصولات این دسته، معیارهای انتخاب، و چند لینک داخلی به محصولات/زیردسته‌ها. حداکثر ۸۰۰ کلمه.",
		);
		return isset( $map[ $template ] ) ? $map[ $template ] : '';
	}

	/**
	 * آیا این قالب، قالب سفارشی کاربر است؟
	 */
	public static function is_custom( $template ) {
		$custom = self::custom_templates();
		return isset( $custom[ $template ] );
	}

	public static function type_of( $template ) {
		$all = self::all();
		return isset( $all[ $template ] ) ? $all[ $template ]['type'] : 'article';
	}
}
