<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Access\AccessScope;
use LogicException;

/**
 * Registry of the user guide sections; each module declares its own in boot().
 * for() keeps what a reader may see: its audience (trainer-only or not, when
 * the section says), every required right, and the scope of the first one
 * when the section limits it.
 */
final class UserGuide
{
    /** @var array<string, GuideSection> */
    private static array $sections = [];

    /**
     * The same section again is ignored (the application boots again, in the
     * tests, with the registry kept); another one under the same key is refused.
     */
    public static function register(GuideSection $section): void
    {
        if (isset(self::$sections[$section->key])) {
            if (self::$sections[$section->key] == $section) {
                return;
            }
            throw new LogicException("Section de guide déjà déclarée : {$section->key}.");
        }
        self::$sections[$section->key] = $section;
    }

    public static function forget(string $key): void
    {
        unset(self::$sections[$key]);
    }

    /** @return list<GuideSection> */
    public static function sections(): array
    {
        return array_values(self::$sections);
    }

    /**
     * @return list<array{chapter: string, sections: list<array{section: GuideSection, scope_note: ?string}>}>
     */
    public static function for(GuideReader $reader): array
    {
        $chapters = [];
        $trainerOnly = null;
        foreach (self::$sections as $section) {
            if ($section->trainerOnly !== null && $section->trainerOnly !== ($trainerOnly ??= $reader->trainerOnly())) {
                continue;
            }
            $scope = null;
            foreach ($section->requires as $permission) {
                if (! $reader->holds($permission)) {
                    continue 2;
                }
            }
            if ($section->requires !== []) {
                $scope = $reader->scope($section->requires[0]);
            }
            if ($section->scopes !== null && ($scope === null || ! in_array($scope, $section->scopes, true))) {
                continue;
            }
            $chapters[$section->chapter][] = ['section' => $section, 'scope_note' => $scope === null ? null : self::scopeNote($scope)];
        }

        $result = [];
        foreach ($chapters as $chapter => $sections) {
            usort($sections, fn (array $a, array $b) => $a['section']->order <=> $b['section']->order);
            $result[] = ['chapter' => (string) $chapter, 'sections' => $sections];
        }

        return $result;
    }

    public static function scopeNote(AccessScope $scope): string
    {
        return match ($scope) {
            AccessScope::Own => 'Vous voyez les éléments dont vous êtes responsable ou que vous avez créés.',
            AccessScope::Das => 'Vous voyez les éléments des DAS que vous suivez.',
            AccessScope::All => "Vous voyez tout l'organisme.",
            AccessScope::Trainer => 'Vous voyez les séances que vous animez.',
        };
    }
}
