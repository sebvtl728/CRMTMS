<?php

namespace App\Modules\Admissions\InfoMeetings\IdScan;

use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The scan of an identity document for « Ajouter une personne »: a 40-char
 * one-time link for a phone, alive 10 minutes, kept in the cache only (key
 * prefixed by the organisme, sha256 of the token): the meeting, the user
 * and, once the phone's photo was read, the fields found. Nothing in the
 * database; the identity is forgotten as soon as the screen took it.
 */
final class IdScans
{
    public const TTL_SECONDS = 600;

    /** Photos a link may send (each may cost an AI request). */
    public const MAX_PHOTOS = 8;

    public function __construct(private readonly TenantContext $tenants) {}

    public function start(InfoMeeting $meeting, User $by): string
    {
        $token = Str::random(40);
        Cache::put($this->key($token), ['meeting_id' => $meeting->id, 'user_id' => $by->id, 'fields' => null, 'expires' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp()], self::TTL_SECONDS);

        return $token;
    }

    /** The link is alive and not read yet (the phone page). */
    public function usable(string $token): bool
    {
        $scan = $this->get($token);

        return $scan !== null && $scan['fields'] === null;
    }

    /** Counts one more photo of the link: false past MAX_PHOTOS. */
    public function attempt(string $token): bool
    {
        $key = $this->key($token).':photos';
        Cache::add($key, 0, self::TTL_SECONDS);

        return (int) Cache::increment($key) <= self::MAX_PHOTOS;
    }

    /**
     * Stores the fields found on the document, for the rest of the link's life.
     *
     * @param  array<string, string>  $fields
     */
    public function store(string $token, array $fields): bool
    {
        // Two posts at once: the first identity stays, a taken scan is not re-created.
        return Cache::lock($this->key($token).':lock', 5)->block(3, function () use ($token, $fields): bool {
            $scan = $this->get($token);
            if ($scan === null || $scan['fields'] !== null) {
                return false;
            }
            $left = $scan['expires'] - now()->getTimestamp();
            if ($left <= 0) {
                return false;
            }
            Cache::put($this->key($token), [...$scan, 'fields' => $fields], $left);

            return true;
        });
    }

    /** The screen gave up (cancel, dialog closed): forgotten now; false = not its scan. */
    public function cancel(string $token, InfoMeeting $meeting, User $by): bool
    {
        $scan = $this->get($token);
        if ($scan === null || $scan['meeting_id'] !== $meeting->id || $scan['user_id'] !== $by->id) {
            return false;
        }
        Cache::forget($this->key($token));

        return true;
    }

    /**
     * For the screen that started it: false = unknown (other user, other
     * meeting, dead), null = waiting, the fields once (then forgotten).
     *
     * @return array<string, string>|false|null
     */
    public function take(string $token, InfoMeeting $meeting, User $by): array|false|null
    {
        $scan = $this->get($token);
        if ($scan === null || $scan['meeting_id'] !== $meeting->id || $scan['user_id'] !== $by->id) {
            return false;
        }
        if ($scan['fields'] !== null) {
            Cache::forget($this->key($token));
        }

        return $scan['fields'];
    }

    /** @return array{meeting_id: string, user_id: string, fields: ?array<string, string>, expires: int}|null */
    private function get(string $token): ?array
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $scan = Cache::get($this->key($token));

        return is_array($scan) && $scan['expires'] > now()->getTimestamp() ? $scan : null;
    }

    private function key(string $token): string
    {
        return $this->tenants->id().':id-scan:'.hash('sha256', $token);
    }
}
