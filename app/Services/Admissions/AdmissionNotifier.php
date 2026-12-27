<?php

namespace App\Services\Admissions;

use App\Enums\AdmissionStatus;
use App\Jobs\DeliverAdmissionMessage;
use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionInterview;
use App\Models\AdmissionMessage;
use App\Models\Tenant;
use App\Support\Admissions\MessageTexts;
use App\Support\Homepage\PublicTenant;
use App\Support\WhatsApp;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Tells a family about its application, on the channels the madrasa turned on.
 * Every message is written down first and sent by the queue, so a slow provider
 * never holds up the office.
 */
class AdmissionNotifier
{
    public function __construct(private readonly AdmissionOptions $options, private readonly TenantContext $context) {}

    /** @param  array{date?: string|null, time?: string|null, place?: string|null, amount?: string|null}  $facts */
    public function send(AdmissionApplication $application, string $event, array $facts = []): void
    {
        $settings = $this->options->all()['messages'];
        if (! ($settings['events'][$event]['enabled'] ?? true)) {
            return;
        }
        foreach (array_intersect(AdmissionMessage::CHANNELS, (array) $settings['channels']) as $channel) {
            $to = $this->recipient($application, $channel);
            $message = AdmissionMessage::create([
                'admission_application_id' => $application->id,
                'event' => $event,
                'channel' => $channel,
                'recipient' => $to,
                'subject' => $channel === 'email' ? $this->subject($application) : null,
                'body' => $this->text($application, $event, $facts),
                'status' => $to === null ? 'skipped' : 'queued',
                'error' => $to === null ? 'no_address' : null,
            ]);
            if ($to !== null) {
                DeliverAdmissionMessage::dispatch((int) $message->tenant_id, $message->id)->afterCommit();
            }
        }
    }

    /**
     * The words of a message, in the language the family used on the form. Also
     * used for "Send on WhatsApp", where a person presses send.
     *
     * @param  array{date?: string|null, time?: string|null, place?: string|null, amount?: string|null}  $facts
     */
    public function text(AdmissionApplication $application, string $event, array $facts = []): string
    {
        $locale = $this->locale($application);
        $own = $this->options->get("messages.events.{$event}.text");
        $kind = match ($event) {
            'assessment_scheduled' => 'assessment', 'interview_scheduled' => 'interview', default => null
        };
        $day = isset($facts['date']) ? Carbon::parse($facts['date']) : null;
        $day?->locale($locale);

        return MessageTexts::fill(AdmissionOptions::text(is_array($own) ? $own : null, $locale) ?: MessageTexts::defaults($event)[$locale], [
            'madrasa' => $this->madrasa()->name,
            'student' => $application->student_name,
            'father' => $application->father_name,
            'number' => $application->admission_number,
            'message' => $kind === null ? $application->family_message : AdmissionOptions::text($this->options->get("{$kind}.instructions"), $locale),
            'date' => $day?->translatedFormat('l j F Y'),
            'time' => $facts['time'] ?? null,
            'place' => $facts['place'] ?? null,
            'amount' => $facts['amount'] ?? null,
            'link' => $this->link(),
        ]);
    }

    /**
     * The message that fits where the application stands, for someone in the
     * office to send from their own WhatsApp. Nothing is recorded as sent.
     *
     * @return array{to: string, text: string}|null
     */
    public function byHand(AdmissionApplication $application): ?array
    {
        $to = $this->recipient($application, 'whatsapp');
        $planned = fn (string $kind) => $application->{$kind}()->where('status', 'scheduled')->orderBy('scheduled_on')->first();
        $facts = fn (AdmissionAssessment|AdmissionInterview|null $meeting): array => $meeting === null ? []
            : ['date' => $meeting->scheduled_on->toDateString(), 'time' => $meeting->scheduled_time, 'place' => $meeting->place];
        [$event, $known] = match ($application->stage()) {
            AdmissionStatus::Pending => ['submitted', []],
            AdmissionStatus::DocumentsIncomplete, AdmissionStatus::CorrectionRequested => ['correction_requested', []],
            AdmissionStatus::AssessmentScheduled => ['assessment_scheduled', $facts($planned('assessments'))],
            AdmissionStatus::InterviewScheduled => ['interview_scheduled', $facts($planned('interviews'))],
            AdmissionStatus::Approved => ['approved', []],
            AdmissionStatus::Rejected => ['rejected', []],
            AdmissionStatus::Enrolled => [$application->confirmed_at === null ? null : 'confirmed', []],
            default => [null, []],
        };
        $number = WhatsApp::number($to);

        return $event === null || $number === null ? null : ['to' => $number, 'text' => $this->text($application, $event, $known)];
    }

    /** Where the family looks the application up, if the website can be visited. */
    public function link(): ?string
    {
        $madrasa = $this->madrasa();
        if (! PublicTenant::isOpen($madrasa)) {
            return null;
        }

        return MadrasaHost::url($madrasa, 'madrasa/apply/status')
            ?? (PublicTenant::isConfigured($madrasa) ? null : PublicTenant::link($madrasa, 'apply/status'))
            ?? route('madrasa.apply.status');
    }

    private function subject(AdmissionApplication $application): string
    {
        return __(':madrasa: admission application :number', [
            'madrasa' => $this->madrasa()->name, 'number' => $application->admission_number,
        ], $this->locale($application));
    }

    private function recipient(AdmissionApplication $application, string $channel): ?string
    {
        // The guardian first, then the father.
        $places = match ($channel) {
            'email' => ['guardian_email', 'father_email'],
            'whatsapp' => ['guardian_whatsapp', 'guardian_mobile', 'father_mobile'],
            default => ['guardian_mobile', 'father_mobile'],
        };
        foreach ($places as $place) {
            if (filled($application->getAttribute($place))) {
                return (string) $application->getAttribute($place);
            }
        }

        return null;
    }

    private function locale(AdmissionApplication $application): string
    {
        $locale = $application->locale ?? $this->madrasa()->default_locale ?? 'ur';

        return in_array($locale, ['en', 'ur', 'ar'], true) ? $locale : 'ur';
    }

    private function madrasa(): Tenant
    {
        return $this->context->current() ?? abort(403);
    }
}
