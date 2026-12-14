<?php

namespace App\Modules\Admissions\InfoMeetings;

use Illuminate\Mail\Mailable;

/** The reminder e-mail to an absent candidate: plain text. */
class InfoMeetingReminderMail extends Mailable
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
