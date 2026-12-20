<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap jmpai-studio jmpai-strategy-page" dir="rtl">
	<h1>📊 استراتژی محتوایی سایت</h1>
	<div class="jmpai-card">
		<p class="jmpai-hint">کل سایت اسکن و تحلیل می‌شود تا شکاف‌های محتوایی، توضیحات ضعیف، نوشته‌های نیازمند آپدیت و خوشه‌های پیشنهادی شناسایی شوند.</p>
		<button type="button" class="jmpai-btn jmpai-btn-suggest" id="jmpai-strategy-btn">🔍 تحلیل استراتژی سایت</button>
	</div>

	<div id="jmpai-strategy-result" class="jmpai-hidden" style="margin-top:18px;">
		<div class="jmpai-card" id="jmpai-strategy-stats" style="margin-bottom:16px;"></div>
		<div class="jmpai-strategy-grid">
			<div class="jmpai-card"><h3>🕳️ شکاف‌های محتوایی</h3><ul id="jmpai-strat-gaps"></ul></div>
			<div class="jmpai-card"><h3>📝 توضیحات ضعیف</h3><ul id="jmpai-strat-weak"></ul></div>
			<div class="jmpai-card"><h3>♻️ نیازمند آپدیت</h3><ul id="jmpai-strat-update"></ul></div>
			<div class="jmpai-card"><h3>🌐 خوشه‌های پیشنهادی</h3><ul id="jmpai-strat-clusters"></ul></div>
		</div>
		<div class="jmpai-card" style="margin-top:16px;border:2px solid var(--jmp-primary2);">
			<h3>🎯 اقدامات اولویت‌دار</h3>
			<ol id="jmpai-strat-actions"></ol>
		</div>
	</div>

	<div class="jmpai-loader" id="jmpai-loader">
		<div class="jmpai-loader-box"><div class="jmpai-spinner"></div><p id="jmpai-loader-text">در حال تحلیل سایت…</p></div>
	</div>
</div>
