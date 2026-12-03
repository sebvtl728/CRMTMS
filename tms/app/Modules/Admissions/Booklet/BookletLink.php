<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The monthly link of the apprentice or the tutor (only the SHA-256 of the
 * token is kept; the token itself travels in the encrypted payload of the
 * mail job), with its e-mailed code (HMAC). Former table, read only: taken
 * over into the follow-up booklet with the same id and token hash. Not
 * audited (it carries an e-mail address).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidature_id
 * @property CarbonImmutable $month
 * @property string $signer
 * @property string $person_id
 * @property string|null $email
 * @property string|null $signer_name
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $sent_at
 * @property string $email_status
 * @property CarbonImmutable|null $closed_at
 * @property string|null $code_hash
 * @property CarbonImmutable|null $code_expires_at
 * @property int $code_attempts
 * @property CarbonImmutable|null $code_sent_at
 * @property string|null $created_by
 */
class BookletLink extends Model
{
    use BelongsToTenant, HasUuids;

    public const APPRENTICE = 'apprentice';

    public const TUTOR = 'tutor';

    public const SIGNERS = [self::APPRENTICE, self::TUTOR];

    /**
     * Read only since the switch to the follow-up booklet of Sessions (spec
     * 2026-11-30 § 6): a row is never saved nor deleted through the model.
     * Only the take-over stamp (`taken_over_at`), the RGPD wipe and the
     * person merge write the table, in bulk, without the model; the table
     * goes in a later version.
     */
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('The apprenticeship booklet rows are read only: the follow-up booklet holds the booklet.');
        static::saving($refuse);
        static::deleting($refuse);
    }

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'expires_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'code_expires_at' => 'immutable_datetime',
            'code_sent_at' => 'immutable_datetime',
            'code_attempts' => 'integer',
        ];
    }
}
