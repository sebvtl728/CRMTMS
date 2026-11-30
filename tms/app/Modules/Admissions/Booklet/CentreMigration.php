<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Catalogue\Trainings;
use App\Modules\Sessions\Public\FollowUpBooklets;

/**
 * Takes the centre part of the apprenticeship booklets over into the
 * follow-up booklet of Sessions (spec 2026-11-30 § 6, `tms:booklets:migrate`):
 * centre pages (what the apprentice typed and signed, the trainer's
 * observations and visa) and centre marks of the grid, by the dossier and
 * the person of the candidature. Idempotent (the most recently updated row
 * wins, nothing duplicated, no signature lost). A candidature without dossier
 * keeps its rows here (read only) and is reported; an anonymised one is left
 * out. The trainings of the
 * booklets taken over get « Livret de suivi », so that their centre part
 * keeps showing.
 */
class CentreMigration
{
    public function __construct(private readonly Trainings $trainings) {}

    /**
     * @return array{pages: int, marks: int, ticked: int, without_dossier: list<array{number: string, pages: int, marks: int}>}
     */
    public function run(): array
    {
        $out = ['pages' => 0, 'marks' => 0, 'ticked' => 0, 'without_dossier' => []];
        $trainingIds = [];

        $ids = AlternanceContract::query()->pluck('candidature_id')
            ->merge(BookletMonth::query()->where('place', BookletMonth::CENTRE)->distinct()->pluck('candidature_id'))
            ->merge(BookletEvaluation::query()->where('side', BookletGrid::CENTRE)->distinct()->pluck('candidature_id'))
            ->unique()->values()->all();

        foreach (array_chunk($ids, 200) as $chunk) {
            // An anonymised candidature is left out: its booklet is wiped already (drawings deleted).
            foreach (Candidature::query()->whereIn('id', $chunk)->whereNull('anonymised_at')->orderBy('id')->get() as $candidature) {
                $done = $this->candidature($candidature);
                if ($done === null) {
                    continue;
                }
                if ($candidature->dossier_id === null) {
                    $out['without_dossier'][] = ['number' => (string) $candidature->number, ...$done];

                    continue;
                }
                $out['pages'] += $done['pages'];
                $out['marks'] += $done['marks'];
                $trainingIds = [...$trainingIds, ...array_filter([$candidature->training_id]),
                    ...FollowUpBooklets::trainingIds($candidature->dossier_id, $candidature->person_id)];
            }
        }
        $out['ticked'] = $this->trainings->enableFollowUpBooklet(array_values(array_unique($trainingIds)));

        return $out;
    }

    /**
     * The centre rows of one candidature taken over (rows written), or, without
     * dossier, those left in place (null when it has none).
     *
     * @return array{pages: int, marks: int}|null
     */
    public function candidature(Candidature $candidature): ?array
    {
        $pages = BookletMonth::query()->where('candidature_id', $candidature->id)->where('place', BookletMonth::CENTRE)->orderBy('month')->get();
        $marks = BookletEvaluation::query()->where('candidature_id', $candidature->id)->where('side', BookletGrid::CENTRE)->get();
        if ($candidature->dossier_id === null) {
            return $pages->isEmpty() && $marks->isEmpty() ? null : ['pages' => $pages->count(), 'marks' => $marks->count()];
        }

        return FollowUpBooklets::importCentre(
            $candidature->dossier_id,
            $candidature->person_id,
            $pages->map(fn (BookletMonth $m) => [
                'month' => $m->month->toDateString(),
                'entries' => $m->apprentice_entries,
                'observations' => $m->observations,
                'trainee_signed_at' => $m->apprentice_signed_at,
                'trainee_signature_path' => $m->apprentice_signature_path,
                'trainee_signer_name' => $m->apprentice_signer_name,
                'trainee_paper' => $m->apprentice_paper,
                'trainee_ip' => $m->apprentice_ip,
                'trainee_agent' => $m->apprentice_agent,
                'trainee_link_id' => $m->apprentice_link_id,
                'visa_by' => $m->visa_by,
                'visa_at' => $m->visa_at,
                'created_by' => $m->getAttribute('created_by'),
                'updated_by' => $m->getAttribute('updated_by'),
                'created_at' => $m->created_at,
                'updated_at' => $m->updated_at,
            ])->values()->all(),
            $marks->map(fn (BookletEvaluation $e) => [
                'skill_key' => $e->skill_key,
                'level' => $e->level,
                'updated_by' => $e->updated_by,
                'created_at' => $e->created_at,
                'updated_at' => $e->updated_at,
            ])->values()->all(),
        );
    }
}
