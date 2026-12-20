<?php
/**
 * iMP internal DELTA updater.
 * No remote installers, no arbitrary extraction, and no WordPress plugin-folder replacement.
 * Keep this file backward-compatible and do not ship it in incremental patches.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class JMPAI_Updater {
	const FORMAT       = 'imp-delta-1';
	const LOCK_OPTION  = 'jmpai_update_install_lock';
	const PENDING      = 'jmpai_update_pending';
	const LAST_BACKUP  = 'jmpai_update_last_backup';
	const HISTORY      = 'jmpai_update_history';
	const MAX_ZIP      = 8388608;  // 8 MiB compressed.
	const MAX_FILE     = 5242880;  // 5 MiB per file.
	const MAX_TOTAL    = 12582912; // 12 MiB total changed content.
	const MAX_FILES    = 120;
	const BACKUP_DIR   = 'jmpai-update-backups';

	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_post_jmpai_update_zip', array( $this, 'handle_upload' ) );
		add_action( 'admin_post_jmpai_update_rollback', array( $this, 'handle_rollback' ) );
		add_action( 'admin_init', array( $this, 'recover_interrupted' ), 1 );
	}

	public function menu() {
		add_submenu_page(
			'jmp-ai', 'آپدیت داخلی iMP', 'آپدیت داخلی', 'update_plugins',
			'jmp-ai-updates', array( $this, 'render_page' )
		);
	}

	private static function permit() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'شما مجوز نصب آپدیت را ندارید.', '', array( 'response' => 403 ) );
		}
	}

	private static function fail( $message ) {
		throw new RuntimeException( $message );
	}

	private static function is_path_allowed( $path ) {
		if ( ! is_string( $path ) || '' === $path || strlen( $path ) > 230 ||
			strpos( $path, '\\' ) !== false || strpos( $path, "\0" ) !== false ||
			strpos( $path, '//' ) !== false || $path[0] === '/' ||
			! preg_match( '~^[A-Za-z0-9_./-]+$~D', $path ) ) {
			return false;
		}
		foreach ( explode( '/', $path ) as $part ) {
			if ( $part === '' || $part === '.' || $part === '..' || $part[0] === '.' ) {
				return false;
			}
		}
		if ( $path === 'iMP.php' ) {
			return true;
		}
		if ( in_array( $path, array( 'README.md', 'CHANGELOG.md', 'readme.txt', 'TROUBLESHOOT.md' ), true ) ) {
			return true;
		}
		if ( $path === 'includes/class-jmpai-updater.php' || $path === 'uninstall.php' ) {
			return false; // Recovery engine is immutable in incremental updates.
		}
		if ( ! preg_match( '~^(?:includes|assets|templates|languages|docs)/~', $path ) ) {
			return false;
		}
		return (bool) preg_match( '~\.(?:php|js|css|json|md|txt|svg|po|mo|pot)$~iD', $path );
	}

	private static function root() {
		$root = realpath( JMPAI_PATH );
		if ( ! $root || ! is_dir( $root ) ) {
			self::fail( 'پوشه اصلی افزونه قابل شناسایی نیست.' );
		}
		return rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
	}

	private static function target_path( $relative, $create_parent = false ) {
		if ( ! self::is_path_allowed( $relative ) ) {
			self::fail( 'مسیر غیرمجاز در بسته آپدیت: ' . $relative );
		}
		$root    = self::root();
		$parts   = explode( '/', $relative );
		$base    = array_pop( $parts );
		$current = rtrim( $root, DIRECTORY_SEPARATOR );
		foreach ( $parts as $part ) {
			$current .= DIRECTORY_SEPARATOR . $part;
			if ( is_link( $current ) || ( file_exists( $current ) && ! is_dir( $current ) ) ) {
				self::fail( 'مسیر آپدیت دارای لینک نمادین یا فایل نامعتبر است.' );
			}
			if ( ! is_dir( $current ) && $create_parent && ! @mkdir( $current, 0755 ) && ! is_dir( $current ) ) {
				self::fail( 'امکان ساخت پوشه موردنیاز افزونه نیست: ' . $part );
			}
			if ( is_dir( $current ) && strpos( realpath( $current ) . DIRECTORY_SEPARATOR, $root ) !== 0 ) {
				self::fail( 'مسیر آپدیت از پوشه افزونه خارج شده است.' );
			}
		}
		$target = $current . DIRECTORY_SEPARATOR . $base;
		if ( is_link( $target ) || is_dir( $target ) ) {
			self::fail( 'فایل مقصد دارای ساختار ناامن است: ' . $relative );
		}
		return $target;
	}

	/**
	 * Strict central-directory reader: sees every ZIP entry even when PharData
	 * silently skips unsafe filenames. We never extract arbitrary paths.
	 */
	private static function zip_index( $zip_path ) {
		$data = @file_get_contents( $zip_path );
		if ( ! is_string( $data ) ) {
			self::fail( 'خواندن فهرست ZIP ممکن نیست.' );
		}
		$tail = substr( $data, -65557 );
		$eocd_at = strrpos( $tail, "PK\x05\x06" );
		if ( $eocd_at === false ) {
			self::fail( 'پایان فهرست ZIP پیدا نشد.' );
		}
		$end = strlen( $data ) - strlen( $tail ) + $eocd_at;
		if ( $end + 22 > strlen( $data ) ) {
			self::fail( 'ساختار انتهای ZIP خراب است.' );
		}
		$h = unpack( 'vdisk/vstart/von_disk/vcount/Vsize/Voffset/vcomment', substr( $data, $end + 4, 18 ) );
		if ( $h['disk'] !== 0 || $h['start'] !== 0 || $h['on_disk'] !== $h['count'] ||
			$h['count'] === 0 || $h['count'] > self::MAX_FILES + 1 || $h['count'] === 65535 ||
			$end + 22 + $h['comment'] !== strlen( $data ) ||
			$h['offset'] + $h['size'] !== $end ) {
			self::fail( 'ZIP چندبخشی، ZIP64 یا دارای فهرست غیرمعمول پشتیبانی نمی‌شود.' );
		}
		$names = array();
		$folds = array();
		$cursor = $h['offset'];
		$total = 0;
		for ( $i = 0; $i < $h['count']; $i++ ) {
			if ( substr( $data, $cursor, 4 ) !== "PK\x01\x02" || $cursor + 46 > $end ) {
				self::fail( 'ساختار فهرست فایل‌های ZIP معتبر نیست.' );
			}
			$head = substr( $data, $cursor, 46 );
			$flags = unpack( 'v', substr( $head, 8, 2 ) )[1];
			$method = unpack( 'v', substr( $head, 10, 2 ) )[1];
			$packed = unpack( 'V', substr( $head, 20, 4 ) )[1];
			$size = unpack( 'V', substr( $head, 24, 4 ) )[1];
			$nlen = unpack( 'v', substr( $head, 28, 2 ) )[1];
			$xlen = unpack( 'v', substr( $head, 30, 2 ) )[1];
			$clen = unpack( 'v', substr( $head, 32, 2 ) )[1];
			$disk = unpack( 'v', substr( $head, 34, 2 ) )[1];
			$attrs = unpack( 'V', substr( $head, 38, 4 ) )[1];
			$loffset = unpack( 'V', substr( $head, 42, 4 ) )[1];
			$next = $cursor + 46 + $nlen + $xlen + $clen;
			if ( $next > $end || $nlen === 0 || $disk !== 0 || ( $flags & 1 ) ||
				! in_array( $method, array( 0, 8 ), true ) || $packed === 0xFFFFFFFF || $size === 0xFFFFFFFF ||
				$loffset >= $h['offset'] || $size > self::MAX_FILE || ( $total += $size ) > self::MAX_TOTAL ||
				( ( $attrs >> 16 ) & 0xF000 ) === 0xA000 ) {
				self::fail( 'ZIP دارای ورودی رمزدار، لینک، فشرده‌سازی غیرمجاز یا حجم ناامن است.' );
			}
			$name = substr( $data, $cursor + 46, $nlen );
			if ( $name !== 'manifest.json' &&
				( strpos( $name, 'files/' ) !== 0 || ! self::is_path_allowed( substr( $name, 6 ) ) ) ) {
				self::fail( 'مسیر ناشناخته یا خطرناک در فایل ZIP شناسایی شد: ' . substr( $name, 0, 90 ) );
			}
			$fold = strtolower( $name );
			if ( isset( $folds[ $fold ] ) ) {
				self::fail( 'ورودی تکراری در ZIP مجاز نیست.' );
			}
			$folds[ $fold ] = true;
			$names[ $name ] = $size;
			$cursor = $next;
		}
		if ( $cursor !== $end ) {
			self::fail( 'اندازه فهرست ZIP با اطلاعات فایل‌ها منطبق نیست.' );
		}
		return $names;
	}

	/**
	 * Read ZIP entries without extracting arbitrary paths. PharData is a fallback
	 * for shared hosts without ext-zip; both are standard PHP extensions.
	 */
	private static function archive( $zip_path ) {
		if ( ! is_readable( $zip_path ) || ! is_file( $zip_path ) ) {
			self::fail( 'فایل ZIP پیدا نشد یا قابل خواندن نیست.' );
		}
		$length = filesize( $zip_path );
		if ( $length === false || $length < 32 || $length > self::MAX_ZIP ) {
			self::fail( 'حجم فایل ZIP باید کمتر از ۸ مگابایت باشد.' );
		}
		$handle = fopen( $zip_path, 'rb' );
		$magic  = $handle ? fread( $handle, 4 ) : '';
		if ( $handle ) {
			fclose( $handle );
		}
		if ( $magic !== "PK\x03\x04" ) {
			self::fail( 'فایل انتخابی ZIP استاندارد نیست.' );
		}
		$index = self::zip_index( $zip_path );
		$entries = array();
		$total = 0;
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( $zip->open( $zip_path ) !== true ) {
				self::fail( 'ZIP باز نمی‌شود یا آسیب دیده است.' );
			}
			if ( $zip->numFiles > self::MAX_FILES + 35 ) {
				$zip->close();
				self::fail( 'تعداد ورودی‌های ZIP بیش از حد مجاز است.' );
			}
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$stat = $zip->statIndex( $i );
				$name = isset( $stat['name'] ) ? $stat['name'] : '';
				if ( substr( $name, -1 ) === '/' ) {
					continue;
				}
				$size = (int) $stat['size'];
				if ( $size > self::MAX_FILE || ( $total += $size ) > self::MAX_TOTAL ) {
					$zip->close();
					self::fail( 'محتویات ZIP از سقف مجاز بزرگ‌تر است.' );
				}
				$data = $zip->getFromIndex( $i );
				if ( $data === false || strlen( $data ) !== $size ) {
					$zip->close();
					self::fail( 'خواندن یکی از فایل‌های ZIP ناموفق بود.' );
				}
				if ( ! isset( $index[ $name ] ) || $index[ $name ] !== $size || isset( $entries[ $name ] ) ) {
					$zip->close();
					self::fail( 'فایل تکراری در ZIP وجود دارد.' );
				}
				$entries[ $name ] = $data;
			}
			$zip->close();
		} elseif ( class_exists( 'PharData' ) ) {
			// PHP upload tmp names have no .zip extension; PharData requires it.
			$tmp = @tempnam( sys_get_temp_dir(), 'jmpai-zip-' );
			if ( ! $tmp ) {
				self::fail( 'امکان ساخت فایل موقت خواندن ZIP در هاست نیست.' );
			}
			$named = $tmp . '.zip';
			if ( ! @rename( $tmp, $named ) || ! @copy( $zip_path, $named ) ) {
				@unlink( $tmp );
				@unlink( $named );
				self::fail( 'کپی موقت ZIP برای PharData انجام نشد.' );
			}
			try {
				$phar = new PharData( $named );
				$prefix = 'phar://' . realpath( $named ) . '/';
				foreach ( new RecursiveIteratorIterator( $phar, RecursiveIteratorIterator::LEAVES_ONLY ) as $entry ) {
					$name = substr( $entry->getPathname(), strlen( $prefix ) );
					$size = $entry->getSize();
					if ( ! isset( $index[ $name ] ) || $index[ $name ] !== $size ||
						$size > self::MAX_FILE || ( $total += $size ) > self::MAX_TOTAL || count( $entries ) > self::MAX_FILES ) {
						self::fail( 'تعداد، حجم یا مسیر فایل‌های ZIP غیرمجاز است.' );
					}
					if ( isset( $entries[ $name ] ) || ! $entry->isFile() ) {
						self::fail( 'ZIP شامل فایل تکراری یا نامعتبر است.' );
					}
					$data = file_get_contents( $entry->getPathname() );
					if ( $data === false || strlen( $data ) !== $size ) {
						self::fail( 'خواندن فایل از ZIP ناموفق بود.' );
					}
					$entries[ $name ] = $data;
				}
			} catch ( Exception $e ) {
				self::fail( 'ZIP قابل خواندن نیست: ' . $e->getMessage() );
			} finally {
				@unlink( $named );
			}
		} else {
			self::fail( 'برای آپدیت داخلی، افزونه PHP zip یا Phar باید در هاست فعال باشد.' );
		}
		if ( count( $entries ) !== count( $index ) ) {
			self::fail( 'تعدادی از ورودی‌های ZIP قابل خواندن نبودند یا پنهان شده‌اند.' );
		}
		return $entries;
	}

	private static function valid_hash( $value ) {
		return is_string( $value ) && (bool) preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	private static function validate_main( $data, $version ) {
		if ( ! preg_match( '/^\s*\*\s*Version:\s*([^\r\n]+)\s*$/mi', $data, $m ) || trim( $m[1] ) !== $version ) {
			self::fail( 'شماره نسخه هدر فایل اصلی با نسخه مقصد ZIP مطابقت ندارد.' );
		}
		if ( ! preg_match( '/define\s*\(\s*[\'\"]JMPAI_VERSION[\'\"]\s*,\s*[\'\"]([^\'\"]+)[\'\"]/', $data, $m ) || $m[1] !== $version ) {
			self::fail( 'نسخه ثابت JMPAI_VERSION باید با نسخه بسته برابر باشد.' );
		}
		if ( strpos( $data, 'JMPAI_Updater::instance()' ) === false ) {
			self::fail( 'بسته جدید راه‌اندازی سیستم آپدیت داخلی را حذف کرده است.' );
		}
	}

	/** Preflight is read-only: returns validated manifest and all changed bytes. */
	public static function inspect_package( $zip_path ) {
		$entries = self::archive( $zip_path );
		if ( ! isset( $entries['manifest.json'] ) || strlen( $entries['manifest.json'] ) > 100000 ) {
			self::fail( 'فایل manifest.json در بسته وجود ندارد یا بسیار بزرگ است.' );
		}
		$manifest = json_decode( $entries['manifest.json'], true );
		if ( ! is_array( $manifest ) || ( $manifest['format'] ?? '' ) !== self::FORMAT ||
			( $manifest['plugin'] ?? '' ) !== 'iMP' ) {
			self::fail( 'نوع manifest یا شناسه افزونه معتبر نیست.' );
		}
		$from = $manifest['from_version'] ?? '';
		$to   = $manifest['to_version'] ?? '';
		if ( ! is_string( $from ) || ! is_string( $to ) ||
			! preg_match( '/^\d+\.\d+\.\d+(?:[-.][A-Za-z0-9]+)*$/D', $from ) ||
			! preg_match( '/^\d+\.\d+\.\d+(?:[-.][A-Za-z0-9]+)*$/D', $to ) ||
			$from !== JMPAI_VERSION || ! version_compare( $to, $from, '>' ) ) {
			self::fail( 'این آپدیت مخصوص نسخه ' . $from . ' است؛ نسخه نصب‌شده ' . JMPAI_VERSION . ' است.' );
		}
		global $wp_version;
		if ( isset( $manifest['minimum_php'] ) && version_compare( PHP_VERSION, $manifest['minimum_php'], '<' ) ) {
			self::fail( 'نسخه PHP هاست برای این آپدیت کافی نیست.' );
		}
		if ( isset( $manifest['minimum_wp'] ) && isset( $wp_version ) && version_compare( $wp_version, $manifest['minimum_wp'], '<' ) ) {
			self::fail( 'نسخه وردپرس برای این آپدیت کافی نیست.' );
		}
		if ( ! isset( $manifest['files'] ) || ! is_array( $manifest['files'] ) ||
			! isset( $manifest['delete'] ) || ! is_array( $manifest['delete'] ) ||
			count( $manifest['files'] ) + count( $manifest['delete'] ) > self::MAX_FILES ) {
			self::fail( 'فهرست فایل‌های manifest نامعتبر یا بیش از حد مجاز است.' );
		}
		$seen = array( 'manifest.json' => true );
		$paths = array();
		$changes = array();
		foreach ( $manifest['files'] as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['path'], $item['sha256'] ) ||
				! self::is_path_allowed( $item['path'] ) || ! self::valid_hash( $item['sha256'] ) ||
				! array_key_exists( 'base_sha256', $item ) ||
				( $item['base_sha256'] !== null && ! self::valid_hash( $item['base_sha256'] ) ) ) {
				self::fail( 'اطلاعات یکی از فایل‌های manifest ناقص یا ناامن است.' );
			}
			$path = $item['path'];
			$fold = strtolower( $path );
			if ( isset( $paths[ $fold ] ) ) {
				self::fail( 'مسیر تکراری در فهرست آپدیت وجود دارد.' );
			}
			$paths[ $fold ] = true;
			$entry = 'files/' . $path;
			if ( ! array_key_exists( $entry, $entries ) || ! hash_equals( $item['sha256'], hash( 'sha256', $entries[ $entry ] ) ) ) {
				self::fail( 'هش فایل با بسته آپدیت تطابق ندارد: ' . $path );
			}
			$seen[ $entry ] = true;
			$target = self::target_path( $path );
			$old = is_file( $target ) ? @hash_file( 'sha256', $target ) : null;
			if ( $old !== $item['base_sha256'] ) {
				self::fail( 'فایل نصب‌شده با نسخه مبنای آپدیت فرق دارد: ' . $path );
			}
			$parent = dirname( $target );
			while ( ! is_dir( $parent ) && strlen( $parent ) > strlen( self::root() ) ) {
				$parent = dirname( $parent );
			}
			if ( ! is_writable( $parent ) || ( file_exists( $target ) && ! is_writable( $target ) ) ) {
				self::fail( 'دسترسی نوشتن روی فایل یا پوشه مقصد وجود ندارد: ' . $path );
			}
			$changes[ $path ] = $entries[ $entry ];
		}
		foreach ( $manifest['delete'] as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['path'], $item['base_sha256'] ) ||
				! self::is_path_allowed( $item['path'] ) || ! self::valid_hash( $item['base_sha256'] ) ||
				in_array( $item['path'], array( 'iMP.php', 'includes/class-jmpai-updater.php' ), true ) ) {
				self::fail( 'فهرست فایل‌های حذفی دارای مسیر غیرمجاز است.' );
			}
			$fold = strtolower( $item['path'] );
			if ( isset( $paths[ $fold ] ) ) {
				self::fail( 'مسیر آپدیت و حذف تکراری است.' );
			}
			$paths[ $fold ] = true;
			$target = self::target_path( $item['path'] );
			if ( ! is_file( $target ) || ! hash_equals( $item['base_sha256'], @hash_file( 'sha256', $target ) ?: '' ) || ! is_writable( dirname( $target ) ) ) {
				self::fail( 'فایل قابل حذف با نسخه مبنا تطابق ندارد: ' . $item['path'] );
			}
			$changes[ $item['path'] ] = null;
		}
		if ( ! isset( $changes['iMP.php'] ) || ! is_string( $changes['iMP.php'] ) ) {
			self::fail( 'هر آپدیت باید فایل اصلی iMP.php را با شماره نسخه جدید داشته باشد.' );
		}
		self::validate_main( $changes['iMP.php'], $to );
		if ( count( $entries ) !== count( $seen ) ) {
			self::fail( 'ZIP شامل فایل اضافی خارج از manifest است.' );
		}
		return array( 'manifest' => $manifest, 'changes' => $changes );
	}

	private static function acquire_lock() {
		$token = bin2hex( random_bytes( 12 ) );
		$lock  = get_option( self::LOCK_OPTION, array() );
		if ( is_array( $lock ) && isset( $lock['time'] ) && (int) $lock['time'] < time() - 900 ) {
			delete_option( self::LOCK_OPTION );
		}
		if ( ! add_option( self::LOCK_OPTION, array( 'token' => $token, 'time' => time() ), '', 'no' ) ) {
			self::fail( 'آپدیت دیگری در حال اجراست. چند دقیقه بعد دوباره اقدام کنید.' );
		}
		return $token;
	}

	private static function unlock( $token ) {
		$lock = get_option( self::LOCK_OPTION, array() );
		if ( is_array( $lock ) && ( $lock['token'] ?? '' ) === $token ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	private static function backup_dir() {
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			self::fail( 'مسیر wp-content مشخص نیست.' );
		}
		$dir = rtrim( WP_CONTENT_DIR, '/\\' ) . '/' . self::BACKUP_DIR;
		if ( is_link( $dir ) || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
			self::fail( 'ساخت پوشه امن نسخه پشتیبان ممکن نیست.' );
		}
		$deny = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule mod_access_compat.c>\nDeny from all\n</IfModule>\n";
		if ( ! file_exists( $dir . '/.htaccess' ) && @file_put_contents( $dir . '/.htaccess', $deny ) === false ) {
			self::fail( 'نمی‌توان دسترسی پوشه پشتیبان را مسدود کرد.' );
		}
		if ( ! file_exists( $dir . '/index.php' ) && @file_put_contents( $dir . '/index.php', '<?php http_response_code(403); exit;' ) === false ) {
			self::fail( 'ساخت فایل حفاظت پوشه پشتیبان ممکن نیست.' );
		}
		if ( ! is_writable( $dir ) ) {
			self::fail( 'پوشه نسخه پشتیبان قابل نوشتن نیست.' );
		}
		return $dir;
	}

	private static function cipher_key() {
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) || ! function_exists( 'gzencode' ) || ! function_exists( 'gzdecode' ) || ! function_exists( 'wp_salt' ) ||
			! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			self::fail( 'افزونه OpenSSL با AES-256-GCM برای پشتیبان‌گیری ایمن باید فعال باشد.' );
		}
		return hash( 'sha256', wp_salt( 'auth' ) . '|jmpai-delta-backup-v1', true );
	}

	private static function save_backup( $backup ) {
		$dir = self::backup_dir();
		$key = self::cipher_key();
		$json = wp_json_encode( $backup );
		if ( ! is_string( $json ) ) {
			self::fail( 'ساخت نسخه پشتیبان ممکن نشد.' );
		}
		$bytes = gzencode( $json, 6 );
		$iv = random_bytes( 12 );
		$tag = '';
		$ciphertext = openssl_encrypt( $bytes, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		if ( $ciphertext === false ) {
			self::fail( 'رمزگذاری پشتیبان ناموفق بود.' );
		}
		$name = 'backup-' . bin2hex( random_bytes( 16 ) ) . '.dat';
		$path = $dir . '/' . $name;
		$payload = 'IMPB1' . $iv . $tag . $ciphertext;
		if ( @file_put_contents( $path, $payload, LOCK_EX ) !== strlen( $payload ) ) {
			@unlink( $path );
			self::fail( 'ذخیره کامل فایل پشتیبان ناموفق بود.' );
		}
		@chmod( $path, 0600 );
		return $name;
	}

	private static function load_backup( $name ) {
		if ( ! is_string( $name ) || ! preg_match( '/^backup-[a-f0-9]{32}\.dat$/D', $name ) ) {
			self::fail( 'شناسه نسخه پشتیبان نامعتبر است.' );
		}
		$path = self::backup_dir() . '/' . $name;
		$data = @file_get_contents( $path );
		if ( ! is_string( $data ) || strlen( $data ) < 40 || substr( $data, 0, 5 ) !== 'IMPB1' ) {
			self::fail( 'فایل نسخه پشتیبان یافت نشد یا نامعتبر است.' );
		}
		$key = self::cipher_key();
		$raw = openssl_decrypt( substr( $data, 33 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $data, 5, 12 ), substr( $data, 17, 16 ) );
		if ( $raw === false ) {
			self::fail( 'اعتبار رمزنگاری نسخه پشتیبان تأیید نشد.' );
		}
		$json = gzdecode( $raw );
		$backup = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $backup ) || ! isset( $backup['from'], $backup['to'], $backup['original'], $backup['expected'] ) ||
			! is_array( $backup['original'] ) || ! is_array( $backup['expected'] ) ) {
			self::fail( 'محتویات نسخه پشتیبان قابل اعتماد نیست.' );
		}
		return $backup;
	}

	private static function atomic_write( $path, $data ) {
		$parent = dirname( $path );
		if ( ! is_dir( $parent ) && ! wp_mkdir_p( $parent ) ) {
			self::fail( 'ساخت پوشه مقصد ممکن نیست: ' . basename( $parent ) );
		}
		$tmp = @tempnam( $parent, '.jmpai-' );
		if ( ! $tmp || dirname( $tmp ) !== $parent ) {
			self::fail( 'نمی‌توان فایل موقت آپدیت را در پوشه مقصد ساخت.' );
		}
		try {
			if ( file_put_contents( $tmp, $data, LOCK_EX ) !== strlen( $data ) ) {
				self::fail( 'نوشتن فایل جدید کامل انجام نشد.' );
			}
			$perms = is_file( $path ) ? ( fileperms( $path ) & 0777 ) : 0644;
			@chmod( $tmp, $perms );
			if ( ! @rename( $tmp, $path ) ) {
				self::fail( 'جایگزینی اتمی فایل مقصد ناموفق بود: ' . basename( $path ) );
			}
			if ( substr( $path, -4 ) === '.php' && function_exists( 'opcache_invalidate' ) ) {
				@opcache_invalidate( $path, true );
			}
		} finally {
			if ( is_file( $tmp ) ) {
				@unlink( $tmp );
			}
		}
	}

	private static function apply_changes( $changes ) {
		// Commit the bootstrap LAST, so version and code normally change together.
		$main = $changes['iMP.php'] ?? null;
		unset( $changes['iMP.php'] );
		foreach ( $changes as $relative => $data ) {
			$target = self::target_path( $relative, true );
			if ( $data === null ) {
				if ( is_file( $target ) && ! @unlink( $target ) ) {
					self::fail( 'حذف فایل قدیمی انجام نشد: ' . $relative );
				}
			} else {
				self::atomic_write( $target, $data );
			}
		}
		if ( $main !== null ) {
			self::atomic_write( self::target_path( 'iMP.php' ), $main );
		}
	}

	private static function restore_backup( $name, $manual = false ) {
		$backup = self::load_backup( $name );
		if ( $manual ) {
			if ( JMPAI_VERSION !== $backup['to'] ) {
				self::fail( 'بازگشت نسخه فقط روی نسخه مقصد همین پشتیبان ممکن است.' );
			}
			foreach ( $backup['expected'] as $relative => $hash ) {
				if ( ! self::is_path_allowed( $relative ) ) {
					self::fail( 'مسیر در نسخه پشتیبان نامعتبر است.' );
				}
				$target = self::target_path( $relative );
				$now = is_file( $target ) ? @hash_file( 'sha256', $target ) : null;
				if ( $now !== $hash ) {
					self::fail( 'این فایل پس از آپدیت تغییر کرده و بازگشت خودکار ایمن نیست: ' . $relative );
				}
			}
		}
		$original = array();
		foreach ( $backup['original'] as $relative => $encoded ) {
			if ( ! self::is_path_allowed( $relative ) || ( $encoded !== null && ! is_string( $encoded ) ) ) {
				self::fail( 'مسیر یا داده نسخه پشتیبان نامعتبر است.' );
			}
			$bytes = $encoded === null ? null : base64_decode( $encoded, true );
			if ( $encoded !== null && $bytes === false ) {
				self::fail( 'داده نسخه پشتیبان خراب است.' );
			}
			$original[ $relative ] = $bytes;
		}
		self::apply_changes( $original );
		foreach ( $original as $relative => $data ) {
			$target = self::target_path( $relative );
			$hash = is_file( $target ) ? @hash_file( 'sha256', $target ) : null;
			if ( $hash !== ( $data === null ? null : hash( 'sha256', $data ) ) ) {
				self::fail( 'بازگردانی فایل تأیید نشد: ' . $relative );
			}
		}
		return $backup;
	}

	private static function record_history( $status, $from, $to, $detail = '' ) {
		$history = get_option( self::HISTORY, array() );
		if ( ! is_array( $history ) ) {
			$history = array();
		}
		array_unshift( $history, array(
			'date' => current_time( 'mysql' ),
			'from' => $from,
			'to' => $to,
			'status' => $status,
			'detail' => substr( $detail, 0, 240 ),
			'actor' => get_current_user_id(),
		) );
		update_option( self::HISTORY, array_slice( $history, 0, 12 ), false );
	}

	/** The only mutation entry point for a new update package. */
	public static function install_package( $zip_path, $dry_run = false ) {
		if ( get_option( self::PENDING ) ) {
			self::fail( 'نصب قبلی ناتمام است؛ ابتدا از منوی آپدیت، بازیابی را انجام دهید.' );
		}
		$token = $dry_run ? null : self::acquire_lock();
		$backup_name = null;
		try {
			$plan = self::inspect_package( $zip_path );
			$manifest = $plan['manifest'];
			$changes  = $plan['changes'];
			if ( $dry_run ) {
				return array( 'from' => $manifest['from_version'], 'to' => $manifest['to_version'], 'count' => count( $changes ) );
			}
			if ( get_transient( 'jmpai_queue_worker_lock' ) ) {
				self::fail( 'صف تولید در حال پردازش است. پس از پایان اجرای جاری آپدیت را تکرار کنید.' );
			}
			$original = array();
			$expected = array();
			$old_total = 0;
			foreach ( $changes as $relative => $new ) {
				$target = self::target_path( $relative );
				if ( is_file( $target ) ) {
					$old_size = @filesize( $target );
					if ( $old_size === false || $old_size > self::MAX_FILE || ( $old_total += $old_size ) > self::MAX_TOTAL ) {
						self::fail( 'حجم فایل قدیمی برای پشتیبان امن زیاد است: ' . $relative );
					}
				}
				$old = is_file( $target ) ? @file_get_contents( $target ) : null;
				if ( is_file( $target ) && $old === false ) {
					self::fail( 'خواندن فایل قدیمی برای بکاپ ناموفق بود: ' . $relative );
				}
				$original[ $relative ] = $old === null ? null : base64_encode( $old );
				$expected[ $relative ] = $new === null ? null : hash( 'sha256', $new );
			}
			$backup_name = self::save_backup( array(
				'from' => $manifest['from_version'], 'to' => $manifest['to_version'],
				'original' => $original, 'expected' => $expected,
			) );
			$pending = array( 'file' => $backup_name, 'from' => $manifest['from_version'], 'to' => $manifest['to_version'] );
			update_option( self::PENDING, $pending, false );
			if ( get_option( self::PENDING ) !== $pending ) {
				self::remove_backup_file( $backup_name );
				self::fail( 'ذخیره وضعیت بازیابی در دیتابیس موفق نبود؛ هیچ فایلی جایگزین نشد.' );
			}
			try {
				self::apply_changes( $changes );
				foreach ( $expected as $relative => $expected_hash ) {
					$target = self::target_path( $relative );
					$installed = is_file( $target ) ? @hash_file( 'sha256', $target ) : null;
					if ( $installed !== $expected_hash ) {
						self::fail( 'بررسی نهایی فایل جدید ناموفق بود: ' . $relative );
					}
				}
				$previous = get_option( self::LAST_BACKUP, array() );
				$last = array( 'file' => $backup_name, 'from' => $manifest['from_version'], 'to' => $manifest['to_version'], 'date' => current_time( 'mysql' ) );
				update_option( self::LAST_BACKUP, $last, false );
				if ( get_option( self::LAST_BACKUP ) !== $last ) {
					self::fail( 'ذخیره اطلاعات دکمه بازگشت در دیتابیس تأیید نشد.' );
				}
			} catch ( Throwable $e ) {
				try {
					self::restore_backup( $backup_name );
					if ( isset( $previous ) ) {
						update_option( self::LAST_BACKUP, $previous, false );
					}
					delete_option( self::PENDING );
					self::record_history( 'failed-restored', $manifest['from_version'], $manifest['to_version'], $e->getMessage() );
					self::remove_backup_file( $backup_name );
				} catch ( Throwable $restore_error ) {
					self::fail( 'خطای جدی در نصب و بازگردانی: ' . $e->getMessage() . ' | ' . $restore_error->getMessage() );
				}
				throw $e;
			}
			delete_option( self::PENDING );
			if ( is_array( $previous ) && ! empty( $previous['file'] ) && $previous['file'] !== $backup_name ) {
				self::remove_backup_file( $previous['file'] );
			}
			self::record_history( 'installed', $manifest['from_version'], $manifest['to_version'], count( $changes ) . ' files' );
			return array( 'from' => $manifest['from_version'], 'to' => $manifest['to_version'], 'count' => count( $changes ) );
		} finally {
			if ( $token ) {
				self::unlock( $token );
			}
		}
	}

	private static function remove_backup_file( $name ) {
		if ( is_string( $name ) && preg_match( '/^backup-[a-f0-9]{32}\.dat$/D', $name ) ) {
			@unlink( self::backup_dir() . '/' . $name );
		}
	}

	public static function rollback() {
		$token = self::acquire_lock();
		try {
			if ( get_option( self::PENDING ) ) {
				self::fail( 'ابتدا بازیابی آپدیت ناقص باید انجام شود.' );
			}
			$last = get_option( self::LAST_BACKUP, array() );
			if ( ! is_array( $last ) || empty( $last['file'] ) ) {
				self::fail( 'نسخه پشتیبان قابل بازگشت وجود ندارد.' );
			}
			if ( get_transient( 'jmpai_queue_worker_lock' ) ) {
				self::fail( 'صف تولید در حال پردازش است؛ پس از پایان کار صف، بازگشت را تکرار کنید.' );
			}
			// Verify all current files BEFORE creating a pending recovery journal.
			// A rejected rollback must NEVER auto-overwrite subsequent user edits.
			$preflight = self::load_backup( $last['file'] );
			if ( JMPAI_VERSION !== $preflight['to'] ) {
				self::fail( 'نسخه فعلی با نسخه مقصد بکاپ یکسان نیست.' );
			}
			foreach ( $preflight['expected'] as $relative => $hash ) {
				$target = self::target_path( $relative );
				$actual = is_file( $target ) ? @hash_file( 'sha256', $target ) : null;
				if ( $actual !== $hash ) {
					self::fail( 'بازگشت امن نیست؛ این فایل بعد از آپدیت تغییر کرده است: ' . $relative );
				}
			}
			$pending = array( 'file' => $last['file'], 'from' => $last['from'], 'to' => $last['to'], 'rollback' => true );
			update_option( self::PENDING, $pending, false );
			if ( get_option( self::PENDING ) !== $pending ) {
				self::fail( 'وضعیت بازیابی در دیتابیس ثبت نشد؛ عملیات انجام نشد.' );
			}
			$backup = self::restore_backup( $last['file'] );
			delete_option( self::PENDING );
			self::record_history( 'rolled-back', $backup['to'], $backup['from'] );
			delete_option( self::LAST_BACKUP );
			self::remove_backup_file( $last['file'] );
			return $backup;
		} finally {
			self::unlock( $token );
		}
	}

	/** On the next admin request, repair a patch that was interrupted mid-write. */
	public function recover_interrupted() {
		$pending = get_option( self::PENDING, array() );
		if ( ! is_array( $pending ) || empty( $pending['file'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$lock = get_option( self::LOCK_OPTION, array() );
		if ( is_array( $lock ) && ! empty( $lock['time'] ) && (int) $lock['time'] >= time() - 900 ) {
			return; // Don't interfere with a live request.
		}
		try {
			$backup = self::restore_backup( $pending['file'] );
			delete_option( self::PENDING );
			delete_option( self::LOCK_OPTION );
			$last = get_option( self::LAST_BACKUP, array() );
			if ( is_array( $last ) && ( $last['file'] ?? '' ) === $pending['file'] ) {
				delete_option( self::LAST_BACKUP );
			}
			self::remove_backup_file( $pending['file'] );
			self::record_history( 'interrupted-restored', $backup['from'], $backup['to'] );
			$this->notice( 'آپدیت ناتمام شناسایی و فایل‌های قبلی با موفقیت بازیابی شدند.', false );
		} catch ( Throwable $e ) {
			$this->notice( 'بازیابی خودکار ناموفق: ' . $e->getMessage(), true );
		}
	}

	private function notice( $message, $error ) {
		set_transient( 'jmpai_update_notice_' . get_current_user_id(), array( 'message' => $message, 'error' => $error ), 90 );
	}

	private function redirect() {
		wp_safe_redirect( admin_url( 'admin.php?page=jmp-ai-updates' ) );
		exit;
	}

	public function handle_upload() {
		self::permit();
		check_admin_referer( 'jmpai_update_upload', 'jmpai_update_nonce' );
		$dry = isset( $_POST['jmpai_check_only'] );
		try {
			$f = $_FILES['jmpai_update_zip'] ?? null;
			if ( ! is_array( $f ) || (int) ( $f['error'] ?? 99 ) !== UPLOAD_ERR_OK ||
				! isset( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
				self::fail( 'فایل ZIP درست آپلود نشده است. محدودیت upload_max_filesize هاست را بررسی کنید.' );
			}
			$result = self::install_package( $f['tmp_name'], $dry );
			$this->notice( $dry
				? sprintf( 'بررسی موفق: بسته %s ← %s معتبر است (%d فایل). هیچ فایلی تغییر نکرد.', $result['from'], $result['to'], $result['count'] )
				: sprintf( 'آپدیت با موفقیت نصب شد: %s ← %s (%d فایل). امکان بازگشت نسخه قبلی فعال است.', $result['from'], $result['to'], $result['count'] ), false );
		} catch ( Throwable $e ) {
			$this->notice( 'آپدیت انجام نشد: ' . $e->getMessage(), true );
		}
		$this->redirect();
	}

	public function handle_rollback() {
		self::permit();
		check_admin_referer( 'jmpai_update_rollback', 'jmpai_update_nonce' );
		try {
			$backup = self::rollback();
			$this->notice( 'بازگشت به نسخه ' . $backup['from'] . ' با موفقیت انجام شد.', false );
		} catch ( Throwable $e ) {
			$this->notice( 'بازگشت انجام نشد: ' . $e->getMessage(), true );
		}
		$this->redirect();
	}

	public function render_page() {
		self::permit();
		$notice = get_transient( 'jmpai_update_notice_' . get_current_user_id() );
		delete_transient( 'jmpai_update_notice_' . get_current_user_id() );
		$last = get_option( self::LAST_BACKUP, array() );
		$history = get_option( self::HISTORY, array() );
		?>
		<div class="wrap jmpai-updater-wrap" dir="rtl">
			<h1>آپدیت داخلی iMP</h1>
			<p class="description">فقط فایل‌های تغییرکرده از ZIP اختصاصی آپدیت جایگزین می‌شوند؛ تنظیمات، کلیدهای API، نوشته‌ها، محصولات، اطلاعات پایگاه داده و صف تولید دست‌نخورده می‌مانند.</p>
			<?php if ( $notice && is_array( $notice ) ) : ?>
				<div class="notice <?php echo ! empty( $notice['error'] ) ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>
			<div class="jmpai-update-panel">
				<h2>نسخه فعلی: <code><?php echo esc_html( JMPAI_VERSION ); ?></code></h2>
				<p>بسته ZIP آپدیت باید مخصوص همین نسخه باشد. قبل از نصب، فایل‌های موجود و SHA-256 بسته بررسی می‌شوند.</p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data">
					<input type="hidden" name="action" value="jmpai_update_zip">
					<?php wp_nonce_field( 'jmpai_update_upload', 'jmpai_update_nonce' ); ?>
					<label for="jmpai_update_zip"><strong>فایل ZIP آپدیت</strong></label>
					<input id="jmpai_update_zip" type="file" name="jmpai_update_zip" accept=".zip,application/zip" required>
					<p class="submit">
						<button class="button" type="submit" name="jmpai_check_only" value="1">بررسی بسته بدون نصب</button>
						<button class="button button-primary" type="submit" name="jmpai_install_now" value="1" onclick="return confirm('آپدیت iMP نصب شود؟ بهتر است پیش از هر آپدیت از کل سایت نیز بکاپ داشته باشید.');">نصب آپدیت</button>
					</p>
				</form>
				<p class="description">پیش‌نیاز: PHP OpenSSL و یکی از ZipArchive یا Phar. حداکثر حجم ZIP: ۸ مگابایت. آپدیت‌های فایل هسته آپدیتر با بسته کامل نصب می‌شوند.</p>
			</div>
			<div class="jmpai-update-panel">
				<h2>بازگشت به نسخه قبلی</h2>
				<?php if ( is_array( $last ) && ! empty( $last['file'] ) ) : ?>
					<p>نسخه قابل بازیابی: <strong><?php echo esc_html( $last['from'] ); ?></strong> (آپدیت اخیر به <?php echo esc_html( $last['to'] ); ?>)</p>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" onsubmit="return confirm('تمام فایل‌های تغییرکرده به نسخه قبل برگردند؟');">
						<input type="hidden" name="action" value="jmpai_update_rollback">
						<?php wp_nonce_field( 'jmpai_update_rollback', 'jmpai_update_nonce' ); ?>
						<button class="button button-secondary" type="submit">بازگردانی نسخه <?php echo esc_html( $last['from'] ); ?></button>
					</form>
				<?php else : ?>
					<p class="description">هنوز آپدیتی از طریق این سیستم نصب نشده است. پس از اولین آپدیت، امکان بازگشت به نسخه قبل نمایش داده می‌شود.</p>
				<?php endif; ?>
			</div>
			<?php if ( is_array( $history ) && $history ) : ?>
				<h2>تاریخچه عملیات</h2>
				<table class="widefat striped"><thead><tr><th>زمان</th><th>مبدأ</th><th>مقصد</th><th>نتیجه</th></tr></thead><tbody>
				<?php foreach ( array_slice( $history, 0, 10 ) as $record ) : ?>
					<tr><td><?php echo esc_html( $record['date'] ?? '' ); ?></td><td><?php echo esc_html( $record['from'] ?? '' ); ?></td><td><?php echo esc_html( $record['to'] ?? '' ); ?></td><td><?php echo esc_html( $record['status'] ?? '' ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</div>
		<?php
	}
}
