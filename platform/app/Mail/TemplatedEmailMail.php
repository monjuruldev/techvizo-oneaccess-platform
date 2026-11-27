<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TemplatedEmailMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $renderedSubject,
        public readonly string $renderedHeading,
        public readonly string $renderedBody,
        public readonly string $ctaLabel = '',
        public readonly string $ctaUrl = '',
        public readonly string $footerNote = '',
        public readonly string $brandName = 'Techvizo/RMB OneAccess',
        public readonly string $brandColor = '#09090b',
        public readonly string $globalFooter = '',
        public readonly ?string $replyToAddress = null,
        public readonly ?string $replyToName = null,
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = [];
        if ($this->replyToAddress && filter_var($this->replyToAddress, FILTER_VALIDATE_EMAIL)) {
            $replyTo[] = new Address($this->replyToAddress, $this->replyToName ?: $this->brandName);
        }

        return new Envelope(
            subject: $this->renderedSubject,
            replyTo: $replyTo,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.templated',
        );
    }
}
