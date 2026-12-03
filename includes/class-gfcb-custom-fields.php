<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * فیلدهای فرم مشتری (نسل ۴.۳ — بازطراحی کامل).
 */
class GFCB_Custom_Fields {

    /** استان‌ها و شهرهای ایران برای فیلد آدرس. */
    public static function iran_provinces(): array {
        return [
            'آذربایجان شرقی' => [
                'تبریز', 'مراغه', 'مرند', 'اهر', 'میانه', 'بناب', 'سراب', 'شبستر',
                'اسکو', 'آذرشهر', 'هریس', 'هشترود', 'بستان‌آباد', 'ورزقان', 'کلیبر', 'جلفا',
                'ملکان', 'عجب‌شیر', 'هادیشهر', 'ایلخچی', 'آبش احمد', 'آقکند', 'باسمنج', 'بخشایش',
                'بناب جدید', 'ترک', 'ترکمانچای', 'تسوج', 'تیکمه داش', 'خاروانا', 'خامنه', 'خراجو',
                'خسروشهر', 'خمارلو', 'خواجه', 'دوزدوزان', 'زرنق', 'زنوز', 'سردرود', 'سیس',
                'سیه رود', 'شربیان', 'شرفخانه', 'شندآباد', 'شهرجدیدسهند', 'صوفیان', 'قره آغاج', 'کشکسرای',
                'کلوانق', 'کوزه کنان', 'گوگان', 'لیلان', 'ممقان', 'مهربان', 'نظرکهریزی', 'وایقان',
                'هوراند', 'یامچی',
            ],
            'آذربایجان غربی' => [
                'ارومیه', 'خوی', 'میاندوآب', 'مهاباد', 'بوکان', 'سلماس', 'نقده', 'پیرانشهر',
                'سردشت', 'تکاب', 'ماکو', 'اشنویه', 'شاهین‌دژ', 'چالدران', 'پلدشت', 'شوط',
                'ایواوغلی', 'آواجیق', 'باروق', 'بازرگان', 'تازه شهر', 'چهاربرج', 'خلیفان', 'دیزج دیز',
                'ربط', 'سرو', 'سیلوانه', 'سیمینه', 'سیه چشمه', 'فیرورق', 'قره ضیاءالدین', 'قطور',
                'قوشچی', 'کشاورز', 'گردکشانه', 'محمدیار', 'محمودآباد', 'میرآباد', 'نالوس', 'نوشین',
            ],
            'اردبیل' => [
                'اردبیل', 'پارس‌آباد', 'مشگین‌شهر', 'خلخال', 'گرمی', 'بیله‌سوار', 'نمین', 'نیر',
                'کوثر', 'سرعین', 'اصلاندوز', 'آبی بیگلو', 'تازه کند', 'تازه کندانگوت', 'جعفرآباد', 'رضی',
                'عنبران', 'فخرآباد', 'کلور', 'کوراییم', 'گیوی', 'لاهرود', 'مرادلو', 'هشتجین',
                'هیر',
            ],
            'اصفهان' => [
                'اصفهان', 'کاشان', 'خمینی‌شهر', 'نجف‌آباد', 'شاهین‌شهر', 'فولادشهر', 'شهرضا', 'زرین‌شهر',
                'آران و بیدگل', 'نطنز', 'گلپایگان', 'خوانسار', 'نائین', 'اردستان', 'سمیرم', 'فریدن',
                'فریدون‌شهر', 'دهاقان', 'مبارکه', 'لنجان', 'تیران', 'دولت‌آباد', 'بهارستان', 'ابریشم',
                'ابوزیدآباد', 'اژیه', 'افوس', 'انارک', 'ایمانشهر', 'بادرود', 'باغ بهادران', 'بافران',
                'برزک', 'برف انبار', 'بوئین ومیاندشت', 'بهاران شهر', 'پیربکران', 'تودشک', 'جندق', 'جوزدان',
                'جوشقان وکامو', 'چادگان', 'چرمهین', 'چمگردان', 'حبیب آباد', 'حسن آباد', 'حنا', 'خالدآباد',
                'خور', 'خوراسگان', 'خورزوق', 'داران', 'دامنه', 'درچه پیاز', 'دستگرد', 'دهق',
                'دیزیچه', 'رزوه', 'رضوانشهر', 'زاینده رود', 'زواره', 'زیباشهر', 'سده لنجان', 'سفیدشهر',
                'سگزی', 'شاپورآباد', 'طالخونچه', 'عسگران', 'علویچه', 'فرخی', 'فلاورجان', 'قمصر',
                'قهجاورستان', 'قهدریجان', 'کرکوند', 'کلیشادوسودرجان', 'کمشچه', 'کمه', 'کوشک', 'کوهپایه',
                'کهریزسنگ', 'گرگاب', 'گزبرخوار', 'گلدشت', 'گلشن', 'گلشهر', 'گوگد', 'لای بید',
                'محمدآباد', 'مشکات', 'منظریه', 'مهاباد', 'میمه', 'نصرآباد', 'نوش آباد', 'نیاسر',
                'نیک آباد', 'ورزنه', 'ورنامخواست', 'وزوان', 'ونک', 'هرند',
            ],
            'البرز' => [
                'کرج', 'فردیس', 'نظرآباد', 'هشتگرد', 'محمدشهر', 'کمال‌شهر', 'ماهدشت', 'اشتهارد',
                'طالقان', 'گرمدره', 'آسارا', 'تنکمان', 'چهارباغ', 'سیف آباد', 'شهرجدیدهشتگرد', 'کوهسار',
                'مشکین دشت',
            ],
            'ایلام' => [
                'ایلام', 'دهلران', 'آبدانان', 'ایوان', 'دره‌شهر', 'مهران', 'سرابله', 'چوار',
                'بدره', 'ملکشاهی', 'ارکواز', 'آسمان آباد', 'پهله', 'توحید', 'دلگشا', 'زرنه',
                'سراب باغ', 'صالح آباد', 'لومار', 'مورموری', 'موسیان', 'میمه',
            ],
            'بوشهر' => [
                'بوشهر', 'برازجان', 'گناوه', 'دیلم', 'کنگان', 'خورموج', 'جم', 'دیر',
                'اهرم', 'بندر ریگ', 'عسلویه', 'بندر دیر', 'امام حسن', 'انارستان', 'آبپخش', 'آبدان',
                'بردخون', 'بردستان', 'بندردیلم', 'بندرکنگان', 'بندرگناوه', 'بنک', 'تنگ ارم', 'چغادک',
                'خارک', 'دالکی', 'دلوار', 'ریز', 'سعدآباد', 'سیراف', 'شبانکاره', 'شنبه',
                'کاکی', 'کلمه', 'نخل تقی', 'وحدتیه',
            ],
            'تهران' => [
                'تهران', 'اسلامشهر', 'شهریار', 'قدس', 'ملارد', 'پاکدشت', 'ورامین', 'رباط‌کریم',
                'پردیس', 'دماوند', 'فیروزکوه', 'پیشوا', 'قرچک', 'بومهن', 'لواسان', 'شمشک',
                'چهاردانگه', 'باقرشهر', 'کهریزک', 'ارجمند', 'اندیشه', 'آبسرد', 'آبعلی', 'باغستان',
                'تجریش', 'جوادآباد', 'حسن آباد', 'رودهن', 'ری', 'شاهدشهر', 'شریف آباد', 'صالح آباد',
                'صباشهر', 'صفادشت', 'فردوسیه', 'فرون آباد', 'فشم', 'کیلان', 'گلستان', 'نسیم شهر',
                'نصیرآباد', 'وحیدیه',
            ],
            'چهارمحال و بختیاری' => [
                'شهرکرد', 'بروجن', 'فارسان', 'لردگان', 'اردل', 'فرخ‌شهر', 'سامان', 'کیان',
                'سورشجان', 'جونقان', 'بلداجی', 'آلونی', 'باباحیدر', 'بن', 'چلگرد', 'سفیددشت',
                'سودجان', 'شلمزار', 'طاقانک', 'فرادنبه', 'گندمان', 'گهرو', 'مال خلیفه', 'ناغان',
                'نافچ', 'نقنه', 'هفشجان',
            ],
            'خراسان جنوبی' => [
                'بیرجند', 'قائن', 'فردوس', 'نهبندان', 'سرایان', 'بشرویه', 'طبس', 'خوسف',
                'درمیان', 'سربیشه', 'زیرکوه', 'ارسک', 'اسدیه', 'اسفدن', 'اسلامیه', 'آرین شهر',
                'آیسک', 'حاجی آباد', 'خضری دشت بیاض', 'زهان', 'سه قلعه', 'شوسف', 'طبس مسینا', 'قهستان',
                'گزیک', 'محمد شهر', 'مود', 'نیمبلوک',
            ],
            'خراسان رضوی' => [
                'مشهد', 'نیشابور', 'سبزوار', 'تربت حیدریه', 'قوچان', 'تربت جام', 'کاشمر', 'گناباد',
                'چناران', 'سرخس', 'فریمان', 'خواف', 'درگز', 'تایباد', 'بردسکن', 'رشتخوار',
                'مه‌ولات', 'کلات', 'فیض‌آباد', 'گلبهار', 'بینالود', 'احمدآبادصولت', 'انابد', 'باجگیران',
                'باخرز', 'بار', 'بایگ', 'بجستان', 'بیدخت', 'جغتای', 'جنگل', 'چاپشلو',
                'چکنه', 'خرو', 'خلیل آباد', 'داورزن', 'درود', 'دولت آباد', 'رباط سنگ', 'رضویه',
                'روداب', 'ریوش', 'سفیدسنگ', 'سلامی', 'سلطان آباد', 'سنگان', 'شادمهر', 'شاندیز',
                'ششتمد', 'شهرآباد', 'شهرزو', 'صالح آباد', 'طرقبه', 'عشق آباد', 'فرهادگرد', 'فیروزه',
                'قاسم آباد', 'قدمگاه', 'قلندرآباد', 'کاخک', 'کاریز', 'کدکن', 'کندر', 'گلمکان',
                'لطف آباد', 'مزدآوند', 'مشهدریزه', 'ملک آباد', 'نشتیفان', 'نصر آباد', 'نقاب', 'نوخندان',
                'نیل شهر', 'همت آباد', 'یونسی',
            ],
            'خراسان شمالی' => [
                'بجنورد', 'شیروان', 'اسفراین', 'آشخانه', 'جاجرم', 'گرمه', 'فاروج', 'راز',
                'صفی‌آباد', 'ایور', 'پیش قلعه', 'تیتکانلو', 'حصارگرمخان', 'درق', 'سنخواست', 'شوقان',
                'قاضی', 'لوجلی',
            ],
            'خوزستان' => [
                'اهواز', 'دزفول', 'آبادان', 'خرمشهر', 'اندیمشک', 'بندر ماهشهر', 'بهبهان', 'شوشتر',
                'ایذه', 'مسجدسلیمان', 'شوش', 'رامهرمز', 'سوسنگرد', 'هندیجان', 'شادگان', 'امیدیه',
                'باغ‌ملک', 'هفتکل', 'لالی', 'اندیکا', 'کارون', 'حمیدیه', 'اروندکنار', 'الوان',
                'آغاجاری', 'بستان', 'بندرامام خمینی', 'ترکالکی', 'جایزان', 'جنت مکان', 'چغامیش', 'چمران',
                'چوئبده', 'حر', 'حسینیه', 'حمزه', 'دارخوین', 'دزآب', 'دهدز', 'رامشیر',
                'رفیع', 'زهره', 'سالند', 'سردشت', 'سماله', 'شاوور', 'شرافت', 'شیبان',
                'صالح شهر', 'صالح مشطط', 'صفی آباد', 'صیدون', 'قلعه تل', 'قلعه خواجه', 'گتوند', 'گوریه',
                'مشراگه', 'مقاومت', 'ملاثانی', 'میانرود', 'میداود', 'مینوشهر', 'ویس', 'هفتگل',
                'هویزه',
            ],
            'زنجان' => [
                'زنجان', 'ابهر', 'خرمدره', 'قیدار', 'هیدج', 'ماه‌نشان', 'طارم', 'ایجرود',
                'سلطانیه', 'صائین‌قلعه', 'ارمغانخانه', 'آب بر', 'چورزق', 'حلب', 'دندی', 'زرین آباد',
                'زرین رود', 'سجاس', 'سهرورد', 'گرماب',
            ],
            'سمنان' => [
                'سمنان', 'شاهرود', 'دامغان', 'گرمسار', 'مهدی‌شهر', 'سرخه', 'ایوانکی', 'بسطام',
                'شهمیرزاد', 'آرادان', 'امیریه', 'بیارجمند', 'درجزین', 'دیباج', 'کلاته خیج', 'مجن',
                'میامی',
            ],
            'سیستان و بلوچستان' => [
                'زاهدان', 'زابل', 'چابهار', 'ایرانشهر', 'سراوان', 'خاش', 'کنارک', 'نیک‌شهر',
                'سرباز', 'فنوج', 'میرجاوه', 'راسک', 'سیب و سوران', 'هیرمند', 'دلگان', 'بمپور',
                'قصرقند', 'ادیمی', 'اسپکه', 'بزمان', 'بنت', 'بنجار', 'پیشین', 'جالق',
                'چاه بهار', 'دوست محمد', 'زابلی', 'زرآباد', 'زهک', 'سوران', 'سیرکان', 'علی اکبر',
                'گشت', 'گلمورتی', 'محمدان', 'محمد آباد', 'محمدی', 'نصرت آباد', 'نگور', 'نوک آباد',
                'هیدوج',
            ],
            'فارس' => [
                'شیراز', 'مرودشت', 'جهرم', 'فسا', 'کازرون', 'داراب', 'لار', 'فیروزآباد',
                'اقلید', 'نی‌ریز', 'آباده', 'استهبان', 'سپیدان', 'لامرد', 'ممسنی', 'زرین‌دشت',
                'خرامه', 'کوار', 'سروستان', 'بوانات', 'خنج', 'گراش', 'ارسنجان', 'پاسارگاد',
                'اردکان', 'اسیر', 'اشکنان', 'افزر', 'امام شهر', 'اوز', 'اهل', 'ایج',
                'ایزدخواست', 'آباده طشک', 'باب انار', 'بالاده', 'بنارویه', 'بهمن', 'بیرم', 'بیضا',
                'جنت شهر', 'جویم', 'حاجی آباد', 'حسامی', 'حسن آباد', 'خانه زنیان', 'خاوران', 'خشت',
                'خور', 'خومه زار', 'داریان', 'دبیران', 'دژکرد', 'دوبرجی', 'دوزه', 'دهرم',
                'رامجرد', 'رونیز', 'زاهدشهر', 'زرقان', 'سده', 'سعادت شهر', 'سورمق', 'سیدان',
                'ششده', 'شهر جدید صدرا', 'شهرپیر', 'صغاد', 'صفاشهر', 'علامرودشت', 'عمادده', 'فدامی',
                'فراشبند', 'قادرآباد', 'قائمیه', 'قطب آباد', 'قطرویه', 'قیر', 'کارزین', 'کامفیروز',
                'کره ای', 'کنارتخته', 'کوهنجان', 'گله دار', 'لپوئی', 'لطیفی', 'مبارک آباد', 'مشکان',
                'مصیری', 'مهر', 'میمند', 'نوبندگان', 'نوجین', 'نودان', 'نورآباد', 'وراوی',
                'هماشهر',
            ],
            'قزوین' => [
                'قزوین', 'الوند', 'آبیک', 'تاکستان', 'محمدیه', 'بوئین‌زهرا', 'اقبالیه', 'آوج',
                'معلم‌کلایه', 'شال', 'اسفرورین', 'ارداق', 'آبگرم', 'بیدستان', 'خاکعلی', 'خرمدشت',
                'دانسفهان', 'رازمیان', 'سگزآباد', 'سیردان', 'شریفیه', 'ضیاءآباد', 'کوهین', 'محمودآبادنمونه',
                'نرجه',
            ],
            'قم' => [
                'قم', 'کهک', 'جعفریه', 'دستجرد', 'سلفچگان', 'قنوات',
            ],
            'کردستان' => [
                'سنندج', 'سقز', 'مریوان', 'بانه', 'قروه', 'بیجار', 'کامیاران', 'دیواندره',
                'دهگلان', 'سروآباد', 'آرمرده', 'بابارشانی', 'بلبان آباد', 'بوئین سفلی', 'چناره', 'دزج',
                'دلبران', 'زرینه', 'سریش آباد', 'شویشه', 'صاحب', 'کانی دینار', 'کانی سور', 'موچش',
                'یاسوکند',
            ],
            'کرمان' => [
                'کرمان', 'سیرجان', 'رفسنجان', 'جیرفت', 'بم', 'زرند', 'بردسیر', 'کهنوج',
                'شهربابک', 'راور', 'انار', 'بافت', 'رابر', 'عنبرآباد', 'منوجان', 'قلعه‌گنج',
                'فهرج', 'رودبار جنوب', 'نرماشیر', 'ریگان', 'اختیارآباد', 'ارزوئیه', 'امین شهر', 'اندوهجرد',
                'باغین', 'بروات', 'بزنجان', 'بهرمان', 'پاریز', 'جبالبارز', 'جوپار', 'جوزم',
                'چترود', 'خاتون آباد', 'خانوک', 'خورسند', 'درب بهشت', 'دوساری', 'دهج', 'راین',
                'رودبار', 'ریحان شهر', 'زنگی آباد', 'زیدآباد', 'سرچشمه', 'شهداد', 'صفائیه', 'فاریاب',
                'کاظم آباد', 'کشکوئیه', 'کوهبنان', 'کیانشهر', 'گلباف', 'گلزار', 'لاله زار', 'ماهان',
                'محمد آباد', 'محی آباد', 'مردهک', 'نجف شهر', 'نظام شهر', 'نگار', 'نودژ', 'هجدک',
                'هماشهر', 'یزدان شهر',
            ],
            'کرمانشاه' => [
                'کرمانشاه', 'اسلام‌آباد غرب', 'هرسین', 'سنقر', 'کنگاور', 'صحنه', 'پاوه', 'جوانرود',
                'سرپل ذهاب', 'گیلانغرب', 'قصرشیرین', 'روانسر', 'ثلاث باباجانی', 'دالاهو', 'ازگله', 'باینگان',
                'بیستون', 'تازه آباد', 'حمیل', 'رباط', 'سرمست', 'سطر', 'سومار', 'شاهو',
                'کرندغرب', 'کوزران', 'گهواره', 'میان راهان', 'نودشه', 'نوسود', 'هلشی',
            ],
            'کهگیلویه و بویراحمد' => [
                'یاسوج', 'دوگنبدان', 'دهدشت', 'سی‌سخت', 'لیکک', 'چرام', 'باشت', 'لنده',
                'مادوان', 'پاتاوه', 'چیتاب', 'دیشموک', 'سوق', 'قلعه رئیسی', 'گراب سفلی', 'مارگون',
            ],
            'گلستان' => [
                'گرگان', 'گنبد کاووس', 'علی‌آباد کتول', 'آق‌قلا', 'بندر ترکمن', 'کردکوی', 'مینودشت', 'کلاله',
                'آزادشهر', 'رامیان', 'بندر گز', 'گمیشان', 'گالیکش', 'مراوه‌تپه', 'انبارآلوم', 'اینچه برون',
                'ترکمن', 'جلین', 'خان ببین', 'دلند', 'سرخنکلاته', 'سیمین شهر', 'علی آباد', 'فاضل آباد',
                'گمیش تپه', 'نگین شهر', 'نوده خاندوز', 'نوکنده',
            ],
            'گیلان' => [
                'رشت', 'بندر انزلی', 'لاهیجان', 'لنگرود', 'آستارا', 'تالش', 'رودسر', 'صومعه‌سرا',
                'فومن', 'آستانه اشرفیه', 'رودبار', 'ماسال', 'شفت', 'سیاهکل', 'املش', 'رضوانشهر',
                'لولمان', 'احمدسرگوراب', 'اسالم', 'اطاقور', 'بازارجمعه', 'بره سر', 'پره سر', 'توتکابن',
                'جیرنده', 'چابکسر', 'چاف وچمخاله', 'چوبر', 'حویق', 'خشکبیجار', 'خمام', 'دیلمان',
                'رانکوه', 'رحیم آباد', 'رستم آباد', 'رودبنه', 'سنگر', 'شلمان', 'کلاچای', 'کوچصفهان',
                'کومله', 'کیاشهر', 'گوراب زرمیخ', 'لشت نشاء', 'لوشان', 'لوندویل', 'لیسار', 'ماسوله',
                'مرجقل', 'منجیل', 'واجارگاه', 'هشتپر',
            ],
            'لرستان' => [
                'خرم‌آباد', 'بروجرد', 'دورود', 'الیگودرز', 'کوهدشت', 'ازنا', 'نورآباد', 'الشتر',
                'پلدختر', 'سپیددشت', 'اشترینان', 'چالانچولان', 'چغلوندی', 'چقابل', 'درب گنبد', 'زاغه',
                'سراب دوره', 'شول آباد', 'فیروز آباد', 'کونانی', 'گراب', 'معمولان', 'مؤمن آباد', 'ویسیان',
                'هفت چشمه',
            ],
            'مازندران' => [
                'ساری', 'بابل', 'آمل', 'قائم‌شهر', 'بهشهر', 'نوشهر', 'چالوس', 'تنکابن',
                'بابلسر', 'نکا', 'محمودآباد', 'فریدونکنار', 'رامسر', 'جویبار', 'سوادکوه', 'نور',
                'کلاردشت', 'عباس‌آباد', 'گلوگاه', 'پل سفید', 'سلمان‌شهر', 'رینه', 'امیرکلا', 'ایزدشهر',
                'آلاشت', 'بلده', 'بهنمیر', 'پول', 'چمستان', 'خرم آباد', 'خلیل شهر', 'خوش رودپی',
                'دابودشت', 'رستمکلا', 'رویان', 'زرگر محله', 'زیرآب', 'سرخرود', 'سورک', 'شیرگاه',
                'شیرود', 'فریم', 'کتالم وسادات شهر', 'کلارآباد', 'کله بست', 'کوهی خیل', 'کیاسر', 'کیاکلا',
                'گتاب', 'گزنک', 'مرزن آباد', 'مرزیکلا', 'نشتارود',
            ],
            'مرکزی' => [
                'اراک', 'ساوه', 'خمین', 'محلات', 'دلیجان', 'شازند', 'تفرش', 'آشتیان',
                'کمیجان', 'فراهان', 'زرندیه', 'خنداب', 'آستانه', 'پرندک', 'توره', 'جاورسیان',
                'خشکرود', 'داودآباد', 'رازقان', 'زاویه', 'ساروق', 'سنجان', 'شهرجدیدمهاجران', 'غرق آباد',
                'فرمهین', 'قورچی باشی', 'کرهرود', 'مأمونیه', 'میلاجرد', 'نراق', 'نوبران', 'نیمور',
                'هندودر',
            ],
            'هرمزگان' => [
                'بندرعباس', 'میناب', 'بندر لنگه', 'قشم', 'کیش', 'رودان', 'حاجی‌آباد', 'بستک',
                'پارسیان', 'جاسک', 'بندر خمیر', 'سیریک', 'ابوموسی', 'بندر جاسک', 'بندرچارک', 'بیکاه',
                'تخت', 'جناح', 'خمیر', 'درگهان', 'دهبارز', 'رویدر', 'زیارتعلی', 'سردشت بشاگرد',
                'سرگز', 'سندرک', 'سوزا', 'فارغان', 'فین', 'قلعه قاضی', 'کنگ', 'کوشکنار',
                'گوهران', 'هرمز', 'هشتبندی',
            ],
            'همدان' => [
                'همدان', 'ملایر', 'نهاوند', 'اسدآباد', 'تویسرکان', 'بهار', 'کبودرآهنگ', 'رزن',
                'فامنین', 'لالجین', 'ازندریان', 'برزول', 'جورقان', 'جوکار', 'دمق', 'زنگنه',
                'سامن', 'سرکان', 'شیرین سو', 'صالح آباد', 'فرسفج', 'فیروزان', 'قروه در جزین', 'قهاوند',
                'گل تپه', 'گیان', 'مریانج',
            ],
            'یزد' => [
                'یزد', 'میبد', 'اردکان', 'بافق', 'مهریز', 'تفت', 'ابرکوه', 'اشکذر',
                'بهاباد', 'زارچ', 'حمیدیا', 'احمدآباد', 'بفروئیه', 'خضرآباد', 'دیهوک', 'شاهدیه',
                'طبس', 'عشق آباد', 'عقدا', 'مروست', 'مهردشت', 'ندوشن', 'نیر', 'هرات',
            ],
        ];
    }

    public static function types(): array {
        return [
            'text'      => 'متن تک‌خطی',
            'textarea'  => 'متن چند خطی',
            'email'     => 'ایمیل',
            'tel'       => 'شماره تلفن',
            'phone_verified' => 'تلفن با تأیید کد',
            'national'  => 'کد ملی',
            'birthdate' => 'تاریخ تولد',
            'number'    => 'عدد',
            'file'      => 'آپلود فایل',
            'address'   => 'آدرس (استان/شهر)',
            'select'    => 'کشویی',
            'radio'     => 'دکمه رادیویی',
            'checkbox'  => 'چک‌باکس',
            'gender'    => 'جنسیت',
            'paragraph' => 'متن توضیحی',
            'consent'   => 'پذیرش قوانین',
            'calendar'  => 'تقویم رزرو',
            'page_break'=> 'شکستن صفحه',
        ];
    }



    public static function priceable_types(): array {
        return [ 'select', 'radio', 'checkbox', 'number' ];
    }


    public static function get_for_calendar( int $calendar_id ): array {
        $cal = GFCB_DB::get_calendar( $calendar_id );

        if ( ! $cal || empty( $cal->form_fields ) ) {
            return []; // بدون فیلد مشتری = فقط انتخاب زمان و پرداخت.
        }

        $decoded = json_decode( (string) $cal->form_fields, true );

        return ( is_array( $decoded ) && ! empty( $decoded ) ) ? $decoded : [];
    }



    public static function render( int $calendar_id, string $stage = 'all' ): string {
        $fields = self::get_for_calendar( $calendar_id );

        // نوع‌های ساختاری (تقویم/شکستن صفحه) در این خروجی نمایش داده نمی‌شوند.
        $fields = array_values( array_filter( $fields, function( $f ){
            $t = $f['type'] ?? 'text';
            return $t !== 'calendar' && $t !== 'page_break';
        } ) );

        if ( empty( $fields ) ) { return ''; }

        $prefill = self::prefill_values();
        $prefill['_calendar_id'] = $calendar_id;

        ob_start();
        echo '<div class="gfcb-custom-fields">';
        foreach ( $fields as $f ) {
            echo self::render_single_field( $f, $prefill );
        }
        echo '</div>';
        return ob_get_clean();
    }

    public static function render_subset( int $calendar_id, array $fields ): string {
        $fields = array_values( array_filter( $fields, function( $f ){
            $t = $f['type'] ?? 'text';
            return $t !== 'calendar' && $t !== 'page_break';
        } ) );

        if ( empty( $fields ) ) { return ''; }

        $prefill = self::prefill_values();
        $prefill['_calendar_id'] = $calendar_id;

        ob_start();
        echo '<div class="gfcb-custom-fields">';
        foreach ( $fields as $f ) {
            echo self::render_single_field( $f, $prefill );
        }
        echo '</div>';
        return ob_get_clean();
    }

    private static function prefill_for_field( array $f, array $prefill, string $key, string $type ): string|array {
        $profile_key = match ( $type ) {
            'national' => 'national_id',
            'birthdate' => 'birthdate',
            'gender' => 'gender',
            'email' => 'email',
            'tel', 'phone_verified' => 'mobile',
            default => '',
        };

        if ( $profile_key !== '' ) {
            $value = (string) ( $prefill[ $profile_key ] ?? '' );

            if ( $type === 'gender' ) {
                $labels = [
                    'male' => 'مرد',
                    'female' => 'زن',
                    'other' => 'سایر',
                    'مرد' => 'مرد',
                    'زن' => 'زن',
                    'سایر' => 'سایر',
                ];

                return $labels[ $value ] ?? '';
            }

            return $value;
        }

        if ( $type === 'file' ) {
            return '';
        }

        $previous = $prefill['_remembered'][ $key ] ?? [];

        $remember = ! empty( $f['remember'] )
            && is_array( $previous )
            && ( $previous['type'] ?? '' ) === $type
            && (int) ( $previous['calendar_id'] ?? 0 ) > 0
            && (int) $previous['calendar_id']
                === (int) ( $prefill['_calendar_id'] ?? 0 )
            && ( $previous['label'] ?? '' )
                === sanitize_text_field(
                    (string) ( $f['label'] ?? '' )
                );

        if ( $type === 'address' ) {
            $profile = self::address_value(
                $prefill['address'] ?? []
            );

            foreach ( $profile as $part ) {
                if ( $part !== '' ) {
                    return $profile;
                }
            }

            return self::address_value(
                $remember && is_array( $previous['value'] ?? null )
                    ? $previous['value']
                    : []
            );
        }

        $name_key = match ( $key ) {
            'first_name', 'name' => 'first_name',
            'last_name', 'family', 'family_name' => 'last_name',
            default => '',
        };

        if ( $type === 'text' && $name_key !== '' ) {
            return (string) ( $prefill[ $name_key ] ?? '' );
        }

        if ( $remember && is_string( $previous['value'] ?? null ) ) {
            return $previous['value'];
        }

        return '';
    }

    private static function render_single_field( array $f, array $prefill ): string {
        $key   = sanitize_key( $f['key'] ?? '' );
        $type  = in_array( ( $f['type'] ?? 'text' ), array_keys( self::types() ), true ) ? $f['type'] : 'text';
        if ( $key === '' && $type !== 'paragraph' ) { return ''; }

        $label    = esc_html( $f['label'] ?? '' );
        $required = ! empty( $f['required'] );
        $ph       = esc_attr( $f['placeholder'] ?? '' );
        $desc     = trim( (string) ( $f['desc'] ?? '' ) );
        $width_raw  = $f['width'] ?? 'full';
        $mwidth_raw = $f['width_mobile'] ?? 'full';
        $isize_raw  = $f['input_size'] ?? 'large';

        $width    = in_array( $width_raw, [ 'full', 'half', 'third', 'two_thirds' ], true ) ? $width_raw : 'full';
        $mwidth   = in_array( $mwidth_raw, [ 'full', 'half', 'third', 'two_thirds' ], true ) ? $mwidth_raw : 'full';
        $isize    = in_array( $isize_raw, [ 'small', 'medium', 'large' ], true ) ? $isize_raw : 'large';
        $name     = 'gfcb_cf[' . $key . ']';
        $star     = $required ? ' <span class="gfcb-req">*</span>' : '';
        $rattr    = $required ? ' data-required="1"' : '';

        $val = self::prefill_for_field( $f, $prefill, $key, $type );

        if (
            $val === ''
            && ! in_array(
                $type,
                [ 'national', 'birthdate', 'gender', 'file' ],
                true
            )
            && isset( $f['default_value'] )
        ) {
            $val = (string) $f['default_value'];
        }

        // تنظیمات پیشرفته‌ی جدید.
        $readonly_attr = ! empty( $f['readonly'] ) ? ' readonly' : '';
        $maxlen_attr   = ! empty( $f['maxlength'] ) ? ' maxlength="' . (int) $f['maxlength'] . '"' : '';
        $extra_attr    = $rattr . $readonly_attr . $maxlen_attr;
        $custom_class  = ! empty( $f['css_class'] ) ? ' ' . esc_attr( $f['css_class'] ) : '';
        $hide_label    = ! empty( $f['hide_label'] );

        $options  = self::normalize_options( $f['options'] ?? [] );

        ob_start();

        if ( $type === 'paragraph' ) {
            echo '<div class="gfcb-cf-row gfcb-cf-w-full gfcb-cf-paragraph' . $custom_class . '">';
            if ( $label !== '' ) { echo '<div class="gfcb-cf-para-title">' . $label . '</div>'; }
            if ( $desc !== '' ) { echo '<div class="gfcb-cf-para-text">' . esc_html( $desc ) . '</div>'; }
            echo '</div>';
            return ob_get_clean();
        }

        $fid_attr = ! empty( $f['field_id'] ) ? ' data-field-id="' . esc_attr( (int) $f['field_id'] ) . '"' : '';
        $cl_attr  = '';
        if ( ! empty( $f['conditional_logic'] ) && is_array( $f['conditional_logic'] ) && ! empty( $f['conditional_logic']['enabled'] ) ) {
            $cl_attr = ' data-cl="' . esc_attr( wp_json_encode( $f['conditional_logic'] ) ) . '"';
        }
        echo '<div class="gfcb-cf-row gfcb-cf-w-' . esc_attr( $width ) . ' gfcb-cf-mw-' . esc_attr( $mwidth ) . ' gfcb-cf-size-' . esc_attr( $isize ) . $custom_class . '" data-cf="' . esc_attr( $key ) . '" data-type="' . esc_attr( $type ) . '"' . $fid_attr . $cl_attr . '>';
        if ( ! $hide_label && $type !== 'consent' ) {
            echo '<label class="gfcb-cf-label">' . $label . $star . '</label>';
        }

        switch ( $type ) {
            case 'textarea':
                echo '<textarea class="gfcb-cf-input" name="' . esc_attr( $name ) . '" placeholder="' . $ph . '"' . $extra_attr . '>' . esc_textarea( $val ) . '</textarea>';
                break;

            case 'select':
                echo '<select class="gfcb-cf-input gfcb-cf-priceable" name="' . esc_attr( $name ) . '"' . $rattr . '>';
                echo '<option value="">— انتخاب کنید —</option>';
                foreach ( $options as $opt ) {
                    $price_attr = $opt['price'] > 0 ? ' data-price="' . esc_attr( $opt['price'] ) . '"' : '';
                    $sel = ( $val === $opt['label'] ) ? ' selected' : '';
                    $plabel = $opt['price'] > 0 ? $opt['label'] . ' (+' . number_format( $opt['price'] ) . ')' : $opt['label'];
                    echo '<option value="' . esc_attr( $opt['label'] ) . '"' . $price_attr . $sel . '>' . esc_html( $plabel ) . '</option>';
                }
                echo '</select>';
                break;

            case 'radio':
            case 'gender':
                $opts = $type === 'gender'
                    ? [
                        [ 'label' => 'مرد', 'price' => 0 ],
                        [ 'label' => 'زن', 'price' => 0 ],
                        [ 'label' => 'سایر', 'price' => 0 ],
                    ]
                    : $options;
                echo '<div class="gfcb-cf-radios">';
                foreach ( $opts as $opt ) {
                    $price_attr = $opt['price'] > 0 ? ' data-price="' . esc_attr( $opt['price'] ) . '"' : '';
                    $chk = ( $val === $opt['label'] ) ? ' checked' : '';
                    $plabel = $opt['price'] > 0 ? $opt['label'] . ' (+' . number_format( $opt['price'] ) . ')' : $opt['label'];
                    echo '<label class="gfcb-cf-radio"><input type="radio" class="gfcb-cf-input gfcb-cf-priceable" name="' . esc_attr( $name ) . '" value="' . esc_attr( $opt['label'] ) . '"' . $price_attr . $chk . $rattr . '> <span>' . esc_html( $plabel ) . '</span></label>';
                }
                echo '</div>';
                break;

            case 'checkbox':
                echo '<div class="gfcb-cf-checks">';
                foreach ( $options as $opt ) {
                    $price_attr = $opt['price'] > 0 ? ' data-price="' . esc_attr( $opt['price'] ) . '"' : '';
                    $plabel = $opt['price'] > 0 ? $opt['label'] . ' (+' . number_format( $opt['price'] ) . ')' : $opt['label'];
                    echo '<label class="gfcb-cf-check"><input type="checkbox" class="gfcb-cf-input gfcb-cf-priceable" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $opt['label'] ) . '"' . $price_attr . '> <span>' . esc_html( $plabel ) . '</span></label>';
                }
                echo '</div>';
                break;

            case 'consent':
                $consent_url = ! empty( $f['default_value'] ) ? esc_url( $f['default_value'] ) : '';
                $consent_txt = $label !== '' ? $label : 'قوانین و شرایط را می‌پذیرم';
                echo '<label class="gfcb-cf-check gfcb-cf-consent">';
                echo '<input type="checkbox" class="gfcb-cf-input gfcb-cf-consent-box" name="' . esc_attr( $name ) . '" value="1" data-required="1">';
                echo '<span>' . esc_html( $consent_txt );
                if ( $consent_url !== '' ) {
                    echo ' <a href="' . $consent_url . '" target="_blank" rel="noopener">(مشاهده قوانین)</a>';
                }
                echo '</span></label>';
                break;

            case 'file':
                echo '<div class="gfcb-cf-file" data-uploaded="0" data-name="'
                    . esc_attr( $name . '[]' )
                    . '" data-max-files="'
                    . esc_attr( (string) GFCB_Upload::MAX_FILES )
                    . '" data-max-size="'
                    . esc_attr( (string) GFCB_Upload::MAX_SIZE )
                    . '"'
                    . $rattr
                    . '>';

                echo '<input type="file" class="gfcb-cf-file-input" accept=".jpg,.jpeg,.png,.webp,.pdf" multiple hidden aria-label="انتخاب فایل‌ها">';
                echo '<button type="button" class="gfcb-cf-file-btn">افزودن فایل‌ها</button>';

                echo '<span class="gfcb-cf-file-hint">JPG / PNG / WEBP / PDF؛ هر فایل حداکثر ۵ مگابایت؛ حداکثر '
                    . esc_html( (string) GFCB_Upload::MAX_FILES )
                    . ' فایل</span>';

                echo '<ul class="gfcb-cf-file-list" aria-label="فایل‌های انتخاب‌شده"></ul>';
                echo '<div class="gfcb-cf-file-status" role="status" aria-live="polite"></div>';
                echo '</div>';
                break;

            case 'address':
                echo self::render_address(
                    $name,
                    self::address_value( $val ),
                    ! isset( $f['show_postcode'] ) || (int) $f['show_postcode'] === 1,
                    $required
                );
                break;

            case 'birthdate':
                echo self::render_birthdate( $name, $val, $rattr );
                break;

            case 'number':
                $unit_price = (float) ( $f['price'] ?? 0 );
                $pattr = $unit_price > 0 ? ' data-unit-price="' . esc_attr( $unit_price ) . '"' : '';
                echo '<input type="number" class="gfcb-cf-input gfcb-cf-priceable" name="' . esc_attr( $name ) . '" placeholder="' . $ph . '" value="' . esc_attr( $val ) . '" min="0"' . $pattr . $rattr . $readonly_attr . '>';
                break;

            case 'national':
                echo '<input type="text" class="gfcb-cf-input" name="' . esc_attr( $name ) . '" placeholder="' . ( $ph ?: 'کد ملی ۱۰ رقمی' ) . '" value="' . esc_attr( $val ) . '" inputmode="numeric" autocomplete="off" dir="ltr" maxlength="10"' . $rattr . $readonly_attr . '>';
                break;

            case 'tel':
                echo '<input type="tel" class="gfcb-cf-input" name="' . esc_attr( $name ) . '" placeholder="' . ( $ph ?: '09xxxxxxxxx' ) . '" value="' . esc_attr( $val ) . '" inputmode="numeric"' . $extra_attr . '>';
                break;

            case 'phone_verified':
                $otp_code_id = wp_unique_id( 'gfcb-otp-code-' );
                $otp_status_id = wp_unique_id( 'gfcb-otp-status-' );

                echo '<div class="gfcb-otp" data-verified="0">';
                echo '<div class="gfcb-otp-row">';
                echo '<input type="tel" class="gfcb-cf-input gfcb-otp-mobile" name="'
                    . esc_attr( $name )
                    . '" placeholder="'
                    . ( $ph ?: '09xxxxxxxxx' )
                    . '" value="'
                    . esc_attr( $val )
                    . '" inputmode="numeric" autocomplete="tel-national" maxlength="11" dir="ltr" aria-describedby="'
                    . esc_attr( $otp_status_id )
                    . '"'
                    . $rattr
                    . '>';
                echo '<button type="button" class="gfcb-otp-send">دریافت کد</button>';
                echo '</div>';

                echo '<div class="gfcb-otp-verify" style="display:none;">';
                echo '<label class="gfcb-otp-code-label" for="'
                    . esc_attr( $otp_code_id )
                    . '">کد پنج‌رقمی پیامک‌شده</label>';
                echo '<div class="gfcb-otp-row">';
                echo '<input type="text" class="gfcb-otp-code" id="'
                    . esc_attr( $otp_code_id )
                    . '" inputmode="numeric" autocomplete="one-time-code" maxlength="5" pattern="[0-9۰-۹٠-٩]{5}" placeholder="کد تأیید" dir="ltr" aria-describedby="'
                    . esc_attr( $otp_status_id )
                    . '">';
                echo '<button type="button" class="gfcb-otp-check">تأیید شماره</button>';
                echo '</div>';
                echo '</div>';

                echo '<input type="hidden" class="gfcb-otp-token" name="gfcb_cf['
                    . esc_attr( $key )
                    . '_token]" value="">';
                echo '<div class="gfcb-otp-msg" id="'
                    . esc_attr( $otp_status_id )
                    . '" role="status" aria-live="polite"></div>';
                echo '</div>';
                break;

            case 'email':
                echo '<input type="email" class="gfcb-cf-input" name="' . esc_attr( $name ) . '" placeholder="' . $ph . '" value="' . esc_attr( $val ) . '"' . $extra_attr . '>';
                break;

            default:
                echo '<input type="text" class="gfcb-cf-input" name="' . esc_attr( $name ) . '" placeholder="' . $ph . '" value="' . esc_attr( $val ) . '"' . $extra_attr . '>';
        }

        if ( $desc !== '' ) { echo '<div class="gfcb-cf-desc">' . esc_html( $desc ) . '</div>'; }
        echo '<div class="gfcb-cf-error"></div>';
        echo '</div>';

        return ob_get_clean();
    }

    public static function render_birthdate( string $name, string $val, string $rattr ): string {
        wp_enqueue_style(
            'gfcb-jalali-datepicker',
            GFCB_URL . 'assets/css/gfcb-jalali-datepicker.css',
            [],
            GFCB_VERSION
        );

        wp_enqueue_script(
            'gfcb-jalali-datepicker',
            GFCB_URL . 'assets/js/gfcb-jalali-datepicker.js',
            [ 'jquery' ],
            GFCB_VERSION,
            true
        );

        $normalized = self::normalize_birthdate( $val );
        $val = is_wp_error( $normalized ) ? '' : $normalized;

        return '<div class="gfcb-cf-birth gfcb-account-birthdate-picker">'
            . '<input type="text" class="gfcb-cf-input gfcb-jdate gfcb-account-birthdate-input" name="'
            . esc_attr( $name )
            . '" value="' . esc_attr( $val )
            . '" placeholder="انتخاب تاریخ تولد" inputmode="none" autocomplete="off" maxlength="10" readonly'
            . $rattr
            . '>'
            . '<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>'
            . '</div>';
    }

    public static function normalize_birthdate( $raw ): string|WP_Error {
        if ( is_array( $raw ) ) {
            foreach ( [ 'y', 'm', 'd' ] as $part ) {
                if (
                    isset( $raw[ $part ] )
                    && ! is_scalar( $raw[ $part ] )
                ) {
                    return new WP_Error(
                        'invalid_birthdate',
                        'تاریخ تولد معتبر نیست.'
                    );
                }
            }

            $parts = array_map(
                static fn( string $part ): string => trim(
                    (string) ( $raw[ $part ] ?? '' )
                ),
                [ 'y', 'm', 'd' ]
            );

            $raw = implode( '', $parts ) === ''
                ? ''
                : implode( '/', $parts );
        }

        if ( ! is_string( $raw ) ) {
            return new WP_Error(
                'invalid_birthdate',
                'تاریخ تولد معتبر نیست.'
            );
        }

        $raw = str_replace(
            '-',
            '/',
            trim( GFCB_User_Identity::normalize_digits( $raw ) )
        );

        if ( $raw === '' ) {
            return '';
        }

        if (
            ! preg_match(
                '/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/D',
                $raw,
                $parts
            )
        ) {
            return new WP_Error(
                'invalid_birthdate',
                'تاریخ تولد شمسی معتبر نیست.'
            );
        }

        [ $y, $m, $d ] = array_map(
            'intval',
            array_slice( $parts, 1 )
        );

        [ $ty, $tm, $td ] = GFCB_Jalali::today_jalali_full();

        if (
            $y < 1200
            || $y > $ty
            || $m < 1
            || $m > 12
            || $d < 1
            || $d > GFCB_Jalali::days_in_month( $y, $m )
            || sprintf( '%04d/%02d/%02d', $y, $m, $d )
                > sprintf( '%04d/%02d/%02d', $ty, $tm, $td )
        ) {
            return new WP_Error(
                'invalid_birthdate',
                'روز، ماه یا سال تاریخ تولد معتبر نیست.'
            );
        }

        return sprintf( '%04d/%02d/%02d', $y, $m, $d );
    }

    public static function validate( int $calendar_id, array $raw ): array {
        $fields = self::get_for_calendar( $calendar_id );
        $errors       = [];
        $data         = [];
        $email        = '';
        $mobile       = '';
        $otp_tokens   = [];
        $field_schema = [];

        // نگاشت field_id → key برای ارزیابی منطق شرطی سمت سرور.
        $id_to_key = [];
        foreach ( $fields as $ff ) {
            if ( ! empty( $ff['field_id'] ) && ! empty( $ff['key'] ) ) {
                $id_to_key[ (int) $ff['field_id'] ] = $ff['key'];
            }
        }

        foreach ( $fields as $f ) {
            $key    = sanitize_key( $f['key'] ?? '' );
            $type   = $f['type'] ?? 'text';
            $req    = ! empty( $f['required'] );
            $system = match ( $type ) {
                'national', 'birthdate', 'gender', 'file', 'address' => '',
                default => $f['system'] ?? '',
            };

            if ( $type === 'paragraph' || $key === '' ) { continue; }

            // منطق شرطی: اگر این فیلد بر اثر شرط مخفی است، نادیده گرفته می‌شود.
            if ( self::is_hidden_by_logic( $f, $raw, $id_to_key ) ) {
                continue;
            }
            
            $field_schema[ $key ] = [
                'label'  => sanitize_text_field(
                    (string) (
                        $f['label']
                        ?? $key
                    )
                ),

                'type' => sanitize_key(
                    (string) $type
                ),

                'system' => sanitize_key(
                    (string) $system
                ),

                'options' => is_array(
                    $f['options'] ?? null
                )
                    ? self::normalize_options(
                        $f['options']
                    )
                    : [],
            ];

            $rawval = $raw[ $key ] ?? '';

            if ( $type === 'checkbox' ) {
                $vals = is_array( $rawval ) ? array_map( 'sanitize_text_field', array_map( 'wp_unslash', $rawval ) ) : [];
                if ( $req && empty( $vals ) ) { $errors[ $key ] = 'انتخاب حداقل یک گزینه الزامی است.'; continue; }
                $data[ $key ] = $vals;
                continue;
            }

            if ( $type === 'consent' ) {
                $checked = ( $rawval !== '' && $rawval !== '0' && $rawval !== null );
                if ( ! $checked ) { $errors[ $key ] = 'پذیرش قوانین الزامی است.'; continue; }
                $data[ $key ] = 'پذیرفته شد';
                continue;
            }

            if ( $type === 'file' ) {
                $tokens = is_string( $rawval )
                    ? ( trim( $rawval ) === '' ? [] : [ $rawval ] )
                    : $rawval;

                if (
                    ! is_array( $tokens )
                    || count( $tokens ) > GFCB_Upload::MAX_FILES
                ) {
                    $errors[ $key ] = 'تعداد یا ساختار فایل‌های انتخاب‌شده معتبر نیست.';
                    continue;
                }

                $valid = [];

                foreach ( $tokens as $token ) {
                    if ( ! is_string( $token ) ) {
                        $errors[ $key ] = 'مرجع فایل معتبر نیست.';
                        break;
                    }

                    $token = trim( wp_unslash( $token ) );

                    if ( $token === '' ) {
                        continue;
                    }

                    if ( ! GFCB_Upload::is_claimable_token( $token ) ) {
                        $errors[ $key ] = 'فایل نامعتبر است یا قبلاً استفاده شده است.';
                        break;
                    }

                    $valid[] = $token;
                }

                if ( isset( $errors[ $key ] ) ) {
                    continue;
                }

                if ( $req && $valid === [] ) {
                    $errors[ $key ] = 'بارگذاری حداقل یک فایل الزامی است.';

                } else {
                    $data[ $key ] = array_values(
                        array_unique( $valid )
                    );
                }

                continue;
            }

            if ( $type === 'address' ) {
                $address = self::validate_address(
                    $rawval,
                    $req,
                    ! isset( $f['show_postcode'] ) || (int) $f['show_postcode'] === 1
                );

                if ( is_wp_error( $address ) ) {
                    $errors[ $key ] = $address->get_error_message();
                } else {
                    $data[ $key ] = $address;
                }

                continue;
            }

            if ( $type === 'birthdate' ) {
                $birthdate = self::normalize_birthdate(
                    wp_unslash( $rawval )
                );

                if ( is_wp_error( $birthdate ) ) {
                    $errors[ $key ] = $birthdate->get_error_message();

                } elseif ( $req && $birthdate === '' ) {
                    $errors[ $key ] = 'تاریخ تولد را انتخاب کنید.';

                } elseif ( $birthdate !== '' ) {
                    $data[ $key ] = $birthdate;
                }

                continue;
            }

            if ( $type === 'gender' ) {
                $gender = is_string( $rawval )
                    ? trim( wp_unslash( $rawval ) )
                    : '';

                if (
                    $gender !== ''
                    && ! in_array( $gender, [ 'مرد', 'زن', 'سایر' ], true )
                ) {
                    $errors[ $key ] = 'جنسیت انتخاب‌شده معتبر نیست.';

                } elseif ( $req && $gender === '' ) {
                    $errors[ $key ] = 'جنسیت را انتخاب کنید.';

                } else {
                    $data[ $key ] = $gender;
                }

                continue;
            }

            $val = is_string( $rawval ) ? trim( wp_unslash( $rawval ) ) : '';

            if ( $req && $val === '' ) { $errors[ $key ] = 'این فیلد الزامی است.'; continue; }

            if ( $val !== '' ) {
                if ( $type === 'email' && ! is_email( $val ) ) { $errors[ $key ] = 'ایمیل معتبر نیست.'; continue; }
                if ( $type === 'tel' || $type === 'phone_verified' ) {
                    $val = self::digits( $val );
                    if ( ! preg_match( '/^09\d{9}$/', $val ) ) { $errors[ $key ] = 'شماره موبایل معتبر نیست.'; continue; }
                }
                if ( $type === 'phone_verified' ) {
                    $token = isset( $raw[ $key . '_token' ] )
                        ? sanitize_text_field(
                            wp_unslash(
                                $raw[ $key . '_token' ]
                            )
                        )
                        : '';

                    if (
                        ! class_exists( 'GFCB_OTP' )
                        || ! GFCB_OTP::is_verified(
                            $val,
                            $token
                        )
                    ) {
                        $errors[ $key ] = 'شماره تلفن باید با کد تأیید شود.';
                        continue;
                    }

                    $otp_tokens[] = [
                        'mobile' => $val,
                        'token'  => $token,
                    ];
                }
                if ( $type === 'national' ) {
                    $val = trim(
                        GFCB_User_Identity::normalize_digits( $val )
                    );

                    if ( ! self::valid_national_code( $val ) ) {
                        $errors[ $key ] = 'کد ملی معتبر نیست؛ ۱۰ رقم و رقم کنترل آن را بررسی کنید.';
                        continue;
                    }
                }
                if ( $type === 'number' ) {
                    $val = self::digits( $val );
                }
            }

            $data[ $key ] = ( $type === 'textarea' ) ? sanitize_textarea_field( $val ) : sanitize_text_field( $val );

            if ( $system === 'email' || ( $type === 'email' && $email === '' ) ) { $email = sanitize_email( $val ); }
            if ( $system === 'mobile' || ( $type === 'tel' && $mobile === '' ) ) { $mobile = $val; }
        }

        return [
            'ok'           => empty( $errors ),
            'errors'       => $errors,
            'data'         => $data,
            'email'        => $email,
            'mobile'       => $mobile,
            'otp_tokens'   => $otp_tokens,
            'field_schema' => $field_schema,
        ];
    }

    public static function compute_price( int $calendar_id, array $raw ): array {
        $fields = self::get_for_calendar( $calendar_id );
        $total  = 0.0;
        $items  = [];

        foreach ( $fields as $f ) {
            $key  = sanitize_key( $f['key'] ?? '' );
            $type = $f['type'] ?? 'text';
            if ( ! in_array( $type, self::priceable_types(), true ) || $key === '' ) { continue; }

            $options = self::normalize_options( $f['options'] ?? [] );
            $rawval  = $raw[ $key ] ?? '';

            if ( $type === 'number' ) {
                $unit = (float) ( $f['price'] ?? 0 );
                $qty  = (int) self::digits( is_string( $rawval ) ? $rawval : '' );
                if ( $unit > 0 && $qty > 0 ) {
                    $line = $unit * $qty;
                    $total += $line;
                    $items[] = [ 'key' => $key, 'label' => ( $f['label'] ?? $key ) . " × {$qty}", 'price' => $line ];
                }
                continue;
            }

            if ( $type === 'checkbox' ) {
                $selected = is_array( $rawval ) ? array_map( 'sanitize_text_field', array_map( 'wp_unslash', $rawval ) ) : [];
                foreach ( $options as $opt ) {
                    if ( $opt['price'] > 0 && in_array( $opt['label'], $selected, true ) ) {
                        $total += $opt['price'];
                        $items[] = [ 'key' => $key, 'label' => $opt['label'], 'price' => $opt['price'] ];
                    }
                }
                continue;
            }

            $chosen = is_string( $rawval ) ? trim( wp_unslash( $rawval ) ) : '';
            foreach ( $options as $opt ) {
                if ( $opt['price'] > 0 && $opt['label'] === $chosen ) {
                    $total += $opt['price'];
                    $items[] = [ 'key' => $key, 'label' => $opt['label'], 'price' => $opt['price'] ];
                }
            }
        }

        return [ 'total' => $total, 'items' => $items ];
    }

    public static function normalize_options( $raw ): array {
        if ( is_string( $raw ) ) {
            $raw = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
        }
        if ( ! is_array( $raw ) ) { return []; }

        $out = [];
        foreach ( $raw as $opt ) {
            if ( is_array( $opt ) ) {
                $label = trim( (string) ( $opt['label'] ?? '' ) );
                $price = (float) ( $opt['price'] ?? 0 );
            } else {
                $parts = explode( '|', (string) $opt );
                $label = trim( $parts[0] ?? '' );
                $price = isset( $parts[1] ) ? (float) self::digits( $parts[1] ) : 0;
            }
            if ( $label !== '' ) { $out[] = [ 'label' => $label, 'price' => max( 0, $price ) ]; }
        }
        return $out;
    }

    public static function valid_national_code( string $code ): bool {
        $code = trim(
            GFCB_User_Identity::normalize_digits( $code )
        );

        if ( ! preg_match( '/^[0-9]{10}$/D', $code ) ) {
            return false;
        }

        if ( preg_match( '/^([0-9])\1{9}$/D', $code ) ) {
            return false;
        }

        $sum = 0;

        for ( $i = 0; $i < 9; $i++ ) {
            $sum += (int) $code[ $i ] * ( 10 - $i );
        }

        $remainder = $sum % 11;
        $check = (int) $code[9];

        return $remainder < 2
            ? $check === $remainder
            : $check === 11 - $remainder;
    }

    public static function valid_postcode( string $code ): bool {
        $code = trim(
            GFCB_User_Identity::normalize_digits( $code )
        );

        return preg_match( '/^[0-9]{10}$/D', $code ) === 1
            && preg_match( '/^([0-9])\1{9}$/D', $code ) !== 1;
    }

    /**
     * ارزیابی منطق شرطی سمت سرور: آیا این فیلد بر اثر شرط باید مخفی (و نادیده گرفته) شود؟
     */
    private static function is_hidden_by_logic( array $f, array $raw, array $id_to_key ): bool {
        if ( empty( $f['conditional_logic'] ) || ! is_array( $f['conditional_logic'] ) ) {
            return false;
        }
        $cl = $f['conditional_logic'];
        if ( empty( $cl['enabled'] ) || empty( $cl['field'] ) ) {
            return false;
        }

        $ctrl_key = $id_to_key[ (int) $cl['field'] ] ?? '';
        if ( $ctrl_key === '' ) {
            return false;
        }

        $current = $raw[ $ctrl_key ] ?? '';
        $target  = (string) ( $cl['value'] ?? '' );

        if ( is_array( $current ) ) {
            $current = array_map( 'strval', $current );
            $is_equal = in_array( $target, $current, true );
        } else {
            $is_equal = ( (string) $current === $target );
        }

        $met  = ( ( $cl['operator'] ?? 'is' ) === 'isnot' ) ? ! $is_equal : $is_equal;
        // action=show → اگر شرط برقرار نباشد مخفی است؛ action=hide → اگر برقرار باشد مخفی است.
        $show = ( ( $cl['action'] ?? 'show' ) === 'hide' ) ? ! $met : $met;

        return ! $show;
    }

    private static function prefill_values(): array {
    if ( ! is_user_logged_in() ) { return []; }

    $user_id = get_current_user_id();
    $user    = get_userdata( $user_id );

    $out = [];

    if ( $user ) {
        $first = get_user_meta( $user_id, 'first_name', true );
        $last  = get_user_meta( $user_id, 'last_name', true );

        $mobile = get_user_meta( $user_id, 'gfcb_mobile', true );
        if ( $mobile === '' ) { $mobile = get_user_meta( $user_id, 'billing_phone', true ); }
        if ( $mobile === '' ) { $mobile = get_user_meta( $user_id, 'mobile', true ); }
        if ( $mobile === '' ) { $mobile = get_user_meta( $user_id, 'phone', true ); }

        $out['first_name'] = (string) $first;
        $out['last_name']  = (string) $last;
        $out['email']      = (string) $user->user_email;
        $out['mobile']     = (string) $mobile;
        $out['phone']      = (string) $mobile;

        $out['national_id'] = (string) get_user_meta( $user_id, 'gfcb_national_id', true );
        $out['national']    = $out['national_id'];
        $out['gender']      = (string) get_user_meta( $user_id, 'gfcb_gender', true );
        $out['birthdate']   = (string) get_user_meta( $user_id, 'gfcb_birthdate', true );

        $out['address'] = self::address_value(
            get_user_meta( $user_id, 'gfcb_address', true )
        );
    }

    // تکمیل با آخرین رزرو قبلی، بدون overwrite کردن مقادیر پروفایل.
    if ( class_exists( 'GFCB_Reservation' ) ) {
        $rows = GFCB_Reservation::query( [
            'user_id' => $user_id,
            'limit'   => 1,
            'orderby' => 'id',
            'order'   => 'DESC',
        ] );

        if ( ! empty( $rows[0] ) ) {
            $cd = is_array( $rows[0]->customer_data ) ? $rows[0]->customer_data : [];
            $schema = is_array( $cd['_field_schema'] ?? null )
                ? $cd['_field_schema']
                : [];

            foreach ( $schema as $k => $field ) {
                if (
                    ! is_string( $k )
                    || str_starts_with( $k, '_' )
                    || ! is_array( $field )
                    || ( $field['type'] ?? '' ) === 'file'
                    || ! array_key_exists( $k, $cd )
                ) {
                    continue;
                }

                $out['_remembered'][ $k ] = [
                    'type' => (string) ( $field['type'] ?? '' ),
                    'label' => sanitize_text_field(
                        (string) ( $field['label'] ?? '' )
                    ),
                    'calendar_id' => (int) $rows[0]->calendar_id,
                    'value' => $cd[ $k ],
                ];
            }
        }
    }

    return $out;
}

    public static function address_value( mixed $raw ): array {
        if ( is_string( $raw ) ) {
            $raw = [ 'address' => $raw ];
        }

        $raw = is_array( $raw ) ? $raw : [];
        $out = [];

        foreach ( [ 'province', 'city', 'address', 'postcode' ] as $part ) {
            $value = is_string( $raw[ $part ] ?? null )
                ? $raw[ $part ]
                : '';

            $out[ $part ] = $part === 'address'
                ? sanitize_textarea_field( $value )
                : sanitize_text_field( $value );
        }

        $out['postcode'] = trim(
            GFCB_User_Identity::normalize_digits( $out['postcode'] )
        );

        return $out;
    }

    public static function validate_address(
        mixed $raw,
        bool $required = false,
        bool $show_postcode = true
    ): array|WP_Error {
        if ( $raw === '' || $raw === null ) {
            $raw = [];
        }

        if ( ! is_array( $raw ) ) {
            return new WP_Error(
                'address_structure',
                'ساختار نشانی معتبر نیست؛ صفحه را تازه کنید.'
            );
        }

        foreach ( [ 'province', 'city', 'address', 'postcode' ] as $part ) {
            if (
                isset( $raw[ $part ] )
                && ! is_string( $raw[ $part ] )
            ) {
                return new WP_Error(
                    'address_structure',
                    'ساختار اجزای نشانی معتبر نیست.'
                );
            }
        }

        $value = self::address_value( $raw );

        if (
            $required
            && (
                $value['province'] === ''
                || $value['city'] === ''
                || $value['address'] === ''
            )
        ) {
            return new WP_Error(
                'address_required',
                'استان، شهر و نشانی را کامل وارد کنید.'
            );
        }

        if (
            $value['province'] !== ''
            && ! array_key_exists(
                $value['province'],
                self::iran_provinces()
            )
        ) {
            return new WP_Error(
                'address_province',
                'استان انتخاب‌شده معتبر نیست.'
            );
        }

        if (
            (
                $value['city'] !== ''
                && $value['province'] === ''
            )
            || mb_strlen( $value['city'] ) > 100
            || mb_strlen( $value['address'] ) > 1000
        ) {
            return new WP_Error(
                'address_value',
                'استان و شهر را بررسی کنید؛ نشانی حداکثر ۱۰۰۰ کاراکتر است.'
            );
        }

        if ( ! $show_postcode ) {
            unset( $value['postcode'] );

        } elseif (
            $value['postcode'] !== ''
            && ! self::valid_postcode( $value['postcode'] )
        ) {
            return new WP_Error(
                'address_postcode',
                'کد پستی باید ۱۰ رقم باشد و تمام ارقام آن یکسان نباشند.'
            );

        } elseif (
            $required
            && $value['postcode'] === ''
        ) {
            return new WP_Error(
                'address_postcode_required',
                'کد پستی الزامی است.'
            );
        }

        return $value;
    }

    public static function render_address(
        string $name,
        array $value = [],
        bool $show_postcode = true,
        bool $required = false
    ): string {
        gfcb_register_front_scripts();
        wp_enqueue_script( 'gfcb-core' );

        $value = self::address_value( $value );
        $places = self::iran_provinces();
        $cities = $places[ $value['province'] ] ?? [];

        $province_id = wp_unique_id( 'gfcb-province-' );
        $city_id = wp_unique_id( 'gfcb-city-' );

        $required_attr = $required
            ? ' data-required="1"'
            : '';

        ob_start();
        ?>
        <div
            class="gfcb-cf-address"
            data-selected-city="<?php echo esc_attr( $value['city'] ); ?>"
        >
            <div class="gfcb-cf-addr-row">
                <div class="gfcb-cf-addr-field">
                    <label for="<?php echo esc_attr( $province_id ); ?>">
                        استان
                    </label>

                    <select
                        id="<?php echo esc_attr( $province_id ); ?>"
                        class="gfcb-cf-input gfcb-cf-addr-province"
                        name="<?php echo esc_attr( $name ); ?>[province]"
                        <?php echo $required_attr; ?>
                    >
                        <option value="">انتخاب استان</option>

                        <?php foreach ( array_keys( $places ) as $province ) : ?>
                            <option
                                value="<?php echo esc_attr( $province ); ?>"
                                <?php selected( $value['province'], $province ); ?>
                            >
                                <?php echo esc_html( $province ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="gfcb-cf-addr-field">
                    <label for="<?php echo esc_attr( $city_id ); ?>">
                        شهر
                    </label>

                    <select
                        id="<?php echo esc_attr( $city_id ); ?>"
                        class="gfcb-cf-input gfcb-cf-addr-city"
                        name="<?php echo esc_attr( $name ); ?>[city]"
                        <?php echo $required_attr; ?>
                        <?php disabled( $value['province'], '' ); ?>
                    >
                        <option value="">
                            <?php
                            echo $value['province'] === ''
                                ? 'ابتدا استان را انتخاب کنید'
                                : 'انتخاب شهر';
                            ?>
                        </option>

                        <?php foreach ( $cities as $city ) : ?>
                            <option
                                value="<?php echo esc_attr( $city ); ?>"
                                <?php selected( $value['city'], $city ); ?>
                            >
                                <?php echo esc_html( $city ); ?>
                            </option>
                        <?php endforeach; ?>

                        <?php
                        if (
                            $value['province'] !== ''
                            && $value['city'] !== ''
                            && ! in_array(
                                $value['city'],
                                $cities,
                                true
                            )
                        ) :
                            ?>
                            <option
                                value="<?php echo esc_attr( $value['city'] ); ?>"
                                selected
                            >
                                <?php
                                echo esc_html(
                                    $value['city'] . ' — ثبت‌شده قبلی'
                                );
                                ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <small
                class="gfcb-cf-city-status"
                role="status"
                aria-live="polite"
            >
                برای انتخاب شهر، ابتدا استان را مشخص کنید.
            </small>

            <textarea
                class="gfcb-cf-input gfcb-cf-addr-address"
                name="<?php echo esc_attr( $name ); ?>[address]"
                maxlength="1000"
                autocomplete="street-address"
                aria-label="نشانی کامل"
                placeholder="نشانی کامل (خیابان، کوچه، پلاک و واحد)"
                <?php echo $required_attr; ?>
            ><?php echo esc_textarea( $value['address'] ); ?></textarea>

            <?php if ( $show_postcode ) : ?>
                <input
                    type="text"
                    class="gfcb-cf-input gfcb-cf-addr-postcode"
                    name="<?php echo esc_attr( $name ); ?>[postcode]"
                    value="<?php echo esc_attr( $value['postcode'] ); ?>"
                    dir="ltr"
                    inputmode="numeric"
                    maxlength="10"
                    autocomplete="postal-code"
                    aria-label="کد پستی"
                    placeholder="کد پستی ۱۰ رقمی"
                    <?php echo $required_attr; ?>
                >
            <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private static function digits( string $raw ): string {
        $fa = [ '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩' ];
        $en = [ '0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9' ];
        return preg_replace( '/[^0-9]/', '', str_replace( $fa, $en, trim( $raw ) ) );
    }
}