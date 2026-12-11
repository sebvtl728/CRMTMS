<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An appel d'offres (spec M3 § 4): the data of a CRM opportunity of kind
 * « tender » (one per opportunity). Written by TenderWriter.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $opportunity_id
 * @property string|null $consultation_ref
 * @property string|null $subject
 * @property string|null $platform_url
 * @property Carbon|null $deadline_at
 * @property Carbon|null $answer_expected_on
 * @property string|null $own_role_id
 * @property string|null $commitment_id
 * @property list<string> $deadline_notice_sent
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $deleted_at
 */
class Tender extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'tender';

    protected $table = 'tenders';

    /** @var list<string> */
    protected $fillable = ['opportunity_id', 'consultation_ref', 'subject', 'platform_url', 'deadline_at', 'answer_expected_on', 'own_role_id', 'commitment_id', 'deadline_notice_sent', 'created_by', 'updated_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['deadline_notice_sent' => '[]'];

    protected function casts(): array
    {
        return ['deadline_at' => 'datetime', 'answer_expected_on' => 'date', 'deadline_notice_sent' => 'array'];
    }

    /** @return HasMany<TenderLot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(TenderLot::class)->orderBy('number')->orderBy('id');
    }

    /** @return HasMany<TenderMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(TenderMember::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<TenderDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(TenderDocument::class);
    }
}
