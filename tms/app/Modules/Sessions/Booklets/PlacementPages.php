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
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }
        $pages = FollowUpPage::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('part', FollowUpPage::PLACEMENT)->get()->keyBy('placement_period_id');
        $typed = $pages->filter(fn (FollowUpPage $p) => $p->hasContent())->keys()->all();
        $apprentice = self::isApprentice($dossierId, $personId);
        $live = $apprentice ? [] : (BookletProfile::liveEnrolmentsMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? []);
        $liveSessions = array_values(array_unique(array_map(fn (Enrolment $e) => $e->training_session_id, $live)));

        $periods = PlacementPeriod::query()->with('hosts')
            ->where(fn ($q) => $q->whereIn('training_session_id', $liveSessions)->orWhereIn('id', $typed))
            ->get();
        if ($periods->isEmpty()) {
            return [];
        }
        // The enrolment of each session: a live one first, else any (a typed page of a cancelled enrolment).
        $enrolments = Enrolment::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->whereIn('training_session_id', $periods->pluck('training_session_id')->unique()->all())
            ->orderBy('created_at')->get();
        $liveIds = array_flip(array_map(fn (Enrolment $e) => $e->id, $live));
        $bySession = [];
        foreach ($enrolments as $e) {
            $current = $bySession[$e->training_session_id] ?? null;
            if ($current === null || (! isset($liveIds[$current->id]) && isset($liveIds[$e->id]))) {
                $bySession[$e->training_session_id] = $e;
            }
        }

        $hosts = [];
        foreach ($periods as $period) {
            $enrolment = $bySession[$period->training_session_id] ?? null;
            $hosts[$period->id] = $enrolment === null ? null : $period->hosts->firstWhere('enrolment_id', $enrolment->id);
        }
        $fiches = app(Fiches::class);
        $organisations = $fiches->organisationLabels(array_values(array_filter(array_map(fn (?PlacementPeriodHost $h) => $h?->organisation_id, $hosts))));
        $tutorIds = array_values(array_filter(array_map(fn (?PlacementPeriodHost $h) => $h?->tutor_person_id, $hosts)));
        $people = $fiches->personLabels($tutorIds);
        $emails = $fiches->personEmails($tutorIds);
        $today = CentrePages::today()->toDateString();

        $rows = $periods->map(function (PlacementPeriod $period) use ($bySession, $hosts, $organisations, $people, $emails, $pages, $today): array {
            $enrolment = $bySession[$period->training_session_id] ?? null;
            $dates = $enrolment === null
                ? ['from' => $period->starts_on->toDateString(), 'to' => $period->ends_on->toDateString()]
                : PlacementPeriods::datesFor($period, $enrolment->id);
            $host = $hosts[$period->id];
            $organisation = $host?->organisation_id === null ? null : ($organisations[$host->organisation_id] ?? null);
            /** @var FollowUpPage|null $page */
            $page = $pages->get($period->id);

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

        return $rows;
    }

    /**
     * The page of a listed period, created empty under the lock of the
     * dossier; never for the apprentice of the dossier (409).
     */
    public static function page(string $periodId, string $dossierId, string $personId): FollowUpPage
    {
        if (self::isApprentice($dossierId, $personId)) {
            throw new UserFacingHttpException(409, self::APPRENTICE);
        }

        return DB::transaction(function () use ($periodId, $dossierId, $personId): FollowUpPage {
            if (Dossier::query()->whereKey($dossierId)->lockForUpdate()->first() === null) {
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
