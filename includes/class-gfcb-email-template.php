<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * قالب ایمیل‌های افزونه.
 *
 * متن ساده‌ی رویدادها را در یک قالب HTML راست‌چین و جدول‌محور می‌پیچد.
 * رنگ‌ها از تب «ظاهر و رنگ‌ها» (GFCB_Theme) ارث می‌برند و لوگو از
 * کتابخانه رسانه انتخاب می‌شود.
 */
class GFCB_Email_Template {

    const OPTION = 'gfcb_email_template';

    public static function defaults(): array {
        return [
            'enabled'      => 1,
            'from_name'    => '',
            'from_email'   => '',
            'reply_to'     => '',
            'logo_id'      => 0,
            'logo_width'   => 160,
            'header_title' => '',
            'footer_text'  => '',
        ];
    }

    public static function settings(): array {
        $saved = get_option( self::OPTION, [] );

        return is_array( $saved )
            ? array_merge( self::defaults(), $saved )
            : self::defaults();
    }

    public static function is_enabled(): bool {
        $settings = self::settings();

        return ! empty( $settings['enabled'] );
    }

    /**
     * هدرهای ایمیل: نوع محتوا، فرستنده و Reply-To.
     */
    public static function headers(): array {
        $settings = self::settings();

        $headers = [
            self::is_enabled()
                ? 'Content-Type: text/html; charset=UTF-8'
                : 'Content-Type: text/plain; charset=UTF-8',
        ];

        $from_name = trim(
            (string) (
                $settings['from_name']
                ?? ''
            )
        );

        if ( $from_name === '' ) {
            $from_name = wp_specialchars_decode(
                get_bloginfo( 'name' ),
                ENT_QUOTES
            );
        }

        $configured_from = sanitize_email(
            (string) (
                $settings['from_email']
                ?? ''
            )
        );

        $from_email = self::safe_from_email(
            $configured_from
        );

        if ( is_email( $from_email ) ) {
            $headers[] = sprintf(
                'From: %s <%s>',
                $from_name,
                $from_email
            );
        }

        $reply_to = sanitize_email(
            (string) (
                $settings['reply_to']
                ?? ''
            )
        );

        /*
         * اگر From تنظیم‌شده خارج از دامنه سایت بود، به‌جای استفاده
         * به‌عنوان From، برای Reply-To استفاده می‌شود.
         */
        if (
            ! is_email( $reply_to )
            && is_email( $configured_from )
            && strtolower( $configured_from )
                !== strtolower( $from_email )
        ) {
            $reply_to = $configured_from;
        }

        if ( ! is_email( $reply_to ) ) {
            $admin_email = sanitize_email(
                (string) get_option(
                    'admin_email'
                )
            );

            if (
                is_email( $admin_email )
                && strtolower( $admin_email )
                    !== strtolower( $from_email )
            ) {
                $reply_to = $admin_email;
            }
        }

        if ( is_email( $reply_to ) ) {
            $headers[] = 'Reply-To: ' . $reply_to;
        }

        return $headers;
    }
    
    private static function safe_from_email(
        string $configured_email
    ): string {
        $site_domain = self::site_mail_domain();

        if (
            is_email( $configured_email )
            && $site_domain !== ''
        ) {
            $configured_domain = strtolower(
                (string) substr(
                    strrchr(
                        $configured_email,
                        '@'
                    ) ?: '',
                    1
                )
            );

            if (
                $configured_domain === $site_domain
                || str_ends_with(
                    $configured_domain,
                    '.' . $site_domain
                )
            ) {
                return $configured_email;
            }
        }

        if ( $site_domain !== '' ) {
            $site_email = sanitize_email(
                'notifications@' . $site_domain
            );

            if ( is_email( $site_email ) ) {
                return $site_email;
            }
        }

        /*
         * فقط اگر تشخیص دامنه سایت ممکن نبود، از ایمیل مدیر
         * به‌عنوان fallback نهایی استفاده می‌شود.
         */
        $admin_email = sanitize_email(
            (string) get_option(
                'admin_email'
            )
        );

        return is_email( $admin_email )
            ? $admin_email
            : '';
    }

    private static function site_mail_domain(): string {
        $host = strtolower(
            (string) wp_parse_url(
                home_url(),
                PHP_URL_HOST
            )
        );

        $host = preg_replace(
            '/^www\./i',
            '',
            $host
        );

        if ( ! is_string( $host ) ) {
            return '';
        }

        $host = trim(
            $host,
            ". \t\n\r\0\x0B"
        );

        if (
            $host === ''
            || filter_var(
                $host,
                FILTER_VALIDATE_IP
            )
        ) {
            return '';
        }

        if (
            ! preg_match(
                '/^[a-z0-9.-]+$/i',
                $host
            )
        ) {
            return '';
        }

        return $host;
    }

    /**
     * پیچیدن متن ساده در قالب HTML.
     *
     * اگر قالب غیرفعال باشد، همان متن بدون تغییر برمی‌گردد.
     */
    public static function render( string $message, array $args = [] ): string {
        if ( ! self::is_enabled() ) {
            return $message;
        }

        $settings = self::settings();

        $colors = class_exists( 'GFCB_Theme' )
            ? GFCB_Theme::colors()
            : [];

        $accent = $colors['accent']    ?? '#6366f1';
        $page   = $colors['bg']        ?? '#f8fafc';
        $card   = $colors['card']      ?? '#ffffff';
        $line   = $colors['line']      ?? '#e5e7eb';
        $text   = $colors['text']      ?? '#1e293b';
        $soft   = $colors['text_soft'] ?? '#64748b';

        $title = trim( (string) $settings['header_title'] );

        if ( $title === '' ) {
            $title = wp_specialchars_decode(
                get_bloginfo( 'name' ),
                ENT_QUOTES
            );
        }

        $logo_html = '';
        $logo_id   = absint( $settings['logo_id'] );

        if ( $logo_id > 0 ) {
            $logo_url = wp_get_attachment_image_url( $logo_id, 'medium' );

            if ( $logo_url ) {
                $logo_html = '<img src="' . esc_url( $logo_url )
                    . '" width="' . absint( $settings['logo_width'] )
                    . '" alt="' . esc_attr( $title )
                    . '" style="display:block;margin:0 auto 10px;border:0;max-width:100%;height:auto;">';
            }
        }

        $footer_text = trim( (string) $settings['footer_text'] );

        $footer_html = $footer_text !== ''
            ? nl2br( esc_html( $footer_text ) )
            : '';

        $body_html = self::format_body( $message );

        $font = 'Tahoma, Arial, sans-serif';

        $html  = '<!DOCTYPE html><html dir="rtl" lang="fa"><head>';
        $html .= '<meta charset="UTF-8">';
        $html .= '<meta name="viewport" content="width=device-width,initial-scale=1">';
        $html .= '<title>' . esc_html( (string) ( $args['subject'] ?? $title ) ) . '</title>';
        $html .= '</head>';

        $html .= '<body style="margin:0;padding:0;background:' . esc_attr( $page )
            . ';direction:rtl;text-align:right;">';

        $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"'
            . ' style="background:' . esc_attr( $page ) . ';padding:24px 12px;">';
        $html .= '<tr><td align="center">';

        $html .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"'
            . ' style="width:600px;max-width:100%;background:' . esc_attr( $card )
            . ';border:1px solid ' . esc_attr( $line )
            . ';border-radius:12px;overflow:hidden;">';

        $html .= '<tr><td style="background:' . esc_attr( $accent )
            . ';padding:20px 24px;text-align:center;">';
        $html .= $logo_html;
        $html .= '<div style="font-family:' . $font
            . ';font-size:18px;font-weight:bold;color:#ffffff;">'
            . esc_html( $title ) . '</div>';
        $html .= '</td></tr>';

        $html .= '<tr><td style="padding:24px;font-family:' . $font
            . ';font-size:14px;line-height:2;color:' . esc_attr( $text )
            . ';direction:rtl;text-align:right;">';
        $html .= $body_html;
        $html .= '</td></tr>';

        if ( $footer_html !== '' ) {
            $html .= '<tr><td style="padding:16px 24px;border-top:1px solid ' . esc_attr( $line )
                . ';font-family:' . $font . ';font-size:12px;line-height:1.9;color:' . esc_attr( $soft )
                . ';direction:rtl;text-align:right;">';
            $html .= $footer_html;
            $html .= '</td></tr>';
        }

        $html .= '</table>';
        $html .= '</td></tr></table>';
        $html .= '</body></html>';

        return $html;
    }

    /**
     * تبدیل متن ساده به HTML امن: escape، لینک‌سازی و خط جدید.
     */
    private static function format_body( string $message ): string {
        return nl2br(
            make_clickable(
                esc_html( $message )
            )
        );
    }
}