<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A document of the response to an appel d'offres (spec M3 § 4): its type
 * (tender_document_type), whether it is provided, its file (TenantStorage
 * zone « tenders ») and a comment.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $tender_id
 * @property string $type_id
 * @property bool $provided
 * @property string|null $path
 * @property string|null $original_name
 * @property string|null $comment
 */
class TenderDocument extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'tender_document';

    protected $table = 'tender_documents';

    /** @var list<string> */
    protected $fillable = ['tender_id', 'type_id', 'provided', 'path', 'original_name', 'comment'];

    /** @var array<string, mixed> */
    protected $attributes = ['provided' => false];

    protected function casts(): array
    {
        return ['provided' => 'boolean'];
    }
}
