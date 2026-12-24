<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** News about an admission application, in the words the madrasa chose. */
class AdmissionUpdate extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $madrasa, public string $heading, public string $text) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.admission-update');
    }
}
