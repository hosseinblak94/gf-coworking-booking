<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Jalali {

    public static array $months = [
        1=>'فروردین',2=>'اردیبهشت',3=>'خرداد',4=>'تیر',5=>'مرداد',6=>'شهریور',
        7=>'مهر',8=>'آبان',9=>'آذر',10=>'دی',11=>'بهمن',12=>'اسفند',
    ];

    /** نام روزهای هفته به‌ترتیب ستون: ۰=شنبه ... ۶=جمعه */
    public static array $weekdays = [
        0=>'شنبه',1=>'یکشنبه',2=>'دوشنبه',3=>'سه‌شنبه',4=>'چهارشنبه',5=>'پنجشنبه',6=>'جمعه',
    ];

    public static function gregorian_to_jalali( int $gy, int $gm, int $gd ): array {
        $g_d_m = [0,31,59,90,120,151,181,212,243,273,304,334];
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666 + (365*$gy) + intdiv($gy2+3,4) - intdiv($gy2+99,100) + intdiv($gy2+399,400) + $gd + $g_d_m[$gm-1];
        $jy = -1595 + (33 * intdiv($days,12053)); $days %= 12053;
        $jy += 4 * intdiv($days,1461); $days %= 1461;
        if ($days > 365) { $jy += intdiv($days-1,365); $days = ($days-1)%365; }
        if ($days < 186) { $jm = 1 + intdiv($days,31); $jd = 1 + ($days%31); }
        else { $jm = 7 + intdiv($days-186,30); $jd = 1 + (($days-186)%30); }
        return [$jy,$jm,$jd];
    }

    public static function jalali_to_gregorian( int $jy, int $jm, int $jd ): array {
        $jy += 1595;
        $days = -355668 + (365*$jy) + (intdiv($jy,33)*8) + intdiv(($jy%33)+3,4) + $jd + (($jm<7)?($jm-1)*31:(($jm-7)*30)+186);
        $gy = 400 * intdiv($days,146097); $days %= 146097;
        if ($days > 36524) { $gy += 100 * intdiv(--$days,36524); $days %= 36524; if ($days >= 365) $days++; }
        $gy += 4 * intdiv($days,1461); $days %= 1461;
        if ($days > 365) { $gy += intdiv($days-1,365); $days = ($days-1)%365; }
        $gd = $days + 1;
        $sal_a = [0,31,(($gy%4==0 && $gy%100!=0)||($gy%400==0))?29:28,31,30,31,30,31,31,30,31,30,31];
        $gm = 0;
        while ($gm < 13 && $gd > $sal_a[$gm]) { $gd -= $sal_a[$gm]; $gm++; }
        return [$gy,$gm,$gd];
    }

    public static function is_leap( int $jy ): bool {
        [ $gy, $gm, $gd ] = self::jalali_to_gregorian(
            $jy,
            12,
            30
        );

        return self::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        ) === [ $jy, 12, 30 ];
    }

    public static function days_in_month( int $jy, int $jm ): int {
        if ($jm <= 6) return 31;
        if ($jm <= 11) return 30;
        return self::is_leap($jy) ? 30 : 29;
    }

    public static function build_month( int $jy, int $jm ): array {
        $count = self::days_in_month($jy,$jm);
        $days = [];
        for ($d = 1; $d <= $count; $d++) {
            [$gy,$gm,$gd] = self::jalali_to_gregorian($jy,$jm,$d);
            $gdate = sprintf('%04d-%02d-%02d',$gy,$gm,$gd);
            $w = (int) gmdate('w', strtotime($gdate)); // 0=Sun..6=Sat
            $col = ($w + 1) % 7; // شنبه=0
            $days[] = ['jd'=>$d,'gdate'=>$gdate,'col'=>$col];
        }
        return ['jy'=>$jy,'jm'=>$jm,'name'=>self::$months[$jm],'days'=>$days];
    }

    public static function build_week( int $jy, int $jm, int $jd ): array {
        [$gy,$gm,$gd] = self::jalali_to_gregorian( $jy, $jm, $jd );
        $ts  = strtotime( sprintf('%04d-%02d-%02d', $gy, $gm, $gd) );
        $w   = (int) gmdate('w', $ts);   // 0=Sun..6=Sat
        $col = ($w + 1) % 7;             // شنبه=0
        $saturday_ts = strtotime( "-{$col} days", $ts );

        $days = [];
        for ( $i = 0; $i < 7; $i++ ) {
            $day_ts = strtotime( "+{$i} days", $saturday_ts );
            $g_y = (int) gmdate('Y', $day_ts);
            $g_m = (int) gmdate('n', $day_ts);
            $g_d = (int) gmdate('j', $day_ts);
            $gdate = sprintf('%04d-%02d-%02d', $g_y, $g_m, $g_d);
            [$j_y,$j_m,$j_d] = self::gregorian_to_jalali( $g_y, $g_m, $g_d );
            $days[] = [
                'jy'    => $j_y,
                'jm'    => $j_m,
                'jd'    => $j_d,
                'jname' => self::$months[$j_m],
                'gdate' => $gdate,
                'col'   => $i, // شنبه=0 ... جمعه=6
            ];
        }

        $start = $days[0];
        $end   = $days[6];

        if ( $start['jm'] === $end['jm'] ) {
            $label = $start['jd'] . ' تا ' . $end['jd'] . ' ' . $end['jname'];
        } else {
            $label = $start['jd'] . ' ' . $start['jname'] . ' تا ' . $end['jd'] . ' ' . $end['jname'];
        }

        $prev_ts = strtotime( '-7 days', $saturday_ts );
        $next_ts = strtotime( '+7 days', $saturday_ts );

        return [
            'days'        => $days,
            'start_gdate' => $start['gdate'],
            'end_gdate'   => $end['gdate'],
            'prev_gdate'  => gmdate('Y-m-d', $prev_ts),
            'next_gdate'  => gmdate('Y-m-d', $next_ts),
            'label'       => $label,
        ];
    }

    public static function build_slots( int $open, int $close, int $step = 60 ): array {
        $open  = max( 0, min( 23, $open ) );
        $close = max( $open + 1, min( 24, $close ) );
        $step  = in_array( $step, [ 30, 60 ], true ) ? $step : 60;

        $slots = [];
        $start_min = $open * 60;
        $end_min   = $close * 60;
        for ( $m = $start_min; $m + $step <= $end_min; $m += $step ) {
            $sh = intdiv( $m, 60 ); $sm = $m % 60;
            $eh = intdiv( $m + $step, 60 ); $em = ( $m + $step ) % 60;
            $slots[] = [
                'start' => sprintf('%02d:%02d:00', $sh, $sm),
                'end'   => sprintf('%02d:%02d:00', $eh, $em),
                'label' => sprintf('%02d:%02d', $sh, $sm),
            ];
        }
        return $slots;
    }

    public static function today_jalali(): array {
        $now = current_time('Y-n-j');
        [$y,$m,$d] = array_map('intval', explode('-',$now));
        return self::gregorian_to_jalali($y,$m,$d);
    }

    public static function today_jalali_full(): array {
        $now = current_time('Y-n-j');
        [$y,$m,$d] = array_map('intval', explode('-',$now));
        return self::gregorian_to_jalali($y,$m,$d);
    }

    public static function week_anchor( int $jy, int $jm, int $jd ): string {
        [ $gy, $gm, $gd ] = self::jalali_to_gregorian( $jy, $jm, $jd );
        $ts  = strtotime( sprintf( '%04d-%02d-%02d', $gy, $gm, $gd ) );
        $w   = (int) gmdate( 'w', $ts );   // 0=Sun..6=Sat
        $col = ( $w + 1 ) % 7;             // شنبه=0
        $sat = strtotime( "-{$col} days", $ts );
        return gmdate( 'Y-m-d', $sat );
    }

    public static function month_anchor( int $jy, int $jm ): string {
        [ $gy, $gm, $gd ] = self::jalali_to_gregorian( $jy, $jm, 1 );
        return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
    }

    /**
     * ساخت لیست N هفته‌ی آینده از هفته‌ی جاری.
     * $until : تاریخ پایان میلادی (اختیاری) — هفته‌هایی که شروعشان بعد از آن است حذف می‌شوند.
     * $offdays : اندیس ستون روزهای تعطیل هفته (۰=شنبه ... ۶=جمعه).
     * هر عضو خروجی شامل days[] با متادیتای ۷ روز هفته است.
     */
    public static function build_weeks_list( int $count = 12, ?string $until = null, array $offdays = [] ): array {
        [ $jy, $jm, $jd ] = self::today_jalali_full();
        $anchor = self::week_anchor( $jy, $jm, $jd );
        $sat_ts = strtotime( $anchor );
        $out = [];
        for ( $i = 0; $i < $count; $i++ ) {
            $this_sat = strtotime( "+" . ( $i * 7 ) . " days", $sat_ts );
            $this_fri = strtotime( "+6 days", $this_sat );
            $sg = gmdate( 'Y-m-d', $this_sat );
            $fg = gmdate( 'Y-m-d', $this_fri );

            if ( $until && $sg > $until ) break;

            [ $sy, $sm, $sd ] = array_map( 'intval', explode( '-', $sg ) );
            [ $fy, $fm, $fd ] = array_map( 'intval', explode( '-', $fg ) );
            [ $sjy, $sjm, $sjd ] = self::gregorian_to_jalali( $sy, $sm, $sd );
            [ $fjy, $fjm, $fjd ] = self::gregorian_to_jalali( $fy, $fm, $fd );

            if ( $sjm === $fjm ) {
                $label = $sjd . ' تا ' . $fjd . ' ' . self::$months[ $fjm ];
            } else {
                $label = $sjd . ' ' . self::$months[ $sjm ] . ' تا ' . $fjd . ' ' . self::$months[ $fjm ];
            }

            // متادیتای ۷ روز هفته برای نمایش روزهای کاری/تعطیل
            $days = [];
            for ( $c = 0; $c < 7; $c++ ) {
                $d_ts = strtotime( "+{$c} days", $this_sat );
                $dg   = gmdate( 'Y-m-d', $d_ts );
                [ $dgy, $dgm, $dgd ] = array_map( 'intval', explode( '-', $dg ) );
                [ $djy, $djm, $djd ] = self::gregorian_to_jalali( $dgy, $dgm, $dgd );
                $days[] = [ 'col'=>$c, 'name'=>self::$weekdays[ $c ], 'jd'=>$djd, 'gdate'=>$dg, 'off'=>in_array( $c, $offdays, true ) ];
            }

            $out[] = [
                'anchor'  => $sg,
                'label'   => $label,
                'sat_g'   => $sg,
                'fri_g'   => $fg,
                'is_past' => false,
                'days'    => $days,
            ];
        }
        return $out;
    }

    /**
     * ساخت لیست N ماهِ شمسیِ آینده از ماه جاری.
     * $until : تاریخ پایان میلادی (اختیاری) — ماه‌هایی که اولشان بعد از آن است حذف می‌شوند.
     */
    public static function build_months_list( int $count = 12, ?string $until = null ): array {
        [ $jy, $jm ] = self::today_jalali();
        $out = [];
        for ( $i = 0; $i < $count; $i++ ) {
            $m = $jm + $i;
            $y = $jy + intdiv( $m - 1, 12 );
            $mm = ( ( $m - 1 ) % 12 ) + 1;
            $anchor = self::month_anchor( $y, $mm );
            if ( $until && $anchor > $until ) break;
            $out[] = [
                'anchor' => $anchor,
                'label'  => self::$months[ $mm ] . ' ' . $y,
                'jy'     => $y,
                'jm'     => $mm,
            ];
        }
        return $out;
    }
    /**
     * تاریخ میلادیِ آخرین روز سال شمسیِ جاری (۲۹ یا ۳۰ اسفند).
     * برای پیش‌فرض booking_until در تقویم‌های روزانه/ساعتی.
     */
    public static function end_of_jalali_year(): string {
        [ $jy ] = self::today_jalali();
        $last_day = self::days_in_month( $jy, 12 ); // 29 یا 30
        [ $gy, $gm, $gd ] = self::jalali_to_gregorian( $jy, 12, $last_day );
        return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
    }

    /**
     * تاریخ میلادیِ «N ماه شمسی بعد» از ماه جاری (روزِ اول آن ماه).
     * برای پیش‌فرض booking_until در تقویم‌های هفتگی (۲ ماه) و ماهانه (۳ ماه).
     */
    public static function add_jalali_months( int $months ): string {
        [ $jy, $jm ] = self::today_jalali();
        $total = ( $jm - 1 ) + max( 0, $months );
        $ny = $jy + intdiv( $total, 12 );
        $nm = ( $total % 12 ) + 1;
        // روزِ اول آن ماه شمسی به میلادی
        $last = self::days_in_month( $ny, $nm );
        $day  = min( 1, $last ); // همیشه ۱، اما گارد ایمنی
        [ $gy, $gm, $gd ] = self::jalali_to_gregorian( $ny, $nm, max( 1, $day ) );
        return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
    }
}