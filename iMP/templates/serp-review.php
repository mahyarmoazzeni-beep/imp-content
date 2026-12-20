<?php if ( ! defined( 'ABSPATH' ) ) { exit; }
$show = function( $data ) {
	if ( is_wp_error( $data ) ) { echo '<div class="notice notice-error"><p>' . esc_html( $data->get_error_message() ) . '</p></div>'; return; }
	if ( ! is_array( $data ) ) { return; }
	foreach ( array( 'title' => 'عنوان HTML', 'description' => 'توضیحات HTML', 'stored_title' => 'عنوان ذخیره‌شده', 'stored_seo_title' => 'عنوان Yoast', 'stored_meta' => 'متای Yoast', 'canonical' => 'Canonical', 'h1_count' => 'تعداد H1 مشاهده‌شده', 'first_paragraph_chars' => 'طول پاراگراف اول', 'missing_alt' => 'تصاویر فاقد ویژگی ALT', 'invalid_schema' => 'JSON-LD نامعتبر' ) as $key => $label ) { if ( isset( $data[ $key ] ) ) { echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( (string) $data[ $key ] ) . '</p>'; } }
	foreach ( array( 'external_domains' => 'دامنه‌های لینک خارجی', 'schema_types' => 'نوع‌های JSON-LD مشاهده‌شده' ) as $key => $label ) { echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( implode( '، ', $data[ $key ] ?? array() ) ) . '</p>'; }
	echo '<ul>'; foreach ( $data['headings'] ?? array() as $h ) { echo '<li>' . esc_html( $h['tag'] . ': ' . $h['text'] ) . '</li>'; } echo '</ul>';
	foreach ( $data['checks'] ?? array() as $c ) { echo '<p><strong>' . esc_html( $c['name'] ) . '</strong> — ' . esc_html( $c['note'] ) . '</p>'; }
};
?>
<div class="wrap" dir="rtl"><h1>تحلیل رقبا و کیفیت محتوا</h1>
<h2>نتایج ارگانیک Google</h2><p>درخواست دستی به SerpApi ممکن است مصرف اعتبار داشته باشد؛ فقط عبارت و تنظیم بازار ارسال می‌شود. نتایج نماینده همان درخواست هستند، نه رتبه تضمینی.</p>
<?php if ( ! JMPAI_Serp_Review::configured() ) : ?><p>کلید JMPAI_SERPAPI_KEY روی سرور تنظیم نشده است.</p><?php endif; ?>
<form method="post"><?php wp_nonce_field( 'jmpai_review' ); ?><label>عبارت جستجو <input required name="query" class="regular-text" maxlength="200" value="<?php echo esc_attr( $query ); ?>"/></label> <label>کشور <input name="country" size="3" value="<?php echo esc_attr( $country ); ?>"/></label> <label>زبان <input name="language" size="3" value="<?php echo esc_attr( $language ); ?>"/></label> <button class="button button-primary" name="jmpai_review_action" value="serp" <?php disabled( ! JMPAI_Serp_Review::configured() ); ?>>جستجو</button></form>
<?php if ( is_wp_error( $serp ) ) : ?><p><?php echo esc_html( $serp->get_error_message() ); ?></p><?php elseif ( is_array( $serp ) ) : ?><p>تعداد نتیجه: <?php echo count( $serp['results'] ); ?> | زمان دریافت: <?php echo esc_html( $serp['retrieved_at'] ); ?></p><table class="widefat striped"><thead><tr><th>رتبه</th><th>عنوان و URL</th><th>اسنیپت</th></tr></thead><tbody><?php foreach ( $serp['results'] as $r ) : ?><tr><td><?php echo (int) $r['position']; ?></td><td><a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $r['url'] ); ?>"><?php echo esc_html( $r['title'] ); ?></a><br/><?php echo esc_html( $r['url'] ); ?></td><td><?php echo esc_html( $r['snippet'] ); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
<h2>بازرسی ساختار صفحه رقیب</h2><p>URL عمومی یکی از نتایج را وارد کنید. فقط HTML سرور، بدون اجرای JavaScript یا دور زدن محدودیت سایت، بررسی می‌شود.</p>
<form method="post"><?php wp_nonce_field( 'jmpai_review' ); ?><input required type="url" name="url" class="regular-text" value="<?php echo esc_attr( $url ); ?>" aria-label="URL رقیب"/><button class="button" name="jmpai_review_action" value="inspect">بررسی صفحه</button></form><?php $show( $competitor ); ?>
<h2>ارزیابی محتوای خود سایت (SEO / AEO / GEO)</h2><p>شناسه نوشته، برگه یا محصول را وارد کنید. این بررسی از محتوای ذخیره‌شده استفاده می‌کند و پیش‌بینی رتبه یا میزان استناد AI نیست.</p>
<form method="post"><?php wp_nonce_field( 'jmpai_review' ); ?><label>شناسه محتوا <input required type="number" min="1" name="post_id" value="<?php echo $post_id ? (int) $post_id : ''; ?>"/></label><button class="button" name="jmpai_review_action" value="audit">بازبینی</button></form><?php $show( $audit ); ?>
</div>
