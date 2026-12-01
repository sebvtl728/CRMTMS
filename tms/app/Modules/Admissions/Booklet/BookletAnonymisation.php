<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Sessions\Public\FollowUpBooklets;
use Illuminate\Support\Facades\DB;

/**
 * RGPD of the booklet follow-up. The apprentice anonymised (with his
 * candidature): the texts, observations, visit points, signature drawings,
 * addresses, browsers and frozen names go, the links close and lose their
 * e-mail; the A / ECA / NA marks stay (no personal data). A tutor
 * anonymised: his frozen name, drawing, address and browser and the e-mail
 * of his links go.
 */
final class BookletAnonymisation
{
    public static function forCandidature(string $candidatureId): void
    {
        $months = BookletMonth::query()->where('candidature_id', $candidatureId)->get();
        BookletMonth::query()->where('candidature_id', $candidatureId)->toBase()->update([
            'apprentice_entries' => null, 'observations' => null,
            'apprentice_signature_path' => null, 'apprentice_signer_name' => null, 'apprentice_ip' => null, 'apprentice_agent' => null,
            'tutor_signature_path' => null, 'tutor_signer_name' => null, 'tutor_ip' => null, 'tutor_agent' => null,
            'updated_at' => now(),
        ]);
        self::deleteDrawings($months->pluck('apprentice_signature_path')->merge($months->pluck('tutor_signature_path'))->all());
        BookletVisit::withTrashed()->where('candidature_id', $candidatureId)->toBase()->update(['points' => null, 'updated_at' => now()]);
        BookletLink::query()->where('candidature_id', $candidatureId)->toBase()->update([
            'email' => null, 'signer_name' => null, 'code_hash' => null, 'closed_at' => DB::raw('coalesce(closed_at, now())'), 'updated_at' => now(),
        ]);
    }

    /**
     * The tutors among these people (their links and signatures).
     *
     * @param  list<string>  $personIds
     */
    public static function forTutors(array $personIds): void
    {
        $linkIds = BookletLink::query()->whereIn('person_id', $personIds)->where('signer', BookletLink::TUTOR)->pluck('id')->all();
        if ($linkIds === []) {
            return;
        }
        $months = BookletMonth::query()->whereIn('tutor_link_id', $linkIds)->get();
        BookletMonth::query()->whereIn('tutor_link_id', $linkIds)->toBase()->update([
            'tutor_signature_path' => null, 'tutor_signer_name' => null, 'tutor_ip' => null, 'tutor_agent' => null, 'updated_at' => now(),
        ]);
        self::deleteDrawings($months->pluck('tutor_signature_path')->all());
        BookletLink::query()->whereKey($linkIds)->toBase()->update([
            'email' => null, 'signer_name' => null, 'code_hash' => null, 'closed_at' => DB::raw('coalesce(closed_at, now())'), 'updated_at' => now(),
        ]);
    }

    /**
     * What the apprenticeship booklet still keeps of a candidature and was
     * not taken over by the follow-up booklet (exported there), for the RGPD
     * export.
     *
     * @return array{mois: list<array<string, mixed>>, evaluations: list<array{cote: string, niveau: string}>, visites: list<array{date: string, points: ?string}>}
     */
    public static function export(string $candidatureId): array
    {
        $visits = BookletVisit::query()->where('candidature_id', $candidatureId)->orderBy('visited_on')->get();
        $taken = array_flip(FollowUpBooklets::takenOverVisitIds($visits->pluck('id')->map(fn ($id) => (string) $id)->all()));

        return [
            'mois' => BookletMonth::query()->where('candidature_id', $candidatureId)->whereNull('taken_over_at')->orderBy('month')->orderBy('place')->get()
                ->map(fn (BookletMonth $m) => [
                    'mois' => $m->month->format('Y-m'),
                    'page' => $m->place === BookletMonth::COMPANY ? 'entreprise' : 'centre',
                    'travaux_apprenti' => $m->apprentice_entries,
                    'observations' => $m->observations,
                    'signe_par_apprenti_le' => $m->apprentice_signed_at?->toIso8601String(),
                    'signe_sur_papier_apprenti' => $m->apprentice_paper,
                    'signe_par_tuteur_le' => $m->tutor_signed_at?->toIso8601String(),
                    'signe_sur_papier_tuteur' => $m->tutor_paper,
                    'vise_le' => $m->visa_at?->toIso8601String(),
                ])->values()->all(),
            'evaluations' => BookletEvaluation::query()->where('candidature_id', $candidatureId)->whereNull('taken_over_at')->orderBy('side')->get()
                ->map(fn (BookletEvaluation $e) => ['cote' => $e->side === 'centre' ? 'centre' : 'entreprise', 'niveau' => $e->level])->values()->all(),
            'visites' => $visits->reject(fn (BookletVisit $v) => isset($taken[$v->id]))
                ->map(fn (BookletVisit $v) => ['date' => $v->visited_on->toDateString(), 'points' => $v->points])->values()->all(),
        ];
    }

    /**
     * The drawings of rows just cleared, unless a page still shows them (the
     * centre page of the follow-up booklet shares the apprentice's drawing).
     *
     * @param  list<string|null>  $paths
     */
    private static function deleteDrawings(array $paths): void
    {
        FollowUpBooklets::deleteUnusedDrawings($paths);
    }

    /**
     * Of these paths, those an apprenticeship booklet page still shows.
     *
     * @param  list<string>  $paths
     * @return list<string>
     */
    public static function drawingsInUse(array $paths): array
    {
        $rows = BookletMonth::query()->where(fn ($q) => $q->whereIn('apprentice_signature_path', $paths)->orWhereIn('tutor_signature_path', $paths))
            ->get(['apprentice_signature_path', 'tutor_signature_path']);

        return array_values(array_filter([...$rows->pluck('apprentice_signature_path')->all(), ...$rows->pluck('tutor_signature_path')->all()]));
    }
}
