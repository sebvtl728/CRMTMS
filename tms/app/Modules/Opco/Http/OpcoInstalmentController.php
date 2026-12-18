<?php

namespace App\Modules\Opco\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Opco\Billing\OpcoInstalmentBilling;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\OpcoRights;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Billing an instalment of a linked OPCO dossier: its draft, « Facturée sur le portail ». */
class OpcoInstalmentController extends Controller
{
    public function __construct(private readonly OpcoInstalmentBilling $billing) {}

    public function draft(Request $request, string $instalment): RedirectResponse
    {
        $draft = $this->billing->draft($this->user($request), $this->find($request, $instalment));

        return redirect($draft['url'])->with('status', 'Brouillon de facture créé.');
    }

    public function portal(Request $request, string $instalment): RedirectResponse
    {
        $this->billing->markPortal($this->user($request), $this->find($request, $instalment), $request->isMethod('post'));

        return back()->with('status', $request->isMethod('post') ? 'Échéance marquée « Facturée sur le portail ».' : 'Marque « Facturée sur le portail » retirée.');
    }

    /** The instalment of a linked dossier the user may read, 404 otherwise. */
    private function find(Request $request, string $id): OpcoInstalment
    {
        $i = Str::isUuid($id) ? OpcoInstalment::query()->with('dossier')->find($id) : null;
        $dossierId = $i?->dossier?->dossier_id;
        if ($i === null || $dossierId === null || ! Paperwork::allows($this->user($request), OpcoRights::DOSSIERS_VIEW, $dossierId)) {
            throw new NotFoundHttpException;
        }

        return $i;
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : abort(403);
    }
}
