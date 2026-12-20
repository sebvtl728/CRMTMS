<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the monthly pages of an existing booklet (the apprenticeship
 * booklet of Admissions, spec 2026-11-30 § 6: its centre part at step 1,
 * its company part at step 3) into the follow-up booklet of a parcours:
 * pages by month, marks by skill, of one part (centre or company).
 * Idempotent. On a page already in the base (two candidatures of the person
 * in the dossier, or a page typed since), the more recently updated row
 * wins, but nothing is lost: a week, an observation or a visa only the other
 * row holds is kept, and the best signature of each signer (online, paper,
 * none) stays. Timestamps and authors are kept.
 */
final class PageImport
{
    /** The parts with monthly pages taken over. */
    public const PARTS = [FollowUpPage::CENTRE, FollowUpPage::COMPANY];

    /** Columns of a page taken over (besides the month and the timestamps). */
    public const PAGE_FIELDS = [
        'entries', 'observations', 'visa_by', 'visa_at', 'created_by', 'updated_by',
        'journal', 'journal_hash',
        'trainee_signed_at', 'trainee_signature_path', 'trainee_signer_name', 'trainee_paper', 'trainee_ip', 'trainee_agent', 'trainee_link_id',
        'tutor_signed_at', 'tutor_signature_path', 'tutor_signer_name', 'tutor_paper', 'tutor_ip', 'tutor_agent', 'tutor_link_id',
        'legal_signed_at', 'legal_signature_path', 'legal_signer_name', 'legal_paper', 'legal_ip', 'legal_agent', 'legal_link_id',
    ];

    /** The signature columns of each signer, taken as a whole. */
    private const SIGNATURE = ['signed_at', 'signature_path', 'signer_name', 'paper', 'ip', 'agent', 'link_id'];

    /**
     * @param  list<array<string, mixed>>  $pages  month ('Y-m-d', first day), PAGE_FIELDS, created_at, updated_at
     * @param  list<array{skill_key: string, level: string, updated_by: ?string, created_at: mixed, updated_at: mixed}>  $marks
     * @return array{pages: int, marks: int} rows written (created or replaced)
     */
    public static function run(string $dossierId, string $personId, string $part, array $pages, array $marks): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId) || ! in_array($part, self::PARTS, true)) {
            return ['pages' => 0, 'marks' => 0];
        }

        return DB::transaction(function () use ($dossierId, $personId, $part, $pages, $marks): array {
            $written = ['pages' => 0, 'marks' => 0];
            foreach ($pages as $row) {
                $written['pages'] += self::page($dossierId, $personId, $part, $row) ? 1 : 0;
            }
            foreach ($marks as $row) {
                $written['marks'] += self::mark($dossierId, $personId, $part, $row) ? 1 : 0;
            }

            return $written;
        });
    }

    /**
     * The company page of a month ('Y-m-d' or 'Y-m', any day), created empty
     * when missing (links and claims taken over hang on it).
     */
    public static function companyPage(string $dossierId, string $personId, string $month): FollowUpPage
    {
        $first = CarbonImmutable::parse(strlen($month) === 7 ? $month.'-01' : $month)->startOfMonth()->toDateString();

        return FollowUpPage::query()->firstOrCreate([
            'dossier_id' => $dossierId, 'person_id' => $personId, 'part' => FollowUpPage::COMPANY, 'month' => $first,
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function page(string $dossierId, string $personId, string $part, array $row): bool
    {
        $month = CarbonImmutable::parse((string) $row['month'])->startOfMonth()->toDateString();
        $incoming = self::stamp($row['updated_at'] ?? null);
        $values = array_intersect_key($row, array_flip(self::PAGE_FIELDS));

        $page = FollowUpPage::query()->lockForUpdate()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', $part)->where('month', $month)->first();
        if ($page === null) {
            $page = new FollowUpPage(['dossier_id' => $dossierId, 'person_id' => $personId, 'part' => $part, 'month' => $month]);
            $page->forceFill([...$values, 'created_at' => self::stamp($row['created_at'] ?? null) ?? now(), 'updated_at' => $incoming ?? now()]);
            $page->timestamps = false;
            $page->save();

            return true;
        }

        $newer = self::newer($incoming, $page->updated_at);
        // The frozen séances follow the signature and the visa they were read for.
        $frozen = ['kept' => $page->journal, 'offered' => is_array($values['journal'] ?? null) ? $values['journal'] : null];
        $signed = $frozen['kept']['signed'] ?? null;
        // Each signature: online beats paper beats none, whatever the dates; the newer row on a tie.
        foreach (FollowUpLink::SIGNERS as $signer) {
            $kept = self::rank($page->{$signer.'_signed_at'}, (bool) $page->{$signer.'_paper'});
            $offered = self::rank($values[$signer.'_signed_at'] ?? null, (bool) ($values[$signer.'_paper'] ?? false));
            if ($offered > $kept || ($offered === $kept && $newer)) {
                $page->forceFill(array_intersect_key($values, array_flip(array_map(fn (string $c) => $signer.'_'.$c, self::SIGNATURE))));
                if ($signer === FollowUpLink::TRAINEE) {
                    $signed = $frozen['offered']['signed'] ?? null;
                }
            }
        }

        // The newer row's text and visa win; what only the other row holds (a week, a visa) is kept.
        $base = ['entries' => $page->entries, 'observations' => $page->observations, 'visa_by' => $page->visa_by, 'visa_at' => $page->visa_at, 'updated_by' => $page->updated_by];
        $other = ['entries' => $values['entries'] ?? null, 'observations' => $values['observations'] ?? null, 'visa_by' => $values['visa_by'] ?? null, 'visa_at' => $values['visa_at'] ?? null, 'updated_by' => $values['updated_by'] ?? null];
        [$winner, $loser] = $newer ? [$other, $base] : [$base, $other];
        $merged = [
            'entries' => self::weeks($winner['entries'], $loser['entries']),
            'observations' => self::weeks($winner['observations'], $loser['observations']),
            ...($winner['visa_at'] === null ? ['visa_by' => $loser['visa_by'], 'visa_at' => $loser['visa_at']] : ['visa_by' => $winner['visa_by'], 'visa_at' => $winner['visa_at']]),
            'updated_by' => $winner['updated_by'],
        ];
        $visa = $frozen[($winner['visa_at'] === null ? ! $newer : $newer) ? 'offered' : 'kept']['visa'] ?? null;
        if ($frozen['kept'] !== null || $frozen['offered'] !== null) {
            MonthJournal::put($page, $signed, $merged['visa_at'] === null ? null : $visa);
        }
        $page->forceFill($newer ? [...$merged, 'updated_at' => $incoming] : $merged);
        if (! $page->isDirty()) {
            return false;
        }
        $page->timestamps = false;
        $page->save();

        return true;
    }

    /**
     * The winner's weeks, a week it leaves empty taken from the loser.
     *
     * @return array<string, mixed>|null
     */
    private static function weeks(mixed $winner, mixed $loser): ?array
    {
        $winner = is_array($winner) ? $winner : [];
        foreach (is_array($loser) ? $loser : [] as $week => $text) {
            if (($winner[$week] ?? null) === null && $text !== null) {
                $winner[$week] = $text;
            }
        }

        return $winner === [] ? null : $winner;
    }

    /**
     * @param  array{skill_key: string, level: string, updated_by: ?string, created_at: mixed, updated_at: mixed}  $row
     */
    private static function mark(string $dossierId, string $personId, string $side, array $row): bool
    {
        $incoming = self::stamp($row['updated_at']);
        $mark = FollowUpEvaluation::query()->lockForUpdate()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('skill_key', $row['skill_key'])->where('side', $side)->whereNull('placement_period_id')->first();
        if ($mark === null) {
            $mark = new FollowUpEvaluation(['dossier_id' => $dossierId, 'person_id' => $personId, 'skill_key' => $row['skill_key'], 'side' => $side]);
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
