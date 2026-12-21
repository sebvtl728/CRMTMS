<?php

namespace App\Modules\Catalogue;

use App\Modules\Catalogue\Rncp\RncpDirectory;
use App\Modules\Core\Documents\PdfRenderingFailed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Public service of the catalogue, the only way other modules (Crm:
 * opportunities, quotes) read trainings. Choices (options, search) offer
 * the active trainings only; find() also returns an inactive one, so that
 * what already uses it keeps showing it.
 */
final class Trainings
{
    /** Morph alias of a training (import rows, history). */
    public const MORPH_ALIAS = 'training';

    /** Right needed to change the catalogue (an import of trainings included). */
    public const MANAGE_PERMISSION = Permissions::MANAGE;

    /** Keys of the values an import gives (see TrainingImport). */
    public const IMPORT_KEYS = TrainingImport::KEYS;

    public function find(string $id): ?TrainingData
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        $training = Training::query()->with('das')->find($id);

        return $training === null ? null : TrainingData::fromModel($training);
    }

    /**
     * Ids of the trainings named by these titles (exact title, case and
     * accents ignored; active or not, out of the trash), keyed by the title
     * as given. Unknown titles are left out.
     *
     * @param  list<string>  $titles
     * @return array<string, string>
     */
    public function idsByTitles(array $titles): array
    {
        if ($titles === []) {
            return [];
        }
        $key = fn (string $t) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', Str::ascii($t))));
        $byKey = [];
        foreach (Training::query()->orderBy('created_at')->get(['id', 'title']) as $training) {
            $byKey[$key($training->title)] ??= $training->id;
        }
        $found = [];
        foreach ($titles as $title) {
            if (isset($byKey[$key($title)])) {
                $found[$title] = $byKey[$key($title)];
            }
        }

        return $found;
    }

    /**
     * Funding modes offered by these trainings (catalogue), keyed by training
     * id; a training that lists none gets an empty list. One query.
     *
     * @param  list<string>  $ids
     * @return array<string, list<string>>
     */
    public function fundingModes(array $ids): array
    {
        $ids = array_values(array_filter($ids, fn (string $id) => Str::isUuid($id)));
        $modes = array_fill_keys($ids, []);
        if ($ids === []) {
            return $modes;
        }
        foreach (Training::query()->whereKey($ids)->with('fundingModes:id')->get(['id']) as $training) {
            $modes[$training->id] = $training->fundingModes->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
        }

        return $modes;
    }

    /**
     * Competence grid of a training (activity types → competences → skills),
     * empty when none or unknown.
     *
     * @return list<array{title: string, competences: list<array{title: string, skills: list<string>}>}>
     */
    public function competences(string $id): array
    {
        $training = Str::isUuid($id) ? Training::query()->find($id) : null;

        return $training === null ? [] : ($training->competences ?? []);
    }

    /**
     * Ids of the trainings (active or not) with the « Livret de suivi »
     * switch, as a subquery for whereIn() (the follow-up booklets of
     * Sessions), never naming the table outside the catalogue.
     */
    public function withFollowUpBooklet(): QueryBuilder
    {
        return Training::query()->where('trainings.follow_up_booklet', true)->select('trainings.id')->toBase();
    }

    /**
     * Ids of the trainings (archived included) whose « Test de
     * positionnement » switch is off, as a subquery for whereIn() (the
     * candidatures of Admissions), never naming the table outside the catalogue.
     */
    public function withoutPositioningTest(): QueryBuilder
    {
        return Training::withTrashed()->where('trainings.positioning_test', false)->select('trainings.id')->toBase();
    }

    /**
     * The trainings among $trainingIds funded by the Région (declared by a
     * module): their candidates' Région answers are compulsory.
     *
     * @param  list<string>  $trainingIds
     * @return list<string>
     */
    public function fundedByRegion(array $trainingIds): array
    {
        return RegionDataTrainings::declaredAmong(array_values(array_filter($trainingIds, fn (string $id) => Str::isUuid($id))));
    }

    /**
     * Whether an information meeting presenting these trainings asks the
     * Région data of the candidates: one of them is ticked « Demander les
     * renseignements Région », or declared by a module (RegionDataTrainings).
     *
     * @param  array<mixed>  $trainingIds
     */
    public function asksRegionData(array $trainingIds): bool
    {
        $ids = array_values(array_unique(array_filter($trainingIds, fn ($id) => is_string($id) && Str::isUuid($id))));
        if ($ids === []) {
            return false;
        }

        return Training::withTrashed()->whereIn('trainings.id', $ids)->where('trainings.asks_region_data', true)->exists()
            || RegionDataTrainings::declares($ids);
    }

    /**
     * Ticks « Livret de suivi » on these trainings (active or not, archived
     * included), audited one by one; returns how many were changed.
     *
     * @param  list<string>  $ids
     */
    public function enableFollowUpBooklet(array $ids): int
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id) => Str::isUuid($id))));
        $changed = 0;
        foreach (Training::withTrashed()->whereIn('trainings.id', $ids)->where('trainings.follow_up_booklet', false)->get() as $training) {
            $training->update(['follow_up_booklet' => true]);
            $changed++;
        }

        return $changed;
    }

    /**
     * Ticks or unticks « Livret de suivi » on a training out of the trash
     * (audited); false for an unknown one.
     */
    public function setFollowUpBooklet(string $id, bool $on): bool
    {
        $training = Str::isUuid($id) ? Training::query()->find($id) : null;
        if ($training === null) {
            return false;
        }
        if ($training->follow_up_booklet !== $on) {
            $training->update(['follow_up_booklet' => $on]);
        }

        return true;
    }

    /**
     * The trainings of these ids (active or not, as find()), keyed by id;
     * unknown ids are left out. One query, for lists and exports.
     *
     * @param  list<string>  $ids
     * @return array<string, TrainingData>
     */
    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return Training::query()->with('das')->whereIn('trainings.id', $ids)->get()
            ->mapWithKeys(fn (Training $t) => [$t->id => TrainingData::fromModel($t)])->all();
    }

    /**
     * Active trainings whose code or title holds every word of $q
     * (accent-insensitive), optionally in one DAS.
     *
     * @return list<TrainingData>
     */
    public function search(string $q, ?string $dasId, int $limit = 20): array
    {
        if ($dasId !== null && ! Str::isUuid($dasId)) {
            return [];
        }

        $query = TrainingListQuery::search(self::active(), mb_substr(trim($q), 0, 100))
            ->when($dasId, fn (Builder $b, string $id) => $b->where('trainings.das_id', $id))
            ->limit(max(1, min($limit, 100)));

        return self::data($query);
    }

    /**
     * Every active training, by title (select options).
     *
     * @return list<TrainingData>
     */
    public function options(): array
    {
        return self::data(self::active());
    }

    /**
     * The modules of a training, in order. Durations as stored decimals
     * (« 7.00 »); an unknown training has none.
     *
     * @return list<array{id: string, title: string, duration_hours: ?string, modality_id: ?string, content: ?string, position: int, family_id: ?string, family: ?string}>
     */
    public function modules(string $trainingId): array
    {
        if (! Str::isUuid($trainingId)) {
            return [];
        }

        return TrainingModule::query()->with('family')->where('training_id', $trainingId)->orderBy('position')->orderBy('id')->get()
            ->map(fn (TrainingModule $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'duration_hours' => $m->duration_hours,
                'modality_id' => $m->modality_id,
                'content' => $m->content,
                'position' => $m->position,
                'family_id' => $m->family_id,
                'family' => $m->family?->label,
            ])->values()->all();
    }

    /**
     * The programme PDF of a training (current sheet), null when unknown or in the trash.
     *
     * @throws PdfRenderingFailed
     */
    public function programme(string $trainingId): ?string
    {
        $training = Str::isUuid($trainingId) ? Training::query()->find($trainingId) : null;

        return $training === null ? null : app(TrainingProgramme::class)->pdf($training);
    }

    /**
     * What the programme of a training still lacks (« objectifs »,
     * « contenu »), null when the training is unknown or in the trash.
     *
     * @return list<string>|null
     */
    public function programmeGaps(string $trainingId): ?array
    {
        $training = Str::isUuid($trainingId) ? Training::query()->find($trainingId) : null;
        if ($training === null) {
            return null;
        }
        $objectives = array_filter($training->objectives ?? [], fn ($o) => trim((string) $o) !== '');
        $content = trim((string) $training->description) !== '' || TrainingModule::query()->where('training_id', $training->id)->exists();

        return array_values(array_filter([$objectives === [] ? 'objectifs' : null, $content ? null : 'contenu']));
    }

    /**
     * The programme PDF of a training (current sheet) without any duration,
     * for documents that carry their own hours (quotes), and without the
     * modules they hide; null when unknown.
     *
     * @param  list<string>  $hiddenModules
     *
     * @throws PdfRenderingFailed
     */
    public function programmeWithoutHours(string $trainingId, array $hiddenModules = []): ?string
    {
        $training = Str::isUuid($trainingId) ? Training::query()->find($trainingId) : null;

        return $training === null ? null : app(TrainingProgramme::class)->pdf($training, withHours: false, hiddenModules: $hiddenModules);
    }

    /**
     * The RNCP then RS certification of these trainings, ready to print
     * (« RNCP38430 - Commis de cuisine », the code alone when the directory
     * does not know it), keyed by training; those without code are left out.
     *
     * @param  list<string>  $trainingIds
     * @return array<string, list<string>>
     */
    public function certifications(array $trainingIds): array
    {
        $ids = array_values(array_unique(array_filter($trainingIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }
        $codes = [];
        foreach (Training::query()->whereKey($ids)->get(['id', 'rncp_code', 'rs_code']) as $training) {
            $codes[$training->id] = array_values(array_filter([$training->rncp_code, $training->rs_code]));
        }
        $codes = array_filter($codes);
        $titles = app(RncpDirectory::class)->titles(array_merge(...array_values($codes)));

        return array_map(fn (array $list) => array_map(
            fn (string $code) => isset($titles[$code]) ? "{$code} - {$titles[$code]}" : $code,
            $list,
        ), $codes);
    }

    /**
     * Id, title and duration (stored decimal or null) of the modules of
     * these trainings, in order, keyed by training (one query; trainings
     * without module are left out). For lists and forms (quote lines).
     *
     * @param  list<string>  $trainingIds
     * @return array<string, list<array{id: string, title: string, duration_hours: ?string}>>
     */
    public function moduleSummaries(array $trainingIds): array
    {
        $ids = array_values(array_unique(array_filter($trainingIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (TrainingModule::query()->whereIn('training_id', $ids)->orderBy('position')->orderBy('id')->get(['id', 'training_id', 'title', 'duration_hours']) as $m) {
            $out[$m->training_id][] = ['id' => $m->id, 'title' => $m->title, 'duration_hours' => $m->duration_hours];
        }

        return $out;
    }

    /**
     * Durations of the modules of these trainings, keyed by training (one
     * query; trainings without module are left out). Stored decimals.
     *
     * @param  list<string>  $trainingIds
     * @return array<string, list<?string>>
     */
    public function moduleDurations(array $trainingIds): array
    {
        $ids = array_values(array_filter($trainingIds, fn (string $id) => Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (TrainingModule::query()->whereIn('training_id', $ids)->orderBy('position')->orderBy('id')->get(['training_id', 'duration_hours']) as $m) {
            $out[$m->training_id][] = $m->duration_hours;
        }

        return $out;
    }

    // ------------------------------------------------------------ import

    /**
     * The training (not deleted) holding this identifier of another software.
     */
    public function findBySource(string $sourceSystem, string $sourceId): ?TrainingData
    {
        $training = TrainingImport::bySource($sourceSystem, $sourceId);

        return $training === null ? null : TrainingData::fromModel($training);
    }

    /**
     * The training (not deleted, active or not) of this code, case-insensitive.
     */
    public function findByCode(string $code): ?TrainingData
    {
        $training = TrainingImport::byCode($code);

        return $training === null ? null : TrainingData::fromModel($training);
    }

    /**
     * French messages per key (IMPORT_KEYS) for these import values, checked
     * against the training $existingId (null: a creation, title and DAS
     * required, the code free).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, list<string>>
     */
    public function importErrors(array $values, ?string $existingId): array
    {
        $current = $existingId === null || ! Str::isUuid($existingId) ? null : Training::query()->find($existingId);

        return TrainingImport::errors(TrainingImport::normalise($values), $current);
    }

    /**
     * Creates or updates (same source identifier, else same code) the
     * training of these import values; absent keys are left as they are.
     *
     * @param  array<string, mixed>  $values  keys of IMPORT_KEYS
     *
     * @throws ValidationException (French messages) on an invalid value
     */
    public function upsertFromImport(array $values, ?string $sourceSystem, ?string $sourceId): TrainingData
    {
        $training = TrainingImport::upsert($values, $sourceSystem, $sourceId);

        return TrainingData::fromModel($training->load('das'));
    }

    /**
     * Sends to the trash a training an import created (its undo); refused
     * (false) when it is used (TrainingUsage) or already deleted.
     */
    public function deleteImported(string $id): bool
    {
        return Str::isUuid($id) && TrainingImport::delete($id);
    }

    /**
     * @return Builder<Training>
     */
    private static function active(): Builder
    {
        return Training::query()->where('trainings.is_active', true);
    }

    /**
     * @param  Builder<Training>  $query
     * @return list<TrainingData>
     */
    private static function data(Builder $query): array
    {
        return $query->with('das')->orderBy('trainings.title')->orderBy('trainings.id')->get()
            ->map(fn (Training $t) => TrainingData::fromModel($t))->values()->all();
    }
}
