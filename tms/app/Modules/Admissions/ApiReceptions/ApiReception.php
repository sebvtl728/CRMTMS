<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A candidature or a trainee-list line received through the external API,
 * pending until a manager validates it (person + candidature) or discards
 * it. The identity sits encrypted in « data » (ReceptionPayload::person
 * keys, plus « message »); never audited, never logged.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $kind candidature|trainee_list
 * @property string|null $batch_id the lines of one list
 * @property string|null $batch_ref the list's reference given by the tool
 * @property string $api_key_id
 * @property string|null $external_ref the reference of the candidature or of the line
 * @property string|null $training_id
 * @property string|null $training_session_id
 * @property string|null $das_id the training's DAS at reception (scope of the review)
 * @property array<string, mixed>|null $data
 * @property string $status pending|validated|discarded
 * @property \Illuminate\Support\Carbon $consent_at
 * @property \Illuminate\Support\Carbon $received_at
 * @property string|null $reviewed_by
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property string|null $discard_reason
 * @property string|null $person_id
 * @property string|null $candidature_id
 */
class ApiReception extends Model
{
    use BelongsToTenant, HasUuids;

    public const CANDIDATURE = 'candidature';

    public const TRAINEE_LIST = 'trainee_list';

    public const PENDING = 'pending';

    public const VALIDATED = 'validated';

    public const DISCARDED = 'discarded';

    /** The status as the API names it. */
    public const API_STATUS = [self::PENDING => 'a_verifier', self::VALIDATED => 'validee', self::DISCARDED => 'ecartee'];

    protected $fillable = [
        'kind', 'batch_id', 'batch_ref', 'api_key_id', 'external_ref', 'training_id', 'training_session_id', 'das_id', 'data',
        'status', 'consent_at', 'received_at', 'reviewed_by', 'reviewed_at', 'discard_reason', 'person_id', 'candidature_id',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'encrypted:array',
            'consent_at' => 'datetime',
            'received_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }
}
