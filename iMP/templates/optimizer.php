<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$has_woo = class_exists( 'WooCommerce' ) || post_type_exists( 'product' );
?>
<div class="wrap jmpai-studio jmpai-optimizer-page" dir="rtl">
	<h1>♻️ آپدیت و ارزیابی محتوای سایت</h1>
	<div class="jmpai-card">
		<p class="jmpai-hint">نوع محتوا را انتخاب و فهرست را بارگذاری کنید. سپس یک مورد را برای تحلیل انتخاب کنید تا پیشنهادهای جامع بهبود سئو (عنوان، موضوع، متا، محتوای تکمیلی، جدول، FAQ، لینک داخلی، کلمات کلیدی) دریافت و انتخابی اعمال کنید. این تحلیل شامل چکیده محتوا، چیدمان/ساختار، تکمیل اطلاعات کاربردی، FAQ و ALT تصاویر است.</p>

		<div class="jmpai-search-box jmpai-opt-search-box" style="background:#fff7ed;border:1px solid #fed7aa;border-radius:14px;padding:14px;margin:14px 0;">
			<label class="jmpai-label" for="jmpai-opt-search" style="font-weight:700;display:block;margin-bottom:8px;">🔎 جستجو در محتوا</label>
			<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
				<input type="search" class="jmpai-input" id="jmpai-opt-search" placeholder="نام مقاله، محصول، برگه یا دسته‌بندی را وارد کنید…" style="max-width:520px;min-width:280px;">
				<button type="button" class="jmpai-btn jmpai-generate" id="jmpai-opt-search-btn">جستجو</button>
				<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-clear-search">نمایش همه</button>
			</div>
			<p class="jmpai-hint" style="margin:8px 0 0;">برای جستجو در همه مقاله‌ها، محصولات، برگه‌ها و دسته‌بندی‌ها تب «همه موارد» را انتخاب کنید.</p>
		</div>

		<div class="jmpai-tabs" id="jmpai-opt-tabs">
			<button type="button" class="jmpai-tab active" data-type="post">📝 مقالات</button>
			<button type="button" class="jmpai-tab" data-type="all">🔎 همه موارد</button>
			<button type="button" class="jmpai-tab" data-type="page">📄 برگه‌ها</button>
			<?php if ( $has_woo ) : ?>
			<button type="button" class="jmpai-tab" data-type="product">🛒 محصولات</button>
			<?php endif; ?>
			<button type="button" class="jmpai-tab" data-type="category">🏷️ دسته‌بندی‌ها</button>
		</div>

		<div class="jmpai-opt-toolbar">
			<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-load">بارگذاری فهرست</button>
			<label class="jmpai-opt-per-page">تعداد در هر صفحه
				<select id="jmpai-opt-per-page">
					<option value="20" selected>۲۰</option>
					<option value="40">۴۰</option>
					<option value="60">۶۰</option>
					<option value="100">۱۰۰</option>
				</select>
			</label>
			<span id="jmpai-opt-count" class="jmpai-hint"></span>
		</div>
		<table class="wp-list-table widefat fixed striped" style="margin-top:14px;">
			<thead><tr><th>عنوان</th><th>نوع</th><th>کلمات</th><th>آخرین ویرایش</th><th>بررسی اولیه سئو</th><th>عملیات</th></tr></thead>
			<tbody id="jmpai-opt-body"><tr><td colspan="6">در حال بارگذاری فهرست…</td></tr></tbody>
		</table>
		<div class="jmpai-pagination" id="jmpai-opt-pagination" style="margin-top:14px;display:none;gap:8px;align-items:center;flex-wrap:wrap;">
			<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-prev">‹ قبلی</button>
			<span id="jmpai-opt-page-info" class="jmpai-hint"></span>
			<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-next">بعدی ›</button>
		</div>
	</div>

	<div id="jmpai-opt-progress" class="jmpai-card jmpai-hidden jmpai-opt-progress" role="status" aria-live="polite">
		<div class="jmpai-opt-progress-head"><div class="jmpai-spinner"></div><div><strong id="jmpai-opt-progress-title">تحلیل محتوا</strong><p id="jmpai-opt-progress-detail"></p></div><b id="jmpai-opt-elapsed"></b></div>
		<div class="jmpai-opt-progress-track"><span></span></div>
		<div class="jmpai-opt-steps"><span>خواندن و ارزیابی محتوا</span><span>تحلیل هوش مصنوعی</span><span>بازبینی پیشنهادها</span></div>
	</div>
	<div id="jmpai-opt-analysis" class="jmpai-card jmpai-hidden" style="margin-top:18px;">
		<h3>گزارش تحلیل و پیشنهادهای بهبود</h3>
		<section id="jmpai-opt-seo-audit" class="jmpai-opt-seo-audit jmpai-hidden">
			<h3>ارزیابی سئو، ساختار و کیفیت محتوا</h3>
			<p class="jmpai-hint" id="jmpai-opt-audit-scope"></p>
			<div id="jmpai-opt-audit-metrics" class="jmpai-opt-metrics"></div>
			<h4>یافته‌های قابل مشاهده</h4><div id="jmpai-opt-audit-findings"></div>
			<h4>اقدامات پیشنهادی برای بهبود محتوا</h4><div id="jmpai-opt-recommendations"></div>
		</section>
		<div id="jmpai-opt-notes" class="jmpai-hint"></div>

		<div class="jmpai-opt-field" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px;margin:12px 0;">
			<label class="jmpai-label">اگر هوش مصنوعی موضوع/محصول را اشتباه تشخیص داد، توضیح درست را وارد کنید</label>
			<textarea class="jmpai-input" id="jmpai-opt-user-context" rows="3" placeholder="مثلاً: این صفحه درباره کفش رانینگ مردانه برای دویدن روزانه است، نه کفش طبی. بر اساس این توضیح دوباره تحلیل کن."></textarea>
			<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-reanalyze" style="margin-top:8px;">🔄 تحلیل مجدد با توضیح من</button>
		</div>

		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-title"> عنوان بهتر</label>
			<input type="text" class="jmpai-input" id="jmpai-opt-title">
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-topic"> موضوع/زاویه بهتر</label>
			<input type="text" class="jmpai-input" id="jmpai-opt-topic">
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-meta"> توضیحات متای بهتر</label>
			<textarea class="jmpai-input" id="jmpai-opt-meta" rows="2"></textarea>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-excerpt"> چکیده/خلاصه محتوا</label>
			<textarea class="jmpai-input" id="jmpai-opt-excerpt" rows="2" placeholder="چکیده کوتاه برای excerpt و متای کمکی…"></textarea>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-layout"> بهبود چیدمان و ساختار محتوا</label>
			<div id="jmpai-opt-layout" class="jmpai-prompt-item"></div>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-content"> افزودن محتوای تکمیلی به متن</label>
			<p class="jmpai-hint">این متن، محتوای تکمیلی است و در ادامه متن فعلی درج می‌شود. می‌توانید قبل از ذخیره آن را مستقیم ویرایش کنید؛ تیک این گزینه باید فعال باشد.</p>
			<div id="jmpai-opt-content" class="jmpai-prompt-item" contenteditable="true" role="textbox" aria-label="ویرایش محتوای تکمیلی"></div>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-faq"> افزودن FAQ جدید</label>
			<div id="jmpai-opt-faq" class="jmpai-prompt-item"></div>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-links" checked> افزودن لینک‌های داخلی پیشنهادی هوش مصنوعی</label>
			<div id="jmpai-opt-links" class="jmpai-prompt-item"></div>
		</div>

		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-manual-links" checked> افزودن لینک‌های دستی (انتخاب خودم)</label>
			<div class="jmpai-prompt-item" id="jmpai-opt-manual-box" style="background:#f8fafc;border:1px solid #e2e8f0;">
				<p class="jmpai-hint">محتوای سایت را جستجو کنید و صفحه/محصول/مقاله/دسته‌بندی را برای لینک‌دهی هدفمند انتخاب کنید. این لینک‌ها مستقیماً به انتهای محتوا افزوده می‌شوند.</p>
				<div class="jmpai-tabs" id="jmpai-opt-link-tabs">
					<button type="button" class="jmpai-tab active" data-tab="post">📝 مقالات</button>
					<button type="button" class="jmpai-tab" data-tab="page">📄 برگه‌ها</button>
					<?php if ( class_exists( 'WooCommerce' ) ) : ?>
					<button type="button" class="jmpai-tab" data-tab="product">🛒 محصولات</button>
					<?php endif; ?>
					<button type="button" class="jmpai-tab" data-tab="category">🗂️ دسته‌بندی‌ها</button>
				</div>
				<div class="jmpai-search-row" style="display:flex;gap:8px;margin:8px 0;">
					<input type="text" class="jmpai-input" id="jmpai-opt-link-search" placeholder="جستجو…" style="flex:1;">
					<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-link-search-btn">جستجو</button>
				</div>
				<div id="jmpai-opt-link-results" class="jmpai-link-results"></div>
				<div class="jmpai-selected-links" style="margin-top:10px;">
					<strong>انتخاب‌شده‌ها (<span id="jmpai-opt-selected-count">0</span>)</strong>
					<div id="jmpai-opt-selected-chips"></div>
				</div>
			</div>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-table"> افزودن جدول/مقایسه</label>
			<p class="jmpai-hint">جدول پیشنهادی در همین قسمت قابل ویرایش است؛ ویرایش‌های شما ذخیره خواهند شد.</p>
			<div id="jmpai-opt-table" class="jmpai-prompt-item" contenteditable="true" role="textbox" aria-label="ویرایش جدول پیشنهادی"></div>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-keywords"> افزودن کلمات کلیدی مرتبط (یواست)</label>
			<div id="jmpai-opt-keywords" class="jmpai-prompt-item"></div>
		</div>
		<div class="jmpai-opt-field">
			<label><input type="checkbox" id="jmpai-opt-use-image-alts"> تولید/اصلاح ALT تصاویر</label>
			<div id="jmpai-opt-image-alts" class="jmpai-prompt-item"></div>
			<div class="jmpai-prompt-item" id="jmpai-opt-image-add-box" style="margin-top:12px;background:#f8fafc;border:1px solid #e2e8f0;">
				<strong>افزودن تصویر به همین محتوا</strong>
				<p class="jmpai-hint">می‌توانید تصویر جدید آپلود کنید یا از کتابخانه رسانه انتخاب کنید؛ سپس تصویر شاخص، درج داخل متن و برای محصول افزودن به گالری را تعیین کنید.</p>
				<div class="jmpai-image-toolbar">
					<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-add-images">+ انتخاب یا آپلود چند تصویر</button>
					<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-ai-images">✨ ساخت نام و ALT تصاویر با هوش مصنوعی</button>
				</div>
				<p class="jmpai-hint">برای محصول: گالری رسمی ووکامرس؛ برای مقاله: گالری داخل نوشته یا ویجت قابل ویرایش Elementor. نام و ALT تصاویر بعد از پیشنهاد AI قابل اصلاح هستند. اگر تصویر از مرورگر قابل خواندن باشد، AI خود تصویر را هم بررسی می‌کند؛ در غیر این صورت از موضوع و اطلاعات رسانه استفاده می‌کند.</p>
				<div id="jmpai-opt-added-images"></div>
			</div>
		</div>

		<button type="button" class="jmpai-btn jmpai-generate" id="jmpai-opt-apply-btn" style="margin-top:16px;">ذخیره تغییرات در همین محتوا</button>
		<div id="jmpai-opt-result" class="jmpai-result"></div>
	</div>

	<div class="jmpai-loader" id="jmpai-loader">
		<div class="jmpai-loader-box"><div class="jmpai-spinner"></div><p id="jmpai-loader-text">در حال پردازش…</p></div>
	</div>
</div>
