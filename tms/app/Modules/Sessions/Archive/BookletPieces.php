<?php

namespace App\Modules\Sessions\Archive;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Months;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CentrePdf;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Booklets\PlacementPdf;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;

/**
 * Pieces of the archive drawn from the booklets of the trainees: follow-up
 * and apprenticeship booklets, placements. For who reaches these booklets.
 */
final class BookletPieces
{
    private const FOLLOW_UP = ['booklets', 'Évaluations et livrets de suivi', '07-livrets'];

    private const PLACEMENTS = ['placements', 'Stages', '08-stages', [28]];

    /** @return list<ArchiveFamily> */
    public static function for(string $sessionId, User $viewer): array
    {
        $session = TrainingSession::query()->findOrFail($sessionId);
        $pairs = [];
        foreach (Paperwork::sessionTrainees($sessionId) as $t) {
            $pairs[BookletProfile::key($t['dossier_id'], $t['person_id'])] = ['dossier_id' => $t['dossier_id'], 'person_id' => $t['person_id']];
        }
        $profiles = BookletProfile::forMany(array_values($pairs));
        $followed = array_filter($pairs, fn (string $k) => $profiles[$k]['centre'] || $profiles[$k]['company'], ARRAY_FILTER_USE_KEY);
        $periods = PlacementPeriod::query()->where('training_session_id', $sessionId)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $placed = $periods === [] ? [] : array_filter($pairs, fn (string $k) => $profiles[$k]['placement'], ARRAY_FILTER_USE_KEY);

        $reached = self::reached($viewer, $followed + $placed);

        return [
            self::followUp($session, $followed, array_intersect_key($followed, $reached), $profiles),
            self::placements($periods, $placed, array_intersect_key($placed, $reached)),
        ];
    }

    /**
     * @param  array<string, array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, bool> the keys the viewer reaches
     */
    private static function reached(User $viewer, array $pairs): array
    {
        if ($pairs === []) {
            return [];
        }

        return BookletAccess::parcours($viewer)
            ->whereIn('enrolments.dossier_id', array_values(array_unique(array_column($pairs, 'dossier_id'))))
            ->whereIn('enrolments.person_id', array_values(array_unique(array_column($pairs, 'person_id'))))
            ->get()->mapWithKeys(fn ($e) => [BookletProfile::key((string) $e->dossier_id, (string) $e->person_id) => true])->all();
    }

    /**
     * @param  array<string, array{dossier_id: string, person_id: string}>  $expected
     * @param  array<string, array{dossier_id: string, person_id: string}>  $pairs  those reached
     * @param  array<string, array{centre: bool, company: bool, placement: bool}>  $profiles
     */
    private static function followUp(TrainingSession $session, array $expected, array $pairs, array $profiles): ArchiveFamily
    {
        [$key, $title, $folder] = self::FOLLOW_UP;
        $company = array_filter($expected, fn (string $k) => $profiles[$k]['company'], ARRAY_FILTER_USE_KEY) !== [];
        $indicators = $company ? [10, 11, 13] : [10, 11];
        if ($expected !== [] && $pairs === []) {
            return ArchiveFamily::hidden($key, $title, $folder, $indicators);
        }
        // Up to the last month of the session included, once it is over.
        $last = min($session->ends_on->toDateString(), TrainingSession::today()->toDateString());
        $before = Months::key(Months::of($last)->addMonthNoOverflow());
        $centrePending = CentrePages::pendingMany(array_values($pairs), $before);
        $companyPending = CompanyPages::unvisaedBeforeMany(array_values(array_filter($pairs, fn (string $k) => $profiles[$k]['company'], ARRAY_FILTER_USE_KEY)), $before);
        $done = count(array_filter(array_keys($pairs), fn (string $k) => ($centrePending[$k] ?? 0) === 0 && ($companyPending[$k] ?? 0) === 0));
        $total = count($pairs);

        return new ArchiveFamily($key, $title, $folder, $indicators,
            // A booklet with pages to sign exists all the same.
            $total > 0 && $done === 0 ? ArchiveFamily::PARTIAL : ArchiveFamily::progress($done, $total),
            $total === 0 ? 'Pas de livret de suivi pour cette formation.'
                : "{$done} livret".($done > 1 ? 's' : '').' visé'.($done > 1 ? 's' : '')." jusqu'au bout sur {$total}.".self::unseen(count($expected) - $total),
            '/livrets?session='.$session->id,
            $total === 0 ? null : function () use ($pairs, $profiles): array {
                $names = app(Fiches::class)->personLabels(array_column($pairs, 'person_id'));
                $openings = FollowUpBooklet::query()->whereIn('dossier_id', array_column($pairs, 'dossier_id'))->whereIn('person_id', array_column($pairs, 'person_id'))
                    ->get()->keyBy(fn (FollowUpBooklet $b) => BookletProfile::key($b->dossier_id, $b->person_id));
                $files = [];
                foreach ($pairs as $k => $p) {
                    $name = $names[$p['person_id']]['label'] ?? 'Stagiaire';
                    // The booklet of an apprentice prints its centre pages too.
                    $files[] = $profiles[$k]['company']
                        ? ArchiveFile::generated("{$name} - Livret d'apprentissage.pdf", fn (): string => app(CompanyPdf::class)->render($p['dossier_id'], $p['person_id'])['pdf'])
                        : ArchiveFile::generated("{$name} - Livret de suivi.pdf", fn (): string => app(CentrePdf::class)->pdf($p['dossier_id'], $p['person_id']));
                    $archives = $openings->get($k)->archives ?? [];
                    if ($archives !== []) {
                        $latest = $archives[count($archives) - 1];
                        $files[] = ArchiveFile::stored("{$name} - Ouverture du livret signée.pdf", $latest['path'], $latest['sha256']);
                    }
                }

                return $files;
            },
        );
    }

    /**
     * @param  list<string>  $periods
     * @param  array<string, array{dossier_id: string, person_id: string}>  $expected
     * @param  array<string, array{dossier_id: string, person_id: string}>  $pairs  those reached
     */
    private static function placements(array $periods, array $expected, array $pairs): ArchiveFamily
    {
        if ($expected !== [] && $pairs === []) {
            return ArchiveFamily::hidden(...self::PLACEMENTS);
        }
        $signed = 0;
        $total = 0;
        $hostless = 0;
        foreach (PlacementPages::ofMany(array_values($pairs)) as $rows) {
            foreach ($rows as $row) {
                if (! in_array($row['period_id'], $periods, true)) {
                    continue;
                }
                $total++;
                $signed += $row['state'] === 'signed' ? 1 : 0;
                $hostless += $row['host'] === null ? 1 : 0;
            }
        }

        return new ArchiveFamily(...[...self::PLACEMENTS,
            $total > 0 && $signed === 0 && $hostless < $total ? ArchiveFamily::PARTIAL : ArchiveFamily::progress($signed, $total),
            $total === 0 ? 'Pas de période de stage.'
                : "{$signed} livret".($signed > 1 ? 's' : '').' de stage signé'.($signed > 1 ? 's' : '')." sur {$total}".($hostless > 0 ? " ; {$hostless} sans entreprise d'accueil" : '').'.'.self::unseen(count($expected) - count($pairs)),
            '?etape=planning#placements',
            $total === 0 ? null : function () use ($pairs): array {
                $names = app(Fiches::class)->personLabels(array_column($pairs, 'person_id'));

                return array_values(array_map(fn (array $p) => ArchiveFile::generated(($names[$p['person_id']]['label'] ?? 'Stagiaire').' - Livret de stage.pdf',
                    fn (): string => app(PlacementPdf::class)->pdf($p['dossier_id'], $p['person_id'])), $pairs));
            },
        ]);
    }

    private static function unseen(int $n): string
    {
        return $n === 0 ? '' : " {$n} non visible".($n > 1 ? 's' : '').' avec vos droits.';
    }
}
