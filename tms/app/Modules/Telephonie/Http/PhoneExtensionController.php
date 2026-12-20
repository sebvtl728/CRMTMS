<?php

namespace App\Modules\Telephonie\Http;

use App\Http\Controllers\Controller;
use App\Modules\Telephonie\Extensions\PhoneExtensions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Connecteurs › Wazo › « Utilisateurs et postes » (permission connectors.manage). */
class PhoneExtensionController extends Controller
{
    public function __construct(private readonly PhoneExtensions $extensions) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('admin/telephonie/extensions', [...$this->extensions->page(), 'status' => $request->session()->get('status')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'links' => ['present', 'array', 'max:2000'],
            'links.*.user_id' => ['required', 'uuid', 'distinct'],
            'links.*.phone_user_id' => ['nullable', 'string', 'max:255'],
        ]);
        $this->extensions->save(array_column($data['links'], 'phone_user_id', 'user_id'));

        return to_route('telephonie.extensions.edit')->with('status', 'Postes enregistrés.');
    }
}
