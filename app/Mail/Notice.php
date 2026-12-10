<?php

namespace App\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** Email genérico con la plantilla de la escuela: título, párrafos y un botón. */
class Notice extends Mailable
{
    /** @param array<string, string> $files nombre => contenido */
    public function __construct(
        public string $heading,
        public array $lines,
        public ?string $url = null,
        public ?string $cta = null,
        public array $files = [],
        public string $kind = 'notice',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading.' · Rolling School');
    }

    public function headers(): Headers
    {
        return new Headers(text: ['X-RS-Kind' => $this->kind]);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notice', with: ['title' => $this->heading]);
    }

    public function attachments(): array
    {
        $out = [];
        foreach ($this->files as $name => $data) {
            $out[] = Attachment::fromData(fn () => $data, $name)->withMime('application/pdf');
        }

        return $out;
    }
}
