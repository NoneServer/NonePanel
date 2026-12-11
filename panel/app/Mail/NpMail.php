<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** MailTemplates::render() çıktısını gönderir (HTML + düz metin) */
class NpMail extends Mailable
{
    public function __construct(public array $rendered) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->rendered['subject']);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->rendered['html'], text: 'mail.np-text', with: ['text' => $this->rendered['text']]);
    }
}
