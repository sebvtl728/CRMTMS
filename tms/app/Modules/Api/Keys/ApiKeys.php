<?php

namespace App\Modules\Api\Keys;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates, updates, revokes and authenticates the access keys. The secret
 * (« oct_<prefix 8>_<40 base62> ») is returned once at creation; only its
 * sha256 is stored and compared with hash_equals.
 */
final class ApiKeys
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    /**
     * @param  list<string>  $functions
     * @return array{key: ApiKey, secret: string}
     */
    public static function create(string $name, array $functions, ?string $prescriberOrganisationId, User $by): array
    {
        $name = self::checkName($name);

        return DB::transaction(function () use ($name, $functions, $prescriberOrganisationId, $by): array {
            do {
                $prefix = self::random(8);
            } while (ApiKey::query()->withoutGlobalScopes()->where('prefix', $prefix)->exists());
            $secret = 'oct_'.$prefix.'_'.self::random(40);

            $key = ApiKey::query()->create([
                'name' => $name,
                'prefix' => $prefix,
                'secret_hash' => hash('sha256', $secret),
                'functions' => self::functions($functions),
                'prescriber_organisation_id' => $prescriberOrganisationId,
                'created_by' => $by->id,
            ]);
            self::audit('api.key.created', $key, $by);

            return ['key' => $key, 'secret' => $secret];
        });
    }

    /** @param  list<string>  $functions */
    public static function update(ApiKey $key, string $name, array $functions, ?string $prescriberOrganisationId, User $by): ApiKey
    {
        if ($key->isRevoked()) {
            throw new UserFacingHttpException(409, 'Cette clé est révoquée.');
        }
        $name = self::checkName($name, $key->id);
        $key->forceFill([
            'name' => $name,
            'functions' => self::functions($functions),
            'prescriber_organisation_id' => $prescriberOrganisationId,
        ])->save();
        self::audit('api.key.updated', $key, $by);

        return $key;
    }

    public static function revoke(ApiKey $key, User $by): ApiKey
    {
        return DB::transaction(function () use ($key, $by): ApiKey {
            $locked = ApiKey::query()->whereKey($key->id)->lockForUpdate()->firstOrFail();
            if ($locked->isRevoked()) {
                throw new UserFacingHttpException(409, 'Cette clé est déjà révoquée.');
            }
            $locked->forceFill(['revoked_at' => now(), 'revoked_by' => $by->id])->save();
            self::audit('api.key.revoked', $locked, $by);

            return $locked;
        });
    }

    /**
     * The active key of the current organisme matching $secret exactly, or
     * null. A sha256 is always computed so a wrong prefix costs the same.
     */
    public static function authenticate(string $secret): ?ApiKey
    {
        $hash = hash('sha256', $secret);
        if (preg_match('/^oct_([A-Za-z0-9]{8})_[A-Za-z0-9]{40}$/', $secret, $m) !== 1) {
            return null;
        }
        $key = ApiKey::query()->where('prefix', $m[1])->whereNull('revoked_at')->first();

        return $key !== null && hash_equals($key->secret_hash, $hash) ? $key : null;
    }

    /**
     * @param  list<string>  $functions
     * @return list<string>
     */
    private static function functions(array $functions): array
    {
        return array_values(array_intersect(ApiFunctions::KEYS, $functions));
    }

    private static function checkName(string $name, ?string $except = null): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['name' => 'Le nom est obligatoire (100 caractères au plus).']);
        }
        $taken = ApiKey::query()->where('name', $name)->whereNull('revoked_at')
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'Une clé active porte déjà ce nom.']);
        }

        return $name;
    }

    private static function random(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, 61)];
        }

        return $out;
    }

    private static function audit(string $event, ApiKey $key, User $by): void
    {
        app(AuditRecorder::class)->record($event, $key, [], [
            'name' => $key->name,
            'prefix' => $key->prefix,
            'functions' => $key->functions,
            'prescriber_organisation_id' => $key->prescriber_organisation_id,
        ], $by);
    }
}
