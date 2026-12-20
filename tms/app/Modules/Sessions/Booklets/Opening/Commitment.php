<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A signer of the opening of a booklet: his personal link (only the SHA-256
 * of the token is kept; sent again, the former one is dead) and, once
 * signed, the exact documents he read (texts with their fields replaced,
 * annexes by their hash), how he signed and what he is. « covers »: the
 * roles he signs for (a tutor may sign for the company too). Name, address,
 * browser and texts are personal: never journaled in clear.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $booklet_id
 * @property list<string> $covers
 * @property string|null $person_id
 * @property string|null $signer_name
 * @property string|null $signer_title
 * @property string|null $email
 * @property string|null $token_hash
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $first_sent_at
 * @property CarbonImmutable|null $sent_at
 * @property string|null $code_hash
 * @property CarbonImmutable|null $code_expires_at
 * @property CarbonImmutable|null $code_sent_at
 * @property int $code_tries
 * @property string|null $email_status pending, sent, failed
 * @property string|null $email_error_code
 * @property string|null $note
 * @property CarbonImmutable|null $note_at
 * @property string|null $mode online, on_site, paper
 * @property CarbonImmutable|null $signed_at
 * @property list<array<string, mixed>>|null $documents
 * @property string|null $documents_hash
 * @property string|null $signature_path
 * @property string|null $ip
 * @property string|null $agent
 * @property string|null $created_by
 */
class Commitment extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_commitment';

    protected $table = 'follow_up_commitments';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var list<string> */
    protected array $auditPersonal = ['signer_name', 'signer_title', 'email', 'note', 'ip', 'agent'];

    /** @var list<string> */
    protected array $auditExclude = ['documents'];

    /** @var list<string> */
    protected array $auditIgnore = ['token_hash', 'code_hash', 'code_expires_at', 'code_sent_at', 'code_tries', 'email_status', 'email_error_code', 'sent_at', 'signature_path', 'created_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['code_tries' => 0];

    protected function casts(): array
    {
        return [
            'covers' => 'array',
            'documents' => 'array',
            'expires_at' => 'immutable_datetime',
            'first_sent_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'code_expires_at' => 'immutable_datetime',
            'code_sent_at' => 'immutable_datetime',
            'code_tries' => 'integer',
            'note_at' => 'immutable_datetime',
            'signed_at' => 'immutable_datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->signed_at === null && $this->token_hash !== null && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
