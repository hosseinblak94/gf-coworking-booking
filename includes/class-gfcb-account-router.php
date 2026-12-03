<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Rewrite Ruleهای پنل حساب کاربری.
 */
class GFCB_Account_Router {

    private const QUERY_VAR = 'gfcb_account_section';
    private const SIGNATURE_OPTION = 'gfcb_account_rewrite_signature';

    public static function init(): void {
        add_action(
            'init',
            [
                __CLASS__,
                'register_rules',
            ],
            20
        );

        add_filter(
            'query_vars',
            [
                __CLASS__,
                'register_query_vars',
            ]
        );

        add_action(
            'init',
            [
                __CLASS__,
                'maybe_flush_rules',
            ],
            99
        );
    }

    public static function sections(): array {
        return [
            'dashboard',
            'profile',
            'security',
            'reservations',
            'tickets',
            'wallet',
            'credits',
            'coupons',
            'notifications',
        ];
    }

    public static function register_query_vars(
        array $query_vars
    ): array {
        if (
            ! in_array(
                self::QUERY_VAR,
                $query_vars,
                true
            )
        ) {
            $query_vars[] = self::QUERY_VAR;
        }

        return $query_vars;
    }

    public static function register_rules(): void {
        $page_id = class_exists(
            'GFCB_Account_Shortcode'
        )
            ? GFCB_Account_Shortcode::page_id()
            : absint(
                get_option(
                    'gfcb_account_page',
                    0
                )
            );

        if ( $page_id <= 0 ) {
            return;
        }

        $page = get_post(
            $page_id
        );

        if (
            ! $page instanceof WP_Post
            || $page->post_type !== 'page'
        ) {
            return;
        }

        $page_path = get_page_uri(
            $page_id
        );

        $page_path = trim(
            (string) $page_path,
            '/'
        );

        if ( $page_path === '' ) {
            return;
        }

        $page_pattern = preg_quote(
            $page_path,
            '#'
        );

        add_rewrite_rule(
            '^'
                . $page_pattern
                . '/?$',
            'index.php?page_id='
                . $page_id,
            'top'
        );

        /*
         * سازگاری با URL قدیمی؛ مسیر requests مستقیماً به tickets
         * هدایت منطقی می‌شود.
         */
        add_rewrite_rule(
            '^'
                . $page_pattern
                . '/requests/?$',
            'index.php?page_id='
                . $page_id
                . '&'
                . self::QUERY_VAR
                . '=tickets',
            'top'
        );

        foreach ( self::sections() as $section ) {
            if ( $section === 'dashboard' ) {
                continue;
            }

            add_rewrite_rule(
                '^'
                    . $page_pattern
                    . '/'
                    . preg_quote( $section, '#' )
                    . '/?$',
                'index.php?page_id='
                    . $page_id
                    . '&'
                    . self::QUERY_VAR
                    . '='
                    . $section,
                'top'
            );
        }
    }

    public static function current_section(): string {
        $section = sanitize_key(
            (string) get_query_var(
                self::QUERY_VAR,
                ''
            )
        );

        if (
            $section !== ''
            && in_array(
                $section,
                self::sections(),
                true
            )
        ) {
            return $section;
        }

        return '';
    }

    public static function maybe_flush_rules(): void {
        $signature = self::signature();

        if ( $signature === '' ) {
            return;
        }

        if (
            (string) get_option(
                self::SIGNATURE_OPTION,
                ''
            ) === $signature
        ) {
            return;
        }

        flush_rewrite_rules(
            false
        );

        update_option(
            self::SIGNATURE_OPTION,
            $signature,
            false
        );
    }

    public static function flush_rules(): void {
        delete_option(
            self::SIGNATURE_OPTION
        );

        self::register_rules();

        flush_rewrite_rules(
            false
        );

        update_option(
            self::SIGNATURE_OPTION,
            self::signature(),
            false
        );
    }

    private static function signature(): string {
        $page_id = absint(
            get_option(
                'gfcb_account_page',
                0
            )
        );

        if ( $page_id <= 0 ) {
            return '';
        }

        $page_path = get_page_uri(
            $page_id
        );

        if ( ! is_string( $page_path ) ) {
            return '';
        }

        return hash(
            'sha256',
            implode(
                '|',
                [
                    $page_id,
                    trim( $page_path, '/' ),
                    (string) get_option(
                        'permalink_structure',
                        ''
                    ),
                    implode(
                        ',',
                        self::sections()
                    ),
                ]
            )
        );
    }
}