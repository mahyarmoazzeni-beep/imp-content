<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * یکپارچگی با فیلدهای سفارشی JetEngine (Meta Fields).
 *
 * فیلدها را از منابع مختلف JetEngine می‌خواند، به هوش مصنوعی می‌دهد تا پر شوند،
 * و پس از تأیید/ویرایش کاربر در متای پست ذخیره می‌کند.
 */
class JMPAI_JetEngine {

	const REPAIR_OPTION = 'jmpai_jet_fields_repaired';

	/**
	 * فیلدهای ترمیم‌شده توسط هوش مصنوعی (کش‌شده) برای یک post type.
	 */
	public static function repaired_fields( $post_type ) {
		$all = get_option( self::REPAIR_OPTION, array() );
		if ( ! is_array( $all ) || empty( $all[ $post_type ] ) || ! is_array( $all[ $post_type ] ) ) {
			return array();
		}
		$out = array();
		foreach ( $all[ $post_type ] as $f ) {
			$norm = self::normalize_field( $f );
			if ( $norm ) {
				$out[ $norm['name'] ] = $norm;
			}
		}
		return $out;
	}

	/**
	 * ذخیره فیلدهای استخراج‌شده توسط هوش مصنوعی.
	 */
	public static function save_repaired( $post_type, $fields ) {
		$post_type = sanitize_key( $post_type );
		if ( ! $post_type || ! is_array( $fields ) ) {
			return 0;
		}
		$clean = array();
		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) || empty( $f['name'] ) ) {
				continue;
			}
			$type = isset( $f['type'] ) ? (string) $f['type'] : 'text';
			// نوع‌های غیرقابل پر شدن با متن (رسانه/گالری/تکرارشونده) را کلاً نادیده بگیر.
			if ( ! in_array( $type, self::fillable_types(), true ) ) {
				continue;
			}
			$options = array();
			if ( ! empty( $f['options'] ) && is_array( $f['options'] ) ) {
				foreach ( $f['options'] as $o ) {
					if ( is_array( $o ) && isset( $o['value'] ) ) {
						$options[] = array( 'value' => sanitize_text_field( $o['value'] ), 'label' => sanitize_text_field( $o['label'] ?? $o['value'] ) );
					} elseif ( is_scalar( $o ) ) {
						$options[] = array( 'value' => sanitize_text_field( $o ), 'label' => sanitize_text_field( $o ) );
					}
				}
			}
			$clean[] = array(
				'name'        => sanitize_key( $f['name'] ),
				'title'       => sanitize_text_field( $f['title'] ?? $f['name'] ),
				'type'        => $type,
				'options'     => $options,
				'description' => sanitize_text_field( $f['description'] ?? '' ),
			);
		}
		$all = get_option( self::REPAIR_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $post_type ] = $clean;
		update_option( self::REPAIR_OPTION, $all, false );
		return count( $clean );
	}

	/**
	 * پاک کردن کش ترمیم برای یک نوع (یا همه).
	 */
	public static function clear_repaired( $post_type = '' ) {
		if ( ! $post_type ) {
			delete_option( self::REPAIR_OPTION );
			return true;
		}
		$all = get_option( self::REPAIR_OPTION, array() );
		if ( is_array( $all ) && isset( $all[ $post_type ] ) ) {
			unset( $all[ $post_type ] );
			update_option( self::REPAIR_OPTION, $all, false );
		}
		return true;
	}

	/**
	 * ساختار خام تنظیمات JetEngine برای تحلیل توسط هوش مصنوعی.
	 * فقط کلیدها/عنوان‌ها/نوع‌ها را برمی‌گرداند و از حجم زیاد جلوگیری می‌کند.
	 *
	 * @param string $post_type
	 * @return string JSON کوتاه‌شده
	 */
	public static function raw_structure( $post_type ) {
		$dump = array();

		$boxes = get_option( 'jet_engine_meta_boxes', array() );
		if ( is_array( $boxes ) ) {
			$dump['meta_boxes'] = self::trim_for_ai( $boxes );
		}
		$cpts = get_option( 'jet_post_types', array() );
		if ( is_array( $cpts ) ) {
			$dump['post_types'] = self::trim_for_ai( $cpts );
		}
		// نمونه‌ای از کلیدهای متای واقعی یک پست از همین نوع (کمک به تشخیص نام فیلدها).
		$sample = get_posts( array( 'post_type' => $post_type, 'posts_per_page' => 1, 'post_status' => array( 'publish', 'draft' ), 'fields' => 'ids' ) );
		if ( ! empty( $sample[0] ) ) {
			$meta_keys = array();
			foreach ( get_post_meta( $sample[0] ) as $k => $v ) {
				if ( 0 === strpos( $k, '_' ) ) {
					continue; // متاهای داخلی را رد کن.
				}
				$meta_keys[] = $k;
			}
			$dump['sample_meta_keys'] = array_slice( $meta_keys, 0, 60 );
		}

		$json = wp_json_encode( $dump, JSON_UNESCAPED_UNICODE );
		// محدودسازی طول برای پرامپت.
		if ( mb_strlen( $json, 'UTF-8' ) > 12000 ) {
			$json = mb_substr( $json, 0, 12000, 'UTF-8' ) . '…(کوتاه شده)';
		}
		return $json;
	}

	/**
	 * کوچک‌سازی ساختار برای ارسال به هوش مصنوعی: فقط کلیدهای مرتبط با فیلدها.
	 */
	private static function trim_for_ai( $data, $depth = 0 ) {
		if ( $depth > 5 || ! is_array( $data ) ) {
			return is_scalar( $data ) ? $data : '';
		}
		$keep = array( 'name', 'title', 'type', 'slug', 'label', 'value', 'options', 'description', 'meta_fields', 'fields', 'args', 'object_type', 'allowed_post_type', 'post_type' );
		$out  = array();
		foreach ( $data as $k => $v ) {
			if ( is_string( $k ) && ! in_array( $k, $keep, true ) ) {
				continue;
			}
			$out[ $k ] = is_array( $v ) ? self::trim_for_ai( $v, $depth + 1 ) : ( is_scalar( $v ) ? $v : '' );
		}
		return $out;
	}

	/**
	 * آیا JetEngine فعال است؟
	 */
	public static function is_active() {
		return defined( 'JET_ENGINE_VERSION' ) || class_exists( 'Jet_Engine' ) || function_exists( 'jet_engine' );
	}

	/**
	 * انواع فیلدهایی که هوش مصنوعی می‌تواند به‌صورت متنی پر کند.
	 */
	private static function fillable_types() {
		return array( 'text', 'textarea', 'wysiwyg', 'number', 'select', 'radio', 'checkbox', 'switcher', 'date', 'time', 'datetime-local', 'colorpicker', 'iconpicker' );
	}

	/**
	 * فهرست فیلدهای JetEngine مربوط به یک post type.
	 *
	 * @param string $post_type
	 * @return array آرایه‌ای از فیلدها: name, title, type, options, description
	 */
	public static function fields_for( $post_type ) {
		if ( ! self::is_active() || ! $post_type ) {
			return array();
		}

		$fields = array();

		// منبع ۱: Meta Boxes ساخته‌شده در JetEngine.
		$meta_boxes = get_option( 'jet_engine_meta_boxes', array() );
		if ( is_array( $meta_boxes ) ) {
			foreach ( $meta_boxes as $box ) {
				if ( ! is_array( $box ) ) {
					continue;
				}
				if ( ! self::box_applies_to( $box, $post_type ) ) {
					continue;
				}
				$box_fields = $box['meta_fields'] ?? ( $box['fields'] ?? array() );
				if ( is_array( $box_fields ) ) {
					foreach ( $box_fields as $f ) {
						$norm = self::normalize_field( $f );
						if ( $norm ) {
							$fields[ $norm['name'] ] = $norm;
						}
					}
				}
			}
		}

		// منبع ۲: فیلدهای تعریف‌شده همراه Custom Post Type در JetEngine.
		$cpts = get_option( 'jet_post_types', array() );
		if ( is_array( $cpts ) ) {
			foreach ( $cpts as $cpt ) {
				if ( ! is_array( $cpt ) ) {
					continue;
				}
				$slug = $cpt['slug'] ?? '';
				if ( $slug !== $post_type ) {
					continue;
				}
				$cpt_fields = $cpt['meta_fields'] ?? array();
				if ( is_array( $cpt_fields ) ) {
					foreach ( $cpt_fields as $f ) {
						$norm = self::normalize_field( $f );
						if ( $norm ) {
							$fields[ $norm['name'] ] = $norm;
						}
					}
				}
			}
		}

		// منبع ۳: فیلدهای ترمیم‌شده توسط هوش مصنوعی (وقتی ساختار JetEngine ناشناخته بوده).
		foreach ( self::repaired_fields( $post_type ) as $name => $f ) {
			if ( ! isset( $fields[ $name ] ) ) {
				$f['ai_repaired'] = true;
				$fields[ $name ] = $f;
			}
		}

		/**
		 * امکان افزودن/حذف دستی فیلدها.
		 */
		$fields = apply_filters( 'jmpai_jetengine_fields', $fields, $post_type );

		return array_values( $fields );
	}

	/**
	 * آیا این متاباکس به post type مورد نظر مربوط است؟
	 */
	private static function box_applies_to( $box, $post_type ) {
		// JetEngine ساختارهای مختلفی در نسخه‌های متفاوت دارد.
		$source = $box['args']['object_type'] ?? ( $box['object_type'] ?? 'post' );
		if ( 'post' !== $source && '' !== $source && 'posts' !== $source ) {
			return false;
		}
		$candidates = array();
		if ( ! empty( $box['args']['allowed_post_type'] ) ) {
			$candidates = (array) $box['args']['allowed_post_type'];
		} elseif ( ! empty( $box['allowed_post_type'] ) ) {
			$candidates = (array) $box['allowed_post_type'];
		} elseif ( ! empty( $box['args']['post_type'] ) ) {
			$candidates = (array) $box['args']['post_type'];
		}
		if ( empty( $candidates ) ) {
			return false;
		}
		return in_array( $post_type, array_map( 'strval', $candidates ), true );
	}

	/**
	 * یکسان‌سازی ساختار یک فیلد.
	 */
	private static function normalize_field( $f ) {
		if ( ! is_array( $f ) ) {
			return null;
		}
		$name = $f['name'] ?? '';
		if ( ! $name ) {
			return null;
		}
		$type = $f['type'] ?? 'text';
		if ( ! in_array( $type, self::fillable_types(), true ) ) {
			return null; // مثلاً media/gallery/repeater را پر نمی‌کنیم.
		}

		// گزینه‌های select/radio/checkbox.
		$options = array();
		if ( ! empty( $f['options'] ) && is_array( $f['options'] ) ) {
			foreach ( $f['options'] as $opt ) {
				if ( is_array( $opt ) ) {
					$val = $opt['value'] ?? '';
					if ( '' !== $val ) {
						$options[] = array( 'value' => $val, 'label' => $opt['label'] ?? $val );
					}
				} elseif ( is_scalar( $opt ) ) {
					$options[] = array( 'value' => $opt, 'label' => $opt );
				}
			}
		}

		return array(
			'name'        => sanitize_key( $name ),
			'title'       => (string) ( $f['title'] ?? $name ),
			'type'        => $type,
			'options'     => $options,
			'description' => (string) ( $f['description'] ?? '' ),
		);
	}

	/**
	 * بخش پرامپت برای پر کردن فیلدها توسط هوش مصنوعی.
	 *
	 * @param array $fields
	 * @return string
	 */
	public static function prompt_block( $fields ) {
		if ( empty( $fields ) ) {
			return '';
		}
		$out = "\nفیلدهای سفارشی (JetEngine) که باید پر شوند:\n";
		foreach ( $fields as $f ) {
			$line = "- کلید «{$f['name']}» (عنوان: {$f['title']}، نوع: {$f['type']}";
			if ( ! empty( $f['options'] ) ) {
				$vals = array();
				foreach ( $f['options'] as $o ) {
					$vals[] = $o['value'];
				}
				$line .= '، فقط یکی از این مقادیر: ' . implode( ' | ', array_slice( $vals, 0, 20 ) );
			}
			if ( $f['description'] ) {
				$line .= '، توضیح: ' . $f['description'];
			}
			$line .= ")\n";
			$out .= $line;
		}
		$out .= "این فیلدها را در خروجی JSON داخل آبجکتی به نام jet_fields قرار بده؛ کلید هر مورد همان «کلید» بالا و مقدار آن متن مناسب و واقعی بر اساس موضوع محتوا باشد.\n";
		$out .= "برای فیلدهای عددی فقط عدد بده. برای select/radio فقط یکی از مقادیر مجاز. اگر برای فیلدی اطلاعات کافی نداری، مقدار را رشته خالی بگذار و از خود درنیاور.\n";
		return $out;
	}

	/**
	 * ذخیره مقادیر فیلدها روی یک پست، با اعتبارسنجی نوع.
	 *
	 * @param int   $post_id
	 * @param array $values  آرایه key => value
	 * @param array $fields  تعریف فیلدها برای اعتبارسنجی
	 * @return int تعداد فیلدهای ذخیره‌شده
	 */
	public static function save_values( $post_id, $values, $fields ) {
		if ( ! $post_id || empty( $values ) || ! is_array( $values ) ) {
			return 0;
		}
		$by_name = array();
		foreach ( (array) $fields as $f ) {
			if ( ! empty( $f['name'] ) ) {
				$by_name[ $f['name'] ] = $f;
			}
		}

		$saved = 0;
		foreach ( $values as $key => $raw ) {
			$key = sanitize_key( $key );
			if ( ! isset( $by_name[ $key ] ) ) {
				continue; // فقط فیلدهای شناخته‌شده.
			}
			$field = $by_name[ $key ];
			$value = self::sanitize_value( $raw, $field );
			if ( '' === $value || null === $value ) {
				continue; // مقدار خالی را ذخیره نمی‌کنیم تا مقدار موجود پاک نشود.
			}
			update_post_meta( $post_id, $key, $value );
			$saved++;
		}
		return $saved;
	}

	/**
	 * پاک‌سازی مقدار بر اساس نوع فیلد.
	 */
	private static function sanitize_value( $raw, $field ) {
		$type = $field['type'] ?? 'text';

		if ( is_array( $raw ) ) {
			// checkbox چندگانه.
			$clean = array_map( 'sanitize_text_field', array_filter( $raw, 'is_scalar' ) );
			return $clean ? $clean : '';
		}

		$raw = (string) $raw;

		switch ( $type ) {
			case 'number':
				$raw = trim( $raw );
				if ( '' === $raw || ! is_numeric( $raw ) ) {
					return '';
				}
				return 0 + $raw;

			case 'wysiwyg':
				return wp_kses_post( $raw );

			case 'textarea':
				return sanitize_textarea_field( $raw );

			case 'switcher':
				return ( $raw && 'false' !== $raw && '0' !== $raw ) ? 'true' : '';

			case 'select':
			case 'radio':
				$allowed = array();
				foreach ( (array) ( $field['options'] ?? array() ) as $o ) {
					$allowed[] = (string) ( $o['value'] ?? '' );
				}
				$raw = sanitize_text_field( $raw );
				// اگر مقدار مجاز نبود، ذخیره نکن تا داده نامعتبر وارد نشود.
				if ( $allowed && ! in_array( $raw, $allowed, true ) ) {
					return '';
				}
				return $raw;

			default:
				return sanitize_text_field( $raw );
		}
	}
}
