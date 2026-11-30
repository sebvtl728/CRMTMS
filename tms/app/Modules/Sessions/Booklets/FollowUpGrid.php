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
 * counted. The placement side (per period) comes with the placement pages.
 */
final class FollowUpGrid
{
    /** Sides read and written here (placement marks carry a period). */
    public const SIDES = [FollowUpPage::CENTRE, FollowUpPage::COMPANY];

    public function __construct(private readonly Trainings $trainings) {}

    public static function skillKey(string $type, string $competence, string $skill): string
    {
        $norm = fn (string $s): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));

        return hash('sha256', $norm($type).'|'.$norm($competence).'|'.$norm($skill));
    }

    /**
     * @param  list<string>  $sides  among SIDES, one column each
     * @return array{types: list<array{title: string, competences: list<array{title: string, skills: list<array<string, ?string>>}>}>, orphans: int}
     */
    public function tree(string $dossierId, string $personId, array $sides): array
    {
        $sides = array_values(array_intersect(self::SIDES, $sides));
        $trainingId = $this->trainingId($dossierId, $personId);
        $grid = $trainingId === null ? [] : $this->trainings->competences($trainingId);

        $marks = [];
        if ($trainingId !== null && $sides !== []) {
            $rows = FollowUpEvaluation::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
                ->whereNull('placement_period_id')->whereIn('side', $sides)->get(['skill_key', 'side', 'level']);
            foreach ($rows as $e) {
                $marks[$e->skill_key][$e->side] = $e->level;
            }
        }

        $seen = [];
        $types = [];
        foreach ($grid as $type) {
            $competences = [];
            foreach ($type['competences'] as $cp) {
                $skills = [];
                foreach ($cp['skills'] as $skill) {
                    $key = self::skillKey($type['title'], $cp['title'], $skill);
                    $seen[$key] = true;
                    $row = ['key' => $key, 'title' => $skill];
                    foreach ($sides as $side) {
                        $row[$side] = $marks[$key][$side] ?? null;
                    }
                    $skills[] = $row;
                }
                $competences[] = ['title' => $cp['title'], 'skills' => $skills];
            }
            $types[] = ['title' => $type['title'], 'competences' => $competences];
        }

        return ['types' => $types, 'orphans' => count(array_diff_key($marks, $seen))];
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
        if ($level !== null && ! in_array($level, FollowUpEvaluation::LEVELS, true)) {
            throw ValidationException::withMessages(['level' => 'Choisissez A, ECA ou NA.']);
        }
        if (! in_array($key, $this->keys($dossierId, $personId), true)) {
            throw ValidationException::withMessages(['key' => 'Savoir-faire inconnu.']);
        }

        $existing = FollowUpEvaluation::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('skill_key', $key)->where('side', $side)->whereNull('placement_period_id')->first();
        if ($level === null) {
            $existing?->delete();

            return;
        }
        if ($existing === null) {
            FollowUpEvaluation::query()->create([
                'dossier_id' => $dossierId, 'person_id' => $personId, 'skill_key' => $key, 'side' => $side,
                'level' => $level, 'updated_by' => $by?->id,
            ]);
        } elseif ($existing->level !== $level) {
            $existing->update(['level' => $level, 'updated_by' => $by?->id]);
        }
    }

    /**
     * For the apprentice of an alternance dossier, the training of his
     * contract (the grid of the apprenticeship booklet, same keys on both
     * screens); otherwise the training of the person's most recent live
     * enrolment in the dossier (by the start of its session), else of his
     * most recent enrolment.
     */
    private function trainingId(string $dossierId, string $personId): ?string
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return null;
        }
        $contract = Paperwork::alternance($dossierId);
        if (($contract['apprentice_person_id'] ?? null) === $personId && is_string($contract['training_id'] ?? null)) {
            return $contract['training_id'];
        }

        // Live enrolments first; without any, the most recent one of any status: saved marks stay visible (§ 11 bis 3).
        foreach ([Attendances::ATTENDING, null] as $statuses) {
            $id = TrainingSession::withTrashed()
                ->whereIn('id', Enrolment::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
                    ->when($statuses !== null, fn ($q) => $q->whereIn('status', $statuses))->select('training_session_id'))
                ->orderByDesc('starts_on')->orderByDesc('id')->value('training_id');
            if (is_string($id)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function keys(string $dossierId, string $personId): array
    {
        $keys = [];
        foreach ($this->tree($dossierId, $personId, [])['types'] as $type) {
            foreach ($type['competences'] as $cp) {
                foreach ($cp['skills'] as $skill) {
                    $keys[] = (string) $skill['key'];
                }
            }
        }

        return $keys;
    }
}
