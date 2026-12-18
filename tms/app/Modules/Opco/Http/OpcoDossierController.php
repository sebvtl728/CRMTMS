<?php

namespace App\Modules\Opco\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\OpcoRights;
use App\Modules\Opco\Sync\SyncOpcoDossier;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** « Actualiser » an OPCO dossier: queued, never an API call during the request. */
class OpcoDossierController extends Controller
{
    public function refresh(Request $request, string $opcoDossier): RedirectResponse
    {
        $user = $request->user();
        $d = Str::isUuid($opcoDossier) ? OpcoDossier::query()->find($opcoDossier) : null;
        if (! $user instanceof User || $d === null || $d->dossier_id === null || ! Paperwork::allows($user, OpcoRights::DOSSIERS_VIEW, $d->dossier_id)) {
            throw new NotFoundHttpException;
        }
        SyncOpcoDossier::dispatch($d->id);

        return back()->with('status', 'Actualisation demandée.');
    }
}
