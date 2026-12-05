<?php

namespace App\Mail;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LeadSubmitted extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Lead $lead) {}

    /**
     * The team inbox that receives enquiries.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "New enquiry from {$this->lead->name}",
            replyTo: [$this->lead->email],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function content(): array
    {
        return [
            'markdown' => 'mail.lead-submitted',
            'with' => [
                'lead' => $this->lead,
                'needLabel' => Lead::needs()[$this->lead->need] ?? null,
            ],
        ];
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
