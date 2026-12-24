<?php

namespace App\Providers;

use App\Modules\Api\Public\ApiCaller;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * One named limiter per feature. Plain `throttle:N,1` builds its key from the
 * user alone, so every route using it would share a single counter: each
 * feature gets its own, per tenant + user (IP when anonymous).
 */
class RateLimitServiceProvider extends ServiceProvider
{
    /** @var array<string, int> limiter name => requests per minute */
    public const LIMITS = [
        'crm-search' => 60,
        'trash-restore' => 30,
        'sessions-trainees' => 60,
        'sessions-archive' => 10,
        'crm-sirene' => 30,
        'import-upload' => 20,
        'import-status' => 120,
        'import-undo-preview' => 120,
        'email-verify' => 6,
        'email-verification-send' => 6,
        'activation' => 10,
        // Forgotten password and reset form (guest: per organisme and address). The broker
        // itself waits 60 s per e-mail only, which does not stop one address trying many.
        'password-reset' => 6,
        'calendar-feed' => 30,
        'outlook-oauth' => 10,
        'connector-test' => 5,
        'attendance-sheet' => 60,
        // Apprenticeship booklet PDF (Gotenberg, several renders and a merge).
        'admissions-booklet' => 20,
        'attendance-scan' => 30,
        // Upload link of a positioning test (candidate, no account: per address).
        'positioning-upload' => 20,
        // Online test page: answers saved as typed (debounced) and traces.
        'positioning-test' => 240,
        'positioning-send' => 20,
        // Online signature page (signer, no account: per address).
        'signature-public' => 30,
        // Online attendance signing (émargement): a class shares one address, so per link and address.
        'attendance-signing' => 240,
        'attendance-signing-post' => 60,
        'attendance-signing-open' => 30,
        // Monthly link of the apprenticeship booklet (typing saved as typed; code and signature).
        'booklet-public' => 240,
        'booklet-public-post' => 30,
        // Placement link of the follow-up booklet (trainee, tutor): as the apprenticeship booklet's.
        'follow-up-booklet-public' => 240,
        'follow-up-booklet-public-post' => 30,
        // Local sandbox reset (Administration › Bac à sable).
        // Public form of an information meeting: a room shares one address (per link + address).
        'info-meeting-public' => 240,
        'info-meeting-public-post' => 60,
        // Phone page of an identity scan (a 10-minute link): per link and address.
        'id-scan-public' => 60,
        'id-scan-public-post' => 20,
        'sandbox-reset' => 6,
    ];

    /**
     * The iCal feed also counts per address, more widely: links rotated by
     * one client are limited, a calendar server fetching many links is not.
     */
    public const FEED_PER_IP = 300;

    /** AI requests (connector « Intelligence artificielle »): per user and organisme, per hour. */
    public const AI_PER_HOUR = 20;

    /** NAS copy and export asked from « Sauvegardes »: per user and organisme, per hour. */
    public const BACKUP_OPS_PER_HOUR = 5;

    public const API_READ_PER_MINUTE = 60;

    public const API_RECEIVE_PER_MINUTE = 30;

    public function boot(): void
    {
        foreach (self::LIMITS as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by(self::key($name, $request)));
        }

        RateLimiter::for('calendar-feed', fn (Request $request) => [
            Limit::perMinute(self::LIMITS['calendar-feed'])->by(self::key('calendar-feed', $request)),
            Limit::perMinute(self::FEED_PER_IP)->by(self::key('calendar-feed-ip', $request)),
        ]);

        RateLimiter::for('backup-ops', fn (Request $request) => Limit::perHour(self::BACKUP_OPS_PER_HOUR)->by(self::key('backup-ops', $request)));

        // Applied by the routes that call the AI (each call costs and may be slow).
        RateLimiter::for('ai', fn (Request $request) => Limit::perHour(self::AI_PER_HOUR)->by(self::key('ai', $request))
            ->response(fn (Request $request, array $headers) => response()->json(
                ['message' => 'Vous avez atteint la limite de '.self::AI_PER_HOUR.' demandes à l\'intelligence artificielle par heure. Réessayez plus tard.'], 429, $headers)));

        // External API, per access key: 30 a minute to receive, 60 to read.
        RateLimiter::for('api-key', function (Request $request) {
            $caller = $request->attributes->get('api.caller');
            $function = (string) $request->attributes->get('api.function');
            $perMinute = str_ends_with($function, '.receive') ? self::API_RECEIVE_PER_MINUTE : self::API_READ_PER_MINUTE;
            $by = $caller instanceof ApiCaller ? $caller->keyId : (string) $request->ip();

            return Limit::perMinute($perMinute)->by('api-key|'.(app(TenantContext::class)->current()?->id ?: 'none').'|'.$by);
        });
    }

    public static function key(string $name, Request $request): string
    {
        $tenant = app(TenantContext::class)->current()?->id ?: 'none';
        $who = $request->user()?->getAuthIdentifier() ?? self::feed($name, $request) ?? $request->ip();

        return $name.'|'.$tenant.'|'.$who;
    }

    /**
     * The iCal feed counts per link (plus FEED_PER_IP per address): the
     * calendar servers (Google, Microsoft) and an office behind one NAT share
     * a few IPs. The hash of the token, never the token, is in the key.
     */
    private static function feed(string $name, Request $request): ?string
    {
        $token = $request->route('token');

        if (! is_string($token)) {
            return null;
        }

        return match ($name) {
            'calendar-feed' => 'feed:'.hash('sha256', $token),
            'attendance-signing', 'attendance-signing-post' => 'sign:'.hash('sha256', $token).'|'.$request->ip(),
            'booklet-public', 'booklet-public-post' => 'booklet:'.hash('sha256', $token).'|'.$request->ip(),
            'follow-up-booklet-public', 'follow-up-booklet-public-post' => 'follow-up-booklet:'.hash('sha256', $token).'|'.$request->ip(),
            'info-meeting-public', 'info-meeting-public-post' => 'info-meeting:'.hash('sha256', $token).'|'.$request->ip(),
            'id-scan-public', 'id-scan-public-post' => 'id-scan:'.hash('sha256', $token).'|'.$request->ip(),
            default => null,
        };
    }
}
