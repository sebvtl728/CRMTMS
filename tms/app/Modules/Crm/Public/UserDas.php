<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Visibility\FollowedDas;

/**
 * DAS followed by a user (« Ses DAS » scope of the other modules: a session
 * or a dossier of one of these DAS).
 */
final class UserDas
{
    /** @var array<string, array{label: string, holders: \Closure(): array<string, list<string>>}> */
    private static array $sources = [];

    /**
     * Another module owns the DAS of some accounts (Sessions: an account linked
     * to a trainer record takes the DAS of that record), declared in its
     * boot(); same key = replaced. $holders maps each account it owns (user id)
     * to its DAS ids, in one query; $label says where they are managed.
     *
     * @param  \Closure(): array<string, list<string>>  $holders
     */
    public static function registerSource(string $key, string $label, \Closure $holders): void
    {
        self::$sources[$key] = ['label' => $label, 'holders' => $holders];
    }

    /**
     * Every account whose DAS a module owns, in one query per source.
     *
     * @return array<string, array{label: string, das_ids: list<string>}> keyed by user id
     */
    public static function owned(): array
    {
        $owned = [];
        foreach (self::$sources as $source) {
            foreach (($source['holders'])() as $userId => $dasIds) {
                $current = $owned[(string) $userId]['das_ids'] ?? [];
                $owned[(string) $userId] = ['label' => $owned[(string) $userId]['label'] ?? $source['label'], 'das_ids' => array_values(array_unique([...$current, ...array_map('strval', $dasIds)]))];
            }
        }

        return $owned;
    }

    /**
     * Where the DAS of $user are managed when a module owns them (« la fiche
     * formateur »), null when they are ticked on the users page.
     */
    public static function managedBy(User $user): ?string
    {
        return self::owned()[(string) $user->getKey()]['label'] ?? null;
    }

    /**
     * The DAS of $user for every « Ses DAS » scope: those of the module that
     * owns its account, otherwise those ticked on the users page.
     *
     * @return list<string> ids of the DAS followed by $user
     */
    public static function ids(User $user): array
    {
        return self::owned()[(string) $user->getKey()]['das_ids'] ?? FollowedDas::ids($user);
    }

    /**
     * Who follows each DAS of the current organisme (same rule as ids()).
     *
     * @return array<string, list<string>> user ids keyed by DAS id
     */
    public static function followers(): array
    {
        $owned = array_map(fn (array $o) => $o['das_ids'], self::owned());

        $followers = [];
        foreach (FollowedDas::followers() as $dasId => $userIds) {
            foreach ($userIds as $userId) {
                if (! array_key_exists($userId, $owned)) {
                    $followers[$dasId][] = $userId;
                }
            }
        }
        foreach ($owned as $userId => $dasIds) {
            foreach ($dasIds as $dasId) {
                $followers[(string) $dasId][] = (string) $userId;
            }
        }

        return $followers;
    }
}
