<?php

namespace App\Modules\Sessions\Archive;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\AttendanceProof;
use App\Modules\Sessions\Attendance\AttendanceSheetScan;
use App\Modules\Sessions\Attendance\Months;
use App\Modules\Sessions\Attendance\Signing\SignedSheet;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use Illuminate\Support\Collection;

/**
 * Pieces of the archive drawn from the attendance: signed sheets (and paper
 * scans) month by month, proofs of the justified absences. For who manages
 * the attendance of the whole session, never on « Ses séances ».
 */
final class AttendancePieces
{
    /** @return list<ArchiveFamily> */
    public static function for(string $sessionId, User $viewer): array
    {
        $session = TrainingSession::query()->findOrFail($sessionId);
        if (! self::reaches($viewer, $session)) {
            return [
                ArchiveFamily::hidden('attendance', 'Émargement', '05-emargement', [12]),
                ArchiveFamily::hidden('absences', 'Justificatifs d\'absence', '06-absences', [12]),
            ];
        }
        $seances = Seance::query()->where('training_session_id', $sessionId)->where('status', Seance::PLANNED)
            ->where('date', '<=', TrainingSession::today()->toDateString())->orderBy('date')->orderBy('starts_at')->orderBy('id')->get(['id', 'date']);

        return [self::sheets($session, $seances), self::absences($session, $seances)];
    }

    public static function reaches(User $viewer, TrainingSession $session): bool
    {
        return Scopes::of($viewer, Permissions::ATTENDANCE_MANAGE) !== AccessScope::Trainer
            && SessionsVisibility::allows($viewer, Permissions::ATTENDANCE_MANAGE, $session);
    }

    /**
     * A month is complete once closed, with its signed sheet or a paper scan
     * for each of its séances.
     *
     * @param  Collection<int, Seance>  $seances
     */
    private static function sheets(TrainingSession $session, Collection $seances): ArchiveFamily
    {
        /** @var Collection<string, SignedSheet> $sheets the last version of each month */
        $sheets = SignedSheet::query()->where('training_session_id', $session->id)->orderBy('created_at')->orderBy('id')->get()
            ->keyBy(fn (SignedSheet $s) => Months::key($s->month));
        $scans = AttendanceSheetScan::query()->where('training_session_id', $session->id)->orderBy('date')->orderBy('created_at')->orderBy('id')->get();
        $scanned = $scans->whereNotNull('seance_id')->pluck('seance_id')->flip();
        $days = $scans->whereNull('seance_id')->map(fn (AttendanceSheetScan $s) => $s->date->toDateString())->flip();
        $closed = AttendanceClosure::query()->where('training_session_id', $session->id)->whereNotNull('closed_at')->pluck('month')
            ->map(fn ($m) => Months::key($m))->flip();

        $months = $seances->groupBy(fn (Seance $s) => Months::key($s->date));
        $signed = $months->filter(fn (Collection $rows, string $month) => $sheets->has($month)
            || $rows->every(fn (Seance $s) => $scanned->has($s->id) || $days->has($s->date->toDateString())));
        $complete = $signed->keys()->filter(fn (string $month) => $closed->has($month))->count();
        $total = $months->count();
        $unsigned = $total - $signed->count();
        $open = $months->keys()->reject(fn (string $month) => $closed->has($month))->count();

        $state = ArchiveFamily::progress($complete, $total);
        // Something is there already: a month to close, or a sheet to generate.
        if ($state === ArchiveFamily::MISSING && ($sheets->isNotEmpty() || $scans->isNotEmpty())) {
            $state = ArchiveFamily::PARTIAL;
        }

        return new ArchiveFamily('attendance', 'Émargement', '05-emargement', [12], $state,
            match (true) {
                $total === 0 => 'Aucune séance passée.',
                $complete === $total => "{$total} mois clôturé".($total > 1 ? 's' : '').', feuilles signées.',
                default => implode(' ; ', array_filter([
                    $unsigned > 0 ? "{$unsigned} mois sans feuille signée" : null,
                    $open > 0 ? "{$open} mois à clôturer" : null,
                ])).'.',
            },
            '?etape=suivi#closures',
            $sheets->isEmpty() && $scans->isEmpty() ? null : fn (): array => [
                ...$sheets->map(fn (SignedSheet $s) => ArchiveFile::stored('Feuille signée '.Months::key($s->month).'.pdf', $s->path, $s->pdf_sha256))->values()->all(),
                ...$scans->map(fn (AttendanceSheetScan $s) => ArchiveFile::stored('Feuille papier '.$s->date->toDateString().'.'.pathinfo($s->path, PATHINFO_EXTENSION), $s->path))->values()->all(),
            ],
        );
    }

    /**
     * A justified absence calls for its proof. The proofs may hold health
     * data: joined only when the user asks for it.
     *
     * @param  Collection<int, Seance>  $seances
     */
    private static function absences(TrainingSession $session, Collection $seances): ArchiveFamily
    {
        $ids = $seances->pluck('id')->all();
        $excused = Attendance::query()->whereIn('seance_id', $ids)->where('status', Attendance::EXCUSED)->get(['seance_id', 'enrolment_id'])
            ->map(fn (Attendance $a) => $a->seance_id.'|'.$a->enrolment_id);
        $proofs = AttendanceProof::query()->whereIn('seance_id', $ids)->orderBy('created_at')->orderBy('id')->get();
        $proved = $proofs->map(fn (AttendanceProof $p) => $p->seance_id.'|'.$p->enrolment_id)->flip();
        $done = $excused->filter(fn (string $key) => $proved->has($key))->count();
        $total = $excused->count();
        $state = $total === 0 && $proofs->isNotEmpty() ? ArchiveFamily::PRESENT : ArchiveFamily::progress($done, $total);

        return new ArchiveFamily('absences', 'Justificatifs d\'absence', '06-absences', [12], $state,
            match (true) {
                $total === 0 && $proofs->isEmpty() => 'Aucune absence justifiée.',
                $total === 0 => $proofs->count().' justificatif'.($proofs->count() > 1 ? 's' : '').' déposé'.($proofs->count() > 1 ? 's' : '').'.',
                default => "{$done} absence".($done > 1 ? 's' : '').' justifiée'.($done > 1 ? 's' : '')." sur {$total} avec son justificatif.",
            },
            '?etape=suivi',
            $proofs->isEmpty() ? null : function () use ($proofs, $seances): array {
                $people = Enrolment::query()->whereKey($proofs->pluck('enrolment_id')->unique()->all())->pluck('person_id', 'id');
                $names = app(Fiches::class)->personLabels($people->unique()->map(fn ($id) => (string) $id)->values()->all());
                $dates = $seances->mapWithKeys(fn (Seance $s) => [$s->id => $s->date->toDateString()]);

                return $proofs->map(fn (AttendanceProof $p) => ArchiveFile::stored(
                    ($names[$people[$p->enrolment_id] ?? '']['label'] ?? 'Stagiaire').' - '.$dates[$p->seance_id].'.'.pathinfo($p->path, PATHINFO_EXTENSION), $p->path))->values()->all();
            },
            sensitive: true,
        );
    }
}
