<?php if ( ! defined( 'ABSPATH' ) ) { exit; } require JMPAI_PATH . 'templates/review-result.php'; ?>
<div class="wrap jmpai-studio jmpai-module" dir="rtl">
<header class="jmpai-header"><h1><span class="jmpai-logo">iMP</span> تحلیل رقبا</h1></header>
<section class="jmpai-card"><h2>بررسی صفحه رقیب</h2><p class="jmpai-hint">آدرس مستقیم صفحه عمومی را وارد کنید. داده‌های قابل مشاهده در HTML دریافت می‌شوند؛ رتبه گوگل، داده سرچ کنسول رقیب یا محتوای پشت ورود در دسترس نیست.</p>
<form method="post"><?php wp_nonce_field( 'jmpai_review' ); ?><label class="jmpai-label">URL رقیب<input required type="url" name="url" class="jmpai-input" dir="ltr" value="<?php echo esc_attr( $url ); ?>" placeholder="https://example.com/article"/></label><button class="jmpai-btn" name="jmpai_review_action" value="inspect">تحلیل صفحه و دریافت داده</button></form></section>
<?php if ( null !== $competitor ) : ?><section class="jmpai-card"><h2>نتیجه تحلیل</h2><?php $show( $competitor ); ?></section><?php endif; ?>
</div>
