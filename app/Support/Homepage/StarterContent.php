<?php

namespace App\Support\Homepage;

use App\Models\HomepageEntry;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use App\Services\HomepageSettings;
use Illuminate\Support\Facades\DB;

/**
 * First words for a new website, to be edited before it opens. The madrasa named
 * in the settings gets the text its previous website had in the code. Only fills
 * what is empty; running it twice changes nothing.
 */
class StarterContent
{
    public function __construct(private readonly HomepageSettings $settings) {}

    public function apply(User $user, Tenant $tenant): void
    {
        DB::transaction(function () use ($user, $tenant): void {
            $settings = $this->settings->get();
            $fill = function (array &$group, string $key, mixed $value): void {
                if (blank($group[$key] ?? null) || (is_array($group[$key]) && array_filter($group[$key]) === [])) {
                    $group[$key] = $value;
                }
            };
            $t = fn (string $ur, string $en, string $ar = ''): array => compact('ur', 'en', 'ar');

            // The website form accepts fewer kinds of number than the office form.
            $phone = (string) $tenant->contact_phone;
            $fill($settings['contact'], 'phone', preg_match('/^\+?[0-9()\-\s]{7,30}$/', $phone) === 1 ? $phone : '');
            $fill($settings['contact'], 'email', (string) $tenant->contact_email);
            $fill($settings['contact'], 'address', $t((string) $tenant->address, (string) $tenant->address));

            // The previous website belonged to one madrasa. Its name, founder,
            // phone and address must never appear on another madrasa's website.
            if (PublicTenant::isConfigured($tenant)) {
                $fill($settings['identity'], 'name', $t('مدرسہ دارالارقم', 'Madrasa Dar-e-Arqam', 'مدرسة دار الأرقم'));
                $fill($settings['about'], 'intro', $t(
                    'قرآن، حدیث، فقہ اور عربی کے ساتھ اردو، انگریزی اور ریاضی بھی — تاکہ طلبہ ایمان اور روزمرہ مہارتوں میں دونوں ترقی کریں۔',
                    'Quran, Hadith, Fiqh and Arabic alongside Urdu, English and mathematics, so students grow in faith and in everyday skills.',
                ));
                $fill($settings['about'], 'founder', $t(
                    'سنگ بنیاد بدست: مولانا مقصود گل رحمۃ اللّٰہ علیہ، مولانا عبداللّٰہ منتظر صاحب اور علاقائی علماء کرام۔',
                    'Foundation stone laid by Maulana Maqsood Gul (rahimahullah), Maulana Abdullah Muntazir and local ulama.',
                ));
                $fill($settings['about'], 'established', '2020-06-03');
                $fill($settings['contact'], 'phone', '+923349798988');
                $fill($settings['contact'], 'whatsapp', '+923349798988');
                $fill($settings['contact'], 'email', 'qarimuhammadarif988@gmail.com');
                $fill($settings['contact'], 'address', $t('گرگری، پاکستان', 'Gurguri, Pakistan'));
                $fill($settings['contact'], 'hours', $t('ہفتہ تا جمعرات، صبح ۸ تا دوپہر ۲', 'Saturday to Thursday, 8 am to 2 pm'));
            }

            $fill($settings['identity'], 'intro', $t('قرآن و سنت کی تعلیم، تربیت اور کردار سازی کا جامع نظام', 'Quran and Sunnah education, upbringing and character building.', 'تعليم القرآن والسنة وتربية الأخلاق'));
            $fill($settings['footer'], 'text', $t('قرآن کی تعلیم، علم کی جستجو اور اچھے کردار کی تربیت۔', 'Teaching the Quran, seeking knowledge, building character.'));
            $fill($settings['pages'], 'admissions', $t(
                "۱۔ درخواست فارم: طالب علم اور سرپرست کی تفصیل کے ساتھ فارم مکمل کریں۔\n۲۔ دستاویزات: بی فارم یا شناختی کارڈ، دو تصاویر اور سابقہ سرٹیفکیٹ (اگر ہو)۔\n۳۔ ملاقات: مختصر انٹرویو اور سطح کا امتحان مناسب کلاس کا تعین کرتا ہے۔\n۴۔ داخلہ نمبر: منظوری کے بعد رجسٹریشن نمبر اور طالب علم کارڈ ملتا ہے۔",
                "1. Fill in the form with the student and guardian details.\n2. Submit the B-form or ID card, two photos and a previous certificate if any.\n3. A short interview and level test decide the right class.\n4. After approval you receive a registration number and student card.",
            ));

            $this->settings->save($settings, $user);
            $this->services($t);
            $this->departments();
        });
    }

    private function services(\Closure $t): void
    {
        if (HomepageEntry::query()->where('type', 'service')->exists()) {
            return;
        }

        $services = [
            ['mosque', '/madrasa/page/about', $t('تعارف جامعہ', 'About us'), $t('ہمارا تعارف، تاریخ اور مقاصد', 'Who we are, our history and aims')],
            ['graduation', '/madrasa/departments', $t('شعبہ جات', 'Departments'), $t('تعلیمی شعبوں کی تفصیل', 'Our educational departments')],
            ['book', '/madrasa/page/academics', $t('نظام تعلیم', 'Academic system'), $t('نصاب، اوقات اور امتحانات', 'Curriculum, timings and exams')],
            ['form', '/madrasa/page/admissions', $t('داخلہ معلومات', 'Admissions'), $t('شرائط اور طریقۂ داخلہ', 'Requirements and how to apply')],
            ['library', '/madrasa/library', $t('کتب و مطبوعات', 'Books'), $t('کتب اور علمی مواد', 'Books and study material')],
            ['phone', '/madrasa/page/contact', $t('رابطہ', 'Contact'), $t('ہم سے رابطہ کریں', 'Get in touch with us')],
        ];

        foreach ($services as $sort => [$icon, $url, $title, $summary]) {
            HomepageEntry::create([
                'type' => 'service', 'title' => $title, 'summary' => $summary, 'url' => $url,
                'meta' => ['icon' => $icon], 'sort' => $sort, 'is_published' => true,
            ]);
        }
    }

    /** One department for each kind of class the madrasa is actually running. */
    private function departments(): void
    {
        if (HomepageEntry::query()->where('type', 'department')->exists()) {
            return;
        }

        $names = [
            'hifz' => ['ur' => 'شعبہ حفظ القرآن', 'en' => 'Hifz-ul-Quran', 'ar' => 'قسم تحفيظ القرآن'],
            'nazra' => ['ur' => 'شعبہ ناظرہ', 'en' => 'Nazra', 'ar' => 'قسم التلاوة'],
            'dars_e_nizami' => ['ur' => 'شعبہ درس نظامی', 'en' => 'Dars-e-Nizami', 'ar' => 'الدرس النظامي'],
            'tajweed' => ['ur' => 'شعبہ تجوید و قراءت', 'en' => 'Tajweed', 'ar' => 'قسم التجويد'],
            'arabic' => ['ur' => 'شعبہ عربیہ', 'en' => 'Arabic', 'ar' => 'قسم اللغة العربية'],
            'modern' => ['ur' => 'شعبہ عصری تعلیم', 'en' => 'Modern studies', 'ar' => 'التعليم العصري'],
        ];
        $types = MadrasaClass::query()->where('is_active', true)->distinct()->pluck('type')->all();

        foreach (array_values(array_intersect(array_keys($names), $types)) as $sort => $type) {
            HomepageEntry::create(['type' => 'department', 'title' => $names[$type], 'sort' => $sort, 'is_published' => true]);
        }
    }
}
