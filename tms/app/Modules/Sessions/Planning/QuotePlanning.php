<?php

namespace App\Modules\Sessions\Planning;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\QuoteSessions;
use App\Modules\Sessions\Enrolments\EnrolmentOptions;
use App\Modules\Sessions\Modules\DatingMode;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Resources\Room;
use App\Modules\Sessions\Sessions\SessionKind;
use App\Modules\Sessions\Sessions\SessionPlace;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The sessions as the quotes read them (Crm\Public\QuoteSessions): those a
 * line may be for, and the planning joined to the quote. The planning goes to
 * a customer: no trainer, no trainee, no note, no cancelled séance.
 *
 * @phpstan-import-type QuoteSession from QuoteSessions
 */
final class QuotePlanning implements QuoteSessions
{
    private const WEEKDAYS = [1 => 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly CompanyBranding $branding,
        private readonly Trainings $trainings,
    ) {}

    public function offered(array $trainingIds, ?string $organisationId, User $viewer): array
    {
        if ($trainingIds === [] || ! $viewer->can(Permissions::SESSIONS_VIEW)) {
            return [];
        }
        $today = CarbonImmutable::now((string) config('app.timezone'))->toDateString();
        $sessions = EnrolmentOptions::openSessions($trainingIds, $organisationId, $viewer, Permissions::SESSIONS_VIEW)
            ->where('training_sessions.ends_on', '>=', $today)
            ->orderBy('training_sessions.starts_on')->orderBy('training_sessions.number')->get();

        $out = [];
        foreach (self::rows($sessions) as $row) {
            $out[$row['training_id']][] = $row;
        }

        return $out;
    }

    public function many(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id) => Str::isUuid($id))));

        return $ids === [] ? [] : self::rows(TrainingSession::withTrashed()->whereKey($ids)->get());
    }

    public function planning(string $sessionId, array $hiddenModules = []): ?string
    {
        $session = TrainingSession::query()->find($sessionId);
        if ($session === null) {
            return null;
        }
        $seances = self::seances([$session->id])->orderBy('date')->orderBy('starts_at')->orderBy('id')->get();
        $modules = SessionModule::query()->where('training_session_id', $session->id)->orderBy('position')->orderBy('id')->get();
        $intervals = $modules->filter(fn (SessionModule $m) => self::isInterval($m))->values();
        if ($seances->isEmpty() && $intervals->every(fn (SessionModule $m) => self::isWholeSession($m, $session))) {
            return null;
        }

        // The session's modules are copies of the training's: known by their title only.
        $hidden = array_map(self::key(...), $hiddenModules);
        $name = fn (?SessionModule $m): ?string => $m === null || in_array(self::key($m->title), $hidden, true) ? null : $m->title;
        $rooms = Room::withTrashed()->whereKey($seances->pluck('room_id')->filter()->unique()->values()->all())->pluck('name', 'id');
        $byId = $modules->keyBy('id');
        $company = Brand::company();
        $title = $session->title ?? $this->trainings->find($session->training_id)->title ?? 'Formation';

        $html = view('documents.session-planning', [
            'company' => $company === null ? null : [
                'name' => $company->name,
                'logo' => $this->branding->logoDataUri($company),
                'address' => trim(implode(' ', array_filter([$company->address_line1, $company->address_line2, $company->address_postal_code, $company->address_city]))),
                'contact' => implode(' · ', array_filter([$company->phone, $company->email])),
                'nda' => $company->nda_number,
            ],
            'session' => [
                'number' => $session->number,
                'title' => $title,
                'dates' => self::dates($session->starts_on, $session->ends_on),
                'place' => SessionPlace::of($session),
            ],
            'seances' => self::byDay($seances->map(fn (Seance $s) => [
                'day' => self::WEEKDAYS[$s->date->isoWeekday()].' '.$s->date->format('d/m/Y'),
                'hours' => $s->start().' - '.$s->end(),
                'module' => $name($byId->get($s->session_module_id)),
                'place' => $s->room_id !== null ? ($rooms[$s->room_id] ?? null) : $s->place_text,
            ])->all()),
            'intervals' => $intervals->map(fn (SessionModule $m) => [
                'module' => $name($m),
                'dates' => $m->starts_on === null || $m->ends_on === null ? '' : self::dates($m->starts_on, $m->ends_on),
            ])->all(),
            'placements' => PlacementPeriod::query()->where('training_session_id', $session->id)->orderBy('starts_on')->orderBy('id')->get()
                ->map(fn (PlacementPeriod $p) => ['label' => $p->label, 'dates' => self::dates($p->starts_on, $p->ends_on)])->all(),
            'edited' => CarbonImmutable::now((string) config('app.timezone'))->format('d/m/Y'),
        ])->render();

        return $this->renderer->fromHtml($html, view('documents.document-footer', ['label' => "Planning prévisionnel - session {$session->number}"])->render());
    }

    /**
     * @param  Collection<int, TrainingSession>  $sessions
     * @return array<string, QuoteSession> by id, in the same order
     */
    private static function rows(Collection $sessions): array
    {
        $ids = $sessions->pluck('id')->all();
        $planned = $ids === [] ? [] : self::seances($ids)->distinct()->pluck('training_session_id')
            ->concat(SessionModule::query()->join('training_sessions', 'training_sessions.id', '=', 'session_modules.training_session_id')
                ->whereIn('session_modules.training_session_id', $ids)->where('session_modules.dating_mode', DatingMode::Interval->value)
                ->where(fn (Builder $q) => $q->whereColumn('session_modules.starts_on', '<>', 'training_sessions.starts_on')
                    ->orWhereColumn('session_modules.ends_on', '<>', 'training_sessions.ends_on'))
                ->pluck('session_modules.training_session_id'))
            ->flip()->all();

        $rows = [];
        foreach ($sessions as $s) {
            $available = ! $s->trashed() && $s->status !== SessionStatus::Cancelled;
            $rows[$s->id] = [
                'id' => $s->id,
                'number' => $s->number,
                'training_id' => $s->training_id,
                'label' => implode(' · ', array_filter([$s->number, $s->title, SessionKind::from($s->kind)->label(), self::dates($s->starts_on, $s->ends_on)]))
                    .($available ? '' : ($s->trashed() ? ' (supprimée)' : ' (annulée)')),
                'starts_on' => $s->starts_on->toDateString(),
                'ends_on' => $s->ends_on->toDateString(),
                'planned' => isset($planned[$s->id]),
                'available' => $available,
            ];
        }

        return $rows;
    }

    /**
     * One row for the séances that follow each other on a day in the same
     * module and place (« 09:00 - 12:30, 13:30 - 17:00 »).
     *
     * @param  array<int, array{day: string, hours: string, module: ?string, place: ?string}>  $seances  in order
     * @return list<array{day: string, hours: string, module: ?string, place: ?string}>
     */
    private static function byDay(array $seances): array
    {
        $rows = [];
        foreach ($seances as $seance) {
            $last = array_key_last($rows);
            if ($last !== null && [...$rows[$last], 'hours' => ''] === [...$seance, 'hours' => '']) {
                $rows[$last]['hours'] .= ', '.$seance['hours'];
            } else {
                $rows[] = $seance;
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $sessionIds
     * @return Builder<Seance>
     */
    private static function seances(array $sessionIds): Builder
    {
        return Seance::query()->whereIn('training_session_id', $sessionIds)->where('status', Seance::PLANNED);
    }

    private static function isInterval(SessionModule $module): bool
    {
        return $module->dating_mode === DatingMode::Interval->value && $module->starts_on !== null && $module->ends_on !== null;
    }

    /** Dates given by default at creation: they say nothing more than the session's. */
    private static function isWholeSession(SessionModule $module, TrainingSession $session): bool
    {
        return $module->starts_on?->equalTo($session->starts_on) === true && $module->ends_on?->equalTo($session->ends_on) === true;
    }

    private static function key(string $title): string
    {
        return Str::lower(Str::squish($title));
    }

    private static function dates(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $from->isSameDay($to) ? 'le '.$from->format('d/m/Y') : 'du '.$from->format('d/m/Y').' au '.$to->format('d/m/Y');
    }
}
