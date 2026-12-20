<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$s = JMPAI_Settings::get_all();
$hybrid_providers = array();
foreach ( array( 'gapgpt' => 'GapGPT', 'gemini' => 'Gemini', 'openai' => 'OpenAI', 'openmodel' => 'OpenModel/DeepSeek' ) as $provider_key => $provider_label ) {
	if ( ! empty( trim( (string) ( $s[ $provider_key . '_keys' ] ?? '' ) ) ) ) { $hybrid_providers[] = $provider_label; }
}
?>
<div class="wrap jmpai-settings" dir="rtl">
	<h1>تنظیمات iMP</h1>
	<form method="post" action="options.php">
		<?php settings_fields( 'jmpai_settings_group' ); ?>

		<h2>ارائه‌دهنده‌های هوش مصنوعی</h2>
		<p class="description">برای هر سرویس می‌توانید چند کلید (هر خط یک کلید) وارد کنید؛ در صورت اتمام/خطای یکی، خودکار از کلید بعدی استفاده می‌شود.</p>
		<table class="form-table">
			<tr>
				<th>ارائه‌دهنده اصلی</th>
				<td>
					<select name="jmpai_settings[primary_provider]">
						<option value="gapgpt" <?php selected( $s['primary_provider'], 'gapgpt' ); ?>>GapGPT (گپ‌جی‌پی‌تی)</option>
						<option value="gemini" <?php selected( $s['primary_provider'], 'gemini' ); ?>>Gemini</option>
						<option value="openai" <?php selected( $s['primary_provider'], 'openai' ); ?>>OpenAI</option>
						<option value="openmodel" <?php selected( $s['primary_provider'], 'openmodel' ); ?>>OpenModel.ai / DeepSeek</option>
					</select>
				</td>
			</tr>
			<tr>
				<th>کلیدهای GapGPT</th>
				<td>
					<textarea name="jmpai_settings[gapgpt_keys]" rows="3" class="large-text" dir="ltr"><?php echo esc_textarea( $s['gapgpt_keys'] ); ?></textarea>
					<input type="text" name="jmpai_settings[gapgpt_base]" value="<?php echo esc_attr( $s['gapgpt_base'] ); ?>" class="regular-text" dir="ltr" placeholder="Base URL">
					<input type="text" name="jmpai_settings[gapgpt_model]" value="<?php echo esc_attr( $s['gapgpt_model'] ); ?>" class="regular-text" dir="ltr" placeholder="مدل، مثلاً gpt-4o">
				</td>
			</tr>
			<tr>
				<th>کلیدهای Gemini</th>
				<td>
					<textarea name="jmpai_settings[gemini_keys]" rows="3" class="large-text" dir="ltr"><?php echo esc_textarea( $s['gemini_keys'] ); ?></textarea>
					<input type="text" name="jmpai_settings[gemini_model]" value="<?php echo esc_attr( $s['gemini_model'] ); ?>" class="regular-text" dir="ltr" placeholder="gemini-1.5-flash">
				</td>
			</tr>

			<tr>
				<th>کلیدهای OpenModel.ai / DeepSeek</th>
				<td>
					<textarea name="jmpai_settings[openmodel_keys]" rows="3" class="large-text" dir="ltr"><?php echo esc_textarea( $s['openmodel_keys'] ?? '' ); ?></textarea>
					<input type="text" name="jmpai_settings[openmodel_base]" value="<?php echo esc_attr( $s['openmodel_base'] ?? 'https://api.openmodel.ai/v1' ); ?>" class="regular-text" dir="ltr" placeholder="https://api.openmodel.ai/v1">
					<input type="text" name="jmpai_settings[openmodel_model]" value="<?php echo esc_attr( $s['openmodel_model'] ?? 'deepseek-chat' ); ?>" class="regular-text" dir="ltr" placeholder="deepseek-chat" list="jmpai-openmodel-models">
					<datalist id="jmpai-openmodel-models">
						<option value="deepseek-chat"></option>
						<option value="deepseek-reasoner"></option>
						<option value="deepseek-v4-flash"></option>
						<option value="deepseek-v4-pro"></option>
					</datalist>
					<p class="description">اتصال رسمی OpenModel برای DeepSeek از <code>POST https://api.openmodel.ai/v1/messages</code> با هدر <code>X-Api-Key</code> و پروتکل Anthropic Messages انجام می‌شود. مدل پیشنهادی مستندات <code>deepseek-chat</code> است. در صورت نبود کانال، افزونه مدل‌های رسمی DeepSeek را امتحان کرده و سپس به API فعال بعدی مانند Gemini می‌رود.</p>
				</td>
			</tr>
			<tr>
				<th>کلیدهای OpenAI</th>
				<td>
					<textarea name="jmpai_settings[openai_keys]" rows="3" class="large-text" dir="ltr"><?php echo esc_textarea( $s['openai_keys'] ); ?></textarea>
					<input type="text" name="jmpai_settings[openai_model]" value="<?php echo esc_attr( $s['openai_model'] ); ?>" class="regular-text" dir="ltr" placeholder="gpt-4o">
				</td>
			</tr>
		</table>

		<h2>حالت اتصال</h2>
		<p class="description">پیش‌فرض «از مرورگر» است: تماس با هوش مصنوعی از <strong>مرورگر و کانکشن/VPN خود شما</strong> انجام می‌شود. برای سایت‌های لوکال یا سرورهای بدون دسترسی به اینترنت ایده‌آل است — کافی است فیلترشکن روی مرورگرتان روشن باشد.</p>
		<table class="form-table">
			<tr>
				<th>حالت اتصال</th>
				<td>
					<select name="jmpai_settings[connection_mode]">
						<option value="browser" <?php selected( $s['connection_mode'], 'browser' ); ?>>از مرورگر کاربر (کانکشن/VPN شما — پیشنهادی)</option>
						<option value="server" <?php selected( $s['connection_mode'], 'server' ); ?>>از سرور وردپرس (اگر سرور به اینترنت دسترسی دارد)</option>
					</select>
					<p class="description">در حالت مرورگر، اگر اتصال مستقیم نشد و گزینه زیر فعال باشد، خودکار از سرور هم تلاش می‌شود. GapGPT و Gemini معمولاً از مرورگر کار می‌کنند.</p>
				</td>
			</tr>
			<tr>
				<th>تلاش از سرور در صورت شکست مرورگر</th>
				<td><label><input type="checkbox" name="jmpai_settings[allow_server]" value="1" <?php checked( $s['allow_server'], 1 ); ?>> اگر مرورگر نتوانست، از سرور هم امتحان کن</label></td>
			</tr>
			<tr>
				<th>پروکسی CORS (اختیاری)</th>
				<td>
					<input type="text" name="jmpai_settings[cors_proxy]" value="<?php echo esc_attr( $s['cors_proxy'] ); ?>" class="large-text" dir="ltr" placeholder="مثلاً https://my-proxy.example/?url={url}">
					<p class="description">فقط اگر در حالت مرورگر، سرویس CORS را مسدود کرد. می‌توانید از <code>{url}</code> به‌عنوان جای‌گذاری آدرس مقصد استفاده کنید.</p>
				</td>
			</tr>
		</table>

		<h2>برند و لحن</h2>
		<table class="form-table">
			<tr>
				<th>نام برند</th>
				<td><input type="text" name="jmpai_settings[brand_name]" value="<?php echo esc_attr( $s['brand_name'] ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th>لحن</th>
				<td>
					<select name="jmpai_settings[brand_tone]">
						<option value="professional" <?php selected( $s['brand_tone'], 'professional' ); ?>>رسمی</option>
						<option value="shop" <?php selected( $s['brand_tone'], 'shop' ); ?>>فروشگاهی</option>
						<option value="friendly" <?php selected( $s['brand_tone'], 'friendly' ); ?>>دوستانه</option>
						<option value="expert" <?php selected( $s['brand_tone'], 'expert' ); ?>>تخصصی</option>
					</select>
				</td>
			</tr>
			<tr>
				<th>کلمات ممنوعه</th>
				<td><textarea name="jmpai_settings[banned_words]" rows="2" class="large-text"><?php echo esc_textarea( $s['banned_words'] ); ?></textarea></td>
			</tr>
			<tr>
				<th>مزیت‌های رقابتی</th>
				<td><textarea name="jmpai_settings[competitive_adv]" rows="2" class="large-text"><?php echo esc_textarea( $s['competitive_adv'] ); ?></textarea></td>
			</tr>
		</table>

		<h2>کنترل کیفیت و صف</h2>
		<table class="form-table">
			<tr>
				<th>بازبینی هیبریدی چندهوش مصنوعی</th>
				<td>
					<label><input type="checkbox" name="jmpai_settings[hybrid_review_enabled]" value="1" <?php checked( $s['hybrid_review_enabled'] ?? 0, 1 ); ?>> پس از تولید محتوا و هنگام «آپدیت محتوا»، خروجی با سایر APIهای فعال دوباره بررسی و تکمیل شود</label>
					<p class="description">مدل اول محتوا را می‌سازد و هر سرویس فعال دیگر، به‌ترتیب سئو، کامل‌بودن، لحن طبیعی، تکرارها و کمبودهای متن را بازبینی می‌کند. اگر یک سرویس خطا بدهد، عملیات متوقف نمی‌شود و سرویس بعدی ادامه می‌دهد. این گزینه مصرف API و زمان پردازش را افزایش می‌دهد.</p>
					<p class="description"><strong>سرویس‌های دارای کلید:</strong> <?php echo esc_html( $hybrid_providers ? implode( '، ', $hybrid_providers ) : 'هیچ‌کدام' ); ?><?php if ( count( $hybrid_providers ) < 2 ) : ?> — برای بازبینی ترکیبی واقعی حداقل دو سرویس مختلف لازم است.<?php endif; ?></p>
				</td>
			</tr>
			<tr>
				<th>آستانه جلوگیری از محتوای مشابه</th>
				<td><input type="number" name="jmpai_settings[duplicate_threshold]" value="<?php echo esc_attr( $s['duplicate_threshold'] ); ?>" min="55" max="95">٪ <p class="description">موضوع‌های مشابه محتوای سایت یا آیتم‌های فعال صف، بالاتر از این مقدار مسدود می‌شوند. پیشنهاد: ۷۸٪.</p></td>
			</tr>
			<tr>
				<th>تلاش مجدد صف</th>
				<td><input type="number" name="jmpai_settings[queue_retry_minutes]" value="<?php echo esc_attr( $s['queue_retry_minutes'] ); ?>" min="1" max="30"> دقیقه بعد؛ حداکثر <input type="number" name="jmpai_settings[queue_max_attempts]" value="<?php echo esc_attr( $s['queue_max_attempts'] ); ?>" min="1" max="10"> تلاش</td>
			</tr>
		</table>

		<h2>تصاویر</h2>
		<table class="form-table">
			<tr>
				<th>تبدیل به WebP</th>
				<td><label><input type="checkbox" name="jmpai_settings[enable_webp]" value="1" <?php checked( $s['enable_webp'], 1 ); ?>> فعال</label></td>
			</tr>
			<tr>
				<th>کیفیت WebP</th>
				<td><input type="number" name="jmpai_settings[webp_quality]" value="<?php echo esc_attr( $s['webp_quality'] ); ?>" min="10" max="100"> (۱۰ تا ۱۰۰)</td>
			</tr>
			<tr>
				<th>لینک خارجی فقط ویکی‌پدیا</th>
				<td><label><input type="checkbox" name="jmpai_settings[external_wiki_only]" value="1" <?php checked( $s['external_wiki_only'], 1 ); ?>> فعال</label></td>
			</tr>
		</table>

		<h2>شورت‌کد</h2>
		<p>برای نمایش استودیو در یک صفحه مجزا از این شورت‌کد استفاده کنید:</p>
		<code style="font-size:15px;background:#f0f0f1;padding:8px 12px;display:inline-block;">[jmp_ai_studio]</code>

		<?php submit_button( 'ذخیره تنظیمات' ); ?>
	</form>

	<hr>
	<h2>🔌 تست اتصال</h2>
	<p class="description">پس از ذخیره کلیدها، اتصال با همان روش انتخاب‌شده در تنظیمات آزمایش می‌شود. اگر چند کلید برای یک سرویس دارید، همه آن‌ها تا رسیدن به کلید سالم بررسی می‌شوند.</p>
	<p>
		<button type="button" class="button button-secondary" id="jmpai-test-conn">تست همه APIهای واردشده</button>
		<span id="jmpai-test-result" style="margin-right:12px;font-weight:600;white-space:pre-line;display:inline-block;vertical-align:top;"></span>
	</p>
	<script>
	(function(){
		var btn = document.getElementById('jmpai-test-conn');
		if(!btn) return;

		function shortError(err) {
			var msg = String((err && err.message) || err || 'پاسخ معتبری دریافت نشد');
			if (/429|quota|rate.?limit|resource exhausted/i.test(msg)) return 'سهمیه این کلید تمام شده یا موقتاً محدود شده است؛ کلید بعدی بررسی شد';
			if (/401|403|invalid api key|unauthorized/i.test(msg)) return 'کلید نامعتبر یا بدون دسترسی است';
			if (/no channel available/i.test(msg)) return 'کانال مدل انتخاب‌شده فعلاً در دسترس نیست';
			if (/404|not found/i.test(msg)) return 'مدل یا مسیر API در دسترس نیست';
			if (/timeout|timed out|cURL error 28|abort/i.test(msg)) return 'مهلت پاسخ سرویس تمام شد';
			return msg.replace(/https?:\/\/\S+/g, '').slice(0, 180);
		}

		function render(rows, mode) {
			var out = document.getElementById('jmpai-test-result');
			var ok = rows.filter(function(r){ return r.success; }).length;
			var lines = rows.map(function(it){
				var keyInfo = (it.key_count > 1 && it.key_index) ? ' — کلید ' + it.key_index + ' از ' + it.key_count : '';
				var via = it.via ? ' — مسیر ' + ({browser:'مرورگر',proxy:'پروکسی',server:'سرور'}[it.via] || it.via) : '';
				return (it.success ? '✓ ' : '✗ ') + String(it.provider || '').toUpperCase() + ': ' + (it.success ? 'اتصال موفق' : it.message) + keyInfo + via + ' (' + (it.ms || 0) + 'ms)';
			});
			if (ok === rows.length && ok) out.style.color = '#1a7f37';
			else if (ok) out.style.color = '#996800';
			else out.style.color = '#b32d2e';
			out.textContent = (ok ? (ok === rows.length ? '✓ ' : '⚠ ') + ok + ' سرویس از ' + rows.length + ' سرویس پاسخ داد.' : '✗ هیچ سرویس فعالی پاسخ نداد.') + '\nروش تست: ' + mode + (lines.length ? '\n' + lines.join('\n') : '');
		}

		function browserTest() {
			var providers = (window.JMPAIClient && typeof JMPAIClient.configuredProviders === 'function') ? JMPAIClient.configuredProviders([]) : [];
			if (!providers.length) return Promise.reject(new Error('هیچ کلید API فعالی در تنظیمات وارد نشده است.'));
			var rows = [];
			var chain = Promise.resolve();
			providers.forEach(function(provider){
				chain = chain.then(function(){
					var started = Date.now();
					return JMPAIClient.complete('You are a connection test.', 'فقط بنویس: سلام', {
						only_provider: provider,
						preferred_provider: provider,
						max_tokens: 32,
						temperature: 0,
						timeout: 90,
						retries: 0,
						ignore_key_cooldown: true
					}).then(function(result){
						rows.push({provider:provider,success:true,ms:Date.now()-started,via:result.via || 'browser',key_index:result.key_index || 0,key_count:result.key_count || 0});
					}).catch(function(err){
						rows.push({provider:provider,success:false,ms:Date.now()-started,message:shortError(err)});
					});
				});
			});
			return chain.then(function(){ return rows; });
		}

		function serverTest() {
			var fd = new FormData();
			fd.append('action','jmpai_test_connection');
			fd.append('nonce','<?php echo esc_js( wp_create_nonce( 'jmpai_nonce' ) ); ?>');
			return fetch(ajaxurl, { method:'POST', credentials:'same-origin', body:fd })
				.then(function(r){ return r.json(); })
				.then(function(j){
					var data = (j && j.data) ? j.data : {};
					var rows = Array.isArray(data.results) ? data.results : [];
					if (!rows.length && !(j && j.success)) throw new Error(data.message || 'خطای نامشخص');
					return rows;
				});
		}

		btn.addEventListener('click', function(){
			var out = document.getElementById('jmpai-test-result');
			out.textContent = 'در حال تست همه کلیدها و سرویس‌ها…'; out.style.color = '#666';
			btn.disabled = true;
			var mode = (window.JMPAI_AI && JMPAI_AI.connection_mode) || 'server';
			var task = (mode === 'browser' && window.JMPAIClient) ? browserTest() : serverTest();
			task.then(function(rows){
				btn.disabled = false;
				render(rows, mode === 'browser' ? 'اتصال واقعی از مرورگر/مسیرهای جایگزین' : 'اتصال از سرور وردپرس');
			}).catch(function(e){
				btn.disabled = false;
				out.style.color = '#b32d2e';
				out.textContent = '✗ ' + shortError(e);
			});
		});
	})();
	</script>
	<p style="opacity:.6;margin-top:30px;">طراحی و توسعه توسط <strong>Amir2v & امید قدسی زاده</strong> </p>
</div>
