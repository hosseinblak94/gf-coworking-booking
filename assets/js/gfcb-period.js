 /* GFCB Front v5.2 — ویجت هفتگی/ماهانه. */
(function ($) {
    'use strict';
    var GFCB = window.GFCB;
    if (!GFCB){ if(window.console) console.error('GFCB core not loaded'); return; }
    var faNum=GFCB.faNum, enNum=GFCB.enNum, numVal=GFCB.numVal, readQtyFrom=GFCB.readQtyFrom, esc=GFCB.esc, money=GFCB.money, ajaxUrl=GFCB.ajaxUrl, nonce=GFCB.nonce, taxEnabled=GFCB.taxEnabled, taxPercent=GFCB.taxPercent, priceModeIsTiered=GFCB.priceModeIsTiered, normalizeTiers=GFCB.normalizeTiers, renderTierOptions=GFCB.renderTierOptions, tierUsersFromPicker=GFCB.tierUsersFromPicker, selectedTierIndex=GFCB.selectedTierIndex, currentTierLabel=GFCB.currentTierLabel, tierUnitPrice=GFCB.tierUnitPrice, effectiveCardPrice=GFCB.effectiveCardPrice, availabilityForSelection=GFCB.availabilityForSelection, showModeControls=GFCB.showModeControls, updateModePrice=GFCB.updateModePrice, buildProgress=GFCB.buildProgress, discountPercent=GFCB.discountPercent, g2j=GFCB.g2j, jalaliLabel=GFCB.jalaliLabel, slotLabel=GFCB.slotLabel, safeJsonParse=GFCB.safeJsonParse, cacheCommon=GFCB.cacheCommon, renderCustomPrices=GFCB.renderCustomPrices, gotoStepCommon=GFCB.gotoStepCommon, gfcbSteps=GFCB.gfcbSteps, gfcbStepEl=GFCB.gfcbStepEl, gfcbShowStep=GFCB.gfcbShowStep, gfcbStepIsCalendar=GFCB.gfcbStepIsCalendar, gfcbValidateStep=GFCB.gfcbValidateStep, gfcbGoNext=GFCB.gfcbGoNext, gfcbGoPrev=GFCB.gfcbGoPrev, gfcbValidateInfo=GFCB.gfcbValidateInfo, gfcbBindInfoNav=GFCB.gfcbBindInfoNav, setNext=GFCB.setNext, collectCustomFields=GFCB.collectCustomFields, validateCustomFieldsClient=GFCB.validateCustomFieldsClient, buildBookingData=GFCB.buildBookingData, submitReservation=GFCB.submitReservation, unitsCount=GFCB.unitsCount, personsCount=GFCB.personsCount, addonLinePrice=GFCB.addonLinePrice, computeAddonsTotal=GFCB.computeAddonsTotal, collectAddonIds=GFCB.collectAddonIds, collectAddonItems=GFCB.collectAddonItems, renderAddons=GFCB.renderAddons, bindAddons=GFCB.bindAddons, gfcbFieldsPrice=GFCB.gfcbFieldsPrice, gfcbApplyFieldsPrice=GFCB.gfcbApplyFieldsPrice, renderFinancialRows=GFCB.renderFinancialRows, moneyShort=GFCB.moneyShort;
    function PeriodWidget($root){
        this.$r = $root;
        this.cal = Number($root.data('calendar-id'));
        this.periodType = String($root.data('period-type') || 'weekly');
        this.mode = String($root.data('selection-mode') || 'scattered');
        this.unitWord = String($root.data('unit-word') || 'دوره');
        this.couponEnabled = String($root.data('coupon-enabled')) === '1';

        this.sel = [];
        this.periodData = {};
        this.orderList = [];
        this.discountRules = [];
        this.addons = [];
        this.addonSel = {};
        this.priceMode = 'fixed';
        this.tierInventoryMode = 'shared';
        this.fixedPrice = 0;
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
        this.loadPeriods();
    }

    PeriodWidget.prototype.cache = function(){
        cacheCommon(this);

        this.$list = this.$r.find('.gfcb-period-list');
        this.$nav = this.$r.find('.gfcb-period-nav');
        this.$navMonth = this.$r.find('.gfcb-period-month');
        this.allPeriods = [];
        this.monthKeys = [];
        this.monthIndex = 0;
        // صفحه‌بندی: هر عنصر لیست anchorهای یک صفحه است.
        // ماهانه = گروه‌های ۶تایی؛ هفتگی/سایر = هر ماه یک صفحه.
        this.pageAnchors = [];
        this.MONTHLY_PAGE_SIZE = 6;
    };

    PeriodWidget.prototype.hasSelection = function(){
        return this.sel.length > 0;
    };

    PeriodWidget.prototype.bind = function(){
        var self = this;

        this.$r.on('click', '.gfcb-period-card', function(e){
            e.preventDefault();

            var $card = $(this);

            if ($card.hasClass('sold') || $card.hasClass('disabled')) return;

            var a = $card.attr('data-a') || $card.data('a');
            if (!a) return;

            self.toggle(a);
        });

        this.$r.on('click', '.gfcb-period-prev', function(e){
            e.preventDefault();
            if ($(this).hasClass('gfcb-nav-off')) return;
            if (self.monthIndex > 0){
                self.monthIndex--;
                self.renderCurrentMonth();
            }
        });
        this.$r.on('click', '.gfcb-period-next', function(e){
            e.preventDefault();
            if ($(this).hasClass('gfcb-nav-off')) return;
            if (self.monthIndex < self.pageAnchors.length - 1){
                self.monthIndex++;
                self.renderCurrentMonth();
            }
        });

        // سواپ لمسی موبایل بین صفحات (هماهنگ با دکمه‌های ناوبری period).
        // جهت مثل روزانه: کشیدن به چپ = قبلی، راست = بعدی.
        (function(){
            var box = self.$list && self.$list.length ? self.$list[0] : null;
            if (!box) return;
            var startX = 0, startY = 0, tracking = false;
            box.addEventListener('touchstart', function(ev){
                if (!ev.touches || ev.touches.length !== 1){ tracking = false; return; }
                startX = ev.touches[0].clientX; startY = ev.touches[0].clientY; tracking = true;
            }, { passive: true });
            box.addEventListener('touchend', function(ev){
                if (!tracking || !ev.changedTouches || !ev.changedTouches.length) return;
                tracking = false;
                var dx = ev.changedTouches[0].clientX - startX;
                var dy = ev.changedTouches[0].clientY - startY;
                if (Math.abs(dx) < 45 || Math.abs(dx) < Math.abs(dy)) return;
                var outClass = dx < 0 ? 'gfcb-swipe-out-left' : 'gfcb-swipe-out-right';
                box.classList.add(outClass);
                setTimeout(function(){
                    if (dx < 0){ self.$r.find('.gfcb-period-prev').trigger('click'); }
                    else       { self.$r.find('.gfcb-period-next').trigger('click'); }
                    box.classList.remove('gfcb-swipe-out-left', 'gfcb-swipe-out-right');
                    box.classList.add('gfcb-swipe-in');
                    setTimeout(function(){ box.classList.remove('gfcb-swipe-in'); }, 220);
                }, 150);
            }, { passive: true });
        })();


        this.$tierPicker.on('change', function(){
            self.users = tierUsersFromPicker(self.$tierPicker, self.users);
            self.qty = 1;
            self.lastHoldKey = '';
            updateModePrice(self);
            self.refreshAvail();
            self.resetCoupon();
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

        this.$r.find('.gfcb-clearall').on('click', function(e){
            e.preventDefault();

            self.sel = [];
            self.resetCoupon(true);
            self.paintSel();
            self.calc();
        });

        this.$nextStep.on('click', function(e){
            e.preventDefault();

            if (self.mode === 'contiguous' && !self.selectionIsContiguous()){
                self.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته باید فقط دوره‌های پشت‌سرهم انتخاب کنید.');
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
                'ابتدا حداقل یک دوره انتخاب کنید.'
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

    PeriodWidget.prototype.readQty = function(){
        return readQtyFrom(this.$qty, this.qty);
    };

    PeriodWidget.prototype.orderIndex = function(){
        var order = {};
        var idx = 0;
        var self = this;

        this.orderList.forEach(function(a){
            var d = self.periodData[a];
            // فقط دوره‌های قابل انتخاب در پیوستگی حساب شوند.
            if (d && !d.disabled && !d.soldout){
                order[a] = idx++;
            }
        });

        return order;
    };

    PeriodWidget.prototype.toggle = function(anchor){
        var idx = this.sel.indexOf(anchor);

        if (idx >= 0){
            if (this.mode === 'contiguous' && !this.isEdge(anchor)){
                this.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته فقط می‌توانید دوره‌ی ابتدا یا انتهای بازه را حذف کنید.');
                return;
            }

            this.sel.splice(idx, 1);
        } else {
            if (this.mode === 'contiguous' && !this.canAdd(anchor)){
                this.$msg.removeClass('ok').addClass('err')
                    .text('در حالت پیوسته باید دوره‌های پشت‌سرهم انتخاب کنید.');
                return;
            }

            this.sel.push(anchor);
        }

        this.resetCoupon();
        this.paintSel();

        if (this.mode === 'contiguous' && !this.selectionIsContiguous()){
            this.$msg.removeClass('ok').addClass('err')
                .text('در حالت پیوسته باید فقط دوره‌های پشت‌سرهم انتخاب کنید.');
            setNext(this.$nextStep, false);
            return;
        }

        this.calc();
    };

    PeriodWidget.prototype.canAdd = function(anchor){
        if (!this.sel.length) return true;

        var order = this.orderIndex();
        if (typeof order[anchor] === 'undefined') return false;

        var indices = this.sel.map(function(a){
            return order[a];
        }).filter(function(x){
            return typeof x !== 'undefined' && x !== null;
        }).sort(function(a, b){
            return a - b;
        });

        if (indices.length !== this.sel.length) return false;

        var me = order[anchor];
        var first = indices[0];
        var last  = indices[indices.length - 1];

        // در حالت پیوسته فقط اجازه داریم به دو سر بازه اضافه کنیم.
        return (me === first - 1 || me === last + 1);
    };

    PeriodWidget.prototype.isEdge = function(anchor){
        var order = this.orderIndex();
        if (typeof order[anchor] === 'undefined') return false;

        var indices = this.sel.map(function(a){
            return order[a];
        }).filter(function(x){
            return typeof x !== 'undefined' && x !== null;
        }).sort(function(a, b){
            return a - b;
        });

        if (!indices.length) return true;

        var me = order[anchor];
        return me === indices[0] || me === indices[indices.length - 1];
    };
    
    PeriodWidget.prototype.selectionIsContiguous = function(){
        if (!this.sel.length) return true;
        var order = this.orderIndex();
        var indices = this.sel.map(function(a){
            return order[a];
        }).filter(function(x){
            return typeof x !== 'undefined' && x !== null;
        }).sort(function(a,b){
            return a-b;
        });

        if (indices.length !== this.sel.length) return false;

        for (var i=1;i<indices.length;i++){
            if (indices[i] !== indices[i-1] + 1) return false;
        }
        return true;
    };

    PeriodWidget.prototype.loadPeriods = function(){
        var self = this;
        var requestId = this._loadVersion = (this._loadVersion || 0) + 1;
        this.baseQuoteCalendarLoading = true;
        GFCB.resolveBaseQuote(this, false);
        this.resetCoupon();

        this.$list.html('<div class="gfcb-slot-loading">در حال بارگذاری…</div>');

        $.post(ajaxUrl(), {
            action: 'gfcb_get_periods',
            nonce: nonce(),
            calendar_id: this.cal
        }).done(function(res){
            if (requestId !== self._loadVersion) return;
            if (!res || !res.success){
                self.$list.html('<div class="gfcb-slot-loading">خطا در بارگذاری</div>');
                return;
            }

            var d = res.data || {};

            self.priceMode = d.price_mode || 'fixed';
            self.tierInventoryMode = d.tier_inventory_mode || 'shared';
            self.fixedPrice = numVal(d.fixed_price || 0);
            self.$dp.text(money(self.fixedPrice));
            self.tiers = normalizeTiers(d.tiers || []);
        self.discountRules = Array.isArray(d.discount_rules) ? d.discount_rules : [];
        self.addons = Array.isArray(d.addons) ? d.addons : [];
        renderAddons(self);
        bindAddons(self);
            self.showInv = (typeof d.show_inventory === 'undefined') ? true : !!d.show_inventory;
            self.mode = (d.selection_mode === 'contiguous') ? 'contiguous' : 'scattered';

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
            self.renderList(d.periods || []);
            self.baseQuoteCalendarLoading = false;
            self.calc();
        }).fail(function(){
            if (requestId !== self._loadVersion) return;
            self.$list.html('<div class="gfcb-slot-loading">خطا در ارتباط با سرور</div>');
        });
    };

    PeriodWidget.prototype.renderList = function(periods){
        var self = this;

        this.periodData = {};
        this.orderList = [];
        this.allPeriods = periods || [];

        if (!periods.length){
            this.$nav.hide();
            this.$list.html('<div class="gfcb-slot-loading">دوره‌ای برای نمایش نیست.</div>');
            return;
        }

        // ذخیره‌ی داده‌ی همه‌ی دوره‌ها + استخراج کلیدهای ماه به‌ترتیب (برای حفظ انتخاب بین ماه‌ها).
        this.monthKeys = [];
        var seen = {};
        periods.forEach(function(p){
            self.periodData[p.anchor] = {
                label: p.label,
                available: numVal(p.available),
                soldout: !!p.soldout,
                disabled: !!p.disabled,
                customPrice: (p.custom_price === null || typeof p.custom_price === 'undefined') ? null : numVal(p.custom_price),
                customTiers: Array.isArray(p.custom_tiers) ? p.custom_tiers : [],
                tierAvailability: p.tier_availability || {}
            };
            self.orderList.push(p.anchor);
            var mk = p.jy + '-' + p.jm;
            if (!seen[mk]){ seen[mk] = true; self.monthKeys.push(mk); }
        });

        this.buildPages(periods);

        this.monthIndex = 0;
        this.renderCurrentMonth();
    };

    // ساخت صفحات ناوبری: ماهانه=گروه‌های ۶تایی، سایر=هر ماه یک صفحه.
    PeriodWidget.prototype.buildPages = function(periods){
        var self = this;
        this.pageAnchors = [];

        if (this.periodType === 'monthly'){
            var size = this.MONTHLY_PAGE_SIZE;
            for (var i = 0; i < periods.length; i += size){
                this.pageAnchors.push(periods.slice(i, i + size).map(function(p){ return p.anchor; }));
            }
        } else {
            var byMonth = {};
            this.monthKeys.forEach(function(mk){ byMonth[mk] = []; });
            periods.forEach(function(p){
                var mk = p.jy + '-' + p.jm;
                if (byMonth[mk]) byMonth[mk].push(p.anchor);
            });
            this.monthKeys.forEach(function(mk){ self.pageAnchors.push(byMonth[mk]); });
        }
    };

    // نام ماه شمسی از شماره‌ی ماه.
    PeriodWidget.prototype.persianMonthLabel = function(jm, jy){
        var names = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
        return (names[jm-1] || '') + ' ' + jy;
    };

    // رندر دوره‌های صفحه‌ی جاری + به‌روزرسانی نوار ناوبری. (انتخاب کاربر حفظ می‌شود.)
    PeriodWidget.prototype.renderCurrentMonth = function(){
        var self = this;
        var periods = this.allPeriods || [];
        var pageSet = {};
        (this.pageAnchors[this.monthIndex] || []).forEach(function(a){ pageSet[a] = true; });
        var html = '';

        periods.forEach(function(p){
            if (!pageSet[p.anchor]) return;

            var anchor = p.anchor;
            var disabled = !!p.disabled;
            var soldout = !!p.soldout;

            var cls = 'gfcb-period-card';
            if (disabled) cls += ' disabled';
            else if (soldout) cls += ' sold';

            var statusHtml = '';

            if (p.holiday){
                statusHtml = '<span class="gfcb-period-status official">' + esc(p.special_text ? p.special_text : 'تعطیل رسمی') + '</span>';
            } else if (soldout){
                statusHtml = '<span class="gfcb-period-status sold">تکمیل شده</span>';
            } else if (disabled){
                statusHtml = '<span class="gfcb-period-status dis">' + esc(p.special_text ? p.special_text : 'غیرفعال') + '</span>';
            } else if (self.showInv){
                var pAvail = availabilityForSelection(self.periodData[anchor], priceModeIsTiered(self.priceMode), self.tierInventoryMode, self.$tierPicker);
                statusHtml = '<span class="gfcb-period-status free" data-a="' + esc(anchor) + '">' + faNum(pAvail) + ' واحد آزاد</span>';
            } else {
                statusHtml = '<span class="gfcb-period-status free">آزاد</span>';
            }

            var priceHtml = '';

            if (!disabled){
                var pd = self.periodData[anchor];
                var pTiered = priceModeIsTiered(self.priceMode);

                if (pTiered){
                    var effP = effectiveCardPrice(pd, true, self.tiers, self.users, self.fixedPrice, selectedTierIndex(self.$tierPicker));
                    if (effP && effP.text){
                        var effPFull = (money && typeof effP.num !== 'undefined') ? money(effP.num) : effP.text;
                        priceHtml = '<span class="gfcb-period-price" data-a="' + esc(anchor) + '">' + effPFull + '</span>';
                    }
                } else if (pd.customPrice !== null){
                    priceHtml = '<span class="gfcb-period-price">' + money(pd.customPrice) + '</span>';
                } else {
                    priceHtml = '<span class="gfcb-period-price">' + money(self.fixedPrice) + '</span>';
                }
            }

            var noteHtml = '';

            // برچسب ویژه فقط وقتی توضیح دلخواه دارد (مثل تقویم روزانه).
            if (!disabled && !soldout){
                if (p.special_text){
                    var c = p.custom_color ? ' style="background:' + esc(p.custom_color) + ' !important;color:#fff !important;"' : '';
                    noteHtml = '<span class="gfcb-period-note"' + c + '>' + esc(p.special_text) + '</span>';
                    cls += ' has-note';
                }
            }

            // نشانگر جزئی تعطیلی مناسبتی هفته (جمعه محاسبه نشده).
            var holidayHtml = '';
            var hd = Number(p.holiday_days || 0);
            if (!disabled && hd > 0){
                holidayHtml = '<span class="gfcb-period-holiday">' + faNum(hd) + ' روز تعطیل رسمی</span>';
            }

            html += '<div class="' + cls + '" data-a="' + esc(anchor) + '">' +
                '<div class="gfcb-period-check"><span>✓</span></div>' +
                '<div class="gfcb-period-info">' +
                    '<div class="gfcb-period-label">' + esc(p.label) + '</div>' +
                    statusHtml +
                    priceHtml +
                    noteHtml +
                    holidayHtml +
                '</div>' +
            '</div>';
        });

        // برچسب صفحه و وضعیت دکمه‌های ناوبری.
        self.$navMonth.text(faNum(self.pageLabel(self.monthIndex)));
        if (self.pageAnchors.length > 1){ self.$nav.css('display', 'flex'); } else { self.$nav.css('display', 'none'); }
        self.$r.find('.gfcb-period-prev').toggleClass('gfcb-nav-off', self.monthIndex <= 0);
        self.$r.find('.gfcb-period-next').toggleClass('gfcb-nav-off', self.monthIndex >= self.pageAnchors.length - 1);

        self.$list.html(html || '<div class="gfcb-slot-loading">دوره‌ای در این صفحه نیست.</div>');
        self.paintSel();
    };

    // برچسب نوار ناوبری برای صفحه‌ی داده‌شده.
    PeriodWidget.prototype.pageLabel = function(pageIdx){
        var self = this;
        var anchors = this.pageAnchors[pageIdx] || [];

        // هفتگی/سایر: نام ماه (رفتار قبلی).
        if (this.periodType !== 'monthly'){
            var mk = this.monthKeys[pageIdx] || '';
            var parts = mk.split('-');
            return this.persianMonthLabel(Number(parts[1]), Number(parts[0]));
        }

        // ماهانه: بازه‌ی صفحه از روی period اول و آخر.
        var find = function(a){
            for (var i = 0; i < self.allPeriods.length; i++){
                if (self.allPeriods[i].anchor === a) return self.allPeriods[i];
            }
            return null;
        };
        var first = find(anchors[0]);
        var last = find(anchors[anchors.length - 1]);
        if (!first) return '';

        var names = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
        var fName = names[first.jm - 1] || '';
        if (!last || last.anchor === first.anchor){
            return fName + ' ' + first.jy;
        }
        var lName = names[last.jm - 1] || '';
        if (first.jy === last.jy){
            return fName + ' تا ' + lName + ' ' + first.jy;
        }
        return fName + ' ' + first.jy + ' تا ' + lName + ' ' + last.jy;
    };



    PeriodWidget.prototype.paintSel = function(){
        var self = this;

        this.$r.find('.gfcb-period-card').each(function(){
            var a = $(this).attr('data-a') || $(this).data('a');
            $(this).toggleClass('sel', self.sel.indexOf(a) >= 0);
        });
    };

    PeriodWidget.prototype.renderDiscountHint = function(){
        if (!this.$hint.length) return;

        var rules = this.discountRules;

        if (!rules || !rules.length){
            this.$hint.addClass('gfcb-hidden');
            return;
        }

        var unit = this.unitWord;
        var sorted = rules.slice().sort(function(a,b){
            return Number(a.min_days || 0) - Number(b.min_days || 0);
        });

        var html = '<span class="gfcb-dh-title">🎁 تخفیف رزرو چند ' + esc(unit) + 'ه:</span>';

        sorted.forEach(function(r){
            if (r && r.min_days && r.percent){
                html += '<span class="gfcb-dh-item">با ' + faNum(r.min_days) + ' ' + esc(unit) + '، ' + faNum(r.percent) + '٪ تخفیف</span>';
            }
        });

        this.$hint.html(html).removeClass('gfcb-hidden');
    };

    PeriodWidget.prototype.renderProgress = function(count){
        buildProgress(this.$r.find('.gfcb-progress').first(), this.discountRules, count, this.unitWord);
    };

    PeriodWidget.prototype.resetCoupon = GFCB.sharedResetCoupon;
    PeriodWidget.prototype.clearCoupon = GFCB.sharedClearCoupon;

    PeriodWidget.prototype.calc = function(){
        var tiered = priceModeIsTiered(this.priceMode);

        if (tiered){
            this.qty = 1;
            this.users = tierUsersFromPicker(this.$tierPicker, this.users);
        } else {
            this.qty = this.readQty();
            this.users = this.qty;
        }

        if (this.coupon && this.serverPricing && this.serverPricingKey !== GFCB.pricingSelectionKey(this)) {
            this.resetCoupon();
        }

        if (this.$qty.length) {
            this.$qty.text(faNum(this.qty));
        }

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
        
        this.sel.forEach(function(anchor){
            var d = self.periodData[anchor];
            if (!d || d.disabled || d.soldout) {
                insufficient.push(anchor);
                return;
            }

            var available = availabilityForSelection(d, tiered, self.tierInventoryMode, self.$tierPicker);

            if (available < need){
                insufficient.push(anchor);
            }

            if (tiered){
                var ptp = tierUnitPrice(self.tiers, d.customTiers, self.users, 0, selectedTierIndex(self.$tierPicker));
                subtotal += ptp;
                if (Array.isArray(d.customTiers) && d.customTiers.length){
                    customDays.push({ label: jalaliLabel(anchor), price: ptp });
                }
            } else {
                var unit = (d.customPrice !== null && typeof d.customPrice !== 'undefined') ? d.customPrice : self.fixedPrice;
                subtotal += numVal(unit) * self.qty;
            }
        });

        renderCustomPrices(this, customDays);

        this.renderProgress(this.sel.length);

        if (insufficient.length){
            GFCB.resolveBaseQuote(this, false);
            this.$summary.hide();
            if (this.$couponWrap.length) this.$couponWrap.hide();

            this.$msg.removeClass('ok').addClass('err').text('موجودی بعضی دوره‌های انتخاب‌شده کافی نیست.');

            this.setValue(0, { subtotal: 0, discount_percent: 0, discount_amount: 0, coupon_amount: 0, tax_amount: 0 });
            setNext(this.$nextStep, false);
            return;
        }

        var pct = discountPercent(this.sel.length, this.discountRules);
        var discAmt = Math.round(subtotal * pct) / 100;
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
        var taxAmt = taxEnabled() ? Math.round(taxable * taxPercent()) / 100 : 0;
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
        }

        this.setValue(total, data);
        this.syncSummary();
        this.$summary.show();
        if (this.$couponWrap.length) this.$couponWrap.show();

        var baseMsg = 'انتخاب شما ثبت شد. رزرو نهایی پس از پرداخت موفق و بر اساس اولویت زمان پرداخت قطعی می‌شود.';
        if (customDays && customDays.length){
            var parts = customDays.map(function(cd){ return cd.label + ': ' + money(cd.price); });
            baseMsg += ' — قیمت پله‌ای اختصاصی: ' + parts.join('، ');
        }
        this.$msg.removeClass('err').addClass('ok').text(baseMsg);

        setNext(
            this.$nextStep,
            GFCB.canContinueBooking(this, total)
        );
        this.scheduleHold();
    };

    PeriodWidget.prototype.syncSummary = function(){
        var self = this;
        var data = this.getPayload();
        var anchors = Array.isArray(data.anchors) ? data.anchors : [];

        this.$previewDays.html(
            anchors.slice().sort(function(a,b){
                var order = self.orderIndex();
                return (order[a] || 0) - (order[b] || 0);
            }).map(function(a){
                var pd = self.periodData[a];
                var label = (pd && pd.label) ? pd.label
                    : (self.$r.find('.gfcb-period-card[data-a="' + a + '"] .gfcb-period-label').text() || a);
                return '<span class="gfcb-preview-chip">' + esc(label) + '</span>';
            }).join('')
        );

        this.$days.text(faNum(anchors.length) + ' ' + this.unitWord);

        if (priceModeIsTiered(this.priceMode)){
            this.$qtyLbl.text(currentTierLabel(this.tiers, this.users, selectedTierIndex(this.$tierPicker)) || faNum(this.users) + ' نفر');
        } else {
            this.$qtyLbl.text(faNum(data.qty || this.qty) + ' نفر');
        }

        renderFinancialRows(this, data);
    };

    PeriodWidget.prototype.getPayload = function(){
        var data = safeJsonParse(this.$input.val(), {});
        data.total = numVal(data.total);
        data.subtotal = numVal(data.subtotal);
        data.discount_percent = numVal(data.discount_percent);
        data.discount_amount = numVal(data.discount_amount);
        data.coupon_amount = numVal(data.coupon_amount);
        data.tax_amount = numVal(data.tax_amount);
        return data;
    };

    PeriodWidget.prototype.refreshAvail = function(){
        var self = this;
        var tiered = priceModeIsTiered(self.priceMode);

        this.$r.find('.gfcb-period-status.free[data-a]').each(function(){
            var $b = $(this); var a = $b.attr('data-a'); var it = self.periodData[a];
            if (it){ $b.text(faNum(availabilityForSelection(it, tiered, self.tierInventoryMode, self.$tierPicker)) + ' واحد آزاد'); }
        });

        // قیمت هر دوره هم با پله‌ی انتخاب‌شده به‌روز شود
        if (tiered){
            this.$r.find('.gfcb-period-price[data-a]').each(function(){
                var $p = $(this); var a = $p.attr('data-a'); var it = self.periodData[a];
                if (!it) return;
                var eff = effectiveCardPrice(it, true, self.tiers, self.users, self.fixedPrice, selectedTierIndex(self.$tierPicker));
            if (eff && eff.text){
                var effFull = (typeof eff.num !== 'undefined' && money) ? money(eff.num) : eff.text;
                $p.text(effFull);
                }
            });
        }
    };

    PeriodWidget.prototype.setValue = function(total, extra){
        extra = extra || {};

        var tiered = priceModeIsTiered(this.priceMode);
        var users = tiered ? tierUsersFromPicker(this.$tierPicker, this.users) : this.qty;

        this.$input.val(JSON.stringify({
            calendar_id: this.cal,
            anchors: this.sel.slice(),
            qty: this.qty,
            users: users,
            tier_index: tiered ? selectedTierIndex(this.$tierPicker) : null,
            price_mode: this.priceMode,
            coupon: this.coupon || '',
            subtotal: numVal(extra.subtotal),
            discount_percent: numVal(extra.discount_percent),
            discount_amount: numVal(extra.discount_amount),
            coupon_amount: numVal(extra.coupon_amount),
            addons_total: numVal(extra.addons_total),
            addon_ids: collectAddonIds(this),
            addon_quantities: GFCB.collectAddonQuantities(this),
            addon_items: Array.isArray(extra.addon_items) ? extra.addon_items : collectAddonItems(this),
            tax_amount: numVal(extra.tax_amount),
            tax_percent: typeof extra.tax_percent !== 'undefined' ? numVal(extra.tax_percent) : taxPercent(),
            tax_enabled: typeof extra.tax_enabled !== 'undefined' ? !!extra.tax_enabled : taxEnabled(),
            total: numVal(total)
        })).trigger('change');
    };

    PeriodWidget.prototype.applyCoupon = function(){
        if (this.submitting) return;

        var self = this;
        var code = $.trim(this.$couponInput.val() || '');

        if (!code){
            this.$couponMsg.removeClass('ok').addClass('err').text('کد تخفیف را وارد کنید.');
            return;
        }

        if (!this.sel.length){
            this.$couponMsg.removeClass('ok').addClass('err').text('ابتدا دوره‌ها را انتخاب کنید.');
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

        $.post(ajaxUrl(), $.extend({}, buildBookingData(this), {
            action: 'gfcb_apply_coupon',
            nonce: nonce(),
            calendar_id: this.cal,
            coupon: code
        })).done(function(res){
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

    PeriodWidget.prototype.scheduleHold = GFCB.sharedScheduleHold;



    PeriodWidget.prototype.gotoStep = function(n){
        gotoStepCommon(this, n, this.syncSummary.bind(this));
    };

    PeriodWidget.prototype.submitForm = function(){
        submitReservation(
            this,
            'ابتدا حداقل یک دوره انتخاب کنید.'
        );
    };

    /* ============================================================
     *  Init
     * ============================================================ */
    GFCB.widgets.period = PeriodWidget;
})(jQuery);