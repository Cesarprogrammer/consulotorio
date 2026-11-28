<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo al paciente con la receta o el recibo en PDF adjunto. */
class DocumentMail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public ?string $patientName,
        public string $documentLabel,
        public ?string $note,
        public Setting $settings,
        private string $pdf,
        private string $fileName,
        private ?string $replyAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
            from: new Address(config('mail.from.address'), $this->settings->clinic_name),
            replyTo: $this->replyAddress ? [new Address($this->replyAddress, $this->settings->clinic_name)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.document');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->fileName)->withMime('application/pdf')];
    }
}
