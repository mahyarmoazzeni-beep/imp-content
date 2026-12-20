<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$status_labels = array(
	'pending'    => 'در انتظار تولید',
	'processing' => 'در حال تولید',
	'done'       => 'انجام شد / در انتظار انتشار وردپرس',
	'failed'     => 'ناموفق',
	'paused'     => 'متوقف‌شده',
);
?>
<div class="wrap jmpai-queue-page" dir="rtl">
	<h1>صف تولید محتوای هوشمند iMP</h1>

	<div class="jmpai-card">
		<h2>افزودن دستی به صف</h2>
		<p class="description">کاربر فقط نوع هر آیتم و زمان انتشار را مشخص می‌کند؛ تنظیمات پیش‌فرض بهینه شامل تولید محتوا، FAQ، متای سئو، لینک‌دهی داخلی هوشمند با انکرتکست مناسب، دسته‌بندی، تگ‌ها و ALT تصاویر به‌صورت خودکار انجام می‌شود.</p>
		<p class="description" style="color:#8a5a00;background:#fff8e5;border-right:4px solid #dba617;padding:10px;">
			اگر سرور شما به Gemini یا ChatGPT اتصال مستقیم نداشته باشد، بهتر است برای تولید فوری از استودیو تولید محتوا استفاده کنید و صفحه را باز نگه دارید تا درخواست‌ها از مرورگر شما ارسال شوند. در حالت صفِ سروری، افزونه با ترتیب ارائه‌دهنده انتخاب‌شده و مسیرهای جایگزین GapGPT، Gemini، OpenAI و OpenModel/DeepSeek تلاش می‌کند؛ اگر هیچ مسیری برقرار نشود، آیتم بعد از ۳ دقیقه دوباره تلاش می‌شود.
		</p>
		<label class="jmpai-label">عنوان‌ها؛ هر خط یک محتوا</label>
		<textarea id="jmpai-queue-titles" class="large-text" rows="7" placeholder="مقاله|راهنمای خرید کفش رانینگ&#10;محصول|کفش رانینگ مردانه مدل اقتصادی&#10;برگه|درباره خدمات سئوی سایت"></textarea>
		<p class="description">فرمت پیشنهادی: <code>مقاله|عنوان</code>، <code>محصول|عنوان</code>، <code>برگه|عنوان</code>. اگر نوع ننویسید، نوع پیش‌فرض زیر اعمال می‌شود.</p>
		<div style="margin:10px 0;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
			<label>نوع پیش‌فرض:
				<select id="jmpai-queue-type">
					<option value="article">مقاله</option>
					<option value="page">برگه</option>
					<?php if ( class_exists( 'WooCommerce' ) ) : ?>
					<option value="product">محصول</option>
					<?php endif; ?>
				</select>
			</label>
			<label>زمان انتشار دستی:
				<input type="datetime-local" id="jmpai-queue-publish-at">
			</label>
			<button type="button" class="button button-primary" id="jmpai-queue-add">افزودن به صف</button>
		</div>
		<p class="description">برای جلوگیری از محدودیت API، هر دقیقه فقط یک محتوا تولید می‌شود. اگر API خطا بدهد، آیتم بر اساس تنظیمات صف (پیش‌فرض ۳ دقیقه) دوباره درخواست می‌شود. موضوع‌های موازی یا بسیار مشابه قبل از ورود به صف مسدود می‌شوند.</p>
	</div>

	<table class="wp-list-table widefat fixed striped" style="margin-top:20px;">
		<thead>
			<tr><th>#</th><th>عنوان</th><th>نوع</th><th>وضعیت</th><th>AI</th><th>انتشار</th><th>اجرای بعدی</th><th>نتیجه</th><th>مدیریت</th></tr>
		</thead>
		<tbody id="jmpai-queue-body">
			<?php if ( empty( $items ) ) : ?>
				<tr><td colspan="9">صف خالی است.</td></tr>
			<?php else : ?>
				<?php foreach ( $items as $it ) : ?>
				<tr>
					<td><?php echo (int) $it->id; ?></td>
					<td><?php echo esc_html( $it->title ); ?></td>
					<td><?php echo 'product' === $it->content_type ? 'محصول' : 'مقاله/برگه'; ?></td>
					<td><span class="jmpai-badge jmpai-badge-<?php echo esc_attr( $it->status ); ?>"><?php echo esc_html( $status_labels[ $it->status ] ?? $it->status ); ?></span></td>
					<td><?php echo esc_html( $it->last_provider ?: '—' ); ?></td>
					<td><?php echo esc_html( $it->scheduled_at ?: 'پیش‌نویس' ); ?></td>
					<td><?php echo esc_html( $it->next_run_at ?: '—' ); ?></td>
					<td><?php echo $it->result_post_id ? '<a href="' . esc_url( get_edit_post_link( $it->result_post_id ) ) . '">ویرایش</a>' : ( $it->error ? '<span style="color:#b32d2e">' . esc_html( $it->error ) . '</span>' : '—' ); ?></td>
					<td class="jmpai-queue-actions">
						<?php if ( 'pending' === $it->status ) : ?><button type="button" class="button jmpai-queue-control" data-id="<?php echo (int) $it->id; ?>" data-action="pause">توقف</button><?php endif; ?>
						<?php if ( 'paused' === $it->status ) : ?><button type="button" class="button button-primary jmpai-queue-control" data-id="<?php echo (int) $it->id; ?>" data-action="resume">ادامه</button><?php endif; ?>
						<?php if ( 'failed' === $it->status ) : ?><button type="button" class="button jmpai-queue-control" data-id="<?php echo (int) $it->id; ?>" data-action="retry">تلاش مجدد</button><?php endif; ?>
						<?php if ( 'processing' !== $it->status ) : ?><button type="button" class="button button-link-delete jmpai-queue-control" data-id="<?php echo (int) $it->id; ?>" data-action="delete">حذف</button><?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
</div>
