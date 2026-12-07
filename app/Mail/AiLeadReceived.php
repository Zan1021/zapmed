<?php

namespace App\Mail;

use App\Models\AiLead;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent to the admin notify list when a visitor leaves contact details. */
class AiLeadReceived extends Mailable
{
    use SerializesModels;

    public function __construct(public AiLead $lead) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New website enquiry: '.$this->lead->source_label);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.assistant-lead');
    }
}
