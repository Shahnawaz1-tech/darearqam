<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\WhatsAppTestMessage;
use App\Services\AttendanceAlertMessenger;
use App\Services\WhatsAppAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WhatsAppTestMessageController extends Controller
{
    public function __invoke(Request $request, WhatsAppAccount $account, AttendanceAlertMessenger $messenger): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'recipient' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/D'],
            'body' => ['required', 'string', 'max:900'],
        ]);
        $template = $account->template('notice');
        if (! $account->ready('notice')) {
            return back()->withErrors(['test_message' => __('Configure WhatsApp and its approved notice template first.')]);
        }

        $message = WhatsAppTestMessage::query()->firstOrCreate(
            ['request_id' => $data['request_id']],
            ['recipient' => $data['recipient'], 'body' => $data['body'], 'template' => $template['name'], 'status' => 'pending'],
        );
        if (! $message->wasRecentlyCreated) {
            return back()->with('success', __('This test request was already recorded.'));
        }

        try {
            $result = $messenger->sendWhatsApp($data['recipient'], [app(\App\Tenancy\TenantContext::class)->current()->name, $data['body']], $template['name'], $template['language']);
            $message->update([
                'status' => $result['ok'] ? 'accepted' : 'failed',
                'provider_reference' => $result['id'] ?? null,
                'detail' => $result['detail'],
            ]);
        } catch (ConnectionException) {
            // A timeout can occur after the provider received the message.
            $message->update(['status' => 'unknown', 'detail' => 'The provider response was not received.']);
        }

        return back()->with('success', __('Test request recorded. Check the message history for its status.'));
    }
}
