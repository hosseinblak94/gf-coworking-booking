/* GFCB Front v5.2 — ماژولار (core). */
(function ($) {
    'use strict';
    window.GFCB = window.GFCB || {};
    window.GFCB.widgets = window.GFCB.widgets || {};
    var GFCB = window.GFCB;
    'use strict';

    var faDigits = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    var faMap = {'۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'};

    function faNum(x){
        return String(x == null ? '' : x).replace(/\d/g, function(d){ return faDigits[d]; });
    }

    function enNum(x){
        return String(x == null ? '' : x).replace(/[۰-۹٠-٩]/g, function(ch){ return faMap[ch] || ch; });
    }



    function numVal(x){
        if (typeof x === 'number') {
            return Number.isFinite(x)
                ? x
                : 0;
        }

        var normalized = enNum(x)
            .trim()
            .replace(/[٬،,\s]/g, '')
            .replace(/٫/g, '.');

        /*
         * پشتیبانی از:
         *
         * 1,000,000
         * ۱٬۰۰۰٬۰۰۰
         * 1000000.25
         * 1.0E+16
         */
        var match = normalized.match(
            /[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/
        );

        if (!match) {
            return 0;
        }

        var value = Number(
            match[0]
        );

        return Number.isFinite(value)
            ? value
            : 0;
    }

    function readQtyFrom($el, fallback){
        var def = Math.max(1, parseInt(fallback, 10) || 1);
        if (!$el || !$el.length) return def;
        var raw = ($el.is('input, textarea, select')) ? $el.val() : $el.text();
        var n = Math.floor(numVal(raw));
        if (!n || n < 1) return def;
        return Math.min(n, 50);
    }

    function esc(x){
        return $('<div>').text(x == null ? '' : x).html();
    }

    function money(n){
        return faNum(Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })) + ' تومان';
    }

    // نمایش کوتاه قیمت برای سلول تقویم: هزارها حذف و «ت» جایگزین می‌شود.
    // مثال: 50000 → «۵۰ ت»، 2000 → «۲ ت»، 1500 → «۱٫۵ ت».
    function moneyShort(n){
        var v = Number(n || 0);
        if (v <= 0) { return faNum('0') + ' ت'; }
        var k = v / 1000;
        var s = (k % 1 === 0) ? String(k) : String(Math.round(k * 10) / 10).replace('.', '٫');
        return faNum(s) + ' ت';
    }

    function ajaxUrl(){
        return (typeof gfcb_front !== 'undefined' && gfcb_front.ajaxUrl) ? gfcb_front.ajaxUrl : '/wp-admin/admin-ajax.php';
    }

    function nonce(){
        return (typeof gfcb_front !== 'undefined' && gfcb_front.nonce) ? gfcb_front.nonce : '';
    }

    function taxEnabled(){
        return (typeof gfcb_front !== 'undefined' && !!gfcb_front.taxEnabled);
    }

    function taxPercent(){
        return (typeof gfcb_front !== 'undefined' && gfcb_front.taxPercent) ? Number(gfcb_front.taxPercent) : 0;
    }

    function priceModeIsTiered(mode){
        return String(mode || 'fixed') === 'tiered';
    }

    function normalizeTiers(tiers){
        if (!Array.isArray(tiers)) return [];

        return tiers.map(function(t, i){
            return {
                index: Number(typeof t.index !== 'undefined' ? t.index : i),
                min: Number(t.min || 0),
                max: Number(t.max || 0),
                price: numVal(t.price || 0),
                inventory: (typeof t.inventory === 'undefined' || t.inventory === null || t.inventory === '') ? null : Number(t.inventory),
                label: t.label || (faNum(t.min) + ' تا ' + faNum(t.max) + ' نفر'),
                price_label: t.price_label || money(t.price || 0)
            };
        }).filter(function(t){
            return t.min > 0 && t.max >= t.min;
        });
    }

    function renderTierOptions($picker, tiers){
        tiers = normalizeTiers(tiers);
        var html = '';

        tiers.forEach(function(t){
            html += '<option value="' + esc(t.min) + '" data-index="' + esc(t.index) + '" data-price="' + esc(t.price) + '">' +
                esc(t.label) + ' — قیمت پایه: ' + esc(money(t.price)) +
            '</option>';
        });

        var previousValue = $picker.val();
        $picker.html(html);

        if (
            previousValue !== null
            && typeof previousValue !== 'undefined'
        ) {
            $picker.val(String(previousValue));
        }

        if ($picker.val() === null && tiers.length) {
            $picker.val(String(tiers[0].min));
        }
    }

    function tierUsersFromPicker($picker, fallback){
        var v = Number($picker && $picker.length ? $picker.val() : fallback);
        return v > 0 ? v : 1;
    }

    function selectedTierIndex($picker){
        if (!$picker || !$picker.length) return 0;
        var idx = Number($picker.find('option:selected').data('index'));
        return isNaN(idx) ? 0 : idx;
    }

    function currentTierLabel(tiers, users, tierIndex){
        tiers = normalizeTiers(tiers);
        users = Number(users || 1);

        if (typeof tierIndex !== 'undefined' && tierIndex !== null){
            for (var k = 0; k < tiers.length; k++){
                if (tiers[k].index === Number(tierIndex)){ return tiers[k].label; }
            }
        }

        for (var i = 0; i < tiers.length; i++){
            if (users >= tiers[i].min && users <= tiers[i].max) {
                return tiers[i].label;
            }
        }

        return '';
    }

    function tierUnitPrice(globalTiers, customTiers, users, fallback, tierIndex){
        users = Number(users || 1);
        globalTiers = normalizeTiers(globalTiers);

        var gsel = null;
        if (typeof tierIndex !== 'undefined' && tierIndex !== null){
            for (var a = 0; a < globalTiers.length; a++){
                if (globalTiers[a].index === Number(tierIndex)){ gsel = globalTiers[a]; break; }
            }
        }
        if (!gsel){
            for (var b = 0; b < globalTiers.length; b++){
                if (users >= globalTiers[b].min && users <= globalTiers[b].max){ gsel = globalTiers[b]; break; }
            }
        }

        if (Array.isArray(customTiers) && customTiers.length){
            if (gsel){
                for (var i = 0; i < customTiers.length; i++){
                    var ct = customTiers[i];
                    if (Number(ct.min) === gsel.min && Number(ct.max) === gsel.max){
                        // اگر پله‌ی custom قیمت ندارد (فقط موجودی override شده)، به قیمت پله‌ی اصلی برگرد.
                        if (ct.price === null || typeof ct.price === 'undefined' || ct.price === ''){
                            return numVal(gsel.price);
                        }
                        return numVal(ct.price);
                    }
                }
            }
            if (gsel){ return numVal(gsel.price); }
            return 0;
        }

        if (gsel){ return numVal(gsel.price); }

        return numVal(fallback);
    }
    
    
    // برچسب قیمت مؤثر یک کارت (روز/دوره) بر اساس حالت و پله‌ی انتخاب‌شده.
    // اولویت tiered: قیمت پله‌ای کاستوم روز → قیمت پله‌ی سراسری.
    // اولویت fixed: قیمت کاستوم روز → قیمت پایه.
    // خروجی: { text: '۳۴۵ تومان', custom: true|false } یا null اگر نامعتبر.
    function effectiveCardPrice(
        item,
        tiered,
        globalTiers,
        users,
        fallback,
        tierIndex
    ){
        if (!item){
            return null;
        }

        var percent = Math.max(
            0,
            Math.min(100, numVal(item.timeDiscountPercent))
        );

        var formatPrice = function(amount, custom){
            var before = numVal(amount);
            var after = before;

            if (percent > 0){
                before = Math.round(before * 100) / 100;

                var discount = Math.round(
                    before * percent
                ) / 100;

                after = Math.round(
                    Math.max(0, before - discount) * 100
                ) / 100;
            }

            return {
                text: money(after),
                num: after,
                custom: !!custom || percent > 0
            };
        };

        if (tiered){
            var customTiers = Array.isArray(item.customTiers)
                ? item.customTiers
                : [];

            var hasCustom = customTiers.length > 0;

            var resolvedTiers = customTiers.filter(function(tier){
                return (
                    typeof tier.valid === 'boolean'
                    && typeof tier.custom === 'boolean'
                );
            });

            if (resolvedTiers.length){
                var hasIndex = (
                    typeof tierIndex !== 'undefined'
                    && tierIndex !== null
                );

                var matched = resolvedTiers.filter(function(tier){
                    if (hasIndex){
                        return Number(tier.index)
                            === Number(tierIndex);
                    }

                    return (
                        Number(users) >= Number(tier.min)
                        && Number(users) <= Number(tier.max)
                    );
                })[0];

                if (!matched || !matched.valid){
                    return null;
                }

                hasCustom = matched.custom;
            }

            var tp = tierUnitPrice(
                globalTiers,
                customTiers,
                users,
                fallback,
                tierIndex
            );

            if (
                tp === null
                || typeof tp === 'undefined'
            ){
                return null;
            }

            return formatPrice(tp, hasCustom);
        }

        var base = numVal(item.price);

        var isCustom = (
            !!item.is_special
            || !!item.isSpecial
            || !!item.hasCustomPrice
            || (
                typeof item.custom_price !== 'undefined'
                && item.custom_price !== null
            )
        );

        return formatPrice(base, isCustom);
    }

    function availabilityForSelection(item, tiered, tierInvMode, $picker){
        if (!item) return 0;

        // در حالت پله‌ای، موجودیِ مؤثرِ پله‌ی انتخاب‌شده نمایش داده می‌شود
        // (چه shared چه per_tier)؛ سرور tierAvailability را برای هر پله می‌فرستد.
        if (tiered && item.tierAvailability) {
            var idx = selectedTierIndex($picker);
            if (typeof item.tierAvailability[idx] !== 'undefined') {
                return Number(item.tierAvailability[idx]) || 0;
            }
        }

        return Number(item.available || 0);
    }

    function showModeControls($root, mode){
        var tiered = priceModeIsTiered(mode);

        $root.find('.gfcb-persons')
            .toggleClass('gfcb-hidden', tiered)
            .css('display', tiered ? 'none' : '');

        $root.find('.gfcb-tier-select')
            .toggleClass('gfcb-hidden', !tiered)
            .css('display', tiered ? '' : 'none');

        $root.find('.gfcb-default-price')
            .toggleClass('gfcb-hidden', tiered)
            .css('display', tiered ? 'none' : '');
    }

    // در حالت پله‌ای، «قیمت هر روز» به قیمت پله‌ی انتخاب‌شده تغییر می‌کند.
    // منبع حقیقت: tier_index (سازگار با پله‌های هم‌پوشان)، سپس fallback به تعداد نفر.
    function updateModePrice(obj){
        if (!obj.$dp || !obj.$dp.length) return;
        if (!priceModeIsTiered(obj.priceMode)) return;
        var tiers = normalizeTiers(obj.tiers);
        var idx = selectedTierIndex(obj.$tierPicker);
        var t = null;
        for (var k = 0; k < tiers.length; k++){
            if (tiers[k].index === Number(idx)){ t = tiers[k]; break; }
        }
        if (!t){
            for (var i = 0; i < tiers.length; i++){
                if (obj.users >= tiers[i].min && obj.users <= tiers[i].max){ t = tiers[i]; break; }
            }
        }
        if (t){ obj.$dp.text(money(t.price)); }
    }

    function buildProgress($box, rules, count, unitWord){
        rules = (rules || []).filter(function(r){
            return r && Number(r.min_days) > 0 && Number(r.percent) > 0;
        }).sort(function(a, b){
            return Number(a.min_days) - Number(b.min_days);
        });

        $box.removeClass('tier-0 tier-1 tier-2 tier-3 tier-max');

        if (!rules.length || count <= 0){
            $box.hide();
            return;
        }

        var next = null;
        var nextIdx = -1;

        for (var i = 0; i < rules.length; i++){
            if (count < Number(rules[i].min_days)){
                next = rules[i];
                nextIdx = i;
                break;
            }
        }

        var maxDays = Number(rules[rules.length - 1].min_days);
        var pctFill = Math.min(100, Math.round(count / maxDays * 100));

        var text;
        var tierClass;

        if (next){
            var remain = Number(next.min_days) - count;
            text = 'فقط ' + faNum(remain) + ' ' + unitWord + ' دیگر تا ' + faNum(next.percent) + '٪ تخفیف!';
            tierClass = 'tier-' + Math.min(3, nextIdx);
        } else {
            text = '🎉 بیشترین تخفیف را گرفتید!';
            tierClass = 'tier-max';
        }

        $box.addClass(tierClass).html(
            '<div class="gfcb-progress-text">' + text + '</div>' +
            '<div class="gfcb-progress-bar"><div class="gfcb-progress-fill" style="width:' + pctFill + '%"></div></div>'
        ).show();
    }

    function discountPercent(count, rules){
        rules = (rules || []).filter(function(r){
            return r && Number(r.min_days) > 0 && Number(r.percent) > 0;
        }).sort(function(a, b){
            return Number(b.min_days) - Number(a.min_days);
        });

        for (var i = 0; i < rules.length; i++){
            if (count >= Number(rules[i].min_days)) {
                return Number(rules[i].percent) || 0;
            }
        }

        return 0;
    }

    function g2j(gy, gm, gd){
        var g_d_m = [0,31,59,90,120,151,181,212,243,273,304,334];
        var gy2 = (gm > 2) ? (gy + 1) : gy;
        var days = 355666 + (365 * gy) + Math.floor((gy2 + 3) / 4) - Math.floor((gy2 + 99) / 100) + Math.floor((gy2 + 399) / 400) + gd + g_d_m[gm - 1];

        var jy = -1595 + (33 * Math.floor(days / 12053));
        days %= 12053;

        jy += 4 * Math.floor(days / 1461);
        days %= 1461;

        if (days > 365){
            jy += Math.floor((days - 1) / 365);
            days = (days - 1) % 365;
        }

        var jm;
        var jd;

        if (days < 186){
            jm = 1 + Math.floor(days / 31);
            jd = 1 + (days % 31);
        } else {
            jm = 7 + Math.floor((days - 186) / 30);
            jd = 1 + ((days - 186) % 30);
        }

        return [jy, jm, jd];
    }

    function jalaliLabel(gdate){
        var p = String(gdate || '').split('-');

        if (p.length !== 3) return gdate;

        var j = g2j(parseInt(p[0], 10), parseInt(p[1], 10), parseInt(p[2], 10));

        return faNum(j[0] + '/' + j[1] + '/' + j[2]);
    }

    function slotLabel(gdate, slot){
        return jalaliLabel(gdate) + ' ' + faNum(String(slot || '').substring(0, 5));
    }

    function safeJsonParse(raw, fallback){
        try {
            return JSON.parse(raw || '');
        } catch(e) {
            return fallback;
        }
    }

    /* ============================================================
     *  Base helpers
     * ============================================================ */

    function cacheCommon(obj){
        var r = obj.$r;

        obj.$payBtn = r.find('.gfcb-pay-btn');
        obj.$qty = r.find('.gfcb-qty');
        obj.$dp = r.find('.gfcb-dp');
        obj.$hint = r.find('.gfcb-discount-hint');
        obj.$progress = r.find('.gfcb-progress');
        obj.$summary = r.find('.gfcb-summary');
        obj.$previewDays = r.find('.gfcb-preview-days');
        obj.$days = r.find('.gfcb-days');
        obj.$qtyLbl = r.find('.gfcb-qty-lbl');
        obj.$sub = r.find('.gfcb-sub');
        obj.$disc = r.find('.gfcb-disc');
        obj.$discRow = r.find('.gfcb-disc-row');
        obj.$discLabel = r.find('.gfcb-disc-label');
        obj.$couponWrap = r.find('.gfcb-coupon');
        obj.$couponInput = r.find('.gfcb-coupon-input');
        obj.$couponApply = r.find('.gfcb-coupon-apply');
        obj.$couponMsg = r.find('.gfcb-coupon-msg');
        obj.$couponApplied = r.find('.gfcb-coupon-applied');
        obj.$couponAppliedCode = r.find('.gfcb-coupon-applied .code');
        obj.$couponClear = r.find('.gfcb-coupon-clear');
        obj.$couponRow = r.find('.gfcb-coupon-row');
        obj.$couponAmt = r.find('.gfcb-coupon-amt');
        obj.$couponRowLabel = r.find('.gfcb-coupon-row-label');
        obj.$creditSelect = r.find('.gfcb-credit-select');
        obj.$creditMessage = r.find('.gfcb-credit-message');
        obj.$creditAllocation = r.find('.gfcb-credit-allocation');
        obj.$creditRow = r.find('.gfcb-credit-row');
        obj.$creditAmt = r.find('.gfcb-credit-amt');
        obj.$useWallet = r.find('.gfcb-use-wallet');
        obj.$walletRow = r.find('.gfcb-wallet-row');
        obj.$walletAmt = r.find('.gfcb-wallet-amt');
        obj.$taxRow = r.find('.gfcb-tax-row');
        obj.$taxLabel = r.find('.gfcb-tax-row-label');
        obj.$taxAmt = r.find('.gfcb-tax-amt');
        obj.$total = r.find('.gfcb-total');
        obj.$msg = r.find('.gfcb-step-calendar .gfcb-msg');
        obj.$msg2 = r.find('.gfcb-msg-2');
        obj.$input = r.find('.gfcb-input');
        obj.$step1 = r.find('.gfcb-step-calendar');
        obj.$step2 = r.find('.gfcb-step-confirm');
        obj.$stepDots = r.find('.gfcb-step-dot');
        obj.$nextStep = r.find('.gfcb-next-step');
        obj.$backStep = r.find('.gfcb-back-step');
        obj.$tierSelect = r.find('.gfcb-tier-select');
        obj.$tierPicker = r.find('.gfcb-tier-picker');
        obj.$customPrices = r.find('.gfcb-custom-prices');
        obj.$addonsBox = r.find('.gfcb-addons-box');
        obj.$addonRow = r.find('.gfcb-addon-row');
        obj.$addonAmt = r.find('.gfcb-addon-amt');
    }

    function customPriceTitle(obj){
        if (obj && obj.periodType === 'monthly') {
            return 'قیمت اختصاصی ماه‌های انتخابی';
        }

        if (obj && obj.periodType === 'weekly') {
            return 'قیمت اختصاصی هفته‌های انتخابی';
        }

        if (obj && obj.$r && obj.$r.hasClass('gfcb-widget-hourly')) {
            return 'قیمت اختصاصی ساعت‌های انتخابی';
        }

        return 'قیمت اختصاصی روزهای انتخابی';
    }

    function renderCustomPrices(obj, customDays){
        if (!obj.$customPrices || !obj.$customPrices.length) return;

        if (!customDays || !customDays.length){
            obj.$customPrices.hide().empty();
            return;
        }

        var rows = customDays.map(function(cd){
            return '<div class="gfcb-cp-row">' +
                '<span class="gfcb-cp-label">' + esc(cd.label) + '</span>' +
                '<span class="gfcb-cp-price">' + esc(money(cd.price)) + '</span>' +
            '</div>';
        }).join('');

        obj.$customPrices.html(
            '<div class="gfcb-cp-title">' + esc(customPriceTitle(obj)) + '</div>' + rows
        ).show();
    }


    function gotoStepCommon(obj, n, syncFn){
        // n===2 یعنی «جلو» از استپ فعلی؛ n===1 یعنی «عقب».
        if (n === 2){
            gfcbGoNext(obj);
            if (typeof syncFn === 'function'){ syncFn(); setTimeout(syncFn, 50); }
            return;
        }
        if (n === 1){
            gfcbGoPrev(obj);
            return;
        }
        gfcbShowStep(obj, 'confirm');
    }

    /* ناوبری چندمرحله‌ای (فاز C) */
    function gfcbSteps(obj){
        var order = [];
        obj.$r.find('> .gfcb-step').each(function(){
            var $s = $(this);
            var explicit = $s.attr('data-step-name');
            if (explicit) order.push(explicit);
            else if ($s.hasClass('gfcb-step-info')) order.push('info');
            else if ($s.hasClass('gfcb-step-calendar')) order.push('calendar');
            else if ($s.hasClass('gfcb-step-confirm')) order.push('confirm');
        });
        return order;
    }
    function gfcbStepEl(obj, name){
        var $explicit = obj.$r.find('> .gfcb-step[data-step-name="'+name+'"]');
        if ($explicit.length) return $explicit;
        if (name === 'info')    return obj.$r.find('.gfcb-step-info').first();
        if (name === 'confirm') return obj.$r.find('.gfcb-step-confirm');
        return obj.$r.find('.gfcb-step-calendar');
    }
    // اسکرول نرم و مطمئن به بالای یک عنصر (به‌جای scrollIntoView که گاهی وسط می‌پرد).
    function gfcbScrollToEl($el, offset){
        try {
            var el = ($el && $el.length) ? $el[0] : $el;
            if (!el || !el.getBoundingClientRect) return;
            offset = (typeof offset === 'number') ? offset : 20;
            // در فریم بعد اجرا می‌شود تا layout پس از تغییر DOM نهایی شده باشد.
            window.requestAnimationFrame(function(){
                var rect = el.getBoundingClientRect();
                var top = rect.top + (window.pageYOffset || document.documentElement.scrollTop || 0) - offset;
                if (top < 0) top = 0;
                window.scrollTo({ top: top, behavior: 'smooth' });
            });
        } catch(e){}
    }

    function gfcbShowStep(obj, name){
        obj.$r.find('> .gfcb-step').removeClass('active');
        gfcbStepEl(obj, name).addClass('active');
        obj.currentStepName = name;
        var order = gfcbSteps(obj);
        var idx = order.indexOf(name);
        var $activeStep = null;
        obj.$r.find('.gfcb-stepbar-item').each(function(){
            var si = Number($(this).data('step-index')) - 1;
            var isActive = si === idx;
            $(this).toggleClass('active', isActive).toggleClass('done', si < idx);
            if (isActive) { $activeStep = $(this); }
        });

        // در RTL، scrollLeft قابل اتکا نیست؛ مرحله فعال را مستقیم وسط دید می‌آوریم.
        if ($activeStep && $activeStep.length && $activeStep.get(0).scrollIntoView){
            setTimeout(function(){
                try {
                    $activeStep.get(0).scrollIntoView({
                        behavior: 'smooth',
                        block: 'nearest',
                        inline: 'center'
                    });
                } catch(e) {
                    $activeStep.get(0).scrollIntoView();
                }
            }, 80);
        }

        // دکمه‌ی بازگشتِ همین مرحله فقط وقتی نمایش داده شود که مرحله‌ی قبلی وجود داشته باشد.
        // شامل هم مرحله‌ی تقویم (gfcb-cal-back) و هم مراحل اطلاعات (gfcb-info-back).
        var $cur = gfcbStepEl(obj, name);
        var $back = $cur.find('.gfcb-cal-back, .gfcb-info-back');
        if ($back.length){
            $back.toggleClass('gfcb-hidden', idx <= 0);
        }

        // اگر این ویجت ساعتی است و مرحله‌ی تقویم تازه visible شده،
        // روز فعال را دوباره paint/scroll کن؛ چون هنگام init ممکن است تقویم hidden بوده باشد.
        if (obj && obj.$r && obj.$r.hasClass('gfcb-widget-hourly') && typeof obj.renderActiveDay === 'function' && $cur.hasClass('gfcb-step-calendar')){
            setTimeout(function(){
                try { obj.renderActiveDay(); } catch(e){}
            }, 180);
        }

        // اسکرول به ابتدای ویجت (بالای همان بخش) پس از تغییر مرحله.
        gfcbScrollToEl(obj.$r, 24);
    }
    /* ==========================================================
       ناوبری پویای صفحه‌بندی (فاز ۲-ب)
       ========================================================== */

    function gfcbStepIsCalendar(obj, name){
        var $el = gfcbStepEl(obj, name);
        return $el.hasClass('gfcb-step-calendar');
    }

    function gfcbValidateStep(obj, name){
        var $el = gfcbStepEl(obj, name);

        var calendar = $el.hasClass(
            'gfcb-step-calendar'
        );

        var info = $el.hasClass(
            'gfcb-step-info'
        );

        if (!calendar && !info) {
            return true;
        }

        var $message = $el.find(
            calendar
                ? '.gfcb-msg'
                : '.gfcb-msg-info'
        ).first();

        if (calendar) {
            try {
                if (
                    typeof obj.calc === 'function'
                ) {
                    obj.calc();
                }

                var payload = typeof obj.getPayload === 'function'
                    ? obj.getPayload()
                    : {total: 0};

                if (
                    !canContinueBooking(
                        obj,
                        payload.total
                    )
                ) {
                    $message
                        .removeClass('ok')
                        .addClass('err')
                        .text(
                            'ابتدا زمان معتبر رزرو را انتخاب کنید.'
                        );

                    return false;
                }
            } catch (error) {
                $message
                    .removeClass('ok')
                    .addClass('err')
                    .text(
                        'بررسی انتخاب رزرو انجام نشد؛ دوباره تلاش کنید.'
                    );

                return false;
            }
        }

        if (!gfcbValidateInfo(obj, $el)) {
            $message
                .removeClass('ok')
                .addClass('err')
                .text(
                    'لطفاً فیلدهای الزامی همین مرحله را کامل کنید.'
                );

            return false;
        }

        var otpOk = true;

        $el.find('.gfcb-otp').each(function () {
            var $otp = $(this);
            var $row = $otp.closest('.gfcb-cf-row');

            if ($row.hasClass('gfcb-cf-hidden')) return;

            var mobile = String(
                $otp.find('.gfcb-otp-mobile').val() || ''
            ).trim();

            var required = $otp.find(
                '.gfcb-otp-mobile[data-required="1"]'
            ).length > 0;

            if (
                (required || mobile !== '')
                && (
                    $otp.attr('data-verified') !== '1'
                    || !String(
                        $otp.find('.gfcb-otp-token').val() || ''
                    ).trim()
                )
            ) {
                otpOk = false;
            }
        });

        if (!otpOk) {
            $message
                .removeClass('ok')
                .addClass('err')
                .text(
                    'لطفاً شماره تلفن همین مرحله را با کد تأیید کنید.'
                );

            return false;
        }

        if (info) {
            $message
                .removeClass('err')
                .text('');
        }

        return true;
    }

    function gfcbGoNext(obj){
        var order = gfcbSteps(obj);
        var cur = obj.currentStepName || order[0];
        var idx = order.indexOf(cur);
        if (idx === -1) idx = 0;

        if (!gfcbValidateStep(obj, cur)) return;

        var next = order[idx + 1];
        if (!next) return;

        if (next === 'confirm'){
            obj.step = 2;
            gfcbShowStep(obj, 'confirm');
            if (typeof obj.syncSummary === 'function'){
                obj.syncSummary();
                setTimeout(function(){ obj.syncSummary(); }, 50);
            }
            return;
        }

        obj.step = gfcbStepIsCalendar(obj, next) ? 1 : obj.step;
        gfcbShowStep(obj, next);
    }

    function gfcbGoPrev(obj){
        var order = gfcbSteps(obj);
        var cur = obj.currentStepName || order[0];
        var idx = order.indexOf(cur);
        if (idx <= 0) return;
        var prev = order[idx - 1];
        obj.step = gfcbStepIsCalendar(obj, prev) ? 1 : obj.step;
        gfcbShowStep(obj, prev);
    }
    function gfcbValidateInfo(obj, $scope){
        var ok = true;
        $scope = ($scope && $scope.length)
            ? $scope
            : obj.$r.find('.gfcb-step-info');

        $scope.find('.gfcb-cf-row').each(function(){
            var $row = $(this);
            var $err = $row.find('.gfcb-cf-error');
            $err.text('');

            if ($row.hasClass('gfcb-cf-hidden')) return;

            var type = String($row.attr('data-type') || '');
            var req = $row.find('[data-required="1"]').length > 0;
            var filled = false;

            if (type === 'file') {
                if ($row.find('.gfcb-cf-file-item.is-error').length) {
                    $err.text('فایل ناموفق را حذف کنید یا دوباره بارگذاری کنید.');
                    ok = false;
                    return;
                }

                if ($row.find('.gfcb-cf-file-item.is-uploading').length) {
                    $err.text('تا پایان بارگذاری فایل‌ها صبر کنید.');
                    ok = false;
                    return;
                }

                filled = $row.find('.gfcb-cf-file-token').filter(function(){
                    return String($(this).val() || '').trim() !== '';
                }).length > 0;

            } else if (type === 'address') {
                filled = true;

                $row.find('.gfcb-cf-input[data-required="1"]').each(function(){
                    if (!String($(this).val() || '').trim()) {
                        filled = false;
                    }
                });

            } else if ($row.find('input[type="checkbox"]').length) {
                filled = $row.find('input[type="checkbox"]:checked').length > 0;

            } else if ($row.find('input[type="radio"]').length) {
                filled = $row.find('input[type="radio"]:checked').length > 0;

            } else {
                filled = String(
                    $row.find('.gfcb-cf-input').first().val() || ''
                ).trim() !== '';
            }

            if (type === 'national') {
                var national = enNum(
                    $row.find('.gfcb-cf-input').first().val() || ''
                ).trim();

                if (national) {
                    var nationalValid = /^[0-9]{10}$/.test(national)
                        && !/^([0-9])\1{9}$/.test(national);

                    if (nationalValid) {
                        var sum = 0;

                        for (var i = 0; i < 9; i++) {
                            sum += Number(national[i]) * (10 - i);
                        }

                        var remainder = sum % 11;

                        nationalValid = Number(national[9]) === (
                            remainder < 2
                                ? remainder
                                : 11 - remainder
                        );
                    }

                    if (!nationalValid) {
                        $err.text('کد ملی معتبر نیست؛ ۱۰ رقم و رقم کنترل آن را بررسی کنید.');
                        ok = false;
                        return;
                    }
                }
            }

            if (type === 'address') {
                var postcode = enNum(
                    $row.find('.gfcb-cf-addr-postcode').val() || ''
                ).trim();

                if (
                    postcode
                    && (
                        !/^[0-9]{10}$/.test(postcode)
                        || /^([0-9])\1{9}$/.test(postcode)
                    )
                ) {
                    $err.text('کد پستی باید ۱۰ رقم باشد و تمام ارقام آن یکسان نباشند.');
                    ok = false;
                    return;
                }
            }

            if (type === 'phone_verified' && filled) {
                var $otp = $row.find('.gfcb-otp').first();

                if (
                    $otp.attr('data-verified') !== '1'
                    || !String(
                        $otp.find('.gfcb-otp-token').val() || ''
                    ).trim()
                ) {
                    $err.text('شماره همراه را با کد پیامکی تأیید کنید.');
                    ok = false;
                    return;
                }
            }

            if (req && !filled) {
                $err.text('این فیلد را کامل کنید.');
                ok = false;
            }
        });

        return ok;
    }
    function gfcbBindInfoNav(obj){
        var order = gfcbSteps(obj);

        obj.$r.find('.gfcb-step-info').each(function(){
            var $info = $(this);

            $info.find('.gfcb-info-next').off('click.gfcbInfo').on('click.gfcbInfo', function(e){
                e.preventDefault();
                gfcbGoNext(obj);
            });

            $info.find('.gfcb-info-back').off('click.gfcbInfo').on('click.gfcbInfo', function(e){
                e.preventDefault();
                gfcbGoPrev(obj);
            });
        });

        // دکمه‌ی بازگشتِ مرحله‌ی تقویم (وقتی تقویم بعد از یک صفحه‌ی فیلد قرار گرفته) → مرحله‌ی قبل.
        obj.$r.find('.gfcb-cal-back').off('click.gfcbCalBack').on('click.gfcbCalBack', function(e){
            e.preventDefault();
            gfcbGoPrev(obj);
        });

        // نمایش اولین استپ در ترتیب.
        if (order.length){
            gfcbShowStep(obj, order[0]);
            obj.currentStepName = order[0];
        }
    }

    function setNext($btn, enabled){
        $btn.prop('disabled', !enabled)
            .toggleClass('disabled', !enabled)
            .attr(
                'aria-disabled',
                enabled ? 'false' : 'true'
            );
    }

    function canContinueBooking(obj, total) {
        if (
            !obj ||
            !Array.isArray(obj.sel) ||
            !obj.sel.length
        ) {
            return false;
        }

        var addonError = addonSelectionError(obj);
        if (addonError) {
            if (obj.$msg) obj.$msg.removeClass('ok').addClass('err').text(addonError);
            return false;
        }

        var amount = Number(total);

        if (
            !Number.isFinite(amount) ||
            amount < 0
        ) {
            return false;
        }

        if (GFCB.usesBaseQuote(obj)) {
            return GFCB.hasCurrentBaseQuote(obj)
                && !obj.creditQuotePending;
        }

        if (amount > 0) {
            return true;
        }

        return !!(obj.coupon || obj.couponCode) &&
            typeof obj.serverTotal === 'number' &&
            Number.isFinite(obj.serverTotal) &&
            obj.serverTotal === 0 &&
            Number(obj.couponAmount) > 0;
    }

    GFCB.canContinueBooking = canContinueBooking;


    /* ==========================================================
       پاک‌سازی پیش‌نویس قدیمیِ بدون تفکیک کاربر و ساختار فیلد
       ========================================================== */
    
    (function(){
        $('.gfcb-widget').each(function(){
            var cid = $(this).attr('data-calendar-id') || '0';

            try {
                window.localStorage.removeItem('gfcb_draft_' + cid);
            } catch (error) {
                return;
            }
        });
    })();

    /* ============================================================
     *  ثبت سفارش و انتقال به درگاه
     * ============================================================ */
    function collectCustomFields(obj){
        var OB = String.fromCharCode(91); // '['
        var CB = String.fromCharCode(93); // ']'

        // استخراج بخش‌های داخل براکت از name="gfcb_cf[key]" یا "gfcb_cf[key][sub]"
        function parseName(name){
            if (name.indexOf('gfcb_cf' + OB) !== 0) return null;
            var rest = name.slice(('gfcb_cf').length); // "[key]" یا "[key][sub]"
            var parts = [];
            var i = 0;
            while (i < rest.length){
                if (rest.charAt(i) !== OB) break;
                var end = rest.indexOf(CB, i + 1);
                if (end < 0) break;
                parts.push(rest.slice(i + 1, end));
                i = end + 1;
            }
            return parts.length ? parts : null;
        }

        var data = {};
        obj.$r.find('.gfcb-custom-fields .gfcb-cf-input, .gfcb-custom-fields .gfcb-addr-select, .gfcb-custom-fields .gfcb-otp-token').each(function(){
            var $i = $(this);
            var name = $i.attr('name') || '';
            var parts = parseName(name);
            if (!parts) return;

            // چک‌باکس/رادیو: فقط مقدار انتخاب‌شده
            var type = ($i.attr('type') || '').toLowerCase();
            if (type === 'checkbox' || type === 'radio'){
                if (!$i.is(':checked')) return;
            }

            var key = parts[0];

            if (parts.length >= 2){
                var sub = parts[1];
                if (sub === ''){
                    if (!Array.isArray(data[key])) data[key] = [];
                    data[key].push($i.val());
                } else {
                    if (!data[key] || typeof data[key] !== 'object' || Array.isArray(data[key])) data[key] = {};
                    data[key][sub] = $i.val();
                }
                return;
            }

            data[key] = $i.val();
        });
        return data;
    }

    function validateCustomFieldsClient(obj){
        return gfcbValidateInfo(obj, obj.$r);
    }

    function buildBookingData(obj){
        // توجه: obj.mode در hourly/period به معنی حالت انتخاب است (scattered/contiguous)، نه نوع تقویم.
        // پس نوع رزرو باید از خود ویجت/DOM تشخیص داده شود.
        var kind = 'daily';

        if (obj.periodType === 'weekly' || obj.periodType === 'monthly') {
            kind = obj.periodType;
        } else if (
            (obj.$r && obj.$r.hasClass('gfcb-widget-hourly')) ||
            (Array.isArray(obj.slotList) && obj.slotList.length)
        ) {
            kind = 'hourly';
        }

        var tiered = priceModeIsTiered(obj.priceMode);
        var tierIndex = tiered ? selectedTierIndex(obj.$tierPicker) : null;

        var data = {
            coupon:         obj.coupon || obj.couponCode || '',
            users:          personsCount(obj),
            qty:            obj.qty || 1,
            tier_index:     (tierIndex !== null && typeof tierIndex !== 'undefined') ? tierIndex : '',
            addon_ids:      collectAddonIds(obj),
            addon_quantities: collectAddonQuantities(obj)
        };

        if (kind === 'weekly' || kind === 'monthly') {
            data.anchors = JSON.stringify(
                obj.sel || []
            );

        } else if (kind === 'hourly') {
            data.slots = JSON.stringify(
                (obj.sel || [])
                    .map(function(item){
                        if (!item) {
                            return null;
                        }

                        var gdate = String(
                            item.gdate
                            || item.g
                            || ''
                        );

                        var slot = String(
                            item.slot
                            || item.s
                            || ''
                        );

                        if (
                            !gdate
                            || !slot
                        ) {
                            return null;
                        }

                        return {
                            gdate: gdate,
                            slot: slot
                        };
                    })
                    .filter(function(item){
                        return !!item;
                    })
            );

        } else {
            data.dates = JSON.stringify(
                obj.sel || []
            );
        }

        return data;
    }

    function creditCalendarMode(obj){
        if (
            obj
            && obj.$r
            && obj.$r.hasClass('gfcb-widget-hourly')
        ) {
            return 'hourly';
        }

        if (
            obj
            && (
                obj.periodType === 'weekly'
                || obj.periodType === 'monthly'
            )
        ) {
            return obj.periodType;
        }

        return 'daily';
    }

    function updatePaymentButton(obj, busyLabel){
        if (!obj || !obj.$payBtn || !obj.$payBtn.length) return;

        var $label = obj.$payBtn.find('.gfcb-pay-label');

        if (!$label.length) {
            obj.$payBtn.empty();

            $label = $('<span class="gfcb-pay-label"></span>')
                .appendTo(obj.$payBtn);
        }

        var payable = Math.max(
            0,
            numVal(obj.$total.text())
        );

        var wallet = Number(
            obj.walletPreviewAmount || 0
        ) > 0;

        var credit = !!obj.creditQuoteApplied;

        var coupon = !!obj.coupon
            && Number(obj.couponAmount || 0) > 0;

        var discount = obj.$discRow
            && !obj.$discRow.hasClass('gfcb-hidden')
            && numVal(obj.$disc.text()) > 0;

        var sources = [];

        if (discount) sources.push('discount');
        if (coupon) sources.push('coupon');
        if (credit) sources.push('credit');
        if (wallet) sources.push('wallet');

        var label = 'پرداخت و ثبت رزرو';

        if (payable === 0) {
            label = credit && wallet
                ? 'ثبت رزرو با اعتبار و کیف پول'
                : credit
                    ? 'ثبت رزرو با اعتبار'
                    : wallet
                        ? 'ثبت رزرو با کیف پول'
                        : 'ثبت رزرو';

        } else if (credit || wallet) {
            label = 'پرداخت باقیمانده و ثبت رزرو';
        }

        var addonError = addonSelectionError(obj);
        var baseBlocked = !!addonError || (GFCB.usesBaseQuote(obj)
            && !GFCB.hasCurrentBaseQuote(obj));
        var busy = !!(
            busyLabel
            || obj.submitting
            || obj.creditQuotePending
            || obj.couponQuotePending
            || obj.baseQuotePending
        );

        $label.text(
            busyLabel
            || (
                obj.creditQuotePending
                    ? 'در حال محاسبه اعتبار'
                    : obj.couponQuotePending
                        ? 'در حال بررسی کد تخفیف'
                        : obj.baseQuotePending
                            ? 'در حال بررسی قیمت پایه'
                            : baseBlocked
                                ? (addonError ? 'تعداد افزودنی را بررسی کنید' : 'ابتدا قیمت پایه را بررسی کنید')
                                : label
            )
        );

        obj.$payBtn
            .prop('disabled', busy || baseBlocked)
            .attr(
                'aria-busy',
                busy ? 'true' : 'false'
            );

        obj.$r.find('.gfcb-use-credit')
            .prop('disabled', !!obj.submitting || baseBlocked);
        obj.$creditSelect.prop('disabled',
            !!obj.submitting || !!obj.creditQuotePending || baseBlocked);
        obj.$useWallet.prop('disabled', !!obj.submitting || baseBlocked);

        var state = busy
            ? 'busy'
            : sources.length > 1
                ? 'mixed'
                : sources[0] || 'default';

        var $row = obj.$r.find('.gfcb-total-row');

        $row.attr('data-halo', state);

        var signature = JSON.stringify([
            payable,
            sources,
            obj.coupon || '',
            obj.creditId || 0,
            obj.walletPreviewAmount || 0
        ]);

        if (obj.totalHaloSignature !== signature) {
            obj.totalHaloSignature = signature;

            clearTimeout(obj.totalHaloTimer);

            $row.removeClass('is-total-updated');

            if ($row.length) {
                void $row[0].offsetWidth;
            }

            $row.addClass('is-total-updated');

            obj.totalHaloTimer = setTimeout(function(){
                $row.removeClass('is-total-updated');
            }, 650);
        }
    }

    function clearCreditQuote(obj, restoreFinancial){
        if (!obj) return;

        obj.creditRequestId = (
            parseInt(obj.creditRequestId, 10) || 0
        ) + 1;

        var pending = obj.creditRequest;

        obj.creditRequest = null;
        obj.creditQuotePending = false;

        if (
            pending &&
            typeof pending.abort === 'function' &&
            pending.readyState !== 4
        ) {
            pending.abort();
        }

        if (
            restoreFinancial &&
            obj.creditBaseFinancial
        ) {
            var base = obj.creditBaseFinancial;

            obj.$total.text(money(base.total));


            obj.$taxRow.toggleClass(
                'gfcb-hidden',
                !(base.tax > 0)
            );

            obj.$taxAmt.text(
                base.tax > 0
                    ? '+ ' + money(base.tax)
                    : money(0)
            );
        }

        obj.creditId = 0;
        obj.creditQuote = null;
        obj.creditQuoteApplied = false;
        obj.creditBaseFinancial = null;

        if (
            obj.$creditSelect &&
            obj.$creditSelect.length
        ) {
            obj.$creditSelect
                .val(null)
                .prop('disabled', false);
        }

        if (obj.$creditRow && obj.$creditRow.length) {
            obj.$creditRow.addClass('gfcb-hidden');
        }

        if (obj.$creditAmt && obj.$creditAmt.length) {
            obj.$creditAmt.text(money(0));
        }

        if (
            obj.$creditMessage &&
            obj.$creditMessage.length
        ) {
            obj.$creditMessage
                .removeClass('ok err')
                .text('');
        }

        if (
            obj.$creditAllocation &&
            obj.$creditAllocation.length
        ) {
            obj.$creditAllocation
                .empty()
                .addClass('gfcb-hidden');
        }

        obj.creditSignature = null;

        obj.$r.find('.gfcb-use-credit')
            .prop('checked', false)
            .attr('aria-expanded', 'false');

        obj.$r.find('.gfcb-credit-selector')
            .addClass('gfcb-hidden');

        updatePaymentButton(obj);
    }

    function requestCreditQuote(obj, creditId){
        if (!obj || obj.submitting) return;

        creditId = parseInt(creditId || 0, 10);

        if (!(creditId > 0)) {
            clearWalletPreview(obj, false, true);
            clearCreditQuote(obj, false);

            obj.financialSignature = null;

            if (typeof obj.calc === 'function') {
                obj.calc();
            }

            updatePaymentButton(obj);
            return;
        }

        if (
            addonSelectionError(obj)
            || (
                GFCB.usesBaseQuote(obj)
                && !GFCB.hasCurrentBaseQuote(obj)
            )
        ) {
            obj.$creditMessage.removeClass('ok').addClass('err')
                .text(
                    addonSelectionError(obj)
                    || 'ابتدا بررسی قیمت پایه را کامل کنید.'
                );
            return;
        }

        if (obj.walletPreviewApplied) {
            clearWalletPreview(obj, true, true);
        }

        clearCreditQuote(obj, true);

        if (creditId > 0) {
            obj.$r.find('.gfcb-use-credit')
                .prop('checked', true)
                .attr('aria-expanded', 'true')
                .attr('data-credit-id', String(creditId));

            obj.$r.find('.gfcb-credit-selector')
                .removeClass('gfcb-hidden');
        }


        var requestId = obj.creditRequestId;

        var calendarId = obj.$r.attr('data-calendar-id')
            || obj.calendarId
            || 0;

        var bookingData = buildBookingData(obj);
        var fields = collectCustomFields(obj);

        var signature = JSON.stringify([
            bookingData,
            fields
        ]);

        obj.creditBaseFinancial = {
            total: numVal(obj.$total.text()),
            tax: numVal(obj.$taxAmt.text())
        };

        obj.creditQuotePending = true;

        obj.$creditSelect
            .val(String(creditId))
            .prop('disabled', true);

        updatePaymentButton(obj);

        obj.$creditMessage
            .removeClass('ok err')
            .text('در حال محاسبه اعتبار');

        function fail(message, restore){
            if (requestId !== obj.creditRequestId) {
                return;
            }

            if (obj.walletPreviewApplied) {
                clearWalletPreview(obj, true, true);
            }

            clearCreditQuote(obj, restore);

            if (
                obj.$useWallet &&
                obj.$useWallet.is(':checked')
            ) {
                applyWalletPreview(obj);
            }

            if (
                obj.$creditSelect.find('option').length > 1
            ) {
                obj.$r.find('.gfcb-credit-selector')
                    .removeClass('gfcb-hidden');

                obj.$r.find('.gfcb-use-credit')
                    .attr('aria-expanded', 'true');
            }

            obj.$creditMessage
                .addClass('err')
                .text(message);
        }

        var xhr = $.post(
            ajaxUrl(),
            {
                action: 'gfcb_credit_quote',
                nonce: nonce(),
                calendar_id: calendarId,
                credit_id: creditId,
                mode: creditCalendarMode(obj),
                booking_data: JSON.stringify(bookingData),
                customer_fields: fields
            }
        );

        obj.creditRequest = xhr;

        xhr.done(function(res){
            if (requestId !== obj.creditRequestId) {
                return;
            }

            var currentSignature = JSON.stringify([
                buildBookingData(obj),
                collectCustomFields(obj)
            ]);

            if (signature !== currentSignature) {
                fail(
                    'انتخاب یا اطلاعات سفارش تغییر کرده است؛ اعتبار را دوباره انتخاب کنید.',
                    false
                );
                return;
            }

            if (
                !res ||
                !res.success ||
                !res.data ||
                !res.data.quote
            ) {
                fail(
                    res &&
                    res.data &&
                    res.data.message
                        ? res.data.message
                        : 'محاسبه اعتبار انجام نشد.',
                    true
                );
                return;
            }

            var quote = res.data.quote;
            var discount = Number(quote.credit_discount);
            var total = Number(quote.total);
            var tax = Number(quote.tax_amount);

            if (
                !Number.isFinite(discount) ||
                discount <= 0 ||
                !Number.isFinite(total) ||
                total < 0 ||
                !Number.isFinite(tax) ||
                tax < 0
            ) {
                fail(
                    'نتیجه محاسبه اعتبار معتبر نیست.',
                    true
                );
                return;
            }

            if (obj.walletPreviewApplied) {
                clearWalletPreview(obj, true, true);
            }

            obj.creditId = creditId;
            obj.creditQuote = quote;
            obj.creditQuoteApplied = true;
            obj.creditSignature = signature;

            obj.$creditRow.removeClass('gfcb-hidden');
            obj.$creditAmt.text('− ' + money(discount));

            obj.$total.text(money(total));


            obj.$taxRow.toggleClass(
                'gfcb-hidden',
                !(tax > 0)
            );

            obj.$taxAmt.text(
                tax > 0
                    ? '+ ' + money(tax)
                    : money(0)
            );

            obj.$creditMessage
                .removeClass('err')
                .addClass('ok')
                .text(
                    'اعتبار اعمال شد؛ مبلغ کسرشده: '
                        + money(discount)
                );

            var items = Array.isArray(
                quote.allocated_items
            )
                ? quote.allocated_items
                : [];

            obj.$creditAllocation.empty();

            items.forEach(function(item){
                var label = [
                    item.gdate ? jalaliLabel(item.gdate) : '',
                    item.slot ? faNum(item.slot) : ''
                ].filter(Boolean).join(' ـ ');

                var details = [];

                if (item.allocated_minutes) {
                    details.push(
                        faNum(item.allocated_minutes)
                            + ' دقیقه'
                    );
                }

                if (item.allocated_days) {
                    details.push(
                        faNum(item.allocated_days)
                            + ' روز'
                    );
                }

                if (item.discount_amount) {
                    details.push(
                        money(item.discount_amount)
                            + ' تخفیف'
                    );
                }

                $('<div class="gfcb-credit-allocation-item"></div>')
                    .append(
                        $('<strong></strong>').text(label)
                    )
                    .append(
                        $('<span></span>').text(
                            details.join(' · ')
                        )
                    )
                    .appendTo(obj.$creditAllocation);
            });

            obj.$creditAllocation.toggleClass(
                'gfcb-hidden',
                !items.length
            );

            if (
                obj.$useWallet &&
                obj.$useWallet.is(':checked')
            ) {
                applyWalletPreview(obj);
            }
        }).fail(function(response, status){
            if (
                requestId !== obj.creditRequestId ||
                status === 'abort'
            ) {
                return;
            }

            var data = response &&
                response.responseJSON &&
                response.responseJSON.data;

            fail(
                data && data.message
                    ? data.message
                    : 'ارتباط با سرور برای محاسبه اعتبار ناموفق بود.',
                signature === JSON.stringify([
                    buildBookingData(obj),
                    collectCustomFields(obj)
                ])
            );
        }).always(function(){
            if (requestId !== obj.creditRequestId) {
                return;
            }

            obj.creditRequest = null;
            obj.creditQuotePending = false;

            obj.$creditSelect.prop(
                'disabled',
                false
            );
            updatePaymentButton(obj);
        });
    }

    function clearWalletPreview(obj, restoreTotal, keepChecked){
        if (!obj) {
            return;
        }

        if (
            restoreTotal
            && typeof obj.walletBaseTotal !== 'undefined'
            && obj.walletBaseTotal !== null
        ) {
            obj.$total.text(
                money(obj.walletBaseTotal)
            );

        }

        obj.walletPreviewApplied = false;
        obj.walletBaseTotal = null;
        obj.walletPreviewAmount = 0;

        if (
            !keepChecked
            && obj.$useWallet
            && obj.$useWallet.length
        ) {
            obj.$useWallet.prop(
                'checked',
                false
            );
        }

        if (obj.$walletRow) {
            obj.$walletRow.addClass(
                'gfcb-hidden'
            );
        }

        if (obj.$walletAmt) {
            obj.$walletAmt.text(
                money(0)
            );
        }
        updatePaymentButton(obj);
    }

    function applyWalletPreview(obj){
        if (addonSelectionError(obj) || (GFCB.usesBaseQuote(obj) && !GFCB.hasCurrentBaseQuote(obj))) {
            clearWalletPreview(obj, true, true);
            return;
        }
        if (
            !obj
            || !obj.$useWallet
            || !obj.$useWallet.length
            || !obj.$useWallet.is(':checked')
        ) {
            clearWalletPreview(
                obj,
                true,
                false
            );

            return;
        }

        if (obj.walletPreviewApplied) {
            clearWalletPreview(
                obj,
                true,
                true
            );
        }

        var walletBalance = Math.max(
            0,
            numVal(
                obj.$useWallet.attr(
                    'data-wallet-balance'
                )
            )
        );

        /*
         * مبلغ فعلی می‌تواند شامل:
         *
         * مبلغ تقویم
         * مالیات
         * افزودنی
         * فیلد قیمت‌دار
         * اعتبار اختصاصی
         *
         * باشد، اما هنوز نباید شامل Wallet Preview قبلی باشد.
         */
        var baseTotal = Math.max(
            0,
            numVal(
                obj.$total.text()
            )
        );

        var walletAmount = Math.round(
            Math.min(
                walletBalance,
                baseTotal
            ) * 100
        ) / 100;

        var gatewayAmount = Math.round(
            Math.max(
                0,
                baseTotal
                    - walletAmount
            ) * 100
        ) / 100;

        obj.walletBaseTotal = baseTotal;
        obj.walletPreviewAmount = walletAmount;
        obj.walletPreviewApplied = (
            walletAmount > 0
        );

        if (!(walletAmount > 0)) {
            clearWalletPreview(
                obj,
                false,
                true
            );

            return;
        }

        obj.$walletRow.removeClass(
            'gfcb-hidden'
        );

        obj.$walletAmt.text(
            '− ' + money(
                walletAmount
            )
        );

        obj.$total.text(
            money(
                gatewayAmount
            )
        );

        updatePaymentButton(obj);
    }

    function submitReservation(obj, emptyMsg){
        if (!obj || obj.submitting) return;
        var addonError = addonSelectionError(obj);
        if (addonError) {
            obj.$msg2.removeClass('ok').addClass('err').text(addonError);
            updatePaymentButton(obj);
            return;
        }
        if (GFCB.usesBaseQuote(obj)) {
            obj.calc();
            if (!GFCB.hasCurrentBaseQuote(obj)) {
                GFCB.renderBaseQuoteState(obj);
                obj.$msg2.removeClass('ok').addClass('err')
                    .text('ثبت انجام نشد؛ ابتدا بررسی قیمت پایه را کامل کنید.');
                return;
            }
        }

        if (obj.couponQuotePending) {
            obj.$msg2
                .removeClass('ok')
                .addClass('err')
                .text(
                    'بررسی کد تخفیف در حال انجام است؛ پس از نمایش نتیجه دوباره ثبت کنید.'
                );

            return;
        }

        if (obj.creditQuotePending) {
            obj.$msg2.removeClass('ok').addClass('err').text('محاسبه اعتبار در حال انجام است؛ پس از نمایش نتیجه دوباره ثبت کنید.');
            return;
        }
        if (emptyMsg && (!obj.hasSelection || !obj.hasSelection())) {
            obj.$msg2.removeClass('ok').addClass('err').text(emptyMsg);
            return;
        }
        if (!validateCustomFieldsClient(obj)) {
            obj.$msg2.removeClass('ok').addClass('err').text('لطفاً فیلدهای الزامی را پر کنید.');
            return;
        }

        if (obj.creditId > 0 && obj.creditSignature !== JSON.stringify([
            buildBookingData(obj), collectCustomFields(obj)
        ])) {
            clearWalletPreview(obj, true, true);
            clearCreditQuote(obj, true);
            if (obj.$useWallet.is(':checked')) applyWalletPreview(obj);
            obj.$creditMessage.addClass('err').text('اطلاعات سفارش تغییر کرده است؛ اعتبار را دوباره انتخاب کنید.');
            return;
        }

        var bookingData = buildBookingData(obj);
        if (GFCB.usesBaseQuote(obj)) {
            bookingData.base_quote_signature = obj.baseQuoteSignature;
        }
        if (obj.creditId > 0) bookingData.credit_id = parseInt(obj.creditId, 10);
        if (obj.$useWallet && obj.$useWallet.is(':checked')) bookingData.use_wallet = 1;

        var payload = {
            action: 'gfcb_submit',
            nonce: nonce(),
            calendar_id: obj.$r.attr('data-calendar-id') || obj.calendarId || 0,
            booking_data: JSON.stringify(bookingData),
            gfcb_cf: collectCustomFields(obj)
        };

        obj.submitting = true;
        obj.$creditSelect.prop('disabled', true);
        obj.$useWallet.prop('disabled', true);
        updatePaymentButton(obj, 'در حال ثبت رزرو');
        obj.$msg2.removeClass('err ok').text('');

        function unlock(){
            obj.submitting = false;
            obj.$creditSelect.prop('disabled', false);
            obj.$useWallet.prop('disabled', false);
            updatePaymentButton(obj);
        }

        function refreshChangedBaseQuote(data){
            if (!data || data.code !== 'base_quote_changed'
                || !GFCB.usesBaseQuote(obj)) return false;
            GFCB.invalidateBaseQuote(obj);
            obj.calc();
            obj.$msg2.removeClass('ok').addClass('err').text(
                'قیمت یا شرایط تغییر کرده است؛ نتیجه جدید را بررسی و سپس خودتان دوباره ثبت کنید.'
            );
            return true;
        }

        $.post(ajaxUrl(), payload).done(function(res){
            if (res && res.success && res.data && res.data.redirect_url) {
                updatePaymentButton(obj, 'در حال انتقال');
                obj.$r.trigger('gfcb:submitSuccess');
                window.location.href = res.data.redirect_url;
                return;
            }

            unlock();
            var data = res && res.data ? res.data : {};
            if (refreshChangedBaseQuote(data)) return;
            var message = data.message || 'خطا در ثبت رزرو.';
            obj.$msg2.removeClass('ok').addClass('err').text(message);

            if (data.code === 'login_required' && data.login_url) {
                var $box = $('<div class="gfcb-login-gate"></div>');
                $box.append($('<span></span>').text(message));
                $box.append($('<a class="gfcb-login-btn">ورود / ثبت‌نام</a>').attr('href', data.login_url));
                obj.$msg2.empty().append($box);
            }
            if (
                data.errors
                && typeof data.errors === 'object'
            ) {
                var $firstInvalid = $();

                $.each(data.errors, function(key, fieldMessage){
                    var $row = obj.$r.find('.gfcb-cf-row')
                        .filter(function(){
                            return $(this).attr('data-cf')
                                === String(key);
                        })
                        .first();

                    if (!$row.length) return;

                    $row.find('.gfcb-cf-error').text(
                        String(fieldMessage || 'مقدار این فیلد معتبر نیست.')
                    );

                    if (
                        $row.attr('data-type') === 'phone_verified'
                    ) {
                        $row.find('.gfcb-otp').trigger(
                            'gfcb:otpReset',
                            [
                                'تأیید شماره برای این درخواست معتبر نیست؛ کد جدید دریافت کنید.'
                            ]
                        );
                    }

                    if (
                        !$firstInvalid.length
                        && !$row.hasClass('gfcb-cf-hidden')
                    ) {
                        $firstInvalid = $row;
                    }
                });

                if ($firstInvalid.length) {
                    var $fieldStep = $firstInvalid.closest(
                        '.gfcb-step'
                    );

                    var stepName = $fieldStep.attr(
                        'data-step-name'
                    );

                    if (!stepName) {
                        stepName = $fieldStep.hasClass(
                            'gfcb-step-info'
                        )
                            ? 'info'
                            : $fieldStep.hasClass(
                                'gfcb-step-calendar'
                            )
                                ? 'calendar'
                                : '';
                    }

                    if (stepName) {
                        gfcbShowStep(obj, stepName);
                    }

                    $firstInvalid.find(
                        '.gfcb-cf-input:not([type="hidden"]), .gfcb-otp-code'
                    )
                        .filter(':enabled')
                        .first()
                        .trigger('focus');
                }
            }
        }).fail(function(response){
            unlock();
            var data = response && response.responseJSON && response.responseJSON.data;
            if (refreshChangedBaseQuote(data)) return;
            obj.$msg2.removeClass('ok').addClass('err').text(
                data && data.message ? data.message : 'خطا در ارتباط با سرور. دوباره تلاش کنید.'
            );
        });
    }

    /* افزودنی‌ها (Add-ons) */
    function unitsCount(obj){ return Array.isArray(obj.sel) ? obj.sel.length : 0; }
    function personsCount(obj){ var t=priceModeIsTiered(obj.priceMode); return t?(obj.users||1):(obj.qty||1); }
    function addonQuantityWidget(obj){
        if (!obj || !obj.$r) return false;
        var mode = String(obj.$r.attr('data-mode') || '');
        return ['daily','hourly'].indexOf(mode) >= 0
            || (mode === 'period' && ['weekly','monthly'].indexOf(obj.periodType) >= 0);
    }
    function addonQuantityEnabled(obj, a){
        return a.quantity_enabled === true && a.inventory_mode === 'global' && addonQuantityWidget(obj);
    }
    function addonQuantityLimit(a){
        var cap = a.quantity_max;
        if (!Number.isSafeInteger(cap) || cap < 1 || cap > 50) return 0;
        if (a.inventory === null) return cap;
        return Number.isSafeInteger(a.inventory) && a.inventory >= 0 ? Math.min(cap, a.inventory) : 0;
    }
    function addonQuantity(obj, a){
        if (!addonQuantityEnabled(obj, a)) return 1;
        var values = obj.addonQuantities || {};
        var raw = Object.prototype.hasOwnProperty.call(values, a.id) ? values[a.id] : 1;
        if (typeof raw !== 'number' && typeof raw !== 'string') return null;
        var text = String(raw), value = Number(text);
        return /^[1-9][0-9]*$/.test(text) && Number.isSafeInteger(value)
            && value <= addonQuantityLimit(a) ? value : null;
    }
    function addonSelectionError(obj){
        if (!addonQuantityWidget(obj)) return '';
        var error = '';
        (Array.isArray(obj.addons) ? obj.addons : []).some(function(a){
            if (!(a.is_required || (obj.addonSel || {})[a.id])) return false;
            if ((typeof a.quantity_enabled !== 'undefined' && typeof a.quantity_enabled !== 'boolean')
                || (a.quantity_enabled === true && a.inventory_mode !== 'global')) {
                error = 'تنظیمات تعداد افزودنی معتبر نیست؛ صفحه را تازه کنید.';
            } else if (addonQuantityEnabled(obj, a) && addonQuantity(obj, a) === null) {
                error = 'تعداد «' + String(a.name || '') + '» را با توجه به موجودی دوباره انتخاب کنید.';
            } else if (a.inventory !== null && typeof a.inventory !== 'undefined' && Number(a.inventory) <= 0) {
                error = 'افزودنی «' + String(a.name || '') + '» موجودی ندارد.';
            }
            return !!error;
        });
        return error;
    }
    function collectAddonQuantities(obj){
        var out = {};
        (Array.isArray(obj.addons) ? obj.addons : []).forEach(function(a){
            if (addonQuantityEnabled(obj, a) && (a.is_required || (obj.addonSel || {})[a.id])) {
                out[String(a.id)] = addonQuantity(obj, a);
            }
        });
        return out;
    }
    function addonMapKey(map){
        if (!map || typeof map !== 'object' || (Array.isArray(map) && map.length > 0)) return null;
        var keys = Object.keys(map).sort(), pairs = [];
        for (var i = 0; i < keys.length; i++) {
            var n = map[keys[i]];
            if (!/^[1-9][0-9]*$/.test(keys[i]) || !Number.isSafeInteger(n) || n < 1 || n > 50) return null;
            pairs.push([keys[i], n]);
        }
        return JSON.stringify(pairs);
    }
    function addonQuoteMatches(requested, pricing){
        var key = addonMapKey(requested);
        if (key === null || !pricing || key !== addonMapKey(pricing._addon_quantities)
            || !Array.isArray(pricing.addon_items)) return false;
        if (!['total','subtotal','pre_tax_total','discount_percent','discount_amount','coupon_amount','addons_total','tax_amount','tax_percent']
            .every(function(k){ return typeof pricing[k] === 'number' && Number.isFinite(pricing[k]) && pricing[k] >= 0; })
            || typeof pricing.tax_enabled !== 'boolean') return false;
        return Object.keys(requested).every(function(id){
            var items = pricing.addon_items.filter(function(item){ return item && String(item.id) === id; });
            return items.length === 1 && items[0].quantity_schema === 1
                && items[0].selected_quantity === requested[id]
                && items[0].inventory_quantity === requested[id] && items[0].inventory_mode === 'global';
        });
    }
    function addonLinePrice(obj, a){
        var price = Math.max(0, numVal(a.price)), units = unitsCount(obj);
        if (typeof obj.selectedMinutes === 'function') units = Math.max(0, Number(obj.selectedMinutes()) || 0) / 60;
        if (price <= 0 || units <= 0) return 0;
        var persons = Math.max(1, personsCount(obj));
        var factor = a.pricing_basis === 'per_person' ? persons
            : a.pricing_basis === 'per_person_unit' ? persons * units : 1;
        var selected = addonQuantity(obj, a);
        if (selected === null) return 0;
        var line = price * factor * selected;
        return Math.round(line * 100) / 100;
    }
    function computeAddonsTotal(obj){
        var addonError = addonSelectionError(obj);
        obj.$r.find('.gfcb-addon-error').text(addonError).toggleClass('gfcb-hidden', !addonError);
        if (
            !Array.isArray(obj.addons)
            || !obj.addons.length
        ){
            return 0;
        }

        var selected = obj.addonSel || {};
        var sum = 0;

        obj.addons.forEach(function(addon){
            var line = addonLinePrice(
                obj,
                addon
            );

            if (
                obj.$addonsBox
                && obj.$addonsBox.length
            ){
                obj.$addonsBox
                    .find('.gfcb-addon-check')
                    .filter(function(){
                        return String(this.value)
                            === String(addon.id);
                    })
                    .closest('.gfcb-addon-item')
                    .find('.gfcb-addon-price')
                    .text(
                        addon.is_free
                            ? 'رایگان'
                            : money(line)
                    );
            }

            if (
                addon.is_required
                || selected[addon.id]
            ){
                sum += line;
            }
        });

        updatePaymentButton(obj);
        return sum;
    }
    function collectAddonIds(obj){
        if(!Array.isArray(obj.addons)||!obj.addons.length)return [];
        var sel=obj.addonSel||{},ids=[];
        obj.addons.forEach(function(a){ if(a.is_required||sel[a.id]){ids.push(a.id);} });
        return ids;
    }
    // فقط برای نمایش در ایمیل/جزئیات (مبلغ واقعی سمت سرور محاسبه می‌شود)
    function collectAddonItems(obj){
        var items = [];
        (Array.isArray(obj.addons) ? obj.addons : []).forEach(function(a){
            if (a.is_required || (obj.addonSel || {})[a.id]) {
                var item = { id:a.id, name:a.name, line_total:addonLinePrice(obj,a) };
                if (addonQuantityEnabled(obj, a)) item.selected_quantity = addonQuantity(obj, a);
                items.push(item);
            }
        });
        return items;
    }
    function renderAddons(obj){
        if (!obj.$addonsBox || !obj.$addonsBox.length) return;
        var addons = Array.isArray(obj.addons) ? obj.addons : [];
        obj.$addonsBox.empty();
        if (!addons.length) { obj.$addonsBox.hide(); return; }
        obj.addonSel = obj.addonSel || {};
        obj.addonQuantities = obj.addonQuantities || {};
        $('<div class="gfcb-addons-title"></div>').text('افزودنی‌ها').appendTo(obj.$addonsBox);
        if (addons.some(function(a){ return addonQuantityEnabled(obj, a); })) {
            $('<p class="gfcb-addon-desc"></p>')
                .text('برای افزودنی‌های دارای انتخاب تعداد، تعداد موردنیاز را مشخص کنید.')
                .appendTo(obj.$addonsBox);
        }
        addons.forEach(function(a){
            var checked = !!(a.is_required || obj.addonSel[a.id]);
            var soldout = a.inventory !== null && typeof a.inventory !== 'undefined' && Number(a.inventory) <= 0;
            var $item = $('<div class="gfcb-addon-item"></div>').toggleClass('is-disabled', soldout && !checked).appendTo(obj.$addonsBox);
            if (a.color) $item.css('border-color', String(a.color));
            var $main = $('<label class="gfcb-addon-main"></label>').appendTo($item);
            $('<input type="checkbox" class="gfcb-addon-check">').val(String(a.id)).prop('checked', checked)
                .prop('disabled', !!a.is_required || (soldout && !checked)).appendTo($main);
            var $body = $('<span class="gfcb-addon-body"></span>').appendTo($main);
            var $name = $('<span class="gfcb-addon-name"></span>').appendTo($body);
            if (a.icon) $('<span class="gfcb-addon-ic"></span>').text(a.icon).appendTo($name);
            $('<span class="gfcb-addon-name-text"></span>').text(a.name).appendTo($name);
            if (a.is_required) $('<span class="gfcb-addon-badge"></span>').text('اجباری').appendTo($name);
            if (soldout) $('<span class="gfcb-addon-badge soldout"></span>').text('تکمیل').appendTo($name);
            if (a.description) $('<span class="gfcb-addon-desc"></span>').text(a.description).appendTo($body);
            if (addonQuantityEnabled(obj, a)) {
                var limit = addonQuantityLimit(a), selected = addonQuantity(obj, a);
                var $count = $('<label class="gfcb-addon-count"></label>').text('تعداد ').appendTo($item);
                var $select = $('<select class="gfcb-addon-quantity" aria-label="تعداد افزودنی"></select>')
                    .attr('data-id', String(a.id)).prop('disabled', !checked || limit < 1).appendTo($count);
                if (selected === null) $('<option></option>').val('').text('انتخاب مجدد').prop('selected', true).appendTo($select);
                for (var n = 1; n <= limit; n++) {
                    $('<option></option>').val(String(n)).text(faNum(n)).prop('selected', selected === n).appendTo($select);
                }
            }
            $('<span class="gfcb-addon-price"></span>').text(a.is_free ? 'رایگان' : money(addonLinePrice(obj, a))).appendTo($item);
        });
        $('<p class="gfcb-addon-error gfcb-coupon-msg err gfcb-hidden" role="status" aria-live="polite"></p>').appendTo(obj.$addonsBox);
        obj.$addonsBox.show();
    }
    function bindAddons(obj){
        if (!obj.$addonsBox || !obj.$addonsBox.length) return;
        obj.$addonsBox.off('change.gfcbAddon').on('change.gfcbAddon',
            '.gfcb-addon-check, .gfcb-addon-quantity', function(){
                if (obj.submitting) { renderAddons(obj); return; }
                var $target = $(this);
                var id = $target.hasClass('gfcb-addon-check') ? String($target.val()) : String($target.attr('data-id'));
                var addon = (obj.addons || []).filter(function(a){ return String(a.id) === id; })[0];
                if (!addon) return;
                obj.addonSel = obj.addonSel || {};
                obj.addonQuantities = obj.addonQuantities || {};
                if ($target.hasClass('gfcb-addon-check')) {
                    if ($target.is(':checked')) obj.addonSel[id] = true;
                    else delete obj.addonSel[id];
                } else obj.addonQuantities[id] = $target.val();
                $target.closest('.gfcb-addon-item').find('.gfcb-addon-quantity')
                    .prop('disabled', !(addon.is_required || obj.addonSel[id]) || addonQuantityLimit(addon) < 1);
                if (obj.walletPreviewApplied) clearWalletPreview(obj, true, true);
                if (obj.creditQuoteApplied || obj.creditQuotePending) clearCreditQuote(obj, true);
                obj.financialSignature = null;
                if (GFCB.usesBaseQuote(obj)) GFCB.invalidateBaseQuote(obj);
                if (typeof obj.resetCoupon === 'function') obj.resetCoupon();
                obj.calc();
                updatePaymentButton(obj);
            });
    }

    /* ============================================================
     *  قیمت زنده‌ی فیلدهای فرم (فاز D)
     * ============================================================ */
    function gfcbFieldsPrice(obj){
        var total = 0;
        obj.$r.find('.gfcb-custom-fields .gfcb-cf-priceable').each(function(){
            var $el = $(this);
            var tag = ($el.prop('tagName')||'').toLowerCase();
            var itype = ($el.attr('type')||'').toLowerCase();

            if (tag === 'select'){
                var p = parseFloat($el.find('option:selected').attr('data-price'));
                if (!isNaN(p) && p>0) total += p;
            } else if (itype === 'checkbox'){
                if ($el.is(':checked')){
                    var pc = parseFloat($el.attr('data-price'));
                    if (!isNaN(pc) && pc>0) total += pc;
                }
            } else if (itype === 'radio'){
                if ($el.is(':checked')){
                    var pr = parseFloat($el.attr('data-price'));
                    if (!isNaN(pr) && pr>0) total += pr;
                }
            } else if (itype === 'number'){
                var unit = parseFloat($el.attr('data-unit-price'));
                var qty = parseInt($el.val(),10);
                if (!isNaN(unit) && unit>0 && !isNaN(qty) && qty>0) total += unit*qty;
            }
        });
        return total;
    }

    function gfcbApplyFieldsPrice(obj){
        if (
            !obj
            || !obj.$total
            || !obj.$total.length
        ) {
            return;
        }

        var fieldsTotal = Math.max(
            0,
            gfcbFieldsPrice(obj)
        );

        var $row = obj.$r.find(
            '.gfcb-fields-row'
        );

        var $amt = obj.$r.find(
            '.gfcb-fields-amt'
        );

        /*
         * مبلغ پایه شامل قیمت رزرو، افزودنی و مالیات قبلی است،
         * اما شامل فیلدهای قیمت‌دار نیست.
         */
        var baseTotal = (
            typeof obj.baseFinancialTotal === 'number'
            && Number.isFinite(
                obj.baseFinancialTotal
            )
        )
            ? obj.baseFinancialTotal
            : Math.max(
                0,
                numVal(
                    obj.$total.text()
                ) - (
                    Number(
                        obj.appliedFieldsTotal
                        || 0
                    )
                    + Number(
                        obj.appliedFieldsTax
                        || 0
                    )
                )
            );

        var baseTaxTotal = (
            typeof obj.baseTaxTotal === 'number'
            && Number.isFinite(
                obj.baseTaxTotal
            )
        )
            ? obj.baseTaxTotal
            : 0;

        var effectiveTaxEnabled = (
            typeof obj.baseTaxEnabled === 'boolean'
        )
            ? obj.baseTaxEnabled
            : taxEnabled();

        var effectiveTaxPercent = (
            typeof obj.baseTaxPercent === 'number'
            && Number.isFinite(
                obj.baseTaxPercent
            )
        )
            ? obj.baseTaxPercent
            : taxPercent();

        var fieldsTax = (
            effectiveTaxEnabled
            && effectiveTaxPercent > 0
        )
            ? Math.round(
                fieldsTotal
                * effectiveTaxPercent
            ) / 100
            : 0;

        fieldsTax = Math.round(
            fieldsTax * 100
        ) / 100;

        var finalTax = Math.round(
            (
                baseTaxTotal
                + fieldsTax
            ) * 100
        ) / 100;

        var newTotal = Math.round(
            (
                baseTotal
                + fieldsTotal
                + fieldsTax
            ) * 100
        ) / 100;

        obj.baseFinancialTotal = baseTotal;
        obj.appliedFieldsTotal = fieldsTotal;
        obj.appliedFieldsTax = fieldsTax;

        if (fieldsTotal > 0) {
            $row.removeClass(
                'gfcb-hidden'
            );

            $amt.text(
                '+ ' + money(fieldsTotal)
            );
        } else {
            $row.addClass(
                'gfcb-hidden'
            );

            $amt.text(
                money(0)
            );
        }

        if (
            finalTax > 0
            && obj.$taxRow
            && obj.$taxRow.length
        ) {
            obj.$taxRow.removeClass(
                'gfcb-hidden'
            );

            obj.$taxLabel.text(
                'مالیات بر ارزش افزوده ('
                + faNum(effectiveTaxPercent)
                + '٪)'
            );

            obj.$taxAmt.text(
                '+ ' + money(finalTax)
            );
        } else if (
            obj.$taxRow
            && obj.$taxRow.length
        ) {
            obj.$taxRow.addClass(
                'gfcb-hidden'
            );

            obj.$taxAmt.text(
                money(0)
            );
        }

        if (obj.walletPreviewApplied) {
            clearWalletPreview(obj, false, true);
        }

        obj.$total.text(money(newTotal));

        if (obj.$useWallet && obj.$useWallet.is(':checked')) {
            applyWalletPreview(obj);
        } else {
            updatePaymentButton(obj);
        }
    }

    $('body').on('change keyup', '.gfcb-cf-priceable', function(){
        var obj = $(this).closest('.gfcb-widget').data('gfcbInstance');
        if (!obj || obj.submitting) return;

        if (obj.walletPreviewApplied) {
            clearWalletPreview(obj, true, true);
        }
        if (obj.creditQuoteApplied || obj.creditQuotePending) {
            clearCreditQuote(obj, true);
            obj.$creditMessage.addClass('err').text('هزینه‌های فرم تغییر کرد؛ اعتبار را دوباره انتخاب کنید.');
        }
        gfcbApplyFieldsPrice(obj);
    });

    $('body').on('change', '.gfcb-use-credit', function(){
        var $toggle = $(this);
        var $widget = $toggle.closest('.gfcb-widget');
        var obj = $widget.data('gfcbInstance');

        if (!obj) return;

        if (obj.submitting) {
            $toggle.prop(
                'checked',
                !!(
                    obj.creditQuoteApplied
                    || obj.creditQuotePending
                )
            );
            return;
        }

        var $panel = $widget.find('.gfcb-credit-selector');

        if (!$toggle.is(':checked')) {
            requestCreditQuote(obj, 0);
            return;
        }

        var remembered = parseInt(
            $toggle.attr('data-credit-id') || 0,
            10
        );

        var $option = obj.$creditSelect.find('option')
            .filter(function(){
                return remembered > 0
                    && Number(this.value) === remembered;
            })
            .first();

        if (!$option.length) {
            $option = obj.$creditSelect.find('option')
                .filter(function(){
                    return Number(this.value) > 0;
                })
                .first();
        }

        if (!$option.length) {
            $toggle
                .prop('checked', false)
                .attr('aria-expanded', 'false');

            $panel.addClass('gfcb-hidden');
            return;
        }

        requestCreditQuote(
            obj,
            Number($option.val())
        );
    });

    $('body').on('change', '.gfcb-credit-select', function(){
        var $select = $(this);
        var $widget = $select.closest('.gfcb-widget');

        if (!$widget.length) {
            return;
        }

        var obj = $widget.data('gfcbInstance');

        if (!obj) {
            return;
        }

        if (
            obj.walletPreviewApplied
        ) {
            clearWalletPreview(
                obj,
                true,
                true
            );
        }

        requestCreditQuote(
            obj,
            $select.val()
        );
    });

    $('body').on('change', '.gfcb-use-wallet', function(){
        var $wallet = $(this);
        var $widget = $wallet.closest('.gfcb-widget');

        if (!$widget.length) {
            return;
        }

        var obj = $widget.data('gfcbInstance');

        if (!obj) {
            return;
        }

        if (obj.submitting) {
            $wallet.prop(
                'checked',
                !!obj.walletPreviewApplied
            );
            return;
        }

        if (!$wallet.is(':checked')) {
            clearWalletPreview(obj, true, false);
            updatePaymentButton(obj);
            return;
        }

        applyWalletPreview(obj);
    });

    function renderFinancialRows(obj, data){
        data = data || {};
        var signature = JSON.stringify([
            buildBookingData(obj),
            collectCustomFields(obj),
            data
        ]);

        if (obj.financialSignature === signature) return;
        obj.financialSignature = signature;

        if (obj.walletPreviewApplied) {
            clearWalletPreview(obj, false, true);
        }
        if (obj.creditQuoteApplied || obj.creditQuotePending) {
            clearCreditQuote(obj, false);
        }

        var subtotal = numVal(data.subtotal);
        var total = Math.max(
            0,
            numVal(data.total)
        );

        var discPct = numVal(data.discount_percent);
        var discAmt = numVal(data.discount_amount);
        var couponCode = data.coupon_code || obj.coupon || '';
        var couponAmt = numVal(data.coupon_amount);
        var taxAmt = numVal(data.tax_amount);

        /*
         * مبنای هزینه فیلدهای قیمت‌دار. با هر محاسبه جدید تقویم Reset
         * می‌شود تا مبلغ فیلدها روی خودش انباشته نشود.
         */
        obj.baseFinancialTotal = total;
        obj.baseTaxTotal = taxAmt;
        obj.baseTaxPercent = typeof data.tax_percent !== 'undefined'
            ? numVal(data.tax_percent) : taxPercent();

        obj.baseTaxEnabled = (
            typeof data.tax_enabled !== 'undefined'
        )
            ? !!data.tax_enabled
            : taxEnabled();

        obj.appliedFieldsTotal = 0;
        obj.appliedFieldsTax = 0;

        obj.$sub.text(
            money(subtotal)
        );

        obj.$total.text(
            money(total)
        );


        var timeAmt = Math.max(
            0,
            numVal(data.time_discount_amount)
        );

        if (discAmt > 0 || timeAmt > 0){
            obj.$discRow.removeClass('gfcb-hidden');

            obj.$discLabel.text(
                timeAmt > 0
                    ? (
                        discAmt > 0
                            ? 'تخفیف زمانی و حجمی'
                            : 'تخفیف زمانی'
                    )
                    : 'تخفیف ' + faNum(discPct) + '٪'
            );

            obj.$disc.text(
                '− ' + money(timeAmt + discAmt)
            );
        } else {
            obj.$discRow.addClass('gfcb-hidden');
            obj.$discLabel.text('تخفیف');
            obj.$disc.text(money(0));
        }

        if (couponCode && couponAmt > 0){
            obj.$couponRow.removeClass('gfcb-hidden');
            obj.$couponRowLabel.text('کد تخفیف (' + esc(couponCode) + ')');
            obj.$couponAmt.text('− ' + money(couponAmt));
        } else {
            obj.$couponRow.addClass('gfcb-hidden');
            obj.$couponAmt.text(money(0));
        }

        var addonsAmt = numVal(data.addons_total);
        if (obj.$addonRow && obj.$addonRow.length){
            if (addonsAmt > 0){
                obj.$addonRow.removeClass('gfcb-hidden');
                obj.$addonAmt.text('+ ' + money(addonsAmt));
            } else {
                obj.$addonRow.addClass('gfcb-hidden');
                obj.$addonAmt.text(money(0));
            }
        }

        if (taxAmt > 0){
            obj.$taxRow.removeClass('gfcb-hidden');
            obj.$taxLabel.text('مالیات بر ارزش افزوده (' + faNum(data.tax_percent || taxPercent()) + '٪)');
            obj.$taxAmt.text('+ ' + money(taxAmt));
        } else {
            obj.$taxRow.addClass('gfcb-hidden');
            obj.$taxAmt.text(money(0));
        }

        if (typeof gfcbApplyFieldsPrice === 'function'){ gfcbApplyFieldsPrice(obj); }
    
    }

    /* ============================================================
     *  Daily widget
     * ============================================================ */
    /* ---- expose کتابخانه‌ی مشترک روی window.GFCB ---- */
    var _api = { faNum:faNum, enNum:enNum, numVal:numVal, readQtyFrom:readQtyFrom, esc:esc, money:money, moneyShort:moneyShort, ajaxUrl:ajaxUrl, nonce:nonce, taxEnabled:taxEnabled, taxPercent:taxPercent, priceModeIsTiered:priceModeIsTiered, normalizeTiers:normalizeTiers, renderTierOptions:renderTierOptions, tierUsersFromPicker:tierUsersFromPicker, selectedTierIndex:selectedTierIndex, currentTierLabel:currentTierLabel, tierUnitPrice:tierUnitPrice, effectiveCardPrice:effectiveCardPrice, availabilityForSelection:availabilityForSelection, showModeControls:showModeControls, updateModePrice:updateModePrice, buildProgress:buildProgress, discountPercent:discountPercent, g2j:g2j, jalaliLabel:jalaliLabel, slotLabel:slotLabel, safeJsonParse:safeJsonParse, cacheCommon:cacheCommon, renderCustomPrices:renderCustomPrices, gotoStepCommon:gotoStepCommon, gfcbSteps:gfcbSteps, gfcbStepEl:gfcbStepEl, gfcbShowStep:gfcbShowStep, gfcbStepIsCalendar:gfcbStepIsCalendar, gfcbValidateStep:gfcbValidateStep, gfcbGoNext:gfcbGoNext, gfcbGoPrev:gfcbGoPrev, gfcbValidateInfo:gfcbValidateInfo, gfcbBindInfoNav:gfcbBindInfoNav, setNext:setNext, collectCustomFields:collectCustomFields, validateCustomFieldsClient:validateCustomFieldsClient, buildBookingData:buildBookingData, submitReservation:submitReservation, unitsCount:unitsCount, personsCount:personsCount, addonLinePrice:addonLinePrice, computeAddonsTotal:computeAddonsTotal, collectAddonIds:collectAddonIds, collectAddonItems:collectAddonItems, renderAddons:renderAddons, bindAddons:bindAddons, gfcbFieldsPrice:gfcbFieldsPrice, gfcbApplyFieldsPrice:gfcbApplyFieldsPrice, renderFinancialRows:renderFinancialRows };
    for (var _k in _api){ if (Object.prototype.hasOwnProperty.call(_api,_k)) GFCB[_k] = _api[_k]; }
    GFCB.collectAddonQuantities = collectAddonQuantities;
    GFCB.addonQuoteMatches = addonQuoteMatches;

    /* ---- متدهای مشترک ویجت‌ها (منتقل‌شده از DailyWidget) ---- */
    GFCB.setCouponPending = function(obj, pending){
        if (!obj) return;
        var wasPending = !!obj.couponQuotePending;
        obj.couponQuotePending = !!pending;
        if (GFCB.usesBaseQuote(obj)) {
            if (pending) {
                GFCB.invalidateBaseQuote(obj);
            } else if (wasPending) {
                clearTimeout(obj.baseQuoteResumeTimer);
                obj.baseQuoteResumeTimer = setTimeout(function(){
                    if (!obj.submitting) obj.calc();
                }, 0);
            }
            GFCB.renderBaseQuoteState(obj);
        }
        updatePaymentButton(obj);
    };

    GFCB.pricingSelectionKey = function(obj){
        var selection = buildBookingData(obj);
        delete selection.base_quote_signature;

        return JSON.stringify([
            selection,
            Number(obj._loadVersion || 0)
        ]);
    };

    GFCB.usesBaseQuote = function(obj){
        return addonQuantityWidget(obj);
    };

    GFCB.hasCurrentBaseQuote = function(obj){
        return GFCB.usesBaseQuote(obj)
            && obj.baseQuoteEligible === true
            && !obj.baseQuoteCalendarLoading
            && !obj.baseQuotePending
            && !obj.couponQuotePending
            && Array.isArray(obj.sel) && obj.sel.length > 0
            && !!obj.basePricing
            && /^[0-9a-f]{64}$/.test(obj.baseQuoteSignature || '')
            && obj.baseQuoteKey === GFCB.pricingSelectionKey(obj);
    };

    GFCB.invalidateBaseQuote = function(obj){
        if (!GFCB.usesBaseQuote(obj)) return;
        GFCB.cancelBaseQuote(obj);
        obj.baseQuoteAttemptKey = '';
        obj.financialSignature = null;
        clearWalletPreview(obj, false, true);
        if (obj.creditQuoteApplied || obj.creditQuotePending || obj.creditId > 0) {
            clearCreditQuote(obj, false);
        }
    };

    GFCB.renderBaseQuoteState = function(obj){
        if (!GFCB.usesBaseQuote(obj)) return;
        obj.$r.find('.gfcb-step-calendar, .gfcb-step-confirm').each(function(){
            var $step = $(this);
            var $box = $step.children('.gfcb-base-quote-status');
            if (!$box.length) {
                $box = $('<div class="gfcb-base-quote-status gfcb-coupon-msg" role="status" aria-live="polite"></div>')
                    .prependTo($step);
            }
            $box.empty().removeClass('ok err');
            if (!obj.baseQuoteEligible || !obj.sel.length) {
                $box.hide();
                return;
            }
            if (GFCB.hasCurrentBaseQuote(obj)) {
                $box.hide();
                return;
            }
            $box.show().append($('<span></span>').text(
                obj.couponQuotePending
                    ? 'در حال بررسی کد تخفیف؛ مبلغ فعلی قطعی نیست.'
                    : obj.baseQuotePending
                        ? 'در حال بررسی قیمت پایه؛ مبلغ فعلی قطعی نیست.'
                        : obj.baseQuoteError || 'قیمت پایه نیاز به بررسی مجدد دارد.'
            ));
            if (!obj.baseQuotePending && !obj.couponQuotePending) {
                $box.addClass('err').append(
                    $('<button type="button" class="gfcb-base-quote-retry"></button>')
                        .text('بررسی دوباره قیمت')
                        .on('click', function(){
                            if (obj.submitting || obj.baseQuotePending || obj.couponQuotePending) return;
                            GFCB.invalidateBaseQuote(obj);
                            obj.calc();
                        })
                );
            }
        });
        if (!GFCB.hasCurrentBaseQuote(obj)) setNext(obj.$nextStep, false);
        updatePaymentButton(obj);
    };

    GFCB.resolveBaseQuote = function(obj, eligible){
        if (!GFCB.usesBaseQuote(obj)) return null;
        obj.baseQuoteEligible = !!eligible
            && !obj.baseQuoteCalendarLoading
            && !addonSelectionError(obj)
            && Array.isArray(obj.sel) && obj.sel.length > 0;
        if (!obj.baseQuoteEligible) {
            GFCB.invalidateBaseQuote(obj);
            GFCB.renderBaseQuoteState(obj);
            return null;
        }
        var key = GFCB.pricingSelectionKey(obj);
        if (!GFCB.hasCurrentBaseQuote(obj)
            && !obj.couponQuotePending
            && obj.baseQuoteAttemptKey !== key) {
            GFCB.invalidateBaseQuote(obj);
            obj.baseQuoteAttemptKey = key;
            GFCB.requestBaseQuote(obj, function(){
                obj.calc();
            }, function(){
                obj.calc();
            });
        }
        GFCB.renderBaseQuoteState(obj);
        return GFCB.hasCurrentBaseQuote(obj) ? obj.basePricing : null;
    };

    GFCB.cancelBaseQuote = function(obj){
        if (!obj) return;

        obj.baseQuoteSeq = Number(obj.baseQuoteSeq || 0) + 1;

        var pending = obj.baseQuoteRequest;

        obj.baseQuoteRequest = null;
        obj.baseQuotePending = false;
        obj.baseQuoteKey = '';
        obj.baseQuoteSignature = '';
        obj.basePricing = null;
        obj.baseQuoteError = '';

        if (
            pending
            && typeof pending.abort === 'function'
            && pending.readyState !== 4
        ) {
            pending.abort();
        }
    };

    GFCB.requestBaseQuote = function(obj, onSuccess, onError){
        if (
            !obj
            || !obj.$r
            || typeof obj.$r.attr !== 'function'
        ) {
            if (typeof onError === 'function') {
                onError({
                    code: 'instance',
                    message: 'ویجت معتبر پیدا نشد.'
                });
            }

            return false;
        }

        GFCB.cancelBaseQuote(obj);

        var seq = obj.baseQuoteSeq;

        function fail(message, code){
            if (seq !== obj.baseQuoteSeq) return;

            obj.baseQuoteRequest = null;
            obj.baseQuotePending = false;
            obj.baseQuoteKey = '';
            obj.baseQuoteSignature = '';
            obj.basePricing = null;
            obj.baseQuoteError = String(
                message || 'بررسی قیمت انجام نشد.'
            );

            if (typeof onError === 'function') {
                onError({
                    code: code,
                    message: obj.baseQuoteError
                });
            }
        }

        var mode = String(obj.$r.attr('data-mode') || '');
        if (mode === 'period' && ['weekly','monthly'].indexOf(obj.periodType) >= 0) mode = obj.periodType;
        if (['daily','hourly','weekly','monthly'].indexOf(mode) < 0
            || !Array.isArray(obj.sel) || !obj.sel.length) {
            fail('ابتدا یک واحد معتبر رزرو انتخاب کنید.', 'selection');
            return false;
        }

        var booking = buildBookingData(obj);
        delete booking.base_quote_signature;

        var key = GFCB.pricingSelectionKey(obj);

        obj.baseQuotePending = true;

        var xhr = $.ajax({
            url: ajaxUrl(),
            type: 'POST',
            dataType: 'json',
            timeout: 15000,
            data: {
                action: 'gfcb_apply_coupon',
                quote_only: '1',
                nonce: nonce(),
                calendar_id: obj.$r.attr('data-calendar-id'),
                booking_data: JSON.stringify(booking)
            }
        });

        obj.baseQuoteRequest = xhr;

        xhr.done(function(res){
            if (seq !== obj.baseQuoteSeq) return;

            if (key !== GFCB.pricingSelectionKey(obj)) {
                fail(
                    'انتخاب‌ها تغییر کرده‌اند؛ قیمت را دوباره بررسی کنید.',
                    'stale'
                );

                return;
            }

            var data = (
                res
                && res.success === true
                && res.data
            )
                ? res.data
                : null;

            var p = data ? data.pricing : null;
            var signature = data
                ? data.base_quote_signature
                : '';

            if (
                !p
                || data.scope !== 'base_without_fields_credit_wallet'
                || data.calendar_type !== mode
                || typeof p.total !== 'number'
                || !Number.isFinite(p.total)
                || p.total < 0
                || !Array.isArray(p.items)
                || p.items.length !== obj.sel.length
                || typeof signature !== 'string'
                || !/^[0-9a-f]{64}$/.test(signature)
            ) {
                fail(
                    res && res.data && res.data.message
                        ? res.data.message
                        : 'پاسخ قیمت معتبر نیست.',
                    'response'
                );

                return;
            }

            var amountsValid = [
                'subtotal', 'time_discount_amount', 'discount_amount',
                'coupon_amount', 'pre_tax_total', 'addons_total',
                'tax_percent', 'tax_amount'
            ].every(function(name){
                return typeof p[name] === 'number'
                    && Number.isFinite(p[name]) && p[name] >= 0;
            });
            var linesValid = p.items.every(function(item){
                return item && typeof item.line_total === 'number'
                    && Number.isFinite(item.line_total) && item.line_total >= 0;
            });
            if (!amountsValid || !linesValid
                || !addonQuoteMatches(booking.addon_quantities, p)
                || typeof p.tax_enabled !== 'boolean'
                || typeof p.time_discount_active !== 'boolean'
                || !Number.isSafeInteger(p.time_discount_revision)
                || p.time_discount_revision < 0) {
                fail('اجزای پاسخ قیمت معتبر نیستند.', 'response');
                return;
            }

            if (
                String(p.price_mode) !== String(obj.priceMode)
                || Number(p.users) !== Number(booking.users)
                || Number(p.qty) !== Number(booking.qty)
                || (
                    mode === 'hourly'
                    && Number(p.slot_minutes)
                        !== Number(obj.slotMinutes)
                )
                || (
                    priceModeIsTiered(obj.priceMode)
                    && p._tier_index
                        !== Number(booking.tier_index)
                )
            ) {
                fail(
                    'تنظیمات قیمت یا واحد انتخابی تغییر کرده است؛ صفحه را تازه کنید.',
                    'settings'
                );

                return;
            }

            obj.baseQuoteRequest = null;
            obj.baseQuotePending = false;
            obj.baseQuoteError = '';
            obj.baseQuoteKey = key;
            obj.baseQuoteSignature = signature;
            obj.basePricing = p;

            if (typeof onSuccess === 'function') {
                onSuccess({
                    pricing: p,
                    signature: signature,
                    selectionKey: key
                });
            }
        }).fail(function(response, status){
            if (seq !== obj.baseQuoteSeq) return;

            var data = response && response.responseJSON
                ? response.responseJSON.data
                : null;

            fail(
                data && data.message
                    ? data.message
                    : status === 'timeout'
                        ? 'مهلت بررسی قیمت پایان یافت؛ دوباره قیمت را بررسی کنید.'
                        : 'ارتباط برای بررسی قیمت انجام نشد.',
                data && typeof data.code === 'string'
                    ? data.code
                    : status === 'abort' ? 'abort'
                        : status === 'timeout' ? 'timeout' : 'network'
            );
        }).always(function(){
            if (seq !== obj.baseQuoteSeq) return;

            obj.baseQuoteRequest = null;
            obj.baseQuotePending = false;
        });

        return true;
    };

    GFCB.sharedResetCoupon = function(silent){
        this._couponRequestId = Number(
            this._couponRequestId || 0
        ) + 1;

        GFCB.setCouponPending(this, false);

        this.$couponApply
            .prop('disabled', false)
            .text('اعمال');

        var hadCoupon = !!(this.coupon || this.couponAmount);

        this.serverPricing = null;
        this.serverPricingKey = '';

        if (!hadCoupon && silent) return;

        this.coupon = '';
        this.couponAmount = 0;
        this.serverTotal = null;
        this.serverPreTax = null;
        this.serverTaxAmount = null;

        if (this.$couponInput.length) this.$couponInput.val('');
        if (this.$couponApplied.length) this.$couponApplied.removeClass('show');
        if (this.$couponAppliedCode.length) this.$couponAppliedCode.text('');

        if (!this.$couponMsg.length) return;

        if (!silent && hadCoupon){
            this.$couponMsg.removeClass('ok').addClass('err').text('سفارش تغییر کرد؛ لطفاً کد تخفیف را دوباره وارد و اعمال کنید.');
        } else {
            this.$couponMsg.removeClass('ok err').text('');
        }
    };
   GFCB.sharedClearCoupon = function(userInitiated){
        this.resetCoupon(true);

        if (userInitiated && this.$couponMsg.length){
            this.$couponMsg.removeClass('err').addClass('ok').text('کد تخفیف حذف شد.');
        }

        this.calc();
    };
    // مدل «اولویت با پرداخت»: منطق hold حذف شده است. این متد برای سازگاری با
    // فراخوانی‌های موجود باقی مانده ولی کاری انجام نمی‌دهد.
    GFCB.sharedScheduleHold = function(){};
    function initAll(){
        $('.gfcb-widget').each(function(){
            var $w = $(this);

            if ($w.attr('data-gfcb-init') === '1') return;

            try {
                var mode = String($w.data('mode') || '');

                var key = (mode === 'hourly' || mode === 'period') ? mode : 'daily';
                var Ctor = (GFCB.widgets && GFCB.widgets[key]) ? GFCB.widgets[key] : null;

                if (!Ctor){
                    // فایل ویجت هنوز ثبت نشده؛ data-init نمی‌زنیم تا تلاش بعدی initAll آن را راه‌اندازی کند.
                    return;
                }

                var inst = new Ctor($w);

                if (inst){
                    $w.data('gfcbInstance', inst);
                    if (typeof gfcbBindInfoNav === 'function'){ gfcbBindInfoNav(inst); }
                }

                $w.attr('data-gfcb-init', '1');
            } catch(e){
                $w.removeAttr('data-gfcb-init');

                if (window.console) {
                    console.error('GFCB init error:', e);
                }

                $w.find('.gfcb-grid, .gfcb-cal-body, .gfcb-period-list').html(
                    '<div class="gfcb-loading">خطا در راه‌اندازی تقویم. لطفاً صفحه را رفرش کنید.</div>'
                );
            }
        });
    }

    $(function(){
        // در فوتر ممکن است DOM ready قبلاً رخ داده باشد؛ کمی تأخیر می‌دهیم تا فایل‌های ویجت‌ها ثبت شوند.
        setTimeout(initAll, 0);
    });

    if (window.MutationObserver) {
        var observer = new MutationObserver(function(){
            if ($('.gfcb-widget:not([data-gfcb-init="1"])').length) {
                setTimeout(initAll, 0);
            }
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }

    $(window).on('load', function(){
        initAll();
        setTimeout(initAll, 300);
        setTimeout(initAll, 1000);
    });

    /* ============================================================
     *  موتور منطق شرطی فیلدهای مشتری (فاز ۴).
     *  هر فیلد دارای data-cl بر اساس مقدار فیلد کنترل‌کننده (data-field-id)
     *  نمایش یا مخفی می‌شود.
     * ============================================================ */
    (function(){
        function fieldValue($scope, fieldId){
            var $row = $scope.find('.gfcb-cf-row[data-field-id="'+fieldId+'"]');
            if (!$row.length) return '';
            var type = ($row.data('type') || '').toString();
            if (type === 'checkbox'){
                var vals = [];
                $row.find('input:checked').each(function(){ vals.push(enNum($(this).val())); });
                return vals;
            }
            if (type === 'radio' || type === 'gender'){
                return enNum($row.find('input:checked').val() || '');
            }
            if (type === 'birthdate'){
                return enNum(
                    $row.find('.gfcb-cf-input').first().val() || ''
                );
            }
            return enNum($row.find('.gfcb-cf-input').first().val() || '');
        }

        function condMet(cl, current){
            var target = enNum(String(cl.value == null ? '' : cl.value)).trim();
            var isEqual;
            if (Array.isArray(current)){
                isEqual = current.map(function(v){ return String(v).trim(); }).indexOf(target) !== -1;
            } else {
                isEqual = String(current).trim() === target;
            }
            return (cl.operator === 'isnot') ? !isEqual : isEqual;
        }

        function applyLogic($scope){
            $scope.find('.gfcb-cf-row[data-cl]').each(function(){
                var $row = $(this);
                var cl;
                try { cl = JSON.parse($row.attr('data-cl')); } catch(e){ return; }
                if (!cl || !cl.enabled || !cl.field) return;

                var current = fieldValue($scope, String(cl.field));
                var met = condMet(cl, current);

                // action=show → وقتی شرط برقرار است نمایش؛ action=hide → وقتی برقرار است مخفی.
                var show = (cl.action === 'hide') ? !met : met;

                $row.toggleClass('gfcb-cf-hidden', !show);
                // فیلدهای مخفی، اجباری‌بودنشان موقتاً برداشته شود تا اعتبارسنجی فرانت گیر نکند.
                $row.find('.gfcb-cf-input').each(function(){
                    if (show){
                        if ($(this).data('req-cl')){ $(this).attr('data-required','1').removeData('req-cl'); }
                    } else {
                        if ($(this).attr('data-required')){ $(this).data('req-cl',1).removeAttr('data-required'); }
                    }
                });
            });
        }

        $(document).on('input change', '.gfcb-widget .gfcb-custom-fields .gfcb-cf-input', function(){
            applyLogic($(this).closest('.gfcb-widget'));
        });

        $(window).on('load', function(){
            $('.gfcb-widget').each(function(){ applyLogic($(this)); });
            setTimeout(function(){ $('.gfcb-widget').each(function(){ applyLogic($(this)); }); }, 400);
        });
    })();

    /* ============================================================
     *  فیلد تأیید تلفن (OTP) — ارسال و تأیید کد (فاز ۵).
     * ============================================================ */
    (function(){
        function state($otp){
            var value = $otp.data('gfcbOtpState');

            if (!value) {
                value = {
                    version: 0,
                    request: null,
                    timer: null,
                    until: 0,
                    busy: false,
                    action: ''
                };

                $otp.data('gfcbOtpState', value);
            }

            return value;
        }

        function mobileValue($otp){
            return enNum(
                String(
                    $otp.find('.gfcb-otp-mobile').val() || ''
                )
            ).trim();
        }

        function msg($otp, text, cls){
            $otp.find('.gfcb-otp-msg')
                .removeClass('ok err')
                .addClass(cls || '')
                .text(text || '');
        }

        function responseMessage(response, fallback){
            var data = response && response.data;

            return data && typeof data.message === 'string'
                ? data.message
                : fallback;
        }

        function buttons($otp){
            var current = state($otp);
            var verified = $otp.attr('data-verified') === '1';

            var left = Math.max(
                0,
                Math.ceil(
                    (current.until - Date.now()) / 1000
                )
            );

            var sendLabel = verified
                ? 'شماره تأیید شد'
                : current.busy && current.action === 'send'
                    ? 'در حال ارسال'
                    : left > 0
                        ? 'ارسال دوباره (' + faNum(left) + ')'
                        : 'دریافت کد';

            var verifyLabel = verified
                ? 'تأیید شد'
                : current.busy && current.action === 'verify'
                    ? 'در حال بررسی'
                    : 'تأیید شماره';

            $otp.find('.gfcb-otp-send')
                .prop(
                    'disabled',
                    verified || current.busy || left > 0
                )
                .text(sendLabel);

            $otp.find('.gfcb-otp-check')
                .prop(
                    'disabled',
                    verified || current.busy
                )
                .text(verifyLabel);

            $otp.find('.gfcb-otp-mobile, .gfcb-otp-code')
                .prop(
                    'readonly',
                    verified || current.busy
                );

            $otp.attr(
                'aria-busy',
                current.busy ? 'true' : 'false'
            );
        }

        function reset($otp, message){
            var current = state($otp);
            var request = current.request;

            current.version++;
            current.request = null;
            current.busy = false;
            current.action = '';
            current.until = 0;

            if (current.timer !== null) {
                clearInterval(current.timer);
                current.timer = null;
            }

            if (
                request
                && typeof request.abort === 'function'
                && request.readyState !== 4
            ) {
                request.abort();
            }

            $otp.attr('data-verified', '0');
            $otp.find('.gfcb-otp-token').val('');
            $otp.find('.gfcb-otp-code').val('');

            buttons($otp);
            msg(
                $otp,
                message || '',
                message ? 'err' : ''
            );
        }

        function run($otp, action){
            var obj = $otp.closest('.gfcb-widget')
                .data('gfcbInstance');

            if (obj && obj.submitting) return;

            var current = state($otp);

            if (
                current.busy
                || $otp.attr('data-verified') === '1'
            ) {
                return;
            }

            if (
                action === 'send'
                && current.until > Date.now()
            ) {
                return;
            }

            var mobile = mobileValue($otp);

            if (!/^09[0-9]{9}$/.test(mobile)) {
                msg(
                    $otp,
                    'شماره همراه را به‌صورت ۱۱ رقمی و با ۰۹ وارد کنید.',
                    'err'
                );
                return;
            }

            var code = enNum(
                String(
                    $otp.find('.gfcb-otp-code').val() || ''
                )
            ).trim();

            if (
                action === 'verify'
                && !/^[0-9]{5}$/.test(code)
            ) {
                msg(
                    $otp,
                    'کد پنج‌رقمی پیامک‌شده را وارد کنید.',
                    'err'
                );
                return;
            }

            if (action === 'send') {
                reset($otp, '');
            }

            current = state($otp);
            current.version++;
            current.busy = true;
            current.action = action;

            var version = current.version;
            var sent = false;

            $otp.find('.gfcb-otp-mobile').val(mobile);
            buttons($otp);
            msg($otp, '', '');

            var payload = {
                action: action === 'send'
                    ? 'gfcb_otp_send'
                    : 'gfcb_otp_verify',
                nonce: nonce(),
                mobile: mobile
            };

            if (action === 'verify') {
                payload.code = code;
            }

            current.request = $.post(
                ajaxUrl(),
                payload
            ).done(function(response){
                if (
                    version !== current.version
                    || mobileValue($otp) !== mobile
                ) {
                    return;
                }

                if (!response || !response.success) {
                    msg(
                        $otp,
                        responseMessage(
                            response,
                            action === 'send'
                                ? 'ارسال کد انجام نشد.'
                                : 'تأیید کد انجام نشد.'
                        ),
                        'err'
                    );
                    return;
                }

                if (action === 'send') {
                    var ttl = Number(
                        response.data && response.data.ttl
                    );

                    if (
                        !Number.isFinite(ttl)
                        || ttl < 1
                        || ttl > 600
                    ) {
                        ttl = 120;
                    }

                    current.until = Date.now() + ttl * 1000;
                    sent = true;

                    $otp.find('.gfcb-otp-verify').show();

                    msg(
                        $otp,
                        responseMessage(
                            response,
                            'کد تأیید ارسال شد.'
                        ),
                        'ok'
                    );

                    current.timer = setInterval(function(){
                        if (
                            current.until <= Date.now()
                            || $otp.attr('data-verified') === '1'
                        ) {
                            clearInterval(current.timer);
                            current.timer = null;
                            current.until = 0;
                        }

                        buttons($otp);
                    }, 1000);

                    return;
                }

                var token = response.data
                    && response.data.token;

                if (
                    typeof token !== 'string'
                    || token === ''
                ) {
                    msg(
                        $otp,
                        'پاسخ تأیید معتبر نیست؛ دوباره تلاش کنید.',
                        'err'
                    );
                    return;
                }

                if (current.timer !== null) {
                    clearInterval(current.timer);
                    current.timer = null;
                }

                current.until = 0;

                $otp.attr('data-verified', '1');
                $otp.find('.gfcb-otp-token').val(token);

                msg(
                    $otp,
                    'شماره همراه با موفقیت تأیید شد.',
                    'ok'
                );
            }).fail(function(response, status){
                if (
                    version !== current.version
                    || status === 'abort'
                    || mobileValue($otp) !== mobile
                ) {
                    return;
                }

                msg(
                    $otp,
                    responseMessage(
                        response && response.responseJSON,
                        'ارتباط با سرور کامل نشد؛ دوباره تلاش کنید.'
                    ),
                    'err'
                );
            }).always(function(){
                if (version !== current.version) return;

                current.request = null;
                current.busy = false;
                current.action = '';

                if (mobileValue($otp) !== mobile) {
                    reset(
                        $otp,
                        'شماره همراه تغییر کرده است؛ کد جدید دریافت کنید.'
                    );
                    return;
                }

                buttons($otp);

                if (sent) {
                    $otp.find('.gfcb-otp-code')
                        .trigger('focus');
                }
            });
        }

        $(document).on(
            'click',
            '.gfcb-widget .gfcb-otp-send',
            function(event){
                event.preventDefault();

                run(
                    $(this).closest('.gfcb-otp'),
                    'send'
                );
            }
        );

        $(document).on(
            'click',
            '.gfcb-widget .gfcb-otp-check',
            function(event){
                event.preventDefault();

                run(
                    $(this).closest('.gfcb-otp'),
                    'verify'
                );
            }
        );

        $(document).on(
            'input',
            '.gfcb-widget .gfcb-otp-mobile',
            function(){
                reset(
                    $(this).closest('.gfcb-otp'),
                    ''
                );
            }
        );

        $(document).on(
            'gfcb:otpReset',
            '.gfcb-widget .gfcb-otp',
            function(event, message){
                reset(
                    $(this),
                    message || ''
                );
            }
        );
    })();

    /* ============================================================
     *  فیلد آپلود فایل (فاز ۱۲) — آپلود AJAX هنگام انتخاب فایل.
     * ============================================================ */
    (function(){
        function sync($wrap) {
            var ready = $wrap.find('.gfcb-cf-file-token').length;
            var pending = $wrap.find('.gfcb-cf-file-item.is-uploading').length;

            $wrap.attr('data-uploaded', ready ? '1' : '0');

            $wrap.find('.gfcb-cf-file-status')
                .removeClass('is-error')
                .text(
                    pending
                        ? 'در حال بارگذاری ' + pending + ' فایل'
                        : (ready ? ready + ' فایل آماده است.' : '')
                );
        }

        $(document).on('click', '.gfcb-widget .gfcb-cf-file-btn', function(e){
            e.preventDefault();

            $(this).closest('.gfcb-cf-file')
                .find('.gfcb-cf-file-input')
                .trigger('click');
        });

        $(document).on('click', '.gfcb-widget .gfcb-cf-file-remove', function(e){
            e.preventDefault();

            var $wrap = $(this).closest('.gfcb-cf-file');
            $(this).closest('.gfcb-cf-file-item').remove();

            $wrap.closest('.gfcb-cf-row')
                .find('.gfcb-cf-error')
                .text('');

            sync($wrap);
        });

        $(document).on('change', '.gfcb-widget .gfcb-cf-file-input', function(){
            var $wrap = $(this).closest('.gfcb-cf-file');
            var files = Array.from(this.files || []);
            var maxFiles = Number($wrap.attr('data-max-files'));
            var maxSize = Number($wrap.attr('data-max-size'));
            var $status = $wrap.find('.gfcb-cf-file-status');

            this.value = '';

            if (!files.length) return;

            if (
                $wrap.find('.gfcb-cf-file-item').length + files.length
                > maxFiles
            ) {
                $status.addClass('is-error')
                    .text('حداکثر ' + maxFiles + ' فایل قابل انتخاب است.');
                return;
            }

            files.forEach(function(file){
                var $item = $('<li class="gfcb-cf-file-item"></li>');
                var $copy = $('<div class="gfcb-cf-file-copy"></div>');
                var $name = $('<strong class="gfcb-cf-file-name"></strong>')
                    .text(file.name);
                var $message = $('<small></small>');
                var $remove = $('<button type="button" class="gfcb-cf-file-remove">حذف</button>')
                    .attr('aria-label', 'حذف ' + file.name);

                $copy.append($name, $message);
                $item.append($copy, $remove)
                    .appendTo($wrap.find('.gfcb-cf-file-list'));

                if (
                    file.size <= 0
                    || file.size > maxSize
                    || !/\.(jpg|jpeg|png|webp|pdf)$/i.test(file.name)
                ) {
                    $item.addClass('is-error');
                    $message.text('نوع یا حجم فایل مجاز نیست.');
                    sync($wrap);
                    return;
                }

                $item.addClass('is-uploading');
                $message.text('در حال بارگذاری');
                sync($wrap);

                var fd = new FormData();
                fd.append('action', 'gfcb_upload');
                fd.append('nonce', gfcb_front.nonce);
                fd.append('file', file);

                $.ajax({
                    url: gfcb_front.ajaxUrl,
                    type: 'POST',
                    data: fd,
                    dataType: 'json',
                    processData: false,
                    contentType: false
                }).done(function(res){
                    if (!$.contains(document, $item[0])) return;

                    if (
                        res
                        && res.success
                        && res.data
                        && typeof res.data.token === 'string'
                    ) {
                        $('<input type="hidden" class="gfcb-cf-input gfcb-cf-file-token">')
                            .attr('name', $wrap.attr('data-name'))
                            .val(res.data.token)
                            .appendTo($item);

                        $item.addClass('is-ready');
                        $message.text('بارگذاری شد');

                    } else {
                        $item.addClass('is-error');
                        $message.text(
                            res && res.data && res.data.message
                                ? res.data.message
                                : 'بارگذاری ناموفق بود.'
                        );
                    }

                }).fail(function(xhr){
                    if (!$.contains(document, $item[0])) return;

                    var response = xhr && xhr.responseJSON;

                    $item.addClass('is-error');
                    $message.text(
                        response && response.data && response.data.message
                            ? response.data.message
                            : 'ارتباط با سرور یا بارگذاری فایل ناموفق بود.'
                    );

                }).always(function(){
                    $item.removeClass('is-uploading');
                    sync($wrap);
                });
            });
        });
    })();

    /* ============================================================
     *  فیلد آدرس ترکیبی (فاز ۱۲) — وابستگی استان ← شهر.
     * ============================================================ */
    (function(){
        function fillCities($addr, selectedCity){
            var province = String(
                $addr.find('.gfcb-cf-addr-province').val() || ''
            );

            var source = typeof gfcb_front !== 'undefined' && gfcb_front.provinces
                ? gfcb_front.provinces
                : {};

            var cities = Array.isArray(source[province])
                ? source[province]
                : [];

            var selected = String(selectedCity || '');
            var $city = $addr.find('.gfcb-cf-addr-city');

            $city.empty().append(
                $('<option></option>').val('').text(
                    province ? 'انتخاب شهر' : 'ابتدا استان را انتخاب کنید'
                )
            );

            if (selected && cities.indexOf(selected) === -1) {
                $('<option></option>')
                    .val(selected)
                    .text(selected + ' — ثبت‌شده قبلی')
                    .appendTo($city);
            }

            cities.forEach(function(city){
                $('<option></option>')
                    .val(city)
                    .text(city)
                    .appendTo($city);
            });

            $city
                .val(province ? selected : '')
                .prop('disabled', !province);

            $addr.find('.gfcb-cf-city-status').text(
                !province
                    ? 'برای انتخاب شهر، ابتدا استان را مشخص کنید.'
                    : cities.length
                        ? cities.length + ' شهر در فهرست موجود است.'
                        : 'برای این استان شهری در فهرست موجود نیست.'
            );
        }

        function initAddr($addr){
            if ($addr.attr('data-address-initialized') === '1') return;

            fillCities(
                $addr,
                $addr.attr('data-selected-city')
                    || $addr.find('.gfcb-cf-addr-city').val()
                    || ''
            );

            $addr.attr('data-address-initialized', '1');
        }

        $(document).on('change', '.gfcb-cf-address .gfcb-cf-addr-province', function(){
            var $addr = $(this).closest('.gfcb-cf-address');

            $addr.attr('data-selected-city', '');
            fillCities($addr, '');

            $addr.attr('data-address-initialized', '1');
            $addr.find('.gfcb-cf-addr-city').trigger('change');
        });

        $(document).on('change', '.gfcb-cf-address .gfcb-cf-addr-city', function(){
            $(this)
                .closest('.gfcb-cf-address')
                .attr('data-selected-city', String($(this).val() || ''));
        });

        $(document).on(
            'focusin',
            '.gfcb-cf-address .gfcb-cf-addr-province, .gfcb-cf-address .gfcb-cf-addr-city',
            function(){
                initAddr($(this).closest('.gfcb-cf-address'));
            }
        );

        $(function(){
            $('.gfcb-cf-address').each(function(){
                initAddr($(this));
            });
        });
    })();

})(jQuery);