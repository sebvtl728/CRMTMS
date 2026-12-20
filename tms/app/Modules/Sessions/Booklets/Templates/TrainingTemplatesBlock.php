<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Permissions;

/**
 * « Modèles de livret » block of the training page (Catalogue\TrainingBlocks):
 * the template used for each kind and why. The link only to whom may edit
 * the templates; null to whom neither edits them nor follows the booklets.
 */
final class TrainingTemplatesBlock
{
    /** The right that opens « Modèles de livret » (routes/sessions.php). */
    private const EDIT = 'admissions.settings';

    private const WHY = ['training' => 'Choisi pour cette formation', 'das' => 'Modèle de son DAS', 'default' => 'Modèle par défaut'];

    /** @return array{title: string, data: array<string, mixed>}|null */
    public static function for(string $trainingId, User $viewer): ?array
    {
        $edits = $viewer->can(self::EDIT);
        if (! $edits && ! $viewer->can(Permissions::BOOKLETS_MANAGE)) {
            return null;
        }
        $training = app(Trainings::class)->find($trainingId);

        return ['title' => 'Modèles de livret', 'data' => ['rows' => array_map(function (BookletKind $kind) use ($trainingId, $edits, $training): array {
            ['template' => $template, 'why' => $why] = app(BookletTemplates::class)->resolve([$trainingId], $kind)[$trainingId];

            return [
                'kind' => $kind->label(), 'name' => $template->name, 'why' => self::WHY[$why],
                'href' => $edits ? route('sessions.booklet-templates.edit', $template->id, false) : null,
                'note' => $kind === BookletKind::Centre && ! ($training->followUpBooklet ?? false)
                    ? 'Sert dès que « Livret de suivi (centre) » est coché dans la formation.' : null,
            ];
        }, BookletKind::cases())]];
    }
}
