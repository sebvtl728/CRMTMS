<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Todo\SessionsTodo;
use Carbon\CarbonImmutable;

/** The openings to deal with: « À traiter » and the list of booklets. In a fixed number of queries. */
final class OpeningAlerts
{
    /**
     * The booklets the user follows whose opening was sent and is not
     * visaed 30 days after the start of the contract (of a trainee: after
     * its first sending, while he still has the booklet), and those with an
     * error reported by a signer; never an apprentice in the trash or
     * anonymised.
     *
     * @return array{late: array<string, true>, notes: array<string, true>} by BookletProfile::key
     */
    public static function of(User $user): array
    {
        $out = ['late' => [], 'notes' => []];
        $noted = Commitment::query()->whereNotNull('note')->distinct()->pluck('booklet_id')->flip();
        $booklets = FollowUpBooklet::query()->where(fn ($q) => $q->whereNull('visa_at')->orWhereIn('id', $noted->keys()->all()))
            ->get(['id', 'dossier_id', 'person_id', 'kind', 'visa_at']);
        if ($booklets->isEmpty()) {
            return $out;
        }
        $dossierIds = $booklets->pluck('dossier_id')->unique()->values()->all();
        $allowed = BookletAccess::parcours($user)->whereIn('enrolments.dossier_id', $dossierIds)->get(['enrolments.dossier_id', 'enrolments.person_id'])
            ->mapWithKeys(fn (Enrolment $e) => [BookletProfile::key($e->dossier_id, $e->person_id) => true])->all();
        $personIds = $booklets->pluck('person_id')->unique()->values()->all();
        $fiches = app(Fiches::class);
        $people = $fiches->personLabels($personIds);
        $anonymised = array_flip($fiches->anonymisedIds($personIds));
        $contracts = Paperwork::alternanceMany($dossierIds);
        $centre = $booklets->filter(fn (FollowUpBooklet $b) => $b->kind === BookletKind::Centre);
        $live = BookletProfile::centreEnrolmentsMany($centre->map(fn (FollowUpBooklet $b) => ['dossier_id' => $b->dossier_id, 'person_id' => $b->person_id])->values()->all());
        $sent = $centre->isEmpty() ? collect() : Commitment::query()->whereIn('booklet_id', $centre->modelKeys())->whereNotNull('first_sent_at')
            ->groupBy('booklet_id')->selectRaw('booklet_id, min(first_sent_at) as sent')->toBase()->pluck('sent', 'booklet_id');
        $signed = $centre->isEmpty() ? collect() : Commitment::query()->whereIn('booklet_id', $centre->modelKeys())->whereNotNull('signed_at')->distinct()->pluck('booklet_id')->flip();
        $before = CentrePages::today()->subDays(SessionsTodo::VISA_AFTER_DAYS)->toDateString();
        foreach ($booklets as $b) {
            $key = BookletProfile::key($b->dossier_id, $b->person_id);
            $contract = $contracts[$b->dossier_id] ?? null;
            if (! isset($allowed[$key]) || ($people[$b->person_id]['trashed'] ?? true) || isset($anonymised[$b->person_id])
                || ($b->kind === BookletKind::Centre ? ! isset($live[$key]) : $contract === null)) {
                continue;
            }
            // Sent, not signed, then a contract of alternance: no longer his opening (OpeningParties::kind).
            if ($b->kind === BookletKind::Centre && ! $signed->has($b->id) && ($contract['apprentice_person_id'] ?? null) === $b->person_id) {
                continue;
            }
            $since = match (true) {
                $b->kind === BookletKind::Alternance => $contract['starts_on'] ?? null,
                isset($sent[$b->id]) => CarbonImmutable::parse($sent[$b->id])->setTimezone('Europe/Paris')->toDateString(),
                default => null,
            };
            if ($b->visa_at === null && $since !== null && $since <= $before) {
                $out['late'][$key] = true;
            }
            if ($noted->has($b->id)) {
                $out['notes'][$key] = true;
            }
        }

        return $out;
    }

    /**
     * Where the opening of each booklet is; nothing for those not begun.
     *
     * @param  list<string>  $dossierIds
     * @return array<string, 'pending'|'visaed'> by BookletProfile::key
     */
    public static function statuses(array $dossierIds): array
    {
        return FollowUpBooklet::query()->whereIn('dossier_id', $dossierIds)->get(['dossier_id', 'person_id', 'visa_at'])
            ->mapWithKeys(fn (FollowUpBooklet $b) => [BookletProfile::key($b->dossier_id, $b->person_id) => $b->visa_at === null ? 'pending' : 'visaed'])->all();
    }
}
