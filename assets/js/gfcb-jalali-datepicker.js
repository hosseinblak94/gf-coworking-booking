(function ($) {
    'use strict';

    var fa = [
        '۰', '۱', '۲', '۳', '۴',
        '۵', '۶', '۷', '۸', '۹'
    ];

    function faNum(x){
        return String(x).replace(/\d/g, function(d){
            return fa[d];
        });
    }

    /* ============================================================
     *  تبدیل‌گر جلالی سبک (بدون کتابخانه خارجی)
     * ============================================================ */
    var JMONTHS = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];

    function jToG(jy, jm, jd){
        jy += 1595;
        var days = -355668 + (365*jy) + (Math.floor(jy/33)*8) + Math.floor(((jy%33)+3)/4) + jd + ((jm<7)?(jm-1)*31:((jm-7)*30)+186);
        var gy = 400 * Math.floor(days/146097); days %= 146097;
        if (days > 36524){ gy += 100 * Math.floor(--days/36524); days %= 36524; if (days >= 365) days++; }
        gy += 4 * Math.floor(days/1461); days %= 1461;
        if (days > 365){ gy += Math.floor((days-1)/365); days = (days-1)%365; }
        var gd = days + 1;
        var sal_a = [0,31,((gy%4===0 && gy%100!==0)||(gy%400===0))?29:28,31,30,31,30,31,31,30,31,30,31];
        var gm = 0;
        while (gm < 13 && gd > sal_a[gm]){ gd -= sal_a[gm]; gm++; }
        return [gy, gm, gd];
    }

    function gToJ(gy, gm, gd){
        var g_d_m = [0,31,59,90,120,151,181,212,243,273,304,334];
        var gy2 = (gm > 2) ? (gy + 1) : gy;
        var days = 355666 + (365*gy) + Math.floor((gy2+3)/4) - Math.floor((gy2+99)/100) + Math.floor((gy2+399)/400) + gd + g_d_m[gm-1];
        var jy = -1595 + (33 * Math.floor(days/12053)); days %= 12053;
        jy += 4 * Math.floor(days/1461); days %= 1461;
        if (days > 365){ jy += Math.floor((days-1)/365); days = (days-1)%365; }
        var jm, jd;
        if (days < 186){ jm = 1 + Math.floor(days/31); jd = 1 + (days%31); }
        else { jm = 7 + Math.floor((days-186)/30); jd = 1 + ((days-186)%30); }
        return [jy, jm, jd];
    }

    function jIsLeap(jy){
        var gregorian = jToG(jy, 12, 30);

        var jalali = gToJ(
            gregorian[0],
            gregorian[1],
            gregorian[2]
        );

        return jalali[0] === jy &&
            jalali[1] === 12 &&
            jalali[2] === 30;
    }
    function jDaysInMonth(jy, jm){
        if (jm <= 6) return 31;
        if (jm <= 11) return 30;
        return jIsLeap(jy) ? 30 : 29;
    }

    function todayJalali(){
        var d = new Date();
        return gToJ(d.getFullYear(), d.getMonth()+1, d.getDate());
    }

    // برگرداندن شنبه‌ی هفته‌ی شامل تاریخ شمسی داده‌شده.
    function jalaliWeekStart(jy, jm, jd){
        var g = jToG(jy, jm, jd);
        var dt = new Date(g[0], g[1]-1, g[2]);
        var jsDay = dt.getDay(); // 0=Sunday ... 6=Saturday
        var col = (jsDay + 1) % 7; // Saturday=0
        dt.setDate(dt.getDate() - col);
        return gToJ(dt.getFullYear(), dt.getMonth()+1, dt.getDate());
    }

    /* ============================================================
     *  date-picker شمسی اختصاصی
     *  به هر input.gfcb-jdate متصل می‌شود. مقدار ذخیره‌شده: YYYY/MM/DD شمسی
     * ============================================================ */
    var GFCBDatePicker = {
        $pop: null,
        $target: null,
        y: 0, m: 0,
        mode: 'day',

        ensurePopup: function(){
            if (this.$pop) return;
            this.$pop = $('<div class="gfcb-jdp"></div>').css({
                display: 'none',
                visibility: 'hidden',
                position: 'fixed',
                top: '-9999px',
                left: '-9999px',
                zIndex: 100001
            });
            $('body').append(this.$pop);
            var self = this;
            // ناوبری و انتخاب روز (delegation)
            this.$pop.on('click', '.gfcb-jdp-prev', function(e){
                e.preventDefault();
                if (self.mode === 'month'){ self.y--; self.renderMonths(); return; }
                self.m--; if(self.m<1){self.m=12;self.y--;} self.renderDays();
            });
            this.$pop.on('click', '.gfcb-jdp-next', function(e){
                e.preventDefault();
                if (self.mode === 'month'){ self.y++; self.renderMonths(); return; }
                self.m++; if(self.m>12){self.m=1;self.y++;} self.renderDays();
            });
            this.$pop.on('click', '.gfcb-jdp-day:not(.empty)', function(e){
                e.preventDefault();
                var d = Number($(this).data('d'));

                if (self.mode === 'week'){
                    var ws = jalaliWeekStart(self.y, self.m, d);
                    var wval = ws[0] + '/' + String(ws[1]).padStart(2,'0') + '/' + String(ws[2]).padStart(2,'0');
                    if (self.$target){ self.$target.val(wval).trigger('change'); }
                    self.close();
                    return;
                }

                var val = self.y + '/' + String(self.m).padStart(2,'0') + '/' + String(d).padStart(2,'0');
                if (self.$target){ self.$target.val(val).trigger('change'); }
                self.close();
            });

            this.$pop.on('click', '.gfcb-jdp-month', function(e){
                e.preventDefault();
                var m = Number($(this).data('m'));
                // برای محدودیت رزرو ماهانه، انتهای همان ماه ذخیره می‌شود تا کل ماه قابل رزرو بماند.
                var d = jDaysInMonth(self.y, m);
                var val = self.y + '/' + String(m).padStart(2,'0') + '/' + String(d).padStart(2,'0');
                if (self.$target){ self.$target.val(val).trigger('change'); }
                self.close();
            });
            this.$pop.on('click', '.gfcb-jdp-clear', function(e){
                e.preventDefault();
                if (self.$target){ self.$target.val('').trigger('change'); }
                self.close();
            });
            this.$pop.on('click', '.gfcb-jdp-today', function(e){
                e.preventDefault();
                var t = todayJalali();

                if (self.mode === 'week'){
                    t = jalaliWeekStart(t[0], t[1], t[2]);
                    var wv = t[0] + '/' + String(t[1]).padStart(2,'0') + '/' + String(t[2]).padStart(2,'0');
                    if (self.$target){ self.$target.val(wv).trigger('change'); }
                    self.close();
                    return;
                }

                var d = (self.mode === 'month') ? jDaysInMonth(t[0], t[1]) : t[2];
                var val = t[0] + '/' + String(t[1]).padStart(2,'0') + '/' + String(d).padStart(2,'0');
                if (self.$target){ self.$target.val(val).trigger('change'); }
                self.close();
            });
            // بستن با کلیک بیرون
            $(document).on('mousedown.gfcbjdp', function(e){
                if (!self.$pop || !self.$pop.is(':visible')) return;
                if ($(e.target).closest('.gfcb-jdp').length) return;
                if (self.$target && $(e.target).is(self.$target)) return;
                self.close();
            });

            // پاپ‌آپ به input لنگر می‌شود و با هر نوع اسکرول/resize جابه‌جا می‌شود.
            // addEventListener با capture=true اسکرول کانتینرهای داخلی را هم می‌گیرد.
            var scheduleReposition = function(){
                if (!self.$pop || !self.$pop.is(':visible')) return;
                window.requestAnimationFrame(function(){
                    self.reposition();
                });
            };
            window.addEventListener('scroll', scheduleReposition, true);
            window.addEventListener('resize', scheduleReposition, true);
            document.addEventListener('scroll', scheduleReposition, true);
            document.addEventListener('wheel', scheduleReposition, true);
        },

        open: function($input){
            this.ensurePopup();
            this.$target = $input;

            var $form = $input.closest('.gfcb-cal-form');
            var calType = (
                $form.find('.gfcb-c-type-locked').val() ||
                $form.find('.gfcb-c-type').val() ||
                $form.data('type') ||
                ''
            );

            if ($input.hasClass('gfcb-c-until') && calType === 'monthly'){
                this.mode = 'month';
            } else if ($input.hasClass('gfcb-c-until') && calType === 'weekly'){
                this.mode = 'week';
            } else {
                this.mode = 'day';
            }

            var val = $.trim($input.val() || '');
            var parts = val.replace(/-/g,'/').split('/');
            if (parts.length >= 2 && parts[0].length === 4){
                this.y = Number(parts[0]); this.m = Number(parts[1]);
            } else {
                var t = todayJalali();
                this.y = t[0]; this.m = t[1];
            }
            this.render();

            // نمایش نامرئی در موقعیت ثابت برای محاسبه اندازه؛ سپس بعد از reposition در frame بعدی visible می‌شود.
            this.$pop.css({
                display: 'block',
                visibility: 'hidden',
                position: 'fixed',
                top: '-9999px',
                left: '-9999px',
                zIndex: 100001
            });

            this.reposition();

            var self = this;
            window.requestAnimationFrame(function(){
                if (self.$pop && self.$target){
                    self.$pop.css('visibility', 'visible');
                }
            });
        },

        reposition: function(){
            if (!this.$pop || !this.$target || !this.$target.length || !this.$pop.is(':visible')) return;

            var el = this.$target[0];
            var rect = el.getBoundingClientRect();

            if (rect.bottom < 0 || rect.top > window.innerHeight || rect.right < 0 || rect.left > window.innerWidth){
                this.close();
                return;
            }

            var popW = this.$pop.outerWidth() || 280;
            var left = rect.left;

            if (left + popW > window.innerWidth - 8){
                left = Math.max(8, window.innerWidth - popW - 8);
            }
            if (left < 8) left = 8;

            this.$pop.css({
                top: Math.round(rect.bottom + 4),
                left: Math.round(left),
                zIndex: 100001
            });
        },

        close: function(){
            if (this.$pop){
                this.$pop.css({
                    display: 'none',
                    visibility: 'hidden',
                    top: '-9999px',
                    left: '-9999px'
                });
            }
            this.$target = null;
            this.mode = 'day';
        },

        render: function(){
            var self = this;
            var monthMode = this.mode === 'month';
            var quickSelector = '.gfcb-jdp-month-select, .gfcb-jdp-year-select';

            this.$pop.html(
                '<div class="gfcb-jdp-head">' +
                    '<button type="button" class="gfcb-jdp-nav gfcb-jdp-prev">&#8250;</button>' +
                    '<div class="gfcb-jdp-title"></div>' +
                    '<button type="button" class="gfcb-jdp-nav gfcb-jdp-next">&#8249;</button>' +
                '</div>' +
                (monthMode
                    ? '<div class="gfcb-jdp-months"></div>'
                    : '<div class="gfcb-jdp-weekdays"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>' +
                      '<div class="gfcb-jdp-grid"></div>') +
                '<div class="gfcb-jdp-foot">' +
                    '<button type="button" class="gfcb-jdp-today">امروز</button>' +
                    '<button type="button" class="gfcb-jdp-clear">پاک‌کردن</button>' +
                '</div>'
            );

            this.$pop
                .off('change.gfcbjdpQuick', quickSelector)
                .on('change.gfcbjdpQuick', quickSelector, function(){
                    var focusSelector = $(this).hasClass('gfcb-jdp-month-select')
                        ? '.gfcb-jdp-month-select'
                        : '.gfcb-jdp-year-select';
                    var month = Number(self.$pop.find('.gfcb-jdp-month-select').val());
                    var year = Number(self.$pop.find('.gfcb-jdp-year-select').val());

                    if (
                        !Number.isInteger(year) || year < 1 || year > 9999 ||
                        !Number.isInteger(month) || month < 1 || month > 12
                    ) {
                        return;
                    }

                    self.y = year;
                    self.m = month;

                    if (self.mode === 'month') {
                        self.renderMonths();
                    } else {
                        self.renderDays();
                    }

                    self.reposition();
                    self.$pop.find(focusSelector).trigger('focus');
                });

            if (monthMode) {
                this.renderMonths();
            } else {
                this.renderDays();
            }
        },

        renderHeader: function(){
            var today = todayJalali();

            if (!Number.isInteger(this.y) || this.y < 1 || this.y > 9999) {
                this.y = today[0];
            }

            if (!Number.isInteger(this.m) || this.m < 1 || this.m > 12) {
                this.m = today[1];
            }

            var firstYear = Math.min(1200, this.y);
            var lastYear = Math.max(today[0] + 20, this.y);
            var html = '<select class="gfcb-jdp-select gfcb-jdp-month-select" aria-label="انتخاب ماه">';

            for (var month = 1; month <= 12; month++) {
                html += '<option value="' + month + '"' +
                    (month === this.m ? ' selected' : '') + '>' +
                    JMONTHS[month - 1] + '</option>';
            }

            html += '</select><select class="gfcb-jdp-select gfcb-jdp-year-select" aria-label="انتخاب سال">';

            for (var year = lastYear; year >= firstYear; year--) {
                html += '<option value="' + year + '"' +
                    (year === this.y ? ' selected' : '') + '>' +
                    faNum(year) + '</option>';
            }

            html += '</select>';
            this.$pop.find('.gfcb-jdp-title').html(html);

            var previousLabel = this.mode === 'month' ? 'سال قبل' : 'ماه قبل';
            var nextLabel = this.mode === 'month' ? 'سال بعد' : 'ماه بعد';

            this.$pop.find('.gfcb-jdp-prev').attr({
                'aria-label': previousLabel,
                title: previousLabel
            });
            this.$pop.find('.gfcb-jdp-next').attr({
                'aria-label': nextLabel,
                title: nextLabel
            });
        },

        renderMonths: function(){
            this.renderHeader();
            var html = '';
            for (var i=1;i<=12;i++){
                var cls = 'gfcb-jdp-month';
                if (i === this.m) cls += ' active';
                html += '<button type="button" class="'+cls+'" data-m="'+i+'">'+JMONTHS[i-1]+'</button>';
            }
            this.$pop.find('.gfcb-jdp-months').html(html);
        },

        renderDays: function(){
            this.renderHeader();
            var count = jDaysInMonth(this.y, this.m);
            // ستون روز اول: col شنبه=0
            var g = jToG(this.y, this.m, 1);
            var jsDay = new Date(g[0], g[1]-1, g[2]).getDay(); // 0=یکشنبه..6=شنبه
            var col = (jsDay + 1) % 7; // شنبه=0

            var sel = $.trim(this.$target ? (this.$target.val()||'') : '').replace(/-/g,'/').split('/');
            var selY = sel.length===3 ? Number(sel[0]) : 0;
            var selM = sel.length===3 ? Number(sel[1]) : 0;
            var selD = sel.length===3 ? Number(sel[2]) : 0;

            var weekSel = null;
            if (this.mode === 'week' && selY && selM && selD){
                weekSel = jalaliWeekStart(selY, selM, selD);
            }

            var t = todayJalali();

            var html = '';
            for (var i=0;i<col;i++){ html += '<span class="gfcb-jdp-day empty"></span>'; }
            for (var d=1; d<=count; d++){
                var cls = 'gfcb-jdp-day';

                if (this.mode === 'week'){
                    var ws = jalaliWeekStart(this.y, this.m, d);
                    if (weekSel && ws[0] === weekSel[0] && ws[1] === weekSel[1] && ws[2] === weekSel[2]){
                        cls += ' week-sel';
                    }
                    if (ws[0] === this.y && ws[1] === this.m && ws[2] === d){
                        cls += ' week-start';
                    }
                } else if (this.y===selY && this.m===selM && d===selD) {
                    cls += ' sel';
                }

                if (this.y===t[0] && this.m===t[1] && d===t[2]) cls += ' today';
                html += '<span class="'+cls+'" data-d="'+d+'">'+faNum(d)+'</span>';
            }
            this.$pop.find('.gfcb-jdp-grid').html(html);
        }
    };

    // اتصال date-picker به فیلدها (delegation؛ برای فیلدهای داینامیک مودال هم کار می‌کند)
    $('body').on('focus click', '.gfcb-jdate', function(e){
        e.preventDefault();
        GFCBDatePicker.open($(this));
    });
    
}(jQuery));
