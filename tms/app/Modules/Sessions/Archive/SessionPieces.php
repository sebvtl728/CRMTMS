<?php

namespace App\Modules\Sessions\Archive;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Qualite\Public\SessionComplaints;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\SeanceRows;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Sessions\TrainingSession;
use RuntimeException;

/** Pieces of the archive about the session as a whole: programme, trainers, complaints. */
final class SessionPieces
{
    /** @return list<ArchiveFamily> */
    public static function for(string $sessionId, User $viewer): array
    {
        $session = TrainingSession::query()->findOrFail($sessionId);

        return [self::programme($session, $viewer), self::trainers($session), self::complaints($session, $viewer)];
    }

    /** The programme is public information: no right beyond the session's. */
    private static function programme(TrainingSession $session, User $viewer): ArchiveFamily
    {
        $gaps = app(Trainings::class)->programmeGaps($session->training_id);

        return new ArchiveFamily('programme', 'Programme', '01-programme', [5, 6],
            match (true) {
                $gaps === null => ArchiveFamily::MISSING,
                $gaps !== [] => ArchiveFamily::PARTIAL,
                default => ArchiveFamily::PRESENT,
            },
            match (true) {
                $gaps === null => 'La fiche de la formation est introuvable.',
                $gaps !== [] => 'À compléter sur la fiche de la formation : '.implode(', ', $gaps).'.',
                default => 'Programme de la fiche de la formation.',
            },
            $gaps !== null && $viewer->can('catalogue.view') ? '/catalogue/'.$session->training_id : null,
            $gaps === null ? null : fn (): array => [ArchiveFile::generated('Programme de formation.pdf',
                fn (): string => app(Trainings::class)->programme($session->training_id) ?? throw new RuntimeException('Training gone.'))],
        );
    }

    /**
     * Who trained: named in the summary. Their CVs and diplomas are not kept
     * in Octopus-ERP, and the summary says so.
     */
    private static function trainers(TrainingSession $session): ArchiveFamily
    {
        $count = count(self::trainerNames($session->id));

        return new ArchiveFamily('trainers', 'Formateurs', '12-formateurs', [21],
            $count === 0 ? ArchiveFamily::MISSING : ArchiveFamily::OUTSIDE,
            $count === 0 ? 'Aucun formateur au planning.' : 'CV et diplômes non gérés dans Octopus : à joindre à la main.',
            '?etape=planning#seances',
        );
    }

    /** @return list<string> the trainers of the séances (cancelled ones aside), by name */
    public static function trainerNames(string $sessionId): array
    {
        $ids = Seance::query()->where('training_session_id', $sessionId)->where('status', '<>', Seance::CANCELLED)
            ->whereNotNull('trainer_id')->distinct()->pluck('trainer_id')->map(fn ($id) => (string) $id)->all();
        $names = array_values(SeanceRows::trainerLabels($ids));
        sort($names, SORT_STRING | SORT_FLAG_CASE);

        return $names;
    }

    private static function complaints(TrainingSession $session, User $viewer): ArchiveFamily
    {
        $counts = SessionComplaints::counts($session->id, $viewer);
        if ($counts === null) {
            return ArchiveFamily::hidden('complaints', 'Réclamations', '13-reclamations', [31]);
        }
        ['total' => $total, 'closed' => $closed] = $counts;

        return new ArchiveFamily('complaints', 'Réclamations', '13-reclamations', [31],
            // An open complaint is there all the same: to finish, never missing.
            $total > 0 && $closed < $total ? ArchiveFamily::PARTIAL : ArchiveFamily::progress($closed, $total),
            $total === 0 ? 'Aucune réclamation liée à cette session.' : "{$closed} sur {$total} close".($closed > 1 ? 's' : '').'.',
            '/qualite/reclamations',
            $total === 0 ? null : fn (): array => [ArchiveFile::generated('Réclamations de la session.pdf', fn (): string => SessionComplaints::pdf($session->id))],
        );
    }
}
