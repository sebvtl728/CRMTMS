<?php

namespace App\Modules\Sessions\Sessions;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\AcceptedQuotes;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierLine;
use App\Modules\Sessions\SessionsVisibility;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

/**
 * « Créer une session pour ce dossier » (enrolment dialog of a dossier): the
 * dossier and its training line asked by `?dossier=&line=` (form) or
 * `from_dossier` / `from_line` (save), resolved in the scope of
 * sessions.dossiers.view (404 otherwise, like the Route::bind), never from
 * values of the URL; the prefill is read from the dossier itself.
 */
final class SessionFromDossier
{
    /**
     * Null when no dossier is asked; 404 for a dossier out of reach,
     * cancelled or trashed, or a line not a training line of it.
     *
     * @return array{dossier: Dossier, line: DossierLine}|null
     */
    public static function resolve(User $user, mixed $dossierId, mixed $lineId): ?array
    {
        if ($dossierId === null || $dossierId === '') {
            return null;
        }
        $dossier = is_string($dossierId) && Str::isUuid($dossierId)
            ? SessionsVisibility::dossiers(Dossier::query(), $user)->find($dossierId)
            : null;
        $line = $dossier === null || $dossier->isCancelled() || ! is_string($lineId) || ! Str::isUuid($lineId) ? null
            : $dossier->lines()->whereKey($lineId)->where('kind', DossierLine::TRAINING)->first();
        if ($dossier === null || $line === null) {
            throw (new ModelNotFoundException)->setModel(Dossier::class, [is_string($dossierId) ? $dossierId : '']);
        }

        return ['dossier' => $dossier, 'line' => $line];
    }

    /**
     * Defaults of the session form: the training of the line (its DAS
     * follows), intra for the contracting entreprise (inter for a
     * particulier), the estimated dates of the quote line it comes from,
     * the places when the line counts trainees.
     *
     * @return array{training_id: ?string, kind: string, organisation: array{id: string, label: string}|null, starts_on: ?string, ends_on: ?string, capacity: ?int, dossier: array{id: string, line_id: string, number: string, das_id: ?string}}
     */
    public static function defaults(Dossier $dossier, DossierLine $line): array
    {
        $organisation = $dossier->account_organisation_id === null ? null : app(Fiches::class)->organisation($dossier->account_organisation_id);
        $dates = self::quoteDates($dossier, $line);
        $quantity = (float) $line->quantity;
        $training = $line->training_id === null ? null : app(Trainings::class)->find($line->training_id);

        return [
            'training_id' => $line->training_id,
            'kind' => $organisation === null ? SessionKind::Inter->value : SessionKind::Intra->value,
            'organisation' => $organisation,
            'starts_on' => $dates['starts_on'] ?? null,
            'ends_on' => $dates['ends_on'] ?? null,
            'capacity' => $line->unit === 'stagiaire' && $quantity >= 1 && $quantity <= 1000 && floor($quantity) === $quantity ? (int) $quantity : null,
            'dossier' => ['id' => $dossier->id, 'line_id' => $line->id, 'number' => $dossier->number, 'das_id' => $training->das_id ?? $line->das_id],
        ];
    }

    /**
     * The dates of the quote line at the position of $line, when it is
     * still the same training (a dossier edited since may have moved it).
     *
     * @return array{starts_on: ?string, ends_on: ?string}|null
     */
    private static function quoteDates(Dossier $dossier, DossierLine $line): ?array
    {
        if ($dossier->quote_id === null) {
            return null;
        }
        $quoteLine = app(AcceptedQuotes::class)->sessionDates($dossier->quote_id)[$line->position] ?? null;

        return $quoteLine === null || $quoteLine['training_id'] !== $line->training_id ? null
            : ['starts_on' => $quoteLine['starts_on'], 'ends_on' => $quoteLine['ends_on']];
    }
}
