<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdmissionPortalCredentials extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $email,
        public string $password,
        public string $role,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Dar-e-Arqam portal login credentials');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.admission-portal-credentials',
        );
    }
}
