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
<div class="wrap jmpai-studio jmpai-module" dir="rtl">
<header class="jmpai-header"><h1><span class="jmpai-logo">iMP</span> تحلیل رقبا و SEO</h1></header>
<section class="jmpai-card">
<h2>نتایج ارگانیک گوگل</h2><p class="jmpai-hint">بدون کلید API: جستجو را در Google باز کنید و حداکثر ۱۰ لینک مستقیم ارگانیک را به ترتیب مشاهده وارد کنید. رتبه‌های واردشده از سوی شما گزارش شده‌اند.</p>
<form method="post" id="jmpai-serp-form"><?php wp_nonce_field( 'jmpai_review' ); ?>
<div class="jmpai-module-grid"><label>عبارت جستجو<input required name="query" class="jmpai-input" maxlength="200" value="<?php echo esc_attr( $query ); ?>"/></label><label>کشور<input name="country" class="jmpai-input" maxlength="2" value="<?php echo esc_attr( $country ); ?>"/></label><label>زبان<input name="language" class="jmpai-input" maxlength="2" value="<?php echo esc_attr( $language ); ?>"/></label></div>
<div class="jmpai-module-actions"><button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-google-open">باز کردن Google</button><?php if ( JMPAI_Serp_Review::configured() ) : ?><button class="jmpai-btn jmpai-btn-ghost" name="jmpai_review_action" value="serp">دریافت خودکار با SerpApi</button><?php endif; ?></div>
<label class="jmpai-label">لینک نتایج (هر خط یک URL)<textarea name="manual_urls" class="jmpai-input" rows="6" dir="ltr" spellcheck="false" placeholder="https://example.com/result"><?php echo esc_textarea( $manual_urls ); ?></textarea></label>
<button class="jmpai-btn" name="jmpai_review_action" value="import">ثبت نتایج و آماده‌سازی تحلیل</button></form>
<?php if ( is_wp_error( $serp ) ) : ?><div class="notice notice-error"><p><?php echo esc_html( $serp->get_error_message() ); ?></p></div><?php elseif ( is_array( $serp ) ) : ?>
<p class="jmpai-hint">منبع: <?php echo 'manual' === $serp['source'] ? 'ورود دستی از Google' : 'SerpApi'; ?> | تعداد: <?php echo count( $serp['results'] ); ?> از ۱۰ | زمان ثبت: <?php echo esc_html( $serp['retrieved_at'] ); ?></p>
<div class="jmpai-module-table"><table class="widefat striped" id="jmpai-serp-results"><thead><tr><th>ترتیب</th><th>صفحه</th><th>تحلیل ساختار</th></tr></thead><tbody><?php foreach ( $serp['results'] as $r ) : ?><tr data-url="<?php echo esc_attr( $r['url'] ); ?>"><td><?php echo (int) $r['position']; ?></td><td><a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $r['url'] ); ?>"><?php echo esc_html( $r['title'] ); ?></a><br/><small dir="ltr"><?php echo esc_html( $r['url'] ); ?></small><?php if ( $r['snippet'] ) : ?><p><?php echo esc_html( $r['snippet'] ); ?></p><?php endif; ?></td><td class="jmpai-inspection">آماده بررسی</td></tr><?php endforeach; ?></tbody></table></div>
<div class="jmpai-module-actions"><button type="button" class="jmpai-btn" id="jmpai-inspect-all" data-nonce="<?php echo esc_attr( wp_create_nonce( 'jmpai_review_bulk' ) ); ?>">تحلیل همه صفحات</button><span id="jmpai-inspect-progress" role="status" aria-live="polite"></span></div>
<?php endif; ?>
</section>
<section class="jmpai-card"><h2>بررسی یک صفحه رقیب</h2><p class="jmpai-hint">فقط HTML عمومی سرور؛ بدون اجرای JavaScript یا دور زدن محدودیت‌ها.</p>
<form method="post"><?php wp_nonce_field( 'jmpai_review' ); ?><label class="jmpai-label">URL رقیب<input required type="url" name="url" class="jmpai-input" dir="ltr" value="<?php echo esc_attr( $url ); ?>"/></label><button class="jmpai-btn jmpai-btn-ghost" name="jmpai_review_action" value="inspect">بررسی صفحه</button></form><?php $show( $competitor ); ?></section>
<section class="jmpai-card"><h2>ارزیابی محتوای خود سایت</h2><p class="jmpai-hint">SEO / AEO / GEO بر اساس محتوای ذخیره‌شده؛ نه پیش‌بینی رتبه یا میزان استناد AI.</p>
<form method="post"><?php wp_nonce_field( 'jmpai_review' ); ?><label class="jmpai-label">شناسه محتوا<input required type="number" min="1" name="post_id" class="jmpai-input" value="<?php echo $post_id ? (int) $post_id : ''; ?>"/></label><button class="jmpai-btn jmpai-btn-ghost" name="jmpai_review_action" value="audit">بازبینی</button></form><?php $show( $audit ); ?></section>
</div>
