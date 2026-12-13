<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Core\Users\User;
use App\Modules\Sessions\Amounts;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierLine;
use App\Modules\Sessions\Dossiers\DossierStatus;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Fundings\Funding;
use App\Modules\Sessions\Fundings\FundingStatus;
use App\Modules\Sessions\Fundings\FundingWriter;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\SessionsVisibility;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Public service funding the trainees of a session by one funder in one
 * go (Marches: « Financer les stagiaires par ce marché »).
 *
 *  - unfunded(): the trainees of the session (enrolled or confirmed, in a
 *    dossier neither cancelled nor in the trash) that no funding of the
 *    funder (refused ones aside) covers yet, as funding targets: one per
 *    enrolment on a line priced per trainee, one per line priced for the
 *    group (only when none of its trainees of the session is covered);
 *    the dossiers $by may not update (sessions.dossiers.update and its
 *    scope) are left out and counted apart;
 *  - create(): one funding per target through FundingWriter (lock of the
 *    dossier, validation): the caller's transaction makes it all or nothing;
 *  - lastFundingType(): the funding type of the latest funding of a funder
 *    (the default of a new one: « Inscrire des particuliers » on a market).
 *
 * @phpstan-type Target array{dossier_id: string, dossier_line_id: ?string, enrolment_id: ?string, enrolment_ids: list<string>, planned_minutes: int}
 */
final class SessionFundings
{
    /**
     * @return array{targets: list<Target>, out_of_reach: int} out_of_reach: trainees of dossiers $by may not update
     */
    public static function unfunded(string $sessionId, string $funderOrganisationId, User $by): array
    {
        if (! Str::isUuid($sessionId)) {
            return ['targets' => [], 'out_of_reach' => 0];
        }
        $enrolments = Enrolment::query()->with('line:id,pricing_mode')
            ->where('training_session_id', $sessionId)
            ->whereIn('status', [EnrolmentStatus::Enrolled->value, EnrolmentStatus::Confirmed->value])
            ->whereHas('dossier', fn ($q) => $q->where('status', '<>', DossierStatus::Cancelled->value))
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'dossier_id', 'dossier_line_id', 'training_session_id', 'status', 'planned_hours']);
        if ($enrolments->isEmpty()) {
            return ['targets' => [], 'out_of_reach' => 0];
        }

        $fundings = Funding::query()->whereIn('dossier_id', $enrolments->pluck('dossier_id')->unique()->values()->all())
            ->where('funder_organisation_id', $funderOrganisationId)->where('status', '<>', FundingStatus::Refused->value)->pluck('id')->all();
        $covered = [];
        foreach (Billing::fundingCoverage($fundings) as $coverage) {
            foreach ($coverage['enrolments'] as $e) {
                $covered[$e['id']] = true;
            }
        }
        $open = $enrolments->reject(fn (Enrolment $e) => isset($covered[$e->id]));

        $dossiers = Dossier::query()->whereKey($open->pluck('dossier_id')->unique()->values()->all())->get()->keyBy('id');
        $reachable = $dossiers->filter(fn (Dossier $d) => SessionsVisibility::allows($by, Permissions::DOSSIERS_UPDATE, $d));
        $outOfReach = $open->reject(fn (Enrolment $e) => $reachable->has($e->dossier_id))->count();
        $open = $open->filter(fn (Enrolment $e) => $reachable->has($e->dossier_id));

        $planned = RealisedHours::forEnrolments($open->pluck('id')->all());
        $minutes = fn (string $id): int => $planned[$id]['enrolment_planned_minutes'] ?? 0;

        $targets = [];
        foreach ($open as $enrolment) {
            if ($enrolment->line?->pricing_mode === DossierLine::PER_TRAINEE) {
                $targets[] = ['dossier_id' => $enrolment->dossier_id, 'dossier_line_id' => null, 'enrolment_id' => $enrolment->id,
                    'enrolment_ids' => [$enrolment->id], 'planned_minutes' => $minutes($enrolment->id)];
            }
        }
        // A line priced for the group is funded as a whole, once, when none of its trainees here is covered yet.
        $groups = $enrolments->filter(fn (Enrolment $e) => $e->line?->pricing_mode !== DossierLine::PER_TRAINEE)->groupBy('dossier_line_id');
        foreach ($groups as $lineId => $lineEnrolments) {
            $first = $lineEnrolments->first();
            if ($lineId === '' || $first === null || ! $reachable->has($first->dossier_id)
                || $lineEnrolments->contains(fn (Enrolment $e) => isset($covered[$e->id]))) {
                continue;
            }
            $ids = $lineEnrolments->pluck('id')->values()->all();
            $targets[] = ['dossier_id' => $first->dossier_id, 'dossier_line_id' => (string) $lineId, 'enrolment_id' => null,
                'enrolment_ids' => $ids, 'planned_minutes' => array_sum(array_map($minutes, $ids))];
        }

        return ['targets' => $targets, 'out_of_reach' => $outOfReach];
    }

    /**
     * One agreed funding of $funderOrganisationId per target, paid directly
     * to the organisme. Run it in a transaction.
     *
     * @param  list<array{dossier_id: string, dossier_line_id: ?string, enrolment_id: ?string, amount_cents: int}>  $targets
     * @param  array{funding_type_id: mixed, agreement_number: mixed}  $common
     * @return list<string> the ids of the fundings, in the order of $targets
     *
     * @throws ValidationException
     */
    public static function create(array $targets, string $funderOrganisationId, array $common): array
    {
        $writer = app(FundingWriter::class);
        $ids = [];
        foreach ($targets as $target) {
            $ids[] = $writer->create(Dossier::query()->findOrFail($target['dossier_id']), [
                'funder_organisation_id' => $funderOrganisationId,
                'funder_person_id' => null,
                'funding_type_id' => $common['funding_type_id'],
                'target' => $target['enrolment_id'] !== null ? 'enrolment' : 'line',
                'dossier_line_id' => $target['dossier_line_id'],
                'enrolment_id' => $target['enrolment_id'],
                'amount' => Amounts::decimal($target['amount_cents']),
                'status' => FundingStatus::Agreed->value,
                'agreement_number' => $common['agreement_number'],
                'pays_directly' => true,
            ])->id;
        }

        return $ids;
    }

    /** The funding type of the latest funding of $funderOrganisationId, null when it never funded. */
    public static function lastFundingType(string $funderOrganisationId): ?string
    {
        if (! Str::isUuid($funderOrganisationId)) {
            return null;
        }
        $type = Funding::query()->where('funder_organisation_id', $funderOrganisationId)->whereNotNull('funding_type_id')
            ->orderByDesc('created_at')->orderByDesc('id')->value('funding_type_id');

        return is_string($type) ? $type : null;
    }
}
