<?php

namespace App\Modules\Core\Guide;

use Illuminate\Mail\Mailable;

/** The e-mail carrying the link to the guide, as plain text only. */
class UserGuideMail extends Mailable
{
    public function __construct(private readonly string $mailSubject, private readonly string $text) {}

    public function build(): self
    {
        return $this->subject($this->mailSubject)->text('mail.plain-text', ['text' => $this->text]);
    }
}
