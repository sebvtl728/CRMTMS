<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One page of the follow-up booklet of a trainee of a dossier: « centre »
 * (monthly, trainer), « company » (monthly, tutor) or « placement » (one per
 * placement period, no month), with what the trainee typed, the online or
 * paper signatures (of the trainee, the tutor and, on a company page of a
 * minor apprentice, his legal representative) and the visa of the trainer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $dossier_id
 * @property string $person_id
 * @property string $part
 * @property CarbonImmutable|null $month
 * @property string|null $placement_period_id
 * @property array<string, string|null>|null $entries
 * @property array<string, string|null>|null $observations
 * @property CarbonImmutable|null $trainee_signed_at
 * @property string|null $trainee_signature_path
 * @property string|null $trainee_signer_name
 * @property bool $trainee_paper
 * @property string|null $trainee_ip
 * @property string|null $trainee_agent
 * @property string|null $trainee_link_id
 * @property CarbonImmutable|null $tutor_signed_at
 * @property string|null $tutor_signature_path
 * @property string|null $tutor_signer_name
 * @property bool $tutor_paper
 * @property string|null $tutor_ip
 * @property string|null $tutor_agent
 * @property string|null $tutor_link_id
 * @property CarbonImmutable|null $legal_signed_at
 * @property string|null $legal_signature_path
 * @property string|null $legal_signer_name
 * @property bool $legal_paper
 * @property string|null $legal_ip
 * @property string|null $legal_agent
 * @property string|null $legal_link_id
 * @property string|null $visa_by
 * @property CarbonImmutable|null $visa_at
 * @property array{signed: list<array<string, mixed>>|null, visa: list<array<string, mixed>>|null}|null $journal séances copied at the signature and at the visa (MonthJournal)
 * @property string|null $journal_hash
 */
class FollowUpPage extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_page';

    public const CENTRE = 'centre';

    public const COMPANY = 'company';

    public const PLACEMENT = 'placement';

    public const PARTS = [self::CENTRE, self::COMPANY, self::PLACEMENT];

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var list<string> */
    protected array $auditPersonal = ['entries', 'observations', 'journal', 'trainee_signer_name', 'tutor_signer_name', 'trainee_ip', 'trainee_agent', 'tutor_ip', 'tutor_agent', 'legal_signer_name', 'legal_ip', 'legal_agent'];

    /** @var list<string> */
    protected array $auditIgnore = ['trainee_signature_path', 'tutor_signature_path', 'legal_signature_path', 'trainee_link_id', 'tutor_link_id', 'legal_link_id'];

    /**
     * Something was typed or signed on the page: entries, observations, a
     * signature (online or on paper) or a visa. Such a page is never erased.
     */
    public function hasContent(): bool
    {
        foreach ([$this->entries, $this->observations] as $values) {
            foreach (is_array($values) ? $values : [] as $value) {
                if (is_string($value) && trim($value) !== '') {
                    return true;
                }
            }
        }

        return $this->trainee_signed_at !== null || $this->tutor_signed_at !== null || $this->legal_signed_at !== null
            || $this->trainee_paper || $this->tutor_paper || $this->legal_paper || $this->visa_at !== null;
    }

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'entries' => 'array',
            'observations' => 'array',
            'journal' => 'array',
            'trainee_signed_at' => 'immutable_datetime',
            'tutor_signed_at' => 'immutable_datetime',
            'trainee_paper' => 'boolean',
            'tutor_paper' => 'boolean',
            'legal_signed_at' => 'immutable_datetime',
            'legal_paper' => 'boolean',
            'visa_at' => 'immutable_datetime',
        ];
    }
}
