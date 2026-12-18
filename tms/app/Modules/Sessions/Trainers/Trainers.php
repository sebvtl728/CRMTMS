<?php

namespace App\Modules\Sessions\Trainers;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\SeanceOutlook;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The trainers of the organisme: a user account of the TMS (picked, or
 * given the Formateur role) or a trainer without account (name, e-mail),
 * each backed by a person of the CRM created or reused behind the scenes
 * (Crm\Public\Fiches::personForTrainer, never a search of the CRM);
 * salaried or freelance, active or not; their unavailabilities.
 * A trainer used somewhere (séances, task 3, declared with registerUsage) is
 * never deleted: it is deactivated.
 */
final class Trainers
{
    public const ALREADY = 'Cette personne est déjà formateur.';

    public const UNKNOWN_PERSON = "Cette personne n'existe pas.";

    public const USER_TAKEN = 'Ce compte est déjà lié à un autre formateur.';

    public const EMAIL_TAKEN = 'Un formateur a déjà cet e-mail.';

    public const IN_USE = 'Ce formateur a des séances : désactivez-le plutôt que de le supprimer.';

    public const NOT_APPROVED = 'Ce formateur attend sa validation : il ne peut pas encore être affecté à une séance.';

    public const REFUSED = 'Ce formateur a été refusé : il ne peut pas être affecté à une séance.';

    public const ALREADY_DECIDED = 'Ce formateur a déjà été validé ou refusé.';

    /** @var array<string, Closure(string): bool> */
    private array $usages = [];

    /**
     * DAS of every account linked to a trainer record (out of the trash),
     * keyed by user id, in one query: they are the « Ses DAS » of the account.
     *
     * @return array<string, list<string>>
     */
    public static function accountDas(): array
    {
        $das = [];
        foreach (Trainer::query()->whereNotNull('user_id')->pluck('user_id') as $userId) {
            $das[(string) $userId] = [];
        }
        foreach (TrainerDas::query()->join('trainers', 'trainers.id', '=', 'trainer_das.trainer_id')
            ->whereNotNull('trainers.user_id')->whereNull('trainers.deleted_at')
            ->toBase()->get(['trainers.user_id', 'trainer_das.das_id']) as $row) {
            $das[(string) $row->user_id][] = (string) $row->das_id;
        }

        return $das;
    }

    /**
     * The trainer linked to the account (out of the trash, active or not).
     */
    public static function forUser(User $user): ?Trainer
    {
        return Trainer::query()->where('user_id', $user->getKey())->first();
    }

    /**
     * Trainers (out of the trash) attached to the DAS; all of them when
     * $dasId is null (the filter of the lists and the planning).
     *
     * @return Builder<Trainer>
     */
    public static function ofDas(?string $dasId): Builder
    {
        $query = Trainer::query();
        if ($dasId !== null) {
            $query->whereIn('trainers.id', TrainerDas::query()->where('das_id', $dasId)->select('trainer_id'));
        }

        return $query;
    }

    /**
     * Sets the DAS of the trainer to exactly $dasIds (active DAS of the
     * organisme, validated by the caller): attached ones added, the others
     * detached.
     *
     * @param  list<string>  $dasIds
     */
    public static function setDas(Trainer $trainer, array $dasIds): void
    {
        $dasIds = array_values(array_unique($dasIds));
        DB::transaction(function () use ($trainer, $dasIds): void {
            Trainer::query()->whereKey($trainer->getKey())->lockForUpdate()->firstOrFail();
            $current = TrainerDas::query()->where('trainer_id', $trainer->getKey())->get();
            $current->reject(fn (TrainerDas $row) => in_array($row->das_id, $dasIds, true))->each->delete();
            foreach (array_diff($dasIds, $current->pluck('das_id')->all()) as $dasId) {
                TrainerDas::query()->create(['trainer_id' => $trainer->getKey(), 'das_id' => $dasId]);
            }
        });
    }

    /**
     * No approved unavailability of the trainer overlaps [$from, $to[.
     */
    public static function available(string $trainerId, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return ! TrainerUnavailability::query()->where('trainer_id', $trainerId)->where('status', TrainerUnavailability::APPROVED)
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->exists();
    }

    /**
     * Declares the person trainer: a trashed trainer of hers comes back,
     * a live one is refused (validation error on person_id).
     *
     * @throws ValidationException
     */
    public static function declare(string $personId, TrainerStatus $status): Trainer
    {
        if (app(Fiches::class)->person($personId) === null) {
            throw ValidationException::withMessages(['person_id' => self::UNKNOWN_PERSON]);
        }

        return DB::transaction(function () use ($personId, $status): Trainer {
            // Two managers declaring the same person at once: one waits for the other.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['trainer-person:'.$personId]);
            if (Trainer::query()->where('person_id', $personId)->exists()) {
                throw ValidationException::withMessages(['person_id' => self::ALREADY]);
            }
            $trashed = Trainer::onlyTrashed()->where('person_id', $personId)->orderByDesc('deleted_at')->first();
            if ($trashed !== null) {
                $trashed->restore();
                $trashed->update(['status' => $status->value, 'active' => true]);

                return $trashed;
            }

            return Trainer::query()->create(['person_id' => $personId, 'status' => $status->value]);
        });
    }

    /**
     * A trainer without account: the person is reused when exactly one has
     * the e-mail, created otherwise; refused (person.email) when a trainer
     * already has that e-mail. A later invitation with the e-mail links him.
     *
     * @throws ValidationException
     */
    public static function declarePerson(string $lastName, ?string $firstName, ?string $email, TrainerStatus $status, ?User $by = null): Trainer
    {
        $email = $email === null || trim($email) === '' ? null : mb_strtolower(trim($email));

        return DB::transaction(function () use ($lastName, $firstName, $email, $status, $by): Trainer {
            if ($email !== null) {
                self::lockEmail($email);
                if (self::withEmail($email)->isNotEmpty()) {
                    throw ValidationException::withMessages(['person.email' => self::EMAIL_TAKEN]);
                }
            }
            $personId = app(Fiches::class)->personForTrainer($lastName, $firstName, $email);
            try {
                $trainer = self::declare($personId, $status);
            } catch (ValidationException) {
                throw ValidationException::withMessages(['person.email' => self::EMAIL_TAKEN]);
            }
            self::applyApproval($trainer, $status, $by);
            // The one active account of the organisme with this e-mail, not yet trainer: linked now.
            $accounts = $email === null ? collect() : User::query()->whereRaw('lower(email) = ?', [$email])->whereNull('deactivated_at')->get();
            if ($accounts->count() === 1 && self::forUser($accounts->firstOrFail()) === null) {
                self::link($trainer, $accounts->firstOrFail());
            }

            return $trainer->refresh();
        });
    }

    /**
     * Makes the account trainer (« Ajouter un formateur »): refused (user_id)
     * when it already has one; otherwise as ensureForUser, with $status.
     *
     * @throws ValidationException
     */
    public static function declareUser(User $user, TrainerStatus $status, ?User $by = null): Trainer
    {
        return DB::transaction(function () use ($user, $status, $by): Trainer {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['trainer-user:'.$user->getKey()]);
            if (self::forUser($user) !== null) {
                throw ValidationException::withMessages(['user_id' => self::USER_TAKEN]);
            }
            $trainer = self::ensureForUser($user, $status);
            if ($trainer === null) {
                throw ValidationException::withMessages(['user_id' => self::EMAIL_TAKEN]);
            }
            if ($trainer->status !== $status->value) {
                $trainer->update(['status' => $status->value]);
            }
            if ($trainer->wasRecentlyCreated) {
                self::applyApproval($trainer, $status, $by);
            }

            return $trainer;
        });
    }

    /**
     * The trainer of an account, created when missing (role Formateur given,
     * « Ajouter un formateur »): the one trainer having its e-mail and no
     * account is linked; none: a trainer is created on the person having
     * the e-mail (exactly one) or a new person named after the account;
     * several trainers with the e-mail, or one linked to another account:
     * nothing (a manager links by hand), null.
     */
    public static function ensureForUser(User $user, TrainerStatus $status = TrainerStatus::Employee): ?Trainer
    {
        return DB::transaction(function () use ($user, $status): ?Trainer {
            self::lockEmail($user->email);
            $existing = self::forUser($user);
            if ($existing !== null) {
                return $existing;
            }
            $same = self::withEmail($user->email);
            if ($same->count() > 1) {
                return null;
            }
            if ($same->count() === 1) {
                $trainer = $same->firstOrFail();
                if ($trainer->user_id !== null) {
                    return null;
                }
                self::link($trainer, $user);

                return $trainer;
            }
            [$first, $last] = self::splitName($user->name);
            $trainer = self::declare(app(Fiches::class)->personForTrainer($last, $first, $user->email), $status);
            self::link($trainer, $user);

            return $trainer->refresh();
        });
    }

    /**
     * The rights or scopes of a role changed (RoleScopesChanged), or a user
     * opens « Mon planning »: each active user of the role whose séances are
     * on « Ses séances » gets his trainer (ensureForUser); an ambiguous one
     * is left to a manager.
     *
     * @param  list<string>  $userIds
     */
    public static function ensureForTrainerScoped(array $userIds): void
    {
        $scoped = Scopes::usersWith(Permissions::SEANCES_VIEW, AccessScope::Trainer, $userIds);
        foreach (User::query()->whereIn('id', $scoped)->whereNull('deactivated_at')->get() as $user) {
            try {
                self::ensureForUser($user);
            } catch (ValidationException) {
                // Left to a manager (« Compte lié » on the trainer page).
            }
        }
    }

    /**
     * Serialises the trainer writes about one e-mail (two managers, an
     * invitation and a role change at once).
     */
    private static function lockEmail(string $email): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['trainer-email:'.app(TenantContext::class)->id().':'.mb_strtolower(trim($email))]);
    }

    /**
     * Trainers (out of the trash) whose person has this primary e-mail.
     *
     * @return Collection<int, Trainer>
     */
    private static function withEmail(string $email): Collection
    {
        $people = app(Fiches::class)->peopleWithEmail($email);

        return $people === [] ? collect() : Trainer::query()->whereIn('person_id', $people)->get();
    }

    /**
     * « Léa Marie Durand » → first name « Léa Marie », last name « Durand »;
     * a single word is the last name.
     *
     * @return array{0: string|null, 1: string}
     */
    private static function splitName(string $name): array
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) <= 1) {
            return [null, $words[0] ?? $name];
        }
        $last = array_pop($words);

        return [implode(' ', $words), $last];
    }

    /**
     * A freelance trainer added (or made freelance) by $by lacking
     * sessions.trainers.approve waits for a holder of it; otherwise nothing
     * changes (no $by: a system path, e.g. the Formateur role).
     */
    private static function applyApproval(Trainer $trainer, TrainerStatus $status, ?User $by): void
    {
        if ($by === null) {
            return;
        }
        $pending = $status === TrainerStatus::Freelance && ! $by->can(Permissions::TRAINERS_APPROVE);
        $approval = $pending ? TrainerApproval::Pending : TrainerApproval::Approved;
        $trainer->update([
            'approval' => $approval->value, 'approval_reason' => null,
            'approved_by' => $pending ? null : $by->getKey(), 'approved_at' => $pending ? null : now(),
        ]);
    }

    /**
     * Why the trainer may not be put on a séance (null: he may, or none
     * given); the trainer already on the séance ($current) is kept.
     */
    public static function assignmentError(?string $trainerId, ?string $current = null): ?string
    {
        if ($trainerId === null || $trainerId === $current) {
            return null;
        }

        return match (Trainer::query()->whereKey($trainerId)->value('approval')) {
            TrainerApproval::Pending->value => self::NOT_APPROVED,
            TrainerApproval::Refused->value => self::REFUSED,
            default => null,
        };
    }

    /**
     * « Valider » / « Refuser » (sessions.trainers.approve): a pending
     * trainer only (409 otherwise), journaled by the trainer's audit.
     */
    public static function decide(Trainer $trainer, User $by, bool $approve, ?string $reason = null): void
    {
        DB::transaction(function () use ($trainer, $by, $approve, $reason): void {
            $locked = Trainer::query()->whereKey($trainer->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->approval !== TrainerApproval::Pending->value) {
                throw new UserFacingHttpException(409, self::ALREADY_DECIDED);
            }
            $locked->update([
                'approval' => ($approve ? TrainerApproval::Approved : TrainerApproval::Refused)->value,
                'approval_reason' => $approve ? null : $reason,
                'approved_by' => $by->getKey(), 'approved_at' => now(),
            ]);
        });
    }

    public static function update(Trainer $trainer, TrainerStatus $status, bool $active, ?User $by = null): void
    {
        DB::transaction(function () use ($trainer, $status, $active, $by): void {
            $wasActive = $trainer->active;
            $becomesFreelance = $trainer->status !== TrainerStatus::Freelance->value && $status === TrainerStatus::Freelance;
            $trainer->update(['status' => $status->value, 'active' => $active]);
            if ($becomesFreelance && $trainer->approved()) {
                self::applyApproval($trainer, $status, $by);
            }
            if ($wasActive !== $active) {
                SeanceOutlook::touchTrainer($trainer->id);
            }
        });
    }

    /**
     * Soft delete (and unlink the account), refused (409) for a trainer in use.
     */
    public static function delete(Trainer $trainer): void
    {
        DB::transaction(function () use ($trainer): void {
            $locked = Trainer::query()->whereKey($trainer->getKey())->lockForUpdate()->firstOrFail();
            if (self::inUse($locked->id)) {
                throw new UserFacingHttpException(409, self::IN_USE);
            }
            $locked->update(['user_id' => null]);
            $locked->delete();
        });
    }

    /**
     * Links (or unlinks, null) the account of the organisme; an account is
     * linked to one trainer at most (validation error on user_id).
     *
     * @throws ValidationException
     */
    public static function link(Trainer $trainer, ?User $user): void
    {
        DB::transaction(function () use ($trainer, $user): void {
            if ($user !== null) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['trainer-user:'.$user->getKey()]);
                $other = Trainer::withTrashed()->where('user_id', $user->getKey())->whereKeyNot($trainer->getKey())->exists();
                if ($other) {
                    throw ValidationException::withMessages(['user_id' => self::USER_TAKEN]);
                }
            }
            $before = $trainer->user_id;
            $trainer->update(['user_id' => $user?->getKey()]);
            if ($before !== $trainer->user_id) {
                // His séances to come follow the account (Outlook).
                SeanceOutlook::touchTrainer($trainer->id);
            }
        });
    }

    /**
     * On the acceptance of an invitation: the account is linked to the
     * trainer whose person has its e-mail, when exactly one trainer has it
     * and neither is linked yet; otherwise nothing (a manager links by hand).
     */
    public static function linkInvited(User $user): void
    {
        if (self::forUser($user) !== null) {
            return;
        }
        $trainers = self::withEmail($user->email);
        if ($trainers->count() !== 1 || $trainers->first()?->user_id !== null) {
            return;
        }
        self::link($trainers->firstOrFail(), $user);
    }

    /**
     * An unavailability entered by a manager: approved at once.
     */
    public static function addUnavailability(Trainer $trainer, CarbonImmutable $from, CarbonImmutable $to, ?string $reason): TrainerUnavailability
    {
        return self::createUnavailability($trainer, $from, $to, $reason, TrainerUnavailability::APPROVED);
    }

    /**
     * An unavailability entered by the trainer himself (« Mon planning »):
     * pending until a validator decides (UnavailabilityApprovals).
     */
    public static function requestUnavailability(Trainer $trainer, CarbonImmutable $from, CarbonImmutable $to, ?string $reason): TrainerUnavailability
    {
        return self::createUnavailability($trainer, $from, $to, $reason, TrainerUnavailability::PENDING);
    }

    private static function createUnavailability(Trainer $trainer, CarbonImmutable $from, CarbonImmutable $to, ?string $reason, string $status): TrainerUnavailability
    {
        return DB::transaction(fn () => TrainerUnavailability::query()->create([
            'trainer_id' => $trainer->id, 'starts_at' => $from, 'ends_at' => $to, 'reason' => $reason, 'status' => $status,
        ]));
    }

    public static function removeUnavailability(TrainerUnavailability $unavailability): void
    {
        DB::transaction(fn () => $unavailability->delete());
    }

    /**
     * Anonymisation of people (Crm\Public\FicheLinks): the reasons of the
     * unavailabilities of their trainers (and of their refusals) are cleared.
     *
     * @param  list<string>  $personIds
     */
    public static function anonymise(array $personIds): void
    {
        $trainers = Trainer::withTrashed()->whereIn('person_id', $personIds)->pluck('id');
        TrainerUnavailability::query()->whereIn('trainer_id', $trainers)->where(fn ($q) => $q->whereNotNull('reason')->orWhereNotNull('refusal_reason'))
            ->get()->each(fn (TrainerUnavailability $u) => $u->forceFill(['reason' => null, 'refusal_reason' => null])->save());
    }

    /**
     * Declares what uses a trainer (the séances of task 3).
     *
     * @param  Closure(string): bool  $used  id of the trainer => whether it is used
     */
    public static function registerUsage(string $key, Closure $used): void
    {
        self::registry()->usages[$key] = $used;
    }

    public static function inUse(string $trainerId): bool
    {
        foreach (self::registry()->usages as $used) {
            if ($used($trainerId)) {
                return true;
            }
        }

        return false;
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
