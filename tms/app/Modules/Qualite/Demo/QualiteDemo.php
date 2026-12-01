<?php

namespace App\Modules\Qualite\Demo;

use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Qualite\Qualiopi\QualiopiFile;
use App\Modules\Qualite\Registers\Registers;
use Carbon\CarbonImmutable;

/**
 * The `qualite` contributor of the demo data (after `core`): two Qualiopi
 * indicators worked on by the direction account (1 ready, 31 in progress)
 * and one complaint, answered and closed.
 */
final class QualiteDemo
{
    public static function seed(DemoContext $context): void
    {
        $direction = $context->user('direction');
        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $file = app(QualiopiFile::class);

        $file->update(1, [
            'status' => 'ready', 'responsible_user_id' => $direction->id, 'review_on' => $today->addMonths(6)->toDateString(),
            'notes' => 'Programmes, tarifs et délais d\'accès publiés sur le site et dans les plaquettes.',
        ], $direction);
        $file->update(31, [
            'status' => 'in_progress', 'responsible_user_id' => $direction->id,
            'notes' => 'Registre des réclamations tenu dans l\'application ; procédure de traitement à formaliser.',
        ], $direction);

        app(Registers::class)->saveComplaint(null, [
            'received_on' => $today->subDays(20)->toDateString(),
            'channel_id' => ReferenceItem::query()->where('list', ReferenceList::ComplaintChannel)->where('is_active', true)->orderBy('position')->value('id'),
            'complainant' => 'Stagiaire de la session inter',
            'subject' => 'Salle de formation trop froide',
            'description' => 'La salle était mal chauffée le matin du premier jour.',
            'status' => 'closed',
            'response' => 'Chauffage réglé avec le gestionnaire du bâtiment, réponse envoyée au stagiaire.',
            'responded_on' => $today->subDays(18)->toDateString(),
        ], $direction);
    }
}
