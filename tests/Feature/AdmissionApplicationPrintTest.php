<?php

namespace Tests\Feature;

use App\Models\AdmissionApplication;
use Tests\TestCase;

class AdmissionApplicationPrintTest extends TestCase
{
    public function test_print_template_supports_language_and_signature_sections(): void
    {
        $data = [
            'institutionName' => 'Test Madrasa',
            'application' => new AdmissionApplication(['admission_number' => 'A26-TEST22']),
            'sections' => [
                ['key' => 'child', 'title' => null, 'answers' => [
                    ['key' => 'student_name', 'label' => null, 'type' => 'text', 'value' => 'Test student', 'choice' => null],
                    ['key' => 'guardian_name', 'label' => null, 'type' => 'text', 'value' => 'Test guardian', 'choice' => null],
                ]],
            ],
        ];

        foreach (['en' => 'ltr', 'ur' => 'rtl', 'ar' => 'rtl'] as $locale => $direction) {
            $html = view('documents.admission-application', [...$data, 'locale' => $locale])->render();
            $this->assertStringContainsString('dir="'.$direction.'"', $html);
            $this->assertStringContainsString('Test student', $html);
            $this->assertStringContainsString('Test guardian', $html);
            $this->assertStringContainsString('size: A4 portrait', $html);
        }
    }

    public function test_print_template_uses_localized_labels_without_caller_overrides(): void
    {
        $data = ['institutionName' => 'Test Madrasa', 'application' => new AdmissionApplication, 'sections' => []];
        $urdu = view('documents.admission-application', [...$data, 'locale' => 'ur'])->render();
        $arabic = view('documents.admission-application', [...$data, 'locale' => 'ar'])->render();
        $this->assertStringContainsString('سرپرست کے دستخط', $urdu);
        $this->assertStringContainsString('توقيع ولي الأمر', $arabic);
    }
}
