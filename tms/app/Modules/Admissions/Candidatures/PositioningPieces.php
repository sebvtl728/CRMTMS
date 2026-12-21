<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\OnlineTests\OnlineAttempt;
use App\Modules\Admissions\OnlineTests\OnlineAttemptPdf;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Support\Collection;

/**
 * The positioning tests of the trainees of a session in its archive
 * (Sessions\Public\ArchivePieces), drawn from the candidatures the viewer
 * may see.
 */
final class PositioningPieces
{
    private const FAMILY = ['positioning', 'Positionnement', '04-positionnement', [8]];

    /** @return list<ArchiveFamily> */
    public static function for(string $sessionId, User $viewer): array
    {
        $trainees = Paperwork::sessionTrainees($sessionId);
        $trainingId = SessionLookup::many([$sessionId])[$sessionId]['training_id'] ?? null;
        // As PositioningRequirement: the training decides, unless the candidature says otherwise.
        $byTraining = $trainingId === null || ! app(Trainings::class)->withoutPositioningTest()->where('id', $trainingId)->exists();
        $all = $trainees === [] ? collect() : Candidature::query()->whereIn('dossier_id', array_column($trainees, 'dossier_id'))->whereIn('person_id', array_column($trainees, 'person_id'))
            ->orderBy('created_at')->get()->keyBy(fn (Candidature $c) => $c->dossier_id.'|'.$c->person_id);
        $visible = $all->isEmpty() ? collect() : AdmissionsVisibility::candidatures(Candidature::query(), $viewer)->whereKey($all->pluck('id')->all())->pluck('id')->flip();

        $expected = collect();
        $unseen = 0;
        $without = 0;
        foreach (collect($trainees)->unique(fn (array $t) => $t['dossier_id'].'|'.$t['person_id']) as $t) {
            $candidature = $all->get($t['dossier_id'].'|'.$t['person_id']);
            if (! ($candidature->positioning_required ?? $byTraining)) {
                continue;
            }
            match (true) {
                $candidature === null => $without++,
                ! $visible->has($candidature->id) => $unseen++,
                default => $expected->push($candidature),
            };
        }
        if ($expected->isEmpty()) {
            return [match (true) {
                $unseen > 0 => ArchiveFamily::hidden(...self::FAMILY),
                $without > 0 => new ArchiveFamily(...[...self::FAMILY, ArchiveFamily::OUTSIDE, 'Stagiaires sans candidature : positionnement à joindre à la main.']),
                default => new ArchiveFamily(...[...self::FAMILY, ArchiveFamily::NA, $trainees === [] ? 'Aucun stagiaire inscrit.' : 'Formation sans test de positionnement.']),
            }];
        }

        $ids = $expected->pluck('id')->all();
        $files = CandidatureFile::query()->whereIn('candidature_id', $ids)->where('kind', 'positioning')->orderBy('created_at')->orderBy('id')->get();
        $attempts = OnlineAttempt::query()->whereIn('candidature_id', $ids)->whereNotNull('submitted_at')->orderBy('submitted_at')->get();
        $proved = $files->pluck('candidature_id')->merge($attempts->pluck('candidature_id'))->flip();
        $done = $expected->filter(fn (Candidature $c) => $proved->has($c->id))->count();
        // Received on paper, never attached: said, never counted as a piece.
        $paper = $expected->filter(fn (Candidature $c) => ! $proved->has($c->id) && $c->positioning_received_on !== null)->count();
        $total = $expected->count() + $without;
        $missing = $expected->first(fn (Candidature $c) => ! $proved->has($c->id));

        return [new ArchiveFamily(...[...self::FAMILY,
            $done === 0 && $paper > 0 ? ArchiveFamily::PARTIAL : ArchiveFamily::progress($done, $total),
            implode(' ; ', array_filter([
                "{$done} test".($done > 1 ? 's' : '')." sur {$total}",
                $paper > 0 ? "{$paper} reçu".($paper > 1 ? 's' : '').' sans fichier joint' : null,
                $without > 0 ? "{$without} stagiaire".($without > 1 ? 's' : '').' sans candidature' : null,
                $unseen > 0 ? "{$unseen} non visible".($unseen > 1 ? 's' : '').' avec vos droits' : null,
            ])).'.',
            $missing === null ? null : '/admissions/candidatures/'.$missing->id,
            $done === 0 ? null : fn (): array => self::files($expected, $files, $attempts),
        ])];
    }

    /**
     * @param  Collection<int, Candidature>  $candidatures
     * @param  Collection<int, CandidatureFile>  $files
     * @param  Collection<int, OnlineAttempt>  $attempts
     * @return list<ArchiveFile>
     */
    private static function files(Collection $candidatures, Collection $files, Collection $attempts): array
    {
        $names = app(Fiches::class)->personLabels($candidatures->pluck('person_id')->unique()->values()->all());
        $byId = $candidatures->keyBy('id');
        $name = fn (string $candidatureId): string => $names[$byId[$candidatureId]->person_id]['label'] ?? 'Stagiaire';

        return [
            ...$files->map(fn (CandidatureFile $f) => ArchiveFile::stored($name($f->candidature_id).' - Test de positionnement.'.pathinfo($f->path, PATHINFO_EXTENSION), $f->path, $f->sha256))->all(),
            ...$attempts->map(fn (OnlineAttempt $a) => ArchiveFile::generated($name($a->candidature_id).' - Test en ligne.pdf',
                fn (): string => app(OnlineAttemptPdf::class)->render($byId[$a->candidature_id], $a)))->all(),
        ];
    }
}
