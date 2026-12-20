<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$has_woo = class_exists( 'WooCommerce' );
$last    = JMPAI_Site_Scanner::last_scan();
?>
<div class="jmpai-studio" id="jmpai-studio" dir="rtl">

	<header class="jmpai-header">
		<h1><span class="jmpai-logo">iMP</span> استودیو تولید محتوای هوشمند</h1>
		<div class="jmpai-scan-status">
			<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-scan-btn">
				<span class="dashicons dashicons-search"></span> اسکن سایت
			</button>
			<span class="jmpai-scan-info" id="jmpai-scan-info">
				<?php echo $last ? 'آخرین اسکن: ' . esc_html( $last ) : 'سایت هنوز اسکن نشده'; ?>
			</span>
		</div>
	</header>

	<!-- نوار پیشرفت مراحل -->
	<ol class="jmpai-steps" id="jmpai-steps">
		<li class="active" data-step="1"><span>۱</span> نوع و موضوع</li>
		<li data-step="2"><span>۲</span> تنظیمات</li>
		<li data-step="3"><span>۳</span> لینک هدفمند</li>
		<li data-step="4"><span>۴</span> تصاویر</li>
		<li data-step="5"><span>۵</span> پیش‌نمایش و سئو</li>
		<li data-step="6"><span>۶</span> انتشار</li>
	</ol>

	<form id="jmpai-form" onsubmit="return false;">

	<!-- مرحله ۱: نوع و موضوع -->
	<section class="jmpai-step is-visible" data-panel="1">
		<div class="jmpai-card">
			<label class="jmpai-label">چه چیزی می‌خواهی بسازی؟</label>
			<div class="jmpai-toggle-group" id="jmpai-type">
				<button type="button" class="jmpai-toggle active" data-value="article">📝 مقاله</button>
				<?php if ( $has_woo ) : ?>
				<button type="button" class="jmpai-toggle" data-value="product">🛒 محصول</button>
				<?php endif; ?>
			</div>
			<input type="hidden" name="content_type" id="jmpai-content-type" value="article">

			<label class="jmpai-label">حالت کار</label>
			<div class="jmpai-toggle-group" id="jmpai-mode">
				<button type="button" class="jmpai-toggle active" data-value="easy">⚡ آسان</button>
				<button type="button" class="jmpai-toggle" data-value="advanced">🛠️ پیشرفته</button>
			</div>
			<input type="hidden" name="mode" id="jmpai-mode-val" value="easy">

			<label class="jmpai-label">قالب آماده</label>
			<div class="jmpai-template-grid" id="jmpai-template-grid">
				<?php foreach ( JMPAI_Templates::all() as $key => $tpl ) : ?>
				<button type="button" class="jmpai-template-card<?php echo 'standard' === $key ? ' active' : ''; ?><?php echo ! empty( $tpl['custom'] ) ? ' jmpai-template-custom' : ''; ?>" data-value="<?php echo esc_attr( $key ); ?>" data-type="<?php echo esc_attr( $tpl['type'] ); ?>">
					<span class="jmpai-template-icon"><?php echo esc_html( $tpl['icon'] ); ?></span>
					<span><?php echo esc_html( $tpl['label'] ); ?></span>
					<?php if ( ! empty( $tpl['custom'] ) ) : ?>
					<span class="jmpai-template-del" data-key="<?php echo esc_attr( $key ); ?>" title="حذف قالب">×</span>
					<?php endif; ?>
				</button>
				<?php endforeach; ?>
				<button type="button" class="jmpai-template-card jmpai-template-add" id="jmpai-add-template-btn">
					<span class="jmpai-template-icon">➕</span>
					<span>افزودن قالب دلخواه</span>
				</button>
			</div>
			<input type="hidden" name="template" id="jmpai-template-val" value="standard">

			<label class="jmpai-label">توضیح تکمیلی برای قالب (اختیاری)</label>
			<textarea class="jmpai-input" name="template_note" id="jmpai-template-note" rows="2" placeholder="اگر می‌خواهید برای همین تولید، نکته یا ساختار خاصی به قالب انتخابی اضافه شود اینجا بنویسید؛ مثلاً: جدول مقایسه با سه ستون و یک بخش هزینه‌ها…"></textarea>

			<!-- مودال افزودن قالب سفارشی -->
			<div class="jmpai-modal jmpai-hidden" id="jmpai-template-modal">
				<div class="jmpai-modal-box">
					<h3>افزودن قالب دلخواه</h3>
					<p class="jmpai-hint">نام و توضیح قالب را بنویسید. هوش مصنوعی پرامپت شما را بررسی و به یک «دستور قالب» حرفه‌ای و سازگار با افزونه تبدیل می‌کند، سپس ذخیره می‌شود.</p>
					<label class="jmpai-label">نام قالب</label>
					<input type="text" class="jmpai-input" id="jmpai-tpl-label" placeholder="مثلاً: معرفی خدمات صنعتی">
					<label class="jmpai-label">نوع محتوا</label>
					<select class="jmpai-input" id="jmpai-tpl-type">
						<option value="article">مقاله / صفحه</option>
						<option value="product">محصول ووکامرس</option>
					</select>
					<label class="jmpai-label">توضیح / پرامپت قالب</label>
					<textarea class="jmpai-input" id="jmpai-tpl-prompt" rows="5" placeholder="توضیح دهید این قالب چه ساختاری داشته باشد؛ مثلاً: مقاله‌ای با مقدمه کوتاه، جدول مقایسه، بخش مزایا، پاسخ به ۵ سؤال متداول و جمع‌بندی فروش‌محور…"></textarea>
					<div id="jmpai-tpl-preview" class="jmpai-prompt-item jmpai-hidden" style="margin-top:10px;"></div>
					<div class="jmpai-actions" style="margin-top:14px;">
						<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-tpl-cancel">انصراف</button>
						<button type="button" class="jmpai-btn" id="jmpai-tpl-review">بررسی با هوش مصنوعی</button>
						<button type="button" class="jmpai-btn jmpai-generate jmpai-hidden" id="jmpai-tpl-save">ذخیره قالب</button>
					</div>
				</div>
			</div>

			<label class="jmpai-label">عنوان / موضوع</label>
			<input type="text" class="jmpai-input" name="title" id="jmpai-title" placeholder="عنوان را وارد کنید یا خالی بگذارید و «بهترین پیشنهاد» را بزنید">
			<button type="button" class="jmpai-btn jmpai-btn-suggest" id="jmpai-suggest-btn">
				✨ بهترین پیشنهاد
			</button>

			<div class="jmpai-suggestions" id="jmpai-suggestions"></div>
			<div class="jmpai-dupe-warning" id="jmpai-dupe-warning"></div>
			<div class="jmpai-product-only jmpai-hidden" id="jmpai-product-fields">
				<label class="jmpai-label">قیمت محصول</label>
				<input type="number" min="0" step="0.01" class="jmpai-input" id="jmpai-product-price" name="price" placeholder="قیمت محصول را بدون جداکننده وارد کنید">
				<p class="jmpai-hint">قیمت در ووکامرس به عنوان قیمت اصلی محصول ذخیره می‌شود.</p>
			</div>
		</div>
		<div class="jmpai-actions">
			<button type="button" class="jmpai-btn jmpai-next">بعدی ←</button>
		</div>
	</section>

	<!-- مرحله ۲: تنظیمات -->
	<section class="jmpai-step" data-panel="2">
		<div class="jmpai-card">

			<label class="jmpai-label">طول محتوا</label>
			<div class="jmpai-toggle-group" id="jmpai-length">
				<button type="button" class="jmpai-toggle" data-value="short">کوتاه (۴۵۰ تا ۵۵۰ کلمه)</button>
				<button type="button" class="jmpai-toggle active" data-value="medium">متوسط (۹۰۰ تا ۱۱۰۰ کلمه)</button>
				<button type="button" class="jmpai-toggle" data-value="long">جامع (۱۴۵۰ تا ۱۶۰۰ کلمه)</button>
				<button type="button" class="jmpai-toggle" data-value="custom">انتخابی</button>
			</div>
			<input type="hidden" name="length" id="jmpai-length-val" value="medium">
			<input type="number" class="jmpai-input jmpai-hidden" name="length_custom" id="jmpai-length-custom" placeholder="تعداد کلمه">

			<label class="jmpai-label">هدف محتوا</label>
			<div class="jmpai-toggle-group" id="jmpai-goal">
				<button type="button" class="jmpai-toggle active" data-value="general">عمومی</button>
				<button type="button" class="jmpai-toggle" data-value="technical">فنی و جامع</button>
				<button type="button" class="jmpai-toggle" data-value="commercial">تجاری/بازاریابی</button>
			</div>
			<input type="hidden" name="goal" id="jmpai-goal-val" value="general">

			<div class="jmpai-checks">
				<label><input type="checkbox" name="want_table" checked> جدول / مقایسه</label>
				<label><input type="checkbox" name="want_specs" checked> اطلاعات فنی</label>
				<label><input type="checkbox" name="want_proscons" checked> مزایا و معایب</label>
				<label><input type="checkbox" name="want_faq" id="jmpai-want-faq" checked> پرسش‌های متداول توسط هوش مصنوعی</label>
			</div>

			<!-- فقط پیشرفته -->
			<div class="jmpai-advanced-only jmpai-hidden">
				<label class="jmpai-label">حتماً در محتوا باشد</label>
				<textarea class="jmpai-input" name="must_include" rows="2" placeholder="نکات اجباری…"></textarea>

				<label class="jmpai-label">حتماً نباید در محتوا باشد</label>
				<textarea class="jmpai-input" name="must_exclude" rows="2" placeholder="موارد ممنوع…"></textarea>

				<label class="jmpai-label">پرسش‌های متداول دلخواه کاربر (هر خط یک سؤال)</label>
				<textarea class="jmpai-input" name="user_faqs" rows="3" placeholder="در حالت پیشرفته می‌توانید سؤال‌های خودتان را هم اضافه کنید؛ هوش مصنوعی به آن‌ها پاسخ می‌دهد…"></textarea>

				<label class="jmpai-label">تعداد تصاویر (پرامپت توسط هوش مصنوعی)</label>
				<input type="number" class="jmpai-input" name="image_count" id="jmpai-image-count" value="2" min="2" max="8">

				<label class="jmpai-check-single"><input type="checkbox" name="auto_link" id="jmpai-auto-link" value="1" checked> لینک‌دهی داخلی خودکار (بر اساس محتوای موجود سایت). اگر خاموش کنید فقط لینک‌های دستی/هدفمند شما اعمال می‌شود.</label>

				<div id="jmpai-jet-pt-wrap" class="jmpai-hidden">
					<label class="jmpai-label">فیلدهای سفارشی JetEngine</label>
					<select class="jmpai-input" id="jmpai-jet-post-type">
						<option value="">— بدون فیلد سفارشی —</option>
					</select>
					<p class="jmpai-hint">اگر نوعی را انتخاب کنید، هوش مصنوعی فیلدهای سفارشی آن را هم پر می‌کند و قبل از انتشار می‌توانید در مرحله پیش‌نمایش اصلاحشان کنید.</p>
					<p style="margin:8px 0 0;">
						<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-jet-discover">🔎 کشف فیلدها با هوش مصنوعی</button>
						<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-hidden" id="jmpai-jet-clear">پاک کردن فیلدهای کشف‌شده</button>
					</p>
					<p class="jmpai-hint">اگر فیلدهای شما در فهرست بالا پیدا نشد (به‌دلیل تفاوت ساختار نسخه‌های JetEngine)، این دکمه ساختار تنظیمات را به هوش مصنوعی می‌دهد تا فیلدها را استخراج و سازگار کند. نتیجه ذخیره می‌شود و فقط یک‌بار لازم است.</p>
					<div id="jmpai-jet-discover-result" class="jmpai-hint"></div>
				</div>

				<?php if ( defined( 'ELEMENTOR_VERSION' ) ) : ?>
				<label class="jmpai-check-single"><input type="checkbox" name="use_elementor" id="jmpai-use-elementor" value="1" checked> تبدیل خروجی به ساختار قابل ویرایش المنتور (قالب و هدر/فوتر سایت حفظ می‌شود)</label>
				<?php endif; ?>
			</div>
		</div>
		<div class="jmpai-actions">
			<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-prev">→ قبلی</button>
			<button type="button" class="jmpai-btn jmpai-next">بعدی ←</button>
		</div>
	</section>

	<!-- مرحله ۳: لینک هدفمند -->
	<section class="jmpai-step" data-panel="3">
		<div class="jmpai-card">
			<p class="jmpai-hint">محتوای سایت را جستجو و انتخاب کنید. برای هر مورد انتخاب‌شده، در محتوای تولیدی یک پاراگراف مرتبط با لینک هدفمند ساخته می‌شود.</p>

			<div class="jmpai-tabs" id="jmpai-link-tabs">
				<button type="button" class="jmpai-tab active" data-tab="post">📝 مقالات</button>
				<button type="button" class="jmpai-tab" data-tab="page">📄 برگه‌ها</button>
				<?php if ( $has_woo ) : ?>
				<button type="button" class="jmpai-tab" data-tab="product">🛒 محصولات</button>
				<?php endif; ?>
				<button type="button" class="jmpai-tab" data-tab="category">🗂️ دسته‌بندی‌ها</button>
			</div>

			<div class="jmpai-search-row">
				<input type="text" class="jmpai-input" id="jmpai-link-search" placeholder="جستجو… (خالی = جدیدترین‌ها)">
				<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-link-search-btn">جستجو</button>
			</div>

			<div class="jmpai-link-results" id="jmpai-link-results">
				<p class="jmpai-hint">برای شروع جستجو کنید یا دکمه جستجو را با فیلد خالی بزنید.</p>
			</div>

			<div class="jmpai-selected-links" id="jmpai-selected-links">
				<h4>انتخاب‌شده‌ها (<span id="jmpai-selected-count">0</span>)</h4>
				<div id="jmpai-selected-chips"></div>
			</div>
		</div>
		<div class="jmpai-actions">
			<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-prev">→ قبلی</button>
			<button type="button" class="jmpai-btn jmpai-next">بعدی ←</button>
		</div>
	</section>

	<!-- مرحله ۴: تصاویر کاربر و پرامپت تصویر -->
	<section class="jmpai-step" data-panel="4">
		<div class="jmpai-card">
			<h3>🖼️ پرامپت و آپلود تصاویر</h3>
			<p class="jmpai-hint">بعد از تولید محتوا، هوش مصنوعی بر اساس متن نهایی پرامپت‌های اختصاصی تصویر را همین‌جا می‌دهد. تصویر اول هم تصویر شاخص است و هم در ابتدای محتوا درج می‌شود.</p>
			<div class="jmpai-image-prompts" id="jmpai-step-image-prompts"></div>
			<h4>تصاویر انتخاب‌شده برای این محتوا</h4>
			<div class="jmpai-image-toolbar">
				<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-add-gallery-images">+ انتخاب چند تصویر برای گالری محصول / مقاله</button>
				<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-ai-all-images">✨ ساخت نام و ALT تصاویر با هوش مصنوعی</button>
			</div>
			<p class="jmpai-hint">برای هر تصویر می‌توانید نقش «شاخص»، «داخل محتوا» یا «گالری» انتخاب کنید. نام و ALT پیشنهادی AI با مشاهده نسخه کوچک تصویر (در صورت مجاز بودن دسترسی مرورگر) و موضوع محتوا ساخته می‌شود؛ اگر تصویر قابل خواندن نباشد از مشخصات رسانه استفاده می‌کند. پیش از انتشار قابل ویرایش است.</p>
			<div class="jmpai-selected-final-images" id="jmpai-selected-final-images"><p class="jmpai-hint">هنوز تصویری انتخاب نشده است. تصویر اول به عنوان تصویر شاخص ذخیره می‌شود.</p></div>
			<p class="jmpai-hint jmpai-hidden" id="jmpai-gallery-hint" style="background:#eef6ff;border:1px solid #cfe2ff;border-radius:8px;padding:8px 10px;"></p>
		</div>

		<div class="jmpai-actions">
			<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-prev">→ قبلی</button>
			<button type="button" class="jmpai-btn jmpai-generate" id="jmpai-generate-btn">تولید محتوا ✨</button>
		</div>
	</section>

	<!-- مرحله ۵: پیش‌نمایش و سئو -->
	<section class="jmpai-step" data-panel="5">
		<div class="jmpai-preview-grid">
			<div class="jmpai-card jmpai-preview-card">
				<label class="jmpai-label">عنوان نهایی (قابل ویرایش)</label>
				<input type="text" class="jmpai-input" id="jmpai-final-title">
				<label class="jmpai-label">چکیده محتوا (Excerpt)</label>
				<textarea class="jmpai-input" id="jmpai-final-excerpt" rows="3" maxlength="300"></textarea>
				<label class="jmpai-label">محتوا (قابل ویرایش)</label>
				<div class="jmpai-editable" id="jmpai-final-content" contenteditable="true"></div>

				<div id="jmpai-jet-wrap" class="jmpai-hidden" style="margin-top:18px;">
					<label class="jmpai-label">فیلدهای سفارشی JetEngine (قابل ویرایش)</label>
					<p class="jmpai-hint">این مقادیر توسط هوش مصنوعی پیشنهاد شده‌اند. قبل از انتشار بررسی و در صورت نیاز اصلاح کنید. فیلدهای خالی ذخیره نمی‌شوند.</p>
					<div id="jmpai-jet-fields"></div>
				</div>
			</div>
			<aside class="jmpai-card jmpai-score-card">
				<h3>امتیاز AI-SEO</h3>
				<div class="jmpai-score-ring" id="jmpai-score-ring"><span id="jmpai-score-num">0</span></div>
				<ul class="jmpai-score-list" id="jmpai-score-list"></ul>
				<div class="jmpai-score-reasons jmpai-hidden" id="jmpai-score-reasons"></div>
				<hr>
				<h4>یواست</h4>
				<label class="jmpai-label-sm">عنوان سئو (Yoast)</label>
				<input type="text" class="jmpai-input" id="jmpai-seo-title">
				<label class="jmpai-label-sm">کلمه کلیدی کانونی</label>
				<input type="text" class="jmpai-input" id="jmpai-focus-kw">
				<label class="jmpai-label-sm">عبارت‌های کلیدی مرتبط (هر خط یک مورد)</label>
				<textarea class="jmpai-input" id="jmpai-related-keywords" rows="5"></textarea>
				<label class="jmpai-label-sm">مترادف‌های عبارت کلیدی (هر خط یک مورد)</label>
				<textarea class="jmpai-input" id="jmpai-keyword-synonyms" rows="3"></textarea>
				<label class="jmpai-label-sm">توضیحات متا</label>
				<textarea class="jmpai-input" id="jmpai-meta-desc" rows="3"></textarea>
				<label class="jmpai-label-sm">نامک کوتاه و خوانا (slug)</label>
				<input type="text" class="jmpai-input" id="jmpai-slug">
				<label class="jmpai-label-sm">عنوان شبکه‌های اجتماعی</label>
				<input type="text" class="jmpai-input" id="jmpai-social-title">
				<label class="jmpai-label-sm">توضیحات شبکه‌های اجتماعی</label>
				<textarea class="jmpai-input" id="jmpai-social-desc" rows="3"></textarea>
			</aside>
		</div>

		<div class="jmpai-actions">
			<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-prev">→ قبلی</button>
			<button type="button" class="jmpai-btn jmpai-next">مرحله انتشار ←</button>
			<button type="button" class="jmpai-btn jmpai-generate jmpai-open-schedule">🕒 ارسال زمان‌بندی‌شده</button>
		</div>
	</section>

	<!-- مرحله ۶: انتشار -->
	<section class="jmpai-step" data-panel="6">
		<div class="jmpai-card jmpai-publish-card">
			<h3>محتوا آماده است 🎉</h3>
			<div class="jmpai-category-box">
				<p class="jmpai-hint" id="jmpai-ai-category-suggestion">پیشنهاد دسته‌بندی بعد از تولید محتوا نمایش داده می‌شود.</p>
				<label class="jmpai-label">دسته‌بندی قبل از انتشار</label>
				<select id="jmpai-category-select" class="jmpai-input" multiple size="6"></select>
				<label class="jmpai-label-sm">یا دسته‌بندی جدید ایجاد کن</label>
				<input type="text" id="jmpai-create-category" class="jmpai-input" placeholder="نام دسته‌بندی جدید؛ اگر خالی بماند ایجاد نمی‌شود">
			</div>
			<div class="jmpai-schedule-box" style="margin-top:16px;">
				<p class="jmpai-hint">برای انتشار در تاریخ مشخص، روی «ارسال زمان‌بندی‌شده» بزنید و زمان انتشار را وارد کنید. محتوا همین حالا کامل به صف انتشار می‌رود و فقط در زمان انتخاب‌شده منتشر می‌شود.</p>
				<input type="hidden" id="jmpai-scheduled-at" value="">
			</div>
			<p class="jmpai-hint">توجه: «انتشار لحظه‌ای» در استودیو یک نوشته جدید می‌سازد؛ برای اصلاح نوشته فعلی از منوی «آپدیت محتوا» و دکمه «ذخیره تغییرات در همین محتوا» استفاده کنید.</p>
			<div class="jmpai-publish-actions">
				<button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-save-draft">💾 ذخیره پیش‌نویس</button>
				<button type="button" class="jmpai-btn" id="jmpai-publish">🚀 انتشار لحظه‌ای</button>
				<button type="button" class="jmpai-btn jmpai-generate jmpai-open-schedule" id="jmpai-schedule-send">🕒 ارسال زمان‌بندی‌شده</button>
			</div>
			<div class="jmpai-result" id="jmpai-result"></div>
		</div>
	</section>

	</form>


	<!-- مودال انتشار زمان‌بندی‌شده -->
	<div class="jmpai-modal" id="jmpai-schedule-modal" aria-hidden="true">
		<div class="jmpai-modal-backdrop jmpai-schedule-cancel"></div>
		<div class="jmpai-modal-box" role="dialog" aria-modal="true" aria-labelledby="jmpai-schedule-title">
			<h3 id="jmpai-schedule-title">🕒 ارسال زمان‌بندی‌شده</h3>
			<p class="jmpai-hint">مقاله/محصول تولیدشده با همین محتوا، لینک‌دهی داخلی، متا، FAQ، دسته‌بندی و تصاویر آماده می‌شود و در زمان انتخاب‌شده منتشر خواهد شد.</p>
			<label class="jmpai-label">تاریخ و ساعت انتشار</label>
			<input type="datetime-local" id="jmpai-schedule-modal-at" class="jmpai-input">
			<div class="jmpai-modal-actions">
				<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-schedule-cancel">انصراف</button>
				<button type="button" class="jmpai-btn jmpai-generate" id="jmpai-schedule-confirm">تأیید و ارسال به صف</button>
			</div>
		</div>
	</div>

	<!-- لایه بارگذاری متحرک -->
	<div class="jmpai-loader" id="jmpai-loader">
		<div class="jmpai-loader-box jmpai-loader-pro">
			<div class="jmpai-spinner"></div>
			<p id="jmpai-loader-text">در حال پردازش…</p>
			<div class="jmpai-progress-track"><i id="jmpai-progress-bar"></i></div>
			<div class="jmpai-progress-percent" id="jmpai-progress-percent">۰٪</div>
			<ul class="jmpai-live-steps" id="jmpai-live-steps"></ul>
		</div>
	</div>
</div>
