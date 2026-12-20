<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap jmpai-history-page" dir="rtl">
	<h1>تاریخچه تولیدات</h1>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr><th>#</th><th>عنوان</th><th>نوع</th><th>امتیاز سئو</th><th>وضعیت</th><th>پست</th><th>زمان</th></tr>
		</thead>
		<tbody>
			<?php if ( empty( $history ) ) : ?>
				<tr><td colspan="7">هنوز محتوایی تولید نشده است.</td></tr>
			<?php else : ?>
				<?php foreach ( $history as $h ) : ?>
				<tr>
					<td><?php echo (int) $h->id; ?></td>
					<td><?php echo esc_html( $h->title ); ?></td>
					<td><?php echo 'product' === $h->content_type ? 'محصول' : 'مقاله'; ?></td>
					<td><strong style="color:<?php echo $h->seo_score >= 70 ? '#1a7f37' : ( $h->seo_score >= 40 ? '#bf8700' : '#b32d2e' ); ?>"><?php echo (int) $h->seo_score; ?></strong>/100</td>
					<td><?php echo esc_html( $h->status ); ?></td>
					<td><?php echo $h->post_id ? '<a href="' . esc_url( get_edit_post_link( $h->post_id ) ) . '">ویرایش</a>' : '—'; ?></td>
					<td><?php echo esc_html( $h->created_at ); ?></td>
				</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
</div>
