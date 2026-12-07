<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The public link of an information meeting (spec § 5.2, § 8): a 40-char
 * token of which the sha256 is searched (the token encrypted to show the QR
 * again). It works on the Paris day of the meeting only, until closed; each
 * opening makes a new token (the former one dies).
 */
final class InfoMeetingLink
{
    public const NOT_TODAY = 'Le lien ne s\'ouvre que le jour de l\'info collective.';

    /** Opens (or reopens) the link; the plain token. */
    public function open(InfoMeeting $meeting, User $by): string
    {
        if ($meeting->trashed() || $meeting->day() !== self::today()) {
            throw new UserFacingHttpException(409, self::NOT_TODAY);
        }
        $token = Str::random(40);
        DB::transaction(function () use ($meeting, $token): void {
            $locked = InfoMeeting::query()->lockForUpdate()->findOrFail($meeting->id);
            $locked->forceFill(['token_hash' => hash('sha256', $token), 'token_encrypted' => $token, 'link_closed_at' => null])->save();
        });

        return $token;
    }

    public function close(InfoMeeting $meeting): void
    {
        DB::transaction(function () use ($meeting): void {
            $locked = InfoMeeting::query()->lockForUpdate()->findOrFail($meeting->id);
            $locked->forceFill(['token_hash' => null, 'token_encrypted' => null, 'link_closed_at' => CarbonImmutable::now()])->save();
        });
    }

    /**
     * The meeting of a usable link: today (Paris), open, out of the trash;
     * null in every other case (the caller answers one 404).
     */
    public static function findByToken(string $token): ?InfoMeeting
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $meeting = InfoMeeting::query()->where('token_hash', hash('sha256', $token))->first();

        return $meeting === null || $meeting->link_closed_at !== null || $meeting->day() !== self::today() ? null : $meeting;
    }

    /** The plain token of the open link of today, null otherwise. */
    public static function current(InfoMeeting $meeting): ?string
    {
        if ($meeting->token_hash === null || $meeting->link_closed_at !== null || $meeting->trashed() || $meeting->day() !== self::today()) {
            return null;
        }

        return $meeting->token_encrypted;
    }

    public static function url(string $token): string
    {
        return url('/info-collective/'.$token);
    }

    private static function today(): string
    {
        return CarbonImmutable::now('Europe/Paris')->format('Y-m-d');
    }
}
