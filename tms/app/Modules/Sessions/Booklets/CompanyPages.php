<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The « company » pages of the follow-up booklet (the apprenticeship
 * booklet, step 3 of spec 2026-11-30): one per month of the alternance
 * contract of the dossier (Paperwork::alternance, for its apprentice only),
 * up to the current month of Paris on screen, the whole contract in the
 * PDF; plus every month whose company page is typed (§ 11 bis 3: a typed
 * page never goes, read only out of the contract, only its visa given or
 * taken back). The apprentice writes his
 * weeks, the tutor his observations; both sign (online or on paper), and
 * so does the legal representative of an apprentice minor on the last day
 * of the month (without a birth date on the fiche: when the candidature
 * names one), after the apprentice and before the tutor; the trainer visas. The centre page of the same month is CentrePages' (read
 * here); the apprentice's « signé sur papier » covers both.
 */
final class CompanyPages
{
    public const NOT_IN_CONTRACT = 'Ce mois n\'est pas dans le contrat.';

    public const FUTURE = 'Ce mois n\'a pas encore commencé.';

    public const VISA_FIRST = 'Retirez d\'abord le visa.';

    public const SIGNED = 'Cette part est déjà signée.';

    public const TUTOR_SIGNED = 'Le tuteur a déjà signé cette page : elle ne se modifie plus.';

    /** A contract never lists more months (as the apprenticeship booklet). */
    private const MAX_MONTHS = 48;

    /**
     * Most recent first on screen, oldest first with $wholeContract (the
     * PDF: every month of the contract, future ones included).
     *
     * @return list<array{month: string, label: string, in_contract: bool, page: array{entries: array<string, ?string>, observations: array<string, ?string>, trainee: array{status: string, at: ?string, name: ?string, drawing: ?string, on_site: bool}, tutor: array{status: string, at: ?string, name: ?string, drawing: ?string, on_site: bool}, legal: array{status: string, at: ?string, name: ?string, drawing: ?string, on_site: bool}, visa: ?array{by: ?string, at: string}}, legal_required: bool, centre: ?array{minutes: int, entries: array<string, ?string>, observations: array<string, ?string>, trainee: array{status: string, at: ?string, name: ?string, drawing: ?string, on_site: bool}, visa: ?array{by: ?string, at: string}}, links: array{trainee: ?array{email: ?string, sent_at: ?string, expires_on: string, email_status: string, open: bool}, tutor: ?array{email: ?string, sent_at: ?string, expires_on: string, email_status: string, open: bool}, legal: ?array{email: ?string, sent_at: ?string, expires_on: string, email_status: string, open: bool}}}>
     */
    public static function months(string $dossierId, string $personId, bool $wholeContract = false): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }
        $keys = self::contractMonths($dossierId, $personId);
        $contract = array_flip($keys);
        if (! $wholeContract) {
            $current = CentrePages::today()->format('Y-m');
            $keys = array_filter($keys, fn (string $k) => $k <= $current);
        }
        $pages = self::pages($dossierId, $personId)->keyBy(fn (FollowUpPage $p) => $p->month->format('Y-m'));
        foreach ($pages as $key => $page) {
            if ($page->hasContent()) {
                $keys[] = (string) $key;
            }
        }
        $keys = array_values(array_unique($keys));
        sort($keys);

        $links = $pages->isEmpty() ? collect() : FollowUpLink::query()->whereIn('follow_up_page_id', $pages->pluck('id')->all())
            ->orderBy('created_at')->orderBy('id')->get()->keyBy(fn (FollowUpLink $l) => $l->follow_up_page_id.'|'.$l->signer);
        $centre = [];
        foreach (CentrePages::months($dossierId, $personId, true) as $m) {
            $centre[$m['month']] = $m;
        }
        $traineeParts = $centre === [] ? [] : CentrePages::traineeParts($dossierId, $personId);
        $names = User::query()->whereIn('id', $pages->pluck('visa_by')->filter()->unique()->values()->all())->pluck('name', 'id');
        $legal = self::legal($dossierId, $personId);

        $months = array_map(function (string $key) use ($pages, $links, $centre, $traineeParts, $names, $legal, $contract): array {
            $page = $pages->get($key);
            $traineeLink = $page === null ? null : $links->get($page->id.'|'.FollowUpLink::TRAINEE);
            $tutorLink = $page === null ? null : $links->get($page->id.'|'.FollowUpLink::TUTOR);
            $legalLink = $page === null ? null : $links->get($page->id.'|'.FollowUpLink::LEGAL);
            $part = $traineeParts[$key] ?? null;
            $first = CarbonImmutable::createFromFormat('!Y-m', $key, 'Europe/Paris');

            return [
                'month' => $key,
                'label' => CentrePages::label($first),
                // False: a typed page kept out of a shortened contract (read only, its visa only).
                'in_contract' => isset($contract[$key]),
                'page' => [
                    'entries' => self::weeks($page?->entries),
                    'observations' => self::weeks($page?->observations),
                    'trainee' => self::state(self::signature($page, FollowUpLink::TRAINEE), $traineeLink),
                    'tutor' => self::state(self::signature($page, FollowUpLink::TUTOR), $tutorLink),
                    'legal' => self::state(self::signature($page, FollowUpLink::LEGAL), $legalLink),
                    'visa' => self::visaOf($page, $names->all()),
                ],
                'legal_required' => self::legalRequiredIn($legal, $first),
                'centre' => ! isset($centre[$key]) ? null : [
                    'minutes' => $centre[$key]['minutes'],
                    'entries' => $part['entries'] ?? self::weeks(null),
                    'observations' => $centre[$key]['page']['observations'],
                    // The apprentice's link of the month covers the centre page too.
                    'trainee' => self::state([
                        'signed_at' => $part['signed_at'] ?? null, 'signer_name' => $part['signer_name'] ?? null,
                        'signature_path' => $part['signature_path'] ?? null, 'paper' => $part['paper'] ?? false,
                        'on_site' => $part['on_site'] ?? false,
                    ], $traineeLink),
                    'visa' => $centre[$key]['page']['visa'],
                ],
                'links' => [
                    FollowUpLink::TRAINEE => self::link($traineeLink),
                    FollowUpLink::TUTOR => self::link($tutorLink),
                    FollowUpLink::LEGAL => self::link($legalLink),
                ],
            ];
        }, $keys);

        return $wholeContract ? $months : array_reverse($months);
    }

    /** Whether a company page of the person has content (shown, read only, once the contract is gone). */
    public static function hasSaved(string $dossierId, string $personId): bool
    {
        return Str::isUuid($dossierId) && Str::isUuid($personId) && self::pages($dossierId, $personId)->contains(fn (FollowUpPage $p) => $p->hasContent());
    }

    /**
     * Parts still to sign (neither online nor on paper) of the company pages
     * of the months before the current month of Paris: the apprentice's, the
     * tutor's and, for a minor, the legal representative's.
     */
    public static function pending(string $dossierId, string $personId): int
    {
        $current = CentrePages::today()->format('Y-m');
        $count = 0;
        foreach (self::months($dossierId, $personId) as $month) {
            if ($month['month'] >= $current) {
                continue;
            }
            foreach ($month['legal_required'] ? FollowUpLink::SIGNERS : [FollowUpLink::TRAINEE, FollowUpLink::TUTOR] as $signer) {
                $count += in_array($month['page'][$signer]['status'], ['signed', 'paper'], true) ? 0 : 1;
            }
        }

        return $count;
    }

    /**
     * Months before $before ('Y-m') whose company page is not visaed: the
     * months of the contract and the months with a typed page (« À traiter »).
     */
    public static function unvisaedBefore(string $dossierId, string $personId, string $before): int
    {
        return self::unvisaedBeforeMany([['dossier_id' => $dossierId, 'person_id' => $personId]], $before)[BookletProfile::key($dossierId, $personId)] ?? 0;
    }

    /**
     * unvisaedBefore() for many parcours, in a fixed number of queries.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, int> by BookletProfile::key
     */
    public static function unvisaedBeforeMany(array $pairs, string $before): array
    {
        $pairs = array_values(array_filter($pairs, fn (array $p) => Str::isUuid($p['dossier_id']) && Str::isUuid($p['person_id'])));
        if ($pairs === []) {
            return [];
        }
        $dossierIds = array_values(array_unique(array_column($pairs, 'dossier_id')));
        $contracts = Paperwork::alternanceMany($dossierIds);
        $pages = FollowUpPage::query()->whereIn('dossier_id', $dossierIds)->where('part', FollowUpPage::COMPANY)->get()
            ->groupBy(fn (FollowUpPage $p) => BookletProfile::key($p->dossier_id, $p->person_id));
        $out = [];
        foreach ($pairs as $p) {
            $key = BookletProfile::key($p['dossier_id'], $p['person_id']);
            $mine = ($pages->get($key) ?? collect())->keyBy(fn (FollowUpPage $page) => $page->month->format('Y-m'));
            $keys = self::monthsOf($contracts[$p['dossier_id']] ?? null, $p['person_id']);
            foreach ($mine as $month => $page) {
                if ($page->hasContent()) {
                    $keys[] = (string) $month;
                }
            }
            $out[$key] = count(array_filter(array_unique($keys), fn (string $k) => $k < $before && $mine->get($k)?->visa_at === null));
        }

        return $out;
    }

    /**
     * The company page of a started month of the contract (created empty
     * when missing, under its lock).
     *
     * @throws ValidationException 422 for a month out of the contract or to come
     */
    public static function page(string $dossierId, string $personId, string $month): FollowUpPage
    {
        $first = self::checkMonth($dossierId, $personId, $month);

        return DB::transaction(fn (): FollowUpPage => self::lockedPage($dossierId, $personId, $first));
    }

    /**
     * The tutor's observations of a month (only the weeks sent are merged);
     * 409 once visaed or once the tutor signed. $by null for the tutor (by
     * his link).
     *
     * @param  array<string, mixed>  $weeks  w1, w2, w3, w45
     *
     * @throws ValidationException
     */
    public static function saveObservations(string $dossierId, string $personId, string $month, array $weeks, ?User $by): void
    {
        $clean = CentrePages::cleanWeeks($weeks, 'observations');
        $first = self::checkMonth($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $first, $weeks, $clean, $by): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->visa_at !== null) {
                throw new UserFacingHttpException(409, self::VISA_FIRST);
            }
            if (self::signedBy($page, FollowUpLink::TUTOR)) {
                throw new UserFacingHttpException(409, self::SIGNED);
            }
            $current = is_array($page->observations) ? $page->observations : [];
            foreach (array_keys($weeks) as $week) {
                if (array_key_exists($week, $clean)) {
                    $current[$week] = $clean[$week];
                }
            }
            $page->forceFill(['observations' => $current, 'updated_by' => $by === null ? $page->updated_by : $by->id])->save();
        });
    }

    /**
     * The apprentice's weeks of a month (only the weeks sent are merged), by
     * his link; 409 once he signed, or once the tutor signed (what the tutor
     * read and signed never changes afterwards). $field names the errors.
     *
     * @param  array<string, mixed>  $weeks  w1, w2, w3, w45
     *
     * @throws ValidationException
     */
    public static function saveEntries(string $dossierId, string $personId, string $month, array $weeks, string $field = 'entries'): void
    {
        $clean = CentrePages::cleanWeeks($weeks, $field);
        $first = self::checkMonth($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $first, $weeks, $clean): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if (self::signedBy($page, FollowUpLink::TRAINEE)) {
                throw new UserFacingHttpException(409, self::SIGNED);
            }
            if (self::signedBy($page, FollowUpLink::TUTOR)) {
                throw new UserFacingHttpException(409, self::TUTOR_SIGNED);
            }
            $current = is_array($page->entries) ? $page->entries : [];
            foreach (array_keys($weeks) as $week) {
                if (array_key_exists($week, $clean)) {
                    $current[$week] = $clean[$week];
                }
            }
            $page->forceFill(['entries' => $current])->save();
        });
    }

    /**
     * Whether the centre part lists $month ('Y-m') for the person (the
     * apprentice's link and « signé sur papier » cover it then).
     */
    public static function centreListed(string $dossierId, string $personId, string $month): bool
    {
        return in_array($month, array_column(CentrePages::months($dossierId, $personId), 'month'), true);
    }

    /**
     * The centre page of $month was signed on site: the apprentice's open
     * link of that month closes when nothing is left for it to sign (the
     * company page signed already); otherwise it stays for the company page.
     * After the on-site commit, never under the centre page's lock.
     */
    public static function centreSignedOnSite(string $dossierId, string $personId, string $month): void
    {
        $page = FollowUpPage::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', FollowUpPage::COMPANY)->where('month', $month.'-01')->first();
        if ($page !== null && self::signedBy($page, FollowUpLink::TRAINEE)) {
            FollowUpLinks::close($page, FollowUpLink::TRAINEE);
        }
    }

    public static function visa(string $dossierId, string $personId, string $month, User $by): void
    {
        $first = self::visaMonth($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $first, $by): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->visa_at === null) {
                $page->forceFill(['visa_by' => $by->id, 'visa_at' => now(), 'updated_by' => $by->id])->save();
            }
        });
    }

    public static function unvisa(string $dossierId, string $personId, string $month, User $by): void
    {
        $first = self::visaMonth($dossierId, $personId, $month);
        DB::transaction(function () use ($dossierId, $personId, $first, $by): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->visa_at !== null) {
                $page->forceFill(['visa_by' => null, 'visa_at' => null, 'updated_by' => $by->id])->save();
            }
        });
    }

    /**
     * « Signé sur papier »: the apprentice's part (the company page and the
     * centre page of the month when the centre lists it and he has not
     * signed it yet, on site or online), the tutor's or the legal
     * representative's (the company page, for a month he signs); the
     * signer's open link to the page is closed. 409 when he signed the
     * company page online already.
     */
    public static function markPaper(string $dossierId, string $personId, string $month, string $signer, User $by): void
    {
        if (! in_array($signer, FollowUpLink::SIGNERS, true)) {
            throw new UserFacingHttpException(404, 'Signataire inconnu.');
        }
        $first = self::checkMonth($dossierId, $personId, $month);
        if ($signer === FollowUpLink::LEGAL && ! self::legalRequiredIn(self::legal($dossierId, $personId), $first)) {
            throw new UserFacingHttpException(409, FollowUpLinks::NO_LEGAL);
        }
        $centre = $signer === FollowUpLink::TRAINEE && self::centreListed($dossierId, $personId, $month);

        DB::transaction(function () use ($dossierId, $personId, $month, $first, $signer, $centre, $by): void {
            $page = self::lockedPage($dossierId, $personId, $first);
            if ($page->{$signer.'_signed_at'} !== null) {
                throw new UserFacingHttpException(409, self::SIGNED);
            }
            if (! $page->{$signer.'_paper'}) {
                $page->forceFill([$signer.'_paper' => true, 'updated_by' => $by->id])->save();
            }
            if ($centre) {
                // Signed already (on site or online): the centre page keeps that signature.
                CentrePages::markTraineePaper($dossierId, $personId, $month, $by);
            }
            FollowUpLinks::close($page, $signer);
        });
    }

    /** Whether the signer's part of the page is signed (online or on paper). */
    public static function signedBy(FollowUpPage $page, string $signer): bool
    {
        return $page->{$signer.'_signed_at'} !== null || (bool) $page->{$signer.'_paper'};
    }

    /**
     * The legal representative of the apprentice of the dossier's contract
     * (Paperwork::alternance, from the candidature: he is not a person of the
     * CRM) and the first day the apprentice is of age (birth date of his
     * fiche; null when unknown).
     *
     * @return array{adult_on: ?CarbonImmutable, name: ?string, first_name: ?string, last_name: ?string, email: ?string, recorded: bool}
     */
    public static function legal(string $dossierId, string $personId): array
    {
        $contract = Str::isUuid($dossierId) ? Paperwork::alternance($dossierId) : null;
        $birth = Str::isUuid($personId) ? (app(Fiches::class)->contactCard('person', $personId)['birth_date'] ?? null) : null;

        return self::legalOf($contract, $birth);
    }

    /**
     * legal() for many parcours, in a fixed number of queries.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, array{adult_on: ?CarbonImmutable, name: ?string, first_name: ?string, last_name: ?string, email: ?string, recorded: bool}> by BookletProfile::key
     */
    public static function legalMany(array $pairs): array
    {
        $contracts = Paperwork::alternanceMany(array_values(array_filter(array_column($pairs, 'dossier_id'), fn (string $id) => Str::isUuid($id))));
        $births = app(Fiches::class)->birthDates(array_column($pairs, 'person_id'));
        $out = [];
        foreach ($pairs as $p) {
            $out[BookletProfile::key($p['dossier_id'], $p['person_id'])] = self::legalOf($contracts[$p['dossier_id']] ?? null, $births[$p['person_id']] ?? null);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|null  $contract  Paperwork::alternance(), or the facts of Paperwork::legalRepresentatives()
     * @return array{adult_on: ?CarbonImmutable, name: ?string, first_name: ?string, last_name: ?string, email: ?string, recorded: bool}
     */
    public static function legalOf(?array $contract, ?string $birth): array
    {
        $contract ??= [];
        $text = fn (string $key): ?string => is_string($contract[$key] ?? null) && trim($contract[$key]) !== '' ? trim($contract[$key]) : null;
        [$firstName, $lastName, $email] = [$text('legal_first_name'), $text('legal_last_name'), $text('legal_email')];
        $name = trim(($firstName ?? '').' '.mb_strtoupper($lastName ?? ''));

        return [
            'adult_on' => is_string($birth) ? CarbonImmutable::createFromFormat('!Y-m-d', $birth, 'Europe/Paris')->addYears(18) : null,
            'name' => $name === '' ? null : $name,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
            'recorded' => $name !== '' || $email !== null,
        ];
    }

    /**
     * Whether the legal representative signs the company page of the month
     * starting $first: the apprentice is a minor on its last day; without a
     * birth date, when a legal representative is recorded.
     *
     * @param  array{adult_on: ?CarbonImmutable, recorded: bool}  $legal  legal()
     */
    public static function legalRequiredIn(array $legal, CarbonImmutable $first): bool
    {
        if ($legal['adult_on'] instanceof CarbonImmutable) {
            return $first->endOfMonth()->startOfDay()->lessThan($legal['adult_on']);
        }

        return $legal['recorded'];
    }

    /** Whether the legal representative signs this company page. */
    public static function legalRequired(FollowUpPage $page): bool
    {
        return $page->part === FollowUpPage::COMPANY && $page->month !== null
            && self::legalRequiredIn(self::legal($page->dossier_id, $page->person_id), $page->month->setTimezone('Europe/Paris')->startOfMonth());
    }

    /**
     * The months 'Y-m' of the alternance contract of the dossier when the
     * person is its apprentice, oldest first (none otherwise).
     *
     * @return list<string>
     */
    private static function contractMonths(string $dossierId, string $personId): array
    {
        return self::monthsOf(Paperwork::alternance($dossierId), $personId);
    }

    /**
     * @param  array<string, mixed>|null  $contract  Paperwork::alternance()
     * @return list<string>
     */
    private static function monthsOf(?array $contract, string $personId): array
    {
        $range = self::rangeOf($contract, $personId);
        if ($range === null) {
            return [];
        }
        $keys = [];
        for ($m = $range[0]; $m <= $range[1] && count($keys) < self::MAX_MONTHS; $m = $m->addMonth()) {
            $keys[] = $m->format('Y-m');
        }

        return $keys;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null first months of the start and of the end of the contract
     */
    private static function range(string $dossierId, string $personId): ?array
    {
        return self::rangeOf(Paperwork::alternance($dossierId), $personId);
    }

    /**
     * @param  array<string, mixed>|null  $contract
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private static function rangeOf(?array $contract, string $personId): ?array
    {
        if (($contract['apprentice_person_id'] ?? null) !== $personId
            || ! is_string($contract['starts_on'] ?? null) || ! is_string($contract['ends_on'] ?? null)) {
            return null;
        }

        return [
            CarbonImmutable::parse($contract['starts_on'], 'Europe/Paris')->startOfMonth(),
            CarbonImmutable::parse($contract['ends_on'], 'Europe/Paris')->startOfMonth(),
        ];
    }

    /**
     * The first day of $month ('Y-m') when it is a started month of the
     * contract of the person's dossier.
     *
     * @throws ValidationException
     */
    private static function checkMonth(string $dossierId, string $personId, string $month): CarbonImmutable
    {
        $range = Str::isUuid($dossierId) && Str::isUuid($personId) ? self::range($dossierId, $personId) : null;
        $first = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Paris') : null;
        if ($range === null || ! $first instanceof CarbonImmutable || $first->lessThan($range[0]) || $first->greaterThan($range[1])) {
            throw ValidationException::withMessages(['month' => self::NOT_IN_CONTRACT]);
        }
        if ($first->greaterThan(CentrePages::today()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => self::FUTURE]);
        }

        return $first;
    }

    /**
     * The month a visa may be given or taken back: a started month of the
     * contract, or a month whose page is typed and kept out of it (§ 11 bis 3:
     * listed read only, counted in « À traiter » until visaed).
     *
     * @throws ValidationException
     */
    private static function visaMonth(string $dossierId, string $personId, string $month): CarbonImmutable
    {
        try {
            return self::checkMonth($dossierId, $personId, $month);
        } catch (ValidationException $e) {
            $kept = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 && Str::isUuid($dossierId) && Str::isUuid($personId)
                ? FollowUpPage::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
                    ->where('part', FollowUpPage::COMPANY)->where('month', $month.'-01')->first()
                : null;
            if ($kept === null || ! $kept->hasContent()) {
                throw $e;
            }

            return $kept->month->setTimezone('Europe/Paris')->startOfMonth();
        }
    }

    private static function lockedPage(string $dossierId, string $personId, CarbonImmutable $first): FollowUpPage
    {
        FollowUpPage::query()->firstOrCreate([
            'dossier_id' => $dossierId, 'person_id' => $personId, 'part' => FollowUpPage::COMPANY, 'month' => $first->toDateString(),
        ]);

        return FollowUpPage::query()->lockForUpdate()
            ->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', FollowUpPage::COMPANY)->where('month', $first->toDateString())->firstOrFail();
    }

    /**
     * @return Collection<int, FollowUpPage>
     */
    private static function pages(string $dossierId, string $personId): Collection
    {
        return FollowUpPage::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', FollowUpPage::COMPANY)->get();
    }

    /**
     * @return array{signed_at: ?CarbonImmutable, signer_name: ?string, signature_path: ?string, paper: bool, on_site: bool}
     */
    private static function signature(?FollowUpPage $page, string $signer): array
    {
        return [
            'signed_at' => $page?->{$signer.'_signed_at'},
            'signer_name' => $page?->{$signer.'_signer_name'},
            'signature_path' => $page?->{$signer.'_signature_path'},
            'paper' => (bool) $page?->{$signer.'_paper'},
            // A company page is signed by link only.
            'on_site' => false,
        ];
    }

    /**
     * on_site: signed on the trainer's screen (a centre page), not by a link.
     *
     * @param  array{signed_at: ?CarbonImmutable, signer_name: ?string, signature_path: ?string, paper: bool, on_site: bool}  $signature
     * @return array{status: string, at: ?string, name: ?string, drawing: ?string, on_site: bool}
     */
    private static function state(array $signature, ?FollowUpLink $link): array
    {
        if ($signature['paper']) {
            return ['status' => 'paper', 'at' => null, 'name' => null, 'drawing' => null, 'on_site' => false];
        }
        if ($signature['signed_at'] instanceof CarbonImmutable) {
            return ['status' => 'signed', 'at' => $signature['signed_at']->setTimezone('Europe/Paris')->format('d/m/Y à H:i'), 'name' => $signature['signer_name'], 'drawing' => $signature['signature_path'], 'on_site' => $signature['on_site']];
        }

        return ['status' => $link !== null && $link->isOpen() ? 'sent' : 'none', 'at' => null, 'name' => null, 'drawing' => null, 'on_site' => false];
    }

    /**
     * @return array{email: ?string, sent_at: ?string, expires_on: string, email_status: string, open: bool}|null
     */
    private static function link(?FollowUpLink $link): ?array
    {
        return $link === null ? null : [
            'email' => $link->email,
            'sent_at' => $link->sent_at?->setTimezone('Europe/Paris')->format('d/m/Y H:i'),
            'expires_on' => $link->expires_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'email_status' => $link->email_status,
            'open' => $link->isOpen(),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array{by: ?string, at: string}|null
     */
    private static function visaOf(?FollowUpPage $page, array $names): ?array
    {
        return $page?->visa_at === null ? null : [
            'by' => $page->visa_by === null ? null : ($names[$page->visa_by] ?? null),
            'at' => $page->visa_at->setTimezone('Europe/Paris')->format('d/m/Y'),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $weeks
     * @return array<string, ?string>
     */
    private static function weeks(?array $weeks): array
    {
        $out = [];
        foreach (array_keys(CentrePages::WEEKS) as $week) {
            $out[$week] = is_string($weeks[$week] ?? null) ? $weeks[$week] : null;
        }

        return $out;
    }
}
