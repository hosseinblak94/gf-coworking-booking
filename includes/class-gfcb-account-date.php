<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * تبدیل تاریخ‌های ذخیره‌شده میلادی به خروجی شمسی پنل حساب.
 */
class GFCB_Account_Date {

    public static function date(
        string $value
    ): string {
        $value = trim(
            $value
        );

        if ( $value === '' ) {
            return '';
        }

        $normalized = GFCB_User_Identity::normalize_digits(
            $value
        );

        /*
         * استخراج مستقیم سه بخش تاریخ.
         */
        if (
            preg_match(
                '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/',
                $normalized,
                $match
            )
        ) {
            $year  = (int) $match[1];
            $month = (int) $match[2];
            $day   = (int) $match[3];

            /*
             * هر سال کمتر از 1700 شمسی تلقی می‌شود و نباید دوباره
             * به جلالی تبدیل شود.
             */
            if ( $year < 1700 ) {
                return sprintf(
                    '%04d/%02d/%02d',
                    $year,
                    $month,
                    $day
                );
            }

            [
                $jalali_year,
                $jalali_month,
                $jalali_day,
            ] = GFCB_Jalali::gregorian_to_jalali(
                $year,
                $month,
                $day
            );

            return sprintf(
                '%04d/%02d/%02d',
                $jalali_year,
                $jalali_month,
                $jalali_day
            );
        }

        return $value;
    }

    public static function datetime(
        string $value
    ): string {
        $value = trim(
            $value
        );

        if ( $value === '' ) {
            return '';
        }

        $time = '';

        if (
            preg_match(
                '/(\d{2}:\d{2})(?::\d{2})?/',
                GFCB_User_Identity::normalize_digits(
                    $value
                ),
                $time_match
            )
        ) {
            $time = $time_match[1];
        }

        $date = self::date(
            $value
        );

        return $time !== ''
            ? $date . ' - ' . $time
            : $date;
    }
}