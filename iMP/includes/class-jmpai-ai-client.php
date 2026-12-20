<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * کلاینت هوش مصنوعی با پشتیبانی چند ارائه‌دهنده و چرخش خودکار توکن.
 * تمام کلیدها فقط سمت سرور خوانده می‌شوند و هرگز به کلاینت ارسال نمی‌شوند.
 */
class JMPAI_AI_Client {

	const PROVIDER_GAPGPT = 'gapgpt';
	const PROVIDER_OPENAI = 'openai';
	const PROVIDER_GEMINI = 'gemini';
	const PROVIDER_OPENMODEL = 'openmodel';

	private $settings;

	public function __construct() {
		$this->settings = JMPAI_Settings::get_all();
	}

	/**
	 * اندپوینت‌ها.
	 */
	private function endpoint( $provider ) {
		switch ( $provider ) {
			case self::PROVIDER_GAPGPT:
				return rtrim( $this->settings['gapgpt_base'] ?: 'https://api.gapgpt.app/v1', '/' ) . '/chat/completions';
			case self::PROVIDER_OPENAI:
				return 'https://api.openai.com/v1/chat/completions';
			case self::PROVIDER_OPENMODEL:
				$base = rtrim( $this->settings['openmodel_base'] ?? 'https://api.openmodel.ai/v1', '/' );
				if ( preg_match( '#/v1/messages$#i', $base ) ) { return $base; }
				if ( ! preg_match( '#/v1$#i', $base ) ) { $base .= '/v1'; }
				return $base . '/messages';
			case self::PROVIDER_GEMINI:
				return 'https://generativelanguage.googleapis.com/v1beta/models/';
		}
		return '';
	}

	/**
	 * فهرست کلیدهای فعال یک ارائه‌دهنده (آرایه — برای failover).
	 */
	private function keys( $provider ) {
		$raw = isset( $this->settings[ $provider . '_keys' ] ) ? (string) $this->settings[ $provider . '_keys' ] : '';
		$raw = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		// علاوه بر هر خط، جداکننده‌های رایج ویرگول و سمی‌کالن هم پذیرفته می‌شوند.
		// این کار مانع می‌شود کلید دوم به انتهای کلید اول بچسبد و هنگام سهمیه‌خوردن کلید اول، چرخش انجام نشود.
		$parts = preg_split( '/(?:\s+|[,;،]+)\s*/u', $raw, -1, PREG_SPLIT_NO_EMPTY );
		$keys  = array();
		foreach ( (array) $parts as $key ) {
			$key = trim( (string) $key );
			if ( '' === $key || in_array( $key, $keys, true ) ) { continue; }
			$keys[] = $key;
		}
		return $keys;
	}

	/** شناسه امن کلید برای cooldown؛ خود کلید هرگز ذخیره یا نمایش داده نمی‌شود. */
	private function key_cooldown_name( $provider, $key ) {
		return 'jmpai_ai_cd_' . sanitize_key( $provider ) . '_' . substr( hash( 'sha256', (string) $key ), 0, 18 );
	}

	private function key_is_cooling_down( $provider, $key ) {
		return (bool) get_transient( $this->key_cooldown_name( $provider, $key ) );
	}

	private function response_code( $res ) {
		$code = (int) ( $res['code'] ?? 0 );
		if ( $code > 0 ) { return $code; }
		$msg = (string) ( $res['error'] ?? '' );
		if ( preg_match( '/(?:^|[^0-9])(401|403|408|409|425|429|500|502|503|504)(?:[^0-9]|$)/', $msg, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	private function mark_key_cooldown( $provider, $key, $res ) {
		$code = $this->response_code( $res );
		$msg  = strtolower( (string) ( $res['error'] ?? '' ) );
		$ttl  = 0;
		if ( 429 === $code || false !== strpos( $msg, 'quota' ) || false !== strpos( $msg, 'rate limit' ) ) {
			$ttl = 75;
			if ( preg_match( '/retry(?:\s+in|after)?\s*([0-9]+(?:\.[0-9]+)?)/i', (string) ( $res['error'] ?? '' ), $m ) ) {
				$ttl = (int) ceil( (float) $m[1] ) + 8;
			}
			$ttl = max( 30, min( 900, $ttl ) );
		} elseif ( in_array( $code, array( 401, 403 ), true ) ) {
			$ttl = 900;
		}
		if ( $ttl > 0 ) { set_transient( $this->key_cooldown_name( $provider, $key ), 1, $ttl ); }
	}

	/**
	 * مدل پیش‌فرض هر ارائه‌دهنده.
	 */
	private function model( $provider ) {
		$map = array(
			self::PROVIDER_GAPGPT => $this->settings['gapgpt_model'] ?: 'gpt-4o',
			self::PROVIDER_OPENAI => $this->settings['openai_model'] ?: 'gpt-4o',
			self::PROVIDER_GEMINI => $this->settings['gemini_model'] ?: 'gemini-2.5-flash',
			self::PROVIDER_OPENMODEL => ( $this->settings['openmodel_model'] ?? '' ) ?: 'deepseek-chat',
		);
		return $map[ $provider ] ?? 'gpt-4o';
	}

	/**
	 * ترتیب ارائه‌دهنده‌ها برای تلاش.
	 */
	private function provider_order( $preferred = '', $only = '', $exclude = array() ) {
		$primary = $this->settings['primary_provider'] ?: self::PROVIDER_GAPGPT;
		$all     = array( self::PROVIDER_GAPGPT, self::PROVIDER_GEMINI, self::PROVIDER_OPENAI, self::PROVIDER_OPENMODEL );
		$only    = sanitize_key( $only );
		if ( $only && in_array( $only, $all, true ) ) {
			return array( $only );
		}
		$first   = in_array( $preferred, $all, true ) ? $preferred : ( in_array( $primary, $all, true ) ? $primary : self::PROVIDER_GAPGPT );
		$order   = array_merge( array( $first ), array_diff( $all, array( $first ) ) );
		$exclude = array_map( 'sanitize_key', is_array( $exclude ) ? $exclude : array( $exclude ) );
		return array_values( array_diff( $order, $exclude ) );
	}

	/** ارائه‌دهنده‌هایی که حداقل یک کلید معتبر دارند، به ترتیب اولویت. */
	public function configured_providers( $exclude = array() ) {
		$out = array();
		foreach ( $this->provider_order( '', '', $exclude ) as $provider ) {
			if ( ! empty( $this->keys( $provider ) ) ) { $out[] = $provider; }
		}
		return $out;
	}

	/** اجرای اجباری فقط با یک ارائه‌دهنده؛ کلیدهای همان سرویس همچنان چرخش می‌کنند. */
	public function complete_provider( $provider, $system, $user, $opts = array() ) {
		$opts['only_provider'] = sanitize_key( $provider );
		return $this->complete( $system, $user, $opts );
	}

	/**
	 * درخواست تکمیل متن. خودکار بین ارائه‌دهنده‌ها و کلیدها چرخش می‌کند.
	 *
	 * @param string $system  دستور سیستمی.
	 * @param string $user    پیام کاربر.
	 * @param array  $opts    گزینه‌ها (json => bool، images => آرایه base64، max_tokens).
	 * @return array { success, content, provider, error, usage }
	 */
	public function complete( $system, $user, $opts = array() ) {
		$last_error = '';
		$errors     = array();
		$preferred  = sanitize_key( $opts['preferred_provider'] ?? '' );
		$only       = sanitize_key( $opts['only_provider'] ?? '' );
		$exclude    = $opts['exclude_providers'] ?? array();
		if ( is_string( $exclude ) ) { $exclude = preg_split( '/[,\s]+/', $exclude, -1, PREG_SPLIT_NO_EMPTY ); }
		$retries    = max( 0, min( 2, (int) ( $opts['retries'] ?? 0 ) ) );
		$attempted_any = false;

		foreach ( $this->provider_order( $preferred, $only, $exclude ) as $provider ) {
			$keys = $this->keys( $provider );
			if ( empty( $keys ) ) { continue; }

			$provider_timed_out = false;
			$key_count = count( $keys );
			foreach ( $keys as $key_index => $key ) {
				// کلیدی که همین چند لحظه 429/401/403 داده دوباره مصرف نشود؛ کلید بعدی یا پرووایدر بعدی امتحان می‌شود.
				if ( empty( $opts['ignore_key_cooldown'] ) && $this->key_is_cooling_down( $provider, $key ) ) {
					$errors[] = strtoupper( $provider ) . ': کلید ' . ( $key_index + 1 ) . ' موقتاً در دوره انتظار است.';
					continue;
				}

				$attempted_any = true;
				$res = array( 'success' => false, 'content' => '', 'code' => 0, 'error' => '' );
				for ( $attempt = 0; $attempt <= $retries; $attempt++ ) {
					$res = $this->request( $provider, $key, $system, $user, $opts );
					if ( ! empty( $res['success'] ) ) {
						$res['provider']  = $provider;
						$res['key_index'] = $key_index + 1;
						$res['key_count'] = $key_count;
						return $res;
					}

					$last_error = (string) ( $res['error'] ?? '' );
					$errors[]   = strtoupper( $provider ) . ' / کلید ' . ( $key_index + 1 ) . ': ' . $last_error;
					$code       = $this->response_code( $res );

					// سهمیه یا خطای خود کلید: این کلید cooldown می‌شود و کلید بعدی همان پرووایدر فوراً امتحان خواهد شد.
					if ( in_array( $code, array( 401, 403, 429 ), true )
						|| false !== stripos( $last_error, 'quota' )
						|| false !== stripos( $last_error, 'rate limit' ) ) {
						$this->mark_key_cooldown( $provider, $key, $res );
						break;
					}

					// Timeout شبکه‌ای معمولاً در سطح سرویس/سرور است، نه کلید؛ سریع سراغ پرووایدر بعدی برو.
					if ( $this->is_timeout_error( $res ) ) {
						$provider_timed_out = true;
						break;
					}

					if ( ! $this->is_transient_error( $res ) || $attempt >= $retries ) { break; }
					usleep( 350000 * ( $attempt + 1 ) );
				}

				if ( $provider_timed_out ) { break; }

				$code = $this->response_code( $res );
				// فقط خطاهای وابسته به کلید اجازه می‌دهند کلید بعدی همان سرویس امتحان شود.
				if ( ! in_array( $code, array( 401, 403, 429 ), true )
					&& false === stripos( (string) ( $res['error'] ?? '' ), 'quota' )
					&& false === stripos( (string) ( $res['error'] ?? '' ), 'rate limit' ) ) {
					break;
				}
			}
		}

		$errors = array_values( array_unique( array_filter( $errors ) ) );
		$empty_message = $only
			? sprintf( __( 'برای ارائه‌دهنده %s کلید فعال یا پاسخ معتبر یافت نشد.', 'jmp-ai' ), strtoupper( $only ) )
			: ( $attempted_any ? __( 'تمام پرووایدرها و کلیدهای فعال بررسی شدند، اما پاسخ معتبری دریافت نشد.', 'jmp-ai' ) : __( 'هیچ کلید فعالی برای اتصال به هوش مصنوعی موجود نیست.', 'jmp-ai' ) );
		return array(
			'success' => false,
			'content' => '',
			'code'    => 0,
			'error'   => $last_error ?: $empty_message,
			'errors'  => array_slice( $errors, -8 ),
		);
	}

	private function is_timeout_error( $res ) {
		$msg = strtolower( (string) ( $res['error'] ?? '' ) );
		return false !== strpos( $msg, 'curl error 28' )
			|| false !== strpos( $msg, 'timed out' )
			|| false !== strpos( $msg, 'timeout' )
			|| 408 === $this->response_code( $res );
	}

	private function is_transient_error( $res ) {
		$code = $this->response_code( $res );
		$msg  = strtolower( (string) ( $res['error'] ?? '' ) );
		if ( in_array( $code, array( 0, 408, 425, 500, 502, 503, 504 ), true ) ) { return true; }
		return $this->is_timeout_error( $res ) || false !== strpos( $msg, 'temporarily unavailable' );
	}

	private function request_timeout( $opts ) {
		return max( 60, min( 360, (int) ( $opts['timeout'] ?? 300 ) ) );
	}

	private function use_direct_curl( $opts ) {
		$task = sanitize_key( $opts['task'] ?? '' );
		return ! empty( $opts['direct_curl'] ) || in_array( $task, array( 'generation', 'repair', 'cluster', 'optimizer', 'strategy', 'hybrid', 'hybrid_optimizer', 'image_prompts', 'image_alt', 'connection_test' ), true );
	}

	/**
	 * یک درخواست واقعی.
	 */
	private function request( $provider, $key, $system, $user, $opts ) {
		if ( self::PROVIDER_GEMINI === $provider ) {
			return $this->request_gemini( $key, $system, $user, $opts );
		}
		if ( self::PROVIDER_OPENMODEL === $provider ) {
			return $this->request_openmodel( $key, $system, $user, $opts );
		}
		return $this->request_openai_compatible( $provider, $key, $system, $user, $opts );
	}

	/**
	 * فرمت سازگار با OpenAI (GapGPT و OpenAI).
	 */
	private function request_openai_compatible( $provider, $key, $system, $user, $opts ) {
		$content = $user;
		if ( ! empty( $opts['images'] ) ) {
			$content = array( array( 'type' => 'text', 'text' => $user ) );
			foreach ( $opts['images'] as $img ) {
				$content[] = array(
					'type'      => 'image_url',
					'image_url' => array( 'url' => $img ), // data:image/...;base64,...
				);
			}
		}

		$body = array(
			'model'    => $this->model( $provider ),
			'messages' => array(
				array( 'role' => 'system', 'content' => $system ),
				array( 'role' => 'user', 'content' => $content ),
			),
			'temperature' => isset( $opts['temperature'] ) ? $opts['temperature'] : 0.7,
			'max_tokens'  => isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 4096,
		);
		if ( ! empty( $opts['json'] ) ) {
			$body['response_format'] = array( 'type' => 'json_object' );
		}

		$response = $this->http_post_json(
			$this->endpoint( $provider ),
			array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $key,
			),
			$body,
			$this->request_timeout( $opts ),
			$this->use_direct_curl( $opts )
		);

		$parsed = $this->parse_openai( $response );
		// بعضی درگاه‌های سازگار با OpenAI پارامتر response_format را نمی‌پذیرند.
		if ( empty( $parsed['success'] ) && ! empty( $opts['json'] ) && in_array( (int) ( $parsed['code'] ?? 0 ), array( 400, 415, 422 ), true ) ) {
			unset( $body['response_format'] );
			$response = $this->http_post_json(
				$this->endpoint( $provider ),
				array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key ),
				$body,
				$this->request_timeout( $opts ),
				$this->use_direct_curl( $opts )
			);
			$parsed = $this->parse_openai( $response );
		}
		return $parsed;
	}


	/**
	 * OpenModel برای DeepSeek فقط از Messages API سازگار با Anthropic استفاده می‌کند.
	 * مستندات رسمی: POST /v1/messages با X-Api-Key و anthropic-version.
	 */
	private function request_openmodel( $key, $system, $user, $opts ) {
		$configured_model = trim( (string) $this->model( self::PROVIDER_OPENMODEL ) );
		// اگر مدل انتخابی در حساب کاربر کانال فعال نداشت، مدل‌های رسمی DeepSeek در OpenModel را به‌ترتیب امتحان می‌کنیم.
		// این fallback فقط داخل خانواده DeepSeek است و سپس در سطح بالاتر به Gemini/سرویس بعدی می‌رود.
		$models = array_values( array_unique( array_filter( array( $configured_model, 'deepseek-chat', 'deepseek-reasoner' ) ) ) );
		$errors = array();

		foreach ( $models as $model ) {
			$result = $this->request_openmodel_messages( $key, $system, $user, $opts, $model, false );

			// طبق مستندات X-Api-Key روش ترجیحی است؛ Bearer فقط fallback احراز هویت است.
			if ( empty( $result['success'] ) && in_array( (int) ( $result['code'] ?? 0 ), array( 401, 403 ), true ) ) {
				$result = $this->request_openmodel_messages( $key, $system, $user, $opts, $model, true );
			}

			if ( ! empty( $result['success'] ) ) {
				$result['model'] = $model;
				return $result;
			}

			$errors[] = $model . ': ' . ( $result['error'] ?? 'خطای نامشخص' );

			// خطای شبکه/احراز هویت/سهمیه با تغییر مدل حل نمی‌شود؛ سریع به سرویس بعدی برو.
			if ( $this->is_timeout_error( $result ) || in_array( (int) ( $result['code'] ?? 0 ), array( 401, 403, 408, 429, 500, 502, 503, 504 ), true ) ) {
				return $result;
			}

			// فقط برای خطای نبودن کانال/مدل، مدل جایگزین مستندشده را امتحان کن.
			if ( ! $this->is_openmodel_channel_error( $result ) ) {
				return $result;
			}
		}

		return array(
			'success' => false,
			'content' => '',
			'code'    => 404,
			'error'   => implode( ' | ', array_unique( $errors ) ),
		);
	}

	/** یک درخواست Messages API به OpenModel با مدل مشخص. */
	private function request_openmodel_messages( $key, $system, $user, $opts, $model, $use_bearer = false ) {
		$content = array( array( 'type' => 'text', 'text' => $user ) );
		if ( ! empty( $opts['images'] ) ) {
			foreach ( $opts['images'] as $img ) {
				if ( preg_match( '#^data:(image/[^;]+);base64,(.+)$#', $img, $m ) ) {
					$content[] = array(
						'type'   => 'image',
						'source' => array( 'type' => 'base64', 'media_type' => $m[1], 'data' => $m[2] ),
					);
				}
			}
		}

		// روی سرور از SSE استفاده می‌کنیم تا در تولیدهای طولانی دریافت داده زودتر آغاز شود
		// و محدودیت‌های ۱۰ تا ۱۲ ثانیه‌ای بعضی هاست‌ها باعث cURL error 28 نشود.
		$can_direct = function_exists( 'curl_init' ) && ! apply_filters( 'jmpai_disable_direct_curl', false );
		$use_stream = $can_direct;

		$body = array(
			'model'       => $model,
			'max_tokens'  => isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 4096,
			'temperature' => isset( $opts['temperature'] ) ? (float) $opts['temperature'] : 0.5,
			'system'      => $system,
			'messages'    => array( array( 'role' => 'user', 'content' => $content ) ),
		);
		if ( $use_stream ) {
			$body['stream'] = true;
		}

		$headers = array(
			'Content-Type'      => 'application/json',
			'anthropic-version' => '2023-06-01',
			'Accept'            => $use_stream ? 'text/event-stream' : 'application/json',
		);
		if ( $use_bearer ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		} else {
			$headers['X-Api-Key'] = $key;
		}

		$response = $this->http_post_json(
			$this->endpoint( self::PROVIDER_OPENMODEL ),
			$headers,
			$body,
			max( 180, $this->request_timeout( $opts ) ),
			$can_direct
		);

		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'content' => '', 'code' => 0, 'error' => $response->get_error_message() );
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = (string) wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			if ( $use_stream || false !== strpos( $raw_body, 'event:' ) || false !== strpos( $raw_body, 'data:' ) ) {
				$streamed = $this->parse_openmodel_sse( $raw_body );
				if ( ! empty( $streamed['content'] ) ) {
					return array(
						'success' => true,
						'content' => $streamed['content'],
						'code'    => $code,
						'error'   => '',
						'usage'   => $streamed['usage'],
					);
				}
			}

			$data = json_decode( $raw_body, true );
			if ( ! empty( $data['content'] ) ) {
				$texts = array();
				foreach ( (array) $data['content'] as $part ) {
					if ( isset( $part['text'] ) ) { $texts[] = $part['text']; }
				}
				$text = trim( implode( "\n\n", $texts ) );
				if ( '' !== $text ) {
					return array(
						'success' => true,
						'content' => $text,
						'code'    => $code,
						'error'   => '',
						'usage'   => $data['usage'] ?? array(),
					);
				}
			}
		}

		$data = json_decode( $raw_body, true );
		$err  = '';
		if ( is_array( $data ) ) {
			if ( isset( $data['error']['message'] ) ) { $err = (string) $data['error']['message']; }
			elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) { $err = $data['error']; }
			elseif ( isset( $data['message'] ) ) { $err = (string) $data['message']; }
			elseif ( isset( $data['detail'] ) ) { $err = is_string( $data['detail'] ) ? $data['detail'] : wp_json_encode( $data['detail'], JSON_UNESCAPED_UNICODE ); }
		}
		if ( '' === trim( $err ) ) {
			$stream_error = $this->extract_openmodel_sse_error( $raw_body );
			$err = $stream_error ?: wp_remote_retrieve_response_message( $response );
		}
		return array( 'success' => false, 'content' => '', 'code' => $code, 'error' => "[$code] $err" );
	}

	/** پارس امن SSE فرمت Anthropic/OpenModel. */
	private function parse_openmodel_sse( $raw ) {
		$text  = '';
		$usage = array();
		$blocks = preg_split( "/\r?\n\r?\n/", (string) $raw );
		foreach ( (array) $blocks as $block ) {
			$lines = preg_split( "/\r?\n/", trim( $block ) );
			foreach ( (array) $lines as $line ) {
				if ( 0 !== strpos( $line, 'data:' ) ) { continue; }
				$json = trim( substr( $line, 5 ) );
				if ( '' === $json || '[DONE]' === $json ) { continue; }
				$event = json_decode( $json, true );
				if ( ! is_array( $event ) ) { continue; }
				if ( isset( $event['delta']['text'] ) ) {
					$text .= (string) $event['delta']['text'];
				} elseif ( isset( $event['content_block']['text'] ) ) {
					$text .= (string) $event['content_block']['text'];
				}
				if ( ! empty( $event['usage'] ) && is_array( $event['usage'] ) ) {
					$usage = array_merge( $usage, $event['usage'] );
				}
				if ( ! empty( $event['message']['usage'] ) && is_array( $event['message']['usage'] ) ) {
					$usage = array_merge( $usage, $event['message']['usage'] );
				}
			}
		}
		return array( 'content' => trim( $text ), 'usage' => $usage );
	}

	/** استخراج پیام خطا از SSE در صورت پاسخ غیرعادی. */
	private function extract_openmodel_sse_error( $raw ) {
		if ( preg_match_all( '/^data:\s*(\{.*\})\s*$/m', (string) $raw, $matches ) ) {
			foreach ( $matches[1] as $json ) {
				$data = json_decode( $json, true );
				if ( ! is_array( $data ) ) { continue; }
				if ( isset( $data['error']['message'] ) ) { return (string) $data['error']['message']; }
				if ( isset( $data['error'] ) && is_string( $data['error'] ) ) { return $data['error']; }
				if ( isset( $data['message'] ) ) { return (string) $data['message']; }
			}
		}
		return '';
	}

	/** آیا OpenModel اعلام کرده کانال/مدل در Messages API در دسترس نیست؟ */
	private function is_openmodel_channel_error( $result ) {
		$msg  = strtolower( (string) ( $result['error'] ?? '' ) );
		$code = (int) ( $result['code'] ?? 0 );
		return 404 === $code
			|| false !== strpos( $msg, 'no channel available' )
			|| false !== strpos( $msg, 'model not found' )
			|| false !== strpos( $msg, 'model unavailable' )
			|| false !== strpos( $msg, 'unsupported model' );
	}


	/**
	 * ارسال JSON با cURL مستقیم برای دور زدن محدودیت‌های ۱۰ تا ۱۲ ثانیه‌ای بعضی هاست‌ها.
	 * اگر cURL در دسترس نباشد، WordPress HTTP API استفاده می‌شود.
	 */
	private function http_post_json( $url, $headers, $body, $timeout = 180, $use_direct = false ) {
		$payload = wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$timeout = max( 60, min( 360, (int) $timeout ) );

		if ( $use_direct && function_exists( 'curl_init' ) && ! apply_filters( 'jmpai_disable_direct_curl', false ) ) {
			$header_lines = array();
			foreach ( (array) $headers as $name => $value ) {
				$header_lines[] = $name . ': ' . $value;
			}
			$ch = curl_init( $url );
			$options = array(
				CURLOPT_POST           => true,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HTTPHEADER     => $header_lines,
				CURLOPT_POSTFIELDS     => $payload,
				CURLOPT_CONNECTTIMEOUT => min( 20, $timeout ),
				CURLOPT_TIMEOUT        => $timeout,
				CURLOPT_NOSIGNAL       => true,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
				CURLOPT_ENCODING       => '',
				CURLOPT_USERAGENT      => 'WordPress/iMP-' . ( defined( 'JMPAI_VERSION' ) ? JMPAI_VERSION : '1.0' ),
			);
			if ( defined( 'CURL_IPRESOLVE_V4' ) ) { $options[ CURLOPT_IPRESOLVE ] = CURL_IPRESOLVE_V4; }
			if ( defined( 'CURL_HTTP_VERSION_1_1' ) ) { $options[ CURLOPT_HTTP_VERSION ] = CURL_HTTP_VERSION_1_1; }
			curl_setopt_array( $ch, $options );
			$raw    = curl_exec( $ch );
			$errno  = curl_errno( $ch );
			$error  = curl_error( $ch );
			$status = (int) curl_getinfo( $ch, defined( 'CURLINFO_RESPONSE_CODE' ) ? CURLINFO_RESPONSE_CODE : CURLINFO_HTTP_CODE );
			curl_close( $ch );
			if ( false === $raw ) {
				return new WP_Error( 'jmpai_curl_' . $errno, 'cURL error ' . $errno . ': ' . $error );
			}
			return array(
				'headers'  => array(),
				'body'     => $raw,
				'response' => array( 'code' => $status, 'message' => 'HTTP ' . $status ),
				'cookies'  => array(),
			);
		}

		return wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'httpversion' => '1.1',
				'headers'     => $headers,
				'body'        => $payload,
				'data_format' => 'body',
			)
		);
	}

	private function parse_openai( $response ) {
		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'content' => '', 'code' => 0, 'error' => $response->get_error_message() );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code >= 200 && $code < 300 && isset( $data['choices'][0]['message']['content'] ) ) {
			return array(
				'success' => true,
				'content' => $data['choices'][0]['message']['content'],
				'code'    => $code,
				'error'   => '',
				'usage'   => $data['usage'] ?? array(),
			);
		}
		$err = $data['error']['message'] ?? wp_remote_retrieve_response_message( $response );
		return array( 'success' => false, 'content' => '', 'code' => $code, 'error' => "[$code] $err" );
	}

	/**
	 * فرمت Gemini.
	 */
	private function request_gemini( $key, $system, $user, $opts ) {
		$model = $this->model( self::PROVIDER_GEMINI );
		$url   = $this->endpoint( self::PROVIDER_GEMINI ) . $model . ':generateContent?key=' . rawurlencode( $key );

		// system و user را در یک پیام ادغام می‌کنیم (سازگار با همه نسخه‌های Gemini،
		// دقیقاً مثل نسخه‌ای که کار می‌کند که systemInstruction جدا نداشت).
		$combined = $user;

		$parts = array( array( 'text' => $combined ) );
		if ( ! empty( $opts['images'] ) ) {
			foreach ( $opts['images'] as $img ) {
				if ( preg_match( '#^data:(image/[^;]+);base64,(.+)$#', $img, $m ) ) {
					$parts[] = array(
						'inline_data' => array(
							'mime_type' => $m[1],
							'data'      => $m[2],
						),
					);
				}
			}
		}

		$gen_config = array(
			'temperature'     => isset( $opts['temperature'] ) ? (float) $opts['temperature'] : 0.4,
			'maxOutputTokens' => ! empty( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 8192,
		);
		if ( ! empty( $opts['json'] ) ) {
			// Gemini با responseMimeType خروجی را واقعاً JSON می‌کند و دیگر ```json برنمی‌گرداند.
			$gen_config['responseMimeType'] = 'application/json';
		}
		if ( false !== strpos( $model, '2.5' ) ) {
			// برای تولید JSON/مقاله، بودجه thinking را صفر می‌کنیم تا خروجی نصفه نشود.
			$gen_config['thinkingConfig'] = array( 'thinkingBudget' => 0 );
		}

		$body = array(
			'systemInstruction' => array(
				'parts' => array( array( 'text' => $system ) ),
			),
			'contents' => array(
				array(
					'role'  => 'user',
					'parts' => $parts,
				),
			),
			'generationConfig' => $gen_config,
		);

		$response = $this->http_post_json(
			$url,
			array( 'Content-Type' => 'application/json' ),
			$body,
			$this->request_timeout( $opts ),
			$this->use_direct_curl( $opts )
		);

		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'content' => '', 'code' => 0, 'error' => $response->get_error_message() );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code >= 200 && $code < 300 && ! empty( $data['candidates'][0]['content']['parts'] ) ) {
			$texts = array();
			foreach ( $data['candidates'][0]['content']['parts'] as $part ) {
				if ( ! empty( $part['text'] ) ) {
					$texts[] = $part['text'];
				}
			}
			return array(
				'success' => true,
				'content' => trim( implode( "\n\n", $texts ) ),
				'code'    => $code,
				'error'   => '',
				'usage'   => $data['usageMetadata'] ?? array(),
			);
		}
		$err = $data['error']['message'] ?? wp_remote_retrieve_response_message( $response );
		return array( 'success' => false, 'content' => '', 'code' => $code, 'error' => "[$code] $err" );
	}

	/**
	 * کمک‌کننده: استخراج JSON تمیز از پاسخ مدل.
	 */
	public static function extract_json( $text ) {
		$text = trim( (string) $text );
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		// اگر مدل پاسخ را داخل fenced code block مثل ```json گذاشت، فقط محتوای همان بلاک را بردار.
		if ( preg_match( '/```(?:json)?\s*([\s\S]*?)```/iu', $text, $m ) && ! empty( $m[1] ) ) {
			$text = trim( $m[1] );
		}
		$text = preg_replace( '/^\s*```(?:json)?\s*/iu', '', $text );
		$text = preg_replace( '/\s*```\s*$/u', '', $text );
		$text = trim( $text );

		$decoded = json_decode( $text, true );
		if ( JSON_ERROR_NONE === json_last_error() ) {
			return $decoded;
		}

		// تلاش ۲: از اولین { تا آخرین }.
		$first = strpos( $text, '{' );
		$last  = strrpos( $text, '}' );
		if ( false !== $first && false !== $last && $last > $first ) {
			$decoded = json_decode( substr( $text, $first, $last - $first + 1 ), true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				return $decoded;
			}
		}

		// تلاش ۳: آرایه.
		$fa = strpos( $text, '[' );
		$la = strrpos( $text, ']' );
		if ( false !== $fa && false !== $la && $la > $fa ) {
			$decoded = json_decode( substr( $text, $fa, $la - $fa + 1 ), true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				return $decoded;
			}
		}

		// تلاش ۴: حذف کاراکترهای کنترلی و کامای اضافه قبل از } یا ].
		$clean = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text );
		$clean = preg_replace( '/,\s*([}\]])/', '$1', $clean );
		if ( $clean !== $text ) {
			$decoded = json_decode( $clean, true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				return $decoded;
			}
		}

		$repaired = self::repair_json_text( $text );
		if ( $repaired !== $text ) {
			$decoded = json_decode( $repaired, true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				return $decoded;
			}
		}

		return null;
	}

	/**
	 * اگر JSON نصفه/کثیف باشد، تا حد ممکن آن را تعمیر می‌کند.
	 */
	private static function repair_json_text( $text ) {
		$text = trim( (string) $text );
		$first_obj = strpos( $text, '{' );
		$first_arr = strpos( $text, '[' );
		$first = false;
		if ( false !== $first_obj && false !== $first_arr ) {
			$first = min( $first_obj, $first_arr );
		} elseif ( false !== $first_obj ) {
			$first = $first_obj;
		} elseif ( false !== $first_arr ) {
			$first = $first_arr;
		}
		if ( false === $first ) {
			return $text;
		}
		$text = substr( $text, $first );
		$out = '';
		$stack = array();
		$in_string = false;
		$escape = false;
		$len = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			if ( $in_string ) {
				if ( $escape ) {
					$out .= $ch;
					$escape = false;
					continue;
				}
				if ( '\\' === $ch ) {
					$out .= $ch;
					$escape = true;
					continue;
				}
				if ( '"' === $ch ) {
					$in_string = false;
					$out .= $ch;
					continue;
				}
				if ( "\n" === $ch || "\r" === $ch ) {
					$out .= '\\n';
					continue;
				}
				$out .= $ch;
				continue;
			}
			if ( '"' === $ch ) {
				$in_string = true;
				$out .= $ch;
				continue;
			}
			if ( '{' === $ch ) {
				$stack[] = '}';
				$out .= $ch;
				continue;
			}
			if ( '[' === $ch ) {
				$stack[] = ']';
				$out .= $ch;
				continue;
			}
			if ( '}' === $ch || ']' === $ch ) {
				if ( ! empty( $stack ) ) {
					array_pop( $stack );
				}
				$out .= $ch;
				continue;
			}
			$out .= $ch;
		}
		if ( $in_string ) {
			$out .= '"';
		}
		$out = preg_replace( '/,\s*$/', '', $out );
		while ( ! empty( $stack ) ) {
			$out = preg_replace( '/,\s*$/', '', $out );
			$out .= array_pop( $stack );
		}
		$out = preg_replace( '/,\s*([}\]])/', '$1', $out );
		return $out;
	}

	/**
	 * استخراج پیشنهادها حتی وقتی Gemini JSON را نصفه یا داخل ```json برگرداند.
	 */
	public static function extract_suggestions( $text ) {
		$data = self::extract_json( $text );
		$out  = array();

		if ( is_array( $data ) ) {
			if ( isset( $data['suggestions'] ) && is_array( $data['suggestions'] ) ) {
				$out = $data['suggestions'];
			} elseif ( isset( $data['titles'] ) && is_array( $data['titles'] ) ) {
				$out = $data['titles'];
			} elseif ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
				$out = $data['items'];
			} elseif ( array_values( $data ) === $data ) {
				$out = $data;
			} elseif ( ! empty( $data['title'] ) && is_string( $data['title'] ) ) {
				// بعضی مدل‌ها به‌جای آرایه، یک آبجکت شامل title و فیلدهای تحلیلی می‌فرستند.
				$out = array( $data['title'] );
			} elseif ( ! empty( $data['suggestion'] ) && is_string( $data['suggestion'] ) ) {
				$out = array( $data['suggestion'] );
			}
		}

		if ( empty( $out ) ) {
			$t = trim( (string) $text );
			if ( preg_match( '/```(?:json)?\s*([\s\S]*?)(?:```|$)/iu', $t, $m ) ) {
				$t = trim( $m[1] );
			}

			// فقط رشته‌های آرایه suggestions/titles؛ هرگز همه کلیدها و مقادیر JSON جمع‌آوری نشوند.
			if ( preg_match( '/["“”\']?(?:suggestions|titles)["“”\']?\s*:\s*\[([\s\S]*?)\]/iu', $t, $m ) ) {
				preg_match_all( '/["“”\']((?:\\.|[^"“”\'\r\n]){8,220})["“”\']/u', $m[1], $mm );
				$out = $mm[1] ?? array();
			}

			// اگر پاسخ آبجکت تحلیلی بود، فقط مقدار title برداشته شود.
			if ( empty( $out ) && preg_match( '/["“”\']?(?:title|عنوان)["“”\']?\s*:\s*["“”\']((?:\\.|[^"“”\'\r\n]){8,220})["“”\']/iu', $t, $m ) ) {
				$out = array( stripcslashes( $m[1] ) );
			}

			// پشتیبانی از خروجی ساده شماره‌دار یا بولت‌دار؛ فقط وقتی پاسخ JSON نیست.
			if ( empty( $out ) && false === strpos( $t, '{' ) && false === strpos( $t, '[' ) ) {
				foreach ( preg_split( '/\r?\n/u', $t ) as $line ) {
					if ( preg_match( '/^\s*(?:[-•*]|[0-9۰-۹]+[.)])\s+(.{8,220})$/u', $line, $m ) ) {
						$out[] = $m[1];
					}
				}
			}
		}

		$clean = array();
		foreach ( $out as $item ) {
			if ( is_array( $item ) ) {
				$item = $item['title'] ?? $item['name'] ?? $item['suggestion'] ?? $item['text'] ?? '';
			}
			$item = trim( wp_strip_all_tags( (string) $item ) );
			$item = preg_replace( '/^[-•*0-9۰-۹.)\s]+/u', '', $item );
			$item = preg_replace( '/^(?:title|suggestion|عنوان|پیشنهاد)\s*[:：-]\s*/iu', '', $item );
			$item = preg_replace( '/\s+/u', ' ', $item );

			if ( preg_match( '/^(?:suggestions?|titles?|json|search[_\s-]*intent|target[_\s-]*audience|keywords?|focus[_\s-]*keyword|meta[_\s-]*description|slug|seo[_\s-]*title)$/iu', $item ) ) {
				continue;
			}
			if ( preg_match( '/^[a-z][a-z0-9_-]{1,40}\s*[:：]/iu', $item ) ) {
				continue;
			}
			$len = function_exists( 'mb_strlen' ) ? mb_strlen( $item, 'UTF-8' ) : strlen( $item );
			if ( $len < 8 || $len > 220 ) {
				continue;
			}
			$clean[] = $item;
		}

		$clean = array_values( array_unique( array_filter( $clean ) ) );
		return array_slice( $clean, 0, 8 );
	}

	/**
	 * ساخت داده قابل نمایش از پاسخ خامی که JSON آن خراب شده ولی متن دارد.
	 */
	public static function fallback_content_data( $raw, $type = 'article', $fallback_title = '' ) {
		$clean = trim( (string) $raw );
		if ( preg_match( '/```(?:json|html)?\s*([\s\S]*?)```/iu', $clean, $m ) ) {
			$clean = trim( $m[1] );
		}
		$title = $fallback_title ?: __( 'محتوای تولیدشده', 'jmp-ai' );
		if ( preg_match( '/"title"\s*:\s*"([^"]{3,200})"/u', $clean, $m ) ) {
			$title = stripcslashes( $m[1] );
		}
		$html = '';
		foreach ( array( 'content_html', 'long_description', 'short_description' ) as $field ) {
			if ( preg_match( '/"' . preg_quote( $field, '/' ) . '"\s*:\s*"([\s\S]*)/u', $clean, $m ) ) {
				$html = $m[1];
				$html = preg_split( '/",\s*"(?:faq|howto|image_prompts|yoast|attributes|tags|suggested_category)"\s*:/u', $html )[0];
				$html = stripcslashes( trim( $html, " \t\n\r\0\x0B\"" ) );
				break;
			}
		}
		if ( '' === trim( $html ) ) {
			$html = wpautop( wp_strip_all_tags( $clean ) );
		}
		return array(
			'title'        => $title,
			'content_html' => $html,
			'long_description' => $html,
			'faq'          => array(),
			'howto'        => array(),
			'image_prompts'=> array(),
			'yoast'        => array( 'focus_keyword' => $title, 'related_keywords' => array(), 'meta_description' => wp_trim_words( wp_strip_all_tags( $html ), 24, '' ), 'slug' => sanitize_title( $title ), 'seo_title' => $title ),
		);
	}

}
