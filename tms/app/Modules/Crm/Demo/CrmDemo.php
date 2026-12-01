<?php

namespace App\Modules\Crm\Demo;

use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Access\RoleMatrix;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Documents\PdfRenderingFailed;
use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Crm\Activities\ActivityRecorder;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteTransitions;
use App\Modules\Crm\Quotes\QuoteWriter;
use App\Modules\Crm\Support\DasLinks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The `crm` contributor of the demo data (after `core` and `catalogue`):
 * 8 fictitious entreprises, 12 interlocuteurs, 6 opportunities over the
 * pipeline (one won, one lost), 3 quotes (draft, sent, accepted) on the
 * catalogue's trainings and 8 actions (2 meetings this week). Grants the
 * custom role « Consulter les fiches » and the DAS followed by the
 * responsable DAS. Everything is made by, and belongs to, the Chargé de
 * relations account (`charge`), so that his « Ses fiches » screens are full.
 *
 * Sending a quote renders its PDF: without the PDF engine, the sent and the
 * accepted quotes stay drafts and a note says so. Gives `crm.organisation_ids`,
 * `crm.person_ids`, `crm.accepted_quote_id` (null when not accepted).
 */
final class CrmDemo
{
    /** @var list<array{0: string, 1: string, 2: string}> name, postal code, city */
    private const ORGANISATIONS = [
        ['Hôtel des Tilleuls', '74000', 'Annecy'],
        ['Brasserie du Port', '13002', 'Marseille'],
        ['Restaurant La Table Verte', '69002', 'Lyon'],
        ['Transports Alpins Démo', '38000', 'Grenoble'],
        ['Clinique du Parc Démo', '33000', 'Bordeaux'],
        ['Mairie de Valfleurie', '01000', 'Bourg-en-Bresse'],
        ['Atelier Mécanique Démo', '42000', 'Saint-Étienne'],
        ['Boulangerie Les Épis', '73000', 'Chambéry'],
    ];

    /** @var list<array{0: string, 1: string, 2: int, 3: string}> first name, last name, organisation index, job title */
    private const PEOPLE = [
        ['Léa', 'Fabre', 0, 'Directrice'], ['Paul', 'Garnier', 0, 'Chef de cuisine'],
        ['Inès', 'Perrin', 1, 'Gérante'], ['Marc', 'Chevalier', 1, 'Responsable de salle'],
        ['Julie', 'Masson', 2, 'Gérante'], ['Thomas', 'Robin', 3, 'Responsable RH'],
        ['Sarah', 'Blanc', 3, 'Assistante RH'], ['Nicolas', 'Guérin', 4, 'Directeur des soins'],
        ['Chloé', 'Muller', 5, 'Responsable formation'], ['Antoine', 'Henry', 6, 'Gérant'],
        ['Manon', 'Roussel', 7, 'Gérante'], ['Lucas', 'Faure', 7, 'Boulanger'],
    ];

    /** The interlocuteur (index in PEOPLE) of each opportunity, at its entreprise. */
    private const CONTACT_OF = [0, 2, 4, 5, 7, 8];

    public static function seed(DemoContext $context): void
    {
        $das = ReferenceItem::query()->where('list', ReferenceList::Das)->where('is_active', true)->orderBy('position')->pluck('id')->all();
        $stages = ReferenceItem::query()->where('list', ReferenceList::PipelineStage)->where('is_active', true)->orderBy('position')->get();
        $open = $stages->filter(fn (ReferenceItem $s) => OpportunityStage::outcome($s) === null)->values();
        $won = OpportunityStage::closingStage('won');
        $lost = OpportunityStage::closingStage('lost');
        if ($das === [] || $open->count() < 3 || $won === null || $lost === null) {
            $context->note('CRM : référentiels (DAS, étapes du pipeline) incomplets, données commerciales non créées.');

            return;
        }

        self::grantCustomRole($context);
        self::followDas($context, $das[0]);

        [$organisations, $people] = $context->as('charge', fn () => self::fiches($context, $das));
        $context->set('crm.organisation_ids', array_map(fn (Organisation $o) => $o->id, $organisations));
        $context->set('crm.person_ids', array_map(fn (Person $p) => $p->id, $people));

        $context->as('charge', function () use ($context, $organisations, $people, $das, $open, $won, $lost): void {
            $opportunities = self::opportunities($context, $organisations, $people, $das, $open, $won, $lost);
            self::quotes($context, $opportunities, $people, $won);
            self::activities($context, $organisations, $opportunities);
        });
    }

    private static function grantCustomRole(DemoContext $context): void
    {
        $role = RoleModel::query()->findOrFail($context->get('core.custom_role_id'));
        app(RoleMatrix::class)->set($role, Permissions::FICHES_VIEW, true);
    }

    /** The responsable DAS follows the first DAS (as Administration › Utilisateurs does). */
    private static function followDas(DemoContext $context, string $dasId): void
    {
        DB::table('user_das')->insert(['tenant_id' => app(TenantContext::class)->id(), 'user_id' => $context->user('responsable_das')->id, 'das_id' => $dasId]);
    }

    /**
     * @param  list<string>  $das
     * @return array{0: list<Organisation>, 1: list<Person>}
     */
    private static function fiches(DemoContext $context, array $das): array
    {
        $links = app(DasLinks::class);
        $responsible = $context->user('charge')->id;
        $organisations = [];
        foreach (self::ORGANISATIONS as $i => [$name, $postalCode, $city]) {
            $organisation = Organisation::query()->create([
                'name' => $name, 'postal_code' => $postalCode, 'city' => $city, 'address_line1' => ($i + 1).' rue de la Démonstration',
                'email' => 'contact@'.Str::slug($name).'.test', 'status' => $i < 5 ? 'client' : 'prospect',
                'responsible_user_id' => $responsible,
            ]);
            $links->sync($organisation, [$das[$i % count($das)]]);
            $organisations[] = $organisation;
        }

        $people = [];
        foreach (self::PEOPLE as [$first, $last, $index, $job]) {
            $email = Str::slug($first.'.'.$last, '.').'@'.Str::slug(self::ORGANISATIONS[$index][0]).'.test';
            $person = Person::query()->create([
                'first_name' => $first, 'last_name' => $last, 'email' => $email,
                'responsible_user_id' => $organisations[$index]->responsible_user_id,
            ]);
            Affiliation::query()->create(['person_id' => $person->id, 'organisation_id' => $organisations[$index]->id, 'job_title' => $job]);
            $people[] = $person;
        }

        return [$organisations, $people];
    }

    /**
     * Six opportunities: the first open stages, one at the quote stage (its quote is sent), one won (accepted quote), one lost.
     *
     * @param  list<Organisation>  $organisations
     * @param  list<Person>  $people
     * @param  list<string>  $das
     * @param  Collection<int, ReferenceItem>  $open
     * @return list<Opportunity>
     */
    private static function opportunities(DemoContext $context, array $organisations, array $people, array $das, $open, ReferenceItem $won, ReferenceItem $lost): array
    {
        $stages = app(OpportunityStage::class);
        $titles = ['Formation HACCP pour l\'équipe', 'Permis d\'exploitation du gérant', 'Excel pour le service RH', 'Management des chefs d\'équipe', 'Plan de formation 2027', 'Accompagnement VAE'];
        $opportunities = [];
        foreach ($titles as $i => $title) {
            $organisation = $organisations[$i];
            $opportunities[] = $stages->create([
                'organisation_id' => $organisation->id, 'title' => $title,
                'das_id' => $das[$i % count($das)], 'stage_id' => $open[min($i, 2)]->id, 'amount' => (string) (1500 + 900 * $i).'.00',
                'expected_close_on' => CarbonImmutable::now(config('app.timezone'))->addDays(15 + 10 * $i)->toDateString(),
                'responsible_user_id' => $organisation->responsible_user_id,
            ], [$people[self::CONTACT_OF[$i]]->id]);
        }
        $lossReason = ReferenceItem::query()->where('list', ReferenceList::LossReason)->where('is_active', true)->orderBy('position')->value('id');
        $stages->move($opportunities[5], $lost, is_string($lossReason) ? $lossReason : null, 'Budget reporté à l\'an prochain.', null);
        $context->set('crm.opportunity_ids', array_map(fn (Opportunity $o) => $o->id, $opportunities));

        return $opportunities;
    }

    /**
     * Draft on the 3rd opportunity, sent on the 4th, accepted on the 5th (then won).
     *
     * @param  list<Opportunity>  $opportunities
     * @param  list<Person>  $people
     */
    private static function quotes(DemoContext $context, array $opportunities, array $people, ReferenceItem $won): void
    {
        $writer = app(QuoteWriter::class);
        $transitions = app(QuoteTransitions::class);
        $company = Company::query()->where('is_default', true)->firstOrFail();
        /** @var list<string> $ids */
        $ids = $context->has('catalogue.training_ids') ? $context->get('catalogue.training_ids') : [];
        $trainings = app(Trainings::class)->findMany($ids);
        $training = fn (int $n): ?TrainingData => isset($ids[$n]) ? ($trainings[$ids[$n]] ?? null) : null;
        $today = CarbonImmutable::now(config('app.timezone'));
        $context->set('crm.accepted_quote_id', null);

        self::quote($writer, $opportunities[2], $company, $people[self::CONTACT_OF[2]], $training(2), $today);
        $sent = self::quote($writer, $opportunities[3], $company, $people[self::CONTACT_OF[3]], $training(3), $today);
        $accepted = self::quote($writer, $opportunities[4], $company, $people[self::CONTACT_OF[4]], $training(0), $today);

        try {
            foreach ([$sent, $accepted] as $quote) {
                DB::transaction(fn () => $transitions->send($quote, self::message($quote, $people)));
            }
            $transitions->accept($accepted, $today);
            app(OpportunityStage::class)->move($opportunities[4], $won, null, null, $today);
            $context->set('crm.accepted_quote_id', $accepted->id);
        } catch (PdfRenderingFailed) {
            $context->note('CRM : moteur PDF indisponible, devis envoyé et devis accepté laissés en brouillon (opportunité gagnée sans devis).');
            app(OpportunityStage::class)->move($opportunities[4], $won, null, null, $today);
        }
    }

    private static function quote(QuoteWriter $writer, Opportunity $opportunity, Company $company, Person $contact, ?TrainingData $training, CarbonImmutable $today): Quote
    {
        $price = $training->price_company_cents ?? 90000;

        return $writer->create($opportunity, $company, [
            'contact_person_id' => $contact->id,
            'issued_on' => $today->toDateString(),
            'valid_until' => $today->addDays($company->quote_validity_days)->toDateString(),
            'notes' => null,
            'lines' => [[
                'training_id' => $training?->id, 'das_id' => $training->das_id ?? $opportunity->das_id,
                'label' => $training->title ?? $opportunity->title, 'description' => null,
                'quantity' => '3.00', 'unit' => 'stagiaire', 'unit_price' => number_format($price / 100, 2, '.', ''),
                'discount_percent' => '0.00', 'vat_rate' => '20.00',
            ]],
        ]);
    }

    /**
     * @param  list<Person>  $people
     * @return array{to: string, cc: list<string>, subject: string, body: string}
     */
    private static function message(Quote $quote, array $people): array
    {
        $contact = collect($people)->first(fn (Person $p) => $p->id === $quote->contact_person_id);

        return [
            'to' => (string) ($contact->email ?? 'contact@demo.test'),
            'cc' => [],
            'subject' => 'Votre devis '.$quote->number,
            'body' => "Bonjour,\n\nVeuillez trouver ci-joint notre proposition.\n\nCordialement,",
        ];
    }

    /**
     * Eight actions: 2 meetings this week, 3 calls done, 3 to do (one late).
     *
     * @param  list<Organisation>  $organisations
     * @param  list<Opportunity>  $opportunities
     */
    private static function activities(DemoContext $context, array $organisations, array $opportunities): void
    {
        $types = ReferenceItem::query()->where('list', ReferenceList::ActionType)->where('is_active', true)->orderBy('position')->get();
        $planning = fn (string $kind) => $types->first(fn (ReferenceItem $t) => ($t->meta['planning'] ?? null) === $kind);
        $meeting = $planning('meeting');
        $call = $planning('call') ?? $types->first();
        $other = $types->first(fn (ReferenceItem $t) => ($t->meta['planning'] ?? null) === null) ?? $types->first();
        if ($meeting === null || $call === null || $other === null) {
            $context->note('CRM : types d\'action « rendez-vous » ou « appel » absents, actions non créées.');

            return;
        }
        $result = ReferenceItem::query()->where('list', ReferenceList::ActionResult)->where('is_active', true)->orderBy('position')->value('id');
        $now = CarbonImmutable::now(config('app.timezone'));
        $week = $now->startOfWeek();
        $charge = $context->user('charge')->id;

        $actions = [
            [$meeting, 'Rendez-vous de présentation de l\'offre', 2, $week->addDays(3)->setTime(10, 0), null, 'Hôtel des Tilleuls, Annecy'],
            [$meeting, 'Rendez-vous de lancement du plan de formation', 3, $week->addDays(4)->setTime(14, 30), null, 'Sur place'],
            [$call, 'Qualification du besoin', 0, $now->subDays(12)->setTime(9, 30), true, null],
            [$call, 'Point sur le financement OPCO', 1, $now->subDays(6)->setTime(11, 0), true, null],
            [$call, 'Retour sur la proposition', 4, $now->subDays(2)->setTime(16, 0), true, null],
            [$call, 'Relance du devis', 3, $now->subDays(1)->setTime(9, 0), null, null],
            [$other, 'Envoyer le programme détaillé', 0, $now->addDays(2)->setTime(9, 0), null, null],
            [$other, 'Préparer la proposition pour 2027', 5, $now->addDays(9)->setTime(10, 0), null, null],
        ];
        $recorder = app(ActivityRecorder::class);
        foreach ($actions as [$type, $subject, $i, $dueAt, $done, $location]) {
            $recorder->create([
                'type_id' => $type->id, 'subject' => $subject,
                'organisation_id' => $organisations[$i]->id, 'opportunity_id' => $opportunities[$i]->id ?? null,
                'due_at' => $dueAt, 'done_at' => $done === true ? $dueAt : null,
                'result_id' => $done === true && is_string($result) ? $result : null,
                'report' => $done === true ? 'Échange positif, besoin confirmé.' : null,
                'duration_minutes' => $type->is($meeting) ? 60 : null, 'location' => $location,
                'responsible_user_id' => $charge,
            ]);
        }
    }
}
