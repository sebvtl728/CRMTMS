<?php

namespace App\Modules\Connectors\Wazo;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The PEM certificate(s) that sign the Wazo server's own one: public certificates only, never a private key. */
final class WazoCaCertificate implements ValidationRule
{
    private const BLOCK = '/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $pem = is_string($value) ? $value : '';
        $rest = preg_replace(self::BLOCK, '', $pem, -1, $count);
        preg_match_all(self::BLOCK, $pem, $blocks);
        $valid = $count > 0 && trim((string) $rest) === ''
            && array_filter($blocks[0], fn (string $block): bool => @openssl_x509_read($block) === false) === [];
        if (! $valid) {
            $fail('Collez seulement le certificat public, de « -----BEGIN CERTIFICATE----- » à « -----END CERTIFICATE----- ».');
        }
    }
}
