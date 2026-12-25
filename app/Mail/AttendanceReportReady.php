<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The weekly or monthly attendance of a student, for the parents. */
class AttendanceReportReady extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, int>  $counts
     */
    public function __construct(
        public string $madrasa,
        public string $heading,
        public string $period,
        public string $student,
        public ?string $class,
        public ?float $rate,
        public array $counts,
        public string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->heading}: {$this->student}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.attendance-report');
    }
}
