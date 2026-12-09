<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OtpMail extends Mailable
{
    public function __construct(public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code.' es tu código de Rolling Dance');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp', text: 'emails.otp_text', with: ['title' => 'Tu código de acceso']);
    }
}
