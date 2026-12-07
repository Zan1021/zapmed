<?php

namespace App\Mail;

use App\Models\AiLead;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The admin's written answer, sent to a visitor who left their email. Only sent when admin clicks the button. */
class AiAnswerToVisitor extends Mailable
{
    use SerializesModels;

    public function __construct(public AiLead $lead, public string $answer, public ?string $link = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your question to Zapmed');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.assistant-answer');
    }
}
