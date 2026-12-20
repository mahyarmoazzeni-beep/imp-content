<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap jmpai-studio jmpai-cluster-page" dir="rtl">
	<h1>🌐 خوشه محتوایی (Hub & Spoke)</h1>
	<div class="jmpai-card">
		<p class="jmpai-hint">یک موضوع کلی وارد کنید. هوش مصنوعی یک مقاله مادر و ۵ مقاله مکمل با لینک‌سازی متقابل پیشنهاد می‌دهد. پس از تأیید، همه به صف تولید اضافه می‌شوند.</p>
		<label class="jmpai-label">موضوع خوشه</label>
		<input type="text" class="jmpai-input" id="jmpai-cluster-topic" placeholder="مثلاً: کوره القایی ذوب فلزات">
		<button type="button" class="jmpai-btn jmpai-btn-suggest" id="jmpai-cluster-plan-btn" style="margin-top:12px;">✨ طراحی نقشه خوشه</button>
	</div>

	<div id="jmpai-cluster-plan" class="jmpai-card jmpai-hidden" style="margin-top:18px;">
		<h3>نقشه پیشنهادی (قابل ویرایش)</h3>
		<label class="jmpai-label">مقاله مادر</label>
		<input type="text" class="jmpai-input" id="jmpai-cluster-mother">
		<label class="jmpai-label">مقالات مکمل</label>
		<div id="jmpai-cluster-spokes"></div>
		<div style="display:flex;gap:14px;margin-top:14px;flex-wrap:wrap;">
			<div style="flex:1;min-width:200px;">
				<label class="jmpai-label">دسته‌بندی</label>
				<input type="text" class="jmpai-input" id="jmpai-cluster-cat">
			</div>
			<div style="flex:1;min-width:200px;">
				<label class="jmpai-label">تگ‌ها (با کاما)</label>
				<input type="text" class="jmpai-input" id="jmpai-cluster-tags">
			</div>
		</div>
		<button type="button" class="jmpai-btn jmpai-generate" id="jmpai-cluster-enqueue-btn" style="margin-top:16px;">🚀 افزودن کل خوشه به صف تولید</button>
		<div id="jmpai-cluster-result" class="jmpai-result"></div>
	</div>

	<div class="jmpai-loader" id="jmpai-loader">
		<div class="jmpai-loader-box"><div class="jmpai-spinner"></div><p id="jmpai-loader-text">در حال پردازش…</p></div>
	</div>
</div>
