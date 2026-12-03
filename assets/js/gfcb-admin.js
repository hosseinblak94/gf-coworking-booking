(function ($) {
    'use strict';
    var fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];

    // توابع مشترک AJAX ادمین — یک تعریف واحد روی namespace سبک (رفع تکرار سه‌گانه).
    window.GFCB_ADM = window.GFCB_ADM || {};
    window.GFCB_ADM.ajax  = function(){ return (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.ajaxUrl : ajaxurl; };
    window.GFCB_ADM.nonce = function(){ return (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.nonce : ''; };

    function faNum(x){ return String(x).replace(/\d/g, function(d){ return fa[d]; }); }
    // هاله‌ی قرمز موقت روی یک باکس (چند ثانیه یا تا اصلاح).
    function gfcbBoxHalo($box2){
        if (!$box2 || !$box2.length) return;
        $box2.addClass('gfcb-box-invalid');
        clearTimeout($box2.data('gt'));
        $box2.data('gt', setTimeout(function(){ $box2.removeClass('gfcb-box-invalid'); }, 5000));
        $box2.off('input.gh change.gh').on('input.gh change.gh', 'input,select,textarea', function(){ $box2.removeClass('gfcb-box-invalid'); });
    }
    function esc(t){
        return $('<div>').text(t == null ? '' : t).html()
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
    // خنثی‌سازی کامل اسکرول روی فیلدهای عددی
    $(document).on('wheel', 'input[type=number]:focus', function(e){
        e.preventDefault();
    });


    function parseJsonSafe(v, fallback){
        if (typeof v === 'object' && v !== null) return v;
        try { return JSON.parse(v || ''); } catch(e){ return fallback; }
    }

    function pad2(n){
        n = Number(n) || 0;
        return String(n).padStart(2, '0');
    }

    function buildSlots(open, close, step){
        open = Math.max(0, Math.min(23, Number(open) || 8));
        close = Math.max(1, Math.min(24, Number(close) || 18));
        if (close <= open) close = Math.min(24, open + 1);
        step = (Number(step) === 30) ? 30 : 60;

        var out = [];
        var start = open * 60;
        var end = close * 60;

        for (var m = start; m + step <= end; m += step){
            var sh = Math.floor(m / 60);
            var sm = m % 60;
            var eh = Math.floor((m + step) / 60);
            var em = (m + step) % 60;

            out.push({
                start: pad2(sh) + ':' + pad2(sm) + ':00',
                end: pad2(eh) + ':' + pad2(em) + ':00',
                label: pad2(sh) + ':' + pad2(sm)
            });
        }

        return out;
    }


    // انتخاب‌گر ساعت دوکشویی → سینک با فیلد مخفی gfcb-c-until-time (مقدار HH:MM)
    $('body').on('change', '.gfcb-timepick .gfcb-tp-hh, .gfcb-timepick .gfcb-tp-mm', function(){
        var $box = $(this).closest('.gfcb-timepick');
        var hh = $box.find('.gfcb-tp-hh').val();
        var mm = $box.find('.gfcb-tp-mm').val();

        // اگر فقط یکی انتخاب شد، دیگری به‌طور پیش‌فرض پر شود تا مقدار معتبر بماند.
        if (hh && !mm){ mm = '00'; $box.find('.gfcb-tp-mm').val('00'); }
        if (mm && !hh){ hh = '00'; $box.find('.gfcb-tp-hh').val('00'); }

        var val = (hh && mm) ? (hh + ':' + mm) : '';
        $box.find('.gfcb-c-until-time').val(val);
    });

    /* ---------- قوانین تخفیف حجمی ---------- */
    function ruleRowHtml(days, pct, unit){
        return '<div class="gfcb-rule-row">' +
            '<span class="gfcb-rule-txt">با انتخاب</span>' +
            '<input type="number" class="gfcb-r-days" min="1" value="'+(days||'')+'">' +
            '<span class="gfcb-rule-txt gfcb-unit-txt">'+(unit||'روز،')+'</span>' +
            '<input type="number" class="gfcb-r-pct" min="1" max="100" value="'+(pct||'')+'">' +
            '<span class="gfcb-rule-txt">٪ تخفیف</span>' +
            '<button type="button" class="gfcb-r-del" title="حذف">×</button>' +
        '</div>';
    }

    function currentUnitWord(){
        var t = $('.gfcb-c-type').val() || 'daily';
        if (t === 'hourly')  return 'ساعت،';
        if (t === 'weekly')  return 'هفته،';
        if (t === 'monthly') return 'ماه،';
        return 'روز،';
    }

    $('body').on('click', '.gfcb-r-add', function(e){
        e.preventDefault();
        $('.gfcb-rules').append(ruleRowHtml('', '', currentUnitWord()));
    });
    $('body').on('click', '.gfcb-r-del', function(e){
        e.preventDefault();
        $(this).closest('.gfcb-rule-row').remove();
    });

    /* ---------- پله‌های قیمتی تعداد کاربر ---------- */
    function tierRowHtml(min, max, price, inventory){
        return '<div class="gfcb-tier-row gfcb-tier-row-flat">' +
            '<div class="gfcb-tf gfcb-tf-range">' +
                '<span class="gfcb-tf-lbl">تعداد نفرات</span>' +
                '<div class="gfcb-tf-inputs">' +
                    '<input type="number" class="gfcb-t-min" min="1" value="'+(min||'')+'" placeholder="از">' +
                    '<span class="gfcb-tf-dash">تا</span>' +
                    '<input type="number" class="gfcb-t-max" min="1" value="'+(max||'')+'" placeholder="تا">' +
                '</div>' +
            '</div>' +
            '<div class="gfcb-tf gfcb-tf-price">' +
                '<span class="gfcb-tf-lbl">قیمت (تومان)</span>' +
                '<input type="number" class="gfcb-t-price" min="0" step="1" value="'+(price||'')+'" placeholder="مثلاً ۱۰۰۰۰۰">' +
            '</div>' +
            '<div class="gfcb-tf gfcb-tf-inv gfcb-t-inv-wrap">' +
                '<span class="gfcb-tf-lbl">موجودی</span>' +
                '<input type="number" class="gfcb-t-inv" min="0" step="1" value="'+(inventory||'')+'">' +
            '</div>' +
            '<button type="button" class="gfcb-t-del" title="حذف">×</button>' +
        '</div>';
    }

    $('body').on('click', '.gfcb-t-add', function(e){
        e.preventDefault();
        $('.gfcb-tiers').append(tierRowHtml('', '', '', ''));
        applyPriceModeVisibility();
    });
    $('body').on('click', '.gfcb-t-del', function(e){
        e.preventDefault();
        $(this).closest('.gfcb-tier-row').remove();
    });

    /* ---------- نمایش/پنهان‌کردن فیلدها بر اساس نوع/حالت (نسخه A) ---------- */
    $('body').on('change', '.gfcb-c-type', function(){
        applyDefaultUntil($(this).val());
        applyPriceModeVisibility();
    });
    $('body').on('change', '.gfcb-c-pricemode, .gfcb-c-tierinv', function(){
        applyPriceModeVisibility();
    });

    // منطق نمایش شرطی ۳ حالت قیمت × ۴ نوع تقویم (نسخه A)
    function applyPriceModeVisibility(){
        var $f = $('.gfcb-cal-form');
        if (!$f.length) return;

        var type = ($f.find('.gfcb-c-type-locked').length
            ? $f.find('.gfcb-c-type-locked').val()
            : $f.find('.gfcb-c-type').val()) || 'daily';

        var pm  = $f.find('.gfcb-c-pricemode').val() || 'fixed';
        var tim = $f.find('.gfcb-c-tierinv').val() || 'shared';

        var isPeriod = (type === 'daily' || type === 'weekly' || type === 'monthly');
        var tiered   = (pm === 'tiered');
        var perTier  = tiered && (tim === 'per_tier');

        /* مرحله ۱: فیلدهای وابسته به نوع تقویم */
        $f.find('.gfcb-hourly-fields').toggle(type === 'hourly');   // شامل حالت انتخاب ساعتی (mode-field-inline)
        $f.find('.gfcb-hourly-until-field').toggle(type === 'hourly');
        $f.find('.gfcb-hourly-until-time-field').toggle(type === 'hourly');
        $f.find('.gfcb-period-row').toggle(isPeriod);               // حالت انتخاب + رزرو تا تاریخ (دوره‌ای)
        $f.find('.gfcb-offdays-field').toggle(type === 'daily' || type === 'hourly');
        $f.find('.gfcb-tierinv-field').toggle(tiered);

        /* مرحله ۲: قیمت پیش‌فرض فقط در حالت ثابت */
        $f.find('.gfcb-pricefixed-wrap').toggle(!tiered);

        /* مرحله ۲: موجودی پیش‌فرض در همه‌جز per_tier */
        var $defInv = $f.find('.gfcb-definv-wrap');
        $defInv.toggle(!perTier);
        $defInv.find('label').first().text(
            !tiered ? 'موجودی پیش‌فرض (تعداد واحد/اتاق)' : 'موجودی مشترک پله‌ها'
        );

        /* مرحله ۲: پله‌ها و ستون موجودی پله */
        $f.find('.gfcb-tiers-wrap').toggle(tiered);
        $f.find('.gfcb-t-inv-wrap').toggle(perTier);

        /* واژه‌ی واحد در قوانین تخفیف حجمی */
        $f.find('.gfcb-rules .gfcb-unit-txt').text(currentUnitWord());

        /* بازتنظیم ستون‌بندی ردیف قیمت */
        var $priceRow = $f.find('.gfcb-wz-price-row');
        if ($priceRow.length) {
            var vis = $priceRow.children('.gfcb-wz-col').filter(function(){
                return $(this).css('display') !== 'none';
            }).length;
            $priceRow.css('grid-template-columns', 'repeat(' + Math.max(1, vis) + ', minmax(0, 1fr))');
        }
    }
    
    function applyCouponVisibility(){
        /* تیک دوم، بخش قوانین تخفیف حجمی (عنوان + دکمه افزودن + لیست) را کنترل می‌کند */
        var volEnabled = $('.gfcb-c-enable-volrules').is(':checked');
        var $box = $('.gfcb-volume-discount-box');
        var $title = $('.gfcb-discount-title');
        var $add = $('.gfcb-discount-head-right .gfcb-r-add');

        if (volEnabled) {
            $box.removeClass('gfcb-hidden');
            $title.removeClass('gfcb-hidden');
            $add.removeClass('gfcb-hidden');
        } else {
            $box.addClass('gfcb-hidden');
            $title.addClass('gfcb-hidden');
            $add.addClass('gfcb-hidden');
        }
    }
    $('body').on('change', '.gfcb-c-enable-coupon, .gfcb-c-enable-volrules', function(){
        applyCouponVisibility();
    });
    // اجرای اولیه روی هر فرم تقویم (ساخت و ویرایش) هنگام بارگذاری.
    $(function(){
        if ($('.gfcb-c-enable-volrules').length){ applyCouponVisibility(); }
    });
    // پیش‌فرض booking_until فقط برای تقویم جدید و وقتی فیلد خالی است
    function applyDefaultUntil(type){
        var $f = $('.gfcb-cal-form');
        if (!$f.length) return;
        if (String($f.data('is-new')) !== '1') return;
        var $until = $f.find('.gfcb-c-until');
        if ($.trim($until.val() || '') !== '') return; // کاربر خودش مقدار داده، دست نمی‌زنیم
        var defaults = $f.data('default-untils') || {};
        if (defaults && defaults[type]){
            $until.val(defaults[type]);
        }
    }
    /* ============================================================
     *  سازنده‌ی فرم مشتری (فاز B) — ردیفی/کارتی زیبا
     * ============================================================ */
    var GFCB_FF_TYPES = {
        text:'متن تک‌خطی', textarea:'متن چند خطی', email:'ایمیل', tel:'شماره تلفن',
        phone_verified:'تلفن با تأیید کد', national:'کد ملی', birthdate:'تاریخ تولد', number:'عدد', file:'آپلود فایل',address:'آدرس (استان/شهر)',
        select:'کشویی', radio:'دکمه رادیویی', checkbox:'چک‌باکس', gender:'جنسیت', paragraph:'متن توضیحی',
        consent:'پذیرش قوانین', calendar:'تقویم رزرو', page_break:'شکستن صفحه'
    };
    var GFCB_FF_OPTION_TYPES = ['select','radio','checkbox'];

    function ffTranslit(s){
        var key = String(s || '')
            .trim()
            .toLowerCase()
            .replace(/\s+/g, '_')
            .replace(/[^a-z0-9_]/g, '');

        return /[a-z0-9]/.test(key) ? key : '';
    }

    function ffOptionsToText(options){
        if(!Array.isArray(options)) return '';
        return options.map(function(o){
            if(o && typeof o==='object'){ return o.price>0 ? (o.label+'|'+o.price) : o.label; }
            return String(o);
        }).join('\n');
    }

    function ffCardHtml(f){
        f = f || { type:'text', width:'full', width_mobile:'full' };
        var type = f.type || 'text';
        var esc2 = function(t){ return esc(t==null?'':t); };

        var h = '';
        h += '<div class="gfcb-ff-card" data-type="'+esc2(type)+'" data-width="'+esc2(f.width||'full')+'" data-mwidth="'+esc2(f.width_mobile||'full')+'" data-field-id="'+esc2(f.field_id||'')+'">';

        // نوار بالای کارت: عنوان خلاصه + دکمه‌های عمل
        h +=   '<div class="gfcb-ff-card-head">';
        h +=     '<span class="gfcb-ff-drag" title="جابه‌جایی">≡</span>';
        h +=     '<span class="gfcb-ff-card-title"></span>';
        h +=     '<span class="gfcb-ff-card-wbadge"></span>';
        h +=     '<div class="gfcb-ff-quickwidth" title="عرض فیلد">';
        h +=       '<button type="button" class="gfcb-qw" data-w="third">¼</button>';
        h +=       '<button type="button" class="gfcb-qw" data-w="half">½</button>';
        h +=       '<button type="button" class="gfcb-qw" data-w="two_thirds">¾</button>';
        h +=       '<button type="button" class="gfcb-qw" data-w="full">▮</button>';
        h +=     '</div>';
        h +=     '<div class="gfcb-ff-card-actions">';
        h +=       '<button type="button" class="gfcb-ff-up" title="بالا">▲</button>';
        h +=       '<button type="button" class="gfcb-ff-down" title="پایین">▼</button>';
        h +=       '<button type="button" class="gfcb-ff-dup" title="کپی">⧉</button>';
        h +=       '<button type="button" class="gfcb-ff-del" title="حذف">✕</button>';
        h +=     '</div>';
        h +=   '</div>';

        // محل پیش‌نمایش زنده (توسط v6 پر می‌شود)
        h +=   '<div class="gfcb-ff-preview"></div>';

        // داده‌ی فیلد به‌صورت inputهای مخفی (سازگار با collectFormFields)
        h +=   '<div class="gfcb-ff-data" hidden>';
        h +=     '<input type="hidden" class="gfcb-ff-field-id" value="'+esc2(f.field_id||'')+'">';
        h +=     '<input type="hidden" class="gfcb-ff-type" value="'+esc2(type)+'">';
        h +=     '<input type="text" class="gfcb-ff-label" value="'+esc2(f.label||'')+'">';
        h +=     '<input type="text" class="gfcb-ff-key" value="'+esc2(f.key||'')+'">';
        h +=     '<input type="text" class="gfcb-ff-width" value="'+esc2(f.width||'full')+'">';
        h +=     '<input type="text" class="gfcb-ff-mwidth" value="'+esc2(f.width_mobile||'full')+'">';
        h +=     '<input type="text" class="gfcb-ff-size" value="'+esc2(f.input_size||f.size||'large')+'">';
        h +=     '<input type="text" class="gfcb-ff-system" value="'+esc2(f.system||'')+'">';
        h +=     '<input type="checkbox" class="gfcb-ff-required"'+(f.required?' checked':'')+'>';
        h +=     '<input type="text" class="gfcb-ff-ph" value="'+esc2(f.placeholder||'')+'">';
        h +=     '<input type="text" class="gfcb-ff-desc" value="'+esc2(f.desc||'')+'">';
        h +=     '<textarea class="gfcb-ff-options">'+esc2(ffOptionsToText(f.options))+'</textarea>';
        h +=     '<input type="number" class="gfcb-ff-unitprice" value="'+esc2(f.price||'')+'">';
        h +=     '<input type="text" class="gfcb-ff-default" value="'+esc2(f.default_value||'')+'">';
        h +=     '<input type="text" class="gfcb-ff-cssclass" value="'+esc2(f.css_class||'')+'">';
        h +=     '<input type="number" class="gfcb-ff-maxlen" value="'+esc2(f.maxlength||'')+'">';
        h +=     '<input type="checkbox" class="gfcb-ff-readonly"'+(f.readonly?' checked':'')+'>';
        h +=     '<input type="checkbox" class="gfcb-ff-hidelabel"'+(f.hide_label?' checked':'')+'>';
        h +=     '<input type="checkbox" class="gfcb-ff-remember"'+(f.remember?' checked':'')+'>';
        h +=     '<input type="hidden" class="gfcb-ff-condlogic" value="'+esc2(f.conditional_logic?JSON.stringify(f.conditional_logic):'')+'">';
        h +=     '<input type="checkbox" class="gfcb-ff-showpostcode"'+((f.show_postcode===0)?'':' checked')+'>';
        h +=   '</div>';

        h += '</div>';
        return h;
    }

    function ffToggleCardParts($card){
        var type=$card.find('.gfcb-ff-type').val();
        $card.attr('data-type',type);
        $card.find('.gfcb-ff-opts-wrap').toggle(GFCB_FF_OPTION_TYPES.indexOf(type)!==-1);
        $card.find('.gfcb-ff-unitprice-wrap').toggle(type==='number');
        var isPara=(type==='paragraph');
        $card.find('.gfcb-ff-key').closest('label').toggle(!isPara);
        $card.find('.gfcb-ff-sys-wrap').toggle(!isPara);
        $card.find('.gfcb-ff-reqbox').toggle(!isPara);
    }

    function ffParseOptions(text){
        return String(text||'').split('\n').map(function(l){return l.trim();}).filter(Boolean).map(function(l){
            var p=l.split('|');
            var label=(p[0]||'').trim();
            var price=p[1]?parseFloat(String(p[1]).replace(/[^0-9.]/g,''))||0:0;
            return {label:label, price:price};
        }).filter(function(o){return o.label;});
    }

    function collectFormFields($f){
        var out = [];
        var usedKeys = Object.create(null);
        var reservedKeys = Object.create(null);
        var $cards = $f.find('.gfcb-ff-card');

        $cards.each(function(){
            var existingKey = ffTranslit(
                $(this).find('.gfcb-ff-key').val()
            );

            if (existingKey) {
                reservedKeys[existingKey] = true;
            }
        });

        $cards.each(function(){
            var $c=$(this);
            var type=$c.find('.gfcb-ff-type').val()||'text';

            var fid = parseInt($c.find('.gfcb-ff-field-id').val(), 10) || 0;

            // نوع‌های ساختاری: فقط نوع و شناسه ذخیره می‌شوند.
            if(type==='calendar'){ out.push({type:'calendar', key:'calendar', field_id:fid}); return; }
            if(type==='page_break'){ out.push({type:'page_break', key:'page_break_'+Math.random().toString(36).slice(2,7), field_id:fid}); return; }

            var label = String(
                $c.find('.gfcb-ff-label').val() || ''
            ).trim();

            var key = ffTranslit(
                $c.find('.gfcb-ff-key').val()
            );

            if (type !== 'paragraph' && (!key || usedKeys[key])) {
                var suggestedKey = ffTranslit(label);

                if (
                    suggestedKey
                    && !usedKeys[suggestedKey]
                    && !reservedKeys[suggestedKey]
                ) {
                    key = suggestedKey;

                } else {
                    var baseKey = 'field_' + (
                        fid > 0 ? fid : out.length + 1
                    );

                    key = baseKey;
                    var suffix = 2;

                    while (usedKeys[key] || reservedKeys[key]) {
                        key = baseKey + '_' + suffix;
                        suffix++;
                    }
                }
            }

            if (key) {
                usedKeys[key] = true;
                $c.find('.gfcb-ff-key').val(key);
            }
            var item={
                field_id:fid,
                key:key, type:type, label:label,
                required: $c.find('.gfcb-ff-required').is(':checked')?1:0,
                width: $c.find('.gfcb-ff-width').val()||'full',
                width_mobile: $c.find('.gfcb-ff-mwidth').val()||'full',
                input_size: $c.find('.gfcb-ff-size').val()||'large'
            };
            var ph=String($c.find('.gfcb-ff-ph').val()||'').trim();
            if(ph) item.placeholder=ph;
            var desc=String($c.find('.gfcb-ff-desc').val()||'').trim();
            if(desc) item.desc=desc;
            var sys=$c.find('.gfcb-ff-system').val()||'';
            if(sys) item.system=sys;
            var dv=String($c.find('.gfcb-ff-default').val()||'').trim();
            if(dv) item.default_value=dv;
            var cc=String($c.find('.gfcb-ff-cssclass').val()||'').trim();
            if(cc) item.css_class=cc;
            var ml=parseInt($c.find('.gfcb-ff-maxlen').val(),10)||0;
            if(ml>0) item.maxlength=ml;
            if($c.find('.gfcb-ff-readonly').is(':checked')) item.readonly=1;
            if($c.find('.gfcb-ff-hidelabel').is(':checked')) item.hide_label=1;
            if($c.find('.gfcb-ff-remember').is(':checked')) item.remember=1;
            if(type==='address'){ item.show_postcode=$c.find('.gfcb-ff-showpostcode').is(':checked')?1:0; }
            var clRaw=$c.find('.gfcb-ff-condlogic').val()||'';
            if(clRaw){ try{ item.conditional_logic=JSON.parse(clRaw); }catch(e){} }
            if(GFCB_FF_OPTION_TYPES.indexOf(type)!==-1){
                item.options=ffParseOptions($c.find('.gfcb-ff-options').val());
            }
            if(type==='number'){
                var up=parseFloat($c.find('.gfcb-ff-unitprice').val())||0;
                if(up>0) item.price=up;
            }
            out.push(item);
        });
        return out;
    }

    function ffInit(){
        var $wrap=$('.gfcb-form-fields');
        if(!$wrap.length) return;
        var $list=$wrap.find('.gfcb-ff-list');
        var raw=$wrap.attr('data-fields')||'[]';
        var fields=[];
        try{ fields=JSON.parse(raw); }catch(e){ fields=[]; }
        $list.empty();
        fields.forEach(function(f){ $list.append(ffCardHtml(f)); });
        $list.find('.gfcb-ff-card').each(function(){ ffToggleCardParts($(this)); });
    }

    $('body').on('change', '.gfcb-ff-type', function(){ ffToggleCardParts($(this).closest('.gfcb-ff-card')); });
    $('body').on('click', '.gfcb-ff-add', function(e){
        e.preventDefault();
        var $list=$(this).closest('.gfcb-form-fields').find('.gfcb-ff-list');
        $list.append(ffCardHtml({type:'text',width:'full'}));
        ffToggleCardParts($list.find('.gfcb-ff-card').last());
    });
    $('body').on('click', '.gfcb-ff-del', function(e){ e.preventDefault(); $(this).closest('.gfcb-ff-card').remove(); });
    $('body').on('click', '.gfcb-ff-up', function(e){
        e.preventDefault(); var $c=$(this).closest('.gfcb-ff-card'); var $p=$c.prev('.gfcb-ff-card');
        if($p.length) $c.insertBefore($p);
    });
    $('body').on('click', '.gfcb-ff-down', function(e){
        e.preventDefault(); var $c=$(this).closest('.gfcb-ff-card'); var $n=$c.next('.gfcb-ff-card');
        if($n.length) $c.insertAfter($n);
    });
    $('body').on('click', '.gfcb-ff-defaults', function(e){
        e.preventDefault();
        var $list=$(this).closest('.gfcb-form-fields').find('.gfcb-ff-list');
        var defs=[
            {key:'first_name',type:'text',label:'نام',required:1,width:'half'},
            {key:'last_name',type:'text',label:'نام خانوادگی',required:1,width:'half'},
            {key:'gender',type:'gender',label:'جنسیت',required:0,width:'half'},
            {key:'national',type:'national',label:'کد ملی',required:0,width:'half'},
            {key:'birthdate',type:'birthdate',label:'تاریخ تولد',required:0,width:'full'},
            {key:'mobile',type:'tel',label:'شماره تلفن همراه',required:1,width:'half',system:'mobile'},
            {key:'email',type:'email',label:'ایمیل',required:0,width:'half',system:'email'}
        ];
        defs.forEach(function(d){ $list.append(ffCardHtml(d)); });
        $list.find('.gfcb-ff-card').each(function(){ ffToggleCardParts($(this)); });
    });

    ffInit();

    /* ==========================================================
       GFCB — Field Designer v6 (clean, Gravity-style)
       کارت = فقط پیش‌نمایش؛ همه‌ی تنظیمات در پنل کناری.
       ========================================================== */
    (function(){
        var $wrap = $('.gfcb-form-fields');
        if (!$wrap.length || $wrap.data('designer-v6')) return;
        $wrap.data('designer-v6', true);

        var $list = $wrap.find('.gfcb-ff-list');
        var $buttons = $wrap.find('.gfcb-ff-buttons');
        var $coupon = $wrap.find('.gfcb-ff-coupon');

        $wrap.find('.gfcb-ffpv, .gfcb-ffd-shell, .gfcb-fdv4, .gfcb-fdv5').remove();

        var $builder    = $('<div class="gfcb-fd6"></div>');
        var $canvasCol  = $('<div class="gfcb-fd6-canvas-col"></div>');
        var $sideCol    = $('<div class="gfcb-fd6-side-col"></div>');
        var $canvasHead = $('<div class="gfcb-fd6-canvas-head"><div><b>صفحه فرم</b><span>همان چیزی که کاربر می‌بیند</span></div><div class="gfcb-fd6-device"><button type="button" class="active" data-device="desktop">دسکتاپ</button><button type="button" data-device="mobile">موبایل</button></div></div>');
        var $canvas     = $('<div class="gfcb-fd6-canvas is-desktop"></div>');
        var $library    = $('<div class="gfcb-fd6-panel gfcb-fd6-library"><h4>افزودن فیلد</h4></div>');
        var $settings   = $('<div class="gfcb-fd6-panel gfcb-fd6-settings"><div class="gfcb-fd6-empty">یک فیلد را در صفحه فرم انتخاب کنید تا تنظیماتش را ببینید.</div></div>');

        $list.before($builder);
        $canvas.append($list);
        $canvasCol.append($canvasHead).append($canvas);

        // نوار تب سبک Gravity: افزودن فیلد / پیکربندی فیلد
        var $sideTabs = $('<div class="gfcb-fd6-tabs">' +
            '<button type="button" class="gfcb-fd6-tab active" data-panel="library">افزودن فیلد</button>' +
            '<button type="button" class="gfcb-fd6-tab" data-panel="settings">پیکربندی فیلد</button>' +
        '</div>');

        $sideCol.append($sideTabs).append($library).append($settings);
        $builder.append($canvasCol).append($sideCol);

        // نمایش پنل فعال بر اساس تب.
        function fd6ShowPanel(panel){
            var isSettings = (panel === 'settings');
            $sideTabs.find('.gfcb-fd6-tab').removeClass('active')
                     .filter('[data-panel="'+panel+'"]').addClass('active');
            $library.toggle(!isSettings);
            $settings.toggle(isSettings);
        }
        $sideTabs.on('click', '.gfcb-fd6-tab', function(){
            fd6ShowPanel($(this).data('panel'));
        });
        // پیش‌فرض: تب افزودن فیلد.
        fd6ShowPanel('library');

        var groups = {
            basic:     [['text','متن تک‌خطی'], ['textarea','متن چندخطی'], ['email','ایمیل'], ['tel','موبایل'], ['phone_verified','تلفن با تأیید کد']],
            advanced:  [['national','کد ملی'], ['birthdate','تاریخ تولد'], ['number','عدد'], ['paragraph','متن توضیحی'], ['file','آپلود فایل'], ['address','آدرس (استان/شهر)']],
            choices:   [['select','کشویی'], ['radio','دکمه رادیویی'], ['checkbox','چک‌باکس'], ['gender','جنسیت'], ['consent','پذیرش قوانین']],
            structure: [['calendar','تقویم رزرو'], ['page_break','شکستن صفحه']]
        };
        var groupTitles = {basic:'فیلدهای پایه', advanced:'فیلدهای پیشرفته', choices:'فیلدهای انتخابی', structure:'ساختار فرم'};

        var widthMap = {full:'تمام‌عرض', two_thirds:'دوسوم', half:'نصف', third:'یک‌سوم'};
        var sizeMap  = {small:'کوچک', medium:'متوسط', large:'بزرگ'};

        function esc2(t){ return String(t==null?'':t).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
        function selected(){ return $list.find('.gfcb-ff-card.is-selected').first(); }
        function typeLabel(type){ return (typeof GFCB_FF_TYPES!=='undefined' && GFCB_FF_TYPES[type]) ? GFCB_FF_TYPES[type] : (type||'فیلد'); }
        function isOptionType(t){ return (typeof GFCB_FF_OPTION_TYPES!=='undefined' ? GFCB_FF_OPTION_TYPES : ['select','radio','checkbox']).indexOf(t)!==-1; }

        function read($c){
            return {
                field_id:$c.find('.gfcb-ff-field-id').val()||'',
                type:$c.find('.gfcb-ff-type').val()||'text',
                label:$c.find('.gfcb-ff-label').val()||'',
                key:$c.find('.gfcb-ff-key').val()||'',
                width:$c.find('.gfcb-ff-width').val()||'full',
                width_mobile:$c.find('.gfcb-ff-mwidth').val()||'full',
                input_size:$c.find('.gfcb-ff-size').val()||'large',
                system:$c.find('.gfcb-ff-system').val()||'',
                required:$c.find('.gfcb-ff-required').is(':checked')?1:0,
                default_value:$c.find('.gfcb-ff-default').val()||'',
                css_class:$c.find('.gfcb-ff-cssclass').val()||'',
                maxlength:$c.find('.gfcb-ff-maxlen').val()||'',
                condlogic:$c.find('.gfcb-ff-condlogic').val()||'',
                show_postcode:$c.find('.gfcb-ff-showpostcode').is(':checked')?1:0,
                readonly:$c.find('.gfcb-ff-readonly').is(':checked')?1:0,
                hide_label:$c.find('.gfcb-ff-hidelabel').is(':checked')?1:0,
                remember:$c.find('.gfcb-ff-remember').is(':checked')?1:0,
                placeholder:$c.find('.gfcb-ff-ph').val()||'',
                desc:$c.find('.gfcb-ff-desc').val()||'',
                options:$c.find('.gfcb-ff-options').val()||'',
                price:$c.find('.gfcb-ff-unitprice').val()||''
            };
        }
        function parseChoices(text){
            return String(text||'').split('\n').map(function(l){return $.trim(l);}).filter(Boolean).map(function(l){
                var p=l.split('|'); return {label:$.trim(p[0]||''), price:p[1]?(parseFloat(String(p[1]).replace(/[^0-9.]/g,''))||0):0};
            }).filter(function(o){return o.label;});
        }

        function fieldPreview(d){
            var label=esc2(d.label || typeLabel(d.type));
            var req=d.required?'<span class="req">*</span>':'';
            var ph=esc2(d.placeholder||'');
            var desc=d.desc?'<div class="pv-desc">'+esc2(d.desc)+'</div>':'';

            if(d.type==='calendar')  return '<div class="pv-structure pv-cal">📅 <b>تقویم رزرو</b><span>ویجت انتخاب زمان اینجا نمایش داده می‌شود</span></div>';
            if(d.type==='page_break')return '<div class="pv-structure pv-pb"><span>— شکستن صفحه —</span></div>';
            if(d.type==='paragraph') return '<div class="pv-field pv-para"><b>'+label+'</b><p>'+esc2(d.desc||'متن توضیحی')+'</p></div>';
            if(d.type==='phone_verified') return '<div class="pv-field"><label class="pv-label">'+label+' <span class="req">*</span></label><div class="pv-otp"><input type="tel" disabled placeholder="09xxxxxxxxx"><button type="button" disabled>ارسال کد</button></div>'+desc+'</div>';
            if(d.type==='consent') return '<div class="pv-field"><label class="pv-choice"><span class="pv-checkbox"></span> '+(esc2(d.label||'قوانین را می‌پذیرم'))+' <span class="req">*</span></label>'+desc+'</div>';
            if(d.type==='file') return '<div class="pv-field"><label class="pv-label">'+label+req+'</label><div class="pv-file"><button type="button" disabled>افزودن فایل‌ها</button><span>JPG/PNG/WEBP/PDF · انتخاب چند فایل و حذف از فهرست</span></div>'+desc+'</div>';
            if(d.type==='address') return '<div class="pv-field"><label class="pv-label">'+label+req+'</label><div class="pv-address"><select disabled><option>استان</option></select><select disabled><option>شهر</option></select><textarea disabled placeholder="نشانی کامل"></textarea></div>'+desc+'</div>';

            var inner='';
            if(d.type==='textarea') inner='<textarea disabled placeholder="'+ph+'"></textarea>';
            else if(d.type==='select'){
                inner='<select disabled><option>— انتخاب کنید —</option>';
                (parseChoices(d.options).length?parseChoices(d.options):[{label:'گزینه اول'}]).forEach(function(o){inner+='<option>'+esc2(o.label)+(o.price>0?' (+'+o.price+')':'')+'</option>';});
                inner+='</select>';
            } else if(d.type==='radio'||d.type==='gender'){
                var opts=d.type==='gender'?[{label:'مرد'},{label:'زن'},{label:'سایر'}]:(parseChoices(d.options).length?parseChoices(d.options):[{label:'گزینه اول'},{label:'گزینه دوم'}]);
                inner='<div class="pv-choices">';
                opts.forEach(function(o){inner+='<label class="pv-choice"><span class="pv-radio"></span> '+esc2(o.label)+(o.price>0?' (+'+o.price+')':'')+'</label>';});
                inner+='</div>';
            } else if(d.type==='checkbox'){
                var ch=parseChoices(d.options).length?parseChoices(d.options):[{label:'گزینه اول'},{label:'گزینه دوم'}];
                inner='<div class="pv-choices">';
                ch.forEach(function(o){inner+='<label class="pv-choice"><span class="pv-checkbox"></span> '+esc2(o.label)+(o.price>0?' (+'+o.price+')':'')+'</label>';});
                inner+='</div>';
            } else if(d.type==='birthdate'){
                inner='<div class="pv-birth"><input type="text" disabled placeholder="انتخاب تاریخ تولد"></div>';
            } else {
                var it=(d.type==='email'?'email':(d.type==='tel'?'tel':(d.type==='number'?'number':'text')));
                inner='<input type="'+it+'" disabled placeholder="'+ph+'">';
            }
            return '<div class="pv-field"><label class="pv-label">'+label+' '+req+'</label>'+inner+desc+'</div>';
        }

        function sync($c){
            if(typeof ffToggleCardParts==='function') ffToggleCardParts($c);
            var d=read($c);
            $c.attr({'data-type':d.type,'data-width':d.width,'data-mwidth':d.width_mobile,'data-size':d.input_size});
            $c.find('.gfcb-ff-preview').html(fieldPreview(d));
            var titleTxt = typeLabel(d.type) + (d.required ? ' *' : '');
            $c.find('.gfcb-ff-card-title').text(titleTxt).toggleClass('gfcb-ff-req-title', !!d.required);
            var idBadge = d.field_id ? ('شناسه: ' + d.field_id) : '';
            var badge = (d.type==='calendar'||d.type==='page_break') ? idBadge : ((widthMap[d.width]||d.width) + (idBadge ? ' · ' + idBadge : ''));
            $c.find('.gfcb-ff-card-wbadge').text(badge);
        }

        function optSelect(cls, map, v){
            var h='<select class="'+cls+'">';
            Object.keys(map).forEach(function(k){ h+='<option value="'+k+'"'+(v===k?' selected':'')+'>'+map[k]+'</option>'; });
            return h+'</select>';
        }
        function typeSelect(v){
            var h='<select class="fd6-type">', types=(typeof GFCB_FF_TYPES!=='undefined')?GFCB_FF_TYPES:{text:'متن'};
            Object.keys(types).forEach(function(k){ if(k==='calendar'||k==='page_break') return; h+='<option value="'+k+'"'+(v===k?' selected':'')+'>'+types[k]+'</option>'; });
            return h+'</select>';
        }
        function choiceEditor(text){
            var rows=parseChoices(text); if(!rows.length) rows=[{label:'گزینه اول',price:0},{label:'گزینه دوم',price:0}];
            var h='<div class="fd6-choices">';
            rows.forEach(function(o){ h+='<div class="fd6-choice-row"><input class="fd6-choice-label" type="text" value="'+esc2(o.label)+'" placeholder="عنوان گزینه"><input class="fd6-choice-price" type="number" min="0" value="'+esc2(o.price||'')+'" placeholder="قیمت"><button type="button" class="fd6-choice-del">×</button></div>'; });
            h+='<button type="button" class="button fd6-choice-add">+ افزودن گزینه</button></div>';
            return h;
        }
        function choicesToText(){
            var out=[];
            $settings.find('.fd6-choice-row').each(function(){
                var l=$.trim($(this).find('.fd6-choice-label').val()||''); var p=$.trim($(this).find('.fd6-choice-price').val()||'');
                if(l) out.push(l+(p&&Number(p)>0?'|'+p:''));
            });
            return out.join('\n');
        }

        // لیست فیلدهای دیگر (برای انتخاب فیلد کنترل‌کننده در منطق شرطی).
        function otherFieldsList($current){
            var list=[];
            $list.find('.gfcb-ff-card').each(function(){
                var $c=$(this);
                if($c.is($current)) return;
                var t=$c.find('.gfcb-ff-type').val()||'text';
                if(t==='paragraph'||t==='calendar'||t==='page_break') return;
                var fid=$c.find('.gfcb-ff-field-id').val()||'';
                var lbl=$c.find('.gfcb-ff-label').val()||('فیلد '+fid);
                if(fid) list.push({id:fid, label:lbl});
            });
            return list;
        }
        function condLogicOf($c){
            var raw=$c.find('.gfcb-ff-condlogic').val()||'';
            if(!raw) return null;
            try{ return JSON.parse(raw); }catch(e){ return null; }
        }
        function condLogicUI(d, $c){
            var cl=condLogicOf($c)||{enabled:0,action:'show',field:'',operator:'is',value:''};
            var others=otherFieldsList($c);
            var fieldOpts='<option value="">— انتخاب فیلد —</option>';
            others.forEach(function(o){
                fieldOpts+='<option value="'+esc2(o.id)+'"'+(String(cl.field)===String(o.id)?' selected':'')+'>'+esc2(o.label)+' (شناسه '+esc2(o.id)+')</option>';
            });
            var actSel='<select class="fd6-cl-action"><option value="show"'+(cl.action==='show'?' selected':'')+'>نمایش این فیلد</option><option value="hide"'+(cl.action==='hide'?' selected':'')+'>مخفی‌کردن این فیلد</option></select>';
            var opSel='<select class="fd6-cl-op"><option value="is"'+(cl.operator==='is'?' selected':'')+'>برابر باشد با</option><option value="isnot"'+(cl.operator==='isnot'?' selected':'')+'>برابر نباشد با</option></select>';
            return '<div class="fd6-block"><label class="fd6-check"><input type="checkbox" class="fd6-cl-enabled" '+(cl.enabled?'checked':'')+'> فعال‌سازی منطق شرطی</label>'+
                '<div class="fd6-cl-rows"'+(cl.enabled?'':' style="display:none;"')+'>'+
                    '<label>عمل'+actSel+'</label>'+
                    '<label>اگر فیلد<select class="fd6-cl-field">'+fieldOpts+'</select></label>'+
                    '<label>شرط'+opSel+'</label>'+
                    '<label>مقدار<input type="text" class="fd6-cl-value" value="'+esc2(cl.value||'')+'"></label>'+
                '</div></div>';
        }

        function renderSettings($c){
            if(!$c||!$c.length){ $settings.html('<div class="gfcb-fd6-empty">یک فیلد را در صفحه فرم انتخاب کنید.</div>'); return; }
            var d=read($c);

            if(d.type==='calendar'||d.type==='page_break'){
                var lbl=d.type==='calendar'?'تقویم رزرو':'شکستن صفحه';
                var hint=d.type==='calendar'?'این فیلد ویجت انتخاب زمان را نمایش می‌دهد و تنظیمات ندارد. جای آن را با جابه‌جایی تعیین کنید.':'فرم را به صفحه‌ی جدید می‌شکند و تنظیمات ندارد.';
                var idChipS = d.field_id ? '<span class="fd6-id-chip">شناسه: '+esc2(d.field_id)+'</span>' : '';
                $settings.html('<h4>'+lbl+' '+idChipS+'</h4><div class="fd6-note">'+hint+'</div>');
                return;
            }

            var isPara=d.type==='paragraph', hasChoices=isOptionType(d.type), isNumber=d.type==='number';
            var idChip = d.field_id ? '<span class="fd6-id-chip">شناسه: '+esc2(d.field_id)+'</span>' : '';
            $settings.html(
                '<h4>تنظیمات فیلد '+idChip+'</h4>'+
                '<div class="fd6-tabs"><button type="button" class="active" data-tab="general">عمومی</button><button type="button" data-tab="appearance">ظاهر</button><button type="button" data-tab="advanced">پیشرفته</button></div>'+
                '<div class="fd6-tab active" data-tab="general">'+
                    '<label>نوع فیلد'+typeSelect(d.type)+'</label>'+
                    '<label>برچسب<input type="text" class="fd6-label" value="'+esc2(d.label)+'"></label>'+
                    (isPara?'':'<label>Placeholder<input type="text" class="fd6-ph" value="'+esc2(d.placeholder)+'"></label>')+
                    '<label>توضیح زیر فیلد<input type="text" class="fd6-desc" value="'+esc2(d.desc)+'"></label>'+
                    (isPara?'':'<label class="fd6-check"><input type="checkbox" class="fd6-required" '+(d.required?'checked':'')+'> فیلد اجباری</label>')+
                    (hasChoices&&d.type!=='gender'?'<div class="fd6-block"><span class="fd6-block-title">گزینه‌ها</span>'+choiceEditor(d.options)+'</div>':'')+
                    (isNumber?'<label>قیمت هر واحد (تومان)<input type="number" class="fd6-price" min="0" value="'+esc2(d.price)+'"></label>':'')+
                    (isPara?'':'<label>مقدار پیش‌فرض<input type="text" class="fd6-default" value="'+esc2(d.default_value)+'"></label>')+
                    (isPara?'':'<label class="fd6-check"><input type="checkbox" class="fd6-remember" '+(d.remember?'checked':'')+'> این مقدار را برای دفعات بعد به‌خاطر بسپار</label>')+
                    (d.type==='address'?'<label class="fd6-check"><input type="checkbox" class="fd6-showpostcode" '+(d.show_postcode!==0?'checked':'')+'> نمایش فیلد کد پستی</label>':'')+
                '</div>'+
                '<div class="fd6-tab" data-tab="appearance">'+
                    '<label>عرض در دسکتاپ'+optSelect('fd6-width', widthMap, d.width)+'</label>'+
                    '<label>عرض در موبایل'+optSelect('fd6-mwidth', widthMap, d.width_mobile)+'</label>'+
                    '<label>اندازه خود فیلد'+optSelect('fd6-size', sizeMap, d.input_size||'large')+'</label>'+
                    '<div class="fd6-note">عرض، جایگاه فیلد در ردیف را مشخص می‌کند. اندازه، عرض خود input داخل همان جایگاه را کنترل می‌کند.</div>'+
                '</div>'+
                '<div class="fd6-tab" data-tab="advanced">'+
                    (isPara?'':'<label>کلید فیلد<input type="text" class="fd6-key" dir="ltr" value="'+esc2(d.key)+'"></label><label>نگاشت سیستمی'+optSelect('fd6-system', {'':'بدون نگاشت','email':'ایمیل سیستمی','mobile':'موبایل سیستمی'}, d.system)+'</label>')+
                    (isPara?'':'<label>کلاس CSS سفارشی<input type="text" class="fd6-cssclass" dir="ltr" value="'+esc2(d.css_class)+'"></label>')+
                    ((isPara||hasChoices)?'':'<label>حداکثر تعداد کاراکتر (خالی = بدون محدودیت)<input type="number" class="fd6-maxlen" min="0" value="'+esc2(d.maxlength)+'"></label>')+
                    (isPara?'':'<label class="fd6-check"><input type="checkbox" class="fd6-readonly" '+(d.readonly?'checked':'')+'> فقط‌خواندنی</label>')+
                    (isPara?'':'<label class="fd6-check"><input type="checkbox" class="fd6-hidelabel" '+(d.hide_label?'checked':'')+'> مخفی‌کردن برچسب</label>')+
                    condLogicUI(d, $c)+
                '</div>'
            );
        }

        function applySettings(){
            var $c=selected(); if(!$c.length) return;
            var $s=$settings;
            if($s.find('.fd6-type').length) $c.find('.gfcb-ff-type').val($s.find('.fd6-type').val());
            if($s.find('.fd6-label').length) $c.find('.gfcb-ff-label').val($s.find('.fd6-label').val());
            if($s.find('.fd6-ph').length) $c.find('.gfcb-ff-ph').val($s.find('.fd6-ph').val());
            if($s.find('.fd6-desc').length) $c.find('.gfcb-ff-desc').val($s.find('.fd6-desc').val());
            if($s.find('.fd6-required').length) $c.find('.gfcb-ff-required').prop('checked',$s.find('.fd6-required').is(':checked'));
            if($s.find('.fd6-width').length) $c.find('.gfcb-ff-width').val($s.find('.fd6-width').val());
            if($s.find('.fd6-mwidth').length) $c.find('.gfcb-ff-mwidth').val($s.find('.fd6-mwidth').val());
            if($s.find('.fd6-size').length) $c.find('.gfcb-ff-size').val($s.find('.fd6-size').val());
            if($s.find('.fd6-key').length) $c.find('.gfcb-ff-key').val($s.find('.fd6-key').val());
            if($s.find('.fd6-system').length) $c.find('.gfcb-ff-system').val($s.find('.fd6-system').val());
            if($s.find('.fd6-choice-row').length) $c.find('.gfcb-ff-options').val(choicesToText());
            if($s.find('.fd6-price').length) $c.find('.gfcb-ff-unitprice').val($s.find('.fd6-price').val());
            if($s.find('.fd6-default').length) $c.find('.gfcb-ff-default').val($s.find('.fd6-default').val());
            if($s.find('.fd6-cssclass').length) $c.find('.gfcb-ff-cssclass').val($s.find('.fd6-cssclass').val());
            if($s.find('.fd6-maxlen').length) $c.find('.gfcb-ff-maxlen').val($s.find('.fd6-maxlen').val());
            if($s.find('.fd6-readonly').length) $c.find('.gfcb-ff-readonly').prop('checked',$s.find('.fd6-readonly').is(':checked'));
            if($s.find('.fd6-hidelabel').length) $c.find('.gfcb-ff-hidelabel').prop('checked',$s.find('.fd6-hidelabel').is(':checked'));
            if($s.find('.fd6-remember').length) $c.find('.gfcb-ff-remember').prop('checked',$s.find('.fd6-remember').is(':checked'));
            if($s.find('.fd6-showpostcode').length) $c.find('.gfcb-ff-showpostcode').prop('checked',$s.find('.fd6-showpostcode').is(':checked'));
            if($s.find('.fd6-cl-enabled').length){
                var clEnabled=$s.find('.fd6-cl-enabled').is(':checked');
                $s.find('.fd6-cl-rows').toggle(clEnabled);
                var cl={
                    enabled: clEnabled?1:0,
                    action: $s.find('.fd6-cl-action').val()||'show',
                    field: $s.find('.fd6-cl-field').val()||'',
                    operator: $s.find('.fd6-cl-op').val()||'is',
                    value: $s.find('.fd6-cl-value').val()||''
                };
                $c.find('.gfcb-ff-condlogic').val((clEnabled && cl.field)?JSON.stringify(cl):'');
            }
            sync($c);
        }

        function selectCard($c){
            $list.find('.gfcb-ff-card').removeClass('is-selected is-collapsed');
            $list.find('.gfcb-ff-card').not($c).addClass('is-collapsed');
            $c.addClass('is-selected');
            sync($c);
            renderSettings($c);
            // با انتخاب فیلد، خودکار وارد تب پیکربندی شو (مثل Gravity).
            fd6ShowPanel('settings');
        }

        function addField(type){
            if(type==='calendar' && $list.find('.gfcb-ff-card[data-type="calendar"]').length){
                alert('فیلد تقویم فقط یک‌بار مجاز است.'); return;
            }
            var $card=$(ffCardHtml({type:type,width:'full',width_mobile:'full',label:typeLabel(type)}));
            $list.append($card); sync($card); selectCard($card);
        }

        Object.keys(groups).forEach(function(g){
            var h='<div class="fd6-lib-group"><b>'+groupTitles[g]+'</b><div class="fd6-lib-grid">';
            groups[g].forEach(function(f){ h+='<button type="button" class="fd6-add" data-type="'+f[0]+'">'+f[1]+'</button>'; });
            // پک نام و نام خانوادگی کنار فیلدهای پایه.
            if (g === 'basic'){ h+='<button type="button" class="fd6-add-pack" data-pack="fullname">نام و نام خانوادگی</button>'; }
            h+='</div></div>';
            $library.append(h);
        });

        $library.append($coupon);
        $buttons.hide();

        $library.on('click','.fd6-add',function(){ addField($(this).data('type')); });

        $library.on('click','.fd6-add-pack',function(){
            var pack = $(this).data('pack');
            if (pack === 'fullname'){
                var f1 = ffCardHtml({type:'text', label:'نام', key:'first_name', required:1, width:'half', width_mobile:'half'});
                var f2 = ffCardHtml({type:'text', label:'نام خانوادگی', key:'last_name', required:1, width:'half', width_mobile:'half'});
                var $c1 = $(f1), $c2 = $(f2);
                $list.append($c1).append($c2);
                sync($c1); sync($c2);
                selectCard($c2);
            }
        });

        // درگ‌ودراپ از کتابخانه به صفحه‌ی فرم (مورد ۱).
        var libDragType = null;
        $library.on('dragstart', '.fd6-add', function(e){
            libDragType = $(this).data('type');
            e.originalEvent.dataTransfer.effectAllowed = 'copy';
            e.originalEvent.dataTransfer.setData('text/plain', 'gfcb-lib');
        });
        $library.on('dragend', '.fd6-add', function(){ libDragType = null; });
        $library.find('.fd6-add').attr('draggable', 'true');

        // اجازه‌ی رها کردن روی canvas و لیست.
        $canvas.on('dragover', function(e){
            if (libDragType) { e.preventDefault(); $canvas.addClass('is-lib-drop'); }
        });
        $canvas.on('dragleave drop', function(){ $canvas.removeClass('is-lib-drop'); });
        $canvas.on('drop', function(e){
            if (!libDragType) return;
            e.preventDefault();
            addField(libDragType);
            libDragType = null;
        });
        $list.on('click.fd6','.gfcb-ff-card',function(e){ if($(e.target).closest('.gfcb-ff-card-actions, .gfcb-ff-quickwidth').length) return; selectCard($(this)); });

        // تنظیم سریع عرض روی خود کارت (مورد ۴).
        $list.on('click', '.gfcb-qw', function(e){
            e.stopPropagation();
            var $c = $(this).closest('.gfcb-ff-card');
            var w = $(this).data('w');
            $c.find('.gfcb-ff-width').val(w);
            $c.find('.gfcb-ff-mwidth').val(w === 'full' ? 'full' : 'half');
            sync($c);
            if ($c.hasClass('is-selected')) { renderSettings($c); }
        });
        $settings.on('input.fd6 change.fd6',':input',applySettings);
        $settings.on('click','.fd6-tabs button',function(){ var t=$(this).data('tab'); $settings.find('.fd6-tabs button').removeClass('active'); $(this).addClass('active'); $settings.find('.fd6-tab').removeClass('active').filter('[data-tab="'+t+'"]').addClass('active'); });
        $settings.on('click','.fd6-choice-add',function(){ $settings.find('.fd6-choices').append('<div class="fd6-choice-row"><input class="fd6-choice-label" type="text" placeholder="عنوان گزینه"><input class="fd6-choice-price" type="number" min="0" placeholder="قیمت"><button type="button" class="fd6-choice-del">×</button></div>'); applySettings(); });
        $settings.on('click','.fd6-choice-del',function(){ $(this).closest('.fd6-choice-row').remove(); applySettings(); });

        $list.on('click','.gfcb-ff-up',function(e){ e.stopPropagation(); var $c=$(this).closest('.gfcb-ff-card'),$p=$c.prev('.gfcb-ff-card'); if($p.length)$c.insertBefore($p); });
        $list.on('click','.gfcb-ff-down',function(e){ e.stopPropagation(); var $c=$(this).closest('.gfcb-ff-card'),$n=$c.next('.gfcb-ff-card'); if($n.length)$c.insertAfter($n); });
        $list.on('click','.gfcb-ff-dup',function(e){ e.stopPropagation(); var $c=$(this).closest('.gfcb-ff-card'); var d=read($c); var f={type:d.type,label:d.label,key:'',width:d.width,width_mobile:d.width_mobile,system:'',required:d.required,placeholder:d.placeholder,desc:d.desc,price:d.price}; if(isOptionType(d.type)) f.options=parseChoices(d.options); var $new=$(ffCardHtml(f)); $c.after($new); sync($new); selectCard($new); });
        $list.on('click','.gfcb-ff-del',function(e){ e.stopPropagation(); $(this).closest('.gfcb-ff-card').remove(); renderSettings(null); });

        $canvasHead.on('click','.gfcb-fd6-device button',function(){ var dv=$(this).data('device'); $canvasHead.find('button').removeClass('active'); $(this).addClass('active'); $canvas.removeClass('is-desktop is-mobile').addClass('is-'+dv); });
        /* Drag & Drop واقعی برای جابه‌جایی فیلدها */
        var dragEl = null;

        $list.on('dragstart', '.gfcb-ff-card', function(e){
            dragEl = this;
            $(this).addClass('is-dragging');
            e.originalEvent.dataTransfer.effectAllowed = 'move';
            e.originalEvent.dataTransfer.setData('text/plain', 'gfcb-field');
        });

        $list.on('dragend', '.gfcb-ff-card', function(){
            $(this).removeClass('is-dragging');
            $list.find('.is-drop-target').removeClass('is-drop-target');
            dragEl = null;
        });

        $list.on('dragover', '.gfcb-ff-card', function(e){
            e.preventDefault();
            if (!dragEl || dragEl === this) return;
            $(this).addClass('is-drop-target');
            var rect = this.getBoundingClientRect();
            var before = e.originalEvent.clientY < rect.top + rect.height / 2;
            if (before) {
                $(dragEl).insertBefore(this);
            } else {
                $(dragEl).insertAfter(this);
            }
        });

        $list.on('dragleave', '.gfcb-ff-card', function(){
            $(this).removeClass('is-drop-target');
        });

        $list.on('mouseenter', '.gfcb-ff-card', function(){
            $(this).attr('draggable', 'true');
        });
        $list.find('.gfcb-ff-card').each(function(){ sync($(this)); });
        if($list.find('.gfcb-ff-card').length) selectCard($list.find('.gfcb-ff-card').first());
    })();

    /* ---------- ذخیره تقویم ---------- */
    
    function gfcbReadSelectionMode($f){
        var type = (
            $f.find('.gfcb-c-type-locked').val() ||
            $f.find('.gfcb-c-type').val() ||
            $f.data('type') ||
            'daily'
        );

        var $mode = $();

        if (type === 'hourly'){
            // select حالت انتخاب داخل بخش تنظیمات ساعتی
            $mode = $f.find('.gfcb-mode-field-inline .gfcb-c-mode').first();
        } else if (type === 'daily' || type === 'weekly' || type === 'monthly'){
            // select حالت انتخاب داخل ردیف روزانه/دوره‌ای
            $mode = $f.find('.gfcb-period-row .gfcb-c-mode').first();
        }

        if (!$mode.length){
            $mode = $f.find('.gfcb-c-mode:visible').first();
        }
        if (!$mode.length){
            $mode = $f.find('.gfcb-c-mode').first();
        }

        var val = $mode.val() || 'scattered';
        return (val === 'contiguous') ? 'contiguous' : 'scattered';
    }

    function saveCalendar(forceTierChange, $form){
        var $f = $form && $form.jquery
            ? $form.first()
            : $('.gfcb-cal-form')
                .not('.gfcb-fields-only-form')
                .first();

        if (!$f.length) {
            alert('فرم تنظیمات تقویم پیدا نشد. صفحه را تازه کنید.');
            return;
        }

        var ruleDays = [], rulePct = [];
        // قوانین تخفیف حجمی فقط وقتی تیک فعال‌سازی روشن است ذخیره می‌شوند.
        var volOn = $f.find('.gfcb-c-enable-volrules').is(':checked');
        if (volOn){
            $f.find('.gfcb-rule-row').each(function(){
                var d = $(this).find('.gfcb-r-days').val();
                var p = $(this).find('.gfcb-r-pct').val();
                if (d && p){ ruleDays.push(d); rulePct.push(p); }
            });
        }

        var tMin = [], tMax = [], tPrice = [], tInv = [];
        $f.find('.gfcb-tier-row').each(function(){
            var mn = $(this).find('.gfcb-t-min').val();
            var mx = $(this).find('.gfcb-t-max').val();
            var pr = $(this).find('.gfcb-t-price').val();
            var iv = $(this).find('.gfcb-t-inv').val();

            if (mn && mx){
                tMin.push(mn);
                tMax.push(mx);
                tPrice.push(pr || 0);
                tInv.push(iv || '');
            }
        });

        var offdays = [];
        $f.find('.gfcb-c-offday:checked').each(function(){
            offdays.push($(this).val());
        });

        // ---- اعتبارسنجی سمت کلاینت (موارد ۱،۲،۳،۵) ----
        $f.find('.gfcb-cf-error').hide().text('');
        $f.find('.gfcb-cf-invalid').removeClass('gfcb-cf-invalid');
        var vType  = ($f.find('.gfcb-c-type-locked').length ? $f.find('.gfcb-c-type-locked').val() : $f.find('.gfcb-c-type').val()) || 'daily';
        var vMode  = $f.find('.gfcb-c-pricemode').val() || 'fixed';
        var vTierInv = $f.find('.gfcb-c-tierinv').val() || 'shared';

        function gfcbScrollToTop($t){
            if (!$t || !$t.length) return;
            (function(el){
                window.requestAnimationFrame(function(){
                    var rect = el.getBoundingClientRect();
                    var top = rect.top + (window.pageYOffset || document.documentElement.scrollTop || 0) - 24;
                    if (top < 0) top = 0;
                    window.scrollTo({ top: top, behavior: 'smooth' });
                });
            })($t[0]);
        }
        function gfcbGotoStepOf($el){
            var $step = $el.closest('.gfcb-wz-step');
            var n = $step.data('step');
            if (n){
                $('.gfcb-wz-step').removeClass('active');
                $('.gfcb-wz-tab').removeClass('active');
                $('.gfcb-wz-step[data-step="'+n+'"]').addClass('active');
                $('.gfcb-wz-tab[data-step="'+n+'"]').addClass('active');
                $('.gfcb-wz-prev').toggle(n>1);
                $('.gfcb-wz-next').toggle(n<3);
                // اسکرول به بالای فرم ویزارد پس از تغییر مرحله.
                gfcbScrollToTop($f);
            }
        }
        function gfcbInvalid($el, msg){
            if ($el && $el.length){ gfcbGotoStepOf($el); }
            var $box = $f.find('.gfcb-cf-error');
            if ($box.length){
                $box.text(msg).slideDown(150);
                // اسکرول نرم به بالای فرم تا خطا دیده شود
                if ($f && $f.length){
                    (function(el){
                        window.requestAnimationFrame(function(){
                            var rect = el.getBoundingClientRect();
                            var top = rect.top + (window.pageYOffset || document.documentElement.scrollTop || 0) - 24;
                            if (top < 0) top = 0;
                            window.scrollTo({ top: top, behavior: 'smooth' });
                        });
                    })($f[0]);
                }
                // هایلایت فیلد خطادار
                $f.find('.gfcb-cf-invalid').removeClass('gfcb-cf-invalid');
                if ($el && $el.length){ $el.addClass('gfcb-cf-invalid').on('input change', function(){ $(this).removeClass('gfcb-cf-invalid'); $f.find('.gfcb-cf-error').stop(true,true).slideUp(150); }); }
            } else {
                alert(msg); // fallback اگر نوار خطا در DOM نبود
            }
            if ($el && $el.length){ $el.trigger('focus'); }
        }

        // موجودی پیش‌فرض: در حالت ثابت و پله‌ای با موجودی مشترک الزامی است (≥ ۱).
        if (vMode === 'fixed' || (vMode === 'tiered' && vTierInv === 'shared')){
            var ivDef = $f.find('.gfcb-c-inv').val();
            if (ivDef === '' || Number(ivDef) < 1){
                gfcbInvalid($f.find('.gfcb-c-inv'), 'لطفاً «موجودی پیش‌فرض» را وارد کنید (حداقل ۱).');
                return;
            }
        }

        if (vMode === 'fixed'){
            // موارد ۱ و ۵: قیمت پیش‌فرض الزامی در حالت ثابت (همه‌ی نوع‌ها)
            var pv = $f.find('.gfcb-c-price').val();
            if (pv === '' || Number(pv) <= 0){
                gfcbInvalid($f.find('.gfcb-c-price'), 'لطفاً «قیمت پیش‌فرض» را وارد کنید (باید بزرگ‌تر از صفر باشد).');
                return;
            }
        } else {
            // موارد ۲،۳،۵: حداقل یک پله با min/max/price معتبر
            var validTiers = 0, needInv = (vTierInv === 'per_tier');
            var tierError = '';
            $f.find('.gfcb-tier-row').each(function(){
                var mn = $(this).find('.gfcb-t-min').val();
                var mx = $(this).find('.gfcb-t-max').val();
                var pr = $(this).find('.gfcb-t-price').val();
                var iv = $(this).find('.gfcb-t-inv').val();
                if (mn && mx && pr !== '' && Number(pr) > 0){
                    if (needInv && (iv === '' || Number(iv) < 0)){ tierError = 'در حالت «موجودی اختصاصی هر پله»، موجودی هر پله را هم وارد کنید.'; return; }
                    validTiers++;
                }
            });
            if (validTiers === 0){
                gfcbInvalid($f.find('.gfcb-tier-row .gfcb-t-price').first(), 'حداقل یک پله‌ی قیمت معتبر (از/تا/قیمت) وارد کنید.'); gfcbBoxHalo($f.find('.gfcb-tiers-wrap'));
                return;
            }
            if (tierError){
                gfcbInvalid($f.find('.gfcb-tier-row .gfcb-t-inv').first(), tierError); gfcbBoxHalo($f.find('.gfcb-tiers-wrap'));
                return;
            }
        }

        $.post(GFCB_ADMIN.ajaxUrl, {
            action:'gfcb_admin_save_calendar',
            nonce:GFCB_ADMIN.nonce,
            id: $f.data('id'),
            name: $f.find('.gfcb-c-name').val(),
            type: ($f.find('.gfcb-c-type-locked').length ? $f.find('.gfcb-c-type-locked').val() : $f.find('.gfcb-c-type').val()) || 'daily',
            price: $f.find('.gfcb-c-price').val(),
            inventory: $f.find('.gfcb-c-inv').val(),
            open_hour: $f.find('.gfcb-c-open').val() || 8,
            close_hour: $f.find('.gfcb-c-close').val() || 18,
            slot_minutes: $f.find('.gfcb-c-slot').val() || 60,
            hourly_show_prices: (
                !$f.find('.gfcb-c-hourly-show-prices').length
                || $f.find('.gfcb-c-hourly-show-prices').is(':checked')
            ) ? 1 : 0,
            hourly_time_display: (
                $f.find('.gfcb-c-hourly-time-display').val()
                || 'start'
            ),
            legacy_slot_minutes_confirmed: (
                $f.data('gfcb-hourly-legacy-confirmed')
            ) ? 1 : 0,
            selection_mode: gfcbReadSelectionMode($f),
            price_mode: $f.find('.gfcb-c-pricemode').val() || 'fixed',
            tier_inventory_mode: $f.find('.gfcb-c-tierinv').val() || 'shared',
            booking_until: $f.find('.gfcb-c-until:visible').first().val() || $f.find('.gfcb-c-until').first().val() || '',
            booking_until_time: $f.find('.gfcb-c-until-time:visible').first().val() || $f.find('.gfcb-c-until-time').first().val() || '',
            offdays: offdays,
            show_inventory: $f.find('.gfcb-c-show-inv').is(':checked') ? 1 : 0,

            daily_show_prices: (
                !$f.find('.gfcb-c-daily-show-prices').length
                || $f.find('.gfcb-c-daily-show-prices').is(':checked')
            ) ? 1 : 0,

            front_options_present: $f.find('.gfcb-c-front-note').length ? 1 : 0,
            front_note: $f.find('.gfcb-c-front-note').val() || '',
            use_official_holidays: $f.find('.gfcb-c-official-mode:checked').val() || 'raw',
            rule_days: ruleDays,
            rule_pct: rulePct,
            tier_min: tMin,
            tier_max: tMax,
            tier_price: tPrice,
            tier_inventory: tInv,
            form_fields: JSON.stringify(collectFormFields($f)),
            form_position: $f.find('.gfcb-c-form-position').val() || 'after',
            skip_form_fields: $f.hasClass('gfcb-edit-form') ? 1 : 0,
            enable_coupon: $f.find('.gfcb-c-enable-coupon').is(':checked') ? 1 : 0,
            approval_mode: $f.find('.gfcb-c-approval-mode').val() || 'auto',
            fields_enabled: $f.find('.gfcb-c-fields-enabled').is(':checked') ? 1 : 0,
            force_tier_change: forceTierChange ? 1 : 0
        }).done(function(res){
            if (
                res
                && !res.success
                && res.data
                && res.data.code === 'hourly_legacy_duration_confirmation'
            ){
                if (window.confirm(res.data.message)){
                    $f.data(
                        'gfcb-hourly-legacy-confirmed',
                        true
                    );

                    saveCalendar(forceTierChange, $f);
                }

                return;
            }

            if (res && res.success){
                if (
                    !res.data
                    || res.data.front_options_saved !== true
                ) {
                    alert('ذخیره تنظیمات نمایش تأیید نشد. صفحه را تازه کرده و دوباره ذخیره کنید.');
                    return;
                }

                var goCal = '?page=gfcb-settings&tab=calendars&cal=' + res.data.id;
                // اگر حالت «تعطیلی رسمی» بود، اطمینان از اعمال با یک فراخوانی صریح، سپس هدایت.
                if (($f.find('.gfcb-c-official-mode:checked').val() || 'raw') === 'official'){
                    $.post(GFCB_ADMIN.ajaxUrl, {
                        action: 'gfcb_admin_apply_official',
                        nonce: GFCB_ADMIN.nonce,
                        id: res.data.id
                    }).always(function(){ location.href = goCal; });
                    return;
                }
                location.href = goCal;
                return;
            }

            if (
                res
                && res.data
                && res.data.code === 'tier_change_warning'
            ) {
                if (confirm(res.data.message + '\n\nآیا با وجود این هشدار ذخیره شود؟')) {
                    saveCalendar(true, $f);
                }
                return;
            }

            alert((res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره تقویم.');
        }).fail(function(xhr, textStatus){
            var response = xhr && xhr.responseJSON;
            var message = (
                response
                && response.data
                && typeof response.data.message === 'string'
            ) ? response.data.message : '';

            if (!message) {
                var httpStatus = xhr ? Number(xhr.status || 0) : 0;

                if (httpStatus === 0) {
                    message = 'پاسخ سرور دریافت نشد. اتصال را بررسی کنید و پیش از تکرار ساخت، فهرست تقویم‌ها را بررسی کنید.';
                } else if (httpStatus === 403) {
                    message = 'درخواست مجاز نیست یا اعتبار نشست منقضی شده است. صفحه را تازه کنید و در صورت نیاز دوباره وارد پیشخوان شوید.';
                } else if (textStatus === 'parsererror') {
                    message = 'پاسخ سرور JSON معتبر نیست. پیش از تکرار ساخت، فهرست تقویم‌ها و گزارش خطاهای PHP را بررسی کنید.';
                } else {
                    message = 'ذخیره تقویم ناموفق بود. کد پاسخ سرور: ' + httpStatus + '.';
                }
            }

            alert(message);
        });
    }

    $('body').on('click', '.gfcb-c-save', function(e){
        e.preventDefault();

        saveCalendar(
            false,
            $(this).closest('.gfcb-cal-form')
        );
    });

    // اعمال تعطیلی‌های رسمی روی این تقویم.
    $('body').on('click', '.gfcb-apply-official', function(e){
        e.preventDefault();
        var $btn = $(this);
        if (!confirm('تعطیلی‌های رسمی روی روزهای این تقویم اعمال شوند؟')) return;
        $btn.prop('disabled', true).text('در حال اعمال…');
        $.post(GFCB_ADMIN.ajaxUrl, {
            action: 'gfcb_admin_apply_official',
            nonce: GFCB_ADMIN.nonce,
            id: $btn.data('id')
        }).done(function(res){
            $btn.prop('disabled', false).text('اعمال تعطیلی‌های رسمی روی این تقویم');
            alert((res && res.data && res.data.message) ? res.data.message : 'انجام شد.');
        }).fail(function(){
            $btn.prop('disabled', false).text('اعمال تعطیلی‌های رسمی روی این تقویم');
            alert('خطا در ارتباط با سرور.');
        });
    });

    // ذخیره‌ی زمان‌بندی (تب زمان‌بندی).
    $('body').on('click', '.gfcb-sched-save', function(e){
        e.preventDefault();
        var $f = $(this).closest('.gfcb-sched-form');
        var $btn = $(this);
        $btn.prop('disabled', true).text('در حال ذخیره…');
        $.post(GFCB_ADMIN.ajaxUrl, {
            action: 'gfcb_admin_save_schedule',
            nonce: GFCB_ADMIN.nonce,
            id: $f.data('id'),
            from: $f.find('.gfcb-sc-from').val(),
            until: $f.find('.gfcb-sc-until').val(),
            notyet_message: $f.find('.gfcb-sc-notyet').val(),
            closed_message: $f.find('.gfcb-sc-closed').val(),
            max_total: $f.find('.gfcb-sc-max').val(),
            full_message: $f.find('.gfcb-sc-full').val()
        }).done(function(res){
            $btn.prop('disabled', false).text('ذخیره زمان‌بندی');
            if (res && res.success){
                $btn.text('ذخیره شد ✓');
                setTimeout(function(){ $btn.text('ذخیره زمان‌بندی'); }, 1500);
            } else {
                alert((res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره.');
            }
        }).fail(function(){
            $btn.prop('disabled', false).text('ذخیره زمان‌بندی');
            alert('خطا در ارتباط با سرور.');
        });
    });


    // ذخیره‌ی تأییدیه‌ها (تب تأییدیه‌ها).
    $('body').on('click', '.gfcb-conf-save', function(e){
        e.preventDefault();
        var $f = $(this).closest('.gfcb-conf-form');
        var $btn = $(this);
        $btn.prop('disabled', true).text('در حال ذخیره…');
        $.post(GFCB_ADMIN.ajaxUrl, {
            action: 'gfcb_admin_save_confirmation',
            nonce: GFCB_ADMIN.nonce,
            id: $f.data('id'),
            has_booking_number: $f.find('.gfcb-conf-has-booking').is(':checked') ? 1 : 0,
            has_tracking_code: $f.find('.gfcb-conf-has-tracking').is(':checked') ? 1 : 0,
            auto_success_text: $f.find('.gfcb-conf-auto-success').val(),
            manual_pending_text: $f.find('.gfcb-conf-manual-pending').val(),
            failed_text: $f.find('.gfcb-conf-failed').val(),
            refund_text: $f.find('.gfcb-conf-refund').val()
        }).done(function(res){
            $btn.prop('disabled', false).text('ذخیره تأییدیه‌ها');
            if (res && res.success){
                $btn.text('ذخیره شد ✓');
                setTimeout(function(){ $btn.text('ذخیره تأییدیه‌ها'); }, 1500);
            } else {
                alert((res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره.');
            }
        }).fail(function(){
            $btn.prop('disabled', false).text('ذخیره تأییدیه‌ها');
            alert('خطا در ارتباط با سرور.');
        });
    });

    // ذخیره‌ی مستقل فیلدهای مشتری (تب فیلدهای مشتری).
    $('body').on('click', '.gfcb-c-save-fields', function(e){
        e.preventDefault();

        var $f = $(this).closest('.gfcb-cal-form');
        var $btn = $(this);
        var fields = collectFormFields($f);
        var confirmEmpty = 0;

        if (!Array.isArray(fields)) {
            alert('ساختار فیلدهای مشتری معتبر نیست. صفحه را تازه کنید.');
            return;
        }

        if (fields.length === 0) {
            var emptyConfirmed = window.confirm(
                'هیچ فیلدی در فرم باقی نمانده است. آیا مطمئن هستید که می‌خواهید تمام فیلدهای مشتری حذف شوند؟'
            );

            if (!emptyConfirmed) {
                return;
            }

            confirmEmpty = 1;
        }

        $btn.prop('disabled', true).text('در حال ذخیره…');

        $.post(GFCB_ADMIN.ajaxUrl, {
            action: 'gfcb_admin_save_fields',
            nonce: GFCB_ADMIN.nonce,
            id: $f.data('id'),
            form_fields: JSON.stringify(fields),
            confirm_empty: confirmEmpty
        }).done(function(res){
            $btn.prop('disabled', false).text('ذخیره فیلدها');

            if (res && res.success){
                $btn.text('ذخیره شد ✓');

                setTimeout(function(){
                    $btn.text('ذخیره فیلدها');
                }, 1500);

                return;
            }

            alert(
                (res && res.data && res.data.message)
                    ? res.data.message
                    : 'خطا در ذخیره فیلدها.'
            );
        }).fail(function(xhr){
            $btn.prop('disabled', false).text('ذخیره فیلدها');

            var message = (
                xhr
                && xhr.responseJSON
                && xhr.responseJSON.data
                && xhr.responseJSON.data.message
            )
                ? xhr.responseJSON.data.message
                : 'خطا در ارتباط با سرور.';

            alert(message);
        });
    });

    /* ==========================================================
       ویزارد تقویم (نسخه A) — ساختار مراحل از PHP می‌آید؛ اینجا فقط ناوبری.
       ========================================================== */
    (function(){
        var $f = $('.gfcb-cal-form');
        if (!$f.length || $f.data('wizard-built')) return;

        // ویزارد سه‌مرحله‌ای فقط برای «ساخت تقویم جدید» است.
        // در حالت ویرایش، ناوبری با تب‌های بالای صفحه انجام می‌شود و
        // نوار مرحله وجود ندارد، پس ویزارد نباید اجرا شود.
        var isNew = String($f.data('is-new')) === '1';
        if (!isNew || !$f.find('.gfcb-wz-bar').length) { return; }

        $f.data('wizard-built', true);
        var total = 3, cur = 1;

        var $bar   = $f.find('.gfcb-wz-bar');
        var $steps = $f.find('.gfcb-wz-steps');
        var $nav   = $f.find('.gfcb-wz-nav');

        function show(step){
            cur = Math.max(1, Math.min(total, step));

            $steps.find('.gfcb-wz-step').removeClass('active')
                  .filter('[data-step="'+cur+'"]').addClass('active');

            $bar.find('.gfcb-wz-tab').each(function(){
                var s = Number($(this).data('step'));
                $(this).toggleClass('active', s === cur).toggleClass('done', s < cur);
            });

            $nav.find('.gfcb-wz-prev').css('display', cur > 1 ? 'inline-flex' : 'none');
            $nav.find('.gfcb-wz-next').css('display', cur < total ? 'inline-flex' : 'none');

            // در مرحله‌ی آخر، نوار ناوبری مخفی می‌شود و دکمه‌ی «قبلی»
            // کنار دکمه‌ی «ساخت تقویم» در همان ردیف form-actions قرار می‌گیرد.
            var $actions = $f.find('.gfcb-form-actions');
            if (cur === total) {
                $nav.css('display', 'none');
                if (!$actions.find('.gfcb-wz-prev-inline').length) {
                    $actions.prepend('<button type="button" class="gfcb-wz-prev gfcb-wz-prev-inline">‹ قبلی</button>');
                }
            } else {
                $nav.css('display', 'flex');
                $actions.find('.gfcb-wz-prev-inline').remove();
            }
        
        }

        function validateStep1(){
            if (!isNew) return true;
            var name = $.trim($f.find('.gfcb-c-name').val() || '');
            if (name === ''){
                show(1);
                var $box = $f.find('.gfcb-cf-error');
                if ($box.length){ $box.text('لطفاً «نام تقویم» را وارد کنید.').slideDown(150); clearTimeout($box.data('gt')); $box.data('gt', setTimeout(function(){ $box.slideUp(150); }, 5000)); }
                var $n = $f.find('.gfcb-c-name');
                $n.addClass('gfcb-cf-invalid').on('input change', function(){ $(this).removeClass('gfcb-cf-invalid'); $f.find('.gfcb-cf-error').slideUp(150); });
                $n.trigger('focus');
                return false;
            }
            return true;
        }

        // اعتبارسنجی تب ۲ (قیمت و موجودی) هنگام تعویض تب.
        function validateStep2(){
            var vMode = $f.find('.gfcb-c-pricemode').val() || 'fixed';
            var vTierInv = $f.find('.gfcb-c-tierinv').val() || 'shared';

            function step2Err(sel, msg){
                var $el = $f.find(sel).first();
                var $box = $f.find('.gfcb-cf-error');
                $f.find('.gfcb-cf-invalid').removeClass('gfcb-cf-invalid');
                if ($box.length){ $box.text(msg).slideDown(150); } else { alert(msg); }
                if ($el.length){
                    $el.addClass('gfcb-cf-invalid').on('input change', function(){ $(this).removeClass('gfcb-cf-invalid'); $f.find('.gfcb-cf-error').stop(true,true).slideUp(150); });
                    $el.trigger('focus');
                }
            }

            if (vMode === 'fixed' || (vMode === 'tiered' && vTierInv === 'shared')){
                var ivDef = $f.find('.gfcb-c-inv').val();
                if (ivDef === '' || Number(ivDef) < 1){
                    step2Err('.gfcb-c-inv', 'لطفاً «موجودی پیش‌فرض» را وارد کنید (حداقل ۱).');
                    return false;
                }
            }

            if (vMode === 'fixed'){
                var pv = $f.find('.gfcb-c-price').val();
                if (pv === '' || Number(pv) <= 0){
                    step2Err('.gfcb-c-price', 'لطفاً «قیمت پیش‌فرض» را وارد کنید (باید بزرگ‌تر از صفر باشد).');
                    return false;
                }
            } else {
                var validTiers = 0, needInv = (vTierInv === 'per_tier'), tierError = '';
                $f.find('.gfcb-tier-row').each(function(){
                    var mn = $(this).find('.gfcb-t-min').val();
                    var mx = $(this).find('.gfcb-t-max').val();
                    var pr = $(this).find('.gfcb-t-price').val();
                    var iv = $(this).find('.gfcb-t-inv').val();
                    if (mn && mx && pr !== '' && Number(pr) > 0){
                        if (needInv && (iv === '' || Number(iv) < 0)){ tierError = 'در حالت «موجودی اختصاصی هر پله»، موجودی هر پله را هم وارد کنید.'; return; }
                        validTiers++;
                    }
                });
                if (validTiers === 0){
                    step2Err('.gfcb-tier-row .gfcb-t-price', 'حداقل یک پله‌ی قیمت معتبر (از/تا/قیمت) وارد کنید.'); gfcbBoxHalo($f.find('.gfcb-tiers-wrap'));
                    return false;
                }
                if (tierError){
                    step2Err('.gfcb-tier-row .gfcb-t-inv', tierError); gfcbBoxHalo($f.find('.gfcb-tiers-wrap'));
                    return false;
                }
            }
            return true;
        }

        $f.on('click', '.gfcb-wz-next', function(e){
            e.preventDefault();
            if (cur === 1 && !validateStep1()) return;
            if (cur === 2 && !validateStep2()) return;
            show(cur + 1);
        });
        $f.on('click', '.gfcb-wz-prev', function(e){
            e.preventDefault();
            show(cur - 1);
        });
        $f.on('click', '.gfcb-wz-tab', function(e){
            e.preventDefault();
            var t = Number($(this).data('step'));
            if (t > 1 && cur === 1 && !validateStep1()) return;
            if (t > 2 && cur === 2 && !validateStep2()) return;
            show(t);
        });

        applyPriceModeVisibility();
        if (typeof applyCouponVisibility === 'function'){ applyCouponVisibility(); }
        show(1);
    })();

    
    /* کپی شورت‌کد تقویم */
    $('body').on('click', '.gfcb-shortcode-copy', function(e){
        e.preventDefault();
        var $btn = $(this);
        var sc = $btn.data('shortcode');
        var done = function(){
            var $msg = $btn.siblings('.gfcb-shortcode-copied');
            $msg.show();
            setTimeout(function(){ $msg.fadeOut(); }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText){
            navigator.clipboard.writeText(sc).then(done).catch(function(){
                window.prompt('برای کپی، Ctrl+C را بزنید:', sc);
            });
        } else {
            window.prompt('برای کپی، Ctrl+C را بزنید:', sc);
        }
    });

    /* ---------- حذف تقویم ---------- */
    $('body').on('click', '.gfcb-c-delete', function(e){
        e.preventDefault();
        if (!confirm('این تقویم و همه روزهای تعریف‌شده‌اش حذف شوند؟')) return;
        var id = $(this).data('id');
        $.post(GFCB_ADMIN.ajaxUrl, {
            action:'gfcb_admin_delete_calendar', nonce:GFCB_ADMIN.nonce, id:id
        }).done(function(){
            location.href = '?page=gfcb-settings';
        });
    });

    // وضعیت اولیه‌ی نمایش شرطی هنگام لود صفحه (فقط اگر فرم کامل وجود داشته باشد)
    // (حذف شد) ارجاع به تابع تعریف‌نشده‌ی gfcbApplyCalendarUI که فقط warning تولید می‌کرد.

    /* ---------- پیش‌نمایش تقویم روزانه/ساعتی ---------- */
    /* غیرفعال: این ویجت به فایل مستقل gfcb-admin-calendar.js منتقل شده است. */
    var $cal = $();

    /* ---------- مدیریت دوره‌ها (هفتگی/ماهانه) ---------- */
    var $pa = $('.gfcb-periods-admin');
    if ($pa.length){
        var paCal = Number($pa.data('cal'));
        var paPriceMode = String($pa.data('price-mode') || 'fixed');
        var paTierInventoryMode = String($pa.data('tier-inventory-mode') || 'shared');
        var paFixedPrice = Number($pa.data('fixed-price')) || 0;
        var paTiers = $pa.data('tiers') || [];
        if (typeof paTiers === 'string'){ try { paTiers = JSON.parse(paTiers); } catch(e){ paTiers = []; } }

        var $paList = $pa.find('.gfcb-periods-list');
        var $pModal = $('.gfcb-period-modal');
        var paSpecialColor = '#f59e0b';
        var paDefaultPrice = 0;
        var paDefaultInventory = 0;

        function loadPeriods(){
            $paList.html('<div class="gfcb-adm-loading">در حال بارگذاری…</div>');
            $.post(GFCB_ADMIN.ajaxUrl, { action:'gfcb_admin_periods', nonce:GFCB_ADMIN.nonce, cal:paCal })
            .done(function(res){
                if(!res || !res.success){ $paList.html('<div class="gfcb-adm-loading">خطا</div>'); return; }
                if (res.data.special_color) paSpecialColor = res.data.special_color;
                paDefaultPrice = Number(res.data.default_price || 0);
                paDefaultInventory = Number(res.data.default_inventory || 0);
                renderPeriods(res.data);
            });
        }

        function daysRowHtml(days){
            if (!days || !days.length) return '';
            var h = '<div class="gfcb-pa-days">';
            days.forEach(function(d){
                h += '<div class="gfcb-pa-day'+(d.off?' off':'')+'">'+
                        '<span class="dn">'+esc(d.name)+'</span>'+ faNum(d.jd) +
                     '</div>';
            });
            h += '</div>';
            return h;
        }

        function priceText(p){
            var amount = Number(paDefaultPrice || 0);

            if (paPriceMode === 'tiered'){
                if (paTiers && paTiers.length && typeof paTiers[0].price !== 'undefined'){
                    amount = Number(paTiers[0].price || 0);
                }

                if (p.price_json && p.price_json.length){
                    var first = p.price_json[0];
                    if (first && typeof first.price !== 'undefined' && first.price !== null && first.price !== ''){
                        amount = Number(first.price);
                    }
                }

                return faNum(amount.toLocaleString('en-US')) + ' تومان';
            }

            if (p.price !== '' && p.price !== null && typeof p.price !== 'undefined'){
                amount = Number(p.price);
            }

            return faNum(amount.toLocaleString('en-US')) + ' تومان';
        }

        function periodTierRowsHtml(p){
            if (paPriceMode !== 'tiered' || !paTiers || !paTiers.length) return '';

            var overrides = {};
            (p.price_json || []).forEach(function(t){
                var key = t.min + '-' + t.max;
                overrides[key] = t;
            });

            var html = '<div class="gfcb-pa-tiers">';

            paTiers.forEach(function(t){
                var key = t.min + '-' + t.max;
                var ov = overrides[key] || {};

                var basePrice = (t.price != null && t.price !== '') ? Number(t.price) : Number(paDefaultPrice || 0);
                var hasOvPrice = (typeof ov.price !== 'undefined' && ov.price !== null && ov.price !== '');
                var hasOvInv   = (typeof ov.inventory !== 'undefined' && ov.inventory !== null && ov.inventory !== '');

                // سازگاری با داده‌های خراب قبلی: اگر قیمت 0 فقط به‌خاطر کاستوم موجودی ذخیره شده،
                // قیمت پایه‌ی پله نمایش داده شود.
                var legacyZeroPrice = hasOvPrice && Number(ov.price) === 0 && hasOvInv && basePrice > 0;

                var price = (hasOvPrice && !legacyZeroPrice)
                    ? Number(ov.price)
                    : basePrice;

                var inv = hasOvInv
                    ? Number(ov.inventory)
                    : (
                        (typeof t.inventory !== 'undefined' && t.inventory !== null && t.inventory !== '')
                            ? Number(t.inventory)
                            : Number(paDefaultInventory || 0)
                    );

                html += '<div class="gfcb-pa-tier-row">' +
                    '<span class="gfcb-pa-tier-users">' +
                        '<b>از ' + faNum(t.min) + ' تا ' + faNum(t.max) + '</b><em>نفر</em>' +
                    '</span>' +
                    '<span class="gfcb-pa-tier-price">' +
                        faNum(price.toLocaleString('en-US')) + ' تومان' +
                    '</span>' +
                    '<span class="gfcb-pa-tier-inv">' +
                        'موجودی ' + faNum(inv) +
                    '</span>' +
                '</div>';
            });

            html += '</div>';
            return html;
        }

        function renderPeriods(data){
            var html = '';
            (data.periods || []).forEach(function(p){
                var cls = 'gfcb-period-adm-card';
                if (paPriceMode === 'tiered') cls += ' is-tiered';
                if (!p.active) cls += ' off';
                if (p.is_custom) cls += ' custom';
                var statusTxt = '';

                if (paPriceMode === 'tiered'){
                    statusTxt = p.active
                        ? ''
                        : '<span class="gfcb-pa-status off">غیرفعال</span>';
                } else {
                    statusTxt = p.active
                        ? '<span class="gfcb-pa-status free">' + faNum(Number(p.available || 0)) + ' واحد آزاد</span>'
                        : '<span class="gfcb-pa-status off">غیرفعال</span>';
                }

                var tierRowsTxt = (paPriceMode === 'tiered') ? periodTierRowsHtml(p) : '';

                var noteTxt = p.note
                    ? '<span class="gfcb-pa-note" style="background:' + esc(p.label_color || paSpecialColor || '#f59e0b') + ' !important;color:#fff !important;">' + esc(p.note) + '</span>'
                    : '';

                var holidayTxt = (p.active && Number(p.holiday_days || 0) > 0)
                    ? '<span class="gfcb-pa-holiday">' + faNum(Number(p.holiday_days || 0)) + ' روز تعطیل رسمی</span>'
                    : '';

                // price_json را به‌صورت رشته‌ی امن در data می‌گذاریم
                var pjAttr = esc(JSON.stringify(p.price_json || []));
                html += '<div class="'+cls+'" data-a="'+p.anchor+'" data-label="'+esc(p.label)+'" '+
        'data-active="'+(p.active?1:0)+'" data-price="'+(p.price===''?'':p.price)+'" '+
        'data-inv="'+(p.inventory===''||p.inventory===undefined||p.inventory===null?'':p.inventory)+'" '+
        'data-pricejson=\''+pjAttr+'\' data-note="'+esc(p.note)+'" '+
        'data-color="'+esc(p.label_color || '')+'">'+
                        noteTxt +
                        '<div class="gfcb-pa-main">'+
                            '<span class="gfcb-pa-label">'+esc(p.label)+'</span>'+
                            statusTxt +
                            (paPriceMode === 'tiered'
                                ? tierRowsTxt
                                : '<span class="gfcb-pa-price">'+priceText(p)+'</span>'
                            )+
                            holidayTxt +
                        '</div>'+
                        '</div>';
            });
            $paList.html(html);
        }

        // ساخت ردیف‌های پله در مودال (حالت پله‌ای)
        function buildModalTiers(existingJson){
            var map = {};

            (existingJson || []).forEach(function(t){
                map[t.min+'-'+t.max] = {
                    price: (typeof t.price !== 'undefined' && t.price !== null) ? t.price : '',
                    inventory: (typeof t.inventory !== 'undefined' && t.inventory !== null) ? t.inventory : ''
                };
            });

            var html = '';

            paTiers.forEach(function(t){
                var key = t.min+'-'+t.max;
                var val = map[key] || { price:'', inventory:'' };

                var basePrice = (t.price != null && t.price !== "") ? Number(t.price) : Number(paDefaultPrice || 0);
                var baseInv = (typeof t.inventory !== "undefined" && t.inventory !== null && t.inventory !== "")
                    ? Number(t.inventory)
                    : Number(paDefaultInventory || 0);

                var hasValPrice = (val.price !== '' && val.price !== null && typeof val.price !== 'undefined');
                var hasValInv   = (val.inventory !== '' && val.inventory !== null && typeof val.inventory !== 'undefined');

                // سازگاری با داده‌های خراب قبلی: اگر فقط موجودی کاستوم شده ولی قیمت به‌اشتباه 0 ذخیره شده،
                // قیمت 0 را نادیده بگیر و قیمت پایه‌ی پله را نشان بده.
                var legacyZeroPrice = hasValPrice && Number(val.price) === 0 && hasValInv && basePrice > 0;

                var shownPrice = (hasValPrice && !legacyZeroPrice)
                    ? Number(val.price)
                    : basePrice;

                var shownInv = hasValInv
                    ? Number(val.inventory)
                    : baseInv;

                html += '<div class="gfcb-pm-tier-row" data-min="'+t.min+'" data-max="'+t.max+'" data-base-price="'+basePrice+'" data-base-inv="'+baseInv+'">' +
                    '<span class="gfcb-pm-tier-label">'+faNum(t.min)+' تا '+faNum(t.max)+' نفر</span>' +
                    '<input type="number" class="gfcb-pm-tier-price" min="0" step="1" value="'+shownPrice+'" ' +
                        'placeholder="'+faNum(basePrice.toLocaleString("en-US"))+' تومان">' +
                    '<input type="number" class="gfcb-pm-tier-inv" min="0" step="1" value="'+shownInv+'" ' +
                        'placeholder="'+faNum(baseInv)+' واحد">' +
                    '<span class="gfcb-pm-tier-unit">تومان / موجودی</span>' +
                '</div>';
            });

            $pModal.find('.gfcb-pm-tiers').html(html);
        }

        $paList.on('click', '.gfcb-period-adm-card', function(){
            var $c = $(this);
            $pModal.find('.gfcb-pm-anchor').val($c.data('a'));
            $pModal.find('.gfcb-pm-label').text($c.data('label'));
            $pModal.find('.gfcb-pm-active').prop('checked', Number($c.data('active'))===1);
            $pModal.find('.gfcb-pm-note').val($c.data('note'));
             var pc = $c.data('color');
             $pModal.find('.gfcb-pm-color').val((pc && String(pc) !== '') ? pc : (paSpecialColor || '#f59e0b'));
             $pModal.data('color-cleared', (pc && String(pc) !== '') ? 0 : 1);

             var pj = parseJsonSafe($c.attr('data-pricejson') || '[]', []);
 
             if (paPriceMode === 'tiered'){
                // حالت پله‌ای: کانتینر پله‌ها را نشان بده، فیلد تک‌قیمتی را مخفی کن
                $pModal.find('.gfcb-pm-fixed-wrap').hide();
                $pModal.find('.gfcb-pm-tiers-wrap').show();
                buildModalTiers(pj);
            } else {
                // حالت ثابت: فیلد تک‌قیمتی؛ اگر اختصاصی ندارد، قیمت پیش‌فرض تقویم به‌عنوان مقدار اولیه
                $pModal.find('.gfcb-pm-tiers-wrap').hide();
                $pModal.find('.gfcb-pm-fixed-wrap').show();
                // قیمت دوره: مقدار واقعیِ ذخیره‌شده در value؛ اگر override نبود خالی بماند و
                // قیمت پیش‌فرض تقویم فقط به‌عنوان placeholder دیده شود.
                var priceVal = $c.data('price');
                var shownPrice = (priceVal === '' || priceVal === undefined || priceVal === null)
                    ? Number(paDefaultPrice || 0)
                    : Number(priceVal);

                $pModal.find('.gfcb-pm-price')
                    .val(shownPrice)
                    .attr('data-base', Number(paDefaultPrice || 0))
                    .attr('placeholder', faNum(Number(paDefaultPrice || 0).toLocaleString('en-US')) + ' تومان');

                var invVal = $c.data('inv');
                var shownInv = (invVal === '' || invVal === undefined || invVal === null)
                    ? Number(paDefaultInventory || 0)
                    : Number(invVal);

                $pModal.find('.gfcb-pm-inv')
                    .val(shownInv)
                    .attr('data-base', Number(paDefaultInventory || 0))
                    .attr('placeholder', faNum(Number(paDefaultInventory || 0)) + ' واحد');
            }

            $pModal.css('display','flex');
        });

        $pModal.find('.gfcb-pm-cancel').on('click', function(){ $pModal.hide(); });
        $pModal.on('click', function(e){ if(e.target === this) $pModal.hide(); });

        $pModal.find('.gfcb-pm-color-clear').on('click', function(e){
            e.preventDefault();
            $pModal.data('color-cleared', 1);
            $pModal.find('.gfcb-pm-color').val(paSpecialColor || '#f59e0b');
        });
        $pModal.find('.gfcb-pm-color').on('input', function(){ $pModal.data('color-cleared', 0); });

        $pModal.find('.gfcb-pm-save').on('click', function(){
            var pmCleared = Number($pModal.data('color-cleared')) === 1;
            var pmPriceVal = $pModal.find('.gfcb-pm-price').val();
            var pmInvVal   = $pModal.find('.gfcb-pm-inv').val();
            var pmBasePrice = Number($pModal.find('.gfcb-pm-price').attr('data-base') || 0);
            var pmBaseInv   = Number($pModal.find('.gfcb-pm-inv').attr('data-base') || 0);

            var data = {
                action:'gfcb_admin_save_day', nonce:GFCB_ADMIN.nonce, cal:paCal,
                gdate: $pModal.find('.gfcb-pm-anchor').val(),
                active: $pModal.find('.gfcb-pm-active').is(':checked') ? 1 : 0,
                price: (paPriceMode === 'tiered') ? '' : ((pmPriceVal !== '' && Number(pmPriceVal) !== pmBasePrice) ? pmPriceVal : ''),
                inventory: (paPriceMode === 'tiered') ? '' : ((pmInvVal !== '' && Number(pmInvVal) !== pmBaseInv) ? pmInvVal : ''),
                note: $pModal.find('.gfcb-pm-note').val(),
                label_color: pmCleared ? '' : ($pModal.find('.gfcb-pm-color').val() || '')
            };

            if (paPriceMode === 'tiered'){
                // جمع‌آوری پله‌ها → price_json؛ قیمت تک را پاک می‌کنیم
                var arr = [];

                $pModal.find('.gfcb-pm-tier-row').each(function(){
                    var $row = $(this);
                    var pr = $row.find('.gfcb-pm-tier-price').val();
                    var iv = $row.find('.gfcb-pm-tier-inv').val();

                    var basePrice = Number($row.data('base-price') || 0);
                    var baseInv   = Number($row.data('base-inv') || 0);

                    var hasPrice = (pr !== '' && pr !== null && typeof pr !== 'undefined');
                    var hasInv   = (iv !== '' && iv !== null && typeof iv !== 'undefined');

                    var priceChanged = hasPrice && Number(pr) !== basePrice;
                    var invChanged   = hasInv && Number(iv) !== baseInv;

                    if (priceChanged || invChanged){
                        var item = {
                            min: Number($row.data('min')),
                            max: Number($row.data('max'))
                        };

                        if (priceChanged){
                            item.price = Number(pr);
                        }

                        if (invChanged){
                            item.inventory = Number(iv);
                        }

                        arr.push(item);
                    }
                });

                data.price = '';
                data.price_json = JSON.stringify(arr);
            } else {
                // حالت ثابت: تک‌قیمتی؛ price_json را خالی می‌فرستیم تا پاک شود
                data.price = $pModal.find('.gfcb-pm-price').val();
                data.price_json = JSON.stringify([]);
            }

            $.post(GFCB_ADMIN.ajaxUrl, data).done(function(){ $pModal.hide(); loadPeriods(); });
        });

        loadPeriods();
    }

    if (!$cal.length) return;

    var cal = Number($cal.data('cal'));
    var calType = String($cal.data('type') || 'daily');
    var admPriceMode = String($cal.data('price-mode') || 'fixed');
    var admTierInventoryMode = String($cal.data('tier-inventory-mode') || 'shared');
    var admTiers = $cal.data('tiers') || [];
    if (typeof admTiers === 'string'){ admTiers = parseJsonSafe(admTiers, []); }

    var admOpen = Number($cal.data('open')) || 8;
    var admClose = Number($cal.data('close')) || 18;
    var admSlotMinutes = Number($cal.data('slot-minutes')) || 60;
    var admSlots = buildSlots(admOpen, admClose, admSlotMinutes);

    var jy = Number($cal.data('jy'));
    var jm = Number($cal.data('jm'));
    var $grid = $cal.find('.gfcb-adm-grid');
    var $title = $cal.find('.gfcb-adm-title');
    var $modal = $('.gfcb-adm-modal');
    var specialColor = '#f59e0b';
    var specialLabel = 'ویژه';

    function slotFixedRows(slotPrices){
        slotPrices = slotPrices || {};
        var html = '';

        var defPriceLabel = defPrice ? (faNum(defPrice) + ' (پیش‌فرض)') : 'قیمت این ساعت';
        var defInvLabel   = defInv   ? (faNum(defInv)   + ' (پیش‌فرض)') : 'موجودی این ساعت';

        admSlots.forEach(function(sl){
            var priceVal = '';
            var invVal = '';
            var raw = slotPrices[sl.start];

            if (typeof raw !== 'undefined' && raw !== null && !Array.isArray(raw)){
                if (typeof raw === 'object'){
                    priceVal = (typeof raw.price !== 'undefined' && raw.price !== null) ? raw.price : '';
                    invVal   = (typeof raw.inventory !== 'undefined' && raw.inventory !== null) ? raw.inventory : '';
                } else {
                    // سازگاری قدیمی: عدد ساده = فقط قیمت
                    priceVal = raw;
                }
            }

            var basePrice = Number(defPrice || 0);
            var baseInv = Number(defInv || 0);

            var shownPrice = (priceVal !== '' && priceVal !== null && typeof priceVal !== 'undefined')
                ? Number(priceVal)
                : basePrice;

            var shownInv = (invVal !== '' && invVal !== null && typeof invVal !== 'undefined')
                ? Number(invVal)
                : baseInv;

            html += '<div class="gfcb-slot-price-row" data-slot="'+esc(sl.start)+'" data-base-price="'+basePrice+'" data-base-inv="'+baseInv+'">' +
                '<span class="gfcb-slot-time">'+faNum(sl.label)+'</span>' +
                '<input type="number" class="gfcb-slot-price" min="0" step="1" value="'+shownPrice+'" placeholder="'+faNum(basePrice.toLocaleString('en-US'))+' تومان">' +
                '<input type="number" class="gfcb-slot-inv" min="0" step="1" value="'+shownInv+'" placeholder="'+faNum(baseInv)+' واحد">' +
            '</div>';
        });

        return html;
    }

    function slotTierRows(slotPrices){
        slotPrices = slotPrices || {};
        var html = '';

        admSlots.forEach(function(sl){
            var existing = Array.isArray(slotPrices[sl.start]) ? slotPrices[sl.start] : [];
            var map = {};

            existing.forEach(function(t){
                map[t.min + '-' + t.max] = {
                    price: (typeof t.price !== 'undefined' && t.price !== null) ? t.price : '',
                    inventory: (typeof t.inventory !== 'undefined' && t.inventory !== null) ? t.inventory : ''
                };
            });

            html += '<div class="gfcb-slot-tier-card" data-slot="'+esc(sl.start)+'">';
            html += '<div class="gfcb-slot-tier-head">ساعت '+faNum(sl.label)+'</div>';

            admTiers.forEach(function(t){
                var key = t.min + '-' + t.max;
                var val = map[key] || { price:'', inventory:'' };

                var basePrice = (t.price != null && t.price !== '') ? Number(t.price) : Number(defPrice || 0);
                var baseInv = (typeof t.inventory !== 'undefined' && t.inventory !== null && t.inventory !== '')
                    ? Number(t.inventory)
                    : Number(defInv || 0);

                var hasValPrice = (val.price !== '' && val.price !== null && typeof val.price !== 'undefined');
                var hasValInv   = (val.inventory !== '' && val.inventory !== null && typeof val.inventory !== 'undefined');

                // سازگاری با داده‌های خراب قبلی: موجودی کاستوم شده ولی قیمت به‌اشتباه 0 ذخیره شده.
                var legacyZeroPrice = hasValPrice && Number(val.price) === 0 && hasValInv && basePrice > 0;

                var shownPrice = (hasValPrice && !legacyZeroPrice)
                    ? Number(val.price)
                    : basePrice;

                var shownInv = hasValInv
                    ? Number(val.inventory)
                    : baseInv;

                html += '<div class="gfcb-slot-tier-row" data-min="'+t.min+'" data-max="'+t.max+'" data-base-price="'+basePrice+'" data-base-inv="'+baseInv+'">' +
                    '<span class="gfcb-slot-tier-label">'+faNum(t.min)+' تا '+faNum(t.max)+' نفر</span>' +
                    '<input type="number" class="gfcb-slot-tier-price" min="0" step="1" value="'+shownPrice+'" placeholder="'+faNum(basePrice)+' تومان">' +
                    '<input type="number" class="gfcb-slot-tier-inv" min="0" step="1" value="'+shownInv+'" placeholder="'+faNum(baseInv)+' واحد">' +
                '</div>';
            });

            html += '</div>';
        });

        return html;
    }
    
    function buildDayModalTiers(existingJson){
        var map = {};
        (existingJson || []).forEach(function(t){
            map[t.min+'-'+t.max] = {
                price: (typeof t.price !== 'undefined' && t.price !== null) ? t.price : '',
                inventory: (typeof t.inventory !== 'undefined' && t.inventory !== null) ? t.inventory : ''
            };
        });
        var html = '';
        admTiers.forEach(function(t){
            var key = t.min+'-'+t.max;
            var val = map[key] || { price:'', inventory:'' };
            var basePrice = (t.price != null && t.price !== '') ? Number(t.price) : Number(defPrice || 0);
            var baseInv = (typeof t.inventory !== 'undefined' && t.inventory !== null && t.inventory !== '')
                ? Number(t.inventory)
                : Number(defInv || 0);

            var hasValPrice = (val.price !== '' && val.price !== null && typeof val.price !== 'undefined');
            var hasValInv   = (val.inventory !== '' && val.inventory !== null && typeof val.inventory !== 'undefined');

            // سازگاری با داده‌های خراب قبلی: موجودی کاستوم شده ولی قیمت به‌اشتباه 0 ذخیره شده.
            var legacyZeroPrice = hasValPrice && Number(val.price) === 0 && hasValInv && basePrice > 0;

            var shownPrice = (hasValPrice && !legacyZeroPrice)
                ? Number(val.price)
                : basePrice;

            var shownInv = hasValInv
                ? Number(val.inventory)
                : baseInv;

            var invInput = '';
            if (admTierInventoryMode === 'per_tier'){
                var effBaseInv = baseInv > 0 ? baseInv : Number(defInv || 0);
                var effShownInv = hasValInv ? Number(val.inventory) : effBaseInv;
                invInput = '<input type="number" class="gfcb-m-tier-inv" min="0" step="1" value="'+effShownInv+'" placeholder="'+faNum(effBaseInv)+' واحد">';
            }

            html += '<div class="gfcb-m-tier-row" data-min="'+t.min+'" data-max="'+t.max+'" data-base-price="'+basePrice+'" data-base-inv="'+baseInv+'">' +
                '<span class="gfcb-m-tier-label">'+faNum(t.min)+' تا '+faNum(t.max)+' نفر</span>' +
                '<span class="gfcb-m-tier-fields">' +
                    '<input type="number" class="gfcb-m-tier-price" min="0" step="1" value="'+shownPrice+'" placeholder="'+faNum(basePrice)+' تومان">' +
                    invInput +
                '</span>' +
            '</div>';
        });
        $modal.find('.gfcb-m-tiers').html(html);
    }



    function renderSlotPrices(slotPrices){
        if (calType !== 'hourly'){
            $modal.find('.gfcb-slot-prices-wrap').hide();
            $modal.find('.gfcb-slot-price-list').empty();
            return;
        }

        $modal.find('.gfcb-slot-prices-wrap').show();

        if (admPriceMode === 'tiered'){
            $modal.find('.gfcb-slot-quick').hide();
            $modal.find('.gfcb-slot-price-list').html(slotTierRows(slotPrices));
        } else {
            $modal.find('.gfcb-slot-quick').show();
            $modal.find('.gfcb-slot-price-list').html(slotFixedRows(slotPrices));
        }
    }

    function collectSlotPrices(){
        if (calType !== 'hourly') return {};

        var out = {};

        if (admPriceMode === 'tiered'){
            $modal.find('.gfcb-slot-tier-card').each(function(){
                var slot = $(this).data('slot');
                var arr = [];

                $(this).find('.gfcb-slot-tier-row').each(function(){
                    var $row = $(this);
                    var pr = $row.find('.gfcb-slot-tier-price').val();
                    var iv = $row.find('.gfcb-slot-tier-inv').val();

                    var basePrice = Number($row.data('base-price') || 0);
                    var baseInv   = Number($row.data('base-inv') || 0);

                    var hasPrice = (pr !== '' && pr !== null && typeof pr !== 'undefined');
                    var hasInv   = (iv !== '' && iv !== null && typeof iv !== 'undefined');

                    var priceChanged = hasPrice && Number(pr) !== basePrice;
                    var invChanged   = hasInv && Number(iv) !== baseInv;

                    if (priceChanged || invChanged){
                        var item = {
                            min: Number($row.data('min')),
                            max: Number($row.data('max'))
                        };

                        if (priceChanged){
                            item.price = Number(pr);
                        }

                        if (invChanged){
                            item.inventory = Number(iv);
                        }

                        arr.push(item);
                    }
                });

                if (arr.length){
                    out[slot] = arr;
                }
            });
        } else {
            $modal.find('.gfcb-slot-price-row').each(function(){
                var $row = $(this);
                var slot = $row.data('slot');
                var pr = $row.find('.gfcb-slot-price').val();
                var iv = $row.find('.gfcb-slot-inv').val();

                var basePrice = Number($row.data('base-price') || 0);
                var baseInv   = Number($row.data('base-inv') || 0);

                var obj = {};
                if (pr !== '' && pr !== null && Number(pr) !== basePrice){ obj.price = Number(pr); }
                if (iv !== '' && iv !== null && Number(iv) !== baseInv){ obj.inventory = Number(iv); }

                if (Object.keys(obj).length){
                    out[slot] = obj;
                }
            });
        }

        return out;
    }


    function load(){
        $grid.html('<div class="gfcb-adm-loading">در حال بارگذاری…</div>');
        $.post(GFCB_ADMIN.ajaxUrl, { action:'gfcb_admin_month', nonce:GFCB_ADMIN.nonce, cal:cal, jy:jy, jm:jm })
        .done(function(res){
            if(!res.success){ $grid.html('<div class="gfcb-adm-loading">خطا</div>'); return; }
            if (res.data.special_color) specialColor = res.data.special_color;
            if (res.data.special_label) specialLabel = res.data.special_label;
            render(res.data);
        });
    }

    function render(data){
        var m = data.month;
        $title.text(faNum(data.title));
        var first = m.days.length ? m.days[0].col : 0;
        var html = '';
        for (var i=0;i<first;i++){ html += '<div></div>'; }
        m.days.forEach(function(d){
            var cls = 'gfcb-adm-day';
            if (d.is_past) cls += ' past';
            if (d.offday) cls += ' offday';
            else if (!d.active) cls += ' off';
            if (d.is_special) cls += ' sp';
            html += '<div class="'+cls+'" data-g="'+d.gdate+'" data-jd="'+d.jd+'" '+
                    'data-active="'+(d.active?1:0)+'" data-price="'+((typeof d.price_custom!=='undefined'&&d.price_custom!=='')?d.price_custom:'')+'" '+
                    'data-inv="'+((typeof d.inv_custom!=='undefined'&&d.inv_custom!=='')?d.inv_custom:'')+'" data-note="'+esc(d.note)+'" data-offday="'+(d.offday?1:0)+'" '+
                    'data-color="'+esc(d.label_color || '')+'" data-slotprices=\''+esc(JSON.stringify(d.slot_prices || {}))+'\' data-pricejson=\''+esc(JSON.stringify(d.price_json || []))+'\'>';
            html += '<span class="n">'+faNum(d.jd)+'</span>';

            if (d.offday){
                html += '<span class="gfcb-adm-off-badge">تعطیل</span>';
            } else {
                // برچسب ترکیبی ویژه/کاستوم: توضیح روز (note) → وگرنه اگر قیمت اختصاصی داشت «ویژه»
                var admSpecialTxt = d.note ? d.note : (d.is_special ? (specialLabel || 'ویژه') : '');
                if (admSpecialTxt){
                    var admColor = (d.label_color && String(d.label_color) !== '') ? d.label_color : (specialColor || '#f59e0b');
                    html += '<span class="gfcb-adm-sp-badge" style="background:'+esc(admColor)+'">'+esc(admSpecialTxt)+'</span>';
                }

                var priceText = d.price ? faNum(Number(d.price).toLocaleString('en-US')) + ' تومان' : 'بدون قیمت';

                html += '<div class="gfcb-adm-day-meta">';
                html +=   '<span class="gfcb-adm-day-price">'+priceText+'</span>';
                html += '</div>';
            }

            html += '</div>';
        });
        $grid.html(html);
    }

    $cal.find('.gfcb-adm-prev').on('click', function(){ jm--; if(jm<1){jm=12;jy--;} load(); });
    $cal.find('.gfcb-adm-next').on('click', function(){ jm++; if(jm>12){jm=1;jy++;} load(); });

    var defPrice = Number($cal.data('def-price')) || 0;
    var defInv   = Number($cal.data('def-inv')) || 0;

    $grid.on('click', '.gfcb-adm-day:not(.past)', function(){
        var $d = $(this);
        $modal.find('.gfcb-m-gdate').val($d.data('g'));
        $modal.find('.gfcb-m-date').text(faNum($d.data('jd')));
        $modal.find('.gfcb-m-active').prop('checked', Number($d.data('active'))===1);
        // قیمت: مقدار واقعیِ ذخیره‌شده در value؛ اگر override نبود، خالی بماند و
        // پیش‌فرض تقویم فقط به‌عنوان placeholder دیده شود.
        var dp = $d.data('price');
        var shownDayPrice = (dp === '' || dp === undefined || dp === null)
            ? Number(defPrice || 0)
            : Number(dp);

        $modal.find('.gfcb-m-price')
            .val(shownDayPrice)
            .attr('data-base', Number(defPrice || 0))
            .attr('placeholder', faNum(Number(defPrice || 0).toLocaleString('en-US')) + ' تومان');

        var divRaw = $d.data('inv');
        var shownDayInv = (divRaw === '' || divRaw === undefined || divRaw === null)
            ? Number(defInv || 0)
            : Number(divRaw);

        $modal.find('.gfcb-m-inv')
            .val(shownDayInv)
            .attr('data-base', Number(defInv || 0))
            .attr('placeholder', faNum(Number(defInv || 0)) + ' واحد');
        $modal.find('.gfcb-m-note').val($d.data('note'));
        // رنگ اختصاصی روز؛ اگر نداشت، رنگ پیش‌فرض تقویم به‌عنوان مقدار اولیه
        var dc = $d.data('color');
        $modal.find('.gfcb-m-color').val((dc && String(dc) !== '') ? dc : (specialColor || '#f59e0b'));
        $modal.data('color-cleared', (dc && String(dc) !== '') ? 0 : 1);

        if (admPriceMode === 'tiered'){
            $modal.find('.gfcb-m-fixed-wrap').hide();
            $modal.find('.gfcb-m-tiers-wrap').show();
            var dpj = parseJsonSafe($d.attr('data-pricejson') || '[]', []);
            buildDayModalTiers(dpj);

            // در حالت موجودی مشترک، عدد موجودی مشترک تقویم را به‌صورت اطلاع‌رسانی نشان بده.
            var $sharedInfo = $modal.find('.gfcb-m-shared-inv');
            if (admTierInventoryMode === 'shared'){
                $sharedInfo.text('موجودی مشترک همه‌ی پله‌ها: ' + faNum(Number(defInv || 0)) + ' واحد').show();
            } else {
                $sharedInfo.hide();
            }
        } else {
            $modal.find('.gfcb-m-tiers-wrap').hide();
            // در تقویم ساعتی همه‌چیز per-ساعت است؛ فیلد قیمت/موجودی روز مخفی می‌شود.
            if (calType === 'hourly'){
                $modal.find('.gfcb-m-fixed-wrap').hide();
            } else {
                $modal.find('.gfcb-m-fixed-wrap').show();
            }
        }


        var sp = $d.attr('data-slotprices') || '{}';
        sp = parseJsonSafe(sp, {});
        renderSlotPrices(sp);

         $modal.toggleClass('is-tier-shared', admPriceMode === 'tiered' && admTierInventoryMode === 'shared');
        $modal.css('display','flex');
    });

    $modal.find('.gfcb-m-cancel').on('click', function(){ $modal.hide(); });
    $modal.on('click', function(e){ if(e.target === this) $modal.hide(); });

    // حذف رنگ اختصاصی روز (بازگشت به رنگ تقویم)
    $modal.find('.gfcb-m-color-clear').on('click', function(e){
        e.preventDefault();
        $modal.data('color-cleared', 1);
        $modal.find('.gfcb-m-color').val(specialColor || '#f59e0b');
    });
    // اگر کاربر رنگ را دستی تغییر دهد، یعنی رنگ اختصاصی می‌خواهد
    $modal.find('.gfcb-m-color').on('input', function(){ $modal.data('color-cleared', 0); });

    $modal.on('click', '.gfcb-slot-quick-apply', function(e){
        e.preventDefault();

        var vp = $modal.find('.gfcb-slot-quick-price').val();
        var vi = $modal.find('.gfcb-slot-quick-inv').val();

        if (vp !== '' && vp !== null){
            $modal.find('.gfcb-slot-price').val(vp);
        }
        if (vi !== '' && vi !== null){
            $modal.find('.gfcb-slot-inv').val(vi);
        }
    });

    $modal.on('click', '.gfcb-slot-clear-all', function(e){
        e.preventDefault();

        $modal.find('.gfcb-slot-price').val('');
        $modal.find('.gfcb-slot-inv').val('');
        $modal.find('.gfcb-slot-tier-price').val('');
        $modal.find('.gfcb-slot-tier-inv').val('');
        $modal.find('.gfcb-slot-quick-price').val('');
        $modal.find('.gfcb-slot-quick-inv').val('');
    });

    $modal.find('.gfcb-m-save').on('click', function(){
        var cleared = Number($modal.data('color-cleared')) === 1;
        var rawSavePrice = $modal.find('.gfcb-m-price').val();
        var rawSaveInv = $modal.find('.gfcb-m-inv').val();

        var baseSavePrice = Number($modal.find('.gfcb-m-price').attr('data-base') || 0);
        var baseSaveInv = Number($modal.find('.gfcb-m-inv').attr('data-base') || 0);

        var savePrice = (rawSavePrice !== '' && Number(rawSavePrice) !== baseSavePrice) ? rawSavePrice : '';
        var saveInv = (rawSaveInv !== '' && Number(rawSaveInv) !== baseSaveInv) ? rawSaveInv : '';
        var savePriceJson = '';

        if (admPriceMode === 'tiered'){
            var tierArr = [];
            $modal.find('.gfcb-m-tier-row').each(function(){
                var $row = $(this);
                var pr = $row.find('.gfcb-m-tier-price').val();
                var iv = (admTierInventoryMode === 'per_tier') ? $row.find('.gfcb-m-tier-inv').val() : '';

                var basePrice = Number($row.data('base-price') || 0);
                var baseInv   = Number($row.data('base-inv') || 0);

                var hasPrice = (pr !== '' && pr !== null && typeof pr !== 'undefined');
                var hasInv   = (admTierInventoryMode === 'per_tier') && (iv !== '' && iv !== null && typeof iv !== 'undefined');

                var priceChanged = hasPrice && Number(pr) !== basePrice;
                var invChanged   = hasInv && Number(iv) !== baseInv;

                if (priceChanged || invChanged){
                    var item = {
                        min: Number($row.data('min')),
                        max: Number($row.data('max'))
                    };

                    if (priceChanged){
                        item.price = Number(pr);
                    }

                    if (invChanged){
                        item.inventory = Number(iv);
                    }

                    tierArr.push(item);
                }
            });
            savePrice = '';
            saveInv = '';
            savePriceJson = JSON.stringify(tierArr);
        }


        $.post(GFCB_ADMIN.ajaxUrl, {
            action:'gfcb_admin_save_day', nonce:GFCB_ADMIN.nonce, cal:cal,
            gdate: $modal.find('.gfcb-m-gdate').val(),
            active: $modal.find('.gfcb-m-active').is(':checked') ? 1 : 0,
            price: savePrice,
            inventory: saveInv,
            price_json: savePriceJson,
            note: $modal.find('.gfcb-m-note').val(),
            label_color: cleared ? '' : ($modal.find('.gfcb-m-color').val() || ''),
            slot_prices: JSON.stringify(collectSlotPrices())
        }).done(function(){ $modal.hide(); load(); });
    });

    load();

})(jQuery);

(function ($) {
    'use strict';

    var adminAjax  = window.GFCB_ADM.ajax;
    var adminNonce = window.GFCB_ADM.nonce;

    // ذخیره کوپن
    $(document).on('click', '.gfcb-cp-save', function(){
        var $f = $('.gfcb-coupon-form');
        var $msg = $('.gfcb-cp-msg');
        $msg.css('color', '#5a6b85').text('در حال ذخیره…');

        $.post(adminAjax(), {
            action: 'gfcb_admin_save_coupon',
            nonce: adminNonce(),
            id: $f.data('id') || 0,
            code: $f.find('.gfcb-cp-code').val(),
            type: $f.find('.gfcb-cp-type').val(),
            amount: $f.find('.gfcb-cp-amount').val(),
            min_total: $f.find('.gfcb-cp-min').val(),
            usage_limit: $f.find('.gfcb-cp-limit').val(),
            per_user_limit: $f.find('.gfcb-cp-user-limit').val(),
            scope_type: $f.find('.gfcb-cp-scope').val(),
            allowed_user_ids: $f.find('.gfcb-cp-users').val(),
            calendar_id: $f.find('.gfcb-cp-cal').val(),
            first_order_scope: $f.find('.gfcb-cp-first-order').val(),
            expires_at: $f.find('.gfcb-cp-expires').val(),
            stackable: $f.find('.gfcb-cp-stackable').is(':checked') ? 1 : 0,
            is_active: $f.find('.gfcb-cp-active').is(':checked') ? 1 : 0
        }).done(function(res){
            if (res && res.success){
                $msg.css('color', '#0a9f6e').text(res.data.message || 'ذخیره شد.');
            setTimeout(function(){ location.href = '?page=gfcb-settings&tab=coupons&coupon=' + res.data.id; }, 700);
            } else {
                $msg.css('color', '#e0345a').text((res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره.');
            }
        }).fail(function(){
            $msg.css('color', '#e0345a').text('خطا در ارتباط با سرور.');
        });
    });

    // حذف کوپن
    $(document).on('click', '.gfcb-cp-delete', function(){
        if (!confirm('این کد تخفیف حذف شود؟')) return;
        var id = $(this).data('id');
        $.post(adminAjax(), {
            action: 'gfcb_admin_delete_coupon', nonce: adminNonce(), id: id
        }).done(function(res){
            if (res && res.success) {
                location.href = '?page=gfcb-settings&tab=coupons';
                return;
            }
            $('.gfcb-cp-msg').css('color', '#e0345a').text(
                res && res.data && res.data.message ? res.data.message : 'حذف کوپن انجام نشد.'
            );
        }).fail(function(response){
            var data = response && response.responseJSON && response.responseJSON.data;
            $('.gfcb-cp-msg').css('color', '#e0345a').text(
                data && data.message ? data.message : 'ارتباط برای حذف کوپن ناموفق بود.'
            );
        });
    });

})(jQuery);

(function ($) {
    'use strict';

    var adminAjax  = window.GFCB_ADM.ajax;
    var adminNonce = window.GFCB_ADM.nonce;

    $(document).on('click', '.gfcb-tax-save', function(){
        var $msg = $('.gfcb-tax-msg');
        $msg.css('color', '#5a6b85').text('در حال ذخیره…');

        $.post(adminAjax(), {
            action: 'gfcb_admin_save_tax',
            nonce: adminNonce(),
            enabled: $('.gfcb-tax-enabled').is(':checked') ? 1 : 0,
            percent: $('.gfcb-tax-percent').val()
        }).done(function(res){
            if (res && res.success){
                $msg.css('color', '#0a9f6e').text(res.data.message || 'ذخیره شد.');
            } else {
                $msg.css('color', '#e0345a').text((res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره.');
            }
        }).fail(function(){
            $msg.css('color', '#e0345a').text('خطا در ارتباط با سرور.');
        });
    });

})(jQuery);
(function ($) {
    'use strict';

    var adminAjax  = window.GFCB_ADM.ajax;
    var adminNonce = window.GFCB_ADM.nonce;

    function $form(){ return $('.gfcb-addon-form'); }

    // همگام‌سازی نمایش فیلد موجودی با تیک «بی‌نهایت»
    function syncInvVisibility(){
        var inf = $('.gfcb-addon-inf-inv').is(':checked');
        $('.gfcb-addon-inv-wrap, .gfcb-addon-inv').toggle(!inf);
    }

    function resetForm(){
        var $f = $form();
        $f.find('.gfcb-addon-id').val(0);
        $f.find('.gfcb-addon-form-title').text('افزودنی جدید');
        $f.find('.gfcb-addon-name').val('');
        $f.find('.gfcb-addon-desc').val('');
        $f.find('.gfcb-addon-price').val(0);
        $f.find('.gfcb-addon-basis').val('flat');
        $f.find('.gfcb-addon-inf-inv').prop('checked', true);
        $f.find('.gfcb-addon-inv').val('');
        $f.find('.gfcb-addon-scope[value="all"]').prop(
            'checked',
            true
        );

        $f.find('.gfcb-addon-cal').prop(
            'checked',
            false
        );

        syncAddonCalendarScope();

        $f.find('.gfcb-addon-icon').val('');
        $f.find('.gfcb-addon-color').val('');
        $f.find('.gfcb-addon-quantity-enabled').prop('checked', false);
        $f.find('.gfcb-addon-required').prop('checked', false);
        $f.find('.gfcb-addon-active').prop('checked', true);
        $f.find('.gfcb-addon-sort').val(0);
        $f.find('.gfcb-addon-msg').text('');
        syncInvVisibility();
    }
    
    function syncAddonCalendarScope(){
        var $f = $form();

        var scope = String(
            $f.find('.gfcb-addon-scope:checked').val() || 'all'
        );

        $f.find('.gfcb-addon-calendar-selector').toggle(
            scope === 'selected'
        );
    }

    function fillForm(d){
        var $f = $form();
        $f.find('.gfcb-addon-id').val(d.id || 0);
        $f.find('.gfcb-addon-form-title').text('ویرایش افزودنی');
        $f.find('.gfcb-addon-name').val(d.name || '');
        $f.find('.gfcb-addon-desc').val(d.description || '');
        $f.find('.gfcb-addon-price').val(d.price || 0);
        $f.find('.gfcb-addon-basis').val(d.pricing_basis || 'flat');

        var hasInv = (d.inventory !== '' && d.inventory !== null && typeof d.inventory !== 'undefined');
        $f.find('.gfcb-addon-inf-inv').prop('checked', !hasInv);
        $f.find('.gfcb-addon-inv').val(hasInv ? d.inventory : '');

        var cals = Array.isArray(d.calendar_ids)
            ? d.calendar_ids.map(function(id){
                return parseInt(id, 10);
            }).filter(function(id){
                return id > 0;
            })
            : [];

        var scope = cals.length
            ? 'selected'
            : 'all';

        $f.find(
            '.gfcb-addon-scope[value="' + scope + '"]'
        ).prop(
            'checked',
            true
        );

        $f.find('.gfcb-addon-cal').each(function(){
            var calendarId = parseInt(
                $(this).val(),
                10
            );

            $(this).prop(
                'checked',
                cals.indexOf(calendarId) !== -1
            );
        });

        syncAddonCalendarScope();

        $f.find('.gfcb-addon-icon').val(d.icon || '');
        $f.find('.gfcb-addon-color').val(d.color || '');
        $f.find('.gfcb-addon-quantity-enabled').prop('checked', Number(d.quantity_enabled) === 1);
        $f.find('.gfcb-addon-required').prop('checked', !!parseInt(d.is_required, 10));
        $f.find('.gfcb-addon-active').prop('checked', !!parseInt(d.is_active, 10));
        $f.find('.gfcb-addon-sort').val(d.sort_order || 0);
        $f.find('.gfcb-addon-msg').text('');
        syncInvVisibility();
    }

    function showForm(){
        $('.gfcb-addon-empty').hide();
        $form().show();
    }

    // افزودنی جدید
    $(document).on('click', '.gfcb-addon-new', function(){
        resetForm();
        showForm();
    });

    // ویرایش
    $(document).on('click', '.gfcb-addon-edit', function(){
        var raw = $(this).closest('.gfcb-addon-card').attr('data-json');
        var d = {};
        try { d = JSON.parse(raw); } catch(e){ d = {}; }
        fillForm(d);
        showForm();
    });

    // انصراف
    $(document).on('click', '.gfcb-addon-cancel', function(){
        $form().hide();
        $('.gfcb-addon-empty').show();
    });

    // تیک موجودی بی‌نهایت
    $(document).on(
        'change',
        '.gfcb-addon-inf-inv',
        syncInvVisibility
    );

    // محدوده تقویم‌های افزودنی
    $(document).on(
        'change',
        '.gfcb-addon-scope',
        syncAddonCalendarScope
    );

    $(document).on(
        'click',
        '.gfcb-addon-cal-select-all',
        function(){
            $form()
                .find('.gfcb-addon-cal')
                .prop('checked', true);
        }
    );

    $(document).on(
        'click',
        '.gfcb-addon-cal-clear',
        function(){
            $form()
                .find('.gfcb-addon-cal')
                .prop('checked', false);
        }
    );

    // ذخیره
    $(document).on('click', '.gfcb-addon-save', function(){
        var $f = $form();
        var $msg = $f.find('.gfcb-addon-msg');
        $msg.css('color', '#5a6b85').text('در حال ذخیره…');

        var calendarScope = String(
            $f.find('.gfcb-addon-scope:checked').val() || 'all'
        );

        var cals = [];

        if (calendarScope === 'selected') {
            $f.find('.gfcb-addon-cal:checked').each(function(){
                var calendarId = parseInt(
                    $(this).val(),
                    10
                );

                if (calendarId > 0) {
                    cals.push(calendarId);
                }
            });

            if (!cals.length) {
                $msg
                    .css('color', '#e0345a')
                    .text('حداقل یک تقویم را انتخاب کنید.');

                return;
            }
        }

        var inf = $f
            .find('.gfcb-addon-inf-inv')
            .is(':checked');

        $.post(adminAjax(), {
            action: 'gfcb_admin_save_addon',
            nonce: adminNonce(),
            id: $f.find('.gfcb-addon-id').val() || 0,
            name: $f.find('.gfcb-addon-name').val(),
            description: $f.find('.gfcb-addon-desc').val(),
            price: $f.find('.gfcb-addon-price').val(),
            pricing_basis: $f.find('.gfcb-addon-basis').val(),
            inventory: inf ? '' : $f.find('.gfcb-addon-inv').val(),
            calendar_scope: calendarScope,
            calendar_ids: cals,
            icon: $f.find('.gfcb-addon-icon').val(),
            color: $f.find('.gfcb-addon-color').val(),
            quantity_enabled: $f.find('.gfcb-addon-quantity-enabled').is(':checked') ? 1 : 0,
            is_required: $f.find('.gfcb-addon-required').is(':checked') ? 1 : 0,
            is_active: $f.find('.gfcb-addon-active').is(':checked') ? 1 : 0,
            sort_order: $f.find('.gfcb-addon-sort').val()
        }).done(function(res){
            if (res && res.success){
                $msg.css('color', '#0a9f6e').text((res.data && res.data.message) ? res.data.message : 'ذخیره شد.');
            setTimeout(function(){ location.href = '?page=gfcb-settings&tab=addons'; }, 600);
            } else {
                $msg.css('color', '#e0345a').text((res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره.');
            }
        }).fail(function(){
            $msg.css('color', '#e0345a').text('خطا در ارتباط با سرور.');
        });
    });

    // حذف
    $(document).on('click', '.gfcb-addon-delete', function(){
        if (!confirm('این افزودنی حذف شود؟')) return;
        var id = $(this).closest('.gfcb-addon-card').data('id');
        $.post(adminAjax(), {
            action: 'gfcb_admin_delete_addon', nonce: adminNonce(), id: id
        }).done(function(){
            location.href = '?page=gfcb-settings&tab=addons';
        });
    });
    
    
    
    /* ==========================================================
       زیرفاز B2 — عملیات لیست تقویم‌ها (رونوشت/فعال‌سازی/حذف/کپی شورت‌کد)
       ========================================================== */
    (function(){
        function ajax(){ return (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.ajaxUrl : ajaxurl; }
        function nonce(){ return (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.nonce : ''; }

        /* کپی شورت‌کد از ردیف لیست */
        $('body').on('click', '.gfcb-cal-act.copysc', function(e){
            e.preventDefault();
            var sc = $(this).data('shortcode');
            if (navigator.clipboard && navigator.clipboard.writeText){
                navigator.clipboard.writeText(sc).then(function(){
                    alert('شورت‌کد کپی شد:\n' + sc);
                }).catch(function(){ window.prompt('برای کپی، Ctrl+C را بزنید:', sc); });
            } else {
                window.prompt('برای کپی، Ctrl+C را بزنید:', sc);
            }
        });

        /* رونوشت از تقویم */
        $('body').on('click', '.gfcb-cal-act.dup', function(e){
            e.preventDefault();
            if (!confirm('یک رونوشت (غیرفعال) از این تقویم ساخته شود؟')) return;
            var $btn = $(this), id = $btn.data('id');
            $btn.prop('disabled', true);
            $.post(ajax(), { action:'gfcb_admin_duplicate_calendar', nonce:nonce(), id:id })
             .done(function(res){
                 if (res && res.success && res.data && res.data.id){
                     location.href = '?page=gfcb-settings&tab=calendars&cal=' + res.data.id;
                 } else {
                     alert((res && res.data && res.data.message) ? res.data.message : 'رونوشت‌گیری ناموفق بود.');
                     $btn.prop('disabled', false);
                 }
             })
             .fail(function(){ alert('خطای ارتباط با سرور.'); $btn.prop('disabled', false); });
        });

        /* فعال/غیرفعال کردن */
        $('body').on('click', '.gfcb-cal-act.toggle', function(e){
            e.preventDefault();
            var $btn = $(this), id = $btn.data('id');
            var active = String($btn.data('active')) === '1';
            $btn.prop('disabled', true);
            $.post(ajax(), { action:'gfcb_admin_toggle_calendar', nonce:nonce(), id:id, active: active ? 0 : 1 })
             .done(function(res){
                 if (res && res.success){ location.reload(); }
                 else { alert((res && res.data && res.data.message) ? res.data.message : 'تغییر وضعیت ناموفق بود.'); $btn.prop('disabled', false); }
             })
             .fail(function(){ alert('خطای ارتباط با سرور.'); $btn.prop('disabled', false); });
        });

        /* حذف از لیست */
        $('body').on('click', '.gfcb-cal-act.del', function(e){
            e.preventDefault();
            if (!confirm('این تقویم و همه روزهای تعریف‌شده‌اش حذف شوند؟ (رزروهای ثبت‌شده حذف نمی‌شوند)')) return;
            var $btn = $(this), id = $btn.data('id');
            $btn.prop('disabled', true);
            $.post(ajax(), { action:'gfcb_admin_delete_calendar', nonce:nonce(), id:id })
             .done(function(){ location.href = '?page=gfcb-settings&tab=calendars'; })
             .fail(function(){ alert('خطای ارتباط با سرور.'); $btn.prop('disabled', false); });
        });
    })();

    /* ==========================================================
       ریدیزاین مدیریت تقویم‌ها — سوییچ نما / مودال حذف / bulk / toast
       ========================================================== */
    (function(){
        function ajax(){ return (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.ajaxUrl : ajaxurl; }
        function nonce(){ return (typeof GFCB_ADMIN !== 'undefined') ? GFCB_ADMIN.nonce : ''; }

        /* ---- toast ---- */
        function toast(msg, type){
            var $t = $('<div class="gfcb-toast"></div>').addClass(type === 'error' ? 'is-error' : 'is-ok').text(msg);
            $('body').append($t);
            setTimeout(function(){ $t.addClass('show'); }, 20);
            setTimeout(function(){ $t.removeClass('show'); setTimeout(function(){ $t.remove(); }, 300); }, 2600);
        }

        /* ---- منوی عملیات هر تقویم ---- */
        $('body').on('click', '.gfcb-cm-more-btn', function(e){
            e.preventDefault();
            e.stopPropagation();

            var $btn = $(this);
            var $menu = $btn.siblings('.gfcb-cm-more-menu');
            var open = $menu.hasClass('is-open');

            $('.gfcb-cm-more-menu').removeClass('is-open');
            $('.gfcb-cm-more-btn').attr('aria-expanded', 'false');

            if (!open){
                $menu.addClass('is-open');
                $btn.attr('aria-expanded', 'true');
            }
        });

        $(document).on('click', function(e){
            if (!$(e.target).closest('.gfcb-cm-menu-cell').length){
                $('.gfcb-cm-more-menu').removeClass('is-open');
                $('.gfcb-cm-more-btn').attr('aria-expanded', 'false');
            }
        });

        $(document).on('keydown', function(e){
            if (e.key === 'Escape'){
                $('.gfcb-cm-more-menu').removeClass('is-open');
                $('.gfcb-cm-more-btn').attr('aria-expanded', 'false');
            }
        });

        /* ---- مودال حذف تک‌تقویم ---- */
        var pendingDelId = 0;
        $('body').on('click', '.gfcb-cm-del', function(e){
            e.preventDefault();
            pendingDelId = $(this).data('id');
            var name = $(this).data('name') || '';
            var $m = $('.gfcb-cm-modal');
            $m.find('.gfcb-cm-modal-name').text(name);
            $m.data('mode','single');
            $m.css('display','flex');
        });
        $('body').on('click', '.gfcb-cm-modal-cancel', function(){
            $('.gfcb-cm-modal').hide();
            pendingDelId = 0;
        });
        $('body').on('click', '.gfcb-cm-modal', function(e){
            if (e.target === this) { $(this).hide(); pendingDelId = 0; }
        });
        $('body').on('click', '.gfcb-cm-modal-confirm', function(){
            var $m = $('.gfcb-cm-modal');
            var $btn = $(this);
            $btn.prop('disabled', true);

            if ($m.data('mode') === 'bulk'){
                var ids = $m.data('ids') || [];
                if (!ids.length){ $m.hide(); $btn.prop('disabled', false); return; }
                var done = 0;
                ids.forEach(function(id){
                    $.post(ajax(), { action:'gfcb_admin_delete_calendar', nonce:nonce(), id:id })
                     .always(function(){
                         done++;
                         if (done === ids.length){ location.href = '?page=gfcb-settings&tab=calendars'; }
                     });
                });
                return;
            }

            // single
            if (!pendingDelId){ $m.hide(); $btn.prop('disabled', false); return; }
            $.post(ajax(), { action:'gfcb_admin_delete_calendar', nonce:nonce(), id:pendingDelId })
             .done(function(){ location.href = '?page=gfcb-settings&tab=calendars'; })
             .fail(function(){ toast('خطای ارتباط با سرور.','error'); $btn.prop('disabled', false); $m.hide(); });
        });

        /* ---- bulk: نمایش نوار وقتی چیزی انتخاب شد ---- */
        function refreshBulk(){
            var n = $('.gfcb-cm-cb:checked').length;
            var $bulk = $('.gfcb-cm-bulk');
            if (n > 0){
                $bulk.show();
                $bulk.find('.gfcb-cm-bulk-count').text(n + ' مورد انتخاب شده');
            } else {
                $bulk.hide();
            }
        }
        $('body').on('change', '.gfcb-cm-cb', refreshBulk);
        $('body').on('change', '.gfcb-cm-selall', function(){
            $('.gfcb-cm-cb').prop('checked', $(this).is(':checked'));
            refreshBulk();
        });

        function selectedIds(){
            var ids = [];
            $('.gfcb-cm-cb:checked').each(function(){ ids.push($(this).val()); });
            return ids;
        }

        /* ---- bulk: غیرفعال‌کردن گروهی ---- */
        $('body').on('click', '.gfcb-cm-bulk-deactivate', function(){
            var ids = selectedIds();
            if (!ids.length) return;
            if (!confirm('تقویم‌های انتخاب‌شده غیرفعال شوند؟')) return;
            var $btn = $(this); $btn.prop('disabled', true);
            var done = 0;
            ids.forEach(function(id){
                $.post(ajax(), { action:'gfcb_admin_toggle_calendar', nonce:nonce(), id:id, active:0 })
                 .always(function(){ done++; if (done===ids.length){ location.reload(); } });
            });
        });

        /* ---- bulk: حذف گروهی (با مودال) ---- */
        $('body').on('click', '.gfcb-cm-bulk-delete', function(){
            var ids = selectedIds();
            if (!ids.length) return;
            var $m = $('.gfcb-cm-modal');
            $m.find('.gfcb-cm-modal-name').text(ids.length + ' تقویم');
            $m.data('mode','bulk').data('ids', ids);
            $m.css('display','flex');
        });
    })();
    
    /* ================= تقویم رسمی تصویری — نسل ۵.۹ ================= */
    $(function(){
        var $page = $('.gfcb-official-cal');
        if (!$page.length) return;

        var holidays = {};
        try { holidays = JSON.parse($page.attr('data-holidays') || '{}') || {}; } catch(e){ holidays = {}; }

        function updateCount(){
            $page.find('.gfcb-official-count').text(Object.keys(holidays).length.toLocaleString('fa-IR'));
        }

        // مودال شیک عنوان تعطیلی.
        var $modal = $(
            '<div class="gfcb-omodal" style="display:none;">' +
              '<div class="gfcb-omodal-backdrop"></div>' +
              '<div class="gfcb-omodal-box">' +
                '<div class="gfcb-omodal-head"><span class="gfcb-omodal-title">تعطیلی</span><button type="button" class="gfcb-omodal-x">×</button></div>' +
                '<div class="gfcb-omodal-body">' +
                  '<label class="gfcb-omodal-label">عنوان تعطیلی برای <b class="gfcb-omodal-date"></b></label>' +
                  '<input type="text" class="gfcb-omodal-input" placeholder="تعطیل رسمی">' +
                '</div>' +
                '<div class="gfcb-omodal-foot">' +
                  '<button type="button" class="gfcb-btn-primary gfcb-omodal-ok">تعطیل شود</button>' +
                  '<button type="button" class="gfcb-btn-sm gfcb-omodal-cancel">انصراف</button>' +
                '</div>' +
              '</div>' +
            '</div>'
        );
        $('body').append($modal);
        var modalDate = null;

        function openModal(date, title){
            modalDate = date;
            $modal.find('.gfcb-omodal-date').text(date);
            $modal.find('.gfcb-omodal-input').val(title || 'تعطیل رسمی');
            $modal.fadeIn(120);
            setTimeout(function(){ $modal.find('.gfcb-omodal-input').trigger('focus').select(); }, 130);
        }
        function closeModal(){ modalDate = null; $modal.fadeOut(120); }

        function applyHoliday(date, title){
            title = (title || 'تعطیل رسمی').trim() || 'تعطیل رسمی';
            holidays[date] = title;
            $page.find('.gfcb-od[data-date="' + date + '"]').addClass('is-holiday').attr('data-title', title).attr('title', title);
            updateCount();
        }

        // کلیک روی روز: اگر تعطیل بود بردار، وگرنه مودال عنوان.
        $page.on('click', '.gfcb-od:not(.gfcb-od-empty)', function(){
            var $d = $(this);
            var date = $d.data('date');
            if (!date) return;

            if (holidays[date] !== undefined){
                delete holidays[date];
                $d.removeClass('is-holiday').attr('data-title','').attr('title','');
                updateCount();
            } else {
                openModal(date, $d.data('title'));
            }
        });

        $modal.on('click', '.gfcb-omodal-ok', function(){
            if (modalDate){ applyHoliday(modalDate, $modal.find('.gfcb-omodal-input').val()); }
            closeModal();
        });
        $modal.on('click', '.gfcb-omodal-cancel, .gfcb-omodal-x, .gfcb-omodal-backdrop', closeModal);
        $modal.on('keydown', '.gfcb-omodal-input', function(e){
            if (e.key === 'Enter'){ e.preventDefault(); $modal.find('.gfcb-omodal-ok').trigger('click'); }
            if (e.key === 'Escape'){ closeModal(); }
        });

        // ذخیره.
        // تابع تأیید شیک (به‌جای confirm مرورگر).
        function gfcbConfirm(message, onYes, okText){
            var $m = $(
                '<div class="gfcb-omodal">' +
                  '<div class="gfcb-omodal-backdrop"></div>' +
                  '<div class="gfcb-omodal-box">' +
                    '<div class="gfcb-omodal-head"><span class="gfcb-omodal-title">تأیید</span><button type="button" class="gfcb-omodal-x">×</button></div>' +
                    '<div class="gfcb-omodal-body"><p style="margin:0;line-height:2;color:#334155;"></p></div>' +
                    '<div class="gfcb-omodal-foot">' +
                      '<button type="button" class="gfcb-omodal-ok"></button>' +
                      '<button type="button" class="gfcb-omodal-cancel">انصراف</button>' +
                    '</div>' +
                  '</div>' +
                '</div>'
            );
            $m.find('.gfcb-omodal-body p').text(message);
            $m.find('.gfcb-omodal-ok').text(okText || 'تأیید');
            $('body').append($m);
            function close(){ $m.remove(); }
            $m.on('click', '.gfcb-omodal-ok', function(){ close(); if (typeof onYes === 'function') onYes(); });
            $m.on('click', '.gfcb-omodal-cancel, .gfcb-omodal-x, .gfcb-omodal-backdrop', close);
        }

        // ذخیره‌ی مشترک (با callback اختیاری).
        function saveOfficial($btn, doneCb){
            var arr = Object.keys(holidays).map(function(d){ return { date: d, title: holidays[d] }; });
            if ($btn){ $btn.prop('disabled', true); }
            $.post(GFCB_ADMIN.ajaxUrl, {
                action: 'gfcb_admin_save_official',
                nonce: GFCB_ADMIN.nonce,
                year: $page.data('year'),
                holidays: arr
            }).done(function(res){
                if ($btn){ $btn.prop('disabled', false); }
                if (res && res.success){
                    $page.find('.gfcb-official-saved').stop(true,true).show().delay(1600).fadeOut();
                    if (typeof doneCb === 'function') doneCb(res);
                } else {
                    alert((res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره.');
                }
            }).fail(function(){
                if ($btn){ $btn.prop('disabled', false); }
                alert('خطا در ارتباط با سرور.');
            });
        }

        // دکمه ذخیره.
        $page.on('click', '.gfcb-official-save', function(){
            var $btn = $(this);
            $btn.text('در حال ذخیره…');
            saveOfficial($btn, function(){ $btn.text('ذخیره تعطیلی‌ها'); });
        });

        // دریافت خودکار + ذخیره‌ی خودکار.
        $page.on('click', '.gfcb-official-fetch', function(){
            var $btn = $(this);
            gfcbConfirm('تعطیلات رسمی و مناسبتی امسال از اینترنت دریافت و ذخیره شود؟', function(){
                $btn.prop('disabled', true).text('در حال دریافت…');
                $.post(GFCB_ADMIN.ajaxUrl, {
                    action: 'gfcb_admin_fetch_official',
                    nonce: GFCB_ADMIN.nonce,
                    year: $page.data('year')
                }).done(function(res){
                    if (res && res.success && res.data && res.data.holidays){
                        /*
                         * جایگزینی کامل: تعطیلات قبلی همان سال پاک می‌شوند
                         * و فقط داده‌ی تازه‌ی time.ir ذخیره می‌گردد.
                         */
                        Object.keys(holidays).forEach(function(date){
                            delete holidays[date];
                            $page.find('.gfcb-od[data-date="' + date + '"]')
                                .removeClass('is-holiday')
                                .attr('data-title','')
                                .attr('title','');
                        });

                        res.data.holidays.forEach(function(h){
                            applyHoliday(h.date, h.title);
                        });

                        $btn.text('در حال ذخیره…');
                        saveOfficial($btn, function(r){
                            $btn.prop('disabled', false).text('دریافت خودکار تعطیلات از time.ir');
                            var sourceMessage = res.data.source === 'time.ir-live'
                                ? 'مستقیماً از تقویم زنده time.ir'
                                : 'از آرشیو pipe2time.ir (ممکن است به‌روز نباشد)';
                            var syncData = (r && r.data) ? r.data : {};
                            var syncMessage = (syncData.synced_calendars || 0).toLocaleString('fa-IR')
                                + ' تقویم و '
                                + (syncData.synced_days || 0).toLocaleString('fa-IR')
                                + ' روز همگام‌سازی شد.';
                            if (syncData.legacy_adopted) {
                                syncMessage += '؛ '
                                    + syncData.legacy_adopted.toLocaleString('fa-IR')
                                    + ' تقویم قدیمی شناسایی شد.';
                            }
                            if (syncData.sync_failed) {
                                syncMessage += '؛ همگام‌سازی '
                                    + syncData.sync_failed.toLocaleString('fa-IR')
                                    + ' تقویم ناموفق بود.';
                            }
                            alert((res.data.count || 0).toLocaleString('fa-IR') + ' تعطیلی ' + sourceMessage + ' دریافت و جایگزین شد.\\n' + syncMessage);
                        });
                    } else {
                        $btn.prop('disabled', false).text('دریافت خودکار تعطیلات از time.ir');
                        alert((res && res.data && res.data.message) ? res.data.message : 'دریافت ناموفق بود.');
                    }
                }).fail(function(xhr){
                    $btn.prop('disabled', false).text('دریافت خودکار تعطیلات از time.ir');

                    var msg = 'خطا در ارتباط با سرور.';
                    if (xhr && xhr.responseText) {
                        msg += "\n\n" + String(xhr.responseText).replace(/<[^>]+>/g, ' ').trim().slice(0, 800);
                    }

                    alert(msg);
                });
            }, 'دریافت و ذخیره');
        });

        // تمام مناسبت‌ها حذف می‌شوند و فقط عنوان ساده جمعه باقی می‌ماند.
        $page.on('click', '.gfcb-official-reset', function(){
            var $btn = $(this);

            gfcbConfirm(
                'همه‌ی مناسبت‌ها پاک شوند و فقط جمعه‌ها باقی بمانند؟',
                function(){
                    Object.keys(holidays).forEach(function(date){
                        var $cell = $page.find(
                            '.gfcb-od[data-date="' + date + '"]'
                        );

                        if ($cell.hasClass('is-friday')) {
                            holidays[date] = 'جمعه';

                            $cell
                                .removeClass('is-holiday')
                                .attr('data-title', 'جمعه')
                                .attr('title', 'جمعه');

                            return;
                        }

                        delete holidays[date];

                        $cell
                            .removeClass('is-holiday')
                            .attr('data-title', '')
                            .attr('title', '');
                    });

                    updateCount();

                    $btn
                        .prop('disabled', true)
                        .text('در حال ذخیره…');

                    saveOfficial(
                        $btn,
                        function(){
                            $btn
                                .prop('disabled', false)
                                .text('پاک‌کردن مناسبت‌ها و حفظ جمعه‌ها');
                        }
                    );
                },
                'پاک و ذخیره'
            );
        });
    });

})(jQuery);

/* ============================================================
   Variable Picker (اطلاع‌رسانی) — نسل ۵.۷
   ============================================================ */
(function ($) {
    'use strict';
    $(function () {
        var $lastField = null;
        $(document).on('focus', '.gfcb-var-target', function () {
            $lastField = $(this);
        });
        $(document).on('click', '.gfcb-var-btn', function (e) {
            e.preventDefault();

            var token = $(this).data('var');

            if (!token) {
                return;
            }

            var $form = $(this).closest('form');
            var $targets = $form.length
                ? $form.find('.gfcb-var-target:visible')
                : $('.gfcb-var-target:visible');

            var $t = (
                $lastField
                && $lastField.length
                && $targets.filter($lastField).length
            )
                ? $lastField
                : $targets.first();

            if (!$t.length) {
                return;
            }

            var el = $t.get(0);
            var start = el.selectionStart;
            var end = el.selectionEnd;
            var val = $t.val();

            if (typeof start === 'number') {
                $t.val(
                    val.slice(0, start)
                    + token
                    + val.slice(end)
                );

                var pos = start + token.length;

                el.focus();
                el.setSelectionRange(pos, pos);
            } else {
                $t.val(val + token).focus();
            }

            $t.trigger('input');
        });
    });
})(jQuery);
/* ارسال آزمایشی ایمیل/پیامک (اطلاع‌رسانی) — نسل ۵.۷ */
(function ($) {
    'use strict';
    $(function () {
        $(document).on('click', '.gfcb-send-test', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var type = $btn.data('test');
            var old = $btn.text();
            $btn.prop('disabled', true).text('در حال ارسال…');
            $.post(GFCB_ADMIN.ajaxUrl, {
                action: 'gfcb_send_test',
                nonce: GFCB_ADMIN.nonce,
                test_type: type
            }).done(function (res) {
                alert((res && res.data && res.data.message) ? res.data.message : 'انجام شد.');
            }).fail(function () {
                alert('خطا در ارتباط با سرور.');
            }).always(function () {
                $btn.prop('disabled', false).text(old);
            });
        });
    });

    /* نمایش/مخفی فرم‌ساز فیلدها با سوییچ فعال‌سازی */
    $(document).on('change', '.gfcb-c-fields-enabled', function(){
        var on = $(this).is(':checked');
        $(this).closest('.gfcb-cal-form').find('.gfcb-form-fields').toggle(on);
    });
})(jQuery);
