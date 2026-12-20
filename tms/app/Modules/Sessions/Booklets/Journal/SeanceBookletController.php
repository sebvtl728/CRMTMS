<?php

namespace App\Modules\Sessions\Booklets\Journal;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\IndividualPlanning;
use App\Modules\Sessions\Planning\PlanningRows;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\SessionsVisibility;
use App\Modules\Sessions\Trainers\Trainers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page of a séance: its attendance, then the booklet of the group
 * (SeanceJournals). Reached as the attendance is (sessions.attendance.manage
 * within its scope on the séance, else 404); the booklet also needs
 * sessions.booklets.manage (no block without it, 403 on a write).
 */
class SeanceBookletController extends Controller
{
    public function __construct(private readonly SeanceJournals $journals, private readonly FollowUpGrid $grid) {}

    public function show(Request $request, Seance $seance): Response
    {
        $user = self::authorizeSeance($request, $seance);
        $mine = $seance->trainer_id !== null && Trainers::forUser($user)?->id === $seance->trainer_id;
        $date = $seance->date->toDateString();

        return Inertia::render('sessions/seance', [
            'seance' => PlanningRows::rows(new Collection([$seance]), $user, false)[0],
            'attendance' => fn () => self::attendance($seance),
            'booklet' => fn () => $user->can(Permissions::BOOKLETS_MANAGE) ? $this->payload($seance, $user) : null,
            'back' => $mine
                ? ['title' => 'Mon planning', 'href' => route('my-planning.show', ['view' => 'week', 'date' => $date], false)]
                : ['title' => 'Planning des séances', 'href' => route('sessions.planning', ['view' => 'week', 'date' => $date], false)],
        ]);
    }

    /** The booklet again, after the attendance changed. */
    public function booklet(Request $request, Seance $seance): JsonResponse
    {
        return $this->answer($seance, self::writer($request, $seance));
    }

    public function work(Request $request, Seance $seance): JsonResponse
    {
        $user = self::writer($request, $seance);
        $data = $request->validate([
            'work' => ['nullable', 'string'],
            'competences' => ['present', 'array', 'max:500'],
            'competences.*' => ['string', 'max:64'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        abort_unless(in_array(true, array_column($this->journals->trainees($seance, $user), 'can'), true), 403);
        $this->journals->saveWork($seance, $data['work'] ?? null, array_values($data['competences']), (int) $data['revision'], $user);

        return $this->answer($seance, $user);
    }

    public function mark(Request $request, Seance $seance): JsonResponse
    {
        $user = self::writer($request, $seance);
        $level = $request->input('level');
        $kept = $this->journals->mark(
            $seance, self::string($request->input('key')), is_string($level) && $level !== '' ? $level : null,
            $request->filled('person_id') ? self::pair($request) : null, $request->boolean('replace'), $user,
        );

        return $this->answer($seance, $user, ['kept' => $kept]);
    }

    /** « read »: the observation as it was displayed; 409 when someone else wrote another one since. */
    public function observation(Request $request, Seance $seance): JsonResponse
    {
        $user = self::writer($request, $seance);
        $request->validate(['text' => ['nullable', 'string'], 'read' => ['nullable', 'string']]);
        $pair = self::pair($request);
        $this->journals->saveObservation($seance, $pair['dossier_id'], $pair['person_id'], $request->input('text'), $user,
            $request->has('read') ? $request->input('read') : false);

        return $this->answer($seance, $user);
    }

    /**
     * @param  array<string, mixed>  $more
     */
    private function answer(Seance $seance, User $user, array $more = []): JsonResponse
    {
        return response()->json([...($this->payload($seance->refresh(), $user) ?? []), ...$more])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Null when nobody expected has a centre part. Nothing written on a
     * trainee out of the user's reach leaves the server.
     *
     * @return array<string, mixed>|null
     */
    private function payload(Seance $seance, User $user): ?array
    {
        $trainees = $this->journals->trainees($seance, $user);
        if ($trainees === []) {
            return null;
        }
        $journal = SeanceJournal::query()->where('seance_id', $seance->id)->first();
        $previous = $this->journals->previous($seance);
        $types = $this->journals->gridOf($seance);
        $competences = array_merge([], ...array_map(fn (array $type) => array_column($type['competences'], 'key'), $types));
        $open = array_values(array_filter($trainees, fn (array $t) => $t['can']));
        $keys = $this->grid->keysMany($open);
        $marks = $this->grid->marksMany($open);
        $observations = SeanceObservation::query()->where('seance_id', $seance->id)->get()
            ->keyBy(fn (SeanceObservation $o) => BookletProfile::key($o->dossier_id, $o->person_id));
        $pages = FollowUpPage::query()->where('part', FollowUpPage::CENTRE)->where('month', $seance->date->startOfMonth()->toDateString())
            ->whereIn('dossier_id', array_column($trainees, 'dossier_id'))->whereIn('person_id', array_column($trainees, 'person_id'))->get()
            ->keyBy(fn (FollowUpPage $p) => BookletProfile::key($p->dossier_id, $p->person_id));

        return [
            'revision' => $journal->revision ?? 0,
            'work' => $journal?->work,
            'competences' => $journal->competences ?? [],
            'saved_at' => $journal?->updated_at?->setTimezone('Europe/Paris')->format('d/m/Y H:i'),
            'previous' => $previous === null ? null : ['work' => $previous->work, 'competences' => array_values(array_intersect($previous->competences ?? [], $competences))],
            'types' => $types,
            'closed' => match (true) {
                $seance->isCancelled() => 'cancelled',
                $seance->date->toDateString() > CentrePages::today()->toDateString() => 'future',
                $open === [] => 'scope',
                default => null,
            },
            'trainees' => array_map(function (array $t) use ($seance, $competences, $keys, $marks, $observations, $pages): array {
                $id = BookletProfile::key($t['dossier_id'], $t['person_id']);
                $page = $pages->get($id);

                return [
                    ...$t,
                    'observation' => $t['can'] ? $observations->get($id)?->text : null,
                    'marks' => $t['can'] ? ($marks[$id] ?? []) : [],
                    // Competences of this séance his own training does not have (a catch-up of another one).
                    'missing' => $t['can'] ? array_values(array_filter($competences, fn (string $key) => ! isset($keys[$id][$key]))) : [],
                    'locked' => match (true) {
                        $page?->visa_at !== null => 'visa',
                        $page !== null && MonthJournal::covers($page, $seance->id) => 'signed',
                        default => null,
                    },
                ];
            }, $trainees),
        ];
    }

    /**
     * @return array{present: int, absent: int, missing: int}
     */
    private static function attendance(Seance $seance): array
    {
        $statuses = Attendance::query()->where('seance_id', $seance->id)->pluck('status', 'enrolment_id');
        $counts = ['present' => 0, 'absent' => 0, 'missing' => 0];
        foreach (IndividualPlanning::expectedAt($seance)->get() as $enrolment) {
            $counts[match (SeanceJournals::status($statuses[$enrolment->id] ?? null)) {
                null => 'missing',
                'absent' => 'absent',
                default => 'present',
            }]++;
        }

        return $counts;
    }

    private static function authorizeSeance(Request $request, Seance $seance): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(SessionsVisibility::seances(Seance::query()->whereKey($seance->id), $user, Permissions::ATTENDANCE_MANAGE)->exists(), 404);

        return $user;
    }

    private static function writer(Request $request, Seance $seance): User
    {
        $user = self::authorizeSeance($request, $seance);
        abort_unless($user->can(Permissions::BOOKLETS_MANAGE), 403);

        return $user;
    }

    /**
     * @return array{dossier_id: string, person_id: string}
     *
     * @throws ValidationException
     */
    private static function pair(Request $request): array
    {
        $pair = ['dossier_id' => self::string($request->input('dossier_id')), 'person_id' => self::string($request->input('person_id'))];
        if (in_array('', $pair, true)) {
            throw ValidationException::withMessages(['person_id' => SeanceJournals::UNKNOWN]);
        }

        return $pair;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
