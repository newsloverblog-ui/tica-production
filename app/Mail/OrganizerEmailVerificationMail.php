<?php

namespace App\Mail;

use App\Support\EmailLayout;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OrganizerEmailVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $mailSubject, public string $mailBody)
    {
    }

    public function build()
    {
        return $this->subject($this->mailSubject)->html(EmailLayout::render($this->mailSubject, $this->mailBody));
    }
}
