<?php

namespace App\Modules\Catalogue\Demo;

use App\Modules\Catalogue\Brochures\BrochureStore;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use Illuminate\Http\UploadedFile;

/**
 * The `catalogue` contributor of the demo data: five trainings spread over
 * the DAS (the second one with a centre follow-up booklet) and one brochure (a fictitious PDF of tests/Fixtures/demo). Gives
 * `catalogue.training_ids` (in this order) and `catalogue.brochure_id`.
 */
final class CatalogueDemo
{
    public const BROCHURE_FIXTURE = 'tests/Fixtures/demo/plaquette.pdf';

    /** @var list<array{code: string, title: string, das: int, hours: string, days: string, company: string, individual: string, objectives: string}> */
    private const TRAININGS = [
        ['code' => 'HACCP14', 'title' => 'Hygiène alimentaire HACCP en restauration commerciale', 'das' => 2, 'hours' => '14.00', 'days' => '2.00', 'company' => '450.00', 'individual' => '390.00',
            'objectives' => 'Identifier les dangers alimentaires et appliquer le plan de maîtrise sanitaire.'],
        ['code' => 'PE20', 'title' => 'Permis d\'exploitation', 'das' => 2, 'hours' => '20.00', 'days' => '3.00', 'company' => '750.00', 'individual' => '690.00',
            'objectives' => 'Connaître les obligations légales de l\'exploitant d\'un débit de boissons.'],
        ['code' => 'EXCEL14', 'title' => 'Excel perfectionnement', 'das' => 0, 'hours' => '14.00', 'days' => '2.00', 'company' => '420.00', 'individual' => '380.00',
            'objectives' => 'Construire des tableaux de bord et des tableaux croisés dynamiques.'],
        ['code' => 'MGT21', 'title' => 'Manager une équipe au quotidien', 'das' => 1, 'hours' => '21.00', 'days' => '3.00', 'company' => '980.00', 'individual' => '890.00',
            'objectives' => 'Animer, motiver et accompagner une équipe de proximité.'],
        ['code' => 'VAE24', 'title' => 'Accompagnement à la VAE', 'das' => 3, 'hours' => '24.00', 'days' => '4.00', 'company' => '1200.00', 'individual' => '1100.00',
            'objectives' => 'Préparer le dossier de validation et l\'entretien avec le jury.'],
    ];

    public static function seed(DemoContext $context): void
    {
        $das = ReferenceItem::query()->where('list', ReferenceList::Das)->where('is_active', true)->orderBy('position')->pluck('id')->all();
        if ($das === []) {
            $context->note('Catalogue : aucun DAS actif, formations non créées.');

            return;
        }

        $context->as('admin', function () use ($context, $das): void {
            $ids = [];
            foreach (self::TRAININGS as $i => $t) {
                $training = Training::query()->create([
                    'code' => $t['code'], 'title' => $t['title'], 'das_id' => $das[$t['das'] % count($das)],
                    'duration_hours' => $t['hours'], 'duration_days' => $t['days'],
                    'price_company' => $t['company'], 'price_individual' => $t['individual'],
                    'objectives' => [$t['objectives']], 'audience' => 'Tout public', 'prerequisites' => 'Aucun',
                    // The second one opens a centre follow-up booklet for its trainees.
                    'follow_up_booklet' => $i === 1,
                ]);
                $ids[] = $training->id;
            }
            $context->set('catalogue.training_ids', $ids);

            $path = base_path(self::BROCHURE_FIXTURE);
            if (! is_file($path)) {
                $context->note('Catalogue : plaquette non créée (fichier '.self::BROCHURE_FIXTURE.' absent).');

                return;
            }
            $first = Training::query()->findOrFail($ids[0]);
            $brochure = app(BrochureStore::class)->create('Plaquette '.$first->title, new UploadedFile($path, 'plaquette-demo.pdf', 'application/pdf', null, true), [$first->id], [$first->das_id]);
            $context->set('catalogue.brochure_id', $brochure->id);
        });
    }
}
