<?php

namespace App\Services;

use App\Models\AdmissionBloodGroup;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocumentType;
use App\Models\AdmissionProvince;
use App\Models\AdmissionTajweedLevel;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

class AdmissionCatalogDefaults
{
    /** Urdu names of the entries every madrasa starts with, by code. */
    public const URDU = [
        'HIFZ' => 'حفظ القرآن',
        'NAZRA' => 'ناظرہ قرآن',
        'TAJWEED' => 'تجوید و قراءت',
        'DARS_NIZAMI' => 'درسِ نظامی',
        'SCHOOL' => 'اسکول کی تعلیم',
        'OTHER' => 'دیگر کورسز',
        'STUDENT_PHOTO' => 'طالب علم کی تصویر',
        'B_FORM_COPY' => 'ب فارم کی کاپی',
        'FATHER_CNIC_COPY' => 'والد کے شناختی کارڈ کی کاپی',
        'PREVIOUS_CERTIFICATE' => 'سابقہ اسکول یا مدرسے کی سند',
        'PREVIOUS_RESULT_CARD' => 'سابقہ رزلٹ کارڈ',
        'BEGINNER' => 'ابتدائی',
        'INTERMEDIATE' => 'درمیانی',
        'ADVANCED' => 'اعلیٰ',
        'PK-PB' => 'پنجاب',
        'PK-SD' => 'سندھ',
        'PK-KP' => 'خیبر پختونخوا',
        'PK-BA' => 'بلوچستان',
        'PK-IS' => 'اسلام آباد',
        'PK-AJ' => 'آزاد جموں و کشمیر',
        'PK-GB' => 'گلگت بلتستان',
    ];

    /** The same in Arabic. */
    public const ARABIC = [
        'HIFZ' => 'حفظ القرآن الكريم',
        'NAZRA' => 'تلاوة القرآن نظرًا',
        'TAJWEED' => 'التجويد والقراءات',
        'DARS_NIZAMI' => 'الدرس النظامي',
        'SCHOOL' => 'التعليم المدرسي',
        'OTHER' => 'دورات أخرى',
        'STUDENT_PHOTO' => 'صورة الطالب',
        'B_FORM_COPY' => 'نسخة من شهادة تسجيل الطفل',
        'FATHER_CNIC_COPY' => 'نسخة من بطاقة هوية الأب',
        'PREVIOUS_CERTIFICATE' => 'شهادة المدرسة السابقة',
        'PREVIOUS_RESULT_CARD' => 'كشف الدرجات السابق',
        'BEGINNER' => 'مبتدئ',
        'INTERMEDIATE' => 'متوسط',
        'ADVANCED' => 'متقدم',
        'PK-PB' => 'البنجاب',
        'PK-SD' => 'السند',
        'PK-KP' => 'خيبر بختونخوا',
        'PK-BA' => 'بلوشستان',
        'PK-IS' => 'إسلام آباد',
        'PK-AJ' => 'آزاد جامو وكشمير',
        'PK-GB' => 'جلجت بلتستان',
    ];

    public function seed(Tenant $tenant): void
    {
        $context = app(TenantContext::class);
        $previousTenants = $context->tenants();
        $previousTenant = $context->current();

        try {
            $context->initialize(new Collection([$tenant]), $tenant);
            $this->seedCurrentTenant();
        } finally {
            $context->initialize($previousTenants, $previousTenant);
        }
    }

    private function seedCurrentTenant(): void
    {
        $departments = [];
        foreach ([
            ['HIFZ', 'Hifz-ul-Quran'],
            ['NAZRA', 'Nazra Quran'],
            ['TAJWEED', 'Tajweed & Qiraat'],
            ['DARS_NIZAMI', 'Dars-e-Nizami'],
            ['SCHOOL', 'School Education'],
            ['OTHER', 'Other Courses'],
        ] as $order => [$code, $name]) {
            $departments[$code] = AdmissionDepartment::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_active' => true, 'sort_order' => $order],
            );
        }

        foreach ([
            ['hifz', 'HIFZ'],
            ['nazra', 'NAZRA'],
            ['tajweed', 'TAJWEED'],
            ['dars_e_nizami', 'DARS_NIZAMI'],
            ['modern', 'SCHOOL'],
            ['arabic', 'OTHER'],
            ['general', 'OTHER'],
        ] as [$type, $departmentCode]) {
            MadrasaClass::query()
                ->where('type', $type)
                ->whereNull('department_id')
                ->update(['department_id' => $departments[$departmentCode]->id]);
        }

        foreach ([
            ['O_POS', 'O+'], ['O_NEG', 'O-'],
            ['A_POS', 'A+'], ['A_NEG', 'A-'],
            ['B_POS', 'B+'], ['B_NEG', 'B-'],
            ['AB_POS', 'AB+'], ['AB_NEG', 'AB-'],
        ] as $order => [$code, $name]) {
            AdmissionBloodGroup::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_active' => true, 'sort_order' => $order],
            );
        }

        foreach ([
            ['BEGINNER', 'Beginner'],
            ['INTERMEDIATE', 'Intermediate'],
            ['ADVANCED', 'Advanced'],
        ] as $order => [$code, $name]) {
            AdmissionTajweedLevel::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_active' => true, 'sort_order' => $order],
            );
        }

        foreach ([
            ['PK-PB', 'Punjab'],
            ['PK-SD', 'Sindh'],
            ['PK-KP', 'Khyber Pakhtunkhwa'],
            ['PK-BA', 'Balochistan'],
            ['PK-IS', 'Islamabad Capital Territory'],
            ['PK-AJ', 'Azad Jammu and Kashmir'],
            ['PK-GB', 'Gilgit-Baltistan'],
        ] as $order => [$code, $name]) {
            AdmissionProvince::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_active' => true, 'sort_order' => $order],
            );
        }

        foreach ([
            ['STUDENT_PHOTO', 'Student Photograph', ['jpg', 'jpeg', 'png'], 2048, true],
            ['B_FORM_COPY', 'B-Form Copy', ['jpg', 'jpeg', 'png', 'pdf'], 5120, true],
            ['FATHER_CNIC_COPY', 'Father CNIC Copy', ['jpg', 'jpeg', 'png', 'pdf'], 5120, true],
            ['PREVIOUS_CERTIFICATE', 'Previous School/Madrasa Certificate', ['jpg', 'jpeg', 'png', 'pdf'], 5120, false],
            ['PREVIOUS_RESULT_CARD', 'Previous Result Card', ['jpg', 'jpeg', 'png', 'pdf'], 5120, false],
        ] as $order => [$code, $name, $allowedMimes, $maxSizeKb, $required]) {
            AdmissionDocumentType::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'allowed_mimes' => $allowedMimes,
                    'max_size_kb' => $maxSizeKb,
                    'is_required' => $required,
                    'is_active' => true,
                    'sort_order' => $order,
                ],
            );
        }
    }
}
