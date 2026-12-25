<?php // app/Mail/OverdueNoticeMail.php

namespace App\Mail;

use App\Models\Circulation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class OverdueNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Circulation $circulation
    ) {}

    public function envelope(): Envelope
    {
        $title = $this->circulation->accession?->catalog?->title
            ? Str::title($this->circulation->accession->catalog->title)
            : 'Library Item';

        return new Envelope(
            subject: 'Overdue Notice: ' . $title,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.overdue-notice',
        );
    }
}
