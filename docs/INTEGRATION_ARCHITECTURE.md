# Integration Architecture

Date: 22 December 2026. **Proposed design.** Only the attendance alert path in section 1 exists. No provider was contacted.

## 1. Today

`AttendanceService` → `EvaluateAttendanceAlerts` → `DeliverAttendanceAlert` → `AttendanceAlertMessenger` → WhatsApp Cloud API or Twilio SMS.

Limits: one server-wide credential set; one template; consent is a single checkbox; no webhook; no retry on a provider error; "sent" means accepted by the API. The model stays one shared database with `tenant_id`; this design does not change tenancy.

## 2. Target flow

```
domain event -> notification dispatcher -> consent and preference check
  -> outbox row (unique key) -> queued delivery job -> channel provider
  -> status webhook -> outbox row updated
```

Channels: in-app, email, WhatsApp, SMS. One dispatcher for all 14 message types, so consent, duplicates and logging are written once. Fee reminders and later automation rules use the same path.

## 3. Data (new, additive)

| Table | Holds |
|---|---|
| `messaging_consents` | tenant, guardian, channel, number, granted and withdrawn times, who recorded it, how |
| `notification_preferences` | tenant, guardian, category, channel, on or off |
| `message_templates` | tenant, category, language, provider template name, variables, approval state |
| `outbound_messages` | tenant, recipient, category, channel, unique key, variables, state, provider id, attempts, error |
| `messaging_accounts` | tenant, provider, phone number id, business account id, credential **reference**, state |
| `webhook_events` | provider, event id (unique), received and processed times |

Existing `can_receive_attendance_alerts` values are copied into consents with source "admission form". Fee alert flags are set automatically by current code, so they are **not** treated as consent.

States: `queued → accepted → sent → delivered → read`, or `failed`, `skipped`. Only a provider webhook may set `sent`, `delivered` or `read`. A late event never moves a state backwards.

## 4. Provider contract

```php
interface MessageProvider
{
    public function isConfigured(MessagingAccount $account): bool;
    public function send(OutboundMessage $message): SendResult;
    /** @return list<StatusEvent> */
    public function parseWebhook(Request $request): array;
}
```

Implementations: `MockProvider` (tests and local, labelled "not real delivery"), then `WhatsAppCloudProvider`. No unofficial WhatsApp automation.

## 5. Security

- Secrets come from the server environment or a secret store, never a form, log or page. A madrasa stores only a reference. Per-madrasa secrets in the database, if ever needed, are a separate approved decision.
- Webhooks check the provider signature over the raw body, answer the verification challenge, and ignore repeated event ids.
- The madrasa is resolved from the phone number id, never from a value the caller chooses. Jobs set and restore `TenantContext`.
- Logs keep masked numbers and no message text.
- Test connection is owner-only and rate limited.

## 6. Sending rules

- Business-initiated messages use approved templates only. Free text is allowed only inside the provider's reply window.
- Check current Meta policy, pricing and API version before D2. The configured `v26.0` was not verified.
- Retry network errors, rate limits and server errors with backoff. Do not retry invalid numbers, missing consent or rejected templates.
- Unique key: tenant, category, subject record and recipient.
- Quiet hours and per-madrasa daily limits to control cost.

## 7. Online payments (later)

Same pattern: a `PaymentProvider` creates a payment intent; only a signed callback or a server-side status query marks it paid; the amount and currency must match the invoice; the provider transaction id is unique. A browser redirect proves nothing. JazzCash, Easypaisa and bank gateways are **not yet evaluated**; this needs their current documents and a merchant account.

## 8. Operations

A queue worker and scheduler must run in production. Monitor queue age, failure rate and webhook errors. Real delivery stays "not configured" until credentials and templates exist and one approved test message is confirmed.

## 9. Needed from the owner before D2

Meta business verification, a phone number, approved templates in English and Urdu, a billing method, and written approval to send real messages.
