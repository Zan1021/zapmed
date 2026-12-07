<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** Daily list of new questions the website could not answer. */
class AiUnansweredDigest extends Mailable
{
    use SerializesModels;

    /** @param Collection<int,\App\Models\AiUnansweredQuestion> $questions */
    public function __construct(public Collection $questions, public int $totalOpen) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->questions->count().' new question(s) the website could not answer');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.assistant-digest');
    }
}
