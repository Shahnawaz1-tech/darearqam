<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdmissionApplicationPrintTest extends TestCase
{
    public function test_print_template_supports_language_and_signature_sections(): void
    {
        $data = [
            'institutionName' => 'Test Madrasa',
            'application' => ['student_name' => 'Test student', 'guardian_name' => 'Test guardian'],
            'labels' => ['heading' => 'Application'],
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
        $data = ['institutionName' => 'Test Madrasa', 'application' => []];
        $urdu = view('documents.admission-application', [...$data, 'locale' => 'ur'])->render();
        $arabic = view('documents.admission-application', [...$data, 'locale' => 'ar'])->render();
        $this->assertStringContainsString('سرپرست کے دستخط', $urdu);
        $this->assertStringContainsString('توقيع ولي الأمر', $arabic);
    }
}
