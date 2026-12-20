<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Todo\SessionsTodo;

/** The openings to deal with: « À traiter » and the list of booklets. In a fixed number of queries. */
final class OpeningAlerts
{
    /**
     * The booklets the user follows whose opening was sent and is not
     * visaed 30 days after the start of the contract, and those with an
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
            ->get(['id', 'dossier_id', 'person_id', 'visa_at']);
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
        $before = CentrePages::today()->subDays(SessionsTodo::VISA_AFTER_DAYS)->toDateString();
        foreach ($booklets as $b) {
            $key = BookletProfile::key($b->dossier_id, $b->person_id);
            $contract = $contracts[$b->dossier_id] ?? null;
            if (! isset($allowed[$key]) || ($people[$b->person_id]['trashed'] ?? true) || isset($anonymised[$b->person_id]) || $contract === null) {
                continue;
            }
            if ($b->visa_at === null && ($contract['starts_on'] ?? null) !== null && $contract['starts_on'] <= $before) {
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
