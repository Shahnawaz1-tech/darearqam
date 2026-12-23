<?php

namespace App\Mail;

use App\Services\PasswordSetupLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a new account holder how to choose a password. Never contains one. */
class PortalLoginReady extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $email,
        public string $madrasa,
        public string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your login for :madrasa', ['madrasa' => $this->madrasa]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.portal-login-ready', with: ['days' => PasswordSetupLink::DAYS]);
    }
}
