<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The personal link of a registered candidature (« Faire remplir sa
 * fiche »). The token is kept hashed (lookup) and encrypted (the same link
 * by e-mail, on paper and on screen). Not journaled: it holds a token.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $info_meeting_id
 * @property string $candidature_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property CarbonImmutable $expires_at
 * @property string|null $email_status pending | sent | failed
 * @property CarbonImmutable|null $emailed_at
 * @property string|null $email_error
 * @property CarbonImmutable|null $submitted_at
 */
class InfoMeetingInvitation extends Model
{
    use BelongsToTenant, HasUuids;

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** @var list<string> */
    protected $fillable = ['info_meeting_id', 'candidature_id', 'token_hash', 'token_encrypted', 'expires_at'];

    /** @var list<string> */
    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'emailed_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
        ];
    }
}
