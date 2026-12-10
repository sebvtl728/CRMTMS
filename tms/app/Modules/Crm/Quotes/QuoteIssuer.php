<?php

namespace App\Modules\Crm\Quotes;

use App\Modules\Core\Users\User;

/**
 * Who issues a quote: the user who created it (name and e-mail, printed on
 * the PDF and shown on the quote). Null when the creator is unknown (import,
 * deleted account). A sent quote keeps the issuer of its archived PDF.
 */
final class QuoteIssuer
{
    /**
     * @return array{name: string, email: string}|null
     */
    public static function of(Quote $quote): ?array
    {
        $user = $quote->created_by === null ? null : User::query()->find($quote->created_by);

        return $user === null ? null : ['name' => $user->name, 'email' => $user->email];
    }
}
