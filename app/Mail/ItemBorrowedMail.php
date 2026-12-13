<?php // app/Mail/ItemBorrowedMail.php

namespace App\Mail;

use App\Models\Circulation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ItemBorrowedMail extends Mailable
{
    use Queueable, SerializesModels;

    public Circulation $circulation;

    public function __construct(Circulation $circulation)
    {
        $this->circulation = $circulation->loadMissing([
            'patron.patronType',
            'accession.catalog',
            'user',
        ]);
    }

    public function envelope(): Envelope
    {
        $accessionNo = strtoupper((string) ($this->circulation->accession?->accession_number ?? ''));

        return new Envelope(
            subject: $accessionNo !== ''
                ? "Library Item Borrowed ({$accessionNo})"
                : 'Library Item Borrowed Successfully',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.circulations.borrowed',
        );
    }
}