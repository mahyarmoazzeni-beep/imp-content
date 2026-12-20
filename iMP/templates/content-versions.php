<?php if ( ! defined( 'ABSPATH' ) ) { exit; }
$labels = array( 'pending' => 'ناتمام؛ نیازمند بررسی', 'changed' => 'تغییر ثبت‌شده', 'unchanged' => 'بدون تغییر در فیلدهای بررسی‌شده', 'failed' => 'عملیات ناموفق؛ احتمال تغییر جزئی' );
$fields = array( 'title' => 'عنوان', 'content' => 'متن اصلی / توضیحات دسته', 'excerpt' => 'چکیده' );
$display = function( $data, $field ) { if ( ! array_key_exists( $field, $data ) ) { return '—'; } return is_scalar( $data[ $field ] ) ? (string) $data[ $field ] : wp_json_encode( $data[ $field ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ); };
?>
<div class="wrap jmpai-studio jmpai-module" dir="rtl">
	<header class="jmpai-header"><h1><span class="jmpai-logo">iMP</span> نسخه‌های محتوا</h1></header><section class="jmpai-card">
	<details><summary>وضعیت ساختار دیتابیس</summary><p>نسخه ساختار: <?php echo esc_html( get_option( 'jmpai_db_version', '—' ) ); ?></p><ul><?php foreach ( $db_checks as $key => $exists ) : ?><li><?php echo esc_html( $key . ' — ' . ( $exists ? 'موجود' : 'پیدا نشد' ) ); ?></li><?php endforeach; ?></ul></details><p>تاریخچه ۵۰ عملیات اخیر بهینه‌ساز. مقایسه بر اساس داده ذخیره‌شده است؛ تغییرات فایل رسانه، داده‌های Elementor و همه فیلدهای جانبی در این نسخه پوشش کامل ندارند. این بخش فقط خواندنی است.</p>
	<?php if ( $selected && ! $version ) : ?><div class="notice notice-warning"><p>این نسخه پیدا نشد یا اجازه مشاهده آن را ندارید.</p></div><?php endif; ?>
	<?php if ( $version ) :
		$before = json_decode( $version->before_json, true );
		$after = json_decode( $version->after_json ?? '', true );
		$before = is_array( $before ) ? $before : array();
		$compare = is_array( $after );
		$after = $compare ? $after : array();
		$keys = $compare ? JMPAI_Content_Versions::changed_fields( $before, $after ) : array_keys( $before ); ?>
		<h2>عملیات #<?php echo (int) $version->id; ?> — <?php echo esc_html( $labels[ $version->status ] ?? $version->status ); ?></h2>
		<?php if ( ! $compare ) : ?><p>نسخه بعد موجود نیست. پیش از هر تلاش مجدد، محتوای فعلی را بررسی کنید.</p><?php endif; ?>
		<?php if ( ! $keys ) : ?><p>هیچ تفاوتی در فیلدهای ثبت‌شده مشاهده نشد.</p><?php endif; ?>
		<?php foreach ( $keys as $key ) : ?>
			<details open class="jmpai-version-detail">
				<summary><strong><?php echo esc_html( $fields[ $key ] ?? $key ); ?></strong></summary>
				<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:12px;margin-top:12px">
					<div><label><strong>قبل</strong><textarea readonly rows="8" style="width:100%;display:block" spellcheck="false"><?php echo esc_textarea( $display( $before, $key ) ); ?></textarea></label></div>
					<div><label><strong>بعد</strong><textarea readonly rows="8" style="width:100%;display:block" spellcheck="false"><?php echo esc_textarea( $compare ? $display( $after, $key ) : 'ثبت نشده' ); ?></textarea></label></div>
				</div>
			</details>
		<?php endforeach; ?>
	<?php endif; ?>
	<div class="jmpai-module-table"><table class="wp-list-table widefat striped">
		<thead><tr><th>شناسه عملیات</th><th>نوع و شناسه محتوا</th><th>کاربر</th><th>وضعیت</th><th>زمان</th><th>جزئیات</th></tr></thead>
		<tbody>
		<?php if ( empty( $versions ) ) : ?><tr><td colspan="6">هنوز عملیات قابل مشاهده‌ای ثبت نشده است.</td></tr><?php endif; ?>
		<?php foreach ( $versions as $row ) : ?>
			<tr><td><?php echo (int) $row->id; ?></td><td><?php echo esc_html( ( 'category' === $row->target_type ? 'دسته‌بندی' : 'نوشته/محصول' ) . ' #' . $row->target_id ); ?></td><td><?php echo (int) $row->user_id; ?></td><td><?php echo esc_html( $labels[ $row->status ] ?? $row->status ); ?></td><td><?php echo esc_html( $row->created_at ); ?></td><td><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'jmp-ai-content-versions', 'version_id' => (int) $row->id ), admin_url( 'admin.php' ) ) ); ?>">مقایسه قبل و بعد</a></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
</section>
</div>
