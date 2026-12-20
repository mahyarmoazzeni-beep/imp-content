<?php if ( ! defined( 'ABSPATH' ) ) { exit; }
$reasons = array( 'decline' => 'افت کلیک؛ نیازمند بررسی', 'ctr' => 'فرصت بررسی CTR', 'review' => 'بررسی عادی', 'missing' => 'داده یکی از دوره‌ها موجود نیست' );
$priorities = array( 'high' => 'بالا', 'medium' => 'متوسط', 'low' => 'پایین', 'routine' => 'پایش', 'unknown' => 'نامشخص' );
$metric = function( $row, $key, $decimals = 0, $suffix = '' ) { return ! is_array( $row ) || ! isset( $row[ $key ] ) ? '—' : number_format_i18n( $row[ $key ], $decimals ) . $suffix; };
?>
<div class="wrap jmpai-studio jmpai-module" dir="rtl">
	<header class="jmpai-header"><h1><span class="jmpai-logo">iMP</span> سرچ کنسول</h1><span class="jmpai-module-status"><?php echo JMPAI_GSC::configured() ? 'پروژه مشخص شده' : 'نیازمند اتصال'; ?></span></header>
	<section class="jmpai-card">
	<h2>اتصال با حساب Google</h2>
	<?php if ( is_wp_error( $oauth_result ) ) : ?><div class="notice notice-error"><p><?php echo esc_html( $oauth_result->get_error_message() ); ?></p></div><?php elseif ( true === $oauth_result ) : ?><div class="notice notice-success"><p>تنظیم ذخیره شد.</p></div><?php endif; ?>
	<?php if ( JMPAI_GSC_OAuth::client_ready() || JMPAI_GSC::direct_configured() ) : ?>
	<form method="post" class="jmpai-module-actions"><?php wp_nonce_field( 'jmpai_gsc_connection' ); ?><button class="jmpai-btn <?php echo 'sitekit' === JMPAI_GSC::source() ? '' : 'jmpai-btn-ghost'; ?>" name="jmpai_gsc_connection" value="sitekit">حساب Google از طریق Site Kit</button><button class="jmpai-btn <?php echo 'direct' === JMPAI_GSC::source() ? '' : 'jmpai-btn-ghost'; ?>" name="jmpai_gsc_connection" value="direct">اتصال مستقیم از پیش آماده</button></form>
	<?php endif; ?>
	<?php if ( 'sitekit' === JMPAI_GSC::source() ) : ?>
	<p class="jmpai-hint">با حساب Google در افزونه رسمی Site Kit وارد شوید و مجوزهای آن را بررسی و تأیید کنید. iMP فقط گزارش خواندنی همان Property متصل به سایت را درخواست می‌کند؛ رمز Gmail یا توکن را دریافت نمی‌کند.</p>
	<?php if ( ! JMPAI_Site_Kit::available() ) : ?>
	<p>ابتدا افزونه رسمی Site Kit by Google را نصب و فعال کنید.</p>
	<?php if ( current_user_can( 'install_plugins' ) ) : ?><a class="jmpai-btn" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'search', 's' => 'Site Kit by Google' ), admin_url( 'plugin-install.php' ) ) ); ?>">نصب Site Kit by Google</a><?php endif; ?>
	<?php else : ?><div class="jmpai-module-actions"><a class="jmpai-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=googlesitekit-dashboard' ) ); ?>">اتصال با حساب Google</a><a class="jmpai-btn jmpai-btn-ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=googlesitekit-settings' ) ); ?>">مدیریت پروژه و حساب</a><a class="jmpai-btn jmpai-btn-ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=jmp-ai-gsc' ) ); ?>">بازخوانی وضعیت اتصال</a></div>
	<?php if ( JMPAI_Site_Kit::property() ) : ?><p>Property متصل: <code dir="ltr"><?php echo esc_html( JMPAI_Site_Kit::property() ); ?></code></p><?php else : ?><p>هنوز پروژه‌ای در Site Kit متصل نیست. پس از ورود و تنظیم سایت، به این صفحه برگردید.</p><?php endif; endif; ?>
	<p class="jmpai-hint">در این روش اتصال به حساب مدیر وردپرس وابسته است؛ انتخاب پروژه در Site Kit انجام می‌شود و پایش بدون ورود مدیر فعال نیست.</p>
	<?php else : ?>
	<p class="jmpai-hint">مجوز مستقیم فقط خواندنی Search Console است. تنظیمات فنی اتصال از قبل توسط مدیر سرویس آماده می‌شود.</p>
	<?php $oauth_messages = array( 'connected' => 'حساب متصل شد؛ پروژه را انتخاب کنید.', 'setup' => 'اتصال مستقیم یا HTTPS آماده نیست.', 'state' => 'درخواست منقضی یا نامعتبر است؛ دوباره متصل شوید.', 'denied' => 'ورود یا اجازه دسترسی تکمیل نشد.', 'token' => 'دریافت مجوز خواندنی ناموفق بود.' ); $oauth_status = isset( $_GET['gsc_oauth'] ) && is_string( $_GET['gsc_oauth'] ) ? $_GET['gsc_oauth'] : ''; if ( isset( $oauth_messages[ $oauth_status ] ) ) : ?><div class="notice <?php echo 'connected' === $oauth_status ? 'notice-success' : 'notice-warning'; ?>"><p><?php echo esc_html( $oauth_messages[ $oauth_status ] ); ?></p></div><?php endif; ?>
	<?php if ( JMPAI_GSC_OAuth::client_ready() ) : ?><div class="jmpai-module-actions"><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'jmpai_gsc_oauth_start' ); ?><input type="hidden" name="action" value="jmpai_gsc_oauth_start"/><button class="jmpai-btn">اتصال با حساب Google</button></form>
	<?php if ( JMPAI_GSC_OAuth::value( 'REFRESH_TOKEN' ) ) : ?><form method="post"><?php wp_nonce_field( 'jmpai_gsc_connection' ); ?><button class="jmpai-btn jmpai-btn-ghost" name="jmpai_gsc_connection" value="properties">دریافت پروژه‌ها</button> <button class="jmpai-btn jmpai-btn-ghost" name="jmpai_gsc_connection" value="disconnect">قطع اتصال محلی</button></form><?php endif; ?></div><?php endif; ?>
	<?php if ( is_wp_error( $properties ) ) : ?><div class="notice notice-error"><p><?php echo esc_html( $properties->get_error_message() ); ?></p></div><?php elseif ( $properties ) : ?><form method="post"><?php wp_nonce_field( 'jmpai_gsc_connection' ); ?><label class="jmpai-label">پروژه سرچ کنسول<select name="property" class="jmpai-input" required><option value="">انتخاب کنید</option><?php foreach ( $properties as $p => $level ) : ?><option value="<?php echo esc_attr( $p ); ?>" <?php selected( JMPAI_GSC::property(), $p ); ?>><?php echo esc_html( $p . ' — ' . $level ); ?></option><?php endforeach; ?></select></label><button class="jmpai-btn" name="jmpai_gsc_connection" value="select">انتخاب پروژه</button></form><?php elseif ( ( isset( $_POST['jmpai_gsc_connection'] ) && 'properties' === $_POST['jmpai_gsc_connection'] ) || 'connected' === $oauth_status ) : ?><p>هیچ Property مجازی در این حساب یافت نشد.</p><?php endif; ?>
	<?php endif; ?>
	</section>
	<section class="jmpai-card"><h2>فرصت‌های بهینه‌سازی</h2>
	<p>داده‌های جستجوی وب؛ فقط خواندن و مقایسه دو دوره هم‌اندازه. <?php if ( 'sitekit' === JMPAI_GSC::source() ) : ?> محدوده گزارش و URL طبق Site Kit است.<?php endif; ?> هیچ محتوایی خودکار تغییر نمی‌کند.</p>
	<?php if ( ! JMPAI_GSC::configured() ) : ?>
		<div class="notice notice-warning"><p>برای دریافت گزارش ابتدا حساب را متصل و پروژه را انتخاب کنید.</p></div>
	<?php else : ?>
		<p>Property: <code dir="ltr"><?php echo esc_html( JMPAI_GSC::property() ); ?></code></p>
		<form method="post">
			<?php wp_nonce_field( 'jmpai_gsc_report' ); ?>
			<label for="jmpai-gsc-days">بازه مقایسه</label>
			<select id="jmpai-gsc-days" name="days"><?php foreach ( array( 7, 28, 90 ) as $n ) : ?><option value="<?php echo (int) $n; ?>" <?php selected( $days, $n ); ?>><?php echo (int) $n; ?> روز</option><?php endforeach; ?></select>
			<label for="jmpai-gsc-page">URL دقیق صفحه (اختیاری)</label>
			<input id="jmpai-gsc-page" type="url" name="page_url" dir="ltr" class="jmpai-input" value="<?php echo esc_attr( $page_url ); ?>" placeholder="https://example.com/article/" />
			<label style="display:block;margin:8px 0"><input type="checkbox" name="jmpai_gsc_save" value="1" /> ذخیره این گزارش در تاریخچه سایت</label>
			<button class="jmpai-btn" type="submit" name="jmpai_gsc_run" value="1">دریافت گزارش</button>
			<p>بدون URL گزارش صفحات و با URL گزارش کوئری‌های همان صفحه نمایش داده می‌شود.</p>
		</form>
	<?php endif; ?>
	<?php if ( $archive_missing ) : ?><div class="notice notice-warning"><p>گزارش در این Property پیدا نشد یا قابل دسترسی نیست.</p></div><?php endif; ?>
	<?php if ( is_wp_error( $saved ) ) : ?><div class="notice notice-warning"><p><?php echo esc_html( $saved->get_error_message() ); ?></p></div><?php elseif ( is_array( $saved ) ) : ?><div class="notice notice-success"><p><?php echo $saved['duplicate'] ? 'همین گزارش قبلاً ذخیره شده است.' : 'گزارش در تاریخچه ذخیره شد.'; ?> <a href="<?php echo esc_url( add_query_arg( array( 'page' => 'jmp-ai-gsc', 'gsc_report_id' => $saved['id'] ), admin_url( 'admin.php' ) ) ); ?>مشاهده نسخه ذخیره‌شده</a></p></div><?php endif; ?>
	<?php if ( $archive ) : ?><div class="notice notice-info"><p>گزارش بایگانی #<?php echo (int) $archive['id']; ?>، ثبت‌شده در <?php echo esc_html( $archive['created_at'] ); ?>. این داده‌ها تازه دریافت نشده‌اند.</p></div><?php endif; ?>
	<?php if ( is_wp_error( $report ) ) : ?><div class="notice notice-error"><p><?php echo esc_html( $report->get_error_message() ); ?></p></div><?php elseif ( is_array( $report ) ) : ?>
		<p>دوره فعلی: <span dir="ltr"><?php echo esc_html( implode( ' — ', $report['periods']['current'] ) ); ?></span> | دوره قبلی: <span dir="ltr"><?php echo esc_html( implode( ' — ', $report['periods']['previous'] ) ); ?></span></p>
		<p>تعداد ردیف دریافتی: فعلی <?php echo (int) $report['current_count']; ?>، قبلی <?php echo (int) $report['previous_count']; ?>. حداکثر <?php echo (int) JMPAI_GSC::ROW_LIMIT; ?> ردیف برتر هر دوره دریافت شده؛ ۱۰۰ مورد اول به ترتیب اولویت نمایش داده می‌شوند. داده بازنگشته صفر محسوب نمی‌شود. اولویت‌ها قواعد پیشنهادی داخلی هستند، نه تشخیص قطعی علت افت.</p>
		<div class="jmpai-module-table"><table class="widefat striped" style="min-width:940px">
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
	</section><section class="jmpai-card"><h2>پایش روزانه و صف پیشنهادی بررسی</h2>
	<?php if ( 'sitekit' === JMPAI_GSC::source() ) : ?><p class="jmpai-hint">در اتصال Site Kit، گزارش فقط با نشست مدیر دریافت می‌شود. برای پایش خودکار نیاز به اتصال مستقیم آماده‌شده توسط مدیر سرویس است.</p><?php else : ?>
	<form method="post"><?php wp_nonce_field( 'jmpai_gsc_monitor' ); ?><label><input type="checkbox" name="monitor_enabled" value="1" <?php checked( JMPAI_GSC_Monitor::enabled() ); ?> /> دریافت و ذخیره گزارش ۲۸ روزه صفحات، روزانه با WP-Cron</label> <button class="jmpai-btn jmpai-btn-ghost" name="jmpai_gsc_monitor" value="1">ذخیره تنظیم پایش</button></form>
	<?php if ( is_wp_error( $monitor_result ) ) : ?><p><?php echo esc_html( $monitor_result->get_error_message() ); ?></p><?php elseif ( true === $monitor_result ) : ?><p>تنظیم ثبت شد.</p><?php endif; ?>
	<?php if ( $monitor_last ) : ?><p>آخرین تلاش: <?php echo esc_html( $monitor_last['time'] ); ?> — <?php echo ! empty( $monitor_last['ok'] ) ? 'موفق' : 'ناموفق؛ اتصال را بررسی کنید'; ?></p><?php endif; ?>
	<?php if ( $suggestions ) : ?><table class="widefat striped"><thead><tr><th>صفحه</th><th>اولویت</th><th>اقدام پیشنهادی</th></tr></thead><tbody><?php foreach ( $suggestions as $item ) : ?><tr><td><?php echo esc_html( $item['key'] ); ?></td><td><?php echo esc_html( $priorities[ $item['priority'] ] ); ?></td><td><?php echo esc_html( $item['action'] ); ?></td></tr><?php endforeach; ?></tbody></table><?php else : ?><p>پیشنهاد اولویت‌دار از آخرین اجرای موفق موجود نیست.</p><?php endif; ?>
	<p>این فهرست حداکثر ۳۰ پیشنهاد از آخرین پایش موفق است؛ صف انتشار یا تولید خودکار نیست. اجرای زمان‌بندی به WP-Cron وابسته است.</p>
	<?php endif; ?>
	</section><section class="jmpai-card"><h2>تاریخچه گزارش‌ها</h2>
	<p>۵۰ گزارش ذخیره‌شده اخیر برای Property فعلی. <?php if ( 'sitekit' === JMPAI_GSC::source() ) : ?> دسترسی حساب فعلی قبل از نمایش بررسی می‌شود.<?php else : ?> مشاهده گزارش بایگانی به درخواست جدید گوگل نیاز ندارد.<?php endif; ?></p>
	<table class="widefat striped"><thead><tr><th>نوع/صفحه</th><th>بازه جاری</th><th>تاریخ ذخیره</th><th>کاربر</th><th>گزارش</th></tr></thead><tbody>
	<?php if ( ! $archives ) : ?><tr><td colspan="5">هنوز گزارشی ذخیره نشده است.</td></tr><?php endif; ?>
	<?php foreach ( $archives as $item ) : ?><tr><td style="overflow-wrap:anywhere"><?php echo esc_html( $item->page_url ?: 'همه صفحات' ); ?></td><td><?php echo esc_html( $item->current_start . ' — ' . $item->current_end . ' (' . $item->window_days . ' روز)' ); ?></td><td><?php echo esc_html( $item->created_at ); ?></td><td><?php echo (int) $item->user_id; ?></td><td><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'jmp-ai-gsc', 'gsc_report_id' => (int) $item->id ), admin_url( 'admin.php' ) ) ); ?>مشاهده</a></td></tr><?php endforeach; ?>
	</tbody></table>
</section>
</div>
