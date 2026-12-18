<?php

namespace App\Modules\Opco\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\Transmission\OpcoTransmissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** « Renvoyer » a transmission the OPCO refused. */
class OpcoTransmissionController extends Controller
{
    public function retry(Request $request, string $transmission, OpcoTransmissions $transmissions): RedirectResponse
    {
        $user = $request->user();
        $t = Str::isUuid($transmission) ? OpcoInvoiceTransmission::query()->find($transmission) : null;
        if (! $user instanceof User || $t === null) {
            throw new NotFoundHttpException;
        }
        $transmissions->retry($user, $t);

        return back()->with('status', 'Transmission relancée.');
    }
}
