<?php

namespace App\Modules\Core\Companies;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The establishments of a company, in its administration form
 * (companies.manage). An establishment of another company is a 404.
 */
class CompanyEstablishmentController extends Controller
{
    public function __construct(private readonly CompanyEstablishments $establishments) {}

    public function store(Request $request, Company $company): RedirectResponse
    {
        $this->establishments->save($company, $request->only(self::FIELDS));

        return back()->with('status', 'Établissement ajouté.');
    }

    public function update(Request $request, Company $company, string $establishment): RedirectResponse
    {
        $this->establishments->save($company, $request->only(self::FIELDS), self::find($company, $establishment));

        return back()->with('status', 'Établissement enregistré.');
    }

    public function destroy(Company $company, string $establishment): RedirectResponse
    {
        $this->establishments->delete(self::find($company, $establishment));

        return back()->with('status', 'Établissement retiré.');
    }

    private const FIELDS = ['label', 'siret', 'address_line1', 'address_postal_code', 'address_city', 'uai'];

    private static function find(Company $company, string $id): CompanyEstablishment
    {
        abort_unless(Str::isUuid($id), 404);

        return CompanyEstablishment::query()->where('company_id', $company->id)->findOrFail($id);
    }
}
