<?php

namespace App\Modules\Sessions\Quality;

use App\Modules\Crm\Public\Fiches;
use App\Modules\Qualite\Public\Measures;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Public\Paperwork;

/**
 * Qualiopi measures of the apprenticeship booklet, read on the follow-up
 * booklet (spec 2026-11-30, step 3; same rules as before the switch):
 * indicator 11 (skills evaluated on the centre side, apprentices whose
 * contract runs today), indicator 28 (company pages of the past months
 * signed by the tutor, online or on paper; company visits over 12 months).
 * The apprentices are those of the alternance contracts covering the
 * period (Paperwork::alternanceCovering), dossier out of the trash,
 * apprentice not anonymised.
 */
final class BookletMeasures
{
    public static function register(): void
    {
        Measures::register(11, 'sessions.booklet_skills', fn () => self::skills());
        Measures::register(28, 'sessions.booklet_tutor', fn () => self::tutorPages());
        Measures::register(28, 'sessions.booklet_visits', fn () => self::visits());
    }

    /** @return array<string, mixed> */
    public static function skills(): array
    {
        $grid = app(FollowUpGrid::class);
        $done = 0;
        $total = 0;
        $today = CentrePages::today()->toDateString();
        foreach (self::apprentices($today, $today) as $dossierId => $personId) {
            foreach ($grid->tree($dossierId, $personId, [FollowUpPage::CENTRE])['types'] as $type) {
                foreach ($type['competences'] as $competence) {
                    foreach ($competence['skills'] as $skill) {
                        $total++;
                        $done += $skill[FollowUpPage::CENTRE] === null ? 0 : 1;
                    }
                }
            }
        }

        return [
            'label' => 'Savoir-faire évalués par le centre (apprentis en cours)',
            ...Measures::ratio($done, $total),
            'detail' => 'Grille de compétences du livret d\'apprentissage, colonne centre.',
        ];
    }

    /** @return array<string, mixed> */
    public static function tutorPages(): array
    {
        $current = CentrePages::today()->format('Y-m');
        $today = CentrePages::today()->toDateString();
        $done = 0;
        $total = 0;
        foreach (self::apprentices($today, $today) as $dossierId => $personId) {
            foreach (CompanyPages::months($dossierId, $personId) as $month) {
                if ($month['month'] >= $current) {
                    continue;
                }
                $total++;
                $done += in_array($month['page'][FollowUpLink::TUTOR]['status'], ['signed', 'paper'], true) ? 1 : 0;
            }
        }

        return [
            'label' => 'Pages entreprise des mois écoulés signées par le tuteur (apprentis en cours)',
            ...Measures::ratio($done, $total),
            'detail' => 'Livret d\'apprentissage : signature en ligne ou sur papier.',
        ];
    }

    /** @return array<string, mixed> */
    public static function visits(): array
    {
        $today = CentrePages::today();
        $from = $today->subYear();
        $apprentices = self::apprentices($from->toDateString(), $today->toDateString());
        $visits = $apprentices === [] ? 0 : FollowUpVisit::query()->whereIn('dossier_id', array_keys($apprentices))
            ->where('visited_on', '>=', $from->toDateString())->get(['dossier_id', 'person_id'])
            ->filter(fn (FollowUpVisit $v) => ($apprentices[$v->dossier_id] ?? null) === $v->person_id)->count();
        $count = count($apprentices);

        return [
            'label' => 'Visites en entreprise (12 derniers mois)',
            'value' => $visits.' visite'.($visits > 1 ? 's' : '').' pour '.$count.' apprenti'.($count > 1 ? 's' : ''),
            'tone' => $count === 0 ? 'neutral' : ($visits < $count ? 'warn' : 'ok'),
            'detail' => 'Depuis le '.$from->format('d/m/Y').', apprentis dont le contrat couvre la période.',
        ];
    }

    /**
     * The apprentices of the contracts covering [$from, $to]: dossier ⇒
     * person, dossier out of the trash, apprentice not anonymised.
     *
     * @return array<string, string>
     */
    private static function apprentices(string $from, string $to): array
    {
        $covering = Paperwork::alternanceCovering($from, $to);
        if ($covering === []) {
            return [];
        }
        $live = array_flip(Dossier::query()->whereKey(array_keys($covering))->pluck('id')->map(fn ($id) => (string) $id)->all());
        $anonymised = array_flip(app(Fiches::class)->anonymisedIds(array_values($covering)));
        $out = [];
        foreach ($covering as $dossierId => $personId) {
            if (isset($live[$dossierId]) && ! isset($anonymised[$personId])) {
                $out[(string) $dossierId] = $personId;
            }
        }

        return $out;
    }
}
