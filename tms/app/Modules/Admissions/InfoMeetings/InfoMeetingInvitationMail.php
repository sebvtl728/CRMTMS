<?php

namespace App\Modules\Admissions\InfoMeetings;

use Illuminate\Mail\Mailable;

/** The e-mail of a personal info meeting link: plain text, link filled in. */
class InfoMeetingInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $mailSubject,
        public readonly string $text,
    ) {}

    public function build(): self
    {
        return $this->subject($this->mailSubject)->text('mail.plain-text', ['text' => $this->text]);
    }
}
