<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * GFCB_Upload — آپلود امن فایل برای فیلدهای فرم مشتری (فاز ۱۲).
 *
 * endpoint: gfcb_upload
 * فایل در wp-content/uploads/gfcb-uploads/ ذخیره می‌شود و یک مرجع (token)
 * برمی‌گرداند که در customer_data ذخیره و در جزئیات رزرو نمایش داده می‌شود.
 *
 * امنیت: whitelist نوع فایل، محدودیت حجم، نام یکتای تصادفی، جلوگیری از اجرا.
 */
class GFCB_Upload {

    const MAX_SIZE  = 5242880; // ۵ مگابایت
    const MAX_FILES = 5;
    const ORPHAN_TTL = DAY_IN_SECONDS;
    const META_DIR   = '.meta';

    /** پسوندها و mimeهای مجاز (whitelist سخت‌گیرانه). */
    private static function allowed(): array {
        return [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'pdf'  => 'application/pdf',
        ];
    }

    public static function init(): void {
        add_action( 'wp_ajax_gfcb_upload', [ __CLASS__, 'ajax_upload' ] );
        add_action( 'wp_ajax_nopriv_gfcb_upload', [ __CLASS__, 'ajax_upload' ] );
    }

    public static function customer_file_urls( $value ): array {
        $tokens = [];
        self::collect_tokens( $value, $tokens );

        $urls = [];

        foreach ( $tokens as $token ) {
            if ( self::is_valid_token( $token ) ) {
                $urls[] = self::url( $token );
            }
        }

        return array_values( array_filter( $urls ) );
    }

    public static function customer_files_html(
        $value,
        string $class = 'gfcb-my-file-link'
    ): string {
        $links = [];

        foreach ( self::customer_file_urls( $value ) as $index => $url ) {
            $links[] = '<a class="'
                . esc_attr( sanitize_html_class( $class ) )
                . '" target="_blank" rel="noopener" href="'
                . esc_url( $url )
                . '">'
                . esc_html( 'مشاهده فایل ' . ( $index + 1 ) )
                . '</a>';
        }

        return $links !== []
            ? implode( '<br>', $links )
            : 'فایل در دسترس نیست.';
    }

    private static function rate_ok(): bool {
        $ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) : 'na';
        $key = 'gfcb_uprl_' . md5( $ip );
        $n   = (int) get_transient( $key );
        if ( $n >= 20 ) { return false; }
        set_transient( $key, $n + 1, 300 );
        return true;
    }

    /** پوشه‌ی امن آپلود؛ در صورت نبود ساخته می‌شود و از فهرست‌گیری/اجرا محافظت می‌شود. */
    private static function dir(): array {
        $uploads = wp_upload_dir();

        if (
            ! empty( $uploads['error'] )
            || empty( $uploads['basedir'] )
            || empty( $uploads['baseurl'] )
        ) {
            return [
                'path'      => '',
                'url'       => '',
                'meta_path' => '',
            ];
        }

        $path = trailingslashit(
            $uploads['basedir']
        ) . 'gfcb-uploads';

        $url = trailingslashit(
            $uploads['baseurl']
        ) . 'gfcb-uploads';

        $meta_path = trailingslashit(
            $path
        ) . self::META_DIR;

        if ( ! is_dir( $path ) ) {
            wp_mkdir_p(
                $path
            );
        }

        if ( is_dir( $path ) ) {
            if ( ! file_exists( $path . '/.htaccess' ) ) {
                file_put_contents(
                    $path . '/.htaccess',
                    "Options -Indexes\n"
                    . "<FilesMatch \"\\.(php|phtml|phar)$\">\n"
                    . "Deny from all\n"
                    . "</FilesMatch>\n",
                    LOCK_EX
                );
            }

            if ( ! file_exists( $path . '/index.html' ) ) {
                file_put_contents(
                    $path . '/index.html',
                    '',
                    LOCK_EX
                );
            }
        }

        if ( ! is_dir( $meta_path ) ) {
            wp_mkdir_p(
                $meta_path
            );
        }

        if ( is_dir( $meta_path ) ) {
            if ( ! file_exists( $meta_path . '/.htaccess' ) ) {
                file_put_contents(
                    $meta_path . '/.htaccess',
                    "Options -Indexes\nDeny from all\n",
                    LOCK_EX
                );
            }

            if ( ! file_exists( $meta_path . '/index.html' ) ) {
                file_put_contents(
                    $meta_path . '/index.html',
                    '',
                    LOCK_EX
                );
            }
        }

        return [
            'path'      => $path,
            'url'       => $url,
            'meta_path' => $meta_path,
        ];
    }
    
    private static function normalize_token(
        string $token
    ): string {
        $token = basename(
            trim( $token )
        );

        if (
            ! preg_match(
                '/^\d{8}-[A-Za-z0-9]{16}\.(jpg|jpeg|png|webp|pdf)$/',
                $token
            )
        ) {
            return '';
        }

        return $token;
    }

    private static function metadata_file(
        string $token
    ): string {
        $token = self::normalize_token(
            $token
        );

        if ( $token === '' ) {
            return '';
        }

        $directory = self::dir();

        if ( empty( $directory['meta_path'] ) ) {
            return '';
        }

        $metadata_key = hash_hmac(
            'sha256',
            $token,
            wp_salt( 'auth' )
        );

        return trailingslashit(
            $directory['meta_path']
        ) . $metadata_key . '.json';
    }

    private static function write_metadata(
        string $token,
        array $metadata
    ): bool {
        $token = self::normalize_token(
            $token
        );

        if ( $token === '' ) {
            return false;
        }

        $metadata_file = self::metadata_file(
            $token
        );

        if ( $metadata_file === '' ) {
            return false;
        }

        $payload = [
            'token'          => $token,
            'status'         => sanitize_key(
                $metadata['status'] ?? 'pending'
            ),
            'reservation_id' => absint(
                $metadata['reservation_id'] ?? 0
            ),
            'created_at'     => absint(
                $metadata['created_at'] ?? time()
            ),
            'updated_at'     => time(),
        ];

        $encoded = wp_json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE
        );

        if ( false === $encoded ) {
            return false;
        }

        return false !== file_put_contents(
            $metadata_file,
            $encoded,
            LOCK_EX
        );
    }

    private static function read_metadata(
        string $token
    ): array {
        $metadata_file = self::metadata_file(
            $token
        );

        if (
            $metadata_file === ''
            || ! is_file( $metadata_file )
        ) {
            return [];
        }

        $contents = file_get_contents(
            $metadata_file
        );

        if ( ! is_string( $contents ) ) {
            return [];
        }

        $decoded = json_decode(
            $contents,
            true
        );

        return is_array( $decoded )
            ? $decoded
            : [];
    }
    
    private static function claim_token(
        string $token,
        int $reservation_id
    ): bool {
        $token = self::normalize_token(
            $token
        );

        if (
            $token === ''
            || $reservation_id <= 0
        ) {
            return false;
        }

        $metadata_file = self::metadata_file(
            $token
        );

        if (
            $metadata_file === ''
            || ! is_file( $metadata_file )
        ) {
            return false;
        }

        $handle = fopen(
            $metadata_file,
            'c+'
        );

        if ( false === $handle ) {
            return false;
        }

        $claimed = false;

        try {
            if ( ! flock( $handle, LOCK_EX ) ) {
                return false;
            }

            rewind(
                $handle
            );

            $contents = stream_get_contents(
                $handle
            );

            $metadata = is_string( $contents )
                ? json_decode( $contents, true )
                : null;

            if (
                ! is_array( $metadata )
                || sanitize_key(
                    $metadata['status'] ?? ''
                ) !== 'pending'
                || absint(
                    $metadata['reservation_id'] ?? 0
                ) !== 0
            ) {
                return false;
            }

            $metadata['token']          = $token;
            $metadata['status']         = 'attached';
            $metadata['reservation_id'] = $reservation_id;
            $metadata['created_at']     = absint(
                $metadata['created_at'] ?? time()
            );
            $metadata['updated_at']     = time();

            $encoded = wp_json_encode(
                $metadata,
                JSON_UNESCAPED_UNICODE
            );

            if ( false === $encoded ) {
                return false;
            }

            rewind(
                $handle
            );

            if ( ! ftruncate( $handle, 0 ) ) {
                return false;
            }

            $written = fwrite(
                $handle,
                $encoded
            );

            if (
                false === $written
                || $written !== strlen( $encoded )
            ) {
                return false;
            }

            fflush(
                $handle
            );

            $claimed = true;

        } finally {
            flock(
                $handle,
                LOCK_UN
            );

            fclose(
                $handle
            );
        }

        return $claimed;
    }

    private static function delete_metadata(
        string $token
    ): void {
        $metadata_file = self::metadata_file(
            $token
        );

        if (
            $metadata_file !== ''
            && is_file( $metadata_file )
        ) {
            wp_delete_file(
                $metadata_file
            );
        }
    }

    private static function collect_tokens(
        $value,
        array &$tokens
    ): void {
        if ( is_array( $value ) ) {
            foreach ( $value as $child ) {
                self::collect_tokens(
                    $child,
                    $tokens
                );
            }

            return;
        }

        if ( ! is_string( $value ) ) {
            return;
        }

        $token = self::normalize_token(
            $value
        );

        if ( $token !== '' ) {
            $tokens[ $token ] = $token;
        }
    }

    private static function tokens_from_customer_data(
        array $customer_data
    ): array {
        $tokens = [];

        self::collect_tokens(
            $customer_data,
            $tokens
        );

        return array_values(
            $tokens
        );
    }
    

    public static function ajax_upload(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );

        if ( ! self::rate_ok() ) {
            wp_send_json_error( [ 'message' => 'تعداد آپلودها زیاد است. کمی بعد دوباره تلاش کنید.' ] );
        }

        if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
            wp_send_json_error( [ 'message' => 'فایلی ارسال نشد.' ] );
        }

        $file = $_FILES['file'];

        $upload_error = isset( $file['error'] )
            ? (int) $file['error']
            : UPLOAD_ERR_NO_FILE;

        if ( $upload_error !== UPLOAD_ERR_OK ) {
            wp_send_json_error(
                [
                    'message' => 'خطا در دریافت فایل.',
                ]
            );
        }

        $tmp_name = isset( $file['tmp_name'] )
            ? (string) $file['tmp_name']
            : '';

        $original_name = isset( $file['name'] )
            ? sanitize_file_name(
                wp_unslash(
                    (string) $file['name']
                )
            )
            : '';

        $file_size = isset( $file['size'] )
            ? (int) $file['size']
            : 0;

        if (
            $tmp_name === ''
            || $original_name === ''
            || $file_size <= 0
            || ! is_uploaded_file( $tmp_name )
        ) {
            wp_send_json_error(
                [
                    'message' => 'فایل ارسال‌شده معتبر نیست.',
                ]
            );
        }

        if ( $file_size > self::MAX_SIZE ) {
            wp_send_json_error(
                [
                    'message' => 'حجم فایل بیش از حد مجاز (۵ مگابایت) است.',
                ]
            );
        }

        // بررسی نوع واقعی فایل (نه فقط پسوند ارسالی).
        $allowed = self::allowed();

        $check = wp_check_filetype_and_ext(
            $tmp_name,
            $original_name,
            $allowed
        );

        $ext = strtolower(
            (string) ( $check['ext'] ?? '' )
        );

        $mime = (string) (
            $check['type'] ?? ''
        );

        if ( $ext === '' || ! isset( $allowed[ $ext ] ) || $allowed[ $ext ] !== $mime ) {
            wp_send_json_error( [ 'message' => 'نوع فایل مجاز نیست. فقط JPG، PNG، WEBP یا PDF.' ] );
        }

        $dir = self::dir();

        if (
            empty( $dir['path'] )
            || empty( $dir['meta_path'] )
            || ! is_dir( $dir['path'] )
            || ! is_dir( $dir['meta_path'] )
        ) {
            wp_send_json_error(
                [
                    'message' => 'پوشه آپلود افزونه در دسترس نیست.',
                ]
            );
        }

        // نام یکتای تصادفی (بدون نام اصلی کاربر برای امنیت).
        $safe_name = gmdate( 'Ymd' ) . '-' . wp_generate_password( 16, false, false ) . '.' . $ext;
        $dest      = trailingslashit( $dir['path'] ) . $safe_name;

        if (
            ! move_uploaded_file(
                $tmp_name,
                $dest
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'ذخیره فایل ناموفق بود.',
                ]
            );
        }

        @chmod( $dest, 0644 );

        // توکن مرجع فایل برای ذخیره در فرم و بازیابی در مدیریت.
        $token = $safe_name;

        $metadata_created = self::write_metadata(
            $token,
            [
                'status'         => 'pending',
                'reservation_id' => 0,
                'created_at'     => time(),
            ]
        );

        if ( ! $metadata_created ) {
            wp_delete_file(
                $dest
            );

            wp_send_json_error(
                [
                    'message' => 'ثبت اطلاعات فایل آپلودشده ناموفق بود.',
                ]
            );
        }

        wp_send_json_success(
            [
                'token'   => $token,
                'name'    => $original_name,
                'url'     => trailingslashit( $dir['url'] ) . $safe_name,
                'message' => 'فایل با موفقیت آپلود شد.',
            ]
        );
    }
    
    public static function is_claimable_token(
        string $token
    ): bool {
        $token = self::normalize_token(
            $token
        );

        if (
            $token === ''
            || ! self::is_valid_token( $token )
        ) {
            return false;
        }

        $metadata = self::read_metadata(
            $token
        );

        return (
            sanitize_key(
                $metadata['status'] ?? ''
            ) === 'pending'
            && absint(
                $metadata['reservation_id'] ?? 0
            ) === 0
        );
    }
    
    public static function attach_customer_files(
        int $reservation_id,
        array $customer_data
    ): bool {
        if ( $reservation_id <= 0 ) {
            return false;
        }

        $tokens = self::tokens_from_customer_data(
            $customer_data
        );

        foreach ( $tokens as $token ) {
            if (
                ! self::claim_token(
                    $token,
                    $reservation_id
                )
            ) {
                return false;
            }
        }

        return true;
    }
    
    public static function delete_customer_files(
        int $reservation_id,
        array $customer_data
    ): void {
        if ( $reservation_id <= 0 ) {
            return;
        }

        $tokens = self::tokens_from_customer_data(
            $customer_data
        );

        $directory = self::dir();

        if ( empty( $directory['path'] ) ) {
            return;
        }

        foreach ( $tokens as $token ) {
            $metadata = self::read_metadata(
                $token
            );

            if ( ! empty( $metadata ) ) {
                $metadata_reservation_id = absint(
                    $metadata['reservation_id'] ?? 0
                );

                $metadata_status = sanitize_key(
                    $metadata['status'] ?? ''
                );

                if (
                    $metadata_status !== 'attached'
                    || $metadata_reservation_id !== $reservation_id
                ) {
                    continue;
                }

            } elseif (
                self::is_referenced_by_reservation(
                    $token
                )
            ) {
                /*
                 * فایل قدیمی بدون Metadata هنوز در سفارش دیگری
                 * استفاده می‌شود و نباید حذف شود.
                 */
                continue;
            }

            $file_path = trailingslashit(
                $directory['path']
            ) . $token;

            if ( is_file( $file_path ) ) {
                wp_delete_file(
                    $file_path
                );
            }

            self::delete_metadata(
                $token
            );
        }
    }
    
    private static function is_referenced_by_reservation(
        string $token
    ): bool {
        $token = self::normalize_token(
            $token
        );

        if ( $token === '' ) {
            return false;
        }

        global $wpdb;

        $like = '%'
            . $wpdb->esc_like( $token )
            . '%';

        $count = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*)
                 FROM ' . GFCB_DB::reservations_table() . '
                 WHERE customer_data LIKE %s',
                $like
            )
        );

        if (
            null === $count
            && $wpdb->last_error !== ''
        ) {
            /*
             * fail-closed: در خطای دیتابیس فایل حذف نمی‌شود.
             */
            return true;
        }

        return (int) $count > 0;
    }
    
    public static function cleanup_orphans(
        int $max_age = self::ORPHAN_TTL
    ): int {
        $directory = self::dir();

        if (
            empty( $directory['meta_path'] )
            || ! is_dir( $directory['meta_path'] )
        ) {
            return 0;
        }

        $max_age = max(
            HOUR_IN_SECONDS,
            $max_age
        );

        $cutoff = time() - $max_age;
        $deleted_count = 0;

        $metadata_files = glob(
            trailingslashit(
                $directory['meta_path']
            ) . '*.json'
        );

        if ( ! is_array( $metadata_files ) ) {
            return 0;
        }

        foreach ( $metadata_files as $metadata_file ) {
            if ( ! is_file( $metadata_file ) ) {
                continue;
            }

            $contents = file_get_contents(
                $metadata_file
            );

            $metadata = is_string( $contents )
                ? json_decode( $contents, true )
                : null;

            if ( ! is_array( $metadata ) ) {
                continue;
            }

            if (
                sanitize_key(
                    $metadata['status'] ?? ''
                ) !== 'pending'
            ) {
                continue;
            }

            $created_at = absint(
                $metadata['created_at'] ?? 0
            );

            if (
                $created_at <= 0
                || $created_at > $cutoff
            ) {
                continue;
            }

            $token = self::normalize_token(
                (string) (
                    $metadata['token'] ?? ''
                )
            );

            if ( $token !== '' ) {
                $file_path = trailingslashit(
                    $directory['path']
                ) . $token;

                if ( is_file( $file_path ) ) {
                    wp_delete_file(
                        $file_path
                    );
                }
            }

            wp_delete_file(
                $metadata_file
            );

            $deleted_count++;
        }

        return $deleted_count;
    }

    /** بررسی معتبر بودن یک توکن فایل (وجود فایل روی سرور). */
    public static function is_valid_token( string $token ): bool {
        $token = basename( $token );
        if ( ! preg_match( '/^\d{8}-[A-Za-z0-9]{16}\.(jpg|jpeg|png|webp|pdf)$/', $token ) ) {
            return false;
        }
        $dir = self::dir();
        return file_exists( trailingslashit( $dir['path'] ) . $token );
    }

    /** URL عمومی یک توکن فایل (برای نمایش در ادمین). */
    public static function url( string $token ): string {
        $token = basename( $token );
        $dir   = self::dir();
        return trailingslashit( $dir['url'] ) . $token;
    }
}