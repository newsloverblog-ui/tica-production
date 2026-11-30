<?php

namespace App\Mail;

use App\Support\EmailLayout;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CustomerEmailVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $mailSubject, public string $mailBody, public ?string $emailAddress = null)
    {
    }

    public function build()
    {
        return $this->subject($this->mailSubject)->html(EmailLayout::render(
            $this->mailSubject,
            $this->mailBody,
            'verify_email',
            ['recipient_email' => $this->emailAddress],
        ));
    }
}
