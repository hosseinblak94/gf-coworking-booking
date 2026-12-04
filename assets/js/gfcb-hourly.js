 /* GFCB Front v5.2 — ویجت ساعتی. */ 
(function ($) {
    'use strict';
    var GFCB = window.GFCB;
    if (!GFCB){ if(window.console) console.error('GFCB core not loaded'); return; }
    var faNum=GFCB.faNum, enNum=GFCB.enNum, numVal=GFCB.numVal, readQtyFrom=GFCB.readQtyFrom, esc=GFCB.esc, money=GFCB.money, ajaxUrl=GFCB.ajaxUrl, nonce=GFCB.nonce, taxEnabled=GFCB.taxEnabled, taxPercent=GFCB.taxPercent, priceModeIsTiered=GFCB.priceModeIsTiered, normalizeTiers=GFCB.normalizeTiers, renderTierOptions=GFCB.renderTierOptions, tierUsersFromPicker=GFCB.tierUsersFromPicker, selectedTierIndex=GFCB.selectedTierIndex, currentTierLabel=GFCB.currentTierLabel, tierUnitPrice=GFCB.tierUnitPrice, effectiveCardPrice=GFCB.effectiveCardPrice, availabilityForSelection=GFCB.availabilityForSelection, showModeControls=GFCB.showModeControls, updateModePrice=GFCB.updateModePrice, buildProgress=GFCB.buildProgress, discountPercent=GFCB.discountPercent, g2j=GFCB.g2j, jalaliLabel=GFCB.jalaliLabel, slotLabel=GFCB.slotLabel, safeJsonParse=GFCB.safeJsonParse, cacheCommon=GFCB.cacheCommon, renderCustomPrices=GFCB.renderCustomPrices, gotoStepCommon=GFCB.gotoStepCommon, gfcbSteps=GFCB.gfcbSteps, gfcbStepEl=GFCB.gfcbStepEl, gfcbShowStep=GFCB.gfcbShowStep, gfcbStepIsCalendar=GFCB.gfcbStepIsCalendar, gfcbValidateStep=GFCB.gfcbValidateStep, gfcbGoNext=GFCB.gfcbGoNext, gfcbGoPrev=GFCB.gfcbGoPrev, gfcbValidateInfo=GFCB.gfcbValidateInfo, gfcbBindInfoNav=GFCB.gfcbBindInfoNav, setNext=GFCB.setNext, collectCustomFields=GFCB.collectCustomFields, validateCustomFieldsClient=GFCB.validateCustomFieldsClient, buildBookingData=GFCB.buildBookingData, submitReservation=GFCB.submitReservation, unitsCount=GFCB.unitsCount, personsCount=GFCB.personsCount, addonLinePrice=GFCB.addonLinePrice, computeAddonsTotal=GFCB.computeAddonsTotal, collectAddonIds=GFCB.collectAddonIds, collectAddonItems=GFCB.collectAddonItems, renderAddons=GFCB.renderAddons, bindAddons=GFCB.bindAddons, gfcbFieldsPrice=GFCB.gfcbFieldsPrice, gfcbApplyFieldsPrice=GFCB.gfcbApplyFieldsPrice, renderFinancialRows=GFCB.renderFinancialRows, moneyShort=GFCB.moneyShort;
    function HourlyWidget($root){
        this.$r = $root;
        this.cal = Number($root.data('calendar-id'));
        this.jy = Number($root.data('jy'));
        this.jm = Number($root.data('jm'));
        this.jd = Number($root.data('jd'));
        this.mode = String($root.data('selection-mode') || 'scattered');
        this.couponEnabled = String($root.data('coupon-enabled')) === '1';

        this.sel = [];
        this.slotData = {};
        this.slotList = [];
        this.slotMinutes = 60;
        this.discountRules = [];
        this.addons = [];
        this.addonSel = {};
        this.priceMode = 'fixed';
        this.tierInventoryMode = 'shared';
        this.tiers = [];
        this.qty = 1;
        this.users = 1;
        this.step = 1;
        this.token = '';
        this.lastHoldKey = '';
        this.holdTimer = null;
        this.coupon = '';
        this.couponAmount = 0;
        this.serverTotal = null;
        this.serverPreTax = null;
        this.serverTaxAmount = null;

        this.weekStart = null;
        this.prevGdate = null;
        this.nextGdate = null;

        // انتخاب خودکار اولیه باید نزدیک‌ترین روز فعال از امروز به بعد را پیدا کند.
        this._initialAutoDaySelection = true;
        this._initialAutoAdvanceCount = 0;
        this._advanceInitialWeek = false;

        this.cache();
        this.bind();
        this.loadWeek();
    }

    HourlyWidget.prototype.cache = function(){
        cacheCommon(this);

        this.$weekLabel = this.$r.find('.gfcb-week-label');
        this.$dayStrip  = this.$r.find('.gfcb-day-strip');
        this.$hourList  = this.$r.find('.gfcb-hour-list');
        this.$selCount  = this.$r.find('.gfcb-sel-count');
        this.activeDay  = null;
        this.specialColor = '#f59e0b';
        this.specialLabel = 'ویژه';
    };

    HourlyWidget.prototype.hasSelection = function(){
        return this.sel.length > 0;
    };

    HourlyWidget.prototype.bind = function(){
        var self = this;

        this.$r.on('click', '.gfcb-slot-cell', function(e){
            e.preventDefault();

            var $cell = $(this);

            if (
                $cell.hasClass('off') ||
                $cell.hasClass('past') ||
                $cell.hasClass('sold') ||
                $cell.hasClass('offday')
            ) {
                return;
            }

            var g = $cell.attr('data-g') || $cell.data('g');
            var s = $cell.attr('data-s') || $cell.data('s');

            if (!g || !s) return;

            self.toggleSlot(g, s);
        });

        this.$r.on('click', '.gfcb-day-chip:not(.off)', function(e){
            e.preventDefault();
            var g = $(this).attr('data-g');
            if (g){ self.setActiveDay(g); }
        });

        this.$r.find('.gfcb-prev-week').on('click', function(e){
            e.preventDefault();
            if (self.prevGdate) self.loadWeekByGdate(self.prevGdate);
        });

        this.$r.find('.gfcb-next-week').on('click', function(e){
            e.preventDefault();
            if (self.nextGdate) self.loadWeekByGdate(self.nextGdate);
        });

        // سواپ لمسی موبایل فقط روی بخش ساعت‌ها:
        // هفته را عوض نمی‌کند؛ فقط روز فعال را در همین هفته جابه‌جا می‌کند.
        (function(){
            var box = self.$r.find('.gfcb-hour-list')[0];
            if (!box) return;

            var startX = 0, startY = 0, tracking = false;

            function validDays(){
                return (self.gridData || []).filter(function(d){
                    return d && d.gdate && !d.offday;
                }).map(function(d){
                    return d.gdate;
                });
            }

            function moveDay(dir){
                var days = validDays();
                if (!days.length) { return; }

                var idx = days.indexOf(self.activeDay);
                if (idx < 0) { idx = dir > 0 ? -1 : days.length; }

                var next = idx + dir;

                // داخل همین هفته: روزهای تعطیل قبلاً از validDays حذف شده‌اند، پس مستقیم برو.
                if (next >= 0 && next < days.length){
                    self.setActiveDay(days[next]);
                    return;
                }

                // بیرون از هفته: اگر روز بعد/قبل در هفته‌ی مجاور است، هفته را بارگذاری کن
                // و بعد از بارگذاری، اولین/آخرین روز غیرتعطیل آن هفته انتخاب شود.
                if (dir > 0 && self.nextGdate){
                    self._preferredDayAfterLoad = 'first';
                    self.activeDay = null;
                    self.loadWeekByGdate(self.nextGdate);
                } else if (dir < 0 && self.prevGdate){
                    self._preferredDayAfterLoad = 'last';
                    self.activeDay = null;
                    self.loadWeekByGdate(self.prevGdate);
                }
            }

            box.addEventListener('touchstart', function(ev){
                if (!ev.touches || ev.touches.length !== 1){ tracking = false; return; }

                // اگر لمس از روی خود نوار روزها یا دکمه‌های ناوبری بود، سواپ را نگیریم.
                if (ev.target && ev.target.closest && ev.target.closest('.gfcb-day-strip, .gfcb-week-nav, .gfcb-prev-week, .gfcb-next-week')) {
                    tracking = false;
                    return;
                }

                startX = ev.touches[0].clientX;
                startY = ev.touches[0].clientY;
                tracking = true;
            }, { passive: true });

            box.addEventListener('touchend', function(ev){
                if (!tracking || !ev.changedTouches || !ev.changedTouches.length) return;
                tracking = false;

                var dx = ev.changedTouches[0].clientX - startX;
                var dy = ev.changedTouches[0].clientY - startY;

                if (Math.abs(dx) < 45 || Math.abs(dx) < Math.abs(dy)) return;

                box.classList.add(dx < 0 ? 'gfcb-swipe-out-left' : 'gfcb-swipe-out-right');

                setTimeout(function(){
                    // مطابق منطق قبلی: کشیدن به چپ = روز قبلی، کشیدن به راست = روز بعدی
                    if (dx < 0){ moveDay(-1); }
                    else       { moveDay(1); }

                    box.classList.remove('gfcb-swipe-out-left', 'gfcb-swipe-out-right');
                    box.classList.add('gfcb-swipe-in');
                    setTimeout(function(){ box.classList.remove('gfcb-swipe-in'); }, 220);
                }, 120);
            }, { passive: true });
        })();


        this.$r.find('.gfcb-clearall').on('click', function(e){
            e.preventDefault();
            self.sel = [];
            self.resetCoupon(true);
            self.paintSel();
            self.calc();
        });

        this.$r.find('.gfcb-plus').on('click', function(e){
            e.preventDefault();

            self.qty = self.readQty() + 1;
            self.$qty.text(faNum(self.qty));
            self.users = self.qty;
            self.lastHoldKey = '';
            self.resetCoupon();
            self.calc();
        });

        this.$r.find('.gfcb-minus').on('click', function(e){
            e.preventDefault();

            self.qty = Math.max(1, self.readQty() - 1);
            self.$qty.text(faNum(self.qty));
            self.users = self.qty;
            self.lastHoldKey = '';
            self.resetCoupon();
            self.calc();
        });

        this.$tierPicker.on('change', function(){
            self.users = tierUsersFromPicker(self.$tierPicker, self.users);
            self.qty = 1;
            self.lastHoldKey = '';
            updateModePrice(self);
            self.refreshAvail();
            self.resetCoupon();
            self.calc();
        });

        this.$nextStep.on('click', function(e){
            e.preventDefault();

            self.calc();

            var payload = self.getPayload();

            if (GFCB.canContinueBooking(self, payload.total)){
                gotoStepCommon(self, 2, function(){
                    self.syncSummary();
                });
            }
        });

        this.$backStep.on('click', function(e){
            e.preventDefault();
            gotoStepCommon(self, 1);
        });

        this.$payBtn.on('click', function(e){
            e.preventDefault();
            submitReservation(
                self,
                'ابتدا حداقل یک ساعت انتخاب کنید.'
            );
        });

        if (this.couponEnabled){
            this.$couponApply.on('click', function(e){
                e.preventDefault();
                self.applyCoupon();
            });

            this.$couponInput.on('keypress', function(e){
                if (e.which === 13){
                    e.preventDefault();
                    self.applyCoupon();
                }
            });

            this.$couponClear.on('click', function(e){
                e.preventDefault();
                self.clearCoupon(true);
            });
        }
    };

    HourlyWidget.prototype.readQty = function(){
        return readQtyFrom(this.$qty, this.qty);
    };

    HourlyWidget.prototype.slotIndex = function(){
        var order = {};
        var idx = 0;
        var self = this;

        this.slotList.forEach(function(sl){
            var key = self.activeDay + ' ' + sl.start;
            var d = self.slotData[key];

            // فقط ساعت‌های قابل انتخاب در پیوستگی حساب شوند.
            if (d && d.active && !d.soldout && !d.is_past && !d.offday){
                order[sl.start] = idx++;
            }
        });

        return order;
    };

    HourlyWidget.prototype.findSel = function(g, s){
        for (var i = 0; i < this.sel.length; i++){
            if (this.sel[i].g === g && this.sel[i].s === s) {
                return i;
            }
        }

        return -1;
    };

    HourlyWidget.prototype.toggleSlot = function(g, s){
        var idx = this.findSel(g, s);

        if (idx >= 0){
            if (this.mode === 'contiguous' && !this.isEdgeOfChain(g, s)){
                this.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته فقط می‌توانید ساعت ابتدا یا انتهای بازه را حذف کنید.');
                return;
            }

            this.sel.splice(idx, 1);
        } else {
            if (this.mode === 'contiguous' && !this.canAddContiguous(g, s)){
                this.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته باید ساعت‌های پشت‌سرهم از یک روز را انتخاب کنید.');
                return;
            }

            this.sel.push({
                g: g,
                s: s
            });
        }

        this.resetCoupon();
        this.paintSel();
        this.calc();
    };

    HourlyWidget.prototype.canAddContiguous = function(g, s){
        if (!this.sel.length) return true;

        var day = this.sel[0].g;
        if (g !== day) return false;

        var order = this.slotIndex();

        if (!(s in order)) return true;

        var indices = this.sel.map(function(it){
            return order[it.s];
        }).filter(function(x){
            return x != null;
        });

        indices.push(order[s]);
        indices.sort(function(a, b){
            return a - b;
        });

        for (var i = 1; i < indices.length; i++){
            if (indices[i] !== indices[i - 1] + 1) {
                return false;
            }
        }

        return true;
    };

    HourlyWidget.prototype.isEdgeOfChain = function(g, s){
        var order = this.slotIndex();

        var indices = this.sel.map(function(it){
            return order[it.s];
        }).filter(function(x){
            return x != null;
        });

        if (!indices.length) return true;

        indices.sort(function(a, b){
            return a - b;
        });

        var me = order[s];

        return me === indices[0] || me === indices[indices.length - 1];
    };

    HourlyWidget.prototype.loadWeek = function(){
        this._loadWeekRequest({
            jy: this.jy,
            jm: this.jm,
            jd: this.jd
        });
    };

    HourlyWidget.prototype.loadWeekByGdate = function(gdate){
        var p = String(gdate || '').split('-');

        if (p.length !== 3) return;

        var j = g2j(parseInt(p[0], 10), parseInt(p[1], 10), parseInt(p[2], 10));

        this._loadWeekRequest({
            jy: j[0],
            jm: j[1],
            jd: j[2]
        });
    };

    HourlyWidget.prototype._loadWeekRequest = function(dateObj){
        var self = this;
        var requestId = this._loadVersion = (this._loadVersion || 0) + 1;
        this.baseQuoteCalendarLoading = true;
        GFCB.resolveBaseQuote(this, false);

        this.$hourList.html('<div class="gfcb-slot-loading">در حال بارگذاری…</div>');

        $.post(ajaxUrl(), {
            action: 'gfcb_get_week',
            nonce: nonce(),
            calendar_id: this.cal,
            jy: dateObj.jy,
            jm: dateObj.jm,
            jd: dateObj.jd
        }).done(function(res){
            if (requestId !== self._loadVersion) return;

            if (!res || !res.success){
                self.$hourList.html('<div class="gfcb-slot-loading">خطا در بارگذاری</div>');
                return;
            }

            var d = res.data || {};

            if (
                self.coupon
                || self.couponQuotePending
                || self.serverPricing
            ) {
                self.resetCoupon();
            }

            self.priceMode = d.price_mode || 'fixed';
            self.tierInventoryMode = d.tier_inventory_mode || 'shared';
            self.tiers = normalizeTiers(d.tiers || []);

            self.discountRules = Array.isArray(d.discount_rules)
                ? d.discount_rules
                : [];

            self.showInv = (
                typeof d.show_inventory === 'undefined'
            )
                ? true
                : !!d.show_inventory;

            self.slotList = Array.isArray(d.slots)
                ? d.slots
                : [];

            self.slotMinutes = Number(d.slot_minutes) === 30
                ? 30
                : 60;

            self.timeDisplay = d.time_display === 'range'
                ? 'range'
                : 'start';

            self.showPrices = d.show_prices !== false;

            self.addons = Array.isArray(d.addons)
                ? d.addons
                : [];

            renderAddons(self);
            bindAddons(self);

            self.$r.find(
                '.gfcb-default-price, .gfcb-custom-prices'
            ).removeClass('gfcb-hidden');

            self.mode = d.selection_mode || self.mode;

            self.weekStart = d.week ? d.week.start_gdate : null;
            self.prevGdate = d.week ? d.week.prev_gdate : null;
            self.nextGdate = d.week ? d.week.next_gdate : null;
            self.specialColor = d.special_color || '#f59e0b';
            self.specialLabel = d.special_label || 'ویژه';

            if (self.$dp.length) self.$dp.text(d.slot_label || '—');
            if (self.$weekLabel.length) self.$weekLabel.text(faNum((d.week && d.week.label) ? d.week.label : ''));

            if (priceModeIsTiered(self.priceMode)){
                renderTierOptions(self.$tierPicker, self.tiers);
                self.qty = 1;
                self.users = tierUsersFromPicker(self.$tierPicker, self.tiers.length ? self.tiers[0].min : 1);
            } else {
                self.qty = self.readQty();
                self.users = self.qty;
            }

            showModeControls(self.$r, self.priceMode);
            updateModePrice(self);
            self.renderDiscountHint();
            self.renderGrid(d);
            self.baseQuoteCalendarLoading = false;

            if (self._advanceInitialWeek && self.nextGdate){
                self._advanceInitialWeek = false;
                self._initialAutoAdvanceCount++;
                self.activeDay = null;
                self.loadWeekByGdate(self.nextGdate);
                return;
            }

            self.calc();
        }).fail(function(){
            if (requestId !== self._loadVersion) return;

            self.$hourList.html('<div class="gfcb-slot-loading">خطا در ارتباط با سرور</div>');
        });
    };

    HourlyWidget.prototype.renderGrid = function(data){
        var self = this;
        var grid = data.grid || [];
        var slots = data.slots || [];

        this.slotData = this.slotData || {};
        this.gridData = grid;

        if (!grid.length || !slots.length){
            this.$dayStrip.empty();
            this.$hourList.html('<div class="gfcb-slot-loading">اسلاتی برای نمایش نیست.</div>');
            return;
        }

        // تاریخ مرجع باید با منطقه زمانی وردپرس یکی باشد، نه ساعت دستگاه بازدیدکننده.
        var serverToday = String(data.today_gdate || '');
        var today = new Date();
        var todayStr = /^\d{4}-\d{2}-\d{2}$/.test(serverToday)
            ? serverToday
            : today.getFullYear() + '-' +
                String(today.getMonth() + 1).padStart(2, '0') + '-' +
                String(today.getDate()).padStart(2, '0');

        var isSelectableDay = function(day){
            return !!day && !day.offday && day.active !== false;
        };

        var weekNames = ['شنبه','یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه'];

        // پرکردن slotData برای همه‌ی روزها (تا انتخاب چندروزه حفظ شود)
        grid.forEach(function(day){
            (day.cells || []).forEach(function(cell){
                var key = day.gdate + ' ' + cell.start;
                self.slotData[key] = {
                    price: numVal(cell.price),
                    timeDiscountPercent: numVal(cell.time_discount_percent),
                    available: numVal(cell.available),
                    active: !!cell.active,
                    disabled: !!cell.disabled,
                    soldout: !!cell.soldout,
                    is_past: !!cell.is_past,
                    offday: !!cell.offday,
                    hasCustomPrice: !!cell.has_custom_price,
                    label: cell.label,
                    customTiers: Array.isArray(cell.custom_tiers) ? cell.custom_tiers : [],
                    tierAvailability: cell.tier_availability || {}
                };
            });
        });

        // ساخت نوار انتخاب روز
        var stripHtml = '';

        grid.forEach(function(day){
            var cls = 'gfcb-day-chip';
            if (day.gdate === todayStr) cls += ' is-today';
            if (day.offday) cls += ' off';

            var badge = '';
            if (day.holiday){
                var hT = day.special_text ? day.special_text : 'تعطیل رسمی';
                badge = '<span class="dc-badge official" title="' + esc(hT) + '">' + esc(hT) + '</span>';
            } else if (day.offday){
                badge = '<span class="dc-badge off">تعطیل</span>';
            } else if (day.active === false){
                var dT = day.special_text ? day.special_text : 'غیرفعال';
                var dc = day.custom_color ? ' style="background:' + esc(day.custom_color) + ' !important;color:#fff !important;"' : '';
                badge = '<span class="dc-badge dis"' + dc + '>' + esc(dT) + '</span>';
            } else if (day.special_text || day.is_special){
                var sT = day.special_text ? day.special_text : 'ویژه';
                var c = day.custom_color ? ' style="background:' + esc(day.custom_color) + ' !important;color:#fff !important;"' : '';
                badge = '<span class="dc-badge sp"' + c + '>' + esc(sT) + '</span>';
            }

            stripHtml += '<button type="button" class="' + cls + '" data-g="' + esc(day.gdate) + '">' +
                badge +
                '<span class="dc-week">' + esc(weekNames[day.col] || '') + '</span>' +
                '<span class="dc-num">' + faNum(day.jd) + '</span>' +
                '<span class="dc-month">' + esc(day.jname || '') + '</span>' +
            '</button>';
        });

        this.$dayStrip.html(stripHtml);

        // تعیین روز فعال: در بارگذاری اولیه فقط امروز یا نزدیک‌ترین روز فعالِ بعد از امروز مجاز است.
        var validDays = grid.map(function(d){ return d.gdate; });
        var usableDays = grid.filter(isSelectableDay);

        this._advanceInitialWeek = false;

        if (!this.activeDay || validDays.indexOf(this.activeDay) < 0){
            if (this._initialAutoDaySelection){
                var upcomingDay = usableDays.filter(function(d){
                    return d.gdate >= todayStr;
                })[0];

                if (upcomingDay){
                    this.activeDay = upcomingDay.gdate;
                    this._initialAutoDaySelection = false;
                } else if (
                    this.nextGdate
                    && this._initialAutoAdvanceCount < 13
                ){
                    // روزهای قابل انتخاب این هفته همگی در گذشته‌اند یا غیرفعال‌اند؛ هفته بعد را بررسی کن.
                    this._advanceInitialWeek = true;
                    return;
                } else {
                    var fallbackDay = usableDays[0] || grid[0];
                    this.activeDay = fallbackDay ? fallbackDay.gdate : null;
                    this._initialAutoDaySelection = false;
                }
            } else if (this._preferredDayAfterLoad === 'first'){
                this.activeDay = usableDays.length ? usableDays[0].gdate : grid[0].gdate;
                this._preferredDayAfterLoad = null;
            } else if (this._preferredDayAfterLoad === 'last'){
                this.activeDay = usableDays.length ? usableDays[usableDays.length - 1].gdate : grid[grid.length - 1].gdate;
                this._preferredDayAfterLoad = null;
            } else {
                var todayCell = grid.filter(function(d){
                    return d.gdate === todayStr && isSelectableDay(d);
                })[0];

                if (todayCell){
                    this.activeDay = todayCell.gdate;
                } else {
                    var firstOk = usableDays[0];
                    this.activeDay = firstOk ? firstOk.gdate : grid[0].gdate;
                }
            }
        }

        this.renderActiveDay();
    };

    HourlyWidget.prototype.setActiveDay = function(g){
        this.activeDay = g;
        this.renderActiveDay();
    };

    HourlyWidget.prototype.renderActiveDay = function(){
        var self = this;
        var grid = this.gridData || [];

        this.$dayStrip.find('.gfcb-day-chip').removeClass('active');
        var $activeChip = this.$dayStrip.find('.gfcb-day-chip[data-g="' + this.activeDay + '"]').addClass('active');

        // اسکرول دقیق روز فعال داخل خود نوار روزها؛ مستقل از رفتار RTL مرورگرها.
        (function($strip, $chip){
            if (!$strip || !$strip.length || !$chip || !$chip.length) { return; }

            var strip = $strip.get(0);
            var chip  = $chip.get(0);
            if (!strip || !chip || !strip.getBoundingClientRect || !chip.getBoundingClientRect) { return; }

            function centerActive(){
                var sr = strip.getBoundingClientRect();
                var cr = chip.getBoundingClientRect();

                // اگر کانتینر هنوز hidden است، عرض صفر می‌شود؛ بعداً دوباره تلاش می‌کنیم.
                if (!sr.width || !cr.width) { return false; }

                var delta = (cr.left + cr.width / 2) - (sr.left + sr.width / 2);
                if (Math.abs(delta) < 8) { return true; }

                try {
                    strip.scrollBy({ left: delta, behavior: 'smooth' });
                } catch(e) {
                    strip.scrollLeft += delta;
                }
                return true;
            }

            setTimeout(function(){
                if (!centerActive()){
                    setTimeout(centerActive, 220);
                }
            }, 120);
        })(this.$dayStrip, $activeChip);

        var day = null;
        for (var i = 0; i < grid.length; i++){
            if (grid[i].gdate === this.activeDay){ day = grid[i]; break; }
        }

        if (!day || !day.cells || !day.cells.length){
            this.$hourList.html('<div class="gfcb-slot-loading">ساعتی برای این روز نیست.</div>');
            return;
        }

        var tiered = priceModeIsTiered(self.priceMode);
        var listHtml = '';

        day.cells.forEach(function(cell){
            var key = day.gdate + ' ' + cell.start;

            var cls = 'gfcb-hour-row gfcb-slot-cell';
            if (cell.offday) cls += ' offday';
            else if (cell.soldout) cls += ' sold';
            else if (cell.is_past) cls += ' past';
            else if (!cell.active) cls += ' off';
            else cls += ' free';

            var availHtml = '';
            if (self.showInv && cell.active && !cell.is_past && !cell.offday && !cell.soldout){
                var sAvail = availabilityForSelection(self.slotData[key], tiered, self.tierInventoryMode, self.$tierPicker);
                availHtml = '<span class="gfcb-hour-avail"><span class="gfcb-slot-avail" data-key="' + esc(key) + '">' + faNum(sAvail) + '</span></span>';
            }

            var priceHtml = '';
            var slotItem = self.slotData[key];

            if (cell.disabled) {
                priceHtml = '<span class="gfcb-hour-status is-disabled">'
                    + 'غیرفعال'
                    + '</span>';

            } else {
                var effH = effectiveCardPrice(
                    slotItem,
                    tiered,
                    self.tiers,
                    self.users,
                    numVal(cell.price),
                    selectedTierIndex(self.$tierPicker)
                );

                if (
                    self.showPrices !== false
                    && effH
                    && effH.text
                ){
                    var pcls = 'gfcb-hour-price'
                        + (
                            effH.custom
                                ? ' is-special'
                                : ''
                        );

                    var badge = '';

                    if (effH.custom){
                        var specialStyle = self.specialColor
                            ? ' style="background:'
                                + esc(self.specialColor)
                                + ' !important;color:#fff !important;"'
                            : '';

                        badge = '<span class="gfcb-hour-sp"'
                            + specialStyle
                            + '>'
                            + esc(self.specialLabel || 'ویژه')
                            + '</span>';
                    }

                    var shortPrice = (
                        moneyShort
                        && typeof effH.num !== 'undefined'
                    )
                        ? moneyShort(effH.num)
                        : effH.text;

                    priceHtml = '<span class="'
                        + pcls
                        + '" data-key="'
                        + esc(key)
                        + '">'
                        + badge
                        + '<span class="gfcb-hour-price-val">'
                        + esc(shortPrice)
                        + '</span></span>';
                }
            }

            var timeHtml;

            if (self.timeDisplay === 'range' && cell.end){
                var startTime = String(cell.start || '').slice(0, 5);
                var endTime = String(cell.end || '').slice(0, 5);

                var timeDescription = 'از ساعت '
                    + faNum(startTime)
                    + ' تا ساعت '
                    + faNum(endTime);

                timeHtml = '<span class="gfcb-hour-time gfcb-hour-time-range"'
                    + ' dir="rtl"'
                    + ' aria-label="' + esc(timeDescription) + '">'
                    + '<span class="gfcb-time-endpoint">'
                    + '<strong>' + esc(faNum(startTime)) + '</strong>'
                    + '<small>از</small>'
                    + '</span>'
                    + '<span class="gfcb-time-arrow" aria-hidden="true">&larr;</span>'
                    + '<span class="gfcb-time-endpoint">'
                    + '<strong>' + esc(faNum(endTime)) + '</strong>'
                    + '<small>تا</small>'
                    + '</span>'
                    + '</span>';
            } else {
                timeHtml = '<span class="gfcb-hour-time">'
                    + esc(faNum(cell.label))
                    + '</span>';
            }

            listHtml += '<div class="' + cls + '" data-g="' + esc(day.gdate) + '" data-s="' + esc(cell.start) + '">' +
                timeHtml +
                '<span class="gfcb-hour-meta">' + availHtml + priceHtml + '</span>' +
            '</div>';
        });

        this.$hourList.html(listHtml);
        this.paintSel();
    };

    HourlyWidget.prototype.paintSel = function(){
        var self = this;
        var order = this.slotIndex(); // اندیس فشرده‌ی اسلات‌های قابل انتخاب روز فعال (کلید = start)

        this.$hourList.find('.gfcb-slot-cell').removeClass('sel edge-top edge-bottom mid single');

        // فقط انتخاب‌های روز فعال روی گرید فعلی رنگ می‌شوند (گرید ادمین/فرانت تک‌روزه است).
        var idxSet = {};
        this.sel.forEach(function(it){
            if (it.g === self.activeDay){
                var ix = order[it.s];
                if (typeof ix !== 'undefined' && ix !== null){ idxSet[ix] = true; }
            }
        });

        this.sel.forEach(function(it){
            // سلول درست را مستقیماً با g و s پیدا می‌کنیم تا با وجود اسلات‌های غیرفعال جابه‌جا نشود.
            var $c = self.$hourList.find('.gfcb-slot-cell[data-g="' + it.g + '"][data-s="' + it.s + '"]');
            if (!$c.length) return;

            $c.addClass('sel');

            var ix = order[it.s];
            if (typeof ix === 'undefined' || ix === null){
                $c.addClass('single');
                return;
            }

            var isTop = !idxSet[ix - 1];
            var isBottom = !idxSet[ix + 1];

            if (isTop && isBottom) $c.addClass('single');
            else if (isTop) $c.addClass('edge-top');
            else if (isBottom) $c.addClass('edge-bottom');
            else $c.addClass('mid');
        });
    };

    HourlyWidget.prototype.renderDiscountHint = function(){
        if (!this.$hint.length) return;

        var rules = this.discountRules;

        if (!rules || !rules.length){
            this.$hint.addClass('gfcb-hidden');
            return;
        }

        var sorted = rules.slice().sort(function(a,b){
            return Number(a.min_days || 0) - Number(b.min_days || 0);
        });

        var html = '<span class="gfcb-dh-title">🎁 تخفیف رزرو چند ساعته:</span>';

        sorted.forEach(function(r){
            if (r && r.min_days && r.percent){
                html += '<span class="gfcb-dh-item">با ' + faNum(r.min_days) + ' ساعت، ' + faNum(r.percent) + '٪ تخفیف</span>';
            }
        });

        this.$hint.html(html).removeClass('gfcb-hidden');
    };

    HourlyWidget.prototype.selectedMinutes = function(){
        var step = Number(this.slotMinutes) === 30
            ? 30
            : 60;

        return this.sel.length * step;
    };

    HourlyWidget.prototype.durationLabel = function(minutes){
        minutes = Math.max(
            0,
            Math.round(Number(minutes) || 0)
        );

        var hours = Math.floor(minutes / 60);
        var remainder = minutes % 60;
        var parts = [];

        if (hours > 0){
            parts.push(faNum(hours) + ' ساعت');
        }

        if (remainder > 0){
            parts.push(faNum(remainder) + ' دقیقه');
        }

        return parts.length
            ? parts.join(' و ')
            : '۰ دقیقه';
    };

    HourlyWidget.prototype.renderSelectionTotals = function(
        subtotal,
        amount,
        percent,
        valid
    ){
        if (!this.$selCount || !this.$selCount.length){
            return;
        }

        var $wrap = this.$selCount.closest(
            '.gfcb-sel-summary'
        );

        if (!this.sel.length){
            this.$selCount.empty();
            $wrap.hide();
            return;
        }

        var amountText = valid
            ? money(amount)
            : 'نیاز به بررسی ظرفیت';

        var discountHtml = '';

        if (valid && percent > 0){
            discountHtml = '<small class="gfcb-selection-discount">'
                + '<del>' + esc(money(subtotal)) + '</del>'
                + '<span>'
                + esc(faNum(percent))
                + '٪ تخفیف حجمی'
                + '</span>'
                + '</small>';
        }

        var note = valid
            ? 'مبلغ ساعت‌ها پیش از کد تخفیف، مالیات و افزودنی‌هاست.'
            : 'برای ادامه، موجودی ساعت‌های انتخاب‌شده را بررسی کنید.';

        this.$selCount.html(
            '<div class="gfcb-selection-stat">'
            + '<span class="gfcb-selection-label">مدت انتخاب‌شده</span>'
            + '<strong class="gfcb-selection-duration">'
            + esc(this.durationLabel(this.selectedMinutes()))
            + '</strong>'
            + '</div>'
            + '<div class="gfcb-selection-stat gfcb-selection-stat-price">'
            + '<span class="gfcb-selection-label">مبلغ ساعت‌ها</span>'
            + '<strong class="gfcb-selection-amount">'
            + esc(amountText)
            + '</strong>'
            + discountHtml
            + '</div>'
            + '<div class="gfcb-selection-note">'
            + esc(note)
            + '</div>'
        );

        $wrap.show();
    };

    HourlyWidget.prototype.renderProgress = function(minutes){
        var $box = this.$r.find(
            '.gfcb-progress'
        ).first();

        var rules = (this.discountRules || [])
            .filter(function(rule){
                return rule
                    && Number(rule.min_days) > 0
                    && Number(rule.percent) > 0;
            })
            .sort(function(a, b){
                return Number(a.min_days)
                    - Number(b.min_days);
            });

        $box.removeClass(
            'tier-0 tier-1 tier-2 tier-3 tier-max'
        );

        if (!rules.length || minutes <= 0){
            $box.hide();
            return;
        }

        var next = null;
        var nextIndex = -1;

        for (var i = 0; i < rules.length; i++){
            var thresholdMinutes = Number(
                rules[i].min_days
            ) * 60;

            if (minutes < thresholdMinutes){
                next = rules[i];
                nextIndex = i;
                break;
            }
        }

        var maximumMinutes = Number(
            rules[rules.length - 1].min_days
        ) * 60;

        var fill = Math.min(
            100,
            Math.max(
                0,
                Math.round(
                    minutes / maximumMinutes * 100
                )
            )
        );

        var text;
        var tierClass;

        if (next){
            var remainingMinutes = Math.max(
                0,
                Math.round(
                    Number(next.min_days) * 60 - minutes
                )
            );

            text = 'فقط '
                + this.durationLabel(remainingMinutes)
                + ' دیگر تا '
                + faNum(next.percent)
                + '٪ تخفیف حجمی';

            tierClass = 'tier-' + Math.min(
                3,
                nextIndex
            );
        } else {
            text = 'بیشترین تخفیف حجمی فعال است.';
            tierClass = 'tier-max';
        }

        $box.addClass(tierClass).html(
            '<div class="gfcb-progress-text">'
            + esc(text)
            + '</div>'
            + '<div class="gfcb-progress-bar">'
            + '<div class="gfcb-progress-fill" style="width:'
            + fill
            + '%"></div>'
            + '</div>'
        ).show();
    };

    HourlyWidget.prototype.resetCoupon = GFCB.sharedResetCoupon;
    HourlyWidget.prototype.clearCoupon = GFCB.sharedClearCoupon;

    HourlyWidget.prototype.calc = function(){
        var tiered = priceModeIsTiered(this.priceMode);

        if (tiered){
            this.qty = 1;
            this.users = tierUsersFromPicker(this.$tierPicker, this.users);
        } else {
            this.qty = this.readQty();
            this.users = this.qty;
        }

        if (
            this.coupon
            && this.serverPricing
            && this.serverPricingKey
                !== GFCB.pricingSelectionKey(this)
        ) {
            this.resetCoupon();
        }

        this.$qty.text(faNum(this.qty));

        var addonsTotal = computeAddonsTotal(this);

        if (!this.sel.length){
            GFCB.resolveBaseQuote(this, false);
            this.$summary.hide();

            if (this.$couponWrap.length){
                this.$couponWrap.hide();
            }

            this.$msg.removeClass('ok err').text('');
            this.renderProgress(0);
            renderCustomPrices(this, []);
            this.renderSelectionTotals(0, 0, 0, true);

            this.setValue(0, {
                subtotal: 0,
                discount_percent: 0,
                discount_amount: 0,
                coupon_amount: 0,
                addons_total: 0,
                tax_amount: 0
            });

            setNext(this.$nextStep, false);
            return;
        }

        var self = this;
        var need = tiered ? 1 : this.qty;
        var subtotal = 0;
        var insufficient = [];
        var customDays = [];

        this.sel.forEach(function(it){
            var d = self.slotData[it.g + ' ' + it.s];

            if (
                !d
                || !d.active
                || d.disabled
                || d.soldout
                || d.is_past
                || d.offday
            ){
                insufficient.push(it);
                return;
            }

            var available = availabilityForSelection(d, tiered, self.tierInventoryMode, self.$tierPicker);

            if (available < need){
                insufficient.push(it);
            }

            if (tiered){
                var tierIndex = selectedTierIndex(
                    self.$tierPicker
                );

                var tierPrices = Array.isArray(d.customTiers)
                    ? d.customTiers
                    : [];

                var selectedPrice = tierPrices.filter(function(tier){
                    return Number(tier.index)
                        === Number(tierIndex);
                })[0];

                if (
                    !selectedPrice
                    || selectedPrice.valid !== true
                ){
                    insufficient.push(it);
                    return;
                }

                var htp = tierUnitPrice(
                    self.tiers,
                    tierPrices,
                    self.users,
                    0,
                    tierIndex
                );

                subtotal += htp;

                if (selectedPrice.custom){
                    customDays.push({
                        label: slotLabel(it.g, it.s),
                        price: htp
                    });
                }
            } else {
                subtotal += numVal(d.price) * self.qty;

                if (d.hasCustomPrice){
                    customDays.push({
                        label: slotLabel(it.g, it.s),
                        price: numVal(d.price) * self.qty
                    });
                }
            }
        });

        renderCustomPrices(this, customDays);

        var selectedMinutes = this.selectedMinutes();
        var completedHours = Math.floor(selectedMinutes / 60);
        var pct = discountPercent(completedHours, this.discountRules);
        var discAmt = Math.round(subtotal * pct / 100);
        var afterMulti = Math.max(0, subtotal - discAmt);

        this.renderProgress(selectedMinutes);

        this.renderSelectionTotals(
            subtotal,
            afterMulti,
            pct,
            insufficient.length === 0
        );

        if (insufficient.length){
            GFCB.resolveBaseQuote(this, false);
            this.$summary.hide();
            if (this.$couponWrap.length) this.$couponWrap.hide();

            this.$msg.removeClass('ok').addClass('err')
                .text('ساعت‌های زیر دیگر قابل رزرو نیستند یا موجودی کافی ندارند: ' + insufficient.map(function(it){
                    return slotLabel(it.g, it.s);
                }).join('، '));

            this.setValue(0, { subtotal: 0, discount_percent: 0, discount_amount: 0, coupon_amount: 0, tax_amount: 0 });
            setNext(this.$nextStep, false);
            return;
        }

        var couponAmt = this.couponAmount || 0;
        var bookingPreTax;

        if (this.coupon && this.serverTotal !== null){
            bookingPreTax = (this.serverPreTax !== null)
                ? this.serverPreTax
                : Math.max(0, afterMulti - couponAmt);
        } else {
            bookingPreTax = Math.max(0, afterMulti - couponAmt);
        }

        var taxable = bookingPreTax + addonsTotal;
        var taxAmt = taxEnabled()
            ? Math.round(taxable * taxPercent() / 100)
            : 0;
        var total = taxable + taxAmt;

        var data = {
            subtotal: subtotal,
            discount_percent: pct,
            discount_amount: discAmt,
            coupon_amount: couponAmt,
            addons_total: addonsTotal,
            tax_amount: taxAmt,
            total: total
        };

        var quoted = GFCB.resolveBaseQuote(this, true);
        if (quoted) {
            data = $.extend({}, quoted);
            total = Number(data.total);
            this.couponAmount = numVal(data.coupon_amount);
            this.serverTotal = total;
            this.serverPreTax = numVal(data.pre_tax_total);
            this.serverTaxAmount = numVal(data.tax_amount);
            if (typeof this.renderSelectionTotals === 'function') {
                this.renderSelectionTotals(
                    numVal(data.subtotal),
                    numVal(data.pre_tax_total) + numVal(data.coupon_amount),
                    numVal(data.discount_percent),
                    true
                );
            }
        }

        this.setValue(total, data);
        this.syncSummary();
        this.$summary.show();

        if (this.$couponWrap.length){
            this.$couponWrap.show();
        }

        var baseMsg = 'انتخاب شما ثبت شد. رزرو نهایی پس از پرداخت موفق و بر اساس اولویت زمان پرداخت قطعی می‌شود.';

        this.$msg
            .removeClass('err')
            .addClass('ok')
            .text(baseMsg);

        setNext(
            this.$nextStep,
            GFCB.canContinueBooking(this, total)
        );
        this.scheduleHold();
    };

    HourlyWidget.prototype.syncSummary = function(){
        var data = this.getPayload();
        var slots = Array.isArray(data.slots) ? data.slots : [];

        this.$previewDays.html(
            slots.slice().sort(function(a,b){
                return (a.gdate + a.slot < b.gdate + b.slot) ? -1 : 1;
            }).map(function(it){
                return '<span class="gfcb-preview-chip">' + slotLabel(it.gdate, it.slot) + '</span>';
            }).join('')
        );

        var step = Number(this.slotMinutes) === 30
            ? 30
            : 60;

        this.$days.text(
            this.durationLabel(
                slots.length * step
            )
        );

        if (priceModeIsTiered(this.priceMode)){
            this.$qtyLbl.text(currentTierLabel(this.tiers, this.users, selectedTierIndex(this.$tierPicker)) || faNum(this.users) + ' نفر');
        } else {
            this.$qtyLbl.text(faNum(data.qty || this.qty) + ' نفر');
        }

        renderFinancialRows(this, data);
    };

    HourlyWidget.prototype.getPayload = function(){
        var data = safeJsonParse(this.$input.val(), {});
        data.total = numVal(data.total);
        data.subtotal = numVal(data.subtotal);
        data.discount_percent = numVal(data.discount_percent);
        data.discount_amount = numVal(data.discount_amount);
        data.time_discount_amount = numVal(data.time_discount_amount);
        data.coupon_amount = numVal(data.coupon_amount);
        data.tax_amount = numVal(data.tax_amount);
        return data;
    };

    HourlyWidget.prototype.refreshAvail = function(){
        var self = this;
        var tiered = priceModeIsTiered(self.priceMode);

        this.$r.find('.gfcb-slot-avail').each(function(){
            var $b = $(this); var key = $b.attr('data-key'); var it = self.slotData[key];
            if (it){ $b.text(faNum(availabilityForSelection(it, tiered, self.tierInventoryMode, self.$tierPicker))); }
        });

        // قیمت هر ساعت هم با پله‌ی انتخاب‌شده به‌روز شود
        if (tiered){
            this.$hourList.find('.gfcb-hour-price[data-key]').each(function(){
                var $p = $(this); var key = $p.attr('data-key'); var it = self.slotData[key];
                if (!it) return;
                var eff = effectiveCardPrice(it, true, self.tiers, self.users, 0, selectedTierIndex(self.$tierPicker));
            if (eff && eff.text){
                var effShort = (moneyShort && typeof eff.num !== 'undefined') ? moneyShort(eff.num) : eff.text;
                $p.find('.gfcb-hour-price-val').text(effShort);
                    $p.toggleClass('is-special', !!eff.custom);
                }
            });
        }
    };

    HourlyWidget.prototype.setValue = function(total, extra){
        extra = extra || {};

        var tiered = priceModeIsTiered(this.priceMode);
        var users = tiered ? tierUsersFromPicker(this.$tierPicker, this.users) : this.qty;

        this.$input.val(JSON.stringify({
            calendar_id: this.cal,
            slots: this.sel.map(function(it){
                return {
                    gdate: it.g,
                    slot: it.s
                };
            }),
            qty: this.qty,
            users: users,
            tier_index: tiered ? selectedTierIndex(this.$tierPicker) : null,
            price_mode: this.priceMode,
            coupon: this.coupon || '',
            subtotal: numVal(extra.subtotal),
            discount_percent: numVal(extra.discount_percent),
            discount_amount: numVal(extra.discount_amount),
            time_discount_amount: numVal(extra.time_discount_amount),
            coupon_amount: numVal(extra.coupon_amount),
            addons_total: numVal(extra.addons_total),
            addon_ids: collectAddonIds(this),
            addon_quantities: GFCB.collectAddonQuantities(this),
            addon_items: Array.isArray(extra.addon_items) ? extra.addon_items : collectAddonItems(this),
            tax_amount: numVal(extra.tax_amount),
            tax_percent: typeof extra.tax_percent !== 'undefined'
                ? numVal(extra.tax_percent)
                : taxPercent(),
            tax_enabled: typeof extra.tax_enabled !== 'undefined'
                ? !!extra.tax_enabled
                : taxEnabled(),
            total: numVal(total)
        })).trigger('change');
    };

    HourlyWidget.prototype.applyCoupon = function(){
        if (this.submitting) return;

        var self = this;
        var code = $.trim(this.$couponInput.val() || '');

        if (!code){
            this.$couponMsg.removeClass('ok').addClass('err').text('کد تخفیف را وارد کنید.');
            return;
        }

        if (!this.sel.length){
            this.$couponMsg.removeClass('ok').addClass('err').text('ابتدا ساعت‌های رزرو را انتخاب کنید.');
            return;
        }

        this.$couponApply.text('...');

        var pricingRequest = buildBookingData(this);
        pricingRequest.coupon = code;

        var pricingKey = JSON.stringify(
            pricingRequest
        );

        var requestId = Number(
            this._couponRequestId || 0
        ) + 1;

        this._couponRequestId = requestId;
        this.$couponApply.prop('disabled', true);

        GFCB.setCouponPending(this, true);

        function isCurrentRequest(){
            if (
                self._couponRequestId
                !== requestId
            ){
                return false;
            }

            if (
                $.trim(
                    self.$couponInput.val() || ''
                ) !== code
            ){
                return false;
            }

            var current = buildBookingData(self);
            current.coupon = code;

            return JSON.stringify(current)
                === pricingKey;
        }

        $.post(
            ajaxUrl(),
            $.extend(
                {},
                pricingRequest,
                {
                    action: 'gfcb_apply_coupon',
                    nonce: nonce(),
                    calendar_id: self.cal
                }
            )
        ).done(function(res){
            if (!isCurrentRequest()){
                if (
                    self._couponRequestId
                    === requestId
                ){
                    self.$couponMsg
                        .removeClass('ok')
                        .addClass('err')
                        .text(
                            'اطلاعات رزرو یا کد تخفیف تغییر کرده است؛ کد را دوباره اعمال کنید.'
                        );
                }

                return;
            }

            if (
                !res
                || !res.success
                || !res.data
                || !res.data.pricing
                || !GFCB.addonQuoteMatches(buildBookingData(self).addon_quantities, res.data.pricing)
            ){
                self.coupon = '';
                self.couponAmount = 0;
                self.serverTotal = null;
                self.serverPreTax = null;
                self.serverTaxAmount = null;

                if (self.$couponApplied.length){
                    self.$couponApplied.removeClass(
                        'show'
                    );
                }

                if (self.$couponAppliedCode.length){
                    self.$couponAppliedCode.text('');
                }

                var errorMessage = (
                    res
                    && res.data
                    && res.data.message
                )
                    ? res.data.message
                    : 'کد تخفیف نامعتبر است.';

                self.$couponMsg
                    .removeClass('ok')
                    .addClass('err')
                    .text(errorMessage);

                self.calc();
                return;
            }

            var p = res.data.pricing;

            self.coupon = p.coupon_code
                || code.toUpperCase();

            self.couponAmount = numVal(
                p.coupon_amount
            );

            self.serverPreTax = (
                typeof p.pre_tax_total
                !== 'undefined'
            )
                ? numVal(p.pre_tax_total)
                : null;

            self.serverTaxAmount = (
                typeof p.tax_amount
                !== 'undefined'
            )
                ? numVal(p.tax_amount)
                : null;

            self.serverTotal = numVal(p.total);
            self.serverPricing = p;
            self.serverPricingKey = GFCB.pricingSelectionKey(self);

            self.$couponMsg
                .removeClass('err')
                .addClass('ok')
                .text(
                    res.data.message
                    || 'کد تخفیف اعمال شد.'
                );

            if (self.$couponApplied.length){
                self.$couponAppliedCode.text(
                    self.coupon
                );

                self.$couponApplied.addClass(
                    'show'
                );
            }

            self.calc();

        }).fail(function(){
            if (!isCurrentRequest()){
                return;
            }

            self.$couponMsg
                .removeClass('ok')
                .addClass('err')
                .text('خطا در ارتباط با سرور.');

        }).always(function(){
            if (
                self._couponRequestId
                !== requestId
            ){
                return;
            }

            GFCB.setCouponPending(self, false);

            self.$couponApply
                .prop('disabled', false)
                .text('اعمال');
        });
    };

    HourlyWidget.prototype.scheduleHold = GFCB.sharedScheduleHold;



    HourlyWidget.prototype.gotoStep = function(n){
        gotoStepCommon(this, n, this.syncSummary.bind(this));
    };

    HourlyWidget.prototype.submitForm = function(){
        submitReservation(
            this,
            'ابتدا حداقل یک ساعت انتخاب کنید.'
        );
    };
    
    
    /* ============================================================
     *  Period widget — weekly / monthly
     * ============================================================ */
    GFCB.widgets.hourly = HourlyWidget;
})(jQuery);