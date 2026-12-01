<?php

namespace App\Modules\Core\Todo;

use Illuminate\Mail\Mailable;

/** The morning digest of « À traiter », plain text only. */
class TodoDigestMail extends Mailable
{
    public function __construct(public readonly string $mailSubject, public readonly string $text) {}

    public function build(): self
    {
        return $this->subject($this->mailSubject)->text('mail.plain-text', ['text' => $this->text]);
    }
}
