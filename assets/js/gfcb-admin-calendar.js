/**
 * GFCB Admin Calendar — ویجت ویرایش واحدهای تقویم (بازنویسی نسل ۵).
 * ظاهر شبیه فرانت + کلیک روی هر واحد برای کاستوم‌سازی قیمت/موجودی/پله/رنگ/توضیح.
 * مستقل و ایزوله؛ روی document با delegated events کار می‌کند.
 */
(function ($) {
    'use strict';

    var FA = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    function faNum(x){ return String(x==null?'':x).replace(/\d/g, function(d){ return FA[d]; }); }
    function esc(t){ return String(t==null?'':t).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function money(n){ n = Number(n)||0; return faNum(n.toLocaleString('en-US')); }
    function parseJson(s, def){ if (typeof s !== 'string') return (s||def); try { return JSON.parse(s); } catch(e){ return def; } }

    // ساخت لیست اسلات‌های ساعتی بین ساعت شروع و پایان.
    function buildSlots(open, close, minutes){
        minutes = (minutes === 30) ? 30 : 60;
        var slots = [];
        var total = open * 60;
        var end = close * 60;
        while (total + minutes <= end){
            var h = Math.floor(total / 60), mm = total % 60;
            var pad = function(n){ return (n < 10 ? '0' : '') + n; };
            var start = pad(h) + ':' + pad(mm) + ':00';
            var t2 = total + minutes, h2 = Math.floor(t2/60), m2 = t2%60;
            var label = pad(h) + ':' + pad(mm) + ' تا ' + pad(h2) + ':' + pad(m2);
            slots.push({ start: start, label: label });
            total += minutes;
        }
        return slots;
    }

    var AJAX = (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.ajaxUrl : '';
    var NONCE = (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.nonce : '';

    /* ============================================================
     *  تقویم روزانه / ساعتی — مدیریت ماه و کلیک روی روز
     * ============================================================ */
    function DailyAdmin($root){
        this.$root = $root;
        this.cal   = Number($root.data('cal'));
        this.type  = String($root.data('type') || 'daily');
        this.priceMode = String($root.data('price-mode') || 'fixed');
        this.tierInvMode = String($root.data('tier-inventory-mode') || 'shared');
        this.tiers = parseJson($root.data('tiers'), []) || [];
        this.defPrice = Number($root.data('def-price')) || 0;
        this.defInv   = Number($root.data('def-inv')) || 0;
        this.open     = Number($root.data('open')) || 8;
        this.close    = Number($root.data('close')) || 18;
        this.slotMin  = Number($root.data('slot-minutes')) || 60;
        this.slots    = buildSlots(this.open, this.close, this.slotMin);
        this.jy = Number($root.data('jy'));
        this.jm = Number($root.data('jm'));
        this.specialColor = '#f59e0b';
        this.specialLabel = 'ویژه';
        this.days = {};   // gdate -> day data
        this.weekStart = null;        // نمای ساعتی: شنبه‌ی هفته‌ی جاری (gdate)
        this._pendingWeekPick = null; // هنگام عبور از مرز ماه: 'first' یا 'last'
        this.$grid  = $root.find('.gfcb-adm-grid');
        this.$title = $root.find('.gfcb-adm-title');
        this.$modal = $root.closest('.gfcb-admin-main').find('.gfcb-adm-modal');
        if (!this.$modal.length) this.$modal = $('.gfcb-adm-modal').first();
        this.bind();
        this.load();
    }

    DailyAdmin.prototype.bind = function(){
        var self = this;
        this.$root.on('click', '.gfcb-adm-prev', function(e){ e.preventDefault(); self.jm--; if(self.jm<1){self.jm=12;self.jy--;} self.load(); });
        this.$root.on('click', '.gfcb-adm-next', function(e){ e.preventDefault(); self.jm++; if(self.jm>12){self.jm=1;self.jy++;} self.load(); });
        // کلیک روی روز — delegated روی ریشه (مقاوم در برابر بازسازی گرید)
        this.$root.on('click', '.gfcb-day:not(.past):not(.empty)', function(e){
            e.preventDefault();
            self.openModal($(this).attr('data-g'));
        });

        // نمای ساعتی: انتخاب روز از نوار. کلیک دوباره روی روزِ فعال → مودال کامل روز
        // (قیمت/موجودی یا پله‌های کل ساعات + برچسب/رنگ/فعال). ویرایش سریع ساعت‌ها حذف شده است.
        this.$root.on('click', '.gfcb-adm-day-chip', function(e){
            e.preventDefault();
            var g = $(this).attr('data-g');
            if (!g) return;
            var wasActive = (self.activeDay === g);
            self.activeDay = g;
            self.renderHourlyView();
            if (wasActive){ self.openModal(g); }
        });
        // کلیک روی اسلات ساعت → همان مودال روز، در «حالت ساعت» (فقط قیمت/موجودی/پله‌ی همان ساعت + برچسب/رنگ/فعال روز)
        this.$root.on('click', '.gfcb-adm-hour-cell', function(e){
            e.preventDefault();
            e.stopPropagation();
            self.openModal($(this).attr('data-g'), $(this).attr('data-slot'));
        });

        // ناوبری هفتگی نمای ساعتی (عیناً مثل فرانت): هفته‌ی قبل / بعد
        this.$root.on('click', '.gfcb-prev-week', function(e){
            e.preventDefault();
            self.gotoWeek(-1);
        });
        this.$root.on('click', '.gfcb-next-week', function(e){
            e.preventDefault();
            self.gotoWeek(1);
        });
    };

    // روزهای هفته‌ی جاری (از weekStart تا شنبه‌ی بعدی/انتهای ماه).
    DailyAdmin.prototype.weekDays = function(){
        var days = this.monthDaysArr || [];
        if (!days.length) return [];
        var startIdx = -1;
        for (var i=0;i<days.length;i++){ if (days[i].gdate === this.weekStart){ startIdx = i; break; } }
        if (startIdx < 0){ startIdx = 0; this.weekStart = days[0].gdate; }
        var out = [days[startIdx]];
        for (var k=startIdx+1;k<days.length;k++){
            if (Number(days[k].col) === 0) break;
            out.push(days[k]);
        }
        return out;
    };

    // انتخاب روز فعال داخل هفته‌ی جاری (اولین روز غیرگذشته/غیرتعطیل، وگرنه اولین روز هفته).
    DailyAdmin.prototype.pickActiveInWeek = function(){
        var week = this.weekDays();
        if (!week.length) return;
        var pick = week.filter(function(d){ return !d.offday && !d.is_past; })[0] || week[0];
        this.activeDay = pick.gdate;
    };

    // پیمایش هفته‌ها؛ در مرز ماه، ماه بعد/قبل لود می‌شود.
    DailyAdmin.prototype.gotoWeek = function(dir){
        var days = this.monthDaysArr || [];
        if (!days.length) return;

        var startIdx = -1;
        for (var i=0;i<days.length;i++){ if (days[i].gdate === this.weekStart){ startIdx = i; break; } }
        if (startIdx < 0) startIdx = 0;

        // طول هفته‌ی فعلی = تا شنبه‌ی بعدی (col===0) یا انتهای آرایه.
        var len = 1;
        for (var k=startIdx+1;k<days.length;k++){
            if (Number(days[k].col) === 0) break;
            len++;
        }

        if (dir > 0){
            var nextIdx = startIdx + len;
            if (nextIdx < days.length){
                this.weekStart = days[nextIdx].gdate;
                this.pickActiveInWeek();
                this.renderHourlyView();
            } else {
                this._pendingWeekPick = 'first';
                this.jm++; if (this.jm > 12){ this.jm = 1; this.jy++; }
                this.load();
            }
        } else {
            if (startIdx > 0){
                var prevSat = startIdx - 1;
                while (prevSat > 0 && Number(days[prevSat].col) !== 0){ prevSat--; }
                this.weekStart = days[prevSat].gdate;
                this.pickActiveInWeek();
                this.renderHourlyView();
            } else {
                this._pendingWeekPick = 'last';
                this.jm--; if (this.jm < 1){ this.jm = 12; this.jy--; }
                this.load();
            }
        }
    };

    DailyAdmin.prototype.load = function(){
        var self = this;
        this.$grid.html('<div class="gfcb-adm-loading">در حال بارگذاری…</div>');
        $.post(AJAX, { action:'gfcb_admin_month', nonce:NONCE, cal:this.cal, jy:this.jy, jm:this.jm })
        .done(function(res){
            if (!res || !res.success){ self.$grid.html('<div class="gfcb-adm-loading">خطا در بارگذاری</div>'); return; }
            var m = res.data.month;
            self.specialColor = res.data.special_color || '#f59e0b';
            self.specialLabel = res.data.special_label || 'ویژه';
            self.bookingUntil = res.data.booking_until || '';          // 'YYYY-MM-DD' یا ''
            self.bookingUntilTime = res.data.booking_until_time || ''; // 'HH:MM' یا ''
            self.$title.text(res.data.title || (faNum(m.name) + ' ' + faNum(m.jy)));
            self._monthName = m.name || '';
            self.days = {};
            m.days.forEach(function(d){ self.days[d.gdate] = d; });
            self.render(m);
        })
        .fail(function(){ self.$grid.html('<div class="gfcb-adm-loading">خطا در ارتباط با سرور</div>'); });
    };

    DailyAdmin.prototype.render = function(m){
        var self = this;

        // نمای ساعتی شبیه فرانت — ایزوله؛ روزانه از این شاخه عبور نمی‌کند.
        if (this.type === 'hourly'){
            this.monthDaysArr = (m.days || []).filter(function(d){ return d && d.gdate; });
            this.initWeekStart();
            this.renderHourlyView();
            return;
        }

        var first = (m.days[0] && typeof m.days[0].col !== 'undefined') ? m.days[0].col : 0;
        var html = '';
        for (var i=0;i<first;i++){ html += '<div class="gfcb-day empty"></div>'; }

        m.days.forEach(function(d){
            var g = d.gdate;
            var cls = 'gfcb-day';
            if (d.is_past) {
                cls += ' past';
            } else if (d.offday) {
                cls += ' offday';
            } else if (d.holiday) {
                cls += ' dis holiday';
            } else if (!d.active) {
                cls += ' dis';
            }

            if (d.is_special) {
                cls += ' sp';
            }

            html += '<div class="' + cls + '" data-g="' + esc(g) + '">';
            html += '<span class="n">' + faNum(d.jd) + '</span>';

            // قیمت (مثل فرانت) — مقدار مؤثر
            if (!d.is_past && !d.offday){
                var priceShown = (typeof d.price_custom !== 'undefined' && d.price_custom !== '') ? d.price_custom : d.price;
                if (priceShown){
                    var isSp = (typeof d.price_custom !== 'undefined' && d.price_custom !== '') || (d.price_json && d.price_json.length);
                    html += '<span class="p' + (isSp ? ' is-special' : '') + '">' + money(priceShown) + '</span>';
                }
            }

            // موجودی داخل سلول روز نمایش داده نمی‌شود (طبق درخواست: فقط قیمت/برچسب‌ها).

            // برچسب‌ها — متن دلخواه (note) در اولویت؛ رنگ از تم مگر کاربر رنگ کاستوم داده باشد.
            if (d.offday){
                html += '<span class="badge off">تعطیل</span>';
            } else if (!d.is_past){
                if (!d.active){
                    if (d.holiday){
                        var hTitle = d.note ? d.note : 'تعطیل رسمی';
                        html += '<span class="badge official" title="' + esc(hTitle) + '">' + esc(hTitle) + '</span>';
                    } else {
                        var disTxt = d.after_until ? 'غیرفعال' : (d.note ? d.note : 'غیرفعال');
                        var disCol = (!d.after_until && d.label_color) ? ' style="background:' + esc(d.label_color) + ' !important;color:#fff !important;"' : '';
                        html += '<span class="badge dis"' + disCol + '>' + esc(disTxt) + '</span>';
                    }
                } else if (d.soldout){
                    html += '<span class="badge sold">تکمیل شده</span>';
                } else if (d.note || d.is_special){
                    var spTxt = d.note ? d.note : 'ویژه';
                    var col = d.label_color ? ' style="background:' + esc(d.label_color) + ' !important;color:#fff !important;"' : '';
                    html += '<span class="badge sp"' + col + '>' + esc(spTxt) + '</span>';
                }
            }

            html += '</div>';
        });

        this.$grid.html(html);
    };

    // تعیین شنبه‌ی هفته‌ی فعال پس از لود هر ماه (با احترام به _pendingWeekPick هنگام عبور از مرز ماه).
    DailyAdmin.prototype.initWeekStart = function(){
        var days = this.monthDaysArr || [];
        if (!days.length){ this.weekStart = null; return; }

        // شروع هفته‌ها: روز اول ماه + هر شنبه (col===0).
        var saturdays = [];
        days.forEach(function(d, i){ if (i === 0 || Number(d.col) === 0){ saturdays.push(d.gdate); } });

        if (this._pendingWeekPick === 'last'){
            this.weekStart = saturdays[saturdays.length - 1];
        } else if (this._pendingWeekPick === 'first'){
            this.weekStart = saturdays[0];
        } else {
            // بار اول: هفته‌ای که شامل روز فعال/اولین روز مناسب است.
            var validIdx = -1;
            if (this.activeDay){ for (var i=0;i<days.length;i++){ if (days[i].gdate === this.activeDay){ validIdx = i; break; } } }
            if (validIdx < 0){
                var pick = days.filter(function(d){ return !d.offday && !d.is_past; })[0] || days[0];
                validIdx = days.indexOf(pick);
            }
            var s = validIdx;
            while (s > 0 && Number(days[s].col) !== 0){ s--; }
            this.weekStart = days[s].gdate;
        }
        this._pendingWeekPick = null;
        this.pickActiveInWeek();
    };

    // ===== نمای ساعتی ادمین شبیه فرانت (فقط ظاهر؛ کلیک = مودال کامل موجود) =====
    DailyAdmin.prototype.renderHourlyView = function(){
        var self = this;
        var allDays = this.monthDaysArr || [];
        if (!allDays.length){ this.$grid.html('<div class="gfcb-adm-loading">روزی برای نمایش نیست.</div>'); return; }

        var weekNames = ['شنبه','یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه'];

        // فقط روزهای هفته‌ی جاری (عیناً مثل فرانت).
        var days = this.weekDays();
        if (!days.length){ days = allDays; }

        // روز فعال: اگر داخل این هفته نیست، اولین روز غیرگذشته/غیرتعطیل همین هفته.
        var validIdx = -1;
        for (var i=0;i<days.length;i++){ if (days[i].gdate === this.activeDay){ validIdx=i; break; } }
        if (validIdx < 0){
            var pick = days.filter(function(d){ return !d.offday && !d.is_past; })[0] || days[0];
            this.activeDay = pick.gdate;
        }

        // برچسب هفته: از اولین تا آخرین روز هفته (مثل «۴ تا ۱۰ مهر»).
        var wLabel = faNum(days[0].jd) + ' تا ' + faNum(days[days.length-1].jd) + ' ' + esc(self._monthName || '');

        // نوار روزهای هفته (chip) — فقط هفته‌ی جاری.
        var strip = '';
        days.forEach(function(d){
            var cls = 'gfcb-day-chip';
            if (d.gdate === self.activeDay) cls += ' active';
            if (d.offday || d.is_past || !d.active) cls += ' off';

            var badge = '';
            if (d.offday){ badge = '<span class="dc-badge off">تعطیل</span>'; }
            else if (!d.active){
                if (d.holiday){ badge = '<span class="dc-badge official">'+esc(d.note||'تعطیل رسمی')+'</span>'; }
                else { var dc=d.label_color?' style="background:'+esc(d.label_color)+' !important;color:#fff !important;"':''; badge = '<span class="dc-badge dis"'+dc+'>'+esc(d.note||'غیرفعال')+'</span>'; }
            } else if (d.soldout){ badge = '<span class="dc-badge official">تکمیل</span>'; }
            else if (d.note || d.is_special){ var c=d.label_color?' style="background:'+esc(d.label_color)+' !important;color:#fff !important;"':''; badge = '<span class="dc-badge sp"'+c+'>'+esc(d.note||self.specialLabel||'ویژه')+'</span>'; }

            strip += '<button type="button" class="'+cls+' gfcb-adm-day-chip" data-g="'+esc(d.gdate)+'">'+
                badge +
                '<span class="dc-week">'+esc(weekNames[d.col]||'')+'</span>'+
                '<span class="dc-num">'+faNum(d.jd)+'</span>'+
                '<span class="dc-month">'+esc(self._monthName||'')+'</span>'+
            '</button>';
        });

        // گرید ساعت‌های روز فعال.
        var d = null;
        for (var k=0;k<days.length;k++){ if (days[k].gdate === this.activeDay){ d = days[k]; break; } }
        var hours = '';
        var tieredMode = (this.priceMode === 'tiered');
        if (d && !d.is_past && !d.offday){
            var sp = d.slot_prices || {};
            // موجودی مؤثر روز (برای اسلات‌های بدون override) — مثل فرانت.
            var dayInv = (d.inv_custom !== '' && d.inv_custom != null) ? d.inv_custom
                       : ((typeof d.inventory !== 'undefined' && d.inventory != null) ? d.inventory : self.defInv);
            // لیست ساعت‌های غیرفعال‌شده‌ی این روز (slot_prices._off).
            var offList = (sp && Array.isArray(sp._off)) ? sp._off : [];

            // محدودیت «رزرو تا تاریخ و ساعت»: ساعت‌های بعد از حد مجاز غیرفعال می‌شوند.
            var buDate = self.bookingUntil || '';
            var buTime = self.bookingUntilTime || '';
            function slotAfterUntil(gdate, slotStart){
                if (!buDate) return false;
                if (gdate > buDate) return true;                 // روزهای بعد از تاریخ حد مجاز
                if (gdate === buDate && buTime){
                    // ساعت اسلات (HH:MM) با ساعت حد مجاز مقایسه شود.
                    var slotHM = String(slotStart).slice(0,5);
                    return slotHM >= buTime;                      // از ساعت حد مجاز به بعد غیرفعال
                }
                return false;
            }

            this.slots.forEach(function(sl){
                var afterUntil = slotAfterUntil(d.gdate, sl.start);
                var slotOff = (offList.indexOf(sl.start) >= 0) || afterUntil;
                var raw = sp[sl.start];
                var isObj = (raw && typeof raw === 'object' && !Array.isArray(raw));
                var pr = isObj ? (raw.price != null ? raw.price : '') : (typeof raw === 'number' ? raw : '');
                var iv = (isObj && raw.inventory != null) ? raw.inventory : '';
                var isSp = tieredMode ? (Array.isArray(raw) && raw.length) : (pr !== '');
                var slotFactor = Number(self.slotMin) === 30
                    ? 0.5
                    : 1;

                var inheritedPrice = (
                    d.price_custom !== ''
                    && d.price_custom != null
                )
                    ? Number(d.price_custom)
                    : Number(self.defPrice);

                var effP = pr !== ''
                    ? Number(pr)
                    : Math.round(inheritedPrice * slotFactor);

                var effI = (iv !== '') ? iv : dayInv;

                // ساعت غیرفعال: نه قیمت/موجودی نشان می‌دهیم، فقط برچسب «غیرفعال» (عین ظاهر off فرانت).
                var metaHtml = '';
                if (slotOff){
                    metaHtml = '<span class="gfcb-hour-meta"><span class="gfcb-hour-sp" style="background:#94a3b8 !important;color:#fff !important;">غیرفعال</span></span>';
                } else if (!tieredMode){
                    // فقط در حالت قیمت ثابت: موجودی (بَج گوشه‌ای عین فرانت) + قیمت. در حالت پله‌ای: هیچ‌کدام.
                    var availHtml = '<span class="gfcb-hour-avail"><span class="gfcb-slot-avail">'+faNum(effI)+'</span></span>';
                    var spBadge = isSp
                        ? '<span class="gfcb-hour-sp"'+(self.specialColor?(' style="background:'+esc(self.specialColor)+' !important;color:#fff !important;"'):'')+'>'+esc(self.specialLabel||'ویژه')+'</span>'
                        : '';
                    var priceHtml = '<span class="gfcb-hour-price'+(isSp?' is-special':'')+'">'+spBadge+'<span class="gfcb-hour-price-val">'+money(effP)+'</span></span>';
                    metaHtml = '<span class="gfcb-hour-meta">'+availHtml+priceHtml+'</span>';
                }

                // ساعت غیرفعال کلاس off می‌گیرد (استایل راه‌راه/کم‌رنگ عین فرانت از gfcb-front.css)؛
                // بقیه free تا بَج موجودی گوشه‌ای فرانت اعمال شود. کلیک همچنان مودال ساعت را باز می‌کند.
                var stateCls = slotOff ? ' off' : ' free';
                hours += '<div class="gfcb-hour-row gfcb-slot-cell'+stateCls+' gfcb-adm-hour-cell'+(isSp?' has-note':'')+(slotOff?' is-off':'')+'" data-g="'+esc(d.gdate)+'" data-slot="'+esc(sl.start)+'">'+
                    '<span class="gfcb-hour-time">'+faNum(sl.label.split(' ')[0])+'</span>'+
                    metaHtml +
                '</div>';
            });
        } else {
            hours = '<div class="gfcb-adm-loading">این روز قابل ویرایش نیست.</div>';
        }

        var out =
            '<div class="gfcb-adm-hourly gfcb-hourly">'+
                '<div class="gfcb-week-nav">'+
                    '<button type="button" class="gfcb-prev-week" aria-label="هفته قبل">‹</button>'+
                    '<div class="gfcb-week-chip"><span class="gfcb-week-label">'+wLabel+'</span></div>'+
                    '<button type="button" class="gfcb-next-week" aria-label="هفته بعد">›</button>'+
                '</div>'+
                '<div class="gfcb-cal gfcb-cal-vertical">'+
                    '<div class="gfcb-day-strip">'+strip+'</div>'+
                    '<div class="gfcb-hour-list">'+hours+'</div>'+
                '</div>'+
            '</div>';

        this.$grid.html(out);
    };

    // slotStart اختیاری: اگر داده شود، مودال روز در «حالت ساعت» باز می‌شود و
    // قیمت/موجودی/پله‌ها مربوط به همان ساعت خواهند بود (نه کل روز).
    DailyAdmin.prototype.openModal = function(g, slotStart){
        var d = this.days[g];
        if (!d) return;
        var $m = this.$modal;
        var tiered = (this.priceMode === 'tiered');
        var slotMode = !!slotStart;

        // state حالت ساعت روی مودال (برای ذخیره).
        this._editSlot = slotMode ? slotStart : null;

        $m.data('gfcb-src', this.cal);
        $m.find('.gfcb-m-gdate').val(g);

        if (slotMode){
            $m.find('.gfcb-m-date').text(faNum(d.jd) + ' — ساعت ' + faNum((this.slotLabelFor(slotStart).split(' ')[0])));
        } else {
            $m.find('.gfcb-m-date').text(faNum(d.jd));
        }

        // توضیح/رنگ همیشه سطح روز است.
        $m.find('.gfcb-m-note').val(d.note || '');
        $m.find('.gfcb-m-color').val(d.label_color || this.specialColor);

        // چک‌باکس «فعال»: در حالت روز = فعال‌بودن روز؛ در حالت ساعت = فعال‌بودن همان ساعت.
        if (slotMode){
            var offList = (d.slot_prices && d.slot_prices._off) ? d.slot_prices._off : [];
            var slotDisabled = (offList.indexOf(slotStart) >= 0);
            $m.find('.gfcb-m-active').prop('checked', !slotDisabled);
        } else {
            $m.find('.gfcb-m-active').prop('checked', !!d.active);
        }

        $m.find('.gfcb-m-fixed-wrap').toggle(!tiered);
        $m.find('.gfcb-m-tiers-wrap').toggle(tiered);

        if (slotMode){
            // مقادیر مربوط به همان ساعت.
            var sp = d.slot_prices || {};
            var raw = sp[slotStart];
            if (tiered){
                this.fillTiers($m, d, raw);   // raw = آرایه‌ی override پله‌ی همان ساعت
            } else {
                var isObj = (raw && typeof raw === 'object' && !Array.isArray(raw));
                var pr = isObj ? (raw.price != null ? raw.price : '') : (typeof raw === 'number' ? raw : '');
                var siv = (isObj && raw.inventory != null) ? raw.inventory : '';
                var inheritedDayPrice = (
                    d.price_custom !== ''
                    && d.price_custom != null
                )
                    ? Number(d.price_custom)
                    : Number(this.defPrice);

                var slotFactor = Number(this.slotMin) === 30
                    ? 0.5
                    : 1;

                var dayP = Math.round(
                    inheritedDayPrice * slotFactor
                );

                var dayI = (d.inv_custom  !== '' && d.inv_custom  != null) ? d.inv_custom  : this.defInv;
                /*
                 * در حالت ویرایش ساعت، مقدار پیش‌فرض فقط placeholder است.
                 * اگر override واقعی وجود نداشته باشد، input خالی می‌ماند.
                 */
                $m.find('.gfcb-m-price')
                    .val(pr !== '' ? pr : '')
                    .attr(
                        'placeholder',
                        dayP
                            ? faNum(dayP) + ' (روز/پیش‌فرض)'
                            : 'قیمت روز/پیش‌فرض'
                    );

                $m.find('.gfcb-m-inv')
                    .val(siv !== '' ? siv : '')
                    .attr(
                        'placeholder',
                        dayI
                            ? faNum(dayI) + ' (روز/پیش‌فرض)'
                            : 'موجودی روز/پیش‌فرض'
                    );
            }
        } else {
            // مقادیر سطح روز.
            var pc = (typeof d.price_custom !== 'undefined' && d.price_custom !== '') ? d.price_custom : ( this.defPrice || '' );
            $m.find('.gfcb-m-price').val(pc).attr('placeholder', this.defPrice ? (faNum(this.defPrice)+' (پیش‌فرض)') : 'پیش‌فرض تقویم');
            var iv = (typeof d.inv_custom !== 'undefined' && d.inv_custom !== '') ? d.inv_custom : ( this.defInv || '' );
            $m.find('.gfcb-m-inv').val(iv).attr('placeholder', this.defInv ? (faNum(this.defInv)+' (پیش‌فرض)') : 'پیش‌فرض تقویم');
            if (tiered){ this.fillTiers($m, d); }
        }

        // عنوان دکمه‌ی ذخیره + برچسب چک‌باکس فعال (روز یا ساعت).
        $m.find('.gfcb-m-save').text(slotMode ? 'ذخیره ساعت' : 'ذخیره روز');
        $m.find('.gfcb-m-active').closest('label').contents().filter(function(){
            return this.nodeType === 3; // فقط متن label
        }).last().replaceWith(slotMode ? ' این ساعت فعال و قابل انتخاب باشد' : ' فعال و قابل انتخاب باشد');

        this._modalDay = d;
        $m.css('display', 'flex');
    };

    // پرکردن لیست ساعت‌های یک روز در مودال.
    DailyAdmin.prototype.fillSlots = function($m, d){
        var self = this;
        var sp = d.slot_prices || {};
        var html = '';
        this.slots.forEach(function(sl){
            var raw = sp[sl.start];
            var pr = (raw && typeof raw === 'object' && !Array.isArray(raw)) ? (raw.price != null ? raw.price : '') : (typeof raw === 'number' ? raw : '');
            var iv = (raw && typeof raw === 'object' && !Array.isArray(raw) && raw.inventory != null) ? raw.inventory : '';

            // کارت هر ساعت — ظاهر شبکه‌ای شبیه فرانت (کلاس‌های gfcb-slot-row/price/inv برای سازگاری با collectSlots حفظ شده‌اند).
            html += '<div class="gfcb-slot-row gfcb-slot-card' + ((pr !== '' || iv !== '') ? ' has-custom' : '') + '" data-slot="' + sl.start + '">';
            html += '<span class="gfcb-slot-label">' + esc(sl.label) + '</span>';
            html += '<div class="gfcb-slot-card-fields">';
            html += '<label class="gfcb-slot-field"><span class="gfcb-slot-field-lbl">قیمت</span>';
            html += '<input type="number" class="gfcb-slot-price" min="0" step="1" value="' + pr + '" placeholder="' + faNum(self.defPrice||0) + '"></label>';
            html += '<label class="gfcb-slot-field"><span class="gfcb-slot-field-lbl">موجودی</span>';
            html += '<input type="number" class="gfcb-slot-inv" min="0" step="1" value="' + iv + '" placeholder="' + faNum(self.defInv||0) + '"></label>';
            html += '</div>';
            html += '</div>';
        });
        $m.find('.gfcb-slot-price-list').html(html);
    };

    // جمع‌آوری قیمت/موجودی اسلات‌ها هنگام ذخیره.
    DailyAdmin.prototype.collectSlots = function($m){
        var out = {};
        $m.find('.gfcb-slot-row').each(function(){
            var $r = $(this);
            var slot = $r.data('slot');
            var pr = $r.find('.gfcb-slot-price').val();
            var iv = $r.find('.gfcb-slot-inv').val();
            var obj = {};
            if (pr !== '' && pr != null) obj.price = Number(pr);
            if (iv !== '' && iv != null) obj.inventory = Number(iv);
            if (Object.keys(obj).length){ out[slot] = obj; }
        });
        return out;
    };

    // slotRaw اختیاری: اگر داده شود (آرایه‌ی override پله‌ی یک ساعت)، مبنای مقادیر همان ساعت است.
    DailyAdmin.prototype.fillTiers = function($m, d, slotRaw){
        var self = this;
        var pj = (typeof slotRaw !== 'undefined')
            ? (Array.isArray(slotRaw) ? slotRaw : [])
            : (d.price_json || []);
        var byPair = {};
        pj.forEach(function(t){ byPair[t.min+'-'+t.max] = t; });
        var html = '';
        this.tiers.forEach(function(t){
            var ov = byPair[t.min+'-'+t.max] || {};
            // مقدار مؤثر به‌عنوان value پر می‌شود تا با تغییر یک فیلد، دیگری صفر نشود.
            var baseP = (t.price != null && t.price !== '') ? Number(t.price) : Number(self.defPrice || 0);
            var baseI = (t.inventory != null && t.inventory !== '') ? Number(t.inventory) : Number(self.defInv || 0);
            var tierPrice = (ov.price != null) ? ov.price : baseP;
            var tierInv   = (ov.inventory != null) ? ov.inventory : baseI;

            html += '<div class="gfcb-m-tier-row" data-min="'+t.min+'" data-max="'+t.max+'" data-base-price="'+baseP+'" data-base-inv="'+baseI+'">';
            html += '<span class="gfcb-rule-txt">'+faNum(t.min)+' تا '+faNum(t.max)+' نفر</span>';
            html += '<input type="number" class="gfcb-mt-price" min="0" step="1" value="'+tierPrice+'" placeholder="'+faNum(baseP)+'">';
            html += '<input type="number" class="gfcb-mt-inv" min="0" step="1" value="'+tierInv+'" placeholder="'+faNum(baseI)+'">';
            html += '</div>';
        });
        $m.find('.gfcb-m-tiers').html(html);
    };

    /* ===== مودال ویرایش یک ساعت خاص ===== */

    // برچسب متن ساعت از روی start (مثل «۰۸:۰۰ تا ۰۹:۰۰»).
    DailyAdmin.prototype.slotLabelFor = function(slotStart){
        for (var i=0;i<this.slots.length;i++){ if (this.slots[i].start === slotStart){ return this.slots[i].label; } }
        return slotStart;
    };

    // ذخیره‌ی روز/ساعت (delegated روی document — مقاوم).
    $(document).on('click', '.gfcb-adm-modal .gfcb-m-save', function(e){
        e.preventDefault();
        var $m = $(this).closest('.gfcb-adm-modal');
        var $root = $m.closest('.gfcb-admin-main').find('.gfcb-admin-calendar').first();
        if (!$root.length) $root = $('.gfcb-admin-calendar').first();
        var inst = $root.data('gfcb-daily-instance');
        if (!inst) return;

        var g = $m.find('.gfcb-m-gdate').val();
        var slotMode = !!inst._editSlot;

        // توضیح/رنگ همیشه سطح روز است.
        var data = {
            action: 'gfcb_admin_save_day',
            nonce: NONCE,
            cal: inst.cal,
            gdate: g,
            note: $m.find('.gfcb-m-note').val() || '',
            label_color: $m.find('.gfcb-m-color').val() || ''
        };

        // چک‌باکس «فعال»: در حالت روز روی is_active روز اثر می‌کند؛
        // در حالت ساعت روی فعال‌بودن همان ساعت (slot_prices._off) — بدون تغییر فعال‌بودن روز.
        var slotActive = $m.find('.gfcb-m-active').is(':checked');
        if (!slotMode){
            data.active = slotActive ? 1 : 0;
        } else {
            // در حالت ساعت، active روز را نمی‌فرستیم تا وضعیت روز حفظ شود.
            // (upsert_day وقتی active در POST نباشد، مقدار قبلی is_active را نگه نمی‌دارد؛
            //  پس برای حفظ وضعیت روز، مقدار فعلی روز را می‌فرستیم.)
            data.active = (inst.days[g] && inst.days[g].active) ? 1 : 0;
        }

        // جمع‌آوری پله‌ها از فیلدهای مودال (مشترک بین حالت روز و ساعت).
        function collectTiers(){
            var pj = [];
            $m.find('.gfcb-m-tier-row').each(function(){
                var $t = $(this);
                var pr = $t.find('.gfcb-mt-price').val();
                var iv = $t.find('.gfcb-mt-inv').val();
                var baseP = Number($t.data('base-price') || 0);
                var baseI = Number($t.data('base-inv') || 0);
                var priceChanged = (pr !== '' && pr != null) && Number(pr) !== baseP;
                var invChanged   = (iv !== '' && iv != null) && Number(iv) !== baseI;
                if (priceChanged || invChanged){
                    var row = { min: Number($t.data('min')), max: Number($t.data('max')) };
                    if (priceChanged) row.price = Number(pr);
                    if (invChanged)   row.inventory = Number(iv);
                    pj.push(row);
                }
            });
            return pj;
        }

        if (slotMode){
            // حالت ساعت: فقط slot_prices همان ساعت را merge می‌کنیم و price/inventory/price_json روز را دست نمی‌زنیم.
            var slot = inst._editSlot;
            var day  = inst.days[g] || {};
            var sp = $.extend(true, {}, day.slot_prices || {});
            var slotVal = null;

            if (inst.priceMode === 'tiered'){
                var arr = collectTiers();
                slotVal = arr.length ? arr : null;
            } else {
                var pr = $m.find('.gfcb-m-price').val();
                var iv = $m.find('.gfcb-m-inv').val();
                var obj = {};
                if (pr !== '' && pr != null) obj.price = Number(pr);
                if (iv !== '' && iv != null) obj.inventory = Number(iv);
                slotVal = Object.keys(obj).length ? obj : null;
            }

            if (slotVal === null){ delete sp[slot]; } else { sp[slot] = slotVal; }

            // فعال/غیرفعال کردن همین ساعت از طریق لیست _off (بدون اثر روی روز یا سایر ساعت‌ها).
            var offList = Array.isArray(sp._off) ? sp._off.slice() : [];
            var offIdx = offList.indexOf(slot);
            if (slotActive){
                if (offIdx >= 0) offList.splice(offIdx, 1); // فعال شد → از لیست غیرفعال‌ها حذف
            } else {
                if (offIdx < 0) offList.push(slot);          // غیرفعال شد → به لیست اضافه
            }
            if (offList.length){ sp._off = offList; } else { delete sp._off; }

            data.slot_prices = JSON.stringify(sp);
            // توجه: عمداً price/inventory/price_json ارسال نمی‌شوند تا داده‌ی سطح روز حفظ شود.
        } else {
            // حالت روز (رفتار قبلی).
            if (inst.priceMode === 'tiered'){
                data.price_json = JSON.stringify(collectTiers());
            } else {
                data.price = $m.find('.gfcb-m-price').val();
                data.inventory = $m.find('.gfcb-m-inv').val();
            }
        }

        var $btn = $(this);
        var savedLabel = slotMode ? 'ذخیره ساعت' : 'ذخیره روز';
        $btn.prop('disabled', true).text('در حال ذخیره…');
        $.post(AJAX, data).done(function(res){
            $btn.prop('disabled', false).text(savedLabel);
            $m.css('display', 'none');
            inst._editSlot = null;
            inst.load(); // بازخوانی ماه/هفته
        }).fail(function(){
            $btn.prop('disabled', false).text(savedLabel);
            alert('خطا در ذخیره.');
        });
    });

    $(document).on('click', '.gfcb-adm-modal .gfcb-m-cancel', function(e){
        e.preventDefault();
        var $root = $(this).closest('.gfcb-admin-main').find('.gfcb-admin-calendar').first();
        if (!$root.length) $root = $('.gfcb-admin-calendar').first();
        var inst = $root.data('gfcb-daily-instance');
        if (inst) inst._editSlot = null;
        $(this).closest('.gfcb-adm-modal').css('display', 'none');
    });

    $(document).on('click', '.gfcb-adm-modal .gfcb-m-color-clear', function(e){
        e.preventDefault();
        $(this).closest('.gfcb-adm-modal').find('.gfcb-m-color').val('');
    });

    // (هندلرهای «ویرایش سریع ساعت‌ها» حذف شدند؛ ویرایش هر ساعت از مودال ساعت انجام می‌شود.)

    // بستن مودال با کلیک روی پس‌زمینه‌ی تیره (نه روی خود باکس).

    // (مودال ساعت جدید حذف شد؛ ویرایش هر ساعت از همان مودال روز در «حالت ساعت» انجام می‌شود.)


    // بستن مودال با کلیک روی پس‌زمینه‌ی تیره (نه روی خود باکس).
    $(document).on('click', '.gfcb-adm-modal', function(e){
        if ($(e.target).hasClass('gfcb-adm-modal')){
            $(this).css('display', 'none');
        }
    });

    // راه‌اندازی همه‌ی ویجت‌های تقویم روزانه/ساعتی روی صفحه.
    function initDaily(){
        $('.gfcb-admin-calendar').each(function(){
            var $r = $(this);
            if ($r.data('gfcb-daily-init')) return;
            $r.data('gfcb-daily-init', true);
            var inst = new DailyAdmin($r);
            $r.data('gfcb-daily-instance', inst);
        });
    }

    $(function(){
        initDaily();
    });

    // در دسترس برای فازهای بعد (ذخیره‌ی روز، ساعتی، دوره‌ای)
    window.GFCB_AdminCal = { initDaily: initDaily };

    $(document).on(
        'click',
        '.gfcb-hourly-bulk-disable-btn',
        function(e){
            e.preventDefault();

            var $button = $(this);
            var $box = $button.closest(
                '.gfcb-hourly-bulk-disable'
            );

            $box.prop(
                'open',
                true
            );

            var $main = $button.closest(
                '.gfcb-admin-main'
            );

            var $calendar = $main.find(
                '.gfcb-admin-calendar'
            ).first();

            var instance = $calendar.data(
                'gfcb-daily-instance'
            );

            var $message = $box.find(
                '.gfcb-hourly-bulk-message'
            );

            if (!instance) {
                $message
                    .removeClass('is-success')
                    .addClass('is-error')
                    .text('تقویم مدیریت هنوز آماده نشده است.');

                return;
            }

            var days = String(
                $box.find('.gfcb-hourly-bulk-days').val()
                || ''
            ).trim();

            var startTime = String(
                $box.find('.gfcb-hourly-bulk-start').val()
                || ''
            );

            var endTime = String(
                $box.find('.gfcb-hourly-bulk-end').val()
                || ''
            );

            if (!days) {
                $message
                    .removeClass('is-success')
                    .addClass('is-error')
                    .text('روزهای ماه را وارد کنید.');

                return;
            }

            if (
                !startTime
                || !endTime
                || endTime <= startTime
            ) {
                $message
                    .removeClass('is-success')
                    .addClass('is-error')
                    .text('بازه زمانی معتبر انتخاب کنید.');

                return;
            }

            $button
                .prop('disabled', true)
                .text('در حال ذخیره…');

            $message
                .removeClass('is-success is-error')
                .text('');

            $.post(
                AJAX,
                {
                    action: 'gfcb_admin_bulk_disable_slots',
                    nonce: NONCE,
                    cal: instance.cal,
                    jy: instance.jy,
                    jm: instance.jm,
                    days: days,
                    start_time: startTime,
                    end_time: endTime
                }
            )
            .done(function(response){
                if (
                    response
                    && response.success
                ) {
                    $message
                        .removeClass('is-error')
                        .addClass('is-success')
                        .text(
                            response.data.message
                            || 'ساعات انتخاب‌شده غیرفعال شدند.'
                        );

                    instance.load();

                    return;
                }

                $message
                    .removeClass('is-success')
                    .addClass('is-error')
                    .text(
                        response
                        && response.data
                        && response.data.message
                            ? response.data.message
                            : 'ذخیره ساعات ناموفق بود.'
                    );
            })
            .fail(function(){
                $message
                    .removeClass('is-success')
                    .addClass('is-error')
                    .text('خطا در ارتباط با سرور.');
            })
            .always(function(){
                $button
                    .prop('disabled', false)
                    .text('اعمال غیرفعال‌سازی');
            });
        }
    );

})(jQuery);