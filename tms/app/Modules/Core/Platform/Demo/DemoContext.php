<?php

namespace App\Modules\Core\Platform\Demo;

use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * What the demo contributors share during one `tms:demo:seed` run, in the
 * current organisme: the demo accounts (`<key>@demo.test`), the ids passed
 * from one module to the next (set/get, keys prefixed by the module:
 * `catalogue.training_ids`, `core.formateur_user_id`…) and the notes shown
 * at the end (a step skipped, e.g. no PDF engine).
 */
final class DemoContext
{
    public const DOMAIN = 'demo.test';

    /** The demo accounts, by key (CoreDemo creates them). */
    public const USERS = ['admin', 'direction', 'commercial', 'charge', 'assistant', 'responsable_das', 'formateur', 'custom'];

    /** @var array<string, mixed> */
    private array $values = [];

    /** @var list<string> */
    private array $notes = [];

    /**
     * @param  string  $password  of every demo account (never stored in clear)
     * @param  string|null  $totpSecret  of the accounts whose role requires 2FA
     */
    public function __construct(public readonly string $password, public readonly ?string $totpSecret) {}

    public static function email(string $key): string
    {
        return $key.'@'.self::DOMAIN;
    }

    /** Whether the demo data is already there (its `commercial` account, role Admin (bureau), exists). */
    public static function present(): bool
    {
        return User::query()->where('email', self::email('commercial'))->exists();
    }

    public function user(string $key): User
    {
        if (! in_array($key, self::USERS, true)) {
            throw new LogicException("Compte de démonstration inconnu : {$key}.");
        }

        return User::query()->where('email', self::email($key))->firstOrFail();
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    public function get(string $key): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            throw new LogicException("Jeu de démonstration : « {$key} » n'a pas été fourni par un contributeur précédent.");
        }

        return $this->values[$key];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    /**
     * Runs $fn signed in as the demo account $key (created_by, responsible
     * and journal follow it), then signs out.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function as(string $key, callable $fn): mixed
    {
        Auth::setUser($this->user($key));
        try {
            return $fn();
        } finally {
            Auth::forgetUser();
        }
    }

    /** A note printed at the end of the run (a step skipped and why). */
    public function note(string $message): void
    {
        $this->notes[] = $message;
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }
}
