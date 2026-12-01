<?php

namespace App\Modules\Core\Platform\Demo;

use LogicException;

/**
 * The demo data of the sandbox (`tms:demo:seed`): each module declares its
 * contributor in the boot of its provider, Core first (`core`). A
 * contributor writes through its own module's services only, and passes the
 * ids the next ones need through DemoContext::set/get (never a table name of
 * another module).
 *
 * Contributors run in registration order; one declaring `$after` waits for
 * those keys (a module booted before the one it needs, e.g. the CRM quotes
 * need the catalogue's trainings). Registering a key again replaces it.
 */
final class DemoData
{
    /** @var array<string, array{seed: callable(DemoContext): void, after: list<string>}> */
    private static array $contributors = [];

    /**
     * @param  callable(DemoContext): void  $seed
     * @param  list<string>  $after  keys that must run first (ignored when not registered)
     */
    public static function register(string $key, callable $seed, array $after = []): void
    {
        self::$contributors[$key] = ['seed' => $seed, 'after' => $after];
    }

    /**
     * The keys in the order they run.
     *
     * @return list<string>
     */
    public static function order(): array
    {
        $pending = self::$contributors;
        $done = [];
        while ($pending !== []) {
            $ready = null;
            foreach ($pending as $key => $contributor) {
                $waiting = array_filter($contributor['after'], fn (string $k) => isset(self::$contributors[$k]) && ! in_array($k, $done, true));
                if ($waiting === []) {
                    $ready = $key;
                    break;
                }
            }
            if ($ready === null) {
                throw new LogicException('Jeu de démonstration : dépendances circulaires entre '.implode(', ', array_keys($pending)).'.');
            }
            $done[] = $ready;
            unset($pending[$ready]);
        }

        return $done;
    }

    public static function run(DemoContext $context): void
    {
        foreach (self::order() as $key) {
            (self::$contributors[$key]['seed'])($context);
        }
    }
}
