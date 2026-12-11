<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Closure;

/**
 * Kinds of opportunity other modules declare (« appel d'offres » of the
 * Marchés module…), each with its own stage list, without the CRM knowing
 * them. « standard » is the CRM's own kind, on the pipeline stages; an
 * unknown kind (module removed) falls back to it.
 */
final class OpportunityKinds
{
    public const STANDARD = 'standard';

    /** @var array<string, array{label: string, stages: ReferenceList, canCreate: (Closure(User): bool)|null, createUrl: ?string, beforeMove: (Closure(string, ReferenceItem): void)|null}> */
    private array $kinds = [];

    /**
     * @param  (Closure(User): bool)|null  $canCreate  whether a user may create one (button « Nouveau … » to $createUrl)
     * @param  (Closure(string, ReferenceItem): void)|null  $beforeMove  checks a move of an opportunity (its id) to a stage, throws a ValidationException to refuse it
     */
    public static function register(string $kind, string $label, ReferenceList $stages, ?Closure $canCreate = null, ?string $createUrl = null, ?Closure $beforeMove = null): void
    {
        self::registry()->kinds[$kind] = ['label' => $label, 'stages' => $stages, 'canCreate' => $canCreate, 'createUrl' => $createUrl, 'beforeMove' => $beforeMove];
    }

    /** Runs the check the kind declared before a move (throws to refuse it). */
    public static function beforeMove(string $kind, string $opportunityId, ReferenceItem $to): void
    {
        $check = self::registry()->kinds[$kind]['beforeMove'] ?? null;
        if ($check !== null) {
            $check($opportunityId, $to);
        }
    }

    public static function stagesOf(?string $kind): ReferenceList
    {
        return self::registry()->kinds[$kind ?? self::STANDARD]['stages'] ?? ReferenceList::PipelineStage;
    }

    /**
     * Every stage list in use: the pipeline, then those of the declared kinds.
     *
     * @return list<ReferenceList>
     */
    public static function stageLists(): array
    {
        $lists = [ReferenceList::PipelineStage];
        foreach (self::registry()->kinds as $data) {
            if (! in_array($data['stages'], $lists, true)) {
                $lists[] = $data['stages'];
            }
        }

        return $lists;
    }

    public static function exists(string $kind): bool
    {
        return $kind === self::STANDARD || isset(self::registry()->kinds[$kind]);
    }

    public static function label(string $kind): string
    {
        return self::registry()->kinds[$kind]['label'] ?? 'Opportunité';
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        $options = [['value' => self::STANDARD, 'label' => 'Opportunité']];
        foreach (self::registry()->kinds as $kind => $data) {
            $options[] = ['value' => $kind, 'label' => $data['label']];
        }

        return $options;
    }

    /**
     * Kinds the user may create, other than « standard ».
     *
     * @return list<array{value: string, label: string, url: string}>
     */
    public static function creatable(User $user): array
    {
        $out = [];
        foreach (self::registry()->kinds as $kind => $data) {
            if ($data['canCreate'] !== null && $data['createUrl'] !== null && ($data['canCreate'])($user)) {
                $out[] = ['value' => $kind, 'label' => $data['label'], 'url' => $data['createUrl']];
            }
        }

        return $out;
    }

    /** Tests: forget the declared kinds. */
    public static function flush(): void
    {
        self::registry()->kinds = [];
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
