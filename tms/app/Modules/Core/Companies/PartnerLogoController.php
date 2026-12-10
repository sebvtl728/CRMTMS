<?php

namespace App\Modules\Core\Companies;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The partner logos of a company, in its administration form
 * (companies.manage): add (name, image, offered by default), rename,
 * change the default, remove, and the image itself for the form. A logo of
 * another company is a 404.
 */
class PartnerLogoController extends Controller
{
    public function __construct(private readonly PartnerLogos $logos) {}

    public function store(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            ...self::rules(),
            'logo' => [
                'required', 'file', 'max:'.CompanyBranding::MAX_KILOBYTES,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile && CompanyBranding::detectedType($value) === null) {
                        $fail(CompanyBranding::TYPE_MESSAGE);
                    }
                },
            ],
        ], [
            ...self::messages(),
            'logo.required' => 'Choisissez une image.',
            'logo.file' => 'Le fichier envoyé est invalide.',
            'logo.uploaded' => 'Le logo n\'a pas pu être envoyé (taille maximale : 1 Mo).',
            'logo.max' => 'Le logo ne doit pas dépasser 1 Mo.',
        ]);
        $file = $request->file('logo');
        assert($file instanceof UploadedFile);
        $this->logos->store($company, (string) $data['name'], $file, (bool) ($data['is_default'] ?? false));

        return back()->with('status', 'Logo partenaire ajouté.');
    }

    public function update(Request $request, Company $company, string $partnerLogo): RedirectResponse
    {
        $logo = self::find($company, $partnerLogo);
        $data = $request->validate(self::rules(), self::messages());
        $this->logos->update($logo, (string) $data['name'], (bool) ($data['is_default'] ?? false));

        return back()->with('status', 'Logo partenaire enregistré.');
    }

    public function destroy(Company $company, string $partnerLogo): RedirectResponse
    {
        $this->logos->delete(self::find($company, $partnerLogo));

        return back()->with('status', 'Logo partenaire retiré.');
    }

    public function show(Company $company, string $partnerLogo): Response
    {
        $file = $this->logos->file($company, self::find($company, $partnerLogo));
        abort_if($file === null, 404);

        return response($file['content'], 200, [
            'Content-Type' => $file['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** @return array<string, list<string>> */
    private static function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'is_default' => ['sometimes', 'boolean']];
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return [
            'name.required' => 'Donnez un nom au logo.',
            'name.max' => 'Le nom ne peut pas dépasser 120 caractères.',
            'is_default.boolean' => 'Valeur invalide.',
        ];
    }

    private static function find(Company $company, string $id): PartnerLogo
    {
        abort_unless(Str::isUuid($id), 404);

        return PartnerLogo::query()->where('company_id', $company->id)->findOrFail($id);
    }
}
