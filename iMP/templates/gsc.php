<?php if ( ! defined( 'ABSPATH' ) ) { exit; }
$reasons = array( 'decline' => 'افت کلیک؛ نیازمند بررسی', 'ctr' => 'فرصت بررسی CTR', 'review' => 'بررسی عادی', 'missing' => 'داده یکی از دوره‌ها موجود نیست' );
$priorities = array( 'high' => 'بالا', 'medium' => 'متوسط', 'low' => 'پایین', 'routine' => 'پایش', 'unknown' => 'نامشخص' );
$metric = function( $row, $key, $decimals = 0, $suffix = '' ) { return ! is_array( $row ) || ! isset( $row[ $key ] ) ? '—' : number_format_i18n( $row[ $key ], $decimals ) . $suffix; };
?>
<div class="wrap" dir="rtl">
	<h1>سرچ کنسول — فرصت‌های بهینه‌سازی</h1>
	<p>داده‌های جستجوی وب؛ فقط خواندن و مقایسه دو دوره هم‌اندازه. هیچ محتوایی خودکار تغییر نمی‌کند.</p>
	<?php if ( ! JMPAI_GSC::configured() ) : ?>
		<div class="notice notice-warning"><p>اتصال آماده نشده است. مدیر سرور باید شناسه Property و اطلاعات OAuth فقط‌خواندنی را خارج از افزونه تنظیم کند. راهنما: docs/GSC_SETUP_FA.md در مخزن توسعه.</p></div>
	<?php else : ?>
		<p>Property: <code dir="ltr"><?php echo esc_html( JMPAI_GSC::property() ); ?></code></p>
		<form method="post">
			<?php wp_nonce_field( 'jmpai_gsc_report' ); ?>
			<label for="jmpai-gsc-days">بازه مقایسه</label>
			<select id="jmpai-gsc-days" name="days"><?php foreach ( array( 7, 28, 90 ) as $n ) : ?><option value="<?php echo (int) $n; ?>" <?php selected( $days, $n ); ?>><?php echo (int) $n; ?> روز</option><?php endforeach; ?></select>
			<label for="jmpai-gsc-page">URL دقیق صفحه (اختیاری)</label>
			<input id="jmpai-gsc-page" type="url" name="page_url" dir="ltr" class="regular-text" value="<?php echo esc_attr( $page_url ); ?>" placeholder="https://example.com/article/" />
			<label style="display:block;margin:8px 0"><input type="checkbox" name="jmpai_gsc_save" value="1" /> ذخیره این گزارش در تاریخچه سایت</label>
			<button class="button button-primary" type="submit" name="jmpai_gsc_run" value="1">دریافت گزارش</button>
			<p>بدون URL گزارش صفحات و با URL گزارش کوئری‌های همان صفحه نمایش داده می‌شود.</p>
		</form>
	<?php endif; ?>
	<?php if ( $archive_missing ) : ?><div class="notice notice-warning"><p>گزارش در این Property پیدا نشد یا قابل دسترسی نیست.</p></div><?php endif; ?>
	<?php if ( is_wp_error( $saved ) ) : ?><div class="notice notice-warning"><p><?php echo esc_html( $saved->get_error_message() ); ?></p></div><?php elseif ( is_array( $saved ) ) : ?><div class="notice notice-success"><p><?php echo $saved['duplicate'] ? 'همین گزارش قبلاً ذخیره شده است.' : 'گزارش در تاریخچه ذخیره شد.'; ?> <a href="<?php echo esc_url( add_query_arg( array( 'page' => 'jmp-ai-gsc', 'gsc_report_id' => $saved['id'] ), admin_url( 'admin.php' ) ) ); ?>مشاهده نسخه ذخیره‌شده</a></p></div><?php endif; ?>
	<?php if ( $archive ) : ?><div class="notice notice-info"><p>گزارش بایگانی #<?php echo (int) $archive['id']; ?>، ثبت‌شده در <?php echo esc_html( $archive['created_at'] ); ?>. این داده‌ها تازه دریافت نشده‌اند.</p></div><?php endif; ?>
	<?php if ( is_wp_error( $report ) ) : ?><div class="notice notice-error"><p><?php echo esc_html( $report->get_error_message() ); ?></p></div><?php elseif ( is_array( $report ) ) : ?>
		<p>دوره فعلی: <span dir="ltr"><?php echo esc_html( implode( ' — ', $report['periods']['current'] ) ); ?></span> | دوره قبلی: <span dir="ltr"><?php echo esc_html( implode( ' — ', $report['periods']['previous'] ) ); ?></span></p>
		<p>تعداد ردیف دریافتی: فعلی <?php echo (int) $report['current_count']; ?>، قبلی <?php echo (int) $report['previous_count']; ?>. حداکثر <?php echo (int) JMPAI_GSC::ROW_LIMIT; ?> ردیف برتر هر دوره دریافت شده؛ ۱۰۰ مورد اول به ترتیب اولویت نمایش داده می‌شوند. داده بازنگشته صفر محسوب نمی‌شود. اولویت‌ها قواعد پیشنهادی داخلی هستند، نه تشخیص قطعی علت افت.</p>
		<div style="overflow-x:auto"><table class="widefat striped" style="min-width:940px">
			<thead><tr><th><?php echo $page_url ? 'کوئری' : 'صفحه'; ?></th><th>کلیک قبل ← فعلی</th><th>اختلاف کلیک</th><th>نمایش قبل ← فعلی</th><th>CTR قبل ← فعلی</th><th>موقعیت قبل ← فعلی</th><th>اولویت بررسی</th><th>پیشنهاد</th></tr></thead>
			<tbody>
			<?php if ( ! $report['rows'] ) : ?><tr><td colspan="8">ردیفی برای نمایش دریافت نشد.</td></tr><?php endif; ?>
			<?php foreach ( array_slice( $report['rows'], 0, 100 ) as $row ) : ?>
				<tr><td style="overflow-wrap:anywhere"><?php echo esc_html( $row['key'] ); ?></td>
				<?php $old = $row['previous']; $now = $row['current']; ?>
				<td><?php echo esc_html( $metric( $old, 'clicks' ) . ' ← ' . $metric( $now, 'clicks' ) ); ?></td>
				<td><?php echo null === $row['delta_clicks'] ? '—' : esc_html( number_format_i18n( $row['delta_clicks'] ) ); ?></td>
				<td><?php echo esc_html( $metric( $old, 'impressions' ) . ' ← ' . $metric( $now, 'impressions' ) ); ?></td>
				<td><?php echo esc_html( $metric( $old, 'ctr', 2, '%' ) . ' ← ' . $metric( $now, 'ctr', 2, '%' ) ); ?></td>
				<td><?php echo esc_html( $metric( $old, 'position', 1 ) . ' ← ' . $metric( $now, 'position', 1 ) ); ?></td>
				<td><strong><?php echo esc_html( $priorities[ $row['priority'] ?? 'unknown' ] ?? 'نامشخص' ); ?></strong></td><td><?php echo esc_html( $reasons[ $row['reason'] ] ?? '' ); ?><p><?php echo esc_html( $row['action'] ?? '' ); ?></p></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php endif; ?>
	<h2>پایش روزانه و صف پیشنهادی بررسی</h2>
	<form method="post"><?php wp_nonce_field( 'jmpai_gsc_monitor' ); ?><label><input type="checkbox" name="monitor_enabled" value="1" <?php checked( JMPAI_GSC_Monitor::enabled() ); ?> /> دریافت و ذخیره گزارش ۲۸ روزه صفحات، روزانه با WP-Cron</label> <button class="button" name="jmpai_gsc_monitor" value="1">ذخیره تنظیم پایش</button></form>
	<?php if ( is_wp_error( $monitor_result ) ) : ?><p><?php echo esc_html( $monitor_result->get_error_message() ); ?></p><?php elseif ( true === $monitor_result ) : ?><p>تنظیم ثبت شد.</p><?php endif; ?>
	<?php if ( $monitor_last ) : ?><p>آخرین تلاش: <?php echo esc_html( $monitor_last['time'] ); ?> — <?php echo ! empty( $monitor_last['ok'] ) ? 'موفق' : 'ناموفق؛ اتصال را بررسی کنید'; ?></p><?php endif; ?>
	<?php if ( $suggestions ) : ?><table class="widefat striped"><thead><tr><th>صفحه</th><th>اولویت</th><th>اقدام پیشنهادی</th></tr></thead><tbody><?php foreach ( $suggestions as $item ) : ?><tr><td><?php echo esc_html( $item['key'] ); ?></td><td><?php echo esc_html( $priorities[ $item['priority'] ] ); ?></td><td><?php echo esc_html( $item['action'] ); ?></td></tr><?php endforeach; ?></tbody></table><?php else : ?><p>پیشنهاد اولویت‌دار از آخرین اجرای موفق موجود نیست.</p><?php endif; ?>
	<p>این فهرست حداکثر ۳۰ پیشنهاد از آخرین پایش موفق است؛ صف انتشار یا تولید خودکار نیست. اجرای زمان‌بندی به WP-Cron وابسته است.</p>
	<h2>تاریخچه گزارش‌ها</h2>
	<p>۵۰ گزارش ذخیره‌شده اخیر برای Property فعلی؛ مشاهده گزارش بایگانی به درخواست جدید گوگل نیاز ندارد.</p>
	<table class="widefat striped"><thead><tr><th>نوع/صفحه</th><th>بازه جاری</th><th>تاریخ ذخیره</th><th>کاربر</th><th>گزارش</th></tr></thead><tbody>
	<?php if ( ! $archives ) : ?><tr><td colspan="5">هنوز گزارشی ذخیره نشده است.</td></tr><?php endif; ?>
	<?php foreach ( $archives as $item ) : ?><tr><td style="overflow-wrap:anywhere"><?php echo esc_html( $item->page_url ?: 'همه صفحات' ); ?></td><td><?php echo esc_html( $item->current_start . ' — ' . $item->current_end . ' (' . $item->window_days . ' روز)' ); ?></td><td><?php echo esc_html( $item->created_at ); ?></td><td><?php echo (int) $item->user_id; ?></td><td><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'jmp-ai-gsc', 'gsc_report_id' => (int) $item->id ), admin_url( 'admin.php' ) ) ); ?>مشاهده</a></td></tr><?php endforeach; ?>
	</tbody></table>
</div>
