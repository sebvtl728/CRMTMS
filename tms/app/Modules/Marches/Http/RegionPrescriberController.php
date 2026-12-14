<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Marches\Region\PrescriberCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** « Code prescripteur Région » of an organisation (marches.manage, routes). */
class RegionPrescriberController extends Controller
{
    public function __construct(private readonly PrescriberCodes $codes) {}

    public function edit(string $organisationId): Response
    {
        $organisation = $this->organisation($organisationId);
        $code = $this->codes->forOrganisations([$organisationId])[$organisationId] ?? null;
        $facts = app(Fiches::class)->prescriberFacts([$organisationId])[$organisationId];

        return Inertia::render('marches/prescriber', [
            'organisation' => $organisation,
            'code' => $code,
            'proposed_department' => PrescriberCodes::proposedDepartment($facts['postal_code']),
            'types' => ReferenceItem::options(ReferenceList::RegionPrescriberType)
                ->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all(),
        ]);
    }

    public function update(Request $request, string $organisationId): RedirectResponse
    {
        $this->organisation($organisationId);
        $this->codes->save($organisationId, $request->only(['prescriber_type_id', 'department', 'region_key']), CommitmentController::user($request));

        return redirect("/crm/organisations/{$organisationId}")->with('status', 'Code prescripteur Région enregistré.');
    }

    /** @return array{id: string, label: string} */
    private function organisation(string $id): array
    {
        abort_unless(Str::isUuid($id), 404);

        return app(Fiches::class)->organisation($id) ?? abort(404);
    }
}
