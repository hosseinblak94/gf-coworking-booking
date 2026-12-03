/* GFCB Front v5.2 — ویجت روزانه. */
(function ($) {
    'use strict';
    var GFCB = window.GFCB;
    if (!GFCB){ if(window.console) console.error('GFCB core not loaded'); return; }
    var faNum=GFCB.faNum, enNum=GFCB.enNum, numVal=GFCB.numVal, readQtyFrom=GFCB.readQtyFrom, esc=GFCB.esc, money=GFCB.money, moneyShort=GFCB.moneyShort, ajaxUrl=GFCB.ajaxUrl, nonce=GFCB.nonce, taxEnabled=GFCB.taxEnabled, taxPercent=GFCB.taxPercent, priceModeIsTiered=GFCB.priceModeIsTiered, normalizeTiers=GFCB.normalizeTiers, renderTierOptions=GFCB.renderTierOptions, tierUsersFromPicker=GFCB.tierUsersFromPicker, selectedTierIndex=GFCB.selectedTierIndex, currentTierLabel=GFCB.currentTierLabel, tierUnitPrice=GFCB.tierUnitPrice, effectiveCardPrice=GFCB.effectiveCardPrice, availabilityForSelection=GFCB.availabilityForSelection, showModeControls=GFCB.showModeControls, updateModePrice=GFCB.updateModePrice, buildProgress=GFCB.buildProgress, discountPercent=GFCB.discountPercent, g2j=GFCB.g2j, jalaliLabel=GFCB.jalaliLabel, slotLabel=GFCB.slotLabel, safeJsonParse=GFCB.safeJsonParse, cacheCommon=GFCB.cacheCommon, renderCustomPrices=GFCB.renderCustomPrices, gotoStepCommon=GFCB.gotoStepCommon, gfcbSteps=GFCB.gfcbSteps, gfcbStepEl=GFCB.gfcbStepEl, gfcbShowStep=GFCB.gfcbShowStep, gfcbStepIsCalendar=GFCB.gfcbStepIsCalendar, gfcbValidateStep=GFCB.gfcbValidateStep, gfcbGoNext=GFCB.gfcbGoNext, gfcbGoPrev=GFCB.gfcbGoPrev, gfcbValidateInfo=GFCB.gfcbValidateInfo, gfcbBindInfoNav=GFCB.gfcbBindInfoNav, setNext=GFCB.setNext, collectCustomFields=GFCB.collectCustomFields, validateCustomFieldsClient=GFCB.validateCustomFieldsClient, buildBookingData=GFCB.buildBookingData, submitReservation=GFCB.submitReservation, unitsCount=GFCB.unitsCount, personsCount=GFCB.personsCount, addonLinePrice=GFCB.addonLinePrice, computeAddonsTotal=GFCB.computeAddonsTotal, collectAddonIds=GFCB.collectAddonIds, collectAddonItems=GFCB.collectAddonItems, renderAddons=GFCB.renderAddons, bindAddons=GFCB.bindAddons, gfcbFieldsPrice=GFCB.gfcbFieldsPrice, gfcbApplyFieldsPrice=GFCB.gfcbApplyFieldsPrice, renderFinancialRows=GFCB.renderFinancialRows;
    function DailyWidget($root){
        this.$r = $root;
        this.cal = Number($root.data('calendar-id'));
        this.jy = Number($root.data('jy'));
        this.jm = Number($root.data('jm'));
        this.couponEnabled = String($root.data('coupon-enabled')) === '1';

        this.sel = [];
        this.showPrices = $root.attr('data-show-prices') !== '0';
        this.dayData = {};
        this.orderList = [];
        this.mode = 'scattered';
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

        this.cache();
        this.bind();
        this.loadMonth();
    }

    DailyWidget.prototype.cache = function(){
        cacheCommon(this);
        this.$grid = this.$r.find('.gfcb-grid');
        this.$month = this.$r.find('.gfcb-month');
    };

    DailyWidget.prototype.hasSelection = function(){
        return this.sel.length > 0;
    };

    DailyWidget.prototype.bind = function(){
        var self = this;

        this.$r.on('click', '.gfcb-day', function(e){
            e.preventDefault();

            var $d = $(this);
            // روز تعطیل رسمی: با کلیک/تاچ عنوان مناسبت نشان داده شود (برای موبایل).
            if ($d.hasClass('dis')){
                var ht = $d.find('.badge.official').attr('data-holiday-title');
                if (ht){ self.showHolidayTip($d, ht); }
                return;
            }
            if ($d.hasClass('past') || $d.hasClass('sold') || $d.hasClass('offday')) return;

            var g = $d.attr('data-g') || $d.data('g');
            if (!g) return;

            self.toggleDay(g);
        });

        this.$r.find('.gfcb-prev').on('click', function(e){
            e.preventDefault();
            self.jm--;
            if (self.jm < 1){ self.jm = 12; self.jy--; }
            self.loadMonth();
        });

        this.$r.find('.gfcb-next').on('click', function(e){
            e.preventDefault();
            self.jm++;
            if (self.jm > 12){ self.jm = 1; self.jy++; }
            self.loadMonth();
        });

        // سواپ لمسی بین ماه‌ها (موبایل) با انیمیشن ملایم.
        // جهت: کشیدن به چپ = ماه قبل، کشیدن به راست = ماه بعد.
        (function(){
            var grid = self.$grid && self.$grid.length ? self.$grid[0] : null;
            if (!grid) return;
            var startX = 0, startY = 0, tracking = false;
            grid.addEventListener('touchstart', function(ev){
                if (!ev.touches || ev.touches.length !== 1) { tracking = false; return; }
                startX = ev.touches[0].clientX; startY = ev.touches[0].clientY; tracking = true;
            }, { passive: true });
            grid.addEventListener('touchend', function(ev){
                if (!tracking || !ev.changedTouches || !ev.changedTouches.length) return;
                tracking = false;
                var dx = ev.changedTouches[0].clientX - startX;
                var dy = ev.changedTouches[0].clientY - startY;
                if (Math.abs(dx) < 45 || Math.abs(dx) < Math.abs(dy)) return; // فقط سواپ افقی معنادار
                // انیمیشن ملایم: خروج در جهت سواپ، سپس تعویض ماه.
                var outClass = dx < 0 ? 'gfcb-swipe-out-left' : 'gfcb-swipe-out-right';
                grid.classList.add(outClass);
                setTimeout(function(){
                    if (dx < 0){ self.$r.find('.gfcb-prev').trigger('click'); }
                    else       { self.$r.find('.gfcb-next').trigger('click'); }
                    grid.classList.remove('gfcb-swipe-out-left', 'gfcb-swipe-out-right');
                    grid.classList.add('gfcb-swipe-in');
                    setTimeout(function(){ grid.classList.remove('gfcb-swipe-in'); }, 220);
                }, 150);
            }, { passive: true });
        })();

        this.$r.find('.gfcb-clearall').on('click', function(e){
            e.preventDefault();
            self.sel = [];
            self.resetCoupon(true);
            self.paintSel();
            self.calc();
        });

        this.$r.find('.gfcb-selectall').on('click', function(e){
            e.preventDefault();
            self.sel = [];
            self.$r.find('.gfcb-day:not(.dis):not(.past):not(.sold):not(.offday)').each(function(){
                var g = $(this).attr('data-g') || $(this).data('g');
                if (g) self.sel.push(g);
            });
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

            if (self.mode === 'contiguous' && !self.selectionIsContiguous()){
                self.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته باید فقط روزهای پشت‌سرهم انتخاب کنید.');
                setNext(self.$nextStep, false);
                return;
            }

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
                'ابتدا حداقل یک روز انتخاب کنید.'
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

    DailyWidget.prototype.readQty = function(){
        return readQtyFrom(this.$qty, this.qty);
    };
    DailyWidget.prototype.orderIndex = function(){
        var out = {};
        var idx = 0;
        var previous = null;
        var self = this;

        this.orderList.slice().sort().forEach(function(g){
            var timestamp = Date.parse(g + 'T00:00:00Z');

            if (
                previous !== null
                && Number.isFinite(timestamp)
            ) {
                var gap = Math.round(
                    (timestamp - previous) / 86400000
                );

                if (gap > 1) {
                    idx += gap - 1;
                }
            }

            if (Number.isFinite(timestamp)) {
                previous = timestamp;
            }

            var day = self.dayData[g];

            if (
                day
                && day.active
                && !day.soldout
                && !day.offday
                && !day.isPast
                && !day.afterUntil
            ) {
                out[g] = idx++;
            }
        });

        return out;
    };

    DailyWidget.prototype.canAdd = function(g){
        if (!this.sel.length) return true;
        var order = this.orderIndex();
        if (typeof order[g] === 'undefined') return false;

        var indices = this.sel.map(function(x){ return order[x]; })
            .filter(function(x){ return typeof x !== 'undefined' && x !== null; })
            .sort(function(a,b){ return a-b; });

        if (indices.length !== this.sel.length) return false;

        var me = order[g];
        return (me === indices[0] - 1 || me === indices[indices.length - 1] + 1);
    };

    DailyWidget.prototype.isEdge = function(g){
        var order = this.orderIndex();
        if (typeof order[g] === 'undefined') return false;

        var indices = this.sel.map(function(x){ return order[x]; })
            .filter(function(x){ return typeof x !== 'undefined' && x !== null; })
            .sort(function(a,b){ return a-b; });

        if (!indices.length) return true;

        var me = order[g];
        return me === indices[0] || me === indices[indices.length - 1];
    };

    DailyWidget.prototype.selectionIsContiguous = function(){
        if (!this.sel.length) return true;

        var order = this.orderIndex();
        var indices = this.sel.map(function(x){ return order[x]; })
            .filter(function(x){ return typeof x !== 'undefined' && x !== null; })
            .sort(function(a,b){ return a-b; });

        if (indices.length !== this.sel.length) return false;

        for (var i=1;i<indices.length;i++){
            if (indices[i] !== indices[i-1] + 1) return false;
        }
        return true;
    };

    DailyWidget.prototype.toggleDay = function(g){
        var idx = this.sel.indexOf(g);

        if (idx >= 0){
            if (this.mode === 'contiguous' && !this.isEdge(g)){
                this.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته فقط می‌توانید روز ابتدا یا انتهای بازه را حذف کنید.');
                return;
            }
            this.sel.splice(idx, 1);
        } else {
            if (this.mode === 'contiguous' && !this.canAdd(g)){
                this.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته باید روزهای پشت‌سرهم انتخاب کنید.');
                return;
            }
            this.sel.push(g);
        }

        this.resetCoupon();
        this.paintSel();

        if (this.mode === 'contiguous' && !this.selectionIsContiguous()){
            this.$msg.removeClass('ok').addClass('err')
                .text('در حالت پیوسته باید فقط روزهای پشت‌سرهم انتخاب کنید.');
            setNext(this.$nextStep, false);
            return;
        }

        this.calc();
    };

    DailyWidget.prototype.loadMonth = function(){
        var self = this;
        var requestId = this._loadVersion = (this._loadVersion || 0) + 1;
        this.baseQuoteCalendarLoading = true;
        GFCB.resolveBaseQuote(this, false);

        this.$grid.html('<div class="gfcb-loading">در حال بارگذاری…</div>');

        $.post(ajaxUrl(), {
            action: 'gfcb_get_month',
            nonce: nonce(),
            calendar_id: this.cal,
            jy: this.jy,
            jm: this.jm
        }).done(function(res){
            if (requestId !== self._loadVersion) return;

            if (!res || !res.success){
                self.$grid.html('<div class="gfcb-loading">خطا در بارگذاری</div>');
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
            self.mode = (d.selection_mode === 'contiguous') ? 'contiguous' : 'scattered';
            self.tierInventoryMode = d.tier_inventory_mode || 'shared';
            self.tiers = normalizeTiers(d.tiers || []);
        self.discountRules = Array.isArray(d.discount_rules) ? d.discount_rules : [];
        self.addons = Array.isArray(d.addons) ? d.addons : [];
        renderAddons(self);
        bindAddons(self);
            self.showInv = (typeof d.show_inventory === 'undefined') ? true : !!d.show_inventory;

            if (self.$dp.length) self.$dp.text(d.default_label || '—');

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
            self.render(d);
            self.baseQuoteCalendarLoading = false;
            self.calc();
        }).fail(function(){
            if (requestId !== self._loadVersion) return;

            self.$grid.html('<div class="gfcb-loading">خطا در ارتباط با سرور</div>');
        });
    };

    DailyWidget.prototype.render = function(data){
        var self = this;
        var m = (data && data.month) ? data.month : { days: [] };

        this.$month.text(faNum(data.title || ''));

        var days = m.days || [];
        var first = days.length ? Number(days[0].col || 0) : 0;
        var html = '';

        for (var i = 0; i < first; i++){
            html += '<div></div>';
        }

        this.dayData = this.dayData || {};
        this.orderList = this.orderList || [];

        days.forEach(function(d){
            var g = d.gdate;

            if (self.orderList.indexOf(g) < 0) {
                self.orderList.push(g);
            }

            self.dayData[g] = {
                price: numVal(d.price),
                timeDiscountPercent: numVal(d.time_discount_percent),
                available: numVal(d.available),
                active: !!d.active,
                soldout: !!d.soldout,
                offday: !!d.offday,
                isPast: !!d.is_past,
                jd: d.jd,
                customTiers: Array.isArray(d.custom_tiers) ? d.custom_tiers : [],
                tierAvailability: d.tier_availability || {},
                isSpecial: !!d.is_special,
                customInventory: !!d.custom_inventory,
                afterUntil: !!d.after_until
            };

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

            if (d.soldout) {
                cls += ' sold';
            }

            var cellTitle = (!d.active && d.special_text) ? d.special_text : '';
            html += '<div class="' + cls + '" data-g="' + esc(g) + '"' + (cellTitle ? ' title="' + esc(cellTitle) + '"' : '') + '>';
            html += '<span class="n">' + faNum(d.jd) + '</span>';

            // قیمت و موجودی در یک سطر (فقط برای روز قابل‌رزرو).
            if (d.active && !d.is_past && !d.offday && !d.soldout){
                var metaHtml = '';

                var dTiered = priceModeIsTiered(self.priceMode);
                var eff = effectiveCardPrice(self.dayData[g], dTiered, self.tiers, self.users, numVal(d.price), selectedTierIndex(self.$tierPicker));
                if (self.showPrices !== false && eff && eff.text){
                    var pcls = 'p' + (eff.custom ? ' is-special' : '');
                    var pShort = (moneyShort && typeof eff.num !== 'undefined') ? moneyShort(eff.num) : eff.text;
                    metaHtml += '<span class="' + pcls + '" data-g="' + esc(g) + '" title="' + esc(eff.text) + '">' + pShort + '</span>';
                }

                if (self.showInv){
                    var dAvail = availabilityForSelection(self.dayData[g], priceModeIsTiered(self.priceMode), self.tierInventoryMode, self.$tierPicker);
                    var avCls = 'gfcb-avail' + (dAvail <= 1 ? ' av-low' : ' av-ok');
                    metaHtml += '<span class="' + avCls + '" data-g="' + esc(g) + '" title="موجودی">' + faNum(dAvail) + '</span>';
                }

                if (metaHtml){
                    html += '<span class="gfcb-day-meta">' + metaHtml + '</span>';
                }
            }

            if (d.is_past){
                html += '<span class="badge dis">غیرفعال</span>';
            } else if (d.holiday){
                // تعطیل رسمی — متن دلخواه در صورت وجود، وگرنه «تعطیل رسمی».
                var hTitle = d.special_text ? d.special_text : 'تعطیل رسمی';
                html += '<span class="badge official" data-holiday-title="' + esc(hTitle) + '" title="' + esc(hTitle) + '">' + esc(hTitle) + '</span>';
            } else if (d.offday){
                // تعطیل ثابت هفته.
                html += '<span class="badge off">تعطیل</span>';
            } else if (d.after_until){
                // خارج از بازه مجاز رزرو.
                html += '<span class="badge dis">غیرفعال</span>';
            } else if (d.is_active === false){
                // واحد غیرفعال دستی — اگر توضیح کوتاه دارد همان، وگرنه «غیرفعال». رنگ کاستوم در صورت وجود.
                var disTxt = d.special_text ? d.special_text : 'غیرفعال';
                var disColor = d.custom_color ? ' style="background:' + esc(d.custom_color) + ' !important;color:#fff !important;"' : '';
                html += '<span class="badge dis"' + disColor + '>' + esc(disTxt) + '</span>';
            } else if (d.soldout){
                // واحد تکمیل‌شده (فعال ولی موجودی صفر).
                html += '<span class="badge sold">تکمیل</span>';
            } else if (d.special_text || d.is_special){
                // ویژه/دارای توضیح — متن دلخواه در صورت وجود، وگرنه «ویژه». رنگ کاستوم یا تم.
                var spTxt = d.special_text ? d.special_text : 'ویژه';
                var spColor = d.custom_color ? ' style="background:' + esc(d.custom_color) + ' !important;color:#fff !important;"' : '';
                html += '<span class="badge sp"' + spColor + '>' + esc(spTxt) + '</span>';
            }

            html += '</div>';
        });

        this.orderList.sort();
        this.$grid.html(html);
        this.paintSel();
    };

    // نمایش موقت عنوان تعطیلی (برای موبایل که هاور ندارد).
    DailyWidget.prototype.showHolidayTip = function($cell, text){
        this.$r.find('.gfcb-holiday-tip').remove();
        var $tip = $('<div class="gfcb-holiday-tip"></div>').text(text);
        $cell.css('position', 'relative').append($tip);
        setTimeout(function(){ $tip.fadeOut(200, function(){ $tip.remove(); }); }, 2200);
    };

    DailyWidget.prototype.paintSel = function(){
        var self = this;

        this.$r.find('.gfcb-day').each(function(){
            var g = $(this).attr('data-g') || $(this).data('g');
            $(this).toggleClass('sel', self.sel.indexOf(g) >= 0);
        });
    };

    DailyWidget.prototype.renderDiscountHint = function(){
        if (!this.$hint.length) return;

        var rules = this.discountRules;

        if (!rules || !rules.length){
            this.$hint.addClass('gfcb-hidden');
            return;
        }

        var sorted = rules.slice().sort(function(a,b){
            return Number(a.min_days || 0) - Number(b.min_days || 0);
        });

        var html = '<span class="gfcb-dh-title">🎁 تخفیف رزرو چندروزه:</span>';

        sorted.forEach(function(r){
            if (r && r.min_days && r.percent){
                html += '<span class="gfcb-dh-item">با ' + faNum(r.min_days) + ' روز، ' + faNum(r.percent) + '٪ تخفیف</span>';
            }
        });

        this.$hint.html(html).removeClass('gfcb-hidden');
    };

    DailyWidget.prototype.renderProgress = function(count){
        buildProgress(this.$r.find('.gfcb-progress').first(), this.discountRules, count, 'روز');
    };

    DailyWidget.prototype.calc = function(){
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

        if (!this.sel.length){
            GFCB.resolveBaseQuote(this, false);
            this.$summary.hide();
            if (this.$couponWrap.length) this.$couponWrap.hide();
            this.$msg.removeClass('ok err').text('');
            this.renderProgress(0);
            renderCustomPrices(this, []);
            this.setValue(0, { subtotal: 0, discount_percent: 0, discount_amount: 0, coupon_amount: 0, tax_amount: 0 });
            setNext(this.$nextStep, false);
            return;
        }

        var self = this;
        var need = tiered ? 1 : this.qty;
        var subtotal = 0;
        var insufficient = [];

        var customDays = [];

        this.sel.forEach(function(g){
            var d = self.dayData[g];
            if (
                !d
                || !d.active
                || d.soldout
                || d.offday
                || d.isPast
                || d.afterUntil
            ) {
                insufficient.push(g);
                return;
            }

            var available = availabilityForSelection(d, tiered, self.tierInventoryMode, self.$tierPicker);

            if (available < need){
                insufficient.push(g);
            }

            var basePrice = numVal(d.price);

            if (tiered){
                var tp = tierUnitPrice(self.tiers, d.customTiers, self.users, basePrice, selectedTierIndex(self.$tierPicker));
                subtotal += tp;
                if ((Array.isArray(d.customTiers) && d.customTiers.length) || d.customInventory || d.isSpecial){
                    customDays.push({ label: jalaliLabel(g), price: tp });
                }
            } else {
                subtotal += basePrice * self.qty;
                if (d.isSpecial || d.customInventory){
                    customDays.push({ label: jalaliLabel(g), price: basePrice * self.qty });
                }
            }
        });

        this.customDays = customDays;
        renderCustomPrices(this, customDays);

        this.renderProgress(this.sel.length);

        if (insufficient.length){
            GFCB.resolveBaseQuote(this, false);
            this.$summary.hide();
            if (this.$couponWrap.length) this.$couponWrap.hide();

            this.$msg.removeClass('ok').addClass('err')
                .text('موجودی این روزها کافی نیست: ' + insufficient.map(jalaliLabel).join('، '));

            this.setValue(0, { subtotal: 0, discount_percent: 0, discount_amount: 0, coupon_amount: 0, tax_amount: 0 });
            setNext(this.$nextStep, false);
            return;
        }

        var pct = discountPercent(this.sel.length, this.discountRules);
        var discAmt = Math.round(subtotal * pct / 100);
        var afterMulti = Math.max(0, subtotal - discAmt);
        var couponAmt = this.couponAmount || 0;

        var bookingPreTax;

        if (this.coupon && this.serverTotal !== null){
            bookingPreTax = (this.serverPreTax !== null) ? this.serverPreTax : Math.max(0, afterMulti - couponAmt);
        } else {
            bookingPreTax = Math.max(0, afterMulti - couponAmt);
        }

        var addonsTotal = computeAddonsTotal(this);
        var taxable = bookingPreTax + addonsTotal;
        var taxAmt = taxEnabled() ? Math.round(taxable * taxPercent() / 100) : 0;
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
        if (this.$couponWrap.length) this.$couponWrap.show();

        // قیمت‌های اختصاصی به‌صورت لیست شیک با renderCustomPrices نمایش داده می‌شوند؛
        // بنابراین دیگر به‌صورت متن تکراری داخل پیام اضافه نمی‌شوند.
        var baseMsg = 'انتخاب شما ثبت شد. رزرو نهایی پس از پرداخت موفق و بر اساس اولویت زمان پرداخت قطعی می‌شود.';
        this.$msg.removeClass('err').addClass('ok').text(baseMsg);

        setNext(
            this.$nextStep,
            GFCB.canContinueBooking(this, total)
        );
        this.scheduleHold();
    };

    DailyWidget.prototype.syncSummary = function(){
        var data = this.getPayload();
        var dates = Array.isArray(data.dates) ? data.dates : [];

        this.$previewDays.html(
            dates.slice().sort().map(function(g){
                return '<span class="gfcb-preview-chip">' + jalaliLabel(g) + '</span>';
            }).join('')
        );

        this.$days.text(faNum(dates.length) + ' روز');

        if (priceModeIsTiered(this.priceMode)){
            this.$qtyLbl.text(currentTierLabel(this.tiers, this.users, selectedTierIndex(this.$tierPicker)) || faNum(this.users) + ' نفر');
        } else {
            this.$qtyLbl.text(faNum(data.qty || this.qty) + ' نفر');
        }

        renderFinancialRows(this, data);
    };

    DailyWidget.prototype.getPayload = function(){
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

    DailyWidget.prototype.refreshAvail = function(){
        var self = this;
        var tiered = priceModeIsTiered(self.priceMode);

        this.$r.find('.gfcb-avail').each(function(){
            var $b = $(this); var g = $b.attr('data-g'); var it = self.dayData[g];
            if (it){ $b.text(faNum(availabilityForSelection(it, tiered, self.tierInventoryMode, self.$tierPicker))); }
        });

        // قیمت هر روز هم با پله‌ی انتخاب‌شده به‌روز شود
        this.$grid.find('.gfcb-day .p[data-g]').each(function(){
            var $p = $(this); var g = $p.attr('data-g'); var it = self.dayData[g];
            if (!it) return;
            var eff = effectiveCardPrice(it, tiered, self.tiers, self.users, numVal(it.price), selectedTierIndex(self.$tierPicker));
            if (eff && eff.text){
                var pShort = (moneyShort && typeof eff.num !== 'undefined') ? moneyShort(eff.num) : eff.text;
                $p.text(pShort).attr('title', eff.text).toggleClass('is-special', !!eff.custom);
            }
        });
    };

    DailyWidget.prototype.setValue = function(total, extra){
        extra = extra || {};

        var tiered = priceModeIsTiered(this.priceMode);
        var users = tiered ? tierUsersFromPicker(this.$tierPicker, this.users) : this.qty;

        this.$input.val(JSON.stringify({
            calendar_id: this.cal,
            dates: this.sel.slice(),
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

    DailyWidget.prototype.applyCoupon = function(){
        if (this.submitting) return;

        var self = this;
        var code = $.trim(this.$couponInput.val() || '');

        if (!code){
            this.$couponMsg.removeClass('ok').addClass('err').text('کد تخفیف را وارد کنید.');
            return;
        }

        if (!this.sel.length){
            this.$couponMsg.removeClass('ok').addClass('err').text('ابتدا روزهای رزرو را انتخاب کنید.');
            return;
        }

        var requestId = this._couponRequestId = Number(
            this._couponRequestId || 0
        ) + 1;

        var requestState = JSON.stringify(
            buildBookingData(this)
        );

        function isCurrentRequest(){
            return requestId === self._couponRequestId
                && $.trim(
                    self.$couponInput.val() || ''
                ) === code
                && JSON.stringify(
                    buildBookingData(self)
                ) === requestState;
        }

        this.$couponApply
            .prop('disabled', true)
            .text('...');

        GFCB.setCouponPending(this, true);

        $.post(ajaxUrl(), {
            action: 'gfcb_apply_coupon',
            nonce: nonce(),
            calendar_id: this.cal,
            dates: JSON.stringify(this.sel),
            qty: this.qty,
            users: this.users,
            tier_index: priceModeIsTiered(this.priceMode) ? selectedTierIndex(this.$tierPicker) : null,
            addon_ids: collectAddonIds(this),
            addon_quantities: GFCB.collectAddonQuantities(this),
            coupon: code
        }).done(function(res){
            if (!isCurrentRequest()) {
                if (requestId === self._couponRequestId) {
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

                if (self.$couponApplied.length) self.$couponApplied.removeClass('show');

                self.$couponMsg.removeClass('ok').addClass('err')
                    .text(res && res.data && res.data.message ? res.data.message : 'کد تخفیف نامعتبر است.');

                self.calc();
                return;
            }

            var p = res.data.pricing || {};

            self.coupon = p.coupon_code || code.toUpperCase();
            self.couponAmount = numVal(p.coupon_amount);
            self.serverPreTax = (typeof p.pre_tax_total !== 'undefined') ? numVal(p.pre_tax_total) : null;
            self.serverTaxAmount = (typeof p.tax_amount !== 'undefined') ? numVal(p.tax_amount) : null;
            self.serverTotal = numVal(p.total);
            self.serverPricing = p;
            self.serverPricingKey = GFCB.pricingSelectionKey(self);

            self.$couponMsg.removeClass('err').addClass('ok').text(res.data.message || 'کد تخفیف اعمال شد.');

            if (self.$couponApplied.length){
                self.$couponAppliedCode.text(self.coupon);
                self.$couponApplied.addClass('show');
            }

            self.calc();
        }).fail(function(){
            if (!isCurrentRequest()) return;

            self.$couponMsg
                .removeClass('ok')
                .addClass('err')
                .text('خطا در ارتباط با سرور.');

        }).always(function(){
            if (requestId !== self._couponRequestId) {
                return;
            }

            GFCB.setCouponPending(self, false);

            self.$couponApply
                .prop('disabled', false)
                .text('اعمال');
        });
    };

    DailyWidget.prototype.gotoStep = function(n){
        gotoStepCommon(this, n, this.syncSummary.bind(this));
    };

    DailyWidget.prototype.submitForm = function(){
        submitReservation(
            this,
            'ابتدا حداقل یک روز انتخاب کنید.'
        );
    };
    
    /* ============================================================
     *  Hourly widget
     * ============================================================ */
    DailyWidget.prototype.resetCoupon = GFCB.sharedResetCoupon;
    DailyWidget.prototype.clearCoupon = GFCB.sharedClearCoupon;
    DailyWidget.prototype.scheduleHold = GFCB.sharedScheduleHold;
    GFCB.widgets.daily = DailyWidget;
})(jQuery);