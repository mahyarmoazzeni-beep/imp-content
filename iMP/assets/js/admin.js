/* iMP — admin.js | طراحی: امید قدسی زاده — Promptall.ir */
(function ($) {
	'use strict';

	var state = {
		step: 1,
		userImages: [],   // data-uris برای تحلیل AI
		generated: null,  // داده تولیدشده
		insertImages: [], // تصاویر نهایی برای درج
		selectedLinks: [],// لینک‌های هدفمند انتخاب‌شده { id, title, url, type }
		lastDuplicates: [],
		linkTab: 'post',
		optLinkTab: 'post',
		optSelectedLinks: [],
		jetFields: []    // تعریف فیلدهای JetEngine برای post type هدف
	};

	function ajax(action, data) {
		return $.post(JMPAI.ajax_url, $.extend({ action: 'jmpai_' + action, nonce: JMPAI.nonce }, data));
	}

	function ajaxPromise(action, data) {
		return new Promise(function(resolve, reject){
			ajax(action, data).done(function(r){
				if (r && r.success) { resolve(r.data || {}); }
				else { reject(new Error((r && r.data && r.data.message) || JMPAI.i18n.error)); }
			}).fail(function(){ reject(new Error('ارتباط با سرور برقرار نشد')); });
		});
	}

	/**
	 * اجرای یک وظیفه AI به‌صورت client-side:
	 *   ۱) پرامپت را از سرور بگیر (prepareAction)
	 *   ۲) از مرورگر کاربر به AI بفرست (JMPAIClient)
	 *   ۳) متن خام را برگردان (پارس را فراخواننده انجام می‌دهد یا سرور)
	 * @returns {Promise<{raw, prep}>}
	 */
	function executePrepared(prep) {
		return new Promise(function(resolve, reject){
			prep = prep || {};
			var mode = (window.JMPAI_AI && JMPAI_AI.connection_mode) || 'server';
			var forceServer = !!(prep.opts && prep.opts.force_server);
			if (!forceServer && mode === 'browser' && window.JMPAIClient) {
				JMPAIClient.complete(prep.system || '', prep.user || '', prep.opts || {})
					.then(function(out){ resolve({ raw: out.content, via: out.via, provider: out.provider, prep: prep }); })
					.catch(reject);
			} else {
				serverComplete(prep, resolve, reject);
			}
		});
	}

	function runAI(prepareAction, prepareData, extraOptions) {
		return new Promise(function (resolve, reject) {
			ajax(prepareAction, prepareData).done(function (r) {
				if (!r.success) { reject(new Error((r.data && r.data.message) || JMPAI.i18n.error)); return; }
				if (extraOptions && typeof extraOptions === 'object') { r.data.opts = $.extend({}, r.data.opts || {}, extraOptions); }
				executePrepared(r.data).then(resolve).catch(reject);
			}).fail(function () { reject(new Error('ارتباط با سرور برقرار نشد')); });
		});
	}

	function failoverPrep(prep) {
		var next = $.extend(true, {}, prep || {});
		var opts = $.extend(true, {}, next.opts || {});
		// بازبینی اجباری یک سرویس نباید به سرویس دیگر منتقل شود؛ خطای آن مرحله اختیاری نادیده گرفته می‌شود.
		if (opts.only_provider) { next.opts = opts; return next; }
		var c = window.JMPAI_AI || {}, keys = c.keys || {};
		var failed = opts.preferred_provider || c.primary_provider || '';
		var excluded = Array.isArray(opts.exclude_providers) ? opts.exclude_providers.slice() : (opts.exclude_providers ? [opts.exclude_providers] : []);
		if (failed && excluded.indexOf(failed) === -1) { excluded.push(failed); }
		var order = ['gemini', 'gapgpt', 'openai', 'openmodel'];
		var fallback = order.filter(function(p){ return p !== failed && excluded.indexOf(p) === -1 && String(keys[p] || '').trim() !== ''; })[0] || '';
		if (fallback) {
			opts.preferred_provider = fallback;
			opts.exclude_providers = excluded;
			opts.retries = 0;
		}
		next.opts = opts;
		return next;
	}

	// اتصال از سرور وردپرس — در timeout سرویس اصلی، تلاش دوم روی سرویس جایگزین انجام می‌شود.
	function serverComplete(prep, resolve, reject, attempt) {
		attempt = attempt || 0;
		var opts = prep.opts || {};
		$.ajax({
			url: JMPAI.ajax_url,
			type: 'POST',
			timeout: Math.max(90000, Math.min(390000, (parseInt(opts.timeout, 10) || 300) * 1000 + 30000)),
			data: {
				action: 'jmpai_server_complete',
				nonce: JMPAI.nonce,
				system: prep.system,
				user: prep.user,
				opts: JSON.stringify(opts)
			}
		}).done(function (r) {
			if (r && r.success) {
				resolve({ raw: r.data.content, via: 'server', provider: r.data.provider, prep: prep });
			} else {
				var msg = (r && r.data && r.data.message) || JMPAI.i18n.error;
				if (attempt < 1 && /(?:503|502|504|timeout|timed out|cURL error 28)/i.test(msg)) {
					var nextPrep = failoverPrep(prep);
					setTimeout(function(){ serverComplete(nextPrep, resolve, reject, attempt + 1); }, 350);
				} else { reject(new Error(msg)); }
			}
		}).fail(function (xhr, status) {
			if (attempt < 1 && (status === 'timeout' || [502,503,504].indexOf(xhr.status) !== -1)) {
				var nextPrep = failoverPrep(prep);
				setTimeout(function(){ serverComplete(nextPrep, resolve, reject, attempt + 1); }, 350);
			} else { reject(new Error(status === 'timeout' ? 'مهلت پاسخ سرور تمام شد.' : 'اتصال از سرور ناموفق بود')); }
		});
	}

	function parseAIJSON(raw) {
		if (window.JMPAIClient && typeof JMPAIClient.extractJSON === 'function') {
			var parsed = JMPAIClient.extractJSON(raw);
			if (parsed) { return parsed; }
		}
		if (!raw) { return null; }
		var text = String(raw).replace(/^\uFEFF/, '').trim();
		var fence = text.match(/```(?:json)?\s*([\s\S]*?)```/i);
		var candidates = [text];
		if (fence && fence[1]) { candidates.unshift(fence[1]); }
		candidates.forEach(function (c) {
			var f = c.indexOf('{'), l = c.lastIndexOf('}');
			if (f !== -1 && l !== -1 && l > f) { candidates.push(c.slice(f, l + 1)); }
		});
		for (var i = 0; i < candidates.length; i++) {
			var c = String(candidates[i]).trim().replace(/^```(?:json)?\s*/i, '').replace(/\s*```$/i, '').replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F]/g, '').replace(/,\s*([}\]])/g, '$1');
			try { return JSON.parse(c); } catch (e) {}
		}
		return null;
	}

	function normalizeSuggestion(value) {
		if (value && typeof value === 'object') {
			value = value.title || value.name || value.suggestion || value.text || '';
		}
		var s = String(value || '')
			.replace(/^[-•\d۰-۹٠-٩.)\s]+/, '')
			.replace(/^(?:title|suggestion|عنوان|پیشنهاد)\s*[:：\-]\s*/i, '')
			.replace(/\s+/g, ' ')
			.trim();

		// کلیدها و فیلدهای کمکی JSON نباید به‌عنوان عنوان در رابط نمایش داده شوند.
		if (/^(?:suggestions?|titles?|json|search[_\s-]*intent|target[_\s-]*audience|keywords?|focus[_\s-]*keyword|meta[_\s-]*description|slug|seo[_\s-]*title)$/i.test(s)) { return ''; }
		if (/^[a-z][a-z0-9_-]{1,40}\s*[:：]/i.test(s)) { return ''; }
		if (/^[{\[]|[}\]]$/.test(s)) { return ''; }
		return s.length >= 8 && s.length <= 220 ? s : '';
	}

	function coerceSuggestions(raw, data) {
		var out = [];
		if (data && Array.isArray(data.suggestions)) { out = data.suggestions; }
		else if (data && Array.isArray(data.titles)) { out = data.titles; }
		else if (data && Array.isArray(data.items)) { out = data.items; }
		else if (Array.isArray(data)) { out = data; }
		else if (data && typeof data.title === 'string') { out = [data.title]; }
		else if (data && typeof data.suggestion === 'string') { out = [data.suggestion]; }

		if (!out.length && raw) {
			var text = String(raw).replace(/^\uFEFF/, '').trim();
			var fence = text.match(/```(?:json)?\s*([\s\S]*?)(?:```|$)/i);
			if (fence && fence[1]) { text = fence[1].trim(); }

			// فقط رشته‌های داخل آرایه suggestions/titles استخراج شوند؛ نه تمام کلیدها و مقادیر JSON.
			var m = text.match(/["“”']?(?:suggestions|titles)["“”']?\s*:\s*\[([\s\S]*?)\]/i);
			if (m && m[1]) {
				m[1].replace(/["“”']((?:\\.|[^"“”'\r\n]){8,220})["“”']/g, function (_, q) {
					out.push(q.replace(/\\"/g, '"').replace(/\\n/g, ' '));
				});
			}

			// بعضی سرویس‌ها به‌اشتباه یک آبجکت شامل title و فیلدهای تحلیلی برمی‌گردانند.
			if (!out.length) {
				var tm = text.match(/["“”']?(?:title|عنوان)["“”']?\s*:\s*["“”']((?:\\.|[^"“”'\r\n]){8,220})["“”']/i);
				if (tm && tm[1]) { out.push(tm[1].replace(/\\"/g, '"').replace(/\\n/g, ' ')); }
			}

			// پشتیبانی از پاسخ متنی شماره‌دار/بولت‌دار، بدون برداشت کلیدهای JSON.
			if (!out.length && text.indexOf('{') === -1 && text.indexOf('[') === -1) {
				text.split(/\r?\n/).forEach(function (line) {
					if (/^\s*(?:[-•*]|\d+[.)]|[۰-۹]+[.)])\s+/.test(line)) { out.push(line); }
				});
			}
		}

		var seen = {};
		return out.map(normalizeSuggestion)
			.filter(function (s) {
				if (!s || seen[s]) { return false; }
				seen[s] = true;
				return true;
			})
			.slice(0, 8);
	}

	function aiError(e) {
		loader(false);
		var msg = (e && e.message) ? e.message : JMPAI.i18n.error;
		if (/cURL error 28|Operation timed out|timed out after/i.test(msg)) {
			msg = 'پاسخ سرویس هوش مصنوعی بیش از زمان مجاز طول کشید. افزونه تلاش می‌کند به API جایگزین منتقل شود؛ اگر این پیام نمایش داده شده، سرویس جایگزین نیز پاسخ معتبر نداده است. اتصال خروجی سرور، مدل OpenModel و کلید Gemini را بررسی کنید.';
		} else if (/Failed to fetch|NetworkError|CORS|TypeError/i.test(msg)) {
			msg = 'اتصال از مرورگر ممکن نشد. معمولاً یعنی فیلترشکن/VPN روی مرورگر روشن نیست یا سرویس CORS را بست.\n\n' +
				'راهکارها:\n' +
				'• فیلترشکن را روی همین مرورگر روشن کنید (تماس از کانکشن شما می‌رود).\n' +
				'• یا در تنظیمات، حالت اتصال را روی «از سرور» بگذارید (اگر سرور به اینترنت دسترسی دارد).\n' +
				'• یا یک «پروکسی CORS» در تنظیمات وارد کنید.';
		}
		alert(msg);
	}

	var generationProgressTimer = null;
	var generationProgressState = null;
	var generationProgressSteps = [
		'بررسی تکراری نبودن موضوع و اسکن محتوای سایت',
		'تحلیل نیت جستجو و طراحی ساختار محتوا',
		'نوشتن مقدمه و محتوای اصلی',
		'تنظیم تیترها، پاراگراف‌ها، جدول و برچسب‌ها',
		'لینک‌دهی داخلی هوشمند با انکرتکست مناسب',
		'ساخت پرسش‌های متداول',
		'تولید چکیده محتوا',
		'ساخت عنوان سئو، نامک و توضیحات متا',
		'ساخت پرامپت و ALT تصاویر',
		'ساخت Schema و ارزیابی نهایی AI-SEO'
	];

	function faNum(n){ return String(n).replace(/[0-9]/g,function(x){return '۰۱۲۳۴۵۶۷۸۹'[+x];}); }
	function randomBetween(min,max){ return min + Math.random() * (max-min); }

	function buildProgressThresholds(){
		var weights = generationProgressSteps.map(function(_,i){
			var base = (i===2 || i===3) ? randomBetween(1.4,2.2) : randomBetween(0.75,1.45);
			return base;
		});
		var sum = weights.reduce(function(a,b){return a+b;},0);
		var total = randomBetween(94.2,97.2);
		var acc = 0;
		return weights.map(function(w){
			acc += (w/sum)*total;
			return acc;
		});
	}

	function renderGenerationProgress(){
		var $list=$('#jmpai-live-steps'); if(!$list.length || !generationProgressState){return;}
		var phase = generationProgressState.phase;
		$list.empty();
		generationProgressSteps.forEach(function(step,i){
			var cls=i<phase?'is-done':(i===phase?'is-active':'');
			var icon=i<phase?'✓':(i===phase?'●':'○');
			$list.append('<li class="'+cls+'"><span>'+icon+'</span> '+$('<div>').text(step).html()+'</li>');
		});
		var pct=Math.max(0,Math.min(99,Math.round(generationProgressState.value)));
		$('#jmpai-progress-bar').css('width',pct+'%');
		$('#jmpai-progress-percent').text(faNum(pct)+'٪');
		$('#jmpai-loader-text').text('در حال تولید… ' + generationProgressSteps[phase]);
	}

	function scheduleGenerationTick(){
		if(!generationProgressState){return;}
		clearTimeout(generationProgressTimer);
		generationProgressTimer=setTimeout(function tick(){
			if(!generationProgressState){return;}
			var now=Date.now();
			var elapsed=now-generationProgressState.startedAt;

			// هر اجرا برنامه زمانی کمی متفاوت دارد تا نوار حالت رباتیک و تکراری نداشته باشد.
			while(
				generationProgressState.phase < generationProgressSteps.length-1 &&
				elapsed >= generationProgressState.phaseDeadlines[generationProgressState.phase]
			){
				generationProgressState.phase++;
			}

			var target=generationProgressState.thresholds[generationProgressState.phase];
			var gap=Math.max(0,target-generationProgressState.value);
			var easing=randomBetween(0.045,0.11);
			var jitter=randomBetween(0.05,0.42);
			var delta=Math.max(0.08,gap*easing+jitter);

			// از رسیدن زودهنگام به ۹۹ جلوگیری می‌شود؛ تا پاسخ واقعی فقط آرام نزدیک می‌شود.
			var hardCap=(generationProgressState.phase>=generationProgressSteps.length-1)?97.6:target;
			hardCap=Math.max(hardCap,generationProgressState.value);
			generationProgressState.value=Math.max(generationProgressState.value,Math.min(hardCap,generationProgressState.value+delta));
			renderGenerationProgress();
			scheduleGenerationTick();
		}, Math.round(randomBetween(430,1050)));
	}

	function setGenerationPhase(phase,minPercent){
		if(!generationProgressState){return;}
		phase=Math.max(0,Math.min(generationProgressSteps.length-1,parseInt(phase,10)||0));
		generationProgressState.phase=Math.max(generationProgressState.phase,phase);
		if(typeof minPercent==='number'){
			generationProgressState.value=Math.max(generationProgressState.value,Math.min(97.5,minPercent));
		}
		renderGenerationProgress();
	}

	function startGenerationProgress(){
		var deadlines=[], elapsed=0;
		generationProgressSteps.forEach(function(_,i){
			var duration;
			if(i<2){ duration=randomBetween(1800,4800); }
			else if(i<5){ duration=randomBetween(6500,14500); }
			else { duration=randomBetween(3500,9000); }
			elapsed+=duration;
			deadlines.push(elapsed);
		});
		generationProgressState={
			value:randomBetween(2.5,6.5),
			phase:0,
			startedAt:Date.now(),
			phaseDeadlines:deadlines,
			thresholds:buildProgressThresholds()
		};
		renderGenerationProgress();
		scheduleGenerationTick();
	}

	function finishGenerationProgress(){
		clearTimeout(generationProgressTimer); generationProgressTimer=null;
		if(!generationProgressState){
			generationProgressState={value:100,phase:generationProgressSteps.length-1,startedAt:Date.now(),phaseDeadlines:[],thresholds:[]};
		}
		generationProgressState.phase=generationProgressSteps.length-1;
		generationProgressState.value=100;
		$('#jmpai-live-steps li').addClass('is-done').removeClass('is-active');
		$('#jmpai-progress-bar').css('width','100%');
		$('#jmpai-progress-percent').text('۱۰۰٪');
		$('#jmpai-loader-text').text('تولید محتوا کامل شد');
	}

	function loader(on, text, withProgress) {
		var $l = $('#jmpai-loader');
		if (on) {
			$('#jmpai-loader-text').text(text || JMPAI.i18n.generating);
			$l.toggleClass('is-generation', !!withProgress).addClass('is-active');
			if (!withProgress) {
				clearTimeout(generationProgressTimer); generationProgressTimer = null;
				$('#jmpai-progress-bar').css('width', '0');
				$('#jmpai-progress-percent').text('۰٪');
				generationProgressState = null;
			}
		} else {
			clearTimeout(generationProgressTimer); generationProgressTimer = null;
			$l.removeClass('is-active is-generation');
			generationProgressState = null;
		}
	}

	function goStep(n) {
		state.step = n;
		$('.jmpai-step').removeClass('is-visible');
		$('.jmpai-step[data-panel="' + n + '"]').addClass('is-visible');
		$('#jmpai-steps li').each(function () {
			var s = +$(this).data('step');
			$(this).toggleClass('active', s === n).toggleClass('done', s < n);
		});
		if (n === 4) { renderStepImagePrompts(); renderSelectedImageList(); }
		if (n === 6) { loadCategories(); }
		$('html,body').animate({ scrollTop: $('#jmpai-studio').offset().top - 40 }, 300);
	}


	function setContentTypeUI(type) {
		type = (type === 'product') ? 'product' : 'article';
		$('#jmpai-content-type').val(type);
		$('#jmpai-type .jmpai-toggle').removeClass('active');
		$('#jmpai-type .jmpai-toggle[data-value="' + type + '"]').addClass('active');
		$('.jmpai-template-card').each(function(){
			if ($(this).attr('id') === 'jmpai-add-template-btn') { $(this).removeClass('jmpai-hidden'); return; }
			var show = String($(this).data('type')) === type;
			$(this).toggleClass('jmpai-hidden', !show);
		});
		var $active = $('.jmpai-template-card.active:visible');
		if (!$active.length) {
			$('.jmpai-template-card').removeClass('active');
			var preferred = type === 'product' ? 'product_simple' : 'standard';
			var $p = $('.jmpai-template-card[data-value="' + preferred + '"]');
			if (!$p.length || $p.hasClass('jmpai-hidden')) { $p = $('.jmpai-template-card:visible').first(); }
			$p.addClass('active');
			$('#jmpai-template-val').val($p.data('value') || preferred);
		}
		$('#jmpai-title').attr('placeholder', type === 'product' ? 'نام/ایده محصول را وارد کنید یا برای پیشنهاد محصول خالی بگذارید' : 'عنوان مقاله را وارد کنید یا خالی بگذارید و «بهترین پیشنهاد» را بزنید');
		$('#jmpai-product-fields').toggleClass('jmpai-hidden', type !== 'product');
	}

	// --- toggle groups ---
	$(document).on('click', '.jmpai-toggle', function () {
		var $g = $(this).closest('.jmpai-toggle-group');
		$g.find('.jmpai-toggle').removeClass('active');
		$(this).addClass('active');
		var val = $(this).data('value');
		var id = $g.attr('id');

		if (id === 'jmpai-type') { setContentTypeUI(val); state.generated = null; $('#jmpai-suggestions').empty(); $('#jmpai-step-image-prompts').html('<p class="jmpai-hint">بعد از تولید محتوا، هوش مصنوعی پرامپت‌های اختصاصی تصویر را همین‌جا نمایش می‌دهد.</p>'); }
		if (id === 'jmpai-mode') {
			$('#jmpai-mode-val').val(val);
			$('.jmpai-advanced-only').toggleClass('jmpai-hidden', val !== 'advanced');
		}
		if (id === 'jmpai-length') {
			$('#jmpai-length-val').val(val);
			$('#jmpai-length-custom').toggleClass('jmpai-hidden', val !== 'custom');
		}
		if (id === 'jmpai-goal') { $('#jmpai-goal-val').val(val); }
	});

	// --- navigation ---
	$(document).on('click', '.jmpai-next', function () { goStep(state.step + 1); });
	$(document).on('click', '.jmpai-prev', function () { goStep(state.step - 1); });

	// --- scan site ---
	$('#jmpai-scan-btn').on('click', function () {
		loader(true, JMPAI.i18n.scanning);
		ajax('scan_site', {}).done(function (r) {
			loader(false);
			if (r.success) { $('#jmpai-scan-info').text('آخرین اسکن: ' + r.data.last_scan + ' (' + r.data.count + ' لینک)'); }
			else { alert(r.data.message || JMPAI.i18n.error); }
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	});

	// --- suggest titles (client-side) ---
	$('#jmpai-suggest-btn').on('click', function () {
		loader(true, JMPAI.i18n.suggesting || 'در حال پیشنهاد…');
		runAI('prepare_suggest', { title: $('#jmpai-title').val(), content_type: $('#jmpai-content-type').val() }).then(function (res) {
			loader(false);
			var data = parseAIJSON(res.raw) || {};
			var suggestions = coerceSuggestions(res.raw, data);
			var $box = $('#jmpai-suggestions').empty();
			if (suggestions.length) {
				suggestions.forEach(function (s) {
					$('<div class="jmpai-suggestion"></div>').text(s).appendTo($box);
				});
			} else {
				alert('پیشنهادی دریافت نشد. نمونه پاسخ:\n' + String(res.raw || '').substring(0, 200));
			}
		}).catch(function(e){
			loader(false);
			if ($('#jmpai-content-type').val() === 'product') {
				var base = ($('#jmpai-title').val() || 'محصول پیشنهادی').trim();
				var local = [
					base + ' مدل اقتصادی',
					base + ' مدل حرفه‌ای',
					base + ' پریمیوم',
					base + ' مناسب استفاده روزمره',
					base + ' پکیج کامل',
					base + ' مخصوص فروشگاه آنلاین',
					base + ' با کیفیت بالا',
					base + ' پیشنهادی کاربران'
				];
				var $box = $('#jmpai-suggestions').empty();
				$box.append('<p class="jmpai-hint">اتصال AI برای پیشنهاد محصول پاسخ نداد؛ پیشنهادهای محصول‌محور پشتیبان نمایش داده شد.</p>');
				local.forEach(function (x) { $('<div class="jmpai-suggestion"></div>').text(x).appendTo($box); });
			} else { aiError(e); }
		});
	});
	$(document).on('click', '.jmpai-suggestion', function () {
		$('#jmpai-title').val($(this).text());
		state.generated = null; $('#jmpai-generate-btn').data('ready', false).text('تولید محتوا ✨');
		$('#jmpai-suggestions').empty();
	});

	// --- user image upload (برای تحلیل AI) ---
	$('#jmpai-add-image').on('click', function () {
		if (!window.wp || !wp.media) { alert('کتابخانه رسانه وردپرس بارگذاری نشده است. صفحه را رفرش کنید.'); return; }
		var frame = wp.media({ title: 'انتخاب تصویر', multiple: true, library: { type: 'image' } });
		frame.on('select', function () {
			frame.state().get('selection').map(function (att) {
				var url = att.toJSON().url;
				toDataURL(url, function (dataUri) {
					state.userImages.push(dataUri);
					renderThumbs();
				});
			});
		});
		frame.open();
	});

	function renderSelectedImageList() {
		var $box = $('#jmpai-selected-final-images');
		if (!$box.length) { return; }
		$box.empty();
		if (!state.insertImages || !state.insertImages.length) {
			$box.html('<p class="jmpai-hint">هنوز تصویری انتخاب نشده است. تصویر اول به عنوان تصویر شاخص ذخیره می‌شود.</p>');
			return;
		}
		var isProduct = $('#jmpai-content-type').val() === 'product';
		var galleryLabel = isProduct ? 'گالری محصول' : 'گالری تصاویر';
		state.insertImages.sort(function(a,b){ return (+a.position||0)-(+b.position||0); }).forEach(function(img, idx){
			// نقش پیش‌فرض: اولی شاخص، بقیه داخل محتوا.
			if (!img.role) { img.role = (idx === 0) ? 'featured' : 'content'; }
			var $item = $('<div class="jmpai-final-img-item"></div>');
			$item.append('<img src="' + $('<div>').text(img.url || '').html() + '" alt="">');
			var $meta = $('<div class="jmpai-final-img-meta"></div>');
			$meta.append('<label class="jmpai-label-sm">نقش تصویر</label>');
			var $sel = $('<select class="jmpai-input jmpai-final-img-role"></select>').attr('data-pos', img.position);
			[['featured', 'تصویر شاخص'], ['content', 'داخل محتوا'], ['gallery', galleryLabel]].forEach(function (o) {
				var $o = $('<option></option>').attr('value', o[0]).text(o[1]);
				if (img.role === o[0]) { $o.prop('selected', true); }
				$sel.append($o);
			});
			$meta.append($sel);
			$meta.append('<small>جایگاه: ' + (img.position || (idx+1)) + '</small>');
			var $name = $('<input type="text" class="jmpai-input jmpai-final-img-title">').attr('data-pos', img.position).val(img.title || '');
			$meta.append($('<label class="jmpai-label-sm">نام تصویر در کتابخانه</label>')).append($name);
			var $alt = $('<input type="text" class="jmpai-input jmpai-final-img-alt">').attr('data-pos', img.position).val(img.alt || '');
			$meta.append($('<label class="jmpai-label-sm">ALT تصویر</label>')).append($alt);
			$meta.append($('<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-ai-final-image">✨ ساخت نام و ALT</button>').attr('data-pos', img.position));
			$meta.append('<label class="jmpai-label-sm">توضیح تصویر (Caption)</label><input type="text" class="jmpai-input jmpai-final-img-caption" data-pos="' + img.position + '" value="' + $('<div>').text(img.caption || '').html() + '">');
			$item.append($meta);
			$item.append('<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-change-final-img" data-pos="' + img.position + '">تغییر</button>');
			$item.append('<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-remove-final-img" data-pos="' + img.position + '">حذف</button>');
			$box.append($item);
		});
		renderGalleryHint();
	}

	// راهنمای شمارش گالری.
	function renderGalleryHint() {
		var $h = $('#jmpai-gallery-hint');
		if (!$h.length) { return; }
		var g = (state.insertImages || []).filter(function (x) { return x.role === 'gallery'; }).length;
		var isProduct = $('#jmpai-content-type').val() === 'product';
		if (!g) { $h.addClass('jmpai-hidden').text(''); return; }
		$h.removeClass('jmpai-hidden').text(
			isProduct
				? g + ' تصویر به گالری محصول ووکامرس اضافه می‌شود (در صفحه محصول به‌صورت گالری قابل بزرگ‌نمایی نمایش داده می‌شود).'
				: g + ' تصویر به‌صورت یک بلوک گالری در محتوا درج می‌شود.'
		);
	}

	$(document).on('change', '.jmpai-final-img-role', function () {
		var pos = +$(this).data('pos');
		var role = $(this).val();
		// فقط یک تصویر می‌تواند شاخص باشد.
		if (role === 'featured') {
			state.insertImages.forEach(function (x) { if (x.role === 'featured') { x.role = 'content'; } });
		}
		state.insertImages.forEach(function (x) { if (+x.position === pos) { x.role = role; } });
		renderSelectedImageList();
		if (state.generated) { refreshPreviewForImageChange(); }
	});

	$(document).on('input change', '.jmpai-final-img-caption', function () {
		var pos = +$(this).data('pos');
		var val = $(this).val();
		state.insertImages.forEach(function (x) { if (+x.position === pos) { x.caption = val; } });
	});

	$(document).on('input change', '.jmpai-final-img-title', function(){
		var pos = +$(this).data('pos'), value = $(this).val();
		state.insertImages.forEach(function(x){ if (+x.position === pos) { x.title = value; } });
	});

	$(document).on('input change', '.jmpai-final-img-alt', function(){
		var pos = +$(this).data('pos');
		var val = $(this).val();
		state.insertImages.forEach(function(x){ if (+x.position === pos) { x.alt = val; } });
		if (state.generated) { refreshPreviewForImageChange(); }
	});

	$(document).on('click', '.jmpai-remove-final-img', function(){
		var pos = +$(this).data('pos');
		state.insertImages = state.insertImages.filter(function(x){ return +x.position !== pos; });
		renderSelectedImageList();
		if (state.generated) { refreshPreviewForImageChange(); }
	});

	$(document).on('click', '.jmpai-change-final-img', function(){
		$('.jmpai-attach-img[data-pos="' + $(this).data('pos') + '"]').trigger('click');
	});

	function toDataURL(url, cb) {
		var img = new Image();
		img.crossOrigin = 'anonymous';
		img.onload = function () {
			var c = document.createElement('canvas');
			c.width = img.width; c.height = img.height;
			c.getContext('2d').drawImage(img, 0, 0);
			try { cb(c.toDataURL('image/jpeg', 0.85)); }
			catch (e) { cb(url); } // اگر CORS اجازه نداد، URL خام
		};
		img.onerror = function () { cb(url); };
		img.src = url;
	}

	function renderThumbs() {
		var $t = $('#jmpai-thumbs').empty();
		state.userImages.forEach(function (src, i) {
			var $th = $('<div class="jmpai-thumb"><img src="' + src + '"><button class="jmpai-thumb-del" data-i="' + i + '">×</button></div>');
			$t.append($th);
		});
	}
	$(document).on('click', '.jmpai-thumb-del', function () {
		state.userImages.splice(+$(this).data('i'), 1);
		renderThumbs();
	});

	// --- template cards ---
	$(document).on('click', '.jmpai-template-card', function (e) {
		if ($(e.target).hasClass('jmpai-template-del')) { return; } // کلیک روی حذف، انتخاب نشود
		if ($(this).attr('id') === 'jmpai-add-template-btn') { return; } // دکمه افزودن
		$('.jmpai-template-card').removeClass('active');
		$(this).addClass('active');
		var val = $(this).data('value');
		$('#jmpai-template-val').val(val);
		// اگر نوع قالب با نوع محتوای فعلی فرق دارد، همگام کن.
		var tplType = String($(this).data('type')) === 'product' ? 'product' : 'article';
		if ($('#jmpai-content-type').val() !== tplType) { setContentTypeUI(tplType); $(this).addClass('active'); $('#jmpai-template-val').val(val); }
	});

	// ===== قالب دلخواه: باز/بسته، بررسی با AI، ذخیره، حذف =====
	function openTplModal() {
		$('#jmpai-tpl-label').val('');
		$('#jmpai-tpl-prompt').val('');
		$('#jmpai-tpl-type').val('article');
		$('#jmpai-tpl-preview').addClass('jmpai-hidden').empty();
		$('#jmpai-tpl-save').addClass('jmpai-hidden');
		$('#jmpai-tpl-review').removeClass('jmpai-hidden').prop('disabled', false);
		$('#jmpai-template-modal').removeClass('jmpai-hidden');
	}
	function closeTplModal() { $('#jmpai-template-modal').addClass('jmpai-hidden'); }

	$(document).on('click', '#jmpai-add-template-btn', openTplModal);
	$(document).on('click', '#jmpai-tpl-cancel', closeTplModal);
	$(document).on('click', '#jmpai-template-modal', function (e) { if (e.target === this) { closeTplModal(); } });

	var tplReviewed = null;
	$(document).on('click', '#jmpai-tpl-review', function () {
		var label = $('#jmpai-tpl-label').val().trim();
		var type = $('#jmpai-tpl-type').val();
		var prompt = $('#jmpai-tpl-prompt').val().trim();
		if (!label || prompt.length < 10) { alert('نام قالب و توضیح آن را کامل وارد کنید.'); return; }
		loader(true, 'بررسی و بهبود قالب با هوش مصنوعی…');
		runAI('prepare_template_review', { label: label, type: type, prompt: prompt }).then(function (res) {
			loader(false);
			var data = JMPAIClient.extractJSON(res.raw) || {};
			if (!data.instruction) { alert('بررسی ناموفق بود. نمونه پاسخ:\n' + String(res.raw || '').substring(0, 200)); return; }
			tplReviewed = { label: label, type: type, instruction: data.instruction, icon: data.icon || '✨', summary: data.summary || '' };
			var $prev = $('#jmpai-tpl-preview').removeClass('jmpai-hidden');
			$prev.html('<strong>' + (data.icon || '✨') + ' پیش‌نمایش دستور قالب:</strong><br>' +
				(data.summary ? '<em>' + $('<div>').text(data.summary).html() + '</em><br><br>' : '') +
				$('<div>').text(data.instruction).html());
			$('#jmpai-tpl-save').removeClass('jmpai-hidden');
		}).catch(function (e) { loader(false); alert((e && e.message) || JMPAI.i18n.error); });
	});

	$(document).on('click', '#jmpai-tpl-save', function () {
		if (!tplReviewed) { alert('ابتدا قالب را بررسی کنید.'); return; }
		loader(true, 'ذخیره قالب…');
		ajax('save_custom_template', {
			label: tplReviewed.label,
			type: tplReviewed.type,
			instruction: tplReviewed.instruction,
			icon: tplReviewed.icon
		}).done(function (r) {
			loader(false);
			if (!r.success) { alert((r.data && r.data.message) || JMPAI.i18n.error); return; }
			// افزودن کارت جدید به گرید، قبل از دکمه «افزودن».
			var key = r.data.key;
			var card = '<button type="button" class="jmpai-template-card jmpai-template-custom" data-value="' + key + '" data-type="' + tplReviewed.type + '">' +
				'<span class="jmpai-template-icon">' + tplReviewed.icon + '</span>' +
				'<span>' + $('<div>').text(tplReviewed.label).html() + '</span>' +
				'<span class="jmpai-template-del" data-key="' + key + '" title="حذف قالب">×</span>' +
				'</button>';
			$(card).insertBefore('#jmpai-add-template-btn');
			closeTplModal();
			alert('قالب «' + tplReviewed.label + '» ذخیره شد و آماده استفاده است.');
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	});

	$(document).on('click', '.jmpai-template-del', function (e) {
		e.stopPropagation();
		var key = $(this).data('key');
		var $card = $(this).closest('.jmpai-template-card');
		if (!confirm('این قالب حذف شود؟')) { return; }
		ajax('delete_custom_template', { key: key }).done(function (r) {
			if (!r.success) { alert((r.data && r.data.message) || JMPAI.i18n.error); return; }
			if ($card.hasClass('active')) {
				$('#jmpai-template-val').val('standard');
				$('.jmpai-template-card[data-value="standard"]').addClass('active');
			}
			$card.remove();
		}).fail(function () { alert(JMPAI.i18n.error); });
	});

	// ===== لینک هدفمند: تب، جستجو، انتخاب =====
	$(document).on('click', '#jmpai-link-tabs .jmpai-tab', function () {
		$('#jmpai-link-tabs .jmpai-tab').removeClass('active');
		$(this).addClass('active');
		state.linkTab = $(this).data('tab');
		searchContent();
	});
	$('#jmpai-link-search-btn').on('click', searchContent);
	$('#jmpai-link-search').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); searchContent(); } });

	function searchContent() {
		loader(true, 'جستجوی محتوا…');
		ajax('search_content', { ctype: state.linkTab, q: $('#jmpai-link-search').val(), per_page: 100 }).done(function (r) {
			loader(false);
			var $box = $('#jmpai-link-results').empty();
			if (!r.success || !r.data.items.length) { $box.html('<p class="jmpai-hint">موردی یافت نشد.</p>'); return; }
			r.data.items.forEach(function (it) {
				var checked = state.selectedLinks.some(function (s) { return String(s.id) === String(it.id); });
				var $row = $('<label class="jmpai-link-item"></label>');
				$row.append('<input type="checkbox" ' + (checked ? 'checked' : '') + ' data-id="' + it.id + '">');
				$row.append('<span class="jmpai-link-title">' + $('<div>').text(it.title).html() + '</span>');
				$row.append('<span class="jmpai-link-date">' + it.date + '</span>');
				$row.data('item', it);
				$box.append($row);
			});
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	}

	$(document).on('change', '.jmpai-link-item input[type=checkbox]', function () {
		var it = $(this).closest('.jmpai-link-item').data('item');
		if (this.checked) {
			if (!state.selectedLinks.some(function (s) { return String(s.id) === String(it.id); })) { state.selectedLinks.push(it); }
		} else {
			state.selectedLinks = state.selectedLinks.filter(function (s) { return String(s.id) !== String(it.id); });
		}
		renderSelectedLinks();
	});

	function renderSelectedLinks() {
		$('#jmpai-selected-count').text(state.selectedLinks.length);
		var $c = $('#jmpai-selected-chips').empty();
		var icon = { post: '📝', page: '📄', product: '🛒', category: '🗂️' };
		state.selectedLinks.forEach(function (l) {
			var $chip = $('<span class="jmpai-chip"></span>');
			$chip.html((icon[l.type] || '🔗') + ' ' + $('<div>').text(l.title).html() + ' <b data-id="' + l.id + '">×</b>');
			$c.append($chip);
		});
	}

	$(document).on('click', '.jmpai-chip b', function () {
		var id = $(this).data('id');
		state.selectedLinks = state.selectedLinks.filter(function (s) { return String(s.id) !== String(id); });
		renderSelectedLinks();
		$('.jmpai-link-item input[data-id="' + id + '"]').prop('checked', false);
	});

	// --- collect form config ---
	function collectCfg() {
		var len = $('#jmpai-length-val').val();
		if (len === 'custom') { len = $('#jmpai-length-custom').val() || 'medium'; }
		return {
			content_type: $('#jmpai-content-type').val(),
			mode: $('#jmpai-mode-val').val(),
			template: $('#jmpai-template-val').val(),
			title: $('#jmpai-title').val(),
			length: len,
			goal: $('#jmpai-goal-val').val(),
			must_include: $('[name=must_include]').val() || '',
			must_exclude: $('[name=must_exclude]').val() || '',
			user_faqs: $('[name=user_faqs]').val() || '',
			want_faq: $('[name=want_faq]').is(':checked') ? 1 : 0,
			image_count: $('#jmpai-image-count').val() || 2,
			want_table: $('[name=want_table]').is(':checked') ? 1 : 0,
			want_specs: $('[name=want_specs]').is(':checked') ? 1 : 0,
			want_proscons: $('[name=want_proscons]').is(':checked') ? 1 : 0,
			user_images: JSON.stringify([]),
			targeted_ids: JSON.stringify(state.selectedLinks.map(function (l) { return l.id; })),
			price: $('#jmpai-product-price').val() || '',
			use_elementor: $('#jmpai-use-elementor').is(':checked') ? 1 : 0,
			auto_link: $('#jmpai-auto-link').length ? ($('#jmpai-auto-link').is(':checked') ? 1 : 0) : 1,
			jet_post_type: $('#jmpai-jet-post-type').val() || '',
			template_note: $('#jmpai-template-note').val() || '',
			targeted_links: JSON.stringify(state.selectedLinks)
		};
	}


	function hybridIsEnabled() {
		return !!(window.JMPAI_AI && JMPAI_AI.hybrid_review);
	}

	function configuredHybridProviders(exclude) {
		exclude = Array.isArray(exclude) ? exclude : (exclude ? [exclude] : []);
		if (!hybridIsEnabled()) { return []; }
		if (window.JMPAIClient && typeof JMPAIClient.configuredProviders === 'function') {
			return JMPAIClient.configuredProviders(exclude);
		}
		var c = window.JMPAI_AI || {}, keys = c.keys || {};
		return ['gapgpt','gemini','openai','openmodel'].filter(function(p){
			return exclude.indexOf(p) === -1 && String(keys[p] || '').trim() !== '';
		});
	}

	function contentWordCount(data, ctype) {
		var html = ctype === 'product' ? (data.long_description || '') : (data.content_html || '');
		var txt = $('<div>').html(html).text().replace(/\s+/g, ' ').trim();
		return txt ? txt.split(/\s+/).length : 0;
	}

	function finalizeHybridRaw(out, current, cfg, ctype, originalProvider, used) {
		return ajaxPromise('finalize', {
			raw: out.raw,
			content_type: ctype,
			length: cfg.length,
			fallback_title: (current && current.title) || cfg.title,
			targeted_ids: cfg.targeted_ids,
			targeted_links: cfg.targeted_links,
			want_faq: cfg.want_faq,
			user_faqs: cfg.user_faqs,
			image_count: cfg.image_count,
			provider: originalProvider || '',
			hybrid_providers: JSON.stringify(used)
		}).then(function(data){ return data.data || current; });
	}

	function runHybridContent(data, cfg, originalProvider, ctype) {
		var providers = configuredHybridProviders(originalProvider || '');
		if (!providers.length) { return Promise.resolve(data); }
		var current = data, used = [], errors = [];
		loader(true, 'در حال بازبینی ترکیبی محتوا با ' + providers.length + ' سرویس…', false);
		var chain = Promise.resolve();
		providers.forEach(function(provider, index){
			chain = chain.then(function(){
				return ajaxPromise('prepare_hybrid_review', {
					mode: 'generation',
					provider: provider,
					reviewer_index: index + 1,
					reviewer_total: providers.length,
					data: JSON.stringify(current),
					content_type: ctype,
					length: cfg.length
				}).then(function(prep){
					if (!prep.enabled) { return null; }
					return executePrepared(prep);
				}).then(function(out){
					if (!out) { return current; }
					var beforeWords = contentWordCount(current, ctype);
					return finalizeHybridRaw(out, current, cfg, ctype, originalProvider, used.concat([provider])).then(function(revised){
						var afterWords = contentWordCount(revised, ctype);
						if (afterWords < 120 || (beforeWords && afterWords < Math.floor(beforeWords * 0.68))) {
							errors.push(provider + ': خروجی ناقص بود');
							return current;
						}
						used.push(provider);
						revised._provider = originalProvider || revised._provider || '';
						revised._hybrid_providers = used.slice();
						current = revised;
						return current;
					});
				}).catch(function(e){
					errors.push(provider + ': ' + (e && e.message ? e.message : 'خطا'));
					return current;
				});
			});
		});
		return chain.then(function(){
			if (errors.length) { current._hybrid_errors = errors; }
			return current;
		});
	}

	function mergeHybridOpt(base, revised) {
		base = base || {}; revised = revised || {};
		['better_title','better_topic','better_meta','content_excerpt','layout_suggestions','add_content','suggested_table','image_recommendation','notes'].forEach(function(k){
			if (revised[k]) { base[k] = revised[k]; }
		});
		['new_faq','internal_links','related_keywords','image_alts'].forEach(function(k){
			if (Array.isArray(revised[k]) && revised[k].length) { base[k] = revised[k]; }
		});
		if (revised.image_alt_summary && typeof revised.image_alt_summary === 'object') { base.image_alt_summary = revised.image_alt_summary; }
		return base;
	}

	function runHybridOptimizerAnalysis(data, id, kind, originalProvider) {
		var providers = configuredHybridProviders(originalProvider || '');
		if (!providers.length) { return Promise.resolve(data); }
		var current = data, used = [];
		$('#jmpai-opt-progress-detail').text('بازبینی ترکیبی پیشنهادها با ' + providers.length + ' سرویس…');
		var chain = Promise.resolve();
		providers.forEach(function(provider, index){
			chain = chain.then(function(){
				return ajaxPromise('prepare_hybrid_review', {
					mode: 'optimizer', provider: provider,
					reviewer_index: index + 1, reviewer_total: providers.length,
					data: JSON.stringify(current), post_id: id, target_type: kind,
					user_context: $('#jmpai-opt-user-context').val() || ''
				}).then(function(prep){ return prep.enabled ? executePrepared(prep) : null; })
				.then(function(out){
					if (!out) { return current; }
					var parsed = parseAIJSON(out.raw);
					if (parsed) { current = mergeHybridOpt(current, parsed); used.push(provider); }
					return current;
				}).catch(function(){ return current; });
			});
		});
		return chain.then(function(){ current._hybrid_providers = used; return current; });
	}

	// --- generate: پرامپت → AI → پارس → ترمیم خودکار → پرامپت‌های تصویر ---
	$('#jmpai-generate-btn').on('click', function () {
		if ($(this).data('ready') && state.generated) { refreshPreviewForImageChange(); goStep(5); return; }
		var cfg = collectCfg();
		if (!cfg.title) { alert(JMPAI.i18n.no_title || 'عنوان لازم است.'); return; }

		loader(true, JMPAI.i18n.generating, true);
		startGenerationProgress();

		var ctype = 'article', generationProvider = '', prepared = null;

		// آماده‌سازی پرامپت از تماس طولانی AI جدا شده تا نوار پیشرفت به مراحل واقعی نزدیک‌تر باشد.
		ajaxPromise('build_prompt', cfg).then(function(prep){
			prepared = prep || {};
			ctype = (prepared.cfg && prepared.cfg.content_type) || cfg.content_type || 'article';
			state.lastDuplicates = prepared.duplicates || [];
			state.jetFields = prepared.jet_fields || [];
			setGenerationPhase(2, randomBetween(14, 22));
			return executePrepared(prepared);
		}).then(function(res){
			generationProvider = res.provider || '';
			setGenerationPhase(6, randomBetween(75, 82));
			return ajaxPromise('finalize', {
				raw: res.raw, content_type: ctype, length: cfg.length, fallback_title: cfg.title,
				targeted_ids: cfg.targeted_ids, targeted_links: cfg.targeted_links,
				want_faq: cfg.want_faq, user_faqs: cfg.user_faqs, image_count: cfg.image_count,
				provider: generationProvider
			});
		}).then(function(payload){
			setGenerationPhase(7, randomBetween(82, 88));
			var d = payload.data;
			if (d && (d._needs_repair || d._needs_seo_repair)) {
				setGenerationPhase(8, randomBetween(88, 93));

				// ترمیم مرحله تکمیلی است؛ شکست API نباید محتوای سالم تولیدشده را از بین ببرد.
				return ajaxPromise('prepare_repair', $.extend({}, cfg, {
					data: JSON.stringify(d),
					content_type: ctype,
					length: cfg.length,
					title: cfg.title
				})).then(function(repairPrep){
					return executePrepared(repairPrep);
				}).then(function(repair){
					generationProvider = repair.provider || generationProvider;
					setGenerationPhase(9, randomBetween(93, 97));
					return ajaxPromise('finalize', {
						raw: repair.raw, content_type: ctype, length: cfg.length, fallback_title: cfg.title,
						targeted_ids: cfg.targeted_ids, targeted_links: cfg.targeted_links,
						want_faq: cfg.want_faq, user_faqs: cfg.user_faqs, image_count: cfg.image_count,
						provider: generationProvider
					});
				}).catch(function(e){
					if (payload.data) { payload.data._repair_warning = (e && e.message) ? e.message : 'ترمیم تکمیلی انجام نشد'; }
					return payload;
				});
			}
			setGenerationPhase(9, randomBetween(92, 96));
			return payload;
		}).then(function(payload){
			finishGenerationProgress();
			// بازبینی هیبریدی فقط مرحله تکمیلی است؛ اگر همه بازبین‌ها خطا دادند، خروجی اصلی سالم حفظ می‌شود.
			return runHybridContent(payload.data, cfg, generationProvider, ctype).catch(function(){ return payload.data; });
		}).then(function(data){
			state.generated = data;
			var html = state.generated.content_html || state.generated.long_description || '';
			if (state.generated._fallback_image_prompts) {
				loader(true, 'در حال آماده‌سازی پرامپت‌های تصاویر…', false);
				return runAI('prepare_image_prompts', {
					title: state.generated.title || cfg.title,
					content_type: ctype,
					content: html,
					image_count: cfg.image_count
				}).then(function(imgRes){
					var obj = parseAIJSON(imgRes.raw) || {};
					if (Array.isArray(obj.image_prompts) && obj.image_prompts.length) {
						state.generated.image_prompts = obj.image_prompts;
						delete state.generated._fallback_image_prompts;
					}
					return state.generated;
				}).catch(function(){ return state.generated; });
			}
			return state.generated;
		}).then(function(data){
			loader(false);
			showDuplicates(state.lastDuplicates);
			fillPreview(data);
			renderStepImagePrompts();
			$('#jmpai-generate-btn').data('ready', true).text('ادامه به پیش‌نمایش و ذخیره ←');
			goStep(4);
		}).catch(aiError);
	});

	function showDuplicates(dupes) {
		var $w = $('#jmpai-dupe-warning').empty();
		if (dupes && dupes.length) {
			var html = '<div class="jmpai-dupe">⚠️ موضوعات مشابه در سایت یافت شد: ';
			html += dupes.map(function (d) { return '<a href="' + d.url + '" target="_blank">' + d.title + '</a>'; }).join('، ');
			html += '</div>';
			$w.html(html);
		}
	}

	function buildFigureHtml(img) {
		if (!img || !img.url) { return ''; }
		var alt = $('<div>').text(img.alt || '').html();
		var url = $('<div>').text(img.url || '').html();
		var title = $('<div>').text(img.title || '').html();
		var caption = $('<div>').text(img.caption || '').html();
		return '<figure class="jmpai-image wp-block-image size-large"><img src="' + url + '" alt="' + alt + '" title="' + title + '" loading="lazy" decoding="async">' + (caption ? '<figcaption class="wp-element-caption">' + caption + '</figcaption>' : '') + '</figure>';
	}


	// استفاده از پشتیبانی چندوجهی فعلی GapGPT/Gemini/OpenAI؛
	// اگر CDN اجازه خواندن تصویر را ندهد، درخواست متنی بدون شکست ادامه می‌یابد.
	function smallVisionImage(url) {
		return new Promise(function(resolve){
			if (!url || !/^https?:|^data:image\//i.test(url)) { resolve(null); return; }
			var img = new Image(), finished = false;
			function done(value){ if (finished) { return; } finished = true; resolve(value || null); }
			img.crossOrigin = 'anonymous';
			img.onload = function(){
				try {
					var scale = Math.min(1, 640 / Math.max(img.naturalWidth || img.width, img.naturalHeight || img.height));
					var canvas = document.createElement('canvas');
					canvas.width = Math.max(1, Math.round((img.naturalWidth || img.width) * scale));
					canvas.height = Math.max(1, Math.round((img.naturalHeight || img.height) * scale));
					canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
					var result = canvas.toDataURL('image/jpeg', 0.7);
					done(result.length <= 400000 ? result : null);
				} catch(e) { done(null); }
			};
			img.onerror = function(){ done(null); };
			setTimeout(function(){ done(null); }, 9000);
			img.src = url;
		});
	}

	function requestImageAlt(item, promptText, $btn) {
		if (!item) { return Promise.resolve(); }
		var title = $('#jmpai-final-title').val() || $('#jmpai-title').val() || '';
		var excerpt = $('<div>').html($('#jmpai-final-content').html() || '').text().substring(0, 1200);
		return smallVisionImage(item.url).then(function(vision){ return runAI('prepare_image_alt', {
			title: title,
			content_type: $('#jmpai-content-type').val(),
			prompt: promptText || item.prompt || '',
			position: item.position || 1,
			filename: item.filename || '',
			image_title: item.title || '',
			image_alt: item.alt || '',
			image_caption: item.caption || '',
			content_excerpt: excerpt
		}, vision ? { images: [vision] } : {}).catch(function(err){
			if (!vision) { throw err; }
			return runAI('prepare_image_alt', {
				title: title, content_type: $('#jmpai-content-type').val(), prompt: promptText || item.prompt || '',
				position: item.position || 1, filename: item.filename || '', image_title: item.title || '',
				image_alt: item.alt || '', image_caption: item.caption || '', content_excerpt: excerpt
			});
		}).then(function(res){
			var data = parseAIJSON(res.raw) || {};
			if (data.alt) { item.alt = String(data.alt).trim(); }
			if (data.title) { item.title = String(data.title).trim(); }
			if (data.caption) { item.caption = data.caption; }
			if (data.description) { item.description = data.description; }
			renderSelectedImageList();
			if (state.generated) { refreshPreviewForImageChange(); }
			if ($btn && $btn.length) { $btn.closest('.jmpai-prompt-actions').find('.jmpai-img-status').text('✓ تصویر و ALT سئویی آماده شد'); }
		}).catch(function(){
			if (!item.alt) { item.alt = (($('#jmpai-content-type').val() === 'product') ? 'تصویر محصول ' : 'تصویر مرتبط با ') + title; }
			renderSelectedImageList();
			if (state.generated) { refreshPreviewForImageChange(); }
			if ($btn && $btn.length) { $btn.closest('.jmpai-prompt-actions').find('.jmpai-img-status').text('✓ تصویر انتخاب شد؛ ALT پشتیبان درج شد'); }
		}); });
	}

	function runImageMetadataBatch(images, task) {
		var list = (images || []).filter(Boolean).slice(0, 40);
		var chain = Promise.resolve();
		list.forEach(function(item){
			chain = chain.then(function(){ return task(item).catch(function(){ return null; }); });
		});
		return chain;
	}

	$(document).on('click', '#jmpai-add-gallery-images', function(){
		if (!window.wp || !wp.media) { alert('کتابخانه رسانه وردپرس بارگذاری نشده است.'); return; }
		var frame = wp.media({ title: 'انتخاب تصاویر گالری محصول / مقاله', button: { text: 'افزودن به گالری' }, multiple: true, library: { type: 'image' } });
		frame.on('select', function(){
			var picked = frame.state().get('selection').toJSON(), fresh = [];
			var pos = state.insertImages.reduce(function(max, x){ return Math.max(max, +x.position || 0); }, 0);
			picked.forEach(function(att){
				if (!att.id || state.insertImages.some(function(x){ return String(x.attachment_id) === String(att.id); })) { return; }
				var item = { url: att.url || '', attachment_id: att.id, filename: att.filename || '', alt: att.alt || '', title: att.title || '', caption: att.caption || '', position: ++pos, role: 'gallery', prompt: '' };
				state.insertImages.push(item); fresh.push(item);
			});
			renderSelectedImageList();
			if (state.generated) { refreshPreviewForImageChange(); }
			if (fresh.length) {
				$('#jmpai-gallery-hint').removeClass('jmpai-hidden');
				runImageMetadataBatch(fresh, function(item){ return requestImageAlt(item, item.prompt, null); });
			}
		});
		frame.open();
	});
	$(document).on('click', '.jmpai-ai-final-image', function(){
		var pos = +$(this).data('pos'), item = state.insertImages.find(function(x){ return +x.position === pos; });
		var $btn = $(this).prop('disabled', true).text('در حال ساخت…');
		requestImageAlt(item, item && item.prompt || '', null).finally(function(){ $btn.prop('disabled', false); });
	});
	$(document).on('click', '#jmpai-ai-all-images', function(){
		var $btn = $(this).prop('disabled', true).text('در حال ساخت نام و ALT…');
		runImageMetadataBatch(state.insertImages, function(item){ return requestImageAlt(item, item.prompt || '', null); })
			.finally(function(){ $btn.prop('disabled', false).text('✨ ساخت نام و ALT تصاویر با هوش مصنوعی'); });
	});

	function contentWithSelectedImages(html) {
		html = html || '';
		if (!state.insertImages || !state.insertImages.length) { return html; }
		var blocks = html.split(/(<\/(?:p|h2|h3)>)/i);
		var rebuilt = [];
		for (var i = 0; i < blocks.length; i += 2) {
			rebuilt.push((blocks[i] || '') + (blocks[i + 1] || ''));
		}
		if (!rebuilt.length) { rebuilt = [html]; }
		// فقط تصاویر «داخل محتوا» و «شاخص» به‌صورت تک‌تک درج می‌شوند؛ گالری جدا ساخته می‌شود.
		var galleryImgs = [];
		state.insertImages.forEach(function (img, idx) {
			if (img.role === 'gallery') { galleryImgs.push(img); return; }
			var fig = buildFigureHtml(img);
			if (!fig) { return; }
			var pos = parseInt(img.position || (idx + 1), 10);
			pos = Math.max(0, Math.min(rebuilt.length - 1, pos - 1));
			rebuilt[pos] = rebuilt[pos] + fig;
		});
		var out = rebuilt.join('');
		// در نوشته‌ها، گالری به‌صورت بلوک در انتهای محتوا (قبل از FAQ) درج می‌شود.
		// در محصول، گالری به گالری ووکامرس می‌رود و در متن تکرار نمی‌شود.
		if (galleryImgs.length && $('#jmpai-content-type').val() !== 'product') {
			out += buildGalleryHtml(galleryImgs);
		}
		return out;
	}

	// ساخت بلوک گالری سازگار با وردپرس (گوتنبرگ + لایت‌باکس پیش‌فرض).
	function buildGalleryHtml(imgs) {
		if (!imgs || !imgs.length) { return ''; }
		var cols = imgs.length >= 3 ? 3 : imgs.length;
		var ids = imgs.map(function (i) { return i.attachment_id || 0; }).filter(Boolean);
		var figures = imgs.map(function (i) {
			var url = $('<div>').text(i.url || '').html();
			var alt = $('<div>').text(i.alt || '').html();
			var cap = i.caption ? '<figcaption class="wp-element-caption">' + $('<div>').text(i.caption).html() + '</figcaption>' : '';
			var cls = i.attachment_id ? ' class="wp-image-' + i.attachment_id + '"' : '';
			return '<figure class="wp-block-image size-large">' +
				'<img src="' + url + '" alt="' + alt + '"' + cls + '/>' + cap +
				'</figure>';
		}).join('');
		return '\n<!-- wp:gallery {"columns":' + cols + ',"linkTo":"none","ids":[' + ids.join(',') + ']} -->\n' +
			'<figure class="wp-block-gallery has-nested-images columns-' + cols + ' is-cropped jmpai-gallery">' +
			figures + '</figure>\n<!-- /wp:gallery -->\n';
	}

	// با تغییر تصویر/ALT، ویرایش‌های دستی محتوا و سئو نباید با نسخه قدیمی AI بازنویسی شوند.
	function refreshPreviewForImageChange() {
		if (!state.generated) { return; }
		if (!$('#jmpai-final-content').data('jmpai-preview-ready')) { fillPreview(state.generated); return; }
		var edited = collectFinal();
		var $copy = $('<div></div>').html(edited.content_html || edited.long_description || '');
		$copy.find('figure.jmpai-image, figure.jmpai-gallery').remove();
		// گالریِ صرفاً پیش‌نمایشی با محتوای اصلی یکی نیست.
		var body = ($copy.html() || '').replace(/<!--\s*\/?wp:gallery[\s\S]*?-->/gi, '');
		var updated = $.extend(true, {}, state.generated, edited);
		if (updated._type === 'product') { updated.long_description = body; }
		else { updated.content_html = body; }
		updated.jet_fields = collectJetValues();
		fillPreview(updated);
	}

	// --- fill preview ---
	function renderJetFields(values) {
		var $wrap = $('#jmpai-jet-wrap');
		var $box = $('#jmpai-jet-fields').empty();
		var defs = state.jetFields || [];
		if (!defs.length) { $wrap.addClass('jmpai-hidden'); return; }
		values = values || {};
		defs.forEach(function (f) {
			var val = values[f.name];
			if (val === undefined || val === null) { val = ''; }
			var $row = $('<div class="jmpai-jet-row"></div>');
			var label = f.title || f.name;
			$row.append($('<label class="jmpai-label-sm"></label>').text(label + ' (' + f.name + ')'));
			var $input;
			if (f.type === 'select' || f.type === 'radio') {
				$input = $('<select class="jmpai-input"></select>');
				$input.append('<option value="">— انتخاب نشده —</option>');
				(f.options || []).forEach(function (o) {
					var $o = $('<option></option>').attr('value', o.value).text(o.label || o.value);
					if (String(o.value) === String(val)) { $o.prop('selected', true); }
					$input.append($o);
				});
			} else if (f.type === 'textarea' || f.type === 'wysiwyg') {
				$input = $('<textarea class="jmpai-input" rows="3"></textarea>').val(val);
			} else if (f.type === 'number') {
				$input = $('<input type="number" class="jmpai-input">').val(val);
			} else if (f.type === 'switcher') {
				$input = $('<select class="jmpai-input"></select>');
				$input.append('<option value="">خیر</option>');
				var $yes = $('<option value="true">بله</option>');
				if (val && String(val) !== 'false' && String(val) !== '0') { $yes.prop('selected', true); }
				$input.append($yes);
			} else {
				$input = $('<input type="text" class="jmpai-input">').val(val);
			}
			$input.attr('data-jet-name', f.name).attr('data-jet-type', f.type);
			$row.append($input);
			if (f.description) { $row.append($('<p class="jmpai-hint"></p>').text(f.description)); }
			$box.append($row);
		});
		$wrap.removeClass('jmpai-hidden');
	}

	function collectJetValues() {
		var out = {};
		$('#jmpai-jet-fields [data-jet-name]').each(function () {
			var name = $(this).data('jet-name');
			var v = $(this).val();
			if (v !== '' && v !== null && typeof v !== 'undefined') { out[name] = v; }
		});
		return out;
	}

	function fillPreview(d) {
		$('#jmpai-final-title').val(d.title || '');
		$('#jmpai-final-excerpt').val(d.excerpt || '');
		$('#jmpai-final-content').html(contentWithSelectedImages(d.content_html || d.long_description || ''));
		$('#jmpai-final-content').data('jmpai-preview-ready', true);
		renderJetFields(d.jet_fields || {});
		var y = d.yoast || {};
		$('#jmpai-seo-title').val(y.seo_title || d.title || '');
		$('#jmpai-focus-kw').val(y.focus_keyword || '');
		$('#jmpai-related-keywords').val((y.related_keywords || []).join('\n'));
		$('#jmpai-keyword-synonyms').val((y.synonyms || []).join('\n'));
		$('#jmpai-meta-desc').val(y.meta_description || '');
		$('#jmpai-slug').val(y.slug || '');
		$('#jmpai-social-title').val(y.social_title || y.seo_title || d.title || '');
		$('#jmpai-social-desc').val(y.social_description || y.meta_description || '');
		if(d._type==='product'&&d.price){$('#jmpai-product-price').val(d.price);}
		renderScore(d._score);
	}

	function fallbackImagePrompts() {
		var title = $('#jmpai-final-title').val() || $('#jmpai-title').val() || 'Persian SEO content';
		var isProduct = $('#jmpai-content-type').val() === 'product';
		var count = parseInt($('#jmpai-image-count').val(), 10) || 2;
		count = Math.max(2, Math.min(8, count));
		var arr = [];
		for (var i = 0; i < count; i++) {
			arr.push({
				prompt: (isProduct ? (i === 0 ? 'Premium hero product photography' : 'Detailed product lifestyle/supporting image') : (i === 0 ? 'Realistic hero editorial image' : 'Detailed supporting editorial image')) + ' for "' + title + '", based on the final Persian SEO content, professional photography, natural lighting, clean composition, no text, no watermark, high detail, 16:9 aspect ratio',
				alt: (i === 0 ? 'تصویر شاخص ' : 'تصویر تکمیلی ') + title,
				position: i === 0 ? 1 : (i + 2)
			});
		}
		return arr;
	}

	function renderStepImagePrompts() {
		if (!state.generated) {
			$('#jmpai-step-image-prompts').html('<p class="jmpai-hint">پرامپت‌های تصویر بعد از تولید محتوا توسط هوش مصنوعی و بر اساس متن نهایی همین مقاله/محصول ساخته می‌شود. ابتدا «تولید محتوا» را بزنید.</p>');
			renderSelectedImageList();
			return;
		}
		renderImagePrompts((state.generated && state.generated.image_prompts) ? state.generated.image_prompts : fallbackImagePrompts(), '#jmpai-step-image-prompts');
		renderSelectedImageList();
	}

	function renderImagePrompts(prompts, targetSelector) {
		var $box = $(targetSelector || '#jmpai-image-prompts').empty();
		if (!prompts || !prompts.length) { prompts = fallbackImagePrompts(); }
		prompts.forEach(function (p, i) {
			var alt = (p.alt || '').toString();
			var prompt = (p.prompt || '').toString();
			var $it = $('<div class="jmpai-prompt-item"></div>');
			$it.append($('<strong></strong>').text('تصویر ' + (i + 1) + (alt ? ' — ' + alt : '')));
			$it.append('<label class="jmpai-label-sm">پرامپت قابل کپی برای ساخت تصویر</label>');
			$it.append($('<textarea class="jmpai-input jmpai-img-prompt-text" rows="4"></textarea>').val(prompt));
			var $actions = $('<div class="jmpai-prompt-actions"></div>');
			$actions.append('<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-copy-prompt" style="margin-top:8px;">📋 کپی پرامپت</button>');
			$actions.append('<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-attach-img" data-pos="' + (p.position || (i + 1)) + '" style="margin-top:8px;margin-right:8px;">+ آپلود / انتخاب تصویر نهایی</button>');
			$actions.append('<span class="jmpai-img-status" style="margin-right:10px;color:#64748b;"></span>');
			$it.data('alt', alt);
			$it.data('role', (p.role || '').toString());
			$it.data('caption', (p.caption || '').toString());
			// برچسب نقش پیشنهادی هوش مصنوعی.
			var roleFa = { featured: 'شاخص', gallery: 'گالری', content: 'داخل متن' }[p.role];
			if (roleFa) { $it.append('<p class="jmpai-hint">نقش پیشنهادی هوش مصنوعی: <b>' + roleFa + '</b></p>'); }
			$it.append($actions);
			$box.append($it);
		});
	}

	// کپی پرامپت در کلیپ‌بورد.
	$(document).on('click', '.jmpai-copy-prompt', function () {
		var txt = $(this).closest('.jmpai-prompt-item').find('.jmpai-img-prompt-text').val() || '';
		var ta = document.createElement('textarea');
		ta.value = txt; document.body.appendChild(ta); ta.select();
		try { document.execCommand('copy'); $(this).text('✓ کپی شد'); } catch (e) {}
		var btn = this;
		setTimeout(function () { $(btn).text('📋 کپی پرامپت'); }, 1500);
		document.body.removeChild(ta);
	});

	// انتخاب تصویر نهایی برای درج در محتوا (آپلود + WebP سمت سرور)
	$(document).on('click', '.jmpai-attach-img', function () {
		var pos = +$(this).data('pos');
		var $promptItem = $(this).closest('.jmpai-prompt-item');
		var alt = $promptItem.data('alt') || '';
		var promptText = $promptItem.find('.jmpai-img-prompt-text').val() || '';
		var $btn = $(this);
		if (!window.wp || !wp.media) { alert('کتابخانه رسانه وردپرس بارگذاری نشده است. صفحه را رفرش کنید یا مطمئن شوید wp_enqueue_media فعال است.'); return; }
		var frame = wp.media({ title: 'آپلود یا انتخاب تصویر برای درج', button: { text: 'استفاده از این تصویر' }, multiple: false, library: { type: 'image' } });
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			var aiRole = $promptItem.data('role') || '';
			var aiCaption = $promptItem.data('caption') || '';
			if (['featured', 'content', 'gallery'].indexOf(aiRole) === -1) { aiRole = (pos === 1 ? 'featured' : 'content'); }
			// فقط یک تصویر شاخص مجاز است.
			if (aiRole === 'featured') {
				state.insertImages.forEach(function (x) { if (x.role === 'featured') { x.role = 'content'; } });
			}
			var item = { url: att.url, alt: alt || att.alt || '', title: att.title || '', filename: att.filename || '', caption: aiCaption || att.caption || '', description: '', prompt: promptText, position: pos, attachment_id: att.id || 0, featured: aiRole === 'featured' ? 1 : 0, role: aiRole };
			state.insertImages = state.insertImages.filter(function (x) { return +x.position !== +pos; });
			state.insertImages.push(item);
			state.insertImages.sort(function (a, b) { return (+a.position || 0) - (+b.position || 0); });
			$btn.closest('.jmpai-prompt-actions').find('.jmpai-img-status').text('در حال ساخت ALT سئویی…');
			renderSelectedImageList();
			if (state.generated) { refreshPreviewForImageChange(); }
			requestImageAlt(item, promptText, $btn);
		});
		frame.open();
	});

	function renderScore(score) {
		if (!score) { return; }
		var t = score.total || 0;
		var color = t >= 70 ? '#1a7f37' : (t >= 40 ? '#bf8700' : '#b32d2e');
		$('#jmpai-score-num').text(t);
		$('#jmpai-score-ring').css('background', 'conic-gradient(' + color + ' ' + (t * 3.6) + 'deg,#eee 0deg)');
		var $list = $('#jmpai-score-list').empty();
		(score.breakdown || []).forEach(function (b) {
			var pct = Math.round((b.score / b.max) * 100);
			$list.append('<li><span>' + b.label + (b.note ? ' (' + b.note + ')' : '') + '</span><span>' + b.score + '/' + b.max + '</span></li>' +
				'<div class="jmpai-score-bar"><i style="width:' + pct + '%"></i></div>');
		});
		var issues = score.issues || [];
		var $reasons = $('#jmpai-score-reasons').empty();
		if (t < (score.minimum || 60) && issues.length) {
			$reasons.removeClass('jmpai-hidden').append('<strong>علت پایین بودن امتیاز:</strong>');
			var $ul = $('<ul></ul>');
			issues.forEach(function (item) { $ul.append($('<li></li>').text(item)); });
			$reasons.append($ul);
		} else {
			$reasons.addClass('jmpai-hidden');
		}
	}

	// --- collect edited data before save ---
	function collectFinal() {
		var d = $.extend({}, state.generated);
		d.title = $('#jmpai-final-title').val();
		d.excerpt = $('#jmpai-final-excerpt').val() || '';
		if (d._type === 'product') { d.long_description = $('#jmpai-final-content').html(); d.price = $('#jmpai-product-price').val() || d.price || ''; }
		else { d.content_html = $('#jmpai-final-content').html(); }
		d.yoast = d.yoast || {};
		d.yoast.seo_title = $('#jmpai-seo-title').val() || d.title;
		d.yoast.focus_keyword = $('#jmpai-focus-kw').val();
		d.yoast.related_keywords = ($('#jmpai-related-keywords').val() || '').split(/[\n،,]+/).map(function(x){return x.trim();}).filter(Boolean);
		d.yoast.synonyms = ($('#jmpai-keyword-synonyms').val() || '').split(/[\n،,]+/).map(function(x){return x.trim();}).filter(Boolean);
		d.yoast.meta_description = $('#jmpai-meta-desc').val();
		d.yoast.slug = $('#jmpai-slug').val();
		d.yoast.social_title = $('#jmpai-social-title').val() || d.yoast.seo_title;
		d.yoast.social_description = $('#jmpai-social-desc').val() || d.yoast.meta_description;
		d._use_elementor = $('#jmpai-use-elementor').is(':checked') ? 1 : 0;
		d._selected_terms = ($('#jmpai-category-select').val() || []).map(function(v){ return parseInt(v,10)||0; }).filter(Boolean);
		d._create_category = $('#jmpai-create-category').val() || '';
		return d;
	}

	// ===== کشف/ترمیم فیلدهای JetEngine با هوش مصنوعی =====
	$(document).on('click', '#jmpai-jet-discover', function () {
		var pt = $('#jmpai-jet-post-type').val();
		if (!pt) { alert('ابتدا نوع محتوا را از فهرست انتخاب کنید.'); return; }
		var $out = $('#jmpai-jet-discover-result').text('در حال تحلیل ساختار JetEngine…').css('color', '#666');
		loader(true, 'تحلیل ساختار فیلدها با هوش مصنوعی…');
		runAI('prepare_jet_repair', { jet_post_type: pt }).then(function (res) {
			var data = JMPAIClient.extractJSON(res.raw) || {};
			var fields = data.fields || [];
			if (!fields.length) {
				loader(false);
				$out.css('color', '#b32d2e').text('هوش مصنوعی فیلدی برای این نوع محتوا پیدا نکرد. ' + (data.notes || ''));
				return;
			}
			return ajaxPromise('save_jet_repair', { jet_post_type: pt, fields: JSON.stringify(fields) }).then(function (r) {
				loader(false);
				state.jetFields = r.fields || [];
				$out.css('color', '#1a7f37').text('✓ ' + r.saved + ' فیلد کشف و ذخیره شد: ' + fields.map(function (f) { return f.name; }).join('، '));
				$('#jmpai-jet-clear').removeClass('jmpai-hidden');
				// شمارش در فهرست به‌روز شود.
				var $opt = $('#jmpai-jet-post-type option[value="' + pt + '"]');
				$opt.text($opt.text().replace(/\(\d+ فیلد\)$/, '').trim() + ' (' + (r.fields || []).length + ' فیلد)');
			});
		}).catch(function (e) {
			loader(false);
			$out.css('color', '#b32d2e').text('خطا: ' + ((e && e.message) || JMPAI.i18n.error));
		});
	});

	$(document).on('click', '#jmpai-jet-clear', function () {
		var pt = $('#jmpai-jet-post-type').val();
		if (!confirm('فیلدهای کشف‌شده برای این نوع پاک شوند؟')) { return; }
		ajax('clear_jet_repair', { jet_post_type: pt }).done(function (r) {
			if (r.success) {
				$('#jmpai-jet-discover-result').css('color', '#666').text('فیلدهای کشف‌شده پاک شد.');
				$('#jmpai-jet-clear').addClass('jmpai-hidden');
				state.jetFields = [];
			}
		});
	});

	function loadJetPostTypes() {
		if (!$('#jmpai-jet-pt-wrap').length) { return; }
		ajax('jet_post_types', {}).done(function (r) {
			if (!r.success || !r.data.active || !r.data.types.length) { return; }
			var $sel = $('#jmpai-jet-post-type');
			r.data.types.forEach(function (t) {
				$sel.append($('<option></option>').attr('value', t.name).text(t.label + ' (' + t.count + ' فیلد)'));
			});
			// پیش‌فرض: اگر نوع محتوا فیلد دارد، همان انتخاب شود.
			var ctype = $('#jmpai-content-type').val() === 'product' ? 'product' : 'post';
			var match = r.data.types.filter(function (t) { return t.name === ctype; })[0];
			if (match && match.count > 0) { $sel.val(ctype); }
			$('#jmpai-jet-pt-wrap').removeClass('jmpai-hidden');
		});
	}

	function loadCategories() {
		var ctype = $('#jmpai-content-type').val();
		var $sel = $('#jmpai-category-select');
		if (!$sel.length) { return; }
		ajax('get_categories', { content_type: ctype }).done(function(r){
			if (!r.success) { return; }
			var current = $sel.val() || [];
			$sel.empty();
			(r.data.items || []).forEach(function(t){ $sel.append($('<option></option>').val(t.id).text(t.name + (t.count ? ' (' + t.count + ')' : ''))); });
			var sug = (state.generated && state.generated.suggested_category) ? state.generated.suggested_category : '';
			$('#jmpai-ai-category-suggestion').text(sug ? ('پیشنهاد هوش مصنوعی: ' + sug + ' — اگر در لیست نبود می‌توانید در کادر زیر ایجادش کنید.') : 'پیشنهاد دسته‌بندی از خروجی هوش مصنوعی دریافت نشد؛ یک دسته انتخاب کنید یا دسته جدید بسازید.');
			if (sug) {
				var matched = false;
				$sel.find('option').each(function(){ if ($(this).text().replace(/\s*\(\d+\)$/, '') === sug) { $(this).prop('selected', true); matched = true; } });
				if (!matched) { $('#jmpai-create-category').val(sug); }
			} else if (current.length) { $sel.val(current); }
		});
	}

	function doSave(status) {
		var d = collectFinal();
		loader(true, status === 'publish' ? 'در حال انتشار…' : (status === 'future' ? 'در حال زمان‌بندی…' : 'در حال ذخیره…'));
		ajax('save', {
			data: JSON.stringify(d),
			status: status,
			scheduled_at: $('#jmpai-scheduled-at').val() || '',
			images: JSON.stringify(state.insertImages),
			targeted_ids: JSON.stringify(state.selectedLinks.map(function (l) { return l.id; })),
			targeted_links: JSON.stringify(state.selectedLinks),
			selected_terms: JSON.stringify(($('#jmpai-category-select').val() || [])),
			create_category: $('#jmpai-create-category').val() || '',
			auto_link: $('#jmpai-auto-link').length ? ($('#jmpai-auto-link').is(':checked') ? 1 : 0) : 1,
			jet_values: JSON.stringify(collectJetValues()),
			jet_post_type: $('#jmpai-jet-post-type').val() || ($('#jmpai-content-type').val() === 'product' ? 'product' : 'post'),
			final_content_html: $('#jmpai-final-content').html() || ''
		}).done(function (r) {
			loader(false);
			if (!r.success) { alert(r.data.message || JMPAI.i18n.error); return; }
			var msg = status === 'publish' ? '🚀 منتشر شد! ' : (status === 'future' ? '🕒 زمان‌بندی شد! ' : '💾 پیش‌نویس ذخیره شد. ');
			if (r.data && typeof r.data.link_count !== 'undefined') { msg += ' لینک‌های ذخیره‌شده: ' + r.data.link_count + ' | '; }
			$('#jmpai-result').html(msg +
				'<a href="' + r.data.edit_link + '" target="_blank">ویرایش</a> | ' +
				'<a href="' + r.data.view_link + '" target="_blank">مشاهده</a>');
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	}


	function ensureScheduleUI(){
		if (!$('#jmpai-schedule-send').length && $('.jmpai-publish-actions').length) {
			$('.jmpai-publish-actions').append('<button type="button" class="jmpai-btn jmpai-generate jmpai-open-schedule" id="jmpai-schedule-send">🕒 ارسال زمان‌بندی‌شده</button>');
		}
		if (!$('#jmpai-schedule-modal').length) {
			$('body').append('<div class="jmpai-modal" id="jmpai-schedule-modal" aria-hidden="true"><div class="jmpai-modal-backdrop jmpai-schedule-cancel"></div><div class="jmpai-modal-box"><h3>🕒 ارسال زمان‌بندی‌شده</h3><p class="jmpai-hint">زمان انتشار را انتخاب کنید. محتوا آماده می‌ماند و در همان زمان منتشر می‌شود.</p><label class="jmpai-label">تاریخ و ساعت انتشار</label><input type="datetime-local" id="jmpai-schedule-modal-at" class="jmpai-input"><div class="jmpai-modal-actions"><button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-schedule-cancel">انصراف</button><button type="button" class="jmpai-btn jmpai-generate" id="jmpai-schedule-confirm">تأیید و ارسال به صف</button></div></div></div>');
		}
	}
	ensureScheduleUI();

	$('#jmpai-save-draft').on('click', function () { doSave('draft'); });
	$('#jmpai-publish').on('click', function () {
		if (confirm(JMPAI.i18n.confirm_pub || 'منتشر شود؟')) { doSave('publish'); }
	});
	function toDatetimeLocalValue(d) {
		function pad(n){ return (n < 10 ? '0' : '') + n; }
		return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
	}

	function openScheduleModal() {
		if (!state.generated) { alert('ابتدا محتوا را تولید کنید.'); return; }
		var $m = $('#jmpai-schedule-modal');
		if (!$m.length) {
			// پشتیبان برای نسخه‌هایی که قالب مودال به هر دلیل لود نشده است.
			var raw = window.prompt('زمان انتشار را وارد کنید (مثال: 2026-06-22 14:30)');
			if (raw) { schedulePreparedContent(raw); }
			return;
		}
		var current = $('#jmpai-scheduled-at').val() || '';
		var $input = $('#jmpai-schedule-modal-at');
		if (!current) {
			var dt = new Date();
			dt.setMinutes(dt.getMinutes() + 10);
			current = toDatetimeLocalValue(dt);
		}
		$input.val(current).attr('min', toDatetimeLocalValue(new Date()));
		$m.addClass('is-active').attr('aria-hidden', 'false').css('display','flex');
		setTimeout(function(){ $input.trigger('focus'); }, 50);
	}

	function closeScheduleModal() {
		$('#jmpai-schedule-modal').removeClass('is-active').attr('aria-hidden', 'true').css('display','none');
	}

	function schedulePreparedContent(publishAt) {
		if (!publishAt) { alert('لطفاً زمان انتشار را انتخاب کنید.'); return; }
		var d = collectFinal();
		d._scheduled_at = publishAt;
		$('#jmpai-scheduled-at').val(publishAt);
		loader(true, 'در حال ارسال به صف زمان‌بندی…');
		ajax('add_queue', {
			prepared_data: JSON.stringify(d),
			images: JSON.stringify(state.insertImages),
			publish_at: publishAt,
			targeted_links: JSON.stringify(state.selectedLinks),
			targeted_ids: JSON.stringify(state.selectedLinks.map(function (l) { return l.id; })),
			selected_terms: JSON.stringify(($('#jmpai-category-select').val() || [])),
			create_category: $('#jmpai-create-category').val() || '',
			auto_link: $('#jmpai-auto-link').length ? ($('#jmpai-auto-link').is(':checked') ? 1 : 0) : 1,
			jet_values: JSON.stringify(collectJetValues()),
			jet_post_type: $('#jmpai-jet-post-type').val() || ($('#jmpai-content-type').val() === 'product' ? 'product' : 'post'),
			final_content_html: $('#jmpai-final-content').html() || ''
		}).done(function (r) {
			loader(false);
			closeScheduleModal();
			if (!r.success) { alert((r.data && r.data.message) || JMPAI.i18n.error); return; }
			var qid = r.data && r.data.id ? (' #' + r.data.id) : '';
			$('#jmpai-result').html('🕒 محتوا به صف انتشار زمان‌بندی‌شده' + qid + ' اضافه شد. <a href="admin.php?page=jmp-ai-queue">مشاهده صف</a>');
			goStep(6);
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	}

	$(document).on('click', '.jmpai-open-schedule, #jmpai-schedule-send', function (e) {
		e.preventDefault();
		openScheduleModal();
	});

	$(document).on('click', '.jmpai-schedule-cancel', function (e) {
		e.preventDefault();
		closeScheduleModal();
	});

	$(document).on('click', '#jmpai-schedule-confirm', function (e) {
		e.preventDefault();
		schedulePreparedContent($('#jmpai-schedule-modal-at').val());
	});

	$(document).on('keydown', function(e){
		if (e.key === 'Escape') { closeScheduleModal(); }
	});

	// --- queue page ---
	$('#jmpai-queue-add').on('click', function () {
		var titles = $('#jmpai-queue-titles').val();
		if (!titles.trim()) { return; }
		loader(true, 'افزودن به صف…');
		ajax('add_queue', { titles: titles, content_type: $('#jmpai-queue-type').val(), publish_at: $('#jmpai-queue-publish-at').val() || '' }).done(function (r) {
			loader(false);
			if (r.success) {
				var blocked = (r.data && r.data.blocked) || [];
				if (blocked.length) {
					var msg = 'تعداد ' + blocked.length + ' موضوع مشابه وارد صف نشد:\n' + blocked.map(function(x){return '• ' + x.title;}).join('\n');
					alert(msg);
				}
				location.reload();
			}
			else { alert((r.data && r.data.message) || JMPAI.i18n.error); }
		}).fail(function () { loader(false); });
	});

	// ===== خوشه محتوایی =====
	var clusterPlan = null;
	$('#jmpai-cluster-plan-btn').on('click', function () {
		var topic = $('#jmpai-cluster-topic').val();
		if (!topic.trim()) { alert('موضوع لازم است.'); return; }
		loader(true, 'در حال طراحی نقشه خوشه…');
		runAI('prepare_cluster', { topic: topic }).then(function (res) {
			var plan = parseAIJSON(res.raw);
			if (!plan || !plan.mother || !(plan.spokes || []).length) {
				return loadLocalClusterPlan(topic, 'پاسخ هوش مصنوعی کامل نبود؛ نقشه پشتیبان ساخته شد.');
			}
			loader(false);
			clusterPlan = plan;
			renderClusterPlan(plan);
			$('#jmpai-cluster-result').html('✅ نقشه خوشه با ' + (res.provider || 'هوش مصنوعی') + ' ساخته شد.');
		}).catch(function (e) {
			loadLocalClusterPlan(topic, 'اتصال AI موقتاً ناموفق بود (' + (e && e.message ? e.message : 'خطای ناشناخته') + ')؛ نقشه پشتیبان قابل ویرایش ساخته شد.');
		});
	});

	function loadLocalClusterPlan(topic, note) {
		ajax('cluster_local_plan', { topic: topic }).done(function (r) {
			loader(false);
			if (!r.success || !r.data || !r.data.plan) { alert((r.data && r.data.message) || 'طراحی خوشه ناموفق بود.'); return; }
			clusterPlan = r.data.plan;
			renderClusterPlan(clusterPlan);
			$('#jmpai-cluster-result').html('⚠️ ' + $('<div>').text(note || 'نقشه پشتیبان ساخته شد.').html());
		}).fail(function () { loader(false); alert('طراحی خوشه ناموفق بود.'); });
	}

	function renderClusterPlan(p) {
		$('#jmpai-cluster-mother').val(p.mother.title || '');
		var $sp = $('#jmpai-cluster-spokes').empty();
		(p.spokes || []).forEach(function (s, i) {
			$sp.append('<input type="text" class="jmpai-input jmpai-spoke-input" data-i="' + i + '" value="' + $('<div>').text(s.title || '').html() + '" style="margin-bottom:8px;">');
		});
		$('#jmpai-cluster-cat').val(p.category || '');
		$('#jmpai-cluster-tags').val((p.tags || []).join('، '));
		$('#jmpai-cluster-plan').removeClass('jmpai-hidden');
	}

	$('#jmpai-cluster-enqueue-btn').on('click', function () {
		if (!clusterPlan) { return; }
		// اعمال ویرایش‌های کاربر.
		clusterPlan.mother.title = $('#jmpai-cluster-mother').val();
		$('.jmpai-spoke-input').each(function () {
			var i = +$(this).data('i');
			if (clusterPlan.spokes[i]) { clusterPlan.spokes[i].title = $(this).val(); }
		});
		clusterPlan.category = $('#jmpai-cluster-cat').val();
		clusterPlan.tags = $('#jmpai-cluster-tags').val().split(/[،,]/).map(function (t) { return t.trim(); }).filter(Boolean);

		loader(true, 'افزودن خوشه به صف…');
		ajax('cluster_enqueue', { plan: JSON.stringify(clusterPlan) }).done(function (r) {
			loader(false);
			if (!r.success) { alert(r.data.message || JMPAI.i18n.error); return; }
			$('#jmpai-cluster-result').html('✅ ' + r.data.queued + ' مقاله به صف اضافه شد. تولید و لینک‌سازی خودکار انجام می‌شود. <a href="admin.php?page=jmp-ai-queue">مشاهده صف</a>');
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	});

	// ===== آپدیت محتوای قدیمی =====
	var optAnalysis = null;
	var optType = 'post';
	var optPage = 1;
	var optPages = 1;
	var optPerPage = 20;

	$(document).on('click', '#jmpai-opt-tabs .jmpai-tab', function () {
		$('#jmpai-opt-tabs .jmpai-tab').removeClass('active');
		$(this).addClass('active');
		optType = $(this).data('type');
		optPage = 1;
		loadOptCandidates();
	});

	$(document).on('click', '#jmpai-opt-load', function () {
		optPage = 1;
		loadOptCandidates();
	});

	$(document).on('change', '#jmpai-opt-per-page', function () {
		optPerPage = parseInt($(this).val(), 10) || 20;
		optPage = 1;
		loadOptCandidates();
	});

	$(document).on('click', '#jmpai-opt-prev', function () {
		if (optPage > 1) { optPage--; loadOptCandidates(); }
	});

	$(document).on('click', '#jmpai-opt-next', function () {
		if (optPage < optPages) { optPage++; loadOptCandidates(); }
	});

	var optAddedImages = [];
	var optMediaFrame = null;

	var optBusy = false, optListRequest = 0, optTimer = null;
	function optProgress(step, detail, outcome) {
		var $p = $('#jmpai-opt-progress').removeClass('jmpai-hidden').attr('data-outcome', outcome || 'working');
		$('#jmpai-opt-progress-title').text(outcome === 'done' ? 'بررسی کامل شد' : outcome === 'partial' ? 'بررسی محدود' : outcome === 'error' ? 'بررسی ناموفق' : 'در حال بررسی محتوا');
		$('#jmpai-opt-progress-detail').text(detail || '');
		$p.find('.jmpai-opt-steps span').each(function(i){ $(this).toggleClass('is-done', i < step).toggleClass('is-active', i === step && !outcome); });
		$p.find('.jmpai-opt-progress-track span').css('width', (step / 3 * 100) + '%');
	}
	function loadOptCandidates() {
		if (optBusy) { return; }
		var request = ++optListRequest;
		optPerPage = parseInt($('#jmpai-opt-per-page').val(), 10) || 20;
		$('#jmpai-opt-body').html('<tr><td colspan="6"><div class="jmpai-opt-list-loading"><span></span> در حال یافتن مقالات و بررسی اولیه سئو…</div></td></tr>');
		ajax('opt_candidates', { ctype: optType, page: optPage, per_page: optPerPage, q: $('#jmpai-opt-search').val() || '' }).done(function (r) {
			if (request !== optListRequest) { return; }
			var $b = $('#jmpai-opt-body').empty();
			if (!r.success) { $b.append($('<tr>').append($('<td colspan="6">').text((r.data && r.data.message) || JMPAI.i18n.error))); return; }
			var list = r.data.candidates || [];
			optPage = parseInt(r.data.page, 10) || 1;
			optPages = parseInt(r.data.pages, 10) || 1;
			if (!list.length) {
				$b.html('<tr><td colspan="6">موردی یافت نشد.</td></tr>');
				renderOptPager(r.data.total || 0);
				return;
			}
			var typeFa = { all: 'همه', post: 'مقاله', page: 'برگه', product: 'محصول', category: 'دسته‌بندی' };
			list.forEach(function (c) {
				var summary = c.seo_summary, $row = $('<tr>');
				[c.title, typeFa[c.type] || c.type, c.words || '—', c.modified || '—'].forEach(function(v){ $row.append($('<td>').text(v)); });
				var $seo = $('<td>'), $badge = $('<span class="jmpai-opt-seo-badge">');
				$badge.toggleClass('has-findings', !!(summary && summary.count)).text(summary ? (summary.count ? summary.count + ' مورد نیازمند بررسی' : 'بدون هشدار ساختاری اولیه') : 'بررسی در تحلیل جزئی');
				$seo.append($badge);
				if (summary && summary.labels.length) { $seo.append($('<small>').text(summary.labels.join('، '))); }
				$row.append($seo).append($('<td>').append($('<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-opt-analyze">').attr({'data-id':c.id,'data-kind':c.kind || c.type || optType}).text('تحلیل و بهبود')));
				$b.append($row);
			});
			renderOptPager(r.data.total || list.length);
		}).fail(function () { if (request === optListRequest) { $('#jmpai-opt-body').html('<tr><td colspan="6">خطا در دریافت فهرست؛ دوباره تلاش کنید.</td></tr>'); } });
	}

	function renderOptPager(total) {
		$('#jmpai-opt-count').text('کل موارد: ' + total);
		$('#jmpai-opt-page-info').text('صفحه ' + optPage + ' از ' + optPages);
		$('#jmpai-opt-prev').prop('disabled', optPage <= 1);
		$('#jmpai-opt-next').prop('disabled', optPage >= optPages);
		$('#jmpai-opt-pagination').css('display', optPages > 1 ? 'flex' : 'none');
	}

	function normalizeOptAnalysis(a) {
		a = a && typeof a === 'object' ? a : {};
		var aliases = {
			better_title: ['seo_title', 'title', 'improved_title'],
			better_topic: ['focus_keyword', 'topic', 'main_keyword'],
			better_meta: ['meta_description', 'description', 'seo_description'],
			content_excerpt: ['excerpt', 'summary'],
			layout_suggestions: ['layout', 'structure_suggestions'],
			add_content: ['additional_content', 'content_to_add', 'improved_content'],
			new_faq: ['faq', 'faqs'],
			internal_links: ['links', 'suggested_links'],
			suggested_table: ['table', 'comparison_table'],
			related_keywords: ['keywords', 'related_keyphrases'],
			image_alts: ['alts', 'image_alt_suggestions']
		};
		Object.keys(aliases).forEach(function (key) {
			if (a[key] == null || a[key] === '' || (Array.isArray(a[key]) && !a[key].length)) {
				for (var i = 0; i < aliases[key].length; i++) {
					var v = a[aliases[key][i]];
					if (v != null && v !== '' && (!Array.isArray(v) || v.length)) { a[key] = v; break; }
				}
			}
		});
		if (!Array.isArray(a.new_faq)) { a.new_faq = []; }
		if (!Array.isArray(a.internal_links)) { a.internal_links = []; }
		if (!Array.isArray(a.related_keywords)) {
			a.related_keywords = String(a.related_keywords || '').split(/[،,\n]+/).map(function(x){ return x.trim(); }).filter(Boolean);
		}
		if (!Array.isArray(a.image_alts)) { a.image_alts = []; }
		return a;
	}

	function mergeOptAnalysis(ai, local) {
		ai = normalizeOptAnalysis(ai);
		local = normalizeOptAnalysis(local);
		['better_title','better_topic','better_meta','content_excerpt','layout_suggestions','add_content','suggested_table','image_recommendation','notes'].forEach(function(k){
			if (!ai[k]) { ai[k] = local[k] || ''; }
		});
		['new_faq','internal_links','related_keywords','image_alts'].forEach(function(k){
			if (!Array.isArray(ai[k]) || !ai[k].length) { ai[k] = local[k] || []; }
		});
		if (!ai.image_alt_summary || typeof ai.image_alt_summary !== 'object') { ai.image_alt_summary = local.image_alt_summary || {}; }
		return ai;
	}

	function finalizeOptRaw(raw, id, kind, provider) {
		return ajaxPromise('opt_finalize', {
			raw: raw || '',
			post_id: id,
			target_type: kind,
			user_context: $('#jmpai-opt-user-context').val() || '',
			provider: provider || ''
		}).then(function(payload){
			var analysis = (payload && payload.analysis) ? payload.analysis : {};
			analysis.post_id = analysis.post_id || id;
			analysis.target_type = analysis.target_type || kind;
			analysis.content_kind = analysis.content_kind || (analysis.target_type === 'product' ? 'product' : (analysis.target_type === 'category' ? 'category' : 'article'));
			return analysis;
		});
	}

	function renderSeoAudit(a) {
		var audit = a.seo_audit;
		$('#jmpai-opt-seo-audit').toggleClass('jmpai-hidden', !audit && !(a.seo_recommendations || []).length);
		$('#jmpai-opt-audit-scope').text(audit ? audit.scope : 'شواهد ساختاری در دسترس نیست.');
		var $m = $('#jmpai-opt-audit-metrics').empty(), $f = $('#jmpai-opt-audit-findings').empty(), $r = $('#jmpai-opt-recommendations').empty();
		if (audit && Array.isArray(audit.findings)) {
			var h2 = (audit.headings || []).filter(function(h){ return h.tag === 'h2'; }).length;
			[['کلمات', audit.word_count], ['H2 (تا ۶۰ هدینگ)', h2], ['تصاویر', audit.image_count], ['تصویر فاقد alt', audit.missing_alt], ['لینک داخلی', audit.internal_links], ['لینک خارجی', audit.external_links]].forEach(function(m){ $m.append($('<div>').append($('<strong>').text(m[1])).append($('<small>').text(m[0]))); });
			audit.findings.forEach(function(f){ $f.append($('<article class="jmpai-opt-finding">').append($('<strong>').text(f.label)).append($('<p>').text(f.evidence)).append($('<small>').text(f.action))); });
			if (!audit.findings.length) { $f.text('در بررسی ساختاری اولیه هشداری شناسایی نشد؛ این به معنی سلامت کامل سئو نیست.'); }
		}
		(a.seo_recommendations || []).forEach(function(r){
			var label = {high:'اولویت بالا',medium:'اولویت متوسط',low:'اولویت پایین'}[r.priority] || 'پیشنهاد';
			$r.append($('<article class="jmpai-opt-finding">').append($('<span class="jmpai-opt-seo-badge">').text(label)).append($('<p>').text(r.finding)).append($('<strong>').text(r.location)).append($('<p>').text(r.action)));
		});
		if (!$r.children().length) { $r.text('پیشنهاد اختصاصی هوش مصنوعی در دسترس نیست. یافته‌های بالا را دستی بازبینی کنید.'); }
	}
	function beginOptAnalysis(id, kind, recheck) {
		if (optBusy || !id) { return; }
		optBusy = true; ++optListRequest;
		var $analysis = $('#jmpai-opt-analysis');
		if (!recheck) {
			$('#jmpai-opt-user-context').val('');
			optAddedImages = []; state.optSelectedLinks = []; renderOptAddedImages(); renderOptSelectedLinks(); $('#jmpai-opt-link-results').empty();
			$('#jmpai-opt-result').empty();
		}
		$analysis.data('current-id', id).data('current-kind', kind).addClass('jmpai-hidden');
		optAnalysis = null;
		$('.jmpai-opt-analyze, #jmpai-opt-reanalyze, #jmpai-opt-apply-btn, #jmpai-opt-load, #jmpai-opt-search-btn, #jmpai-opt-clear-search, #jmpai-opt-tabs button, #jmpai-opt-prev, #jmpai-opt-next, #jmpai-opt-per-page').prop('disabled', true);
		var started = Date.now(), local = null, provider = '', step = 0;
		function elapsed(){ $('#jmpai-opt-elapsed').text(Math.floor((Date.now() - started)/1000) + ' ثانیه'); }
		elapsed(); optTimer = setInterval(elapsed, 1000);
		optProgress(0, 'خواندن متن ذخیره‌شده و استخراج شواهد سئو');
		$('#jmpai-opt-progress')[0].scrollIntoView({behavior:'smooth',block:'center'});
		var args = {post_id:id, target_type:kind, user_context:$('#jmpai-opt-user-context').val() || ''};
		ajaxPromise('opt_local_analyze', args).then(function(payload){
			local = payload.analysis || {}; kind = local.target_type || kind;
			step = 1; optProgress(step, 'در حال دریافت پیشنهاد اختصاصی از هوش مصنوعی');
			return runAI('prepare_optimize', args);
		}).then(function(res){
			provider = res.provider || '';
			kind = (res.prep && res.prep.target_type) || kind;
			step = 2; optProgress(step, 'اعتبارسنجی پاسخ و بازبینی پیشنهادها');
			return finalizeOptRaw(res.raw, id, kind, provider);
		}).then(function(data){
			return runHybridOptimizerAnalysis(data, id, kind, provider).catch(function(){ return data; });
		}).then(function(data){
			return finalizeOptRaw(JSON.stringify(data || {}), id, kind, provider);
		}).then(function(data){
			optAnalysis = normalizeOptAnalysis(data);
			$analysis.data('current-kind', kind);
			renderOptAnalysis(optAnalysis);
			optProgress(3, 'گزارش آماده است. تغییرات را قبل از ذخیره انتخاب و بررسی کنید.', 'done');
		}).catch(function(e){
			if (local && local.seo_audit && Array.isArray(local.seo_audit.findings)) {
				optAnalysis = null;
				$analysis.data('current-kind',kind).removeClass('jmpai-hidden');
				renderSeoAudit({seo_audit:local.seo_audit});
				$('#jmpai-opt-notes').text('پاسخ معتبر هوش مصنوعی دریافت نشد؛ فقط شواهد ساختاری نمایش داده می‌شود.');
				$analysis.find('.jmpai-opt-field').not(':first').hide();
				$('#jmpai-opt-apply-btn').hide();
				optProgress(step, (e && e.message) || 'تحلیل هوش مصنوعی انجام نشد.', 'partial');
			} else { optProgress(step, (e && e.message) || 'تحلیل ناموفق بود.', 'error'); $analysis.removeClass('jmpai-hidden'); $('#jmpai-opt-notes').text('تحلیل ناموفق بود. دوباره تلاش کنید.'); $('#jmpai-opt-seo-audit').addClass('jmpai-hidden'); $analysis.find('.jmpai-opt-field').not(':first').hide(); $('#jmpai-opt-apply-btn').hide(); }
		}).finally(function(){
			clearInterval(optTimer); elapsed(); optBusy = false;
			$('.jmpai-opt-analyze, #jmpai-opt-reanalyze, #jmpai-opt-apply-btn, #jmpai-opt-load, #jmpai-opt-search-btn, #jmpai-opt-clear-search, #jmpai-opt-tabs button, #jmpai-opt-per-page').prop('disabled', false);
			$('#jmpai-opt-prev').prop('disabled', optPage <= 1); $('#jmpai-opt-next').prop('disabled', optPage >= optPages);
		});
	}
	$(document).on('click', '.jmpai-opt-analyze', function () { beginOptAnalysis($(this).data('id'), $(this).data('kind') || optType, false); });

	function renderOptAnalysis(a) {
		$('#jmpai-opt-analysis .jmpai-opt-field, #jmpai-opt-apply-btn').show();
		renderSeoAudit(a);
		var providerLabels = {gapgpt:'GapGPT', gemini:'Gemini', openai:'OpenAI', openmodel:'OpenModel / DeepSeek'};
		var notes = a.notes || '';
		if (a._provider) { notes += (notes ? ' — ' : '') + 'پرووایدر پاسخ‌دهنده: ' + (providerLabels[a._provider] || a._provider); }
		if (Array.isArray(a._hybrid_providers) && a._hybrid_providers.length) {
			notes += (notes ? ' — ' : '') + 'بازبینی هیبریدی: ' + a._hybrid_providers.map(function(p){ return providerLabels[p] || p; }).join('، ');
		}
		$('#jmpai-opt-notes').text(notes);
		$('#jmpai-opt-title').val(a.better_title || '');
		$('#jmpai-opt-topic').val(a.better_topic || '');
		$('#jmpai-opt-meta').val(a.better_meta || '');
		$('#jmpai-opt-excerpt').val(a.content_excerpt || a.excerpt || '');
		$('#jmpai-opt-layout').html(a.layout_suggestions ? a.layout_suggestions : 'پیشنهادی نیست');
		$('#jmpai-opt-content').html(a.add_content ? a.add_content : 'پیشنهادی نیست');
		var faqHtml = (a.new_faq || []).map(function (f) { return '<strong>' + $('<div>').text(f.q).html() + '</strong><br>' + $('<div>').text(f.a).html(); }).join('<hr>');
		$('#jmpai-opt-faq').html(faqHtml || 'پیشنهادی نیست');
		var linkHtml = (a.internal_links || []).map(function (l) {
			var url = String(l.url || ''), shown = url;
			try { shown = decodeURIComponent(url); } catch(e) {}
			var safeUrl = attrText(url);
			var safeShown = $('<div>').text(shown).html();
			return '• ' + $('<div>').text(l.anchor || '').html() + ' → <a href="' + safeUrl + '" target="_blank" rel="noopener">' + safeShown + '</a>';
		}).join('<br>');
		$('#jmpai-opt-links').html(linkHtml || 'پیشنهادی نیست');
		$('#jmpai-opt-table').html(a.suggested_table ? a.suggested_table : 'پیشنهادی نیست');
		var kwHtml = (a.related_keywords || []).map(function (k) { return $('<div>').text(k).html(); }).join('، ');
		$('#jmpai-opt-keywords').html(kwHtml || 'پیشنهادی نیست');
		var altSummary = a.image_alt_summary || {};
		var altHtml = (a.image_alts || []).map(function (it, idx) {
			var safeSrc = attrText(it.src || '');
			var thumb = safeSrc ? '<img src="' + safeSrc + '" alt="" style="width:86px;height:70px;object-fit:cover;border-radius:10px;border:1px solid #e2e8f0;flex:0 0 auto;">' : '';
			return '<div class="jmpai-alt-suggestion" style="display:flex;gap:10px;align-items:center;margin:10px 0;">' + thumb + '<div style="flex:1;min-width:0;"><strong>تصویر ' + (idx + 1) + '</strong><br><input type="text" class="jmpai-input jmpai-opt-alt-input" data-id="' + (it.attachment_id || '') + '" data-src="' + safeSrc + '" value="' + attrText(it.alt || '') + '" placeholder="توضیح واقعی و کوتاه تصویر"></div></div>';
		}).join('');
		var summaryText = 'کل تصاویر: ' + (altSummary.total || 0) + ' | بدون ALT: ' + (altSummary.missing || 0) + ' | ALT ضعیف: ' + (altSummary.weak || 0) + ' | مناسب: ' + (altSummary.good || 0);
		var recommendation = a.image_recommendation || ((altSummary.total || 0) === 0 ? 'این محتوا تصویر ندارد. پیشنهاد می‌شود یک تصویر شاخص و حداقل یک تصویر مرتبط داخل محتوا اضافه کنید.' : 'ALTهای ضعیف یا خالی را قبل از اعمال بازبینی کنید.');
		$('#jmpai-opt-image-alts').html('<div style="margin-bottom:10px;">' + summaryText + '</div><div class="jmpai-hint" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px;margin-bottom:10px;">' + $('<div>').text(recommendation).html() + '</div>' + (altHtml || '<p class="jmpai-hint">برای این محتوا ALT قابل اصلاحی وجود ندارد.</p>'));
		$('#jmpai-opt-image-add-box').toggle((a.target_type || '') !== 'category');
		renderOptAddedImages();
		var available = {
			'#jmpai-opt-use-title': !!a.better_title,
			'#jmpai-opt-use-topic': !!a.better_topic,
			'#jmpai-opt-use-meta': !!a.better_meta,
			'#jmpai-opt-use-excerpt': !!(a.content_excerpt || a.excerpt),
			'#jmpai-opt-use-layout': !!a.layout_suggestions,
			'#jmpai-opt-use-content': !!a.add_content,
			'#jmpai-opt-use-faq': !!(a.new_faq || []).length,
			'#jmpai-opt-use-links': !!(a.internal_links || []).length,
			'#jmpai-opt-use-table': !!a.suggested_table,
			'#jmpai-opt-use-keywords': !!(a.related_keywords || []).length,
			'#jmpai-opt-use-image-alts': !!(a.image_alts || []).length
		};
		Object.keys(available).forEach(function(sel){ $(sel).prop('checked', a.target_type !== 'post' && available[sel]); });
		$('#jmpai-opt-use-manual-links').prop('checked', a.target_type !== 'post');
		$('#jmpai-opt-analysis').removeClass('jmpai-hidden');
	}


	function attrText(value) {
		return String(value || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/'/g, '&#39;');
	}

	function renderOptAddedImages() {
		var $box = $('#jmpai-opt-added-images');
		if (!$box.length) { return; }
		$box.empty();
		if (!optAddedImages.length) {
			$box.html('<p class="jmpai-hint" style="margin:8px 0 0;">هنوز تصویری برای افزودن انتخاب نشده است.</p>');
			return;
		}
		optAddedImages.forEach(function(img, index){
			var safeUrl = attrText(img.url);
			var safeAlt = attrText(img.alt);
			var safeTitle = attrText(img.title);
			var safeCaption = attrText(img.caption);
			var isProduct = ($('#jmpai-opt-analysis').data('current-kind') || optType) === 'product';
			var row = '<div class="jmpai-opt-added-image" data-index="' + index + '" style="display:flex;gap:10px;align-items:flex-start;padding:10px;border:1px solid #e2e8f0;border-radius:12px;margin-top:10px;background:#fff;">' +
				'<img src="' + safeUrl + '" alt="" style="width:92px;height:78px;object-fit:cover;border-radius:10px;">' +
				'<div style="flex:1;min-width:0;"><div class="jmpai-opt-meta-grid">' +
				'<label>نام تصویر<input type="text" class="jmpai-input jmpai-opt-new-image-title" value="' + safeTitle + '" placeholder="نام تصویر در رسانه"></label>' +
				'<label>ALT تصویر<input type="text" class="jmpai-input jmpai-opt-new-image-alt" value="' + safeAlt + '" placeholder="ALT مناسب این تصویر"></label>' +
				'<label>توضیح تصویر<input type="text" class="jmpai-input jmpai-opt-new-image-caption" value="' + safeCaption + '" placeholder="توضیح کوتاه اختیاری"></label></div>' +
				'<button type="button" class="jmpai-btn jmpai-btn-ghost jmpai-opt-ai-one" data-index="' + index + '">✨ نام و ALT با AI</button>' +
				'<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:8px;"><label><input type="radio" name="jmpai-opt-featured-image" value="' + index + '" ' + (img.featured ? 'checked' : '') + '> تصویر شاخص</label>' +
				'<label><input type="checkbox" class="jmpai-opt-insert-image" ' + (img.insert !== false ? 'checked' : '') + '> درج داخل محتوا</label>' +
				'<label><input type="checkbox" class="jmpai-opt-gallery-image" ' + (img.gallery !== false ? 'checked' : '') + '> ' + (isProduct ? 'افزودن به گالری محصول' : 'افزودن به گالری مقاله') + '</label>' +
				'<button type="button" class="button-link-delete jmpai-opt-remove-image">حذف</button></div></div></div>';
			$box.append(row);
		});
	}

	$(document).on('click', '#jmpai-opt-add-images', function(){
		if (!window.wp || !wp.media) { alert('کتابخانه رسانه وردپرس بارگذاری نشده است.'); return; }
		optMediaFrame = wp.media({ title: 'انتخاب یا آپلود تصویر برای محتوا', button: { text: 'افزودن تصاویر' }, multiple: true, library: { type: 'image' } });
		optMediaFrame.on('select', function(){
			var selected = optMediaFrame.state().get('selection').toJSON(), newImages = [];
			selected.forEach(function(att){
				if (optAddedImages.some(function(x){ return String(x.attachment_id) === String(att.id); })) { return; }
				var currentTitle = ($('#jmpai-opt-topic').val() || $('#jmpai-opt-title').val() || '').trim();
				var existingAlt = String(att.alt || '').trim();
				var weakExisting = !existingAlt || /(?:\.(?:jpe?g|png|webp|gif)|photo[_ -]|img[_ -]|image[_ -]|dsc[_ -]|wp-content\/uploads|\d{4}[-_ ]\d{1,2}[-_ ]\d{1,2})/i.test(existingAlt) || existingAlt.length < 20;
				var role = optAddedImages.length === 0 ? 'تصویر شاخص' : (optAddedImages.length === 1 ? 'نمای جزئیات' : 'تصویر کاربردی');
				var initialAlt = !weakExisting ? existingAlt : (currentTitle ? (role + ' ' + currentTitle) : 'تصویر مرتبط با این محتوا');
				var image = { attachment_id: att.id || 0, url: att.url || '', filename: att.filename || '', title: att.title || '', caption: att.caption || '', alt: initialAlt, featured: false, insert: false, gallery: true };
				optAddedImages.push(image); newImages.push(image);
			});
			renderOptAddedImages();
			runImageMetadataBatch(newImages, generateOptimizerImageMeta);
		});
		optMediaFrame.open();
	});

	$(document).on('click', '.jmpai-opt-remove-image', function(){
		var index = parseInt($(this).closest('.jmpai-opt-added-image').data('index'), 10);
		if (!isNaN(index)) { optAddedImages.splice(index, 1); }
		if (optAddedImages.length && !optAddedImages.some(function(x){ return x.featured; })) { optAddedImages[0].featured = true; }
		renderOptAddedImages();
	});

	$(document).on('change', 'input[name="jmpai-opt-featured-image"]', function(){
		var selectedIndex = parseInt($(this).val(), 10);
		optAddedImages.forEach(function(img, i){ img.featured = i === selectedIndex; });
	});

	$(document).on('input change', '.jmpai-opt-added-image input', function(){
		var $row = $(this).closest('.jmpai-opt-added-image');
		var index = parseInt($row.data('index'), 10);
		if (isNaN(index) || !optAddedImages[index]) { return; }
		optAddedImages[index].alt = $row.find('.jmpai-opt-new-image-alt').val() || '';
		optAddedImages[index].title = $row.find('.jmpai-opt-new-image-title').val() || '';
		optAddedImages[index].caption = $row.find('.jmpai-opt-new-image-caption').val() || '';
		optAddedImages[index].insert = $row.find('.jmpai-opt-insert-image').is(':checked');
		optAddedImages[index].gallery = $row.find('.jmpai-opt-gallery-image').length ? $row.find('.jmpai-opt-gallery-image').is(':checked') : false;
	});

	function generateOptimizerImageMeta(item) {
		if (!item) { return Promise.resolve(); }
		var subject = ($('#jmpai-opt-topic').val() || $('#jmpai-opt-title').val() || '').trim();
		var context = ($('#jmpai-opt-content').text() || '').substring(0, 1000);
		return smallVisionImage(item.url).then(function(vision){ return runAI('prepare_image_alt', {
			title: subject,
			content_type: ($('#jmpai-opt-analysis').data('current-kind') || optType) === 'product' ? 'product' : 'article',
			position: optAddedImages.indexOf(item) + 1,
			filename: item.filename || '',
			image_title: item.title || '',
			image_alt: item.alt || '',
			image_caption: item.caption || '',
			content_excerpt: context
		}, vision ? { images: [vision] } : {}).catch(function(err){
			if (!vision) { throw err; }
			return runAI('prepare_image_alt', {
				title: subject,
				content_type: ($('#jmpai-opt-analysis').data('current-kind') || optType) === 'product' ? 'product' : 'article',
				position: optAddedImages.indexOf(item) + 1, filename: item.filename || '', image_title: item.title || '',
				image_alt: item.alt || '', image_caption: item.caption || '', content_excerpt: context
			});
		}).then(function(resp){
			var meta = parseAIJSON(resp.raw) || {};
			if (meta.alt) { item.alt = String(meta.alt).trim(); }
			if (meta.title) { item.title = String(meta.title).trim(); }
			if (meta.caption) { item.caption = String(meta.caption).trim(); }
			renderOptAddedImages();
		}).catch(function(){ renderOptAddedImages(); }); });
	}

	$(document).on('click', '#jmpai-opt-ai-images', function(){
		var $btn = $(this).prop('disabled', true).text('در حال تولید نام و ALT…');
		runImageMetadataBatch(optAddedImages, generateOptimizerImageMeta)
			.finally(function(){ $btn.prop('disabled', false).text('✨ ساخت نام و ALT تصاویر با هوش مصنوعی'); });
	});
	$(document).on('click', '.jmpai-opt-ai-one', function(){
		var index = parseInt($(this).data('index'), 10);
		generateOptimizerImageMeta(optAddedImages[index]);
	});

	$(document).on('click', '#jmpai-opt-reanalyze', function(){ beginOptAnalysis($('#jmpai-opt-analysis').data('current-id'), $('#jmpai-opt-analysis').data('current-kind') || optType, true); });

	$(document).on('keydown', '#jmpai-opt-search', function(e){ if (e.key === 'Enter') { e.preventDefault(); optPage = 1; loadOptCandidates(); } });
	$(document).on('click', '#jmpai-opt-search-btn', function(){ optPage = 1; loadOptCandidates(); });
	$(document).on('click', '#jmpai-opt-clear-search', function(){ $('#jmpai-opt-search').val(''); optPage = 1; loadOptCandidates(); });
	if ($('.jmpai-optimizer-page').length) { setTimeout(function(){ if ($('#jmpai-opt-body').length && $('#jmpai-opt-body').text().indexOf('بارگذاری') !== -1) { loadOptCandidates(); } }, 250); }
	// اگر قالب قدیمی از کش لود شد و باکس جستجو نبود، همان‌جا با JS اضافه شود.
	if ($('.jmpai-optimizer-page').length && !$('#jmpai-opt-search').length) {
		$('.jmpai-optimizer-page .jmpai-card').first().prepend('<div class="jmpai-search-box jmpai-opt-search-box" style="background:#fff7ed;border:1px solid #fed7aa;border-radius:14px;padding:14px;margin:14px 0;"><label class="jmpai-label" style="font-weight:700;display:block;margin-bottom:8px;">🔎 جستجو در محتوا</label><div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;"><input type="search" class="jmpai-input" id="jmpai-opt-search" placeholder="نام مقاله، محصول، برگه یا دسته‌بندی را وارد کنید…" style="max-width:520px;min-width:280px;"><button type="button" class="jmpai-btn jmpai-generate" id="jmpai-opt-search-btn">جستجو</button><button type="button" class="jmpai-btn jmpai-btn-ghost" id="jmpai-opt-clear-search">نمایش همه</button></div></div>');
	}

	// ===== لینک‌دهی دستی در آپدیت محتوا =====
	$(document).on('click', '#jmpai-opt-link-tabs .jmpai-tab', function () {
		$('#jmpai-opt-link-tabs .jmpai-tab').removeClass('active');
		$(this).addClass('active');
		state.optLinkTab = $(this).data('tab');
		optSearchContent();
	});
	$(document).on('click', '#jmpai-opt-link-search-btn', optSearchContent);
	$(document).on('keydown', '#jmpai-opt-link-search', function (e) { if (e.key === 'Enter') { e.preventDefault(); optSearchContent(); } });

	function optSearchContent() {
		loader(true, 'جستجوی محتوا…');
		ajax('search_content', { ctype: state.optLinkTab, q: $('#jmpai-opt-link-search').val(), per_page: 100 }).done(function (r) {
			loader(false);
			var $box = $('#jmpai-opt-link-results').empty();
			if (!r.success || !r.data.items.length) { $box.html('<p class="jmpai-hint">موردی یافت نشد.</p>'); return; }
			r.data.items.forEach(function (it) {
				var checked = state.optSelectedLinks.some(function (s) { return String(s.id) === String(it.id); });
				var $row = $('<label class="jmpai-link-item"></label>');
				$row.append('<input type="checkbox" ' + (checked ? 'checked' : '') + ' data-id="' + it.id + '">');
				$row.append('<span class="jmpai-link-title">' + $('<div>').text(it.title).html() + '</span>');
				$row.append('<span class="jmpai-link-date">' + it.date + '</span>');
				$row.data('item', it);
				$box.append($row);
			});
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	}

	$(document).on('change', '#jmpai-opt-link-results .jmpai-link-item input[type=checkbox]', function () {
		var it = $(this).closest('.jmpai-link-item').data('item');
		if (this.checked) {
			if (!state.optSelectedLinks.some(function (s) { return String(s.id) === String(it.id); })) { state.optSelectedLinks.push(it); }
		} else {
			state.optSelectedLinks = state.optSelectedLinks.filter(function (s) { return String(s.id) !== String(it.id); });
		}
		renderOptSelectedLinks();
	});

	function renderOptSelectedLinks() {
		$('#jmpai-opt-selected-count').text(state.optSelectedLinks.length);
		var $c = $('#jmpai-opt-selected-chips').empty();
		var icon = { post: '📝', page: '📄', product: '🛒', category: '🗂️' };
		state.optSelectedLinks.forEach(function (l) {
			var $chip = $('<span class="jmpai-chip"></span>');
			$chip.html((icon[l.type] || '🔗') + ' ' + $('<div>').text(l.title).html() + ' <b data-id="' + l.id + '">×</b>');
			$c.append($chip);
		});
	}

	$(document).on('click', '#jmpai-opt-selected-chips .jmpai-chip b', function () {
		var id = String($(this).data('id'));
		state.optSelectedLinks = state.optSelectedLinks.filter(function (s) { return String(s.id) !== id; });
		renderOptSelectedLinks();
		$('#jmpai-opt-link-results .jmpai-link-item input[data-id="' + id + '"]').prop('checked', false);
	});

	$(document).on('click', '#jmpai-opt-apply-btn', function () {
		if (optBusy || !optAnalysis) { return; }
		var apply = {};
		if ($('#jmpai-opt-use-title').is(':checked')) { apply.title = $('#jmpai-opt-title').val(); }
		if ($('#jmpai-opt-use-topic').is(':checked')) { apply.topic = $('#jmpai-opt-topic').val(); }
		if ($('#jmpai-opt-use-meta').is(':checked')) { apply.meta = $('#jmpai-opt-meta').val(); }
		if ($('#jmpai-opt-use-excerpt').is(':checked')) { apply.excerpt = $('#jmpai-opt-excerpt').val(); }
		if ($('#jmpai-opt-use-layout').is(':checked')) { apply.layout = optAnalysis.layout_suggestions || $('#jmpai-opt-layout').html() || ''; }
		if ($('#jmpai-opt-use-content').is(':checked')) { var editedContent = $('#jmpai-opt-content').html().trim(); if (editedContent && editedContent !== 'پیشنهادی نیست') { apply.add_content = editedContent; } }
		if ($('#jmpai-opt-use-faq').is(':checked')) { apply.faq = optAnalysis.new_faq; }
		if ($('#jmpai-opt-use-links').is(':checked')) { apply.links = optAnalysis.internal_links; }
		if ($('#jmpai-opt-use-manual-links').is(':checked') && state.optSelectedLinks.length) {
			apply.manual_links = state.optSelectedLinks.map(function (l) { return { anchor: l.title, url: l.url, type: l.type }; });
		}
		if ($('#jmpai-opt-use-table').is(':checked')) { var editedTable = $('#jmpai-opt-table').html().trim(); if (editedTable && editedTable !== 'پیشنهادی نیست') { apply.table = editedTable; } }
		if ($('#jmpai-opt-use-keywords').is(':checked')) { apply.related_keywords = optAnalysis.related_keywords; }
		if ($('#jmpai-opt-use-image-alts').is(':checked')) {
			apply.image_alts = [];
			$('.jmpai-opt-alt-input').each(function(){
				apply.image_alts.push({ attachment_id: parseInt($(this).data('id'), 10) || 0, src: $(this).data('src') || '', alt: $(this).val() || '' });
			});
		}
		if (optAddedImages.length) {
			apply.new_images = optAddedImages.map(function(img, index){
				var $row = $('.jmpai-opt-added-image[data-index="' + index + '"]');
				return {
					attachment_id: parseInt(img.attachment_id, 10) || 0,
					alt: $row.find('.jmpai-opt-new-image-alt').val() || img.alt || '',
					title: $row.find('.jmpai-opt-new-image-title').val() || img.title || '',
					caption: $row.find('.jmpai-opt-new-image-caption').val() || img.caption || '',
					featured: $('input[name="jmpai-opt-featured-image"]:checked').val() == index ? 1 : 0,
					insert: $row.find('.jmpai-opt-insert-image').is(':checked') ? 1 : 0,
					gallery: $row.find('.jmpai-opt-gallery-image').length && $row.find('.jmpai-opt-gallery-image').is(':checked') ? 1 : 0
				};
			});
		}

		loader(true, 'اعمال تغییرات…');
		ajax('opt_apply', { post_id: optAnalysis.post_id, apply: JSON.stringify(apply) }).done(function (r) {
			loader(false);
			if (!r.success) { alert(r.data.message || JMPAI.i18n.error); return; }
			var applied = (r.data && r.data.applied) || [];
			var details = applied.length ? '<br><small>موارد اعمال‌شده: ' + $('<div>').text(applied.join('، ')).html() + '</small>' : '';
			var isContentUpdated = !!(r.data && r.data.content_changed);
			var contentStatus = isContentUpdated
				? '<br><strong>متن اصلی محتوا در دیتابیس بررسی شد و تغییر کرده است.</strong>'
				: '<br><strong>متن اصلی محتوا تغییر نکرد؛ فقط سایر بخش‌های انتخاب‌شده (مانند سئو/عنوان) ممکن است ذخیره شده باشند.</strong>';
			var note = (r.data && r.data.notice) ? '<br><small>' + $('<div>').text(r.data.notice).html() + '</small>' : '';
			$('#jmpai-opt-result').html('✅ ذخیره انجام شد. <a href="' + r.data.edit_link + '" target="_blank">ویرایش</a> | <a href="' + r.data.view_link + '" target="_blank">مشاهده</a>' + details + contentStatus + note);
		}).fail(function () { loader(false); alert(JMPAI.i18n.error); });
	});

	// ===== استراتژی محتوایی =====
	$('#jmpai-strategy-btn').on('click', function () {
		loader(true, 'در حال تحلیل سایت…');
		runAI('prepare_strategy', {}).then(function (res) {
			loader(false);
			var data = parseAIJSON(res.raw);
			if (!data) { alert('تحلیل قابل پردازش نبود.'); return; }
			data._stats = res.prep.stats || {};
			renderStrategy(data);
		}).catch(aiError);
	});

	function fillList(sel, items) {
		var $u = $(sel).empty();
		(items || []).forEach(function (it) { $u.append('<li>' + $('<div>').text(it).html() + '</li>'); });
		if (!items || !items.length) { $u.append('<li style="opacity:.5">موردی یافت نشد</li>'); }
	}

	function renderStrategy(s) {
		var st = s._stats || {};
		$('#jmpai-strategy-stats').html(
			'<h3>آمار سایت</h3><div class="jmpai-stats-row">' +
			'<span>مقالات: <b>' + (st.posts || 0) + '</b></span>' +
			'<span>برگه‌ها: <b>' + (st.pages || 0) + '</b></span>' +
			(st.has_woo ? '<span>محصولات: <b>' + (st.products || 0) + '</b></span><span>دسته بدون توضیح: <b>' + (st.empty_cats || 0) + '</b></span>' : '') +
			'<span>مقالات کوتاه: <b>' + (st.thin || 0) + '</b></span>' +
			'<span>کهنه (۶ ماه+): <b>' + (st.stale || 0) + '</b></span></div>'
		);
		fillList('#jmpai-strat-gaps', s.content_gaps);
		fillList('#jmpai-strat-weak', s.weak_descriptions);
		fillList('#jmpai-strat-update', s.update_needed);
		var $cl = $('#jmpai-strat-clusters').empty();
		(s.suggested_clusters || []).forEach(function (c) {
			$cl.append('<li><b>' + $('<div>').text(c.mother).html() + '</b><br><small>' + (c.spokes || []).map(function (x) { return $('<div>').text(x).html(); }).join(' • ') + '</small></li>');
		});
		fillList('#jmpai-strat-actions', s.priority_actions);
		$('#jmpai-strategy-result').removeClass('jmpai-hidden');
	}


	$(document).on('click', '.jmpai-queue-control', function(){
		var $btn=$(this), id=$btn.data('id'), action=$btn.data('action');
		if(action==='delete'&&!confirm('این آیتم از صف حذف شود؟')){return;}
		$btn.prop('disabled',true);
		ajax('queue_control',{id:id,queue_action:action}).done(function(r){
			if(r&&r.success){location.reload();}else{$btn.prop('disabled',false);alert((r&&r.data&&r.data.message)||JMPAI.i18n.error);}
		}).fail(function(){$btn.prop('disabled',false);alert(JMPAI.i18n.error);});
	});

	setContentTypeUI($('#jmpai-content-type').val() || 'article');
	loadJetPostTypes();
})(jQuery);
