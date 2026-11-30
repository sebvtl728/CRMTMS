<?php

namespace App\Modules\Admissions\Booklet;

use Illuminate\Mail\Mailable;

/**
 * The e-mails of the booklet follow-up (plain text). Their templates (same
 * keys) are registered by the follow-up booklet (Sessions FollowUpMail),
 * which sends the company links since the switch.
 */
class BookletMail extends Mailable
{
    public const APPRENTICE = 'booklet_apprentice';

    public const TUTOR = 'booklet_tutor';

    public const CODE = 'booklet_code';

    public function __construct(public readonly string $mailSubject, public readonly string $text) {}

    public function build(): self
    {
        return $this->subject($this->mailSubject)->text('mail.plain-text', ['text' => $this->text]);
    }
}
