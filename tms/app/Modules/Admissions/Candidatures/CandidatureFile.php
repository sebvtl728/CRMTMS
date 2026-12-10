<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file of a candidature (table candidature_files): positioning test,
 * signed contract, the value of a « file » custom field (kind
 * custom:<field id>) or the interview report PDF Octopus-ERP produced
 * (kind interview, sha256 of its content). Stored under TenantStorage zone
 * « admissions ».
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidature_id
 * @property string $kind positioning|contract|interview|custom:<uuid>
 * @property string $name
 * @property int $size
 * @property string $path
 * @property string|null $sha256 content of a produced file (interview), checked when served
 * @property string|null $uploaded_by
 */
class CandidatureFile extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'candidature_file';

    /** The interview report PDF (InterviewReportPdf): sensitive, never uploaded. */
    public const INTERVIEW = 'interview';

    /** @var list<string> */
    protected array $auditPersonal = ['name'];

    /** @var list<string> */
    protected array $auditIgnore = ['path', 'sha256', 'uploaded_by'];

    /** @var list<string> */
    protected $fillable = ['candidature_id', 'kind', 'name', 'size', 'path', 'sha256', 'uploaded_by'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return BelongsTo<Candidature, $this> */
    public function candidature(): BelongsTo
    {
        return $this->belongsTo(Candidature::class);
    }
}
