<?php if ( ! defined( 'ABSPATH' ) ) { exit; }
$show = function( $data ) {
	if ( is_wp_error( $data ) ) { echo '<div class="notice notice-error"><p>' . esc_html( $data->get_error_message() ) . '</p></div>'; return; }
	if ( ! is_array( $data ) ) { return; }
	foreach ( array( 'title' => 'عنوان HTML', 'description' => 'توضیحات HTML', 'stored_title' => 'عنوان ذخیره‌شده', 'stored_seo_title' => 'عنوان Yoast', 'stored_meta' => 'متای Yoast', 'canonical' => 'Canonical', 'h1_count' => 'تعداد H1 مشاهده‌شده', 'first_paragraph_chars' => 'طول پاراگراف اول', 'missing_alt' => 'تصاویر فاقد ویژگی ALT', 'invalid_schema' => 'JSON-LD نامعتبر', 'word_count' => 'تعداد تقریبی واژه‌های متن', 'image_count' => 'تعداد تصاویر', 'internal_links' => 'تعداد لینک‌های داخلی', 'external_links' => 'تعداد لینک‌های بیرونی', 'robots' => 'Meta robots', 'source_url' => 'URL منبع', 'retrieved_at' => 'زمان دریافت' ) as $key => $label ) { if ( isset( $data[ $key ] ) ) { echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( (string) $data[ $key ] ) . '</p>'; } }
	foreach ( array( 'external_domains' => 'دامنه‌های لینک خارجی', 'schema_types' => 'نوع‌های JSON-LD مشاهده‌شده' ) as $key => $label ) { echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( implode( '، ', $data[ $key ] ?? array() ) ) . '</p>'; }
	echo '<ul>'; foreach ( $data['headings'] ?? array() as $h ) { echo '<li>' . esc_html( $h['tag'] . ': ' . $h['text'] ) . '</li>'; } echo '</ul>';
	foreach ( $data['checks'] ?? array() as $c ) { echo '<p><strong>' . esc_html( $c['name'] ) . '</strong> — ' . esc_html( $c['note'] ) . '</p>'; }
};
?>
