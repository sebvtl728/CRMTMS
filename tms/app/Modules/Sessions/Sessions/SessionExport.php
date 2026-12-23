<?php

namespace App\Modules\Sessions\Sessions;

use App\Modules\Core\Exports\ExportCell;
use App\Modules\Core\Exports\ExportResource;
use App\Modules\Core\Exports\PrefetchesRows;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * CSV export of the sessions list (same query, so same filters and scope).
 * The labels (training, entreprise, DAS, modality, effective state) come from
 * SessionRows for each chunk, and the trainees holding a place from one
 * grouped query (prefetch()): no query per row. Needs an exporter that
 * honours PrefetchesRows (CsvExporter).
 */
final class SessionExport implements ExportResource, PrefetchesRows
{
    /** @var array<string, array<string, mixed>> */
    private array $rows = [];

    /** @var array<string, int> */
    private array $enrolled = [];

    private ?CarbonImmutable $today = null;

    public function fileName(): string
    {
        return 'sessions';
    }

    public function sheetName(): string
    {
        return 'Sessions';
    }

    public function columns(): array
    {
        return [
            'number' => 'Numéro',
            'training' => 'Formation',
            'title' => 'Intitulé',
            'das' => 'DAS',
            'kind' => 'Type',
            'modality' => 'Modalité',
            'organisation' => 'Entreprise',
            'starts_on' => 'Début',
            'ends_on' => 'Fin',
            'planned_hours' => 'Heures prévues',
            'location' => 'Lieu',
            'capacity' => 'Places',
            'enrolled' => 'Inscrits',
            'responsible' => 'Responsable',
            'status' => 'État',
        ];
    }

    public function defaults(): array
    {
        return array_keys($this->columns());
    }

    public function with(User $user): array
    {
        return ['responsible:id,name'];
    }

    public function prefetch(array $models): void
    {
        $sessions = array_values(array_filter($models, fn ($m) => $m instanceof TrainingSession));
        $this->today ??= TrainingSession::today();
        $this->rows = collect(SessionRows::rows($sessions, $this->today))->keyBy('id')->all();
        /** @var array<string, int|string> $enrolled */
        $enrolled = Enrolment::query()->whereIn('training_session_id', array_map(fn (TrainingSession $s) => $s->id, $sessions))
            ->whereIn('status', array_map(fn (EnrolmentStatus $s) => $s->value, EnrolmentStatus::HOLDING_A_PLACE))
            ->groupBy('training_session_id')->selectRaw('training_session_id, count(*) as n')
            ->pluck('n', 'training_session_id')->all();
        $this->enrolled = array_map('intval', $enrolled);
    }

    public function value(Model $model, string $column): string|ExportCell|null
    {
        assert($model instanceof TrainingSession);
        $row = $this->rows[$model->id] ?? [];
        $training = $row['training'] ?? null;
        $organisation = $row['organisation'] ?? null;

        return match ($column) {
            'number' => $model->number,
            'training' => is_array($training) ? $training['title'] : null,
            'title' => $model->title,
            'das' => $row['das'] ?? null,
            'kind' => $row['kind_label'] ?? null,
            'modality' => $row['modality'] ?? null,
            'organisation' => is_array($organisation) ? $organisation['label'] : null,
            'starts_on' => ExportCell::date($model->starts_on),
            'ends_on' => ExportCell::date($model->ends_on),
            'planned_hours' => SessionRows::hours($model->planned_hours),
            'location' => $model->location_text ?? ($row['location_label'] ?? null),
            'capacity' => $model->capacity === null ? null : (string) $model->capacity,
            'enrolled' => (string) ($this->enrolled[$model->id] ?? 0),
            'responsible' => $model->responsible?->name,
            'status' => $row['status_label'] ?? null,
            default => null,
        };
    }
}
