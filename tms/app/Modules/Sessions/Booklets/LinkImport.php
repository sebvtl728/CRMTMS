<?php

namespace App\Modules\Sessions\Booklets;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the links of the apprenticeship booklet (Admissions, spec
 * 2026-11-30 step 3) into the follow-up booklet: each one with the same id
 * and the same token hash (a link sent before the update still opens, a
 * code asked before it is still valid: the HMAC is keyed by the id), on the
 * company page of its month (created empty when missing). Idempotent: a
 * link whose id is there already is skipped. Two open links for a page and
 * a signer (two candidatures of the person in the dossier): the older is
 * taken over (or kept) closed, the newer stays open.
 */
final class LinkImport
{
    /**
     * @param  list<array{id: string, month: string, signer: string, person_id: string, email: ?string, signer_name: ?string, token_hash: string, expires_at: mixed, sent_at: mixed, closed_at: mixed, email_status: string, code_hash: ?string, code_expires_at: mixed, code_sent_at: mixed, code_tries: int, created_by: ?string, created_at: mixed, updated_at: mixed}>  $links
     * @return int links written
     */
    public static function run(string $dossierId, string $personId, array $links): int
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId) || $links === []) {
            return 0;
        }
        $known = array_flip(FollowUpLink::query()->whereIn('id', array_column($links, 'id'))->pluck('id')->all());
        $links = array_values(array_filter($links, fn (array $l) => ! isset($known[$l['id']]) && in_array($l['signer'], FollowUpLink::SIGNERS, true)));
        usort($links, fn (array $a, array $b) => [self::stamp($a['created_at'])?->getTimestamp(), $a['id']] <=> [self::stamp($b['created_at'])?->getTimestamp(), $b['id']]);
        if ($links === []) {
            return 0;
        }

        return DB::transaction(function () use ($dossierId, $personId, $links): int {
            foreach ($links as $row) {
                $page = PageImport::companyPage($dossierId, $personId, (string) $row['month']);
                $created = self::stamp($row['created_at']) ?? CarbonImmutable::now();
                $closed = self::stamp($row['closed_at']);
                if ($closed === null) {
                    $open = FollowUpLink::query()->lockForUpdate()->where('follow_up_page_id', $page->id)
                        ->where('signer', $row['signer'])->whereNull('closed_at')->first();
                    if ($open !== null && $open->created_at !== null && $open->created_at->greaterThan($created)) {
                        $closed = CarbonImmutable::now();
                    } elseif ($open !== null) {
                        $open->forceFill(['closed_at' => CarbonImmutable::now(), 'code_hash' => null])->save();
                    }
                }
                $link = new FollowUpLink;
                $link->forceFill([
                    'id' => $row['id'],
                    'follow_up_page_id' => $page->id,
                    'signer' => $row['signer'],
                    'person_id' => $row['person_id'],
                    'email' => $row['email'],
                    'signer_name' => $row['signer_name'],
                    'token_hash' => $row['token_hash'],
                    'expires_at' => self::stamp($row['expires_at']),
                    'sent_at' => self::stamp($row['sent_at']),
                    'closed_at' => $closed,
                    'email_status' => $row['email_status'],
                    'code_hash' => $closed === null ? $row['code_hash'] : null,
                    'code_expires_at' => self::stamp($row['code_expires_at']),
                    'code_sent_at' => self::stamp($row['code_sent_at']),
                    'code_tries' => $row['code_tries'],
                    'created_by' => $row['created_by'],
                    'created_at' => $created,
                    'updated_at' => self::stamp($row['updated_at']) ?? $created,
                ]);
                $link->timestamps = false;
                $link->save();
            }

            return count($links);
        });
    }

    private static function stamp(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value)->setTimezone((string) config('app.timezone'));
    }
}
