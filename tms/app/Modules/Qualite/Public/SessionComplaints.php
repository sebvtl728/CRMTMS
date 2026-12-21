<?php

namespace App\Modules\Qualite\Public;

use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Qualite\Permissions;
use App\Modules\Qualite\Registers\Complaint;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The complaints about a session. Quality never reads the sessions: the
 * Sessions module declares how to find them (register()), and reads the
 * complaints of one of its sessions here.
 */
final class SessionComplaints
{
    /** @var (Closure(User, string): list<array{id: string, label: string}>)|null */
    private ?Closure $search = null;

    /** @var (Closure(list<string>): array<string, string>)|null */
    private ?Closure $labels = null;

    /** @var (Closure(User, string): bool)|null */
    private ?Closure $visible = null;

    /**
     * @param  Closure(User, string): list<array{id: string, label: string}>  $search  the sessions the user may see
     * @param  Closure(list<string>): array<string, string>  $labels  by id
     * @param  Closure(User, string): bool  $visible  whether the user may see this session
     */
    public static function register(Closure $search, Closure $labels, Closure $visible): void
    {
        $registry = self::registry();
        $registry->search = $search;
        $registry->labels = $labels;
        $registry->visible = $visible;
    }

    /** @return list<array{id: string, label: string}> */
    public static function search(User $viewer, string $q): array
    {
        $search = self::registry()->search;

        return $search === null ? [] : $search($viewer, $q);
    }

    /**
     * @param  list<string>  $sessionIds
     * @return array<string, string>
     */
    public static function labels(array $sessionIds): array
    {
        $labels = self::registry()->labels;

        return $labels === null || $sessionIds === [] ? [] : $labels(array_values(array_unique($sessionIds)));
    }

    public static function visible(User $viewer, string $sessionId): bool
    {
        $visible = self::registry()->visible;

        return $visible !== null && $visible($viewer, $sessionId);
    }

    /**
     * How many complaints are about the session, and how many are closed;
     * null when the viewer may not read the register.
     *
     * @return array{total: int, closed: int}|null
     */
    public static function counts(string $sessionId, User $viewer): ?array
    {
        if (! $viewer->can(Permissions::VIEW)) {
            return null;
        }
        $statuses = Complaint::query()->where('training_session_id', $sessionId)->pluck('status');

        return ['total' => $statuses->count(), 'closed' => $statuses->filter(fn ($s) => $s === 'closed')->count()];
    }

    /** The complaints about the session as a PDF. The caller has checked the right (counts()). */
    public static function pdf(string $sessionId): string
    {
        $complaints = Complaint::query()->where('training_session_id', $sessionId)->orderBy('received_on')->orderBy('created_at')->get();
        $channels = ReferenceItem::withTrashed()->where('list', ReferenceList::ComplaintChannel->value)->pluck('label', 'id');

        return app(PdfRenderer::class)->fromHtml(view('documents.session-complaints', [
            'session' => self::labels([$sessionId])[$sessionId] ?? 'Session',
            'date' => CarbonImmutable::now('Europe/Paris')->format('d/m/Y'),
            'rows' => $complaints->map(fn (Complaint $c) => [
                'subject' => $c->subject,
                'status' => Complaint::STATUSES[$c->status],
                'received_on' => $c->received_on->format('d/m/Y'),
                'channel' => $channels[$c->channel_id] ?? null,
                'complainant' => $c->complainant,
                'description' => $c->description,
                'response' => $c->response,
                'responded_on' => $c->responded_on?->format('d/m/Y'),
            ])->all(),
        ])->render());
    }

    private static function registry(): self
    {
        $app = app();
        if (! $app->bound(self::class)) {
            $app->instance(self::class, new self);
        }

        return $app->make(self::class);
    }
}
