<?php

namespace App\Modules\Sessions\Booklets\Journal;

use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Opening\OpeningParties;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Planning\IndividualPlanning;
use Carbon\CarbonImmutable;

/**
 * The séances of a month in the booklet of a trainee: the one reading of
 * the screen, the trainee's page, the PDFs and the group visa (spec
 * 2026-12-20 « depuis la séance » § 6 and 7). Read from the séances, the
 * attendance and the texts of the moment until the trainee signs or the
 * trainer visas: the complete rows are then copied on the page
 * (follow_up_pages.journal = {signed, visa}), read from there ever since.
 *
 * A row is complete (« ok ») once the attendance is entered and, when he
 * was there, the work written; « work »: the work misses; « attendance »:
 * the attendance misses (shown to the trainer only). A page signed or
 * visaed before the séances were in the booklet (no copy) stays without rows.
 *
 * @phpstan-type Row array{seance_id: string, date: string, start: string, end: string, module: string, status: ?string, work: ?string, observation: ?string, state: string}
 * « last »: the last séance planned; « ahead »: one has not begun yet.
 * @phpstan-type Month array{rows: list<Row>, added: list<Row>, outside: list<Row>, pending: int, legacy: bool, signed: bool, last: ?string, ahead: bool, fingerprint: string}
 */
final class MonthJournal
{
    public const OK = 'ok';

    public const WORK = 'work';

    public const ATTENDANCE = 'attendance';

    /**
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @param  string|null  $from  first day 'Y-m-d' read, $to the last one
     * @return array<string, array<string, Month>> by 'dossier|person' then 'Y-m'
     */
    public static function forMany(array $pairs, ?string $from = null, ?string $to = null): array
    {
        if ($pairs === []) {
            return [];
        }
        $enrolments = BookletProfile::centreEnrolmentsMany($pairs);
        $all = collect(array_merge(...array_values($enrolments) ?: [[]]));
        $planned = IndividualPlanning::seancesOf($all, $from, $to);
        $seances = collect(array_merge(...array_values($planned) ?: [[]]))->map(fn ($p) => $p->seance)->unique('id');
        $ids = $seances->pluck('id')->all();

        $statuses = [];
        foreach (Attendance::query()->whereIn('seance_id', $ids)->whereIn('enrolment_id', $all->pluck('id')->all())->get(['seance_id', 'enrolment_id', 'status']) as $a) {
            $statuses[$a->seance_id.'|'.$a->enrolment_id] = SeanceJournals::status($a->status);
        }
        $works = SeanceJournal::query()->whereIn('seance_id', $ids)->pluck('work', 'seance_id');
        $observations = [];
        foreach (SeanceObservation::query()->whereIn('seance_id', $ids)->whereIn('person_id', array_column($pairs, 'person_id'))->get() as $o) {
            $observations[$o->seance_id.'|'.BookletProfile::key($o->dossier_id, $o->person_id)] = $o->text;
        }
        $modules = SessionModule::withTrashed()->whereIn('id', $seances->pluck('session_module_id')->unique()->all())->pluck('title', 'id');
        $pages = [];
        foreach (FollowUpPage::query()->whereIn('dossier_id', array_unique(array_column($pairs, 'dossier_id')))
            ->whereIn('person_id', array_unique(array_column($pairs, 'person_id')))->where('part', FollowUpPage::CENTRE)
            ->when($from !== null, fn ($q) => $q->where('month', '>=', substr((string) $from, 0, 7).'-01'))
            ->when($to !== null, fn ($q) => $q->where('month', '<=', $to))->get() as $page) {
            $pages[BookletProfile::key($page->dossier_id, $page->person_id)][$page->month->format('Y-m')] = $page;
        }

        $today = CentrePages::today()->toDateString();
        $now = CarbonImmutable::now('Europe/Paris')->format('Y-m-d H:i');
        $out = [];
        foreach ($pairs as $pair) {
            $key = BookletProfile::key($pair['dossier_id'], $pair['person_id']);
            $rows = $future = $last = $ahead = [];
            foreach ($enrolments[$key] ?? [] as $enrolment) {
                foreach ($planned[$enrolment->id] ?? [] as $p) {
                    $date = $p->seance->date->toDateString();
                    $month = substr($date, 0, 7);
                    $rows[$month] ??= [];
                    $last[$month] = max($last[$month] ?? $date, $date);
                    $ahead[$month] = ($ahead[$month] ?? false) || $date.' '.$p->start > $now;
                    if ($date > $today) {
                        $future[$month] = ($future[$month] ?? 0) + 1;

                        continue;
                    }
                    $status = $statuses[$p->seance->id.'|'.$enrolment->id] ?? null;
                    $work = in_array($status, [Attendance::PRESENT, Attendance::PARTIAL], true) ? ($works[$p->seance->id] ?? null) : null;
                    $rows[$month][] = [
                        'seance_id' => $p->seance->id, 'date' => $date, 'start' => $p->start, 'end' => $p->end,
                        'module' => (string) ($modules[$p->seance->session_module_id] ?? ''), 'status' => $status,
                        'work' => $work, 'observation' => $observations[$p->seance->id.'|'.$key] ?? null,
                        'state' => match (true) {
                            $status === null => self::ATTENDANCE,
                            $status !== 'absent' && $work === null => self::WORK,
                            default => self::OK,
                        },
                    ];
                }
            }
            $out[$key] = [];
            foreach (array_unique([...array_keys($rows), ...array_keys($pages[$key] ?? [])]) as $month) {
                $live = $rows[$month] ?? [];
                usort($live, fn (array $a, array $b) => [$a['date'], $a['start'], $a['seance_id']] <=> [$b['date'], $b['start'], $b['seance_id']]);
                $out[$key][$month] = self::month($pages[$key][$month] ?? null, $live, $future[$month] ?? 0, $last[$month] ?? null, $ahead[$month] ?? false);
            }
        }

        return $out;
    }

    /**
     * @return Month
     */
    public static function one(string $dossierId, string $personId, string $month): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m', $month) ?: throw new \InvalidArgumentException('Mois invalide.');

        return self::forMany([['dossier_id' => $dossierId, 'person_id' => $personId]], $first->toDateString(), $first->endOfMonth()->toDateString())[BookletProfile::key($dossierId, $personId)][$month]
            ?? self::month(null, [], 0, null, false);
    }

    /**
     * @param  list<Row>  $live
     * @return Month
     */
    private static function month(?FollowUpPage $page, array $live, int $future, ?string $last, bool $ahead): array
    {
        $isSigned = $page !== null && ($page->trainee_signed_at !== null || $page->trainee_paper);
        $isVisaed = $page?->visa_at !== null;
        $signed = $page->journal['signed'] ?? null;
        $visa = $page->journal['visa'] ?? null;
        // Signed or visaed before the séances were in the booklet: nothing is added to what was read then.
        $legacy = ($isSigned || $isVisaed) && $signed === null && $visa === null;
        $left = fn (array ...$frozen): array => array_values(array_filter($live, fn (array $r) => ! in_array($r['seance_id'], array_column(array_merge(...$frozen), 'seance_id'), true)));

        $added = $outside = [];
        if ($legacy) {
            $rows = [];
        } elseif ($isSigned) {
            $rows = $signed ?? [];
            $added = $isVisaed ? ($visa ?? []) : $left($rows);
            $outside = $isVisaed ? $left($rows, $added) : [];
        } elseif ($isVisaed) {
            $rows = $visa ?? [];
            $outside = $left($rows);
        } else {
            $rows = $live;
        }
        $shown = self::shown($rows);

        return [
            'rows' => $rows, 'added' => $added, 'outside' => $outside,
            'pending' => $legacy ? 0 : count(array_filter([...$rows, ...$added, ...$outside], fn (array $r) => $r['state'] !== self::OK)) + $future,
            'legacy' => $legacy, 'signed' => $isSigned, 'last' => $last, 'ahead' => $ahead,
            'fingerprint' => OpeningParties::hash([['rows' => $shown, 'observations' => array_filter($page->observations ?? [])]]),
        ];
    }

    /**
     * The rows the trainee reads: never one whose attendance is not entered.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    public static function shown(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $r) => $r['state'] !== self::ATTENDANCE));
    }

    /**
     * The rows printed: the complete ones.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    public static function complete(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $r) => $r['state'] === self::OK));
    }

    /**
     * What the PDFs print: never an incomplete séance nor one out of the visa.
     *
     * @param  Month|null  $month
     * @return array{rows: list<Row>, added: list<Row>}
     */
    public static function printed(?array $month): array
    {
        return ['rows' => self::complete($month['rows'] ?? []), 'added' => self::complete($month['added'] ?? [])];
    }

    /**
     * Copies what the trainee signs on the locked page, in the same save as
     * his signature (call it before).
     *
     * @param  Month  $month
     */
    public static function freezeSigned(FollowUpPage $page, array $month): void
    {
        if (! $month['legacy']) {
            // What the visa had copied is signed now: nothing is left to the visa alone.
            self::put($page, self::complete($month['rows']), $page->visa_at === null ? null : []);
        }
    }

    /**
     * Copies what the visa adds to the signed part (all of it when he has not signed).
     *
     * @param  Month  $month
     */
    public static function freezeVisa(FollowUpPage $page, array $month): void
    {
        if (! $month['legacy']) {
            self::put($page, $page->journal['signed'] ?? null, self::complete($month['signed'] ? $month['added'] : $month['rows']));
        }
    }

    /** RGPD: the person's copy keeps its dates only; the work of the group stays on the séance. */
    public static function anonymise(FollowUpPage $page): void
    {
        $clean = fn (?array $rows): ?array => $rows === null ? null : array_map(fn (array $r) => [...$r, 'status' => null, 'work' => null, 'observation' => null], $rows);
        self::put($page, $clean($page->journal['signed'] ?? null), $clean($page->journal['visa'] ?? null));
    }

    /** The visa withdrawn: what the trainee has not signed is read live again. */
    public static function thaw(FollowUpPage $page): void
    {
        self::put($page, $page->journal['signed'] ?? null, null);
    }

    /** The trainee signed this séance (or his month before the séances were in the booklet). */
    public static function covers(FollowUpPage $page, string $seanceId): bool
    {
        if ($page->trainee_signed_at === null && ! $page->trainee_paper) {
            return false;
        }
        $signed = $page->journal['signed'] ?? null;

        return $signed === null || in_array($seanceId, array_column($signed, 'seance_id'), true);
    }

    /**
     * Writes the two copies; a séance signed is never repeated in the visa's.
     *
     * @param  list<Row>|null  $signed
     * @param  list<Row>|null  $visa
     */
    public static function put(FollowUpPage $page, ?array $signed, ?array $visa): void
    {
        $visa = $visa === null ? null : array_values(array_filter($visa, fn (array $r) => ! in_array($r['seance_id'], array_column($signed ?? [], 'seance_id'), true)));
        $journal = $signed === null && $visa === null ? null : ['signed' => $signed, 'visa' => $visa];
        $page->forceFill(['journal' => $journal, 'journal_hash' => $journal === null ? null : OpeningParties::hash([$journal])]);
    }
}
