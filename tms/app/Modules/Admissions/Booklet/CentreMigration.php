<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Catalogue\Trainings;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Takes the centre part of the apprenticeship booklets over into the
 * follow-up booklet of Sessions (spec 2026-11-30 § 6, `tms:booklets:migrate`,
 * run at every update): centre pages (what the apprentice typed and signed,
 * the trainer's observations and visa) and centre marks of the grid, by the
 * dossier and the person of the candidature. One shot per old row: a row
 * taken over gets `taken_over_at` in the same transaction and is never read
 * again, so a later edit in the follow-up booklet (a visa removed, a week
 * cleared, a mark cleared) is never undone. On that first take-over a page
 * already in the base is merged (the most recently updated row wins, no week,
 * visa or signature lost). A candidature without dossier keeps its rows here
 * (read only) and is reported at each run until it has one; an anonymised
 * one is left out. The trainings of the booklets taken over for the first
 * time get « Livret de suivi », so that their centre part keeps showing; a
 * later run never ticks again what the organisme unticked.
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

        $ids = self::pending(BookletMonth::query()->where('place', BookletMonth::CENTRE))->distinct()->pluck('candidature_id')
            ->merge(self::pending(BookletEvaluation::query()->where('side', BookletGrid::CENTRE))->distinct()->pluck('candidature_id'))
            ->unique()->values()->all();

        foreach (array_chunk($ids, 200) as $chunk) {
            // An anonymised candidature is left out: its booklet is wiped already (drawings deleted).
            foreach (Candidature::query()->whereIn('id', $chunk)->whereNull('anonymised_at')->orderBy('id')->get() as $candidature) {
                $done = $this->candidature($candidature);
                if ($done === null) {
                    continue;
                }
                if ($candidature->dossier_id === null) {
                    $out['without_dossier'][] = ['number' => (string) $candidature->number, 'pages' => $done['pages'], 'marks' => $done['marks']];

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
     * The centre rows of one candidature not taken over yet, taken over now
     * (rows written in the base) and stamped; without dossier, those left in
     * place, untouched. Null when it has none.
     *
     * @return array{pages: int, marks: int}|null
     */
    public function candidature(Candidature $candidature): ?array
    {
        $pages = self::pending(BookletMonth::query()->where('candidature_id', $candidature->id)->where('place', BookletMonth::CENTRE))->orderBy('month')->get();
        $marks = self::pending(BookletEvaluation::query()->where('candidature_id', $candidature->id)->where('side', BookletGrid::CENTRE))->get();
        if ($pages->isEmpty() && $marks->isEmpty()) {
            return null;
        }
        if ($candidature->dossier_id === null) {
            return ['pages' => $pages->count(), 'marks' => $marks->count()];
        }

        return DB::transaction(function () use ($candidature, $pages, $marks): array {
            $written = FollowUpBooklets::importCentre(
                (string) $candidature->dossier_id,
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
            // Stamped without the models (a centre row is never saved through them any more), updated_at kept.
            BookletMonth::query()->whereKey($pages->modelKeys())->toBase()->update(['taken_over_at' => now()]);
            BookletEvaluation::query()->whereKey($marks->modelKeys())->toBase()->update(['taken_over_at' => now()]);

            return $written;
        });
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private static function pending(Builder $query): Builder
    {
        return $query->whereNull('taken_over_at');
    }
}
