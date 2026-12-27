<?php

namespace Tests\Feature;

use App\Services\MadrasaRulesService;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class MadrasaRulesServiceTest extends TestCase
{
    private MadrasaRulesService $rules;

    protected function setUp(): void
    {
        parent::setUp();

        // They make tables of their own, so they never touch a database that stays.
        if (config('database.default') === 'mysql') {
            $this->markTestSkipped('These tests run on in-memory SQLite only.');
        }

        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')) {
            throw new RuntimeException('These tests require an in-memory SQLite database.');
        }

        Schema::create('tenants', fn (Blueprint $table) => $table->id());
        Schema::create('users', fn (Blueprint $table) => $table->id());
        $migration = require database_path('migrations/2027_12_11_000001_create_madrasa_rule_tables.php');
        $migration->up();
        DB::table('tenants')->insert(['id' => 1]);
        DB::table('users')->insert(['id' => 1]);
        $this->rules = app(MadrasaRulesService::class);
    }

    private function draftData(): array
    {
        return [
            'title' => 'Test document',
            'rules' => [
                ['rule_number' => 1, 'content_ur' => 'پہلا متن', 'is_active' => true],
                ['rule_number' => 2, 'content_ur' => 'دوسرا متن', 'is_active' => true],
            ],
        ];
    }

    public function test_draft_can_be_reordered_and_copied(): void
    {
        $draft = $this->rules->createDraft(1, 1, $this->draftData());
        [$first, $second] = $draft->rules;
        $data = $this->draftData();
        $data['rules'][0]['id'] = $first->id;
        $data['rules'][0]['rule_number'] = 2;
        $data['rules'][1]['id'] = $second->id;
        $data['rules'][1]['rule_number'] = 1;
        $updated = $this->rules->updateDraft($draft, 1, $data);
        $this->assertSame($second->id, $updated->rules->first()->id);

        $copy = $this->rules->copyDraft($updated, 1);
        $this->assertSame(2, $copy->version_number);
        $this->assertNotSame($updated->rules->first()->id, $copy->rules->first()->id);
        $this->assertSame($updated->rules->first()->content_ur, $copy->rules->first()->content_ur);
        $display = $this->rules->forDisplay($copy);
        $this->assertSame((string) $copy->id, $display['id']);
        $this->assertSame('', $display['rules'][0]['content_en']);
    }

    public function test_publishing_archives_the_previous_version(): void
    {
        $first = $this->rules->createDraft(1, 1, $this->draftData());
        $first = $this->rules->publish($first, 1);
        $second = $this->rules->copyDraft($first, 1);
        $second = $this->rules->publish($second, 1);
        $this->assertSame('archived', $first->fresh()->status);
        $this->assertSame('published', $second->status);
        $this->assertSame(1, $second->published_by);
        $this->assertNotNull($second->published_at);
        $this->assertSame('archived', $this->rules->archive($second, 1)->status);
        $this->assertCount(2, $first->fresh()->rules);
    }

    public function test_published_versions_cannot_be_edited(): void
    {
        $version = $this->rules->publish($this->rules->createDraft(1, 1, $this->draftData()), 1);
        $this->expectException(DomainException::class);
        $this->rules->updateDraft($version, 1, $this->draftData());
    }

    public function test_metadata_update_keeps_rules_when_omitted(): void
    {
        $draft = $this->rules->createDraft(1, 1, $this->draftData());
        $updated = $this->rules->updateDraft($draft, 1, ['title' => 'Updated title']);
        $this->assertSame('Updated title', $updated->title);
        $this->assertCount(2, $updated->rules);
    }

    public function test_print_document_uses_selected_version_and_language(): void
    {
        $data = $this->draftData();
        $data['rules'][0]['content_en'] = 'First rule';
        $data['rules'][1]['is_active'] = false;
        $version = $this->rules->createDraft(1, 1, $data);
        $html = $this->rules->printDocument($version, 'en', 'Test Madrasa', null, ['version' => 'Edition'])->render();

        $this->assertStringContainsString('dir="ltr"', $html);
        $this->assertStringContainsString('First rule', $html);
        $this->assertStringContainsString('Edition', $html);
        $this->assertStringNotContainsString('دوسرا متن', $html);
        $rtl = $this->rules->printDocument($version, 'ur', 'Test Madrasa', null, [])->render();
        $this->assertStringContainsString('dir="rtl"', $rtl);
        $this->assertStringContainsString('پہلا متن', $rtl);
    }

    public function test_duplicate_numbers_and_empty_urdu_are_rejected(): void
    {
        $data = $this->draftData();
        $data['rules'][1]['rule_number'] = 1;
        $data['rules'][0]['content_ur'] = '';
        try {
            $this->rules->createDraft(1, 1, $data);
            $this->fail('Expected validation to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rules.0.content_ur', $exception->errors());
            $this->assertArrayHasKey('rules.1.rule_number', $exception->errors());
        }
    }
}
