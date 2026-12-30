<?php

use App\Models\WhatsAppTestMessage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    // This suite uses a new in-memory SQLite database for each application.
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');
    Artisan::call('migrate', ['--force' => true]);
    Http::preventStrayRequests();
    $this->madrasa = attendanceMadrasa();
    $this->tenant = $this->madrasa['tenant'];
    $this->owner = $this->madrasa['owner'];
    config(['services.whatsapp_cloud' => [
        'phone_number_id' => '109876543210', 'access_token' => 'test-token',
        'api_version' => 'v1', 'notice_template' => 'madrasa_notice', 'notice_language' => 'en',
    ]]);
    $this->form = ['request_id' => (string) Str::uuid(), 'recipient' => '+923001234567', 'body' => 'Local test'];
});

test('a manual test records provider acceptance and does not send twice', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]])]);
    openAs($this->owner, $this->tenant)->post('/admin/settings/whatsapp/test-message', $this->form)->assertSessionHasNoErrors();
    $this->post('/admin/settings/whatsapp/test-message', $this->form)->assertSessionHasNoErrors();
    Http::assertSentCount(1);
    $message = WhatsAppTestMessage::query()->firstOrFail();
    expect($message->status)->toBe('accepted')->and($message->provider_reference)->toBe('wamid.test');
});

test('a provider refusal is recorded as failed', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 123]], 400)]);
    openAs($this->owner, $this->tenant)->post('/admin/settings/whatsapp/test-message', $this->form)->assertSessionHasNoErrors();
    expect(WhatsAppTestMessage::query()->firstOrFail()->status)->toBe('failed');
});

test('invalid recipient and message do not submit a request', function () {
    Http::fake();
    openAs($this->owner, $this->tenant)->post('/admin/settings/whatsapp/test-message', [
        ...$this->form, 'recipient' => 'not-a-number', 'body' => '',
    ])->assertSessionHasErrors(['recipient', 'body']);
    Http::assertNothingSent();
    expect(WhatsAppTestMessage::query()->count())->toBe(0);
});
