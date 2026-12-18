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
 * again). It works from the Paris day before the meeting to its day, until
 * closed (shown or printed ahead the day before); each
 * opening makes a new token (the former one dies).
 */
final class InfoMeetingLink
{
    public const NOT_TODAY = 'Le lien s\'ouvre la veille ou le jour de l\'info collective.';

    /** Opens (or reopens) the link; the plain token. */
    public function open(InfoMeeting $meeting, User $by): string
    {
        if ($meeting->trashed() || ! self::inWindow($meeting)) {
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
     * The meeting of a usable link: in its window (Paris), open, out of the trash;
     * null in every other case (the caller answers one 404).
     */
    public static function findByToken(string $token): ?InfoMeeting
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $meeting = InfoMeeting::query()->where('token_hash', hash('sha256', $token))->first();

        return $meeting === null || $meeting->link_closed_at !== null || ! self::inWindow($meeting) || ! InfoMeetingDas::enabled($meeting->das_id) ? null : $meeting;
    }

    /** The plain token of the open link, in its window, null otherwise. */
    public static function current(InfoMeeting $meeting): ?string
    {
        if ($meeting->token_hash === null || $meeting->link_closed_at !== null || $meeting->trashed() || ! self::inWindow($meeting)) {
            return null;
        }

        return $meeting->token_encrypted;
    }

    public static function url(string $token): string
    {
        return url('/info-collective/'.$token);
    }

    /** The day before the meeting or its day (Paris): when the link opens and works. */
    public static function inWindow(InfoMeeting $meeting): bool
    {
        $today = CarbonImmutable::now('Europe/Paris');

        return in_array($meeting->day(), [$today->format('Y-m-d'), $today->addDay()->format('Y-m-d')], true);
    }
}
