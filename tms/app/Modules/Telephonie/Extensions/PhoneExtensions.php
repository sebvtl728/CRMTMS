<?php

namespace App\Modules\Telephonie\Extensions;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Wazo\Data\PhoneUser;
use App\Modules\Connectors\Wazo\WazoClient;
use App\Modules\Connectors\Wazo\WazoConnector;
use App\Modules\Connectors\Wazo\WazoFailed;
use App\Modules\Connectors\Wazo\WazoRetryLater;
use App\Modules\Core\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The links between the active accounts and the users of the phone system.
 * The list of the phone system is read at each display and each saving; it
 * is never kept.
 */
final class PhoneExtensions
{
    public const NOT_CONFIGURED = 'Configurez d\'abord le connecteur Wazo.';

    public const DISABLED = 'Activez d\'abord le connecteur Wazo.';

    public function __construct(private readonly WazoClient $wazo) {}

    /**
     * @return array{error: string|null, phoneUsers: list<array{id: string, label: string}>, rows: list<array<string, mixed>>}
     */
    public function page(): array
    {
        $error = null;
        $phoneUsers = [];
        try {
            $phoneUsers = $this->phoneUsers();
        } catch (WazoFailed|WazoRetryLater $e) {
            $error = $e->getMessage();
        }

        $accounts = $this->accounts()->orderBy('name')->get(['id', 'name', 'email']);
        $links = PhoneExtension::query()->whereIn('user_id', $accounts->modelKeys())->get()->keyBy('user_id');
        $free = array_diff_key($phoneUsers, $links->keyBy('phone_user_id')->all());
        $byEmail = collect($free)->filter(fn (PhoneUser $p): bool => $p->email !== null)->groupBy(fn (PhoneUser $p): string => mb_strtolower((string) $p->email));

        return [
            'error' => $error,
            'phoneUsers' => array_values(array_map(fn (PhoneUser $p): array => [
                'id' => $p->id,
                'label' => $p->extension === null ? $p->name : "{$p->name} ({$p->extension})",
            ], $phoneUsers)),
            'rows' => $accounts->map(function (User $account) use ($links, $phoneUsers, $byEmail, $error): array {
                $link = $links->get($account->id);
                $same = $byEmail->get(mb_strtolower($account->email));

                return [
                    'user_id' => $account->id,
                    'name' => $account->name,
                    'phone_user_id' => $link?->phone_user_id,
                    'phone_name' => $link?->phone_name,
                    'missing' => $link !== null && $error === null && ! isset($phoneUsers[$link->phone_user_id]),
                    'suggested_id' => $link === null && $same?->count() === 1 ? $same->first()?->id : null,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Sets the phone user of each account given (« to », null: none); the
     * other accounts keep theirs. « from » is what the page showed: a link
     * changed by someone else meanwhile is refused, never overwritten.
     *
     * @param  array<string, array{from: string|null, to: string|null}>  $changes  by account id
     *
     * @throws ValidationException
     */
    public function save(array $changes): void
    {
        try {
            $phoneUsers = $this->phoneUsers();
        } catch (WazoFailed|WazoRetryLater $e) {
            throw self::refused($e->getMessage());
        }
        $links = array_map(fn (array $change): ?string => $change['to'], $changes);
        $wanted = array_filter($links, fn (?string $id): bool => $id !== null);
        if (count(array_unique($wanted)) !== count($wanted)) {
            throw self::refused('Un même poste est choisi pour deux utilisateurs.');
        }

        DB::transaction(function () use ($changes, $links, $wanted, $phoneUsers): void {
            // One saving at a time: two administrators never collide on the unique keys.
            $this->config(lock: true);
            $active = $this->accounts()->pluck('id')->all();
            if (array_diff(array_keys($links), $active) !== []) {
                throw self::refused('Un des utilisateurs n\'existe plus : rechargez la page.');
            }

            $current = PhoneExtension::query()->get()->keyBy('user_id');
            foreach ($changes as $userId => $change) {
                if ($current->get($userId)?->phone_user_id !== $change['from']) {
                    throw self::refused('Une liaison a été modifiée entre-temps : vérifiez la liste, puis enregistrez de nouveau.');
                }
            }
            foreach ($current as $userId => $link) {
                if (array_key_exists($userId, $links)) {
                    if ($links[$userId] !== $link->phone_user_id) {
                        $link->delete();
                    }
                } elseif (in_array($link->phone_user_id, $wanted, true)) {
                    if (in_array($userId, $active, true)) {
                        throw self::refused("Le poste « {$link->phone_name} » est déjà relié à un autre utilisateur.");
                    }
                    $link->delete(); // held by a deactivated account
                }
            }
            foreach ($wanted as $userId => $phoneUserId) {
                if ($current->get($userId)?->phone_user_id === $phoneUserId) {
                    continue;
                }
                $phoneUser = $phoneUsers[$phoneUserId] ?? throw self::refused('Un des postes choisis n\'existe plus sur le standard : rechargez la page.');
                PhoneExtension::query()->create(['user_id' => $userId, 'phone_user_id' => $phoneUserId, 'phone_name' => $phoneUser->name]);
            }
        });
    }

    /**
     * @return array<string, PhoneUser> keyed by id
     *
     * @throws WazoFailed|WazoRetryLater
     */
    private function phoneUsers(): array
    {
        $config = $this->config() ?? throw new WazoFailed(self::NOT_CONFIGURED, configuration: true);
        if (! $config->enabled) {
            throw new WazoFailed(self::DISABLED, configuration: true);
        }

        return array_column($this->wazo->users($config), null, 'id');
    }

    private function config(bool $lock = false): ?ConnectorConfig
    {
        return ConnectorConfig::query()->where('connector_key', WazoConnector::key())->whereNull('company_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    /** @return Builder<User> */
    private function accounts(): Builder
    {
        return User::query()->whereNull('deactivated_at');
    }

    private static function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['links' => $message]);
    }
}
