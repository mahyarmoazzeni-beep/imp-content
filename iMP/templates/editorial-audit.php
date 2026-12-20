<?php if ( ! defined( 'ABSPATH' ) ) { exit; } require JMPAI_PATH . 'templates/review-result.php'; ?>
<div class="wrap jmpai-studio jmpai-module" dir="rtl">
<header class="jmpai-header"><h1><span class="jmpai-logo">iMP</span> ارزیابی محتوا</h1></header>
<section class="jmpai-card"><h2>ارزیابی محتوای خود سایت</h2><p class="jmpai-hint">SEO / AEO / GEO بر اساس محتوای ذخیره‌شده؛ نه پیش‌بینی رتبه یا میزان استناد AI.</p>
<form method="post"><?php wp_nonce_field( 'jmpai_review' ); ?><label class="jmpai-label">شناسه محتوا<input required type="number" min="1" name="post_id" class="jmpai-input" value="<?php echo $post_id ? (int) $post_id : ''; ?>"/></label><button class="jmpai-btn" name="jmpai_review_action" value="audit">بازبینی</button></form></section>
<?php if ( null !== $audit ) : ?><section class="jmpai-card"><h2>نتیجه ارزیابی</h2><?php $show( $audit ); ?></section><?php endif; ?>
</div>
