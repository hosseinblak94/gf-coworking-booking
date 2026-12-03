<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">

    <title>
        <?php
        echo esc_html(
            'ورود یا ثبت‌نام — '
            . get_bloginfo( 'name' )
        );
        ?>
    </title>

    <?php
    wp_print_styles(
        [
            'gfcb-account',
        ]
    );
    ?>
</head>
<body class="gfcb-auth-page">
    <main>
        <?php
        echo GFCB_Account_Shortcode::render( [] );
        ?>
    </main>

    <noscript>
        برای ورود یا ثبت‌نام، جاوااسکریپت مرورگر را فعال کنید.
    </noscript>

    <?php
    wp_print_scripts(
        [
            'gfcb-account-auth',
        ]
    );
    ?>
</body>
</html>