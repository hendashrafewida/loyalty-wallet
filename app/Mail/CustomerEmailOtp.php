<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerEmailOtp extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'رمز الدخول إلى WalaaPass',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.customer-email-otp',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
