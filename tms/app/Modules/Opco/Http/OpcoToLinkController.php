<?php

namespace App\Modules\Opco\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Opco\OpcoRights;
use App\Modules\Opco\Todo\OpcoWorklist;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** « Dossiers OPCO à relier » (and, with ?echeances=1, the opened instalments not invoiced). */
class OpcoToLinkController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        if (! $user instanceof User || (! $user->can(OpcoRights::DOSSIERS_UPDATE) && ! $user->can(OpcoRights::INVOICES_MANAGE))) {
            abort(403);
        }
        $canLink = $user->can(OpcoRights::DOSSIERS_UPDATE);

        return Inertia::render('opco/to-link', [
            'fundings' => $canLink ? array_map(fn (array $f) => [...$f, 'dossier_url' => '/dossiers/'.$f['dossier_id']], OpcoWorklist::fundingsToLink($user)) : [],
            'unknown' => $canLink ? OpcoWorklist::unknownDossiers() : [],
            'instalments' => $request->boolean('echeances') && $user->can(OpcoRights::INVOICES_MANAGE)
                ? array_map(fn (array $i) => [...$i, 'dossier_url' => '/dossiers/'.$i['dossier_id']], OpcoWorklist::openInstalments($user)) : null,
        ]);
    }
}
