<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Admin_User_Picker {
    public const MAX_SELECTION = 100;

    public static function init(): void {
        add_action(
            'wp_ajax_gfcb_admin_search_users',
            [ __CLASS__, 'ajax_search' ]
        );
    }

    private static function can_access(): bool {
        return current_user_can( 'list_users' ) && (
            current_user_can( 'manage_options' )
            || current_user_can( 'gfcb_manage_reservations' )
        );
    }

    public static function render(
        string $name,
        array $selected = [],
        string $field_class = ''
    ): void {
        $selected = wp_parse_id_list( $selected );
        $limit = max( self::MAX_SELECTION, count( $selected ) );
        $seed = [];

        if ( self::can_access() ) {
            foreach ( $selected as $id ) {
                $user = get_userdata( $id );
                $label = 'کاربر نامعتبر #' . $id;

                if (
                    $user
                    && is_user_member_of_blog(
                        $id,
                        get_current_blog_id()
                    )
                ) {
                    $label = (
                        $user->display_name ?: $user->user_login
                    )
                        . ' — '
                        . $user->user_email
                        . ' (#'
                        . $id
                        . ')';
                }

                $seed[] = [
                    'id' => $id,
                    'text' => $label,
                ];
            }
        }

        echo '<div class="gfcb-user-picker" data-limit="'
            . esc_attr( $limit )
            . '" data-selected="'
            . esc_attr( wp_json_encode( $seed ) )
            . '">';

        echo '<input type="hidden" name="'
            . esc_attr( sanitize_key( $name ) )
            . '" class="gfcb-user-picker-value '
            . esc_attr( sanitize_html_class( $field_class ) )
            . '" value="'
            . esc_attr( implode( ',', $selected ) )
            . '">';

        if ( ! self::can_access() ) {
            echo '<p>برای انتخاب کاربران، دسترسی مشاهده کاربران وردپرس لازم است.</p>';
            echo '</div>';
            return;
        }

        echo '<p><input type="search" class="gfcb-user-picker-search regular-text" autocomplete="off" aria-label="جست‌وجوی کاربران" placeholder="نام، ایمیل، نام کاربری یا شناسه"></p>';

        echo '<p>';
        echo '<button type="button" class="button gfcb-user-picker-select-page">انتخاب این صفحه</button> ';
        echo '<button type="button" class="button gfcb-user-picker-clear">پاک‌کردن انتخاب‌ها</button>';
        echo '</p>';

        echo '<ul class="gfcb-user-picker-results"></ul>';

        echo '<p>';
        echo '<button type="button" class="button gfcb-user-picker-prev">قبلی</button> ';
        echo '<span class="gfcb-user-picker-page"></span> ';
        echo '<button type="button" class="button gfcb-user-picker-next">بعدی</button>';
        echo '</p>';

        echo '<p class="gfcb-user-picker-message" role="status" aria-live="polite"></p>';

        echo '<p>کاربران انتخاب‌شده: ';
        echo '<strong class="gfcb-user-picker-count">0</strong>';
        echo '</p>';

        echo '<ul class="gfcb-user-picker-selected"></ul>';

        echo '<p class="description">';
        echo 'انتخاب‌ها با جست‌وجو و جابه‌جایی صفحه حفظ می‌شوند. سقف انتخاب: '
            . esc_html( number_format_i18n( $limit ) )
            . ' کاربر.';
        echo '</p>';

        echo '</div>';
    }

    public static function validate_selection(
        $raw,
        int $limit = self::MAX_SELECTION
    ) {
        if ( ! self::can_access() ) {
            return new WP_Error(
                'user_picker_access',
                'اجازه انتخاب کاربران را ندارید.'
            );
        }

        if (
            ! is_string( $raw )
            && ! is_array( $raw )
        ) {
            return new WP_Error(
                'user_picker_input',
                'فهرست کاربران معتبر نیست.'
            );
        }

        $raw = wp_unslash( $raw );

        $parts = is_array( $raw )
            ? $raw
            : preg_split(
                '/[\s,]+/',
                trim( $raw )
            );

        $ids = [];

        foreach ( $parts as $value ) {
            if ( $value === '' ) {
                continue;
            }

            if (
                ! is_scalar( $value )
                || ! ctype_digit( (string) $value )
                || (int) $value <= 0
            ) {
                return new WP_Error(
                    'user_picker_input',
                    'شناسه یکی از کاربران معتبر نیست.'
                );
            }

            $ids[ (int) $value ] = (int) $value;
        }

        $ids = array_values( $ids );

        if (
            empty( $ids )
            || count( $ids ) > $limit
        ) {
            return new WP_Error(
                'user_picker_count',
                'حداقل یک کاربر و حداکثر '
                    . $limit
                    . ' کاربر انتخاب کنید.'
            );
        }

        foreach ( $ids as $id ) {
            if (
                ! get_userdata( $id )
                || ! is_user_member_of_blog(
                    $id,
                    get_current_blog_id()
                )
            ) {
                return new WP_Error(
                    'user_picker_member',
                    'یکی از کاربران حذف شده یا عضو این سایت نیست.'
                );
            }
        }

        sort( $ids, SORT_NUMERIC );

        return $ids;
    }

    public static function ajax_search(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if ( ! self::can_access() ) {
            wp_send_json_error(
                [
                    'message' => 'اجازه مشاهده کاربران را ندارید.',
                ],
                403
            );
        }

        $raw = $_POST['q'] ?? '';

        $term = is_string( $raw )
            ? sanitize_text_field( wp_unslash( $raw ) )
            : '';

        $term = GFCB_User_Identity::normalize_digits(
            $term
        );

        if ( function_exists( 'mb_substr' ) ) {
            $term = mb_substr(
                $term,
                0,
                100
            );
        }

        $raw_page = $_POST['user_page'] ?? 1;

        $page = is_scalar( $raw_page )
            ? max( 1, absint( $raw_page ) )
            : 1;

        $args = [
            'blog_id' => get_current_blog_id(),
            'number' => 20,
            'paged' => $page,
            'orderby' => [
                'display_name' => 'ASC',
                'ID' => 'ASC',
            ],
            'count_total' => true,
            'fields' => 'all',
        ];

        if (
            $term !== ''
            && ctype_digit( $term )
        ) {
            if ( (int) $term <= 0 ) {
                wp_send_json_success(
                    [
                        'users' => [],
                        'page' => 1,
                        'pages' => 1,
                        'total' => 0,
                    ]
                );
            }

            $args['include'] = [
                (int) $term,
            ];
        } elseif ( $term !== '' ) {
            $args['search'] = '*'
                . $term
                . '*';

            $args['search_columns'] = [
                'user_login',
                'user_email',
                'display_name',
            ];
        }

        $query = new WP_User_Query( $args );
        $users = [];

        foreach ( $query->get_results() as $user ) {
            $users[] = [
                'id' => (int) $user->ID,
                'text' => (
                    $user->display_name ?: $user->user_login
                )
                    . ' — '
                    . $user->user_email
                    . ' (#'
                    . (int) $user->ID
                    . ')',
            ];
        }

        $total = (int) $query->get_total();

        wp_send_json_success(
            [
                'users' => $users,
                'page' => $page,
                'pages' => max(
                    1,
                    (int) ceil( $total / 20 )
                ),
                'total' => $total,
            ]
        );
    }
}