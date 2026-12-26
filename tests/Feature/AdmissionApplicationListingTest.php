<?php

namespace Tests\Feature;

use App\Services\AdmissionApplicationListing;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationAuditLog;
use App\Models\MadrasaClass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class AdmissionApplicationListingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // They make a table of their own, so they never touch a database that stays.
        if (config('database.default') === 'mysql') {
            $this->markTestSkipped('Listing tests run on in-memory SQLite only.');
        }

        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')) {
            throw new RuntimeException('Listing tests require in-memory SQLite.');
        }

        Schema::create('listing_fixtures', function (Blueprint $table): void {
            $table->id();
            $table->string('student_name');
            $table->string('student_name_ur')->nullable();
            $table->string('father_name')->nullable();
            $table->string('admission_number')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->date('admission_date');
            $table->timestamps();
        });
    }

    private function listingQuery()
    {
        return (new class extends Model
        {
            protected $table = 'listing_fixtures';
        })->newQuery();
    }

    private function insert(string $name, string $status = 'pending', int $class = 1): void
    {
        DB::table('listing_fixtures')->insert([
            'student_name' => $name, 'father_name' => 'Test father', 'status' => $status,
            'academic_session_id' => 1, 'class_id' => $class, 'admission_date' => '2026-01-10',
            'created_at' => '2026-01-10 10:00:00', 'updated_at' => '2026-01-10 10:00:00',
        ]);
    }

    public function test_search_and_filters_return_matching_applications(): void
    {
        $this->insert('Example student');
        $this->insert('Another student', 'approved', 2);
        $result = app(AdmissionApplicationListing::class)->paginate($this->listingQuery(), [
            'search' => 'Example', 'status' => 'pending', 'academic_session_id' => 1,
            'class_id' => 1, 'date_from' => '2026-01-01', 'date_to' => '2026-01-31',
        ]);

        $this->assertSame(1, $result->total());
        $this->assertSame('Example student', $result->items()[0]->student_name);
    }

    public function test_pagination_is_stable_for_equal_timestamps(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->insert('Student '.$i);
        }
        $result = app(AdmissionApplicationListing::class)->paginate($this->listingQuery(), ['page' => 2]);
        $this->assertSame(16, $result->total());
        $this->assertSame(1, $result->items()[0]->id);
    }

    public function test_invalid_filter_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(AdmissionApplicationListing::class)->paginate($this->listingQuery(), ['status' => 'unknown']);
    }

    public function test_end_date_can_be_used_without_start_date(): void
    {
        $this->insert('Example student');
        $result = app(AdmissionApplicationListing::class)->paginate($this->listingQuery(), ['date_to' => '2026-01-31']);
        $this->assertSame(1, $result->total());
    }

    public function test_empty_filter_values_do_not_restrict_results(): void
    {
        $this->insert('Example student');
        $result = app(AdmissionApplicationListing::class)->paginate($this->listingQuery(), [
            'search' => '', 'status' => '', 'academic_session_id' => '', 'class_id' => '',
            'date_from' => '', 'date_to' => '',
        ]);
        $this->assertSame(1, $result->total());
    }

    public function test_display_contract_uses_loaded_relationships_and_history(): void
    {
        $application = new AdmissionApplication([
            'student_name' => 'Test student', 'father_name' => 'Test father',
            'status' => 'pending', 'admission_date' => '2026-01-10',
        ]);
        $application->id = 7;
        $application->setRelation('academicSession', new AcademicSession(['name' => 'Test session']));
        $application->setRelation('madrasaClass', new MadrasaClass(['name' => 'Test class']));
        $application->setRelation('documents', collect([1]));
        $application->setRelation('auditLogs', collect([new AdmissionApplicationAuditLog(['action' => 'submitted'])]));

        $display = app(AdmissionApplicationListing::class)->forDisplay($application);
        $this->assertSame('7', $display['id']);
        $this->assertSame('Test session', $display['academic_session']);
        $this->assertSame('Test class', $display['class_name']);
        $this->assertSame('pending', $display['document_status']);
        $this->assertSame('submitted', $display['history'][0]['action']);
    }
}
