<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The personal link of the trainee, the tutor or (company page of a minor
 * apprentice) the legal representative, whose person_id is the
 * apprentice's (he is not a person of the CRM), to one page of the
 * follow-up booklet (only the SHA-256 of the token is kept; the token itself
 * travels in the encrypted payload of the mail job), with its e-mailed code
 * (HMAC). One open link per page and signer. The address and the name are
 * personal: never journaled in clear.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $follow_up_page_id
 * @property string $signer
 * @property string $person_id
 * @property string|null $email
 * @property string|null $signer_name
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $closed_at
 * @property string|null $code_hash
 * @property CarbonImmutable|null $code_expires_at
 * @property CarbonImmutable|null $code_sent_at
 * @property int $code_tries
 * @property string $email_status pending, sent, failed
 * @property string|null $email_error_code
 * @property string|null $created_by
 */
class FollowUpLink extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_link';

    public const TRAINEE = 'trainee';

    public const TUTOR = 'tutor';

    /** The legal representative of a minor apprentice (company pages only; not a person of the CRM). */
    public const LEGAL = 'legal';

    public const SIGNERS = [self::TRAINEE, self::TUTOR, self::LEGAL];

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var list<string> */
    protected array $auditPersonal = ['email', 'signer_name'];

    /** @var list<string> */
    protected array $auditIgnore = ['token_hash', 'code_hash', 'code_expires_at', 'code_sent_at', 'code_tries', 'email_status', 'email_error_code', 'sent_at', 'created_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['code_tries' => 0, 'email_status' => 'pending'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'code_expires_at' => 'immutable_datetime',
            'code_sent_at' => 'immutable_datetime',
            'code_tries' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null && $this->expires_at->isFuture();
    }
}
