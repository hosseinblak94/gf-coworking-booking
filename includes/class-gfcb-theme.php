<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * مدیریت تم رنگی افزونه — توکن‌های طراحی قابل‌تنظیم از پنل.
 * رنگ‌ها به‌صورت CSS variables روی :root تزریق می‌شوند تا کل استایل رنگ‌پذیر شود.
 */
class GFCB_Theme {

    const OPTION = 'gfcb_theme_settings';

    /** رنگ‌های پیش‌فرض (پالت مدرن indigo/violet). */
    public static function defaults(): array {
        return [
            'accent'        => '#6366f1',
            'accent_hover'  => '#4f46e5',
            'accent_soft'   => '#eef2ff',
            'bg'            => '#f8fafc',
            'card'          => '#ffffff',
            'line'          => '#e5e7eb',
            'text'          => '#1e293b',
            'text_soft'     => '#64748b',
            'success'       => '#10b981',
            'danger'        => '#ef4444',
            'warning'       => '#f59e0b',
            'day_off'       => '#c47f17',
            'day_disabled'  => '#9aa7bd',
            'day_soldout'   => '#e0345a',
            'day_holiday'   => '#7f1d3a',
            'unit_special'  => '#f59e0b',
            'track_btn'     => '#2b6ef2',
            'select_ring'   => '#2b6ef2',
            'avail_ok'      => '#0a9f6e',
            'avail_low'     => '#e0345a',
        ];
    }

    /** برچسب‌های فارسی برای هر رنگ در پنل تنظیمات. */
    public static function labels(): array {
        return [
            'accent'       => 'رنگ اصلی (تأکید)',
            'accent_hover' => 'رنگ اصلی هنگام hover',
            'accent_soft'  => 'رنگ اصلی روشن (پس‌زمینه ملایم)',
            'bg'           => 'پس‌زمینه‌ی صفحه',
            'card'         => 'پس‌زمینه‌ی کارت‌ها',
            'line'         => 'رنگ خطوط و حاشیه‌ها',
            'text'         => 'رنگ متن اصلی',
            'text_soft'    => 'رنگ متن ثانویه',
            'success'      => 'رنگ موفقیت',
            'danger'       => 'رنگ خطا / حذف',
            'warning'      => 'رنگ هشدار',
            'day_off'      => 'رنگ برچسب «تعطیل» (تعطیل ثابت هفته)',
            'day_disabled' => 'رنگ برچسب «غیرفعال» واحد رزرو',
            'day_soldout'  => 'رنگ برچسب «تکمیل‌شده» واحد رزرو',
            'day_holiday'  => 'رنگ برچسب «تعطیل رسمی»',
            'unit_special' => 'رنگ برچسب «ویژه» واحد رزرو',
            'track_btn'    => 'رنگ دکمه‌ی پیگیری رزرو',
            'select_ring'  => 'رنگ هاله‌ی روز انتخاب‌شده (فرانت)',
            'avail_ok'     => 'رنگ موجودی کافی (فرانت)',
            'avail_low'    => 'رنگ موجودی کم (فرانت)',
        ];
    }

    /** رنگ‌های فعلی (ذخیره‌شده + پیش‌فرض برای کلیدهای غایب). */
    public static function colors(): array {
        $saved = get_option( self::OPTION, [] );
        if ( ! is_array( $saved ) ) { $saved = []; }
        return array_merge( self::defaults(), array_intersect_key( $saved, self::defaults() ) );
    }

    /** ذخیره‌ی رنگ‌ها با اعتبارسنجی hex. */
    public static function save( array $input ): void {
        $clean = [];
        foreach ( self::defaults() as $key => $def ) {
            $val = isset( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
            $clean[ $key ] = ( $val !== '' && preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $val ) )
                ? $val : $def;
        }
        update_option( self::OPTION, $clean, false );
    }

    /** خروجی CSS variables برای تزریق. */
    public static function css_vars(): string {
        $c = self::colors();
        return ':root{'
            . '--gfcb-accent:' . $c['accent'] . ';'
            . '--gfcb-accent-hover:' . $c['accent_hover'] . ';'
            . '--gfcb-accent-soft:' . $c['accent_soft'] . ';'
            . '--gfcb-bg:' . $c['bg'] . ';'
            . '--gfcb-card:' . $c['card'] . ';'
            . '--gfcb-line:' . $c['line'] . ';'
            . '--gfcb-text:' . $c['text'] . ';'
            . '--gfcb-text-soft:' . $c['text_soft'] . ';'
            . '--gfcb-success:' . $c['success'] . ';'
            . '--gfcb-danger:' . $c['danger'] . ';'
            . '--gfcb-warning:' . $c['warning'] . ';'
            . '--gfcb-day-off:' . $c['day_off'] . ';'
            . '--gfcb-day-disabled:' . $c['day_disabled'] . ';'
            . '--gfcb-day-soldout:' . $c['day_soldout'] . ';'
            . '--gfcb-day-holiday:' . $c['day_holiday'] . ';'
            . '--gfcb-unit-special:' . $c['unit_special'] . ';'
            . '--gfcb-track-btn:' . $c['track_btn'] . ';'
            . '--gfcb-select-ring:' . $c['select_ring'] . ';'
            . '--gfcb-avail-ok:' . $c['avail_ok'] . ';'
            . '--gfcb-avail-low:' . $c['avail_low'] . ';'
            . '}';
    }
}