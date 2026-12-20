<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Planning\IndividualPlanning;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The « centre » pages of the follow-up booklet: one per month of Paris in
 * which the trainee has séances (all his live enrolments of the dossier whose
 * training has the booklet switch, his own hours) or once a page was saved,
 * up to the current month; the trainer's observations and his visa. The
 * séances of each month are read by MonthJournal, copied here at the
 * signature and at the visa.
 */
final class CentrePages
{
    public const WEEKS = ['w1' => 'Semaine 1', 'w2' => 'Semaine 2', 'w3' => 'Semaine 3', 'w45' => 'Semaine 4-5'];

    public const MAX_ENTRY = 2000;

    public const VISA_FIRST = 'Retirez d\'abord le visa.';

    public const TRAINEE_SIGNED = 'L\'apprenant a déjà signé cette page.';

    public const JOURNAL_CHANGED = 'Le formateur vient de modifier ce mois. Relisez la page, puis signez.';

    /** How the trainee signed a page: on the trainer's screen (no link), by his link, on paper. */
    public const ON_SITE = 'on_site';

    public const ONLINE = 'online';

    public const PAPER = 'paper';

    private const MONTHS = [1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    public static function label(CarbonImmutable $month): string
    {
        return self::MONTHS[(int) $month->format('n')].' '.$month->format('Y');
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Europe/Paris')->startOfDay();
    }

    /** A centre page or a centre mark is saved for the parcours (shown read only even without profile). */
    public static function hasSaved(string $dossierId, string $personId): bool
    {
        return FollowUpPage::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->where('part', FollowUpPage::CENTRE)->exists()
            || FollowUpEvaluation::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->where('side', FollowUpPage::CENTRE)->exists();
    }

    /**
     * Most recent first on screen (up to the current month of Paris), oldest
     * first with $whole (the PDF: every month, future ones included).
     *
     * @return list<array{month: string, label: string, minutes: int, page: array{observations: array<string, ?string>, visa: ?array{by: ?string, at: string}}}>
     */
    public static function months(string $dossierId, string $personId, bool $whole = false): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }
        $minutes = self::minutes($dossierId, $personId);
        $pages = self::pages($dossierId, $personId)->keyBy(fn (FollowUpPage $p) => $p->month->format('Y-m'));
        $keys = array_unique([...array_keys($minutes), ...$pages->keys()->all()]);
        if (! $whole) {
            $current = self::today()->format('Y-m');
            $keys = array_filter($keys, fn (string $k) => $k <= $current);
        }
        sort($keys);
        $names = User::query()->whereIn('id', $pages->pluck('visa_by')->filter()->unique()->values()->all())->pluck('name', 'id');

        $months = array_map(function (string $key) use ($minutes, $pages, $names): array {
            $page = $pages->get($key);

            return [
                'month' => $key,
                'label' => self::label(CarbonImmutable::createFromFormat('!Y-m', $key, 'Europe/Paris')),
                'minutes' => (int) ($minutes[$key] ?? 0),
                'page' => [
                    'observations' => self::weeks($page?->observations),
                    'visa' => $page?->visa_at === null ? null : [
                        'by' => $page->visa_by === null ? null : ($names[$page->visa_by] ?? null),
                        'at' => $page->visa_at->setTimezone('Europe/Paris')->format('d/m/Y'),
                    ],
                ],
            ];
        }, $keys);

        return $whole ? $months : array_reverse($months);
    }

    /**
     * For many parcours at once (the list): finished months (before the
     * current one, or before $before 'Y-m') whose page is not visaed, as
     * months() counts them, in a fixed number of queries.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, int> by 'dossier|person'
     */
    public static function pendingMany(array $pairs, ?string $before = null): array
    {
        $enrolments = BookletProfile::centreEnrolmentsMany($pairs);
        $all = collect(array_merge(...array_values($enrolments) ?: [[]]));
        $planned = IndividualPlanning::seancesOf($all);
        $pages = [];
        if ($enrolments !== []) {
            foreach (FollowUpPage::query()->whereIn('dossier_id', array_unique(array_column($pairs, 'dossier_id')))
                ->whereIn('person_id', array_unique(array_column($pairs, 'person_id')))
                ->where('part', FollowUpPage::CENTRE)->get(['dossier_id', 'person_id', 'month', 'visa_at']) as $page) {
                $pages[BookletProfile::key($page->dossier_id, $page->person_id)][$page->month->format('Y-m')] = $page->visa_at !== null;
            }
        }

        $current = $before ?? self::today()->format('Y-m');
        $out = [];
        foreach ($pairs as $p) {
            $key = BookletProfile::key($p['dossier_id'], $p['person_id']);
            if (! isset($enrolments[$key])) {
                $out[$key] = 0;

                continue;
            }
            $months = array_keys($pages[$key] ?? []);
            foreach ($enrolments[$key] as $enrolment) {
                foreach ($planned[$enrolment->id] ?? [] as $seance) {
                    $months[] = $seance->seance->date->format('Y-m');
                }
            }
            $out[$key] = count(array_filter(array_unique($months), fn (string $m) => $m < $current && ! ($pages[$key][$m] ?? false)));
        }

        return $out;
    }

    /**
     * The trainer's observations of a month (not once visaed, nor once the
     * trainee signed: he read them).
     *
     * @param  array<string, mixed>  $weeks  w1, w2, w3, w45
     *
     * @throws ValidationException
     */
    public static function saveObservations(string $dossierId, string $personId, string $month, array $weeks, User $by): void
    {
        $clean = self::cleanWeeks($weeks, 'observations');
        $first = self::listed($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $first, $clean, $by): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->visa_at !== null) {
                throw new UserFacingHttpException(409, self::VISA_FIRST);
            }
            if ($page->trainee_signed_at !== null || $page->trainee_paper) {
                throw new UserFacingHttpException(409, self::TRAINEE_SIGNED);
            }
            $page->forceFill(['observations' => $clean, 'updated_by' => $by->id])->save();
        });
    }

    /**
     * The trainer's visa, once the last séance of the month has begun (409
     * before): the séances not signed yet are copied. $ready (the group
     * visa): refused unless signed and complete, read under the lock.
     */
    public static function visa(string $dossierId, string $personId, string $month, User $by, bool $ready = false): void
    {
        $first = self::listed($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $month, $first, $by, $ready): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->visa_at === null) {
                $journal = MonthJournal::one($dossierId, $personId, $month);
                if ($journal['ahead']) {
                    throw new UserFacingHttpException(409, 'Des séances sont encore prévues jusqu\'au '.CarbonImmutable::parse((string) $journal['last'])->format('d/m/Y').' : visez le mois après la dernière.');
                }
                if ($ready && (! $journal['signed'] || $journal['pending'] > 0)) {
                    throw new UserFacingHttpException(409, 'Une séance ou la signature vient de changer.');
                }
                MonthJournal::freezeVisa($page, $journal);
                $page->forceFill(['visa_by' => $by->id, 'visa_at' => now(), 'updated_by' => $by->id])->save();
            }
        });
    }

    public static function unvisa(string $dossierId, string $personId, string $month, User $by): void
    {
        $first = self::listed($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $first, $by): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->visa_at !== null) {
                MonthJournal::thaw($page);
                $page->forceFill(['visa_by' => null, 'visa_at' => null, 'updated_by' => $by->id])->save();
            }
        });
    }

    /**
     * What the trainee typed on the centre pages and his signature, by month
     * 'Y-m' (the apprentice's part of the apprenticeship booklet).
     *
     * @return array<string, array{entries: array<string, ?string>, signed_at: ?CarbonImmutable, signer_name: ?string, signature_path: ?string, paper: bool, on_site: bool}>
     */
    public static function traineeParts(string $dossierId, string $personId): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }

        return self::pages($dossierId, $personId)->mapWithKeys(fn (FollowUpPage $p) => [$p->month->format('Y-m') => [
            'entries' => self::weeks($p->entries),
            'signed_at' => $p->trainee_signed_at,
            'signer_name' => $p->trainee_signer_name,
            'signature_path' => $p->trainee_signature_path,
            'paper' => $p->trainee_paper,
            'on_site' => $p->trainee_signed_at !== null && $p->trainee_link_id === null,
        ]])->all();
    }

    /**
     * Merges the trainee's weeks sent (only the keys sent) into the page of
     * a listed month; false (nothing written) once he signed it.
     *
     * @param  array<string, mixed>  $weeks
     *
     * @throws ValidationException
     */
    public static function saveEntries(string $dossierId, string $personId, string $month, array $weeks, string $field = 'entries'): bool
    {
        $clean = self::cleanWeeks($weeks, $field);
        $first = self::listed($dossierId, $personId, $month);

        return DB::transaction(function () use ($dossierId, $personId, $first, $weeks, $clean): bool {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->trainee_signed_at !== null || $page->trainee_paper) {
                return false;
            }
            $current = is_array($page->entries) ? $page->entries : [];
            foreach (array_keys($weeks) as $week) {
                if (array_key_exists($week, $clean)) {
                    $current[$week] = $clean[$week];
                }
            }
            $page->forceFill(['entries' => $current])->save();

            return true;
        });
    }

    /**
     * The trainee's signature of the page of a listed month, its séances
     * copied; false (nothing written) when it is signed already (online or
     * on paper), 409 when the séances are not the ones he read (their
     * fingerprint; none sent: no séance was shown).
     *
     * @param  array{signed_at: CarbonImmutable, signature_path: string, signer_name: ?string, ip: string, agent: string, link_id: ?string, fingerprint?: ?string}  $signature
     */
    public static function signTrainee(string $dossierId, string $personId, string $month, array $signature): bool
    {
        $first = self::listed($dossierId, $personId, $month);

        return DB::transaction(function () use ($dossierId, $personId, $month, $first, $signature): bool {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->trainee_signed_at !== null || $page->trainee_paper) {
                return false;
            }
            $journal = MonthJournal::one($dossierId, $personId, $month);
            $read = $signature['fingerprint'] ?? null;
            if ($read === null ? MonthJournal::shown($journal['rows']) !== [] : $read !== $journal['fingerprint']) {
                throw new UserFacingHttpException(409, self::JOURNAL_CHANGED);
            }
            MonthJournal::freezeSigned($page, $journal);
            $page->forceFill([
                'trainee_signed_at' => $signature['signed_at'],
                'trainee_signature_path' => $signature['signature_path'],
                'trainee_signer_name' => $signature['signer_name'],
                'trainee_ip' => mb_substr($signature['ip'], 0, 45),
                'trainee_agent' => mb_substr($signature['agent'], 0, 500),
                'trainee_link_id' => $signature['link_id'],
            ])->save();

            return true;
        });
    }

    /**
     * The trainer's observations by week of a month.
     *
     * @return array<string, ?string>
     */
    public static function observations(string $dossierId, string $personId, string $month): array
    {
        return self::weeks(self::pages($dossierId, $personId)->first(fn (FollowUpPage $p) => $p->month->format('Y-m') === $month)?->observations);
    }

    /**
     * The trainee's weeks and how he signed, by month 'Y-m' (the trainer's screen).
     *
     * @return array<string, array{entries: array<string, ?string>, signed: ?string, at: ?string}>
     */
    public static function learner(string $dossierId, string $personId): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }

        return self::pages($dossierId, $personId)->mapWithKeys(fn (FollowUpPage $p) => [$p->month->format('Y-m') => [
            'entries' => self::weeks($p->entries),
            'signed' => match (true) {
                $p->trainee_signed_at !== null => $p->trainee_link_id === null ? self::ON_SITE : self::ONLINE,
                $p->trainee_paper => self::PAPER,
                default => null,
            },
            'at' => $p->trainee_signed_at?->setTimezone('Europe/Paris')->format('d/m/Y'),
        ]])->all();
    }

    /**
     * The trainee's weeks typed with him on the trainer's screen (merged);
     * 409 once he signed.
     *
     * @param  array<string, mixed>  $weeks
     *
     * @throws ValidationException
     */
    public static function saveOnSite(string $dossierId, string $personId, string $month, array $weeks): void
    {
        self::cleanWeeks($weeks, 'entries');
        $first = self::listed($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $month, $first, $weeks): void {
            self::lockOnSite($dossierId, $personId, $first);
            self::saveEntries($dossierId, $personId, $month, $weeks);
        });
    }

    /**
     * The trainee signs on the trainer's screen: his weeks saved, his
     * drawing (PNG checked by SignatureDrawing) archived, no link; 409 once
     * he signed (online or on paper).
     *
     * @param  array<string, mixed>  $weeks
     *
     * @throws ValidationException
     */
    public static function signOnSite(string $dossierId, string $personId, string $month, array $weeks, string $png, string $signerName, string $ip, string $agent, ?string $fingerprint = null): void
    {
        self::cleanWeeks($weeks, 'entries');
        $first = self::listed($dossierId, $personId, $month);
        $path = TenantStorage::path('booklet_signatures', Str::uuid7()->toString().'.png');
        try {
            DB::transaction(function () use ($dossierId, $personId, $month, $first, $weeks, $png, $path, $signerName, $ip, $agent, $fingerprint): void {
                self::lockOnSite($dossierId, $personId, $first);
                self::saveEntries($dossierId, $personId, $month, $weeks);
                Storage::disk(TenantStorage::DISK)->put($path, $png);
                self::signTrainee($dossierId, $personId, $month, [
                    'signed_at' => CarbonImmutable::now(), 'signature_path' => $path, 'signer_name' => $signerName,
                    'ip' => $ip, 'agent' => $agent, 'link_id' => null, 'fingerprint' => $fingerprint,
                ]);
                // After commit: the apprentice's link of the month is never locked under this page's lock.
                DB::afterCommit(fn () => CompanyPages::centreSignedOnSite($dossierId, $personId, $month));
            });
        } catch (\Throwable $e) {
            Storage::disk(TenantStorage::DISK)->delete($path);

            throw $e;
        }
    }

    /**
     * The page locked, not signed by the trainee yet; 409 otherwise. The
     * trainer's visa freezes his own part only: the learner still types and
     * signs his.
     */
    private static function lockOnSite(string $dossierId, string $personId, CarbonImmutable $first): void
    {
        $page = self::lockedPage($dossierId, $personId, $first);
        if ($page->trainee_signed_at !== null || $page->trainee_paper) {
            throw new UserFacingHttpException(409, self::TRAINEE_SIGNED);
        }
    }

    /** « Signé sur papier » for the trainee's part; false when he signed online already. */
    public static function markTraineePaper(string $dossierId, string $personId, string $month, User $by): bool
    {
        $first = self::listed($dossierId, $personId, $month);

        return DB::transaction(function () use ($dossierId, $personId, $month, $first, $by): bool {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->trainee_signed_at !== null) {
                return false;
            }
            if (! $page->trainee_paper) {
                MonthJournal::freezeSigned($page, MonthJournal::one($dossierId, $personId, $month));
            }
            $page->forceFill(['trainee_paper' => true, 'updated_by' => $by->id])->save();

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $weeks
     * @return array<string, ?string>
     *
     * @throws ValidationException
     */
    public static function cleanWeeks(array $weeks, string $field): array
    {
        $clean = [];
        foreach (array_keys(self::WEEKS) as $week) {
            $value = $weeks[$week] ?? null;
            if ($value !== null && ! is_string($value)) {
                throw ValidationException::withMessages(["{$field}.{$week}" => 'Texte invalide.']);
            }
            $value = $value === null ? null : trim($value);
            if ($value !== null && mb_strlen($value) > self::MAX_ENTRY) {
                throw ValidationException::withMessages(["{$field}.{$week}" => '2 000 caractères au plus.']);
            }
            $clean[$week] = $value === '' ? null : $value;
        }

        return $clean;
    }

    /**
     * The first day of $month ('Y-m') when it is in the on-screen list.
     *
     * @throws ValidationException 422 otherwise (unknown, no séance and no page, or to come)
     */
    private static function listed(string $dossierId, string $personId, string $month): CarbonImmutable
    {
        foreach (self::months($dossierId, $personId) as $row) {
            if ($row['month'] === $month) {
                return CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Paris');
            }
        }

        throw ValidationException::withMessages(['month' => 'Ce mois n\'est pas dans le livret.']);
    }

    private static function lockedPage(string $dossierId, string $personId, CarbonImmutable $first): FollowUpPage
    {
        FollowUpPage::query()->firstOrCreate([
            'dossier_id' => $dossierId, 'person_id' => $personId, 'part' => FollowUpPage::CENTRE, 'month' => $first->toDateString(),
        ]);

        return FollowUpPage::query()->lockForUpdate()
            ->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', FollowUpPage::CENTRE)->where('month', $first->toDateString())->firstOrFail();
    }

    /**
     * @return Collection<int, FollowUpPage>
     */
    private static function pages(string $dossierId, string $personId): Collection
    {
        return FollowUpPage::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', FollowUpPage::CENTRE)->get();
    }

    /**
     * The next month with séances after the current one (Paris), not open
     * yet: announced on the booklet so that an empty centre part says when
     * it will open. Null when none.
     *
     * @return array{month: string, label: string, opens_on: string, first_seance: string}|null
     */
    public static function upcoming(string $dossierId, string $personId): ?array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return null;
        }
        $after = self::today()->endOfMonth()->toDateString();
        $first = null;
        foreach (IndividualPlanning::seancesOf(collect(BookletProfile::centreEnrolments($dossierId, $personId)), $after) as $planned) {
            foreach ($planned as $seance) {
                $date = $seance->seance->date->toDateString();
                if ($date > $after && ($first === null || $date < $first)) {
                    $first = $date;
                }
            }
        }
        if ($first === null) {
            return null;
        }
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $first, 'Europe/Paris');

        return [
            'month' => $day->format('Y-m'),
            'label' => self::label($day),
            'opens_on' => $day->startOfMonth()->format('d/m/Y'),
            'first_seance' => $day->format('d/m/Y'),
        ];
    }

    /**
     * Minutes of séances by month 'Y-m' of Paris, from the individual planning.
     *
     * @return array<string, int>
     */
    private static function minutes(string $dossierId, string $personId): array
    {
        $enrolments = collect(BookletProfile::centreEnrolments($dossierId, $personId));
        $minutes = [];
        foreach (IndividualPlanning::seancesOf($enrolments) as $planned) {
            foreach ($planned as $seance) {
                $key = $seance->seance->date->format('Y-m');
                $minutes[$key] = ($minutes[$key] ?? 0) + $seance->minutes;
            }
        }

        return $minutes;
    }

    /**
     * @param  array<string, mixed>|null  $weeks
     * @return array<string, ?string>
     */
    private static function weeks(?array $weeks): array
    {
        $out = [];
        foreach (array_keys(self::WEEKS) as $week) {
            $out[$week] = is_string($weeks[$week] ?? null) ? $weeks[$week] : null;
        }

        return $out;
    }
}
