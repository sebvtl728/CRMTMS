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
            'links.*.previous_id' => ['nullable', 'string', 'max:255'],
        ]);
        $changes = [];
        foreach ($data['links'] as $link) {
            $changes[$link['user_id']] = ['from' => $link['previous_id'] ?? null, 'to' => $link['phone_user_id'] ?? null];
        }
        $this->extensions->save($changes);

        return to_route('telephonie.extensions.edit')->with('status', 'Postes enregistrés.');
    }
}
