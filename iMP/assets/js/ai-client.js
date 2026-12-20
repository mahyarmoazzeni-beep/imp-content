/* iMP — ai-client.js
 * موتور هوش مصنوعی سمت مرورگر | طراحی: امید قدسی زاده — Promptall.ir
 *
 * استراتژی اتصال (به ترتیب تلاش):
 *   ۱) مرورگر مستقیم  → برای GapGPT و هر endpoint با CORS باز (از کانکشن خود کاربر)
 *   ۲) پروکسی CORS مرورگر (اختیاری، در تنظیمات) → باز هم از کانکشن کاربر
 *   ۳) سرور وردپرس (fallback) → فقط اگر سرور به اینترنت دسترسی داشته باشد
 *
 * هدف: کار با کانکشن خود کاربر تا روی سایت‌های لوکال/تحریم‌شده هم کار کند.
 */
window.JMPAIClient = (function () {
	'use strict';

	// پیکربندی از سرور به مرورگر تزریق می‌شود (JMPAI_AI سراسری).
	function cfg() {
		return window.JMPAI_AI || {};
	}

	function providerOrder(preferred, only, exclude) {
		var c = cfg();
		var primary = c.primary_provider || 'gapgpt';
		var all = ['gapgpt', 'gemini', 'openai', 'openmodel'];
		if (all.indexOf(only) !== -1) { return [only]; }
		var first = all.indexOf(preferred) !== -1 ? preferred : (all.indexOf(primary) !== -1 ? primary : 'gapgpt');
		exclude = Array.isArray(exclude) ? exclude : (exclude ? [exclude] : []);
		return [first].concat(all.filter(function (p) { return p !== first; })).filter(function(p){ return exclude.indexOf(p) === -1; });
	}

	function configuredProviders(exclude) {
		exclude = Array.isArray(exclude) ? exclude : (exclude ? [exclude] : []);
		return providerOrder('', '', exclude).filter(function(provider){ return keysOf(provider).length > 0; });
	}

	function keysOf(provider) {
		var c = cfg();
		var raw = String((c.keys && c.keys[provider]) || '').replace(/\r\n?/g, '\n');
		var seen = {};
		return raw.split(/(?:\s+|[,;،]+)\s*/).map(function (k) { return k.trim(); }).filter(function(k){
			if (!k || seen[k]) { return false; }
			seen[k] = true;
			return true;
		});
	}

	function modelOf(provider) {
		var c = cfg();
		return (c.models && c.models[provider]) || (provider === 'gemini' ? 'gemini-2.5-flash' : (provider === 'openmodel' ? 'deepseek-chat' : 'gpt-4o'));
	}

	// کلید محدودشده در همان نشست مرورگر دوباره مصرف نشود؛ کلید بعدی فوراً امتحان می‌شود.
	var keyCooldowns = {};
	function keyId(provider, key) {
		var tail = String(key || '').slice(-10);
		return provider + ':' + tail + ':' + String(key || '').length;
	}
	function keyCooling(provider, key) {
		var until = keyCooldowns[keyId(provider, key)] || 0;
		if (until && until <= Date.now()) { delete keyCooldowns[keyId(provider, key)]; return false; }
		return until > Date.now();
	}
	function markKeyCooldown(provider, key, err) {
		var code = parseInt((err && err.code) || 0, 10) || 0;
		var msg = String((err && err.message) || '').toLowerCase();
		var ttl = 0;
		if (code === 429 || /quota|rate.?limit|resource exhausted/.test(msg)) {
			ttl = 75000;
			var m = msg.match(/retry(?:\s+in|after)?\s*([0-9]+(?:\.[0-9]+)?)/i);
			if (m) { ttl = Math.max(30000, Math.min(900000, Math.ceil(parseFloat(m[1]) * 1000) + 8000)); }
		} else if (code === 401 || code === 403) { ttl = 900000; }
		if (ttl) { keyCooldowns[keyId(provider, key)] = Date.now() + ttl; }
	}

	function endpointOf(provider) {
		var c = cfg();
		if (provider === 'gapgpt') { return (c.gapgpt_base || 'https://api.gapgpt.app/v1').replace(/\/$/, '') + '/chat/completions'; }
		if (provider === 'openai') { return 'https://api.openai.com/v1/chat/completions'; }
		if (provider === 'openmodel') {
			var base = (c.openmodel_base || 'https://api.openmodel.ai/v1').replace(/\/$/, '');
			if (/\/v1\/messages$/i.test(base)) { return base; }
			if (!/\/v1$/i.test(base)) { base += '/v1'; }
			return base + '/messages';
		}
		if (provider === 'gemini') { return 'https://generativelanguage.googleapis.com/v1beta/models/'; }
		return '';
	}

	// ساخت بدنه درخواست بر اساس نوع ارائه‌دهنده.
	function buildRequest(provider, key, system, user, opts) {
		opts = opts || {};
		var url, headers = { 'Content-Type': 'application/json' }, body;

		if (provider === 'gemini') {
			url = endpointOf('gemini') + modelOf('gemini') + ':generateContent?key=' + encodeURIComponent(key);
			var combined = user;
			var parts = [{ text: combined }];
			(opts.images || []).forEach(function (img) {
				var m = /^data:(image\/[^;]+);base64,(.+)$/.exec(img);
				if (m) { parts.push({ inline_data: { mime_type: m[1], data: m[2] } }); }
			});
			var genConfig = {
				temperature: opts.temperature != null ? opts.temperature : 0.4,
				maxOutputTokens: opts.max_tokens || 8192
			};
			if (opts.json) { genConfig.responseMimeType = 'application/json'; }
			if (String(modelOf('gemini')).indexOf('2.5') !== -1) { genConfig.thinkingConfig = { thinkingBudget: 0 }; }
			body = {
				systemInstruction: { parts: [{ text: system || '' }] },
				contents: [{ role: 'user', parts: parts }],
				generationConfig: genConfig
			};
		} else if (provider === 'openmodel') {
			url = endpointOf('openmodel');
			// طبق مستندات OpenModel، X-Api-Key برای Messages API روش ترجیحی است.
			headers['X-Api-Key'] = key;
			headers['anthropic-version'] = '2023-06-01';
			var omContent = [{ type: 'text', text: user }];
			(opts.images || []).forEach(function (img) {
				var m = /^data:(image\/[^;]+);base64,(.+)$/.exec(img);
				if (m) { omContent.push({ type: 'image', source: { type: 'base64', media_type: m[1], data: m[2] } }); }
			});
			body = {
				model: opts.openmodel_model_override || modelOf(provider),
				max_tokens: opts.max_tokens || 4096,
				temperature: opts.temperature != null ? opts.temperature : 0.5,
				system: system || '',
				messages: [{ role: 'user', content: omContent }]
			};
		} else {
			// OpenAI-compatible (GapGPT + OpenAI)
			url = endpointOf(provider);
			headers['Authorization'] = 'Bearer ' + key;
			var content = user;
			if ((opts.images || []).length) {
				content = [{ type: 'text', text: user }];
				(opts.images || []).forEach(function (img) { content.push({ type: 'image_url', image_url: { url: img } }); });
			}
			body = { model: modelOf(provider), messages: [{ role: 'system', content: system }, { role: 'user', content: content }], temperature: opts.temperature != null ? opts.temperature : 0.7, max_tokens: opts.max_tokens || 4096 };
			if (opts.json) { body.response_format = { type: 'json_object' }; }
		}
		return { url: url, headers: headers, body: JSON.stringify(body) };
	}

	// استخراج متن از پاسخ هر ارائه‌دهنده.
	function extractContent(provider, data) {
		if (provider === 'gemini') {
			var parts = (((data.candidates || [])[0] || {}).content || {}).parts || [];
			return parts.map(function (p) { return p.text || ''; }).filter(Boolean).join('\n\n');
		}
		if (provider === 'openmodel') {
			var om = (data.content || []).map(function(p){ return p.text || ''; }).filter(Boolean).join('\n\n');
			if (om) { return om; }
			return (((data.choices || [])[0] || {}).message || {}).content || '';
		}
		return (((data.choices || [])[0] || {}).message || {}).content || '';
	}

	// اعمال پروکسی CORS اگر کاربر تنظیم کرده باشد.
	function applyProxy(url) {
		var c = cfg();
		if (c.cors_proxy) {
			// پروکسی به‌صورت پیشوند: مثلا https://proxy.example/?url=  یا  https://proxy/
			if (c.cors_proxy.indexOf('{url}') !== -1) {
				return c.cors_proxy.replace('{url}', encodeURIComponent(url));
			}
			return c.cors_proxy + url;
		}
		return url;
	}

	// یک تلاش مستقیم از مرورگر.
	function tryBrowser(provider, key, system, user, opts, useProxy) {
		opts = opts || {};
		var req = buildRequest(provider, key, system, user, opts);
		var finalUrl = useProxy ? applyProxy(req.url) : req.url;
		var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
		var timeoutMs = Math.max(60000, Math.min(360000, (parseInt(opts.timeout, 10) || 300) * 1000));
		var timer = controller ? setTimeout(function () { controller.abort(); }, timeoutMs) : null;
		return fetch(finalUrl, { method: 'POST', headers: req.headers, body: req.body, signal: controller ? controller.signal : undefined })
			.then(function (res) {
				if (timer) { clearTimeout(timer); timer = null; }
				return res.text().then(function (txt) {
					var data;
					try { data = JSON.parse(txt); } catch (e) { data = null; }
					if (!res.ok) {
						var msg = (data && data.error && (data.error.message || data.error)) || ('HTTP ' + res.status);
						var err = new Error(msg); err.code = res.status; throw err;
					}
					var content = extractContent(provider, data);
					if (!content) { var e2 = new Error('پاسخ خالی از ' + provider); e2.code = 0; throw e2; }
					return { content: content, provider: provider, via: useProxy ? 'proxy' : 'browser' };
				});
			})
			.catch(function (err) {
				if (timer) { clearTimeout(timer); timer = null; }
				if (err && err.name === 'AbortError') { var te = new Error('مهلت اتصال به سرویس هوش مصنوعی تمام شد.'); te.code = 408; throw te; }
				throw err;
			});
	}

	function serverFailoverOpts(opts) {
		opts = Object.assign({}, opts || {});
		if (opts.only_provider) { return opts; }
		var c = cfg();
		var failed = opts.preferred_provider || c.primary_provider || '';
		var excluded = Array.isArray(opts.exclude_providers) ? opts.exclude_providers.slice() : (opts.exclude_providers ? [opts.exclude_providers] : []);
		if (failed && excluded.indexOf(failed) === -1) { excluded.push(failed); }
		var fallback = ['gemini','gapgpt','openai','openmodel'].filter(function(p){
			return p !== failed && excluded.indexOf(p) === -1 && keysOf(p).length > 0;
		})[0] || '';
		if (fallback) {
			opts.preferred_provider = fallback;
			opts.exclude_providers = excluded;
			opts.retries = 0;
		}
		return opts;
	}

	// fallback از طریق سرور وردپرس؛ در timeout تلاش دوم با سرویس جایگزین است، نه همان سرویس خطادار.
	function tryServer(system, user, opts, attempt) {
		opts = opts || {};
		attempt = attempt || 0;
		return new Promise(function (resolve, reject) {
			jQuery.ajax({
				url: JMPAI.ajax_url,
				type: 'POST',
				timeout: Math.max(90000, Math.min(390000, (parseInt(opts.timeout, 10) || 300) * 1000 + 30000)),
				data: {
					action: 'jmpai_server_complete',
					nonce: JMPAI.nonce,
					system: system,
					user: user,
					opts: JSON.stringify(opts || {})
				}
			}).done(function (r) {
				if (r && r.success) { resolve({ content: r.data.content, provider: r.data.provider, via: 'server' }); }
				else {
					var msg = (r && r.data && r.data.message) || 'خطای سرور';
					if (attempt < 1 && /(?:503|502|504|timeout|timed out|cURL error 28)/i.test(msg)) {
						var nextOpts = serverFailoverOpts(opts);
						setTimeout(function(){ tryServer(system, user, nextOpts, attempt + 1).then(resolve, reject); }, 350);
					} else { reject(new Error(msg)); }
				}
			}).fail(function (xhr, status) {
				if (attempt < 1 && (status === 'timeout' || [502,503,504].indexOf(xhr.status) !== -1)) {
					var nextOpts = serverFailoverOpts(opts);
					setTimeout(function(){ tryServer(system, user, nextOpts, attempt + 1).then(resolve, reject); }, 350);
				} else { reject(new Error(status === 'timeout' ? 'مهلت پاسخ سرور تمام شد' : 'سرور در دسترس نیست')); }
			});
		});
	}

	/**
	 * تابع اصلی: تلاش زنجیره‌ای مرورگر → پروکسی → سرور.
	 * @returns {Promise<{content,provider,via}>}
	 */
	function complete(system, user, opts) {
		opts = opts || {};
		var order = providerOrder(opts.preferred_provider || '', opts.only_provider || '', opts.exclude_providers || []);
		var c = cfg();

		// زنجیره‌ی تلاش‌ها را به‌صورت ترتیبی می‌سازیم.
		var attempts = [];
		order.forEach(function (provider) {
			var keys = keysOf(provider);
			keys.forEach(function (key, keyIndex) {
				if (!opts.ignore_key_cooldown && keyCooling(provider, key)) { return; }
				var tries = Math.max(1, Math.min(2, (parseInt(opts.retries, 10) || 0) + 1));
				var configuredModel = modelOf(provider);
				var models = provider === 'openmodel'
					? [configuredModel].concat(configuredModel === 'deepseek-chat' ? [] : ['deepseek-chat']).concat(configuredModel === 'deepseek-reasoner' ? [] : ['deepseek-reasoner'])
					: [null];
				for (var r = 0; r < tries; r++) {
					models.forEach(function(model){
						var variants = (opts.json && provider === 'gapgpt') ? [false, true] : [false];
						variants.forEach(function(noJsonFormat){
							attempts.push({ type: 'browser', provider: provider, key: key, keyIndex: keyIndex + 1, keyCount: keys.length, model: model, noJsonFormat: noJsonFormat });
							if (c.cors_proxy) { attempts.push({ type: 'proxy', provider: provider, key: key, keyIndex: keyIndex + 1, keyCount: keys.length, model: model, noJsonFormat: noJsonFormat }); }
						});
					});
				}
			});
		});

		var lastError = null;
		var i = 0;

		function next() {
			if (i >= attempts.length) {
				// همه‌ی تلاش‌های مرورگر شکست خورد → سرور (اگر فعال باشد).
				if (c.allow_server) {
					return tryServer(system, user, opts).catch(function (e) {
						throw new Error('تمام مسیرها ناموفق بود. آخرین خطا: ' + (lastError ? lastError.message : e.message));
					});
				}
				throw new Error('اتصال به هوش مصنوعی ناموفق بود' + (lastError ? ': ' + lastError.message : '. کلید API را بررسی کنید.'));
			}
			var a = attempts[i++];
			var attemptOpts = Object.assign({}, opts);
			if (a.model) { attemptOpts.openmodel_model_override = a.model; }
			if (a.noJsonFormat) { attemptOpts.json = false; }
			var p = a.type === 'proxy'
				? tryBrowser(a.provider, a.key, system, user, attemptOpts, true)
				: tryBrowser(a.provider, a.key, system, user, attemptOpts, false);

			return p.then(function(result){
				result.key_index = a.keyIndex || 0;
				result.key_count = a.keyCount || 0;
				return result;
			}).catch(function (err) {
				lastError = err;
				markKeyCooldown(a.provider, a.key, err);
				// خطای CORS/شبکه (code=0 یا undefined و TypeError) → ادامه به تلاش بعدی.
				// خطای 401/403/429 → کلید بعدی (که در attempts هست) ادامه می‌یابد.
				return next();
			});
		}

		return Promise.resolve().then(next);
	}

	// استخراج JSON تمیز از پاسخ مدل؛ مقاوم در برابر ```json، متن اضافه و کامای اضافه.
	function extractJSON(text) {
		if (!text) { return null; }
		text = String(text).replace(/^\uFEFF/, '').trim();

		var candidates = [text];
		var fence = text.match(/```(?:json)?\s*([\s\S]*?)```/i);
		if (fence && fence[1]) { candidates.unshift(fence[1].trim()); }

		function addSlice(open, close) {
			candidates.slice().forEach(function (c) {
				var f = c.indexOf(open), l = c.lastIndexOf(close);
				if (f !== -1 && l !== -1 && l > f) { candidates.push(c.slice(f, l + 1)); }
			});
		}
		addSlice('{', '}');
		addSlice('[', ']');

		for (var i = 0; i < candidates.length; i++) {
			var c = String(candidates[i] || '').trim()
				.replace(/^```(?:json)?\s*/i, '')
				.replace(/\s*```$/i, '')
				.replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F]/g, '')
				.replace(/,\s*([}\]])/g, '$1');
			try { return JSON.parse(c); } catch (e) {}
		}
		return null;
	}

	return {
		complete: complete,
		extractJSON: extractJSON,
		configuredProviders: configuredProviders,
		_debug: { providerOrder: providerOrder, keysOf: keysOf }
	};
})();
