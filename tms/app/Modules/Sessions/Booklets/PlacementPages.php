<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriodHost;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The « placement » pages of the follow-up booklet: one per placement period
 * of the sessions of the trainee's live enrolments of the dossier (his own
 * dates, PlacementPeriods::datesFor), plus the periods whose page is typed
 * (spec § 11 bis 3: a typed page never goes). Never for the apprentice of
 * the dossier. The trainee writes his activities, the tutor his
 * appreciation; both sign (online or on paper).
 */
final class PlacementPages
{
    public const MAX_TEXT = 5000;

    public const APPRENTICE = 'Pas de livret de stage pour un alternant.';

    public const NOT_FOUND = 'Stage introuvable.';

    public const SIGNED = 'Cette page est déjà signée.';

    public const TRAINEE = 'trainee';

    public const TUTOR = 'tutor';

    public const SIGNERS = [self::TRAINEE, self::TUTOR];

    /**
     * @return list<array{period_id: string, label: string, from: string, to: string, host: ?string, tutor: ?array{id: string, label: string, email: bool}, enrolment_id: ?string, page: ?FollowUpPage, state: 'upcoming'|'open'|'trainee_signed'|'signed'}>
     */
    public static function of(string $dossierId, string $personId): array
    {
        return self::ofMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? [];
    }

    /**
     * The placement pages of many parcours in a fixed number of queries;
     * each equals of(). A session in the trash lists no placement, but a
     * typed page of it stays.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, list<array{period_id: string, label: string, from: string, to: string, host: ?string, tutor: ?array{id: string, label: string, email: bool}, enrolment_id: ?string, page: ?FollowUpPage, state: 'upcoming'|'open'|'trainee_signed'|'signed'}>> by 'dossier|person'
     */
    public static function ofMany(array $pairs): array
    {
        $pairs = array_values(array_filter($pairs, fn (array $p) => Str::isUuid($p['dossier_id']) && Str::isUuid($p['person_id'])));
        if ($pairs === []) {
            return [];
        }
        $wanted = array_flip(array_map(fn (array $p) => BookletProfile::key($p['dossier_id'], $p['person_id']), $pairs));
        $dossierIds = array_values(array_unique(array_column($pairs, 'dossier_id')));
        $personIds = array_values(array_unique(array_column($pairs, 'person_id')));

        /** @var array<string, array<string, FollowUpPage>> $pages by key, then period */
        $pages = [];
        foreach (FollowUpPage::query()->whereIn('dossier_id', $dossierIds)->whereIn('person_id', $personIds)
            ->where('part', FollowUpPage::PLACEMENT)->get() as $page) {
            $key = BookletProfile::key($page->dossier_id, $page->person_id);
            if (isset($wanted[$key])) {
                $pages[$key][(string) $page->placement_period_id] = $page;
            }
        }
        $typed = [];
        foreach ($pages as $key => $byPeriod) {
            $typed[$key] = array_keys(array_filter($byPeriod, fn (FollowUpPage $p) => $p->hasContent()));
        }
        // An apprentice never has a placement page: only the typed ones stay (normally none).
        $apprentices = Paperwork::alternanceApprentices($dossierIds);
        $live = [];
        foreach (BookletProfile::liveEnrolmentsMany($pairs) as $key => $enrolments) {
            [$dossierId, $personId] = explode('|', $key);
            if (($apprentices[$dossierId] ?? null) !== $personId) {
                $live[$key] = $enrolments;
            }
        }
        $liveSessions = array_values(array_unique(array_merge([], ...array_map(fn (array $es) => array_map(fn (Enrolment $e) => $e->training_session_id, $es), array_values($live)))));
        $openSessions = $liveSessions === [] ? [] : array_flip(TrainingSession::query()->whereIn('id', $liveSessions)->pluck('id')->all());
        $typedIds = array_values(array_unique(array_merge([], ...array_values($typed))));
        if ($openSessions === [] && $typedIds === []) {
            return [];
        }
        $periods = PlacementPeriod::query()->with('hosts')
            ->where(fn ($q) => $q->whereIn('training_session_id', array_keys($openSessions))->orWhereIn('id', $typedIds))
            ->get();
        if ($periods->isEmpty()) {
            return [];
        }
        // The enrolment of each parcours and session: a live one first, else any (a typed page of a cancelled enrolment).
        $liveIds = [];
        foreach ($live as $enrolments) {
            foreach ($enrolments as $e) {
                $liveIds[$e->id] = true;
            }
        }
        $bySession = [];
        foreach (Enrolment::query()->whereIn('dossier_id', $dossierIds)->whereIn('person_id', $personIds)
            ->whereIn('training_session_id', $periods->pluck('training_session_id')->unique()->values()->all())
            ->orderBy('created_at')->get() as $e) {
            $key = BookletProfile::key($e->dossier_id, $e->person_id);
            $current = $bySession[$key][$e->training_session_id] ?? null;
            if (isset($wanted[$key]) && ($current === null || (! isset($liveIds[$current->id]) && isset($liveIds[$e->id])))) {
                $bySession[$key][$e->training_session_id] = $e;
            }
        }

        $listed = [];
        $hostIds = [];
        foreach (array_keys($wanted) as $key) {
            $sessions = [];
            foreach ($live[$key] ?? [] as $e) {
                if (isset($openSessions[$e->training_session_id])) {
                    $sessions[$e->training_session_id] = true;
                }
            }
            $keep = array_flip($typed[$key] ?? []);
            foreach ($periods as $period) {
                if (! isset($sessions[$period->training_session_id]) && ! isset($keep[$period->id])) {
                    continue;
                }
                $enrolment = $bySession[$key][$period->training_session_id] ?? null;
                // An extra placement of another trainee is none of his (a typed page stays).
                if ($period->enrolment_id !== null && $period->enrolment_id !== $enrolment?->id && ! isset($keep[$period->id])) {
                    continue;
                }
                $host = $enrolment === null ? null : $period->hosts->firstWhere('enrolment_id', $enrolment->id);
                $listed[$key][] = [$period, $enrolment, $host];
                if ($host !== null) {
                    $hostIds[] = $host;
                }
            }
        }
        $fiches = app(Fiches::class);
        $organisations = $fiches->organisationLabels(array_values(array_unique(array_filter(array_map(fn (PlacementPeriodHost $h) => $h->organisation_id, $hostIds)))));
        $tutorIds = array_values(array_unique(array_filter(array_map(fn (PlacementPeriodHost $h) => $h->tutor_person_id, $hostIds))));
        $people = $fiches->personLabels($tutorIds);
        $emails = $fiches->personEmails($tutorIds);
        $today = CentrePages::today()->toDateString();

        $out = [];
        foreach ($listed as $key => $rows) {
            $out[$key] = collect($rows)->map(function (array $row) use ($key, $pages, $organisations, $people, $emails, $today): array {
                /** @var PlacementPeriod $period */
                /** @var Enrolment|null $enrolment */
                /** @var PlacementPeriodHost|null $host */
                [$period, $enrolment, $host] = $row;
                $dates = $enrolment === null
                    ? ['from' => $period->starts_on->toDateString(), 'to' => $period->ends_on->toDateString()]
                    : PlacementPeriods::datesFor($period, $enrolment->id);
                $organisation = $host?->organisation_id === null ? null : ($organisations[$host->organisation_id] ?? null);
                $page = $pages[$key][$period->id] ?? null;

                return [
                    'period_id' => $period->id,
                    'label' => $period->label,
                    'from' => $dates['from'],
                    'to' => $dates['to'],
                    'host' => $organisation === null ? null : $organisation['label'].($organisation['trashed'] ? ' (supprimée)' : ''),
                    'tutor' => PlacementPeriods::tutor($host?->tutor_person_id, $people, $emails),
                    'enrolment_id' => $enrolment?->id,
                    'page' => $page,
                    'state' => self::state($page, $dates['to'], $today),
                ];
            })->sortBy([['from', 'asc'], ['label', 'asc'], ['period_id', 'asc']])->values()->all();
        }

        return $out;
    }

    /**
     * For the Livrets list: per parcours, its placements, how many are
     * signed by both, and how many ended (the trainee's last day reached)
     * still waiting for a signature. Same rows as of(), in a fixed number
     * of queries.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, array{total: int, signed: int, waiting: int}> by 'dossier|person', only parcours with placements
     */
    public static function summaryMany(array $pairs): array
    {
        $today = CentrePages::today()->toDateString();

        return array_map(fn (array $rows) => [
            'total' => count($rows),
            'signed' => count(array_filter($rows, fn (array $r) => $r['state'] === 'signed')),
            'waiting' => count(array_filter($rows, fn (array $r) => $r['state'] !== 'signed' && $r['to'] <= $today)),
        ], self::ofMany($pairs));
    }

    /**
     * The page of a listed period, created empty under the locks of the
     * dossier and of the period; never for the apprentice of the dossier (409).
     */
    public static function page(string $periodId, string $dossierId, string $personId): FollowUpPage
    {
        if (self::isApprentice($dossierId, $personId)) {
            throw new UserFacingHttpException(409, self::APPRENTICE);
        }

        return DB::transaction(function () use ($periodId, $dossierId, $personId): FollowUpPage {
            // The period too: serialised with PlacementPeriods::delete (no foreign key on the page).
            if (! Str::isUuid($periodId) || Dossier::query()->whereKey($dossierId)->lockForUpdate()->first() === null
                || PlacementPeriod::query()->whereKey($periodId)->lockForUpdate()->first() === null) {
                throw new UserFacingHttpException(404, self::NOT_FOUND);
            }
            $listed = array_column(self::of($dossierId, $personId), 'period_id');
            if (! in_array($periodId, $listed, true)) {
                throw new UserFacingHttpException(404, self::NOT_FOUND);
            }

            return FollowUpPage::query()->firstOrCreate([
                'dossier_id' => $dossierId, 'person_id' => $personId, 'part' => FollowUpPage::PLACEMENT, 'placement_period_id' => $periodId,
            ]);
        });
    }

    /**
     * « Signé sur papier » for the trainee's or the tutor's part (his open
     * link closes); 409 when he signed online already.
     */
    public static function markPaper(FollowUpPage $page, string $signer, User $by): void
    {
        if (! in_array($signer, self::SIGNERS, true)) {
            throw new UserFacingHttpException(404, 'Signataire inconnu.');
        }
        DB::transaction(function () use ($page, $signer, $by): void {
            $locked = FollowUpPage::query()->whereKey($page->id)->where('part', FollowUpPage::PLACEMENT)->lockForUpdate()->firstOrFail();
            if ($locked->{$signer.'_signed_at'} !== null) {
                throw new UserFacingHttpException(409, self::SIGNED);
            }
            if (! $locked->{$signer.'_paper'}) {
                $locked->forceFill([$signer.'_paper' => true, 'updated_by' => $by->id])->save();
            }
            FollowUpLinks::close($locked, $signer);
        });
    }

    /**
     * The placement of a page: its period, the trainee's enrolment of that
     * session (a live one first), his host row (entreprise, tutor) and his
     * dates; null when the period is gone.
     *
     * @return array{period: PlacementPeriod, enrolment: ?Enrolment, host: ?PlacementPeriodHost, from: string, to: string}|null
     */
    public static function placementOf(FollowUpPage $page): ?array
    {
        $period = $page->placement_period_id === null ? null : PlacementPeriod::query()->with('hosts')->find($page->placement_period_id);
        if ($period === null) {
            return null;
        }
        $enrolment = Enrolment::query()->where('dossier_id', $page->dossier_id)->where('person_id', $page->person_id)
            ->where('training_session_id', $period->training_session_id)
            ->orderByRaw('case when status in (?, ?, ?) then 0 else 1 end', Attendances::ATTENDING)->orderBy('created_at')->first();
        $dates = $enrolment === null
            ? ['from' => $period->starts_on->toDateString(), 'to' => $period->ends_on->toDateString()]
            : PlacementPeriods::datesFor($period, $enrolment->id);

        return [
            'period' => $period,
            'enrolment' => $enrolment,
            'host' => $enrolment === null ? null : $period->hosts->firstWhere('enrolment_id', $enrolment->id),
            'from' => $dates['from'],
            'to' => $dates['to'],
        ];
    }

    /** Whether the signer's part is signed (online or on paper). */
    public static function signedBy(FollowUpPage $page, string $signer): bool
    {
        return $page->{$signer.'_signed_at'} !== null || (bool) $page->{$signer.'_paper'};
    }

    /**
     * A text of the page (the trainee's activities, the tutor's
     * appreciation), trimmed, null when empty.
     *
     * @throws ValidationException
     */
    public static function cleanText(mixed $value, string $field): ?string
    {
        if ($value !== null && ! is_string($value)) {
            throw ValidationException::withMessages([$field => 'Texte invalide.']);
        }
        $value = $value === null ? null : trim($value);
        if ($value !== null && mb_strlen($value) > self::MAX_TEXT) {
            throw ValidationException::withMessages([$field => '5 000 caractères au plus.']);
        }

        return $value === '' ? null : $value;
    }

    /**
     * @return 'upcoming'|'open'|'trainee_signed'|'signed'
     */
    private static function state(?FollowUpPage $page, string $to, string $today): string
    {
        $trainee = $page !== null && self::signedBy($page, self::TRAINEE);

        return match (true) {
            $trainee && self::signedBy($page, self::TUTOR) => 'signed',
            $trainee => 'trainee_signed',
            $today < $to && ! ($page?->hasContent() ?? false) => 'upcoming',
            default => 'open',
        };
    }

    private static function isApprentice(string $dossierId, string $personId): bool
    {
        return (Paperwork::alternanceApprentices([$dossierId])[$dossierId] ?? null) === $personId;
    }
}
