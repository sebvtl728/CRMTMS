<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Geo\Countries;
use App\Modules\Core\Identity\Nir;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Marches\Region\InseeCommunes;
use App\Modules\Marches\Region\PrescriberCodes;
use App\Modules\Marches\Region\RegionAccess;
use App\Modules\Marches\Region\RegionEnrolments;
use App\Modules\Marches\Region\RegionEntryForm;
use App\Modules\Marches\Region\RegionEntryForms;
use App\Modules\Marches\Region\RegionLines;
use App\Modules\Sessions\Public\EntryFacts;
use App\Modules\Sessions\Public\Prescriptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Région form of a trainee (Marchés M6b), opened from the dossier or the
 * commitment: JSON for the dialog, saved by PUT. Out of reading reach: 404;
 * reading without writing: 403 on PUT. The NIR in clear only with
 * admissions.sensitive.view, the BOE only with admissions.rqth.view.
 */
class RegionFormController extends Controller
{
    public function show(Request $request, string $dossierId, string $enrolmentId): JsonResponse
    {
        $user = self::user($request);
        $enrolment = self::readable($user, $dossierId, $enrolmentId);

        return response()->json(self::payload(RegionEntryForms::open($enrolment), $enrolment, $user));
    }

    public function update(Request $request, string $dossierId, string $enrolmentId): RedirectResponse
    {
        $user = self::user($request);
        $enrolment = self::readable($user, $dossierId, $enrolmentId);
        if (! RegionAccess::can($user, $enrolment, true)) {
            throw new AccessDeniedHttpException;
        }
        RegionEntryForms::save(RegionEntryForms::open($enrolment), $request->except(['_token', '_method']), $user, RegionAccess::nir($user), RegionAccess::boe($user));

        return back()->with('success', 'Fiche Région enregistrée.');
    }

    public function addressProposal(Request $request, string $dossierId, string $enrolmentId): JsonResponse
    {
        $user = self::user($request);
        $enrolment = self::readable($user, $dossierId, $enrolmentId);

        return response()->json(RegionEntryForms::proposeAddress(RegionEntryForms::open($enrolment)));
    }

    public function communes(Request $request): JsonResponse
    {
        $postal = trim((string) $request->query('postal_code', ''));

        return response()->json(preg_match('/^\d{5}$/', $postal) === 1 ? InseeCommunes::communesOf($postal) : []);
    }

    /** @return array{enrolment_id: string, lot_id: string, commitment_id: string, dossier_id: string, session_id: string, person_id: string, status: string} */
    private static function readable(User $user, string $dossierId, string $enrolmentId): array
    {
        $enrolment = Str::isUuid($dossierId) && Str::isUuid($enrolmentId) ? RegionEnrolments::find($dossierId, $enrolmentId) : null;
        if ($enrolment === null || ! RegionAccess::can($user, $enrolment, false)) {
            throw new NotFoundHttpException;
        }

        return $enrolment;
    }

    /**
     * @param  array{enrolment_id: string, lot_id: string, commitment_id: string, dossier_id: string, session_id: string, person_id: string, status: string}  $enrolment
     * @return array<string, mixed>
     */
    private static function payload(RegionEntryForm $form, array $enrolment, User $user): array
    {
        $sensitive = RegionAccess::nir($user);
        $boe = RegionAccess::boe($user);
        $identity = app(Trainees::class)->identities([$form->person_id])[$form->person_id] ?? null;
        $nir = $identity['nir'] ?? null;
        $proposedNir = null;
        if ($sensitive && $nir === null) {
            $proposedNir = EntryFacts::forEnrolments([$form->enrolment_id])[$form->enrolment_id]['nir'] ?? null;
        }

        $fields = ['saved' => $form->saved_at !== null];
        foreach ([...array_keys(RegionEntryForm::TEXTS), ...RegionEntryForm::BOOLEANS, ...RegionEntryForm::YEARS, ...array_keys(RegionEntryForm::LISTS)] as $column) {
            $fields[$column] = $form->getAttribute($column);
        }
        $fields['france_travail_registered_on'] = $form->france_travail_registered_on?->toDateString();
        unset($fields['boe_id']);

        $prescription = Prescriptions::forEnrolments([$form->enrolment_id])[$form->enrolment_id] ?? null;
        $organisationId = $prescription['prescriber_id'] ?? null;
        $code = $organisationId === null ? null : (app(PrescriberCodes::class)->forOrganisations([$organisationId])[$organisationId] ?? null);
        $facts = $organisationId === null ? [] : app(Fiches::class)->prescriberFacts([$organisationId]);

        $line = collect(RegionLines::forDossier($enrolment['dossier_id']))->firstWhere('enrolment_id', $form->enrolment_id);

        return [
            'form' => $fields,
            'identity' => $identity === null ? null : [
                ...array_intersect_key($identity, array_flip(['civility', 'last_name', 'first_name', 'birth_name', 'birth_date', 'nationality', 'birth_country', 'birth_place', 'birth_insee_code', 'email', 'mobile', 'phone'])),
                'nir' => $sensitive ? $nir : null,
                'nir_masked' => $sensitive && $nir !== null ? Nir::mask($nir) : null,
                'nir_state' => $nir === null ? 'à renseigner' : 'renseigné',
                'nir_proposed' => $proposedNir,
                'person_url' => '/crm/people/'.$form->person_id,
            ],
            'boe' => $boe ? ['id' => $form->boe_id] : ['state' => $form->boe_id === null ? 'à renseigner' : 'renseigné'],
            'prescriber' => [
                'label' => $prescription['prescriber_label'] ?? null,
                'organisation_id' => $organisationId,
                'code' => $code,
                'department_proposed' => $organisationId === null ? null : PrescriberCodes::proposedDepartment($facts[$organisationId]['postal_code'] ?? null),
            ],
            'options' => self::options($form),
            'communes' => $form->postal_code === null ? [] : InseeCommunes::communesOf($form->postal_code),
            'errors' => $line['errors'] ?? [],
            'can' => ['update' => RegionAccess::can($user, $enrolment, true), 'nir' => $sensitive, 'boe' => $boe],
        ];
    }

    /** @return array<string, mixed> active values of each Région list, and the one already chosen */
    private static function options(RegionEntryForm $form): array
    {
        $current = array_values(array_filter(array_map(fn (string $c) => $form->getAttribute($c), array_keys(RegionEntryForm::LISTS))));
        $lists = array_values(array_unique([...array_values(RegionEntryForm::LISTS), 'region_prescriber_type']));
        $items = ReferenceItem::query()->whereIn('list', $lists)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $current))
            ->orderBy('position')->get(['id', 'list', 'label']);

        $out = [];
        foreach ($lists as $list) {
            $out[$list] = [];
        }
        foreach ($items as $item) {
            $out[$item->list->value][] = ['id' => (string) $item->id, 'label' => $item->label];
        }
        $out['countries'] = Countries::all();

        return $out;
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
