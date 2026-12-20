<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The competence grid of a follow-up booklet: the grid (Catalogue, three
 * levels, no ids) of the training of the apprentice's contract, else of the
 * person's most recent session in the dossier, with the A / ECA / NA marks
 * of each side asked (centre, company).
 * A skill is keyed by the SHA-256 of its normalised path (activity type |
 * competence | skill), as in the apprenticeship booklet: marks on skills
 * later removed from the training are kept, neither shown nor printed, and
 * counted. The placement side is marked per placement period (by the tutor
 * of that placement only): one column per period asked. The centre also marks
 * a whole competence (spec 2026-12-20 « depuis la séance » § 5): typed, never
 * computed from its skills.
 */
final class FollowUpGrid
{
    /** Sides read and written here (placement marks carry a period). */
    public const SIDES = [FollowUpPage::CENTRE, FollowUpPage::COMPANY];

    public function __construct(private readonly Trainings $trainings) {}

    public static function skillKey(string $type, string $competence, string $skill): string
    {
        return hash('sha256', self::norm($type).'|'.self::norm($competence).'|'.self::norm($skill));
    }

    /** The key of a whole competence, marked by the centre; the NUL no title can hold keeps it apart from a skill's. */
    public static function competenceKey(string $type, string $competence): string
    {
        return hash('sha256', "\0".self::norm($type).'|'.self::norm($competence));
    }

    private static function norm(string $title): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $title)));
    }

    /**
     * @param  list<string>  $sides  among SIDES, one column each
     * @param  list<string>  $periods  placement periods: a skill then carries `placement` => [period id => level]
     * @return array{types: list<array{title: string, competences: list<array{key: string, title: string, centre?: ?string, skills: list<array<string, mixed>>}>}>, orphans: int}
     */
    public function tree(string $dossierId, string $personId, array $sides, array $periods = []): array
    {
        $sides = array_values(array_intersect(self::SIDES, $sides));
        $trainingId = $this->trainingIds([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? null;
        $grid = $trainingId === null ? [] : $this->ofTraining($trainingId);

        $marks = [];
        $placement = [];
        if ($trainingId !== null && ($sides !== [] || $periods !== [])) {
            $rows = FollowUpEvaluation::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
                ->where(fn ($q) => $q
                    ->where(fn ($side) => $side->whereNull('placement_period_id')->whereIn('side', $sides))
                    ->orWhere(fn ($side) => $side->where('side', FollowUpPage::PLACEMENT)->whereIn('placement_period_id', $periods)))
                ->get(['skill_key', 'side', 'placement_period_id', 'level']);
            foreach ($rows as $e) {
                if ($e->side === FollowUpPage::PLACEMENT) {
                    $placement[$e->skill_key][(string) $e->placement_period_id] = $e->level;
                } else {
                    $marks[$e->skill_key][$e->side] = $e->level;
                }
            }
        }

        $seen = [];
        $types = [];
        foreach ($grid as $type) {
            $competences = [];
            foreach ($type['competences'] as $cp) {
                $skills = [];
                $seen[$cp['key']] = true;
                foreach ($cp['skills'] as ['key' => $key, 'title' => $title]) {
                    $seen[$key] = true;
                    $row = ['key' => $key, 'title' => $title];
                    foreach ($sides as $side) {
                        $row[$side] = $marks[$key][$side] ?? null;
                    }
                    if ($periods !== []) {
                        $row['placement'] = array_combine($periods, array_map(fn (string $p) => $placement[$key][$p] ?? null, $periods));
                    }
                    $skills[] = $row;
                }
                $competences[] = ['key' => $cp['key'], 'title' => $cp['title'],
                    ...(in_array(FollowUpPage::CENTRE, $sides, true) ? ['centre' => $marks[$cp['key']][FollowUpPage::CENTRE] ?? null] : []),
                    'skills' => $skills];
            }
            $types[] = ['title' => $type['title'], 'competences' => $competences];
        }

        return ['types' => $types, 'orphans' => count(array_diff_key($marks + $placement, $seen))];
    }

    /**
     * Sets (or clears, $level null) the mark of a skill of the current grid
     * on one side; $by null for the tutor (by his link).
     *
     * @throws ValidationException
     */
    public function set(string $dossierId, string $personId, string $key, string $side, ?string $level, ?User $by): void
    {
        if (! in_array($side, self::SIDES, true)) {
            throw ValidationException::withMessages(['side' => 'Côté inconnu.']);
        }
        $this->write($dossierId, $personId, $key, $side, null, $level, $by);
    }

    /**
     * Sets (or clears) the placement mark of a skill for one placement
     * period (the tutor of that placement, by his link).
     *
     * @throws ValidationException
     */
    public function setPlacement(string $dossierId, string $personId, string $periodId, string $key, ?string $level, ?User $by): void
    {
        $this->write($dossierId, $personId, $key, FollowUpPage::PLACEMENT, $periodId, $level, $by);
    }

    /**
     * Sets (or clears) many placement marks of one period at once (the
     * tutor's save, by his link), the grid read once: a skill not in the
     * grid is ignored, so at most one mark per skill of the grid is written.
     *
     * @param  array<string, ?string>  $levels  level (or null) by skill key
     *
     * @throws ValidationException
     */
    public function setPlacementMarks(string $dossierId, string $personId, string $periodId, array $levels): void
    {
        foreach ($levels as $level) {
            self::assertLevel($level);
        }
        $levels = array_intersect_key($levels, array_flip($this->keys($dossierId, $personId, FollowUpPage::PLACEMENT)));
        foreach ($levels as $key => $level) {
            $this->store($dossierId, $personId, (string) $key, FollowUpPage::PLACEMENT, $periodId, $level, null);
        }
    }

    /**
     * @throws ValidationException
     */
    private function write(string $dossierId, string $personId, string $key, string $side, ?string $periodId, ?string $level, ?User $by): void
    {
        self::assertLevel($level);
        if (! in_array($key, $this->keys($dossierId, $personId, $side), true)) {
            throw ValidationException::withMessages(['key' => 'Savoir-faire inconnu.']);
        }
        $this->store($dossierId, $personId, $key, $side, $periodId, $level, $by);
    }

    /**
     * @throws ValidationException
     */
    private static function assertLevel(?string $level): void
    {
        if ($level !== null && ! in_array($level, FollowUpEvaluation::LEVELS, true)) {
            throw ValidationException::withMessages(['level' => 'Choisissez A, ECA ou NA.']);
        }
    }

    private function store(string $dossierId, string $personId, string $key, string $side, ?string $periodId, ?string $level, ?User $by): void
    {
        $existing = FollowUpEvaluation::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('skill_key', $key)->where('side', $side)
            ->when($periodId === null, fn ($q) => $q->whereNull('placement_period_id'), fn ($q) => $q->where('placement_period_id', $periodId))->first();
        if ($level === null) {
            $existing?->delete();

            return;
        }
        if ($existing === null) {
            FollowUpEvaluation::query()->create([
                'dossier_id' => $dossierId, 'person_id' => $personId, 'skill_key' => $key, 'side' => $side,
                'placement_period_id' => $periodId, 'level' => $level, 'updated_by' => $by?->id,
            ]);
        } elseif ($existing->level !== $level) {
            $existing->update(['level' => $level, 'updated_by' => $by?->id]);
        }
    }

    /**
     * What may be marked on a side: the skills, and the competences for the centre.
     *
     * @return list<string>
     */
    private function keys(string $dossierId, string $personId, string $side): array
    {
        $keys = [];
        foreach ($this->tree($dossierId, $personId, [])['types'] as $type) {
            foreach ($type['competences'] as $cp) {
                $keys = [...$keys, ...($side === FollowUpPage::CENTRE ? [$cp['key']] : []), ...array_column($cp['skills'], 'key')];
            }
        }

        return $keys;
    }

    /**
     * The training whose grid each parcours shows: for the apprentice of an
     * alternance dossier, the training of his contract (the grid of the
     * apprenticeship booklet, same keys on both screens); otherwise the
     * training of the person's most recent live enrolment in the dossier (by
     * the start of its session), else of his most recent enrolment: saved
     * marks stay visible (§ 11 bis 3). In a fixed number of queries.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, string> training id by 'dossier|person'
     */
    private function trainingIds(array $pairs): array
    {
        $pairs = array_values(array_filter($pairs, fn (array $p) => Str::isUuid($p['dossier_id']) && Str::isUuid($p['person_id'])));
        if ($pairs === []) {
            return [];
        }
        $out = [];
        $contracts = Paperwork::alternanceMany(array_column($pairs, 'dossier_id'));
        foreach ($pairs as $p) {
            $contract = $contracts[$p['dossier_id']] ?? null;
            if (($contract['apprentice_person_id'] ?? null) === $p['person_id'] && is_string($contract['training_id'] ?? null)) {
                $out[BookletProfile::key($p['dossier_id'], $p['person_id'])] = $contract['training_id'];
            }
        }
        $left = array_values(array_filter($pairs, fn (array $p) => ! isset($out[BookletProfile::key($p['dossier_id'], $p['person_id'])])));
        if ($left === []) {
            return $out;
        }
        $enrolments = Enrolment::query()->whereIn('dossier_id', array_unique(array_column($left, 'dossier_id')))
            ->whereIn('person_id', array_unique(array_column($left, 'person_id')))->get(['dossier_id', 'person_id', 'training_session_id', 'status']);
        $sessions = TrainingSession::withTrashed()->whereIn('id', $enrolments->pluck('training_session_id')->unique()->all())
            ->whereNotNull('training_id')->get(['id', 'training_id', 'starts_on'])->keyBy('id');
        $best = [];
        foreach ($enrolments as $e) {
            $session = $sessions->get($e->training_session_id);
            $key = BookletProfile::key($e->dossier_id, $e->person_id);
            if ($session === null || isset($out[$key])) {
                continue;
            }
            // Live enrolments first, then the latest session.
            $rank = [in_array($e->status->value, Attendances::ATTENDING, true) ? 1 : 0, $session->starts_on->toDateString(), $session->id];
            if (! isset($best[$key]) || $rank > $best[$key][0]) {
                $best[$key] = [$rank, (string) $session->training_id];
            }
        }

        return $out + array_map(fn (array $b) => $b[1], $best);
    }

    /**
     * The keys a mark may be given to in the grid of each parcours, the
     * competence then its skills (the séance screen: who has the competence).
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, array<string, true>> by 'dossier|person'
     */
    public function keysMany(array $pairs): array
    {
        $trainings = $this->trainingIds($pairs);
        $keys = [];
        foreach (array_unique($trainings) as $id) {
            $keys[$id] = [];
            foreach ($this->ofTraining($id) as $type) {
                foreach ($type['competences'] as $cp) {
                    $keys[$id] += array_fill_keys([$cp['key'], ...array_column($cp['skills'], 'key')], true);
                }
            }
        }

        return array_map(fn (string $id) => $keys[$id], $trainings);
    }

    /**
     * The centre marks of many parcours, in one query.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, array<string, string>> level by key, by 'dossier|person'
     */
    public function marksMany(array $pairs): array
    {
        $out = [];
        foreach (FollowUpEvaluation::query()->whereIn('dossier_id', array_unique(array_column($pairs, 'dossier_id')))
            ->whereIn('person_id', array_unique(array_column($pairs, 'person_id')))
            ->where('side', FollowUpPage::CENTRE)->get(['dossier_id', 'person_id', 'skill_key', 'level']) as $mark) {
            $out[BookletProfile::key($mark->dossier_id, $mark->person_id)][$mark->skill_key] = $mark->level;
        }

        return $out;
    }

    /**
     * The grid of a training with the key of each competence and skill.
     *
     * @return list<array{title: string, competences: list<array{key: string, title: string, skills: list<array{key: string, title: string}>}>}>
     */
    public function ofTraining(string $trainingId): array
    {
        return array_map(fn (array $type): array => [
            'title' => $type['title'],
            'competences' => array_map(fn (array $cp): array => [
                'key' => self::competenceKey($type['title'], $cp['title']),
                'title' => $cp['title'],
                'skills' => array_map(fn (string $skill): array => ['key' => self::skillKey($type['title'], $cp['title'], $skill), 'title' => $skill], $cp['skills']),
            ], $type['competences']),
        ], $this->trainings->competences($trainingId));
    }
}
