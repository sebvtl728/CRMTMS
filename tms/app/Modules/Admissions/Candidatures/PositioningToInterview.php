<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Admissions\OnlineTests\OnlineReview;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * « Enregistrer » of the « Test de positionnement » card once the test is
 * back: saves the card, then moves the candidature on to « Entretien »
 * (CandidatureTransitions). Needs the reception date and every written
 * answer of the online test graded; nothing is saved otherwise. A
 * candidature already at the interview or further, or out of the path,
 * keeps its stage.
 */
final class PositioningToInterview
{
    public function __construct(private readonly CandidatureWriter $writer, private readonly CandidatureTransitions $transitions) {}

    /**
     * @param  array<string, mixed>  $data
     * @return bool whether the candidature moved to « Entretien »
     */
    public function save(Candidature $candidature, array $data, User $by): bool
    {
        $received = $data['positioning_received_on'] ?? null;
        if (! is_string($received) || trim($received) === '') {
            throw ValidationException::withMessages(['positioning_received_on' => 'Indiquez la date de réception du test.']);
        }
        $pending = OnlineReview::pendingFor($candidature);
        if ($pending > 0) {
            throw ValidationException::withMessages(['positioning_received_on' => "Corrigez d'abord les réponses rédigées du test en ligne ({$pending} à noter)."]);
        }

        return DB::transaction(function () use ($candidature, $data, $by): bool {
            $this->writer->update($candidature, $data, $by);
            $rank = $candidature->status->rank();
            if ($rank === null || $rank >= CandidatureStatus::Interview->rank()) {
                return false;
            }
            $this->transitions->move($candidature, CandidatureStatus::Interview, $by);

            return true;
        });
    }
}
