<?php

namespace App\Modules\Sessions\Booklets;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the centre part of an existing booklet (the apprenticeship
 * booklet of Admissions, spec 2026-11-30 § 6) into the follow-up booklet of
 * a parcours: pages by month, centre marks by skill. Idempotent: a row
 * already in the base is replaced only by a more recently updated one, and a
 * signature is never lost (the other row's signature is kept when the
 * winner has none). Timestamps and authors are kept.
 */
final class CentreImport
{
    /** Columns of a page taken over (besides the month and the timestamps). */
    public const PAGE_FIELDS = [
        'entries', 'observations', 'visa_by', 'visa_at', 'created_by', 'updated_by',
        'trainee_signed_at', 'trainee_signature_path', 'trainee_signer_name', 'trainee_paper', 'trainee_ip', 'trainee_agent', 'trainee_link_id',
    ];

    private const TRAINEE = ['trainee_signed_at', 'trainee_signature_path', 'trainee_signer_name', 'trainee_paper', 'trainee_ip', 'trainee_agent', 'trainee_link_id'];

    /**
     * @param  list<array<string, mixed>>  $pages  month ('Y-m-d', first day), PAGE_FIELDS, created_at, updated_at
     * @param  list<array{skill_key: string, level: string, updated_by: ?string, created_at: mixed, updated_at: mixed}>  $marks
     * @return array{pages: int, marks: int} rows written (created or replaced)
     */
    public static function run(string $dossierId, string $personId, array $pages, array $marks): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return ['pages' => 0, 'marks' => 0];
        }

        return DB::transaction(function () use ($dossierId, $personId, $pages, $marks): array {
            $written = ['pages' => 0, 'marks' => 0];
            foreach ($pages as $row) {
                $written['pages'] += self::page($dossierId, $personId, $row) ? 1 : 0;
            }
            foreach ($marks as $row) {
                $written['marks'] += self::mark($dossierId, $personId, $row) ? 1 : 0;
            }

            return $written;
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function page(string $dossierId, string $personId, array $row): bool
    {
        $month = CarbonImmutable::parse((string) $row['month'])->startOfMonth()->toDateString();
        $incoming = self::stamp($row['updated_at'] ?? null);
        $values = array_intersect_key($row, array_flip(self::PAGE_FIELDS));

        $page = FollowUpPage::query()->lockForUpdate()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', FollowUpPage::CENTRE)->where('month', $month)->first();
        if ($page === null) {
            $page = new FollowUpPage(['dossier_id' => $dossierId, 'person_id' => $personId, 'part' => FollowUpPage::CENTRE, 'month' => $month]);
            $page->forceFill([...$values, 'created_at' => self::stamp($row['created_at'] ?? null) ?? now(), 'updated_at' => $incoming ?? now()]);
            $page->timestamps = false;
            $page->save();

            return true;
        }

        $newer = self::newer($incoming, $page->updated_at);
        // The trainee's signature: online beats paper beats none, whatever the dates; the newer row on a tie.
        $kept = self::rank($page->trainee_signed_at, $page->trainee_paper);
        $offered = self::rank($values['trainee_signed_at'] ?? null, (bool) ($values['trainee_paper'] ?? false));
        $takeSignature = $offered > $kept || ($offered === $kept && $newer);
        $trainee = array_intersect_key($values, array_flip(self::TRAINEE));

        if ($newer) {
            $fill = array_diff_key($values, array_flip([...self::TRAINEE, 'created_by']));
            $page->forceFill([...$fill, ...($takeSignature ? $trainee : []), 'updated_at' => $incoming]);
        } elseif ($takeSignature) {
            $page->forceFill($trainee);
        } else {
            return false;
        }
        $page->timestamps = false;
        $page->save();

        return true;
    }

    /**
     * @param  array{skill_key: string, level: string, updated_by: ?string, created_at: mixed, updated_at: mixed}  $row
     */
    private static function mark(string $dossierId, string $personId, array $row): bool
    {
        $incoming = self::stamp($row['updated_at']);
        $mark = FollowUpEvaluation::query()->lockForUpdate()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('skill_key', $row['skill_key'])->where('side', FollowUpPage::CENTRE)->whereNull('placement_period_id')->first();
        if ($mark === null) {
            $mark = new FollowUpEvaluation(['dossier_id' => $dossierId, 'person_id' => $personId, 'skill_key' => $row['skill_key'], 'side' => FollowUpPage::CENTRE]);
            $mark->forceFill(['level' => $row['level'], 'updated_by' => $row['updated_by'], 'created_at' => self::stamp($row['created_at']) ?? now(), 'updated_at' => $incoming ?? now()]);
        } elseif (self::newer($incoming, $mark->updated_at)) {
            $mark->forceFill(['level' => $row['level'], 'updated_by' => $row['updated_by'], 'updated_at' => $incoming]);
        } else {
            return false;
        }
        $mark->timestamps = false;
        $mark->save();

        return true;
    }

    private static function rank(mixed $signedAt, bool $paper): int
    {
        return $signedAt !== null ? 2 : ($paper ? 1 : 0);
    }

    /** Compared to the second: the booklet tables store none finer. */
    private static function newer(?CarbonImmutable $incoming, mixed $current): bool
    {
        return $incoming !== null && ($current === null || $incoming->getTimestamp() > CarbonImmutable::parse($current)->getTimestamp());
    }

    private static function stamp(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value)->setTimezone((string) config('app.timezone'));
    }
}
