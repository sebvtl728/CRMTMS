<?php

namespace App\Modules\Core\Companies;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Tenancy\TenantStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The partner logos of a company (Région, FSE, OPCO…): a small library set
 * in its administration form, from which the contracts and conventions it
 * issues print the logos chosen at each issue (the defaults when no choice
 * is given: the automatic alternance conventions). Same image rules as the
 * company's logo (CompanyBranding: PNG or JPEG whose content matches, never
 * SVG, 1 Mo); the PDF embeds them as data URIs. An issued document keeps its
 * logos: removing one from the library never changes it.
 */
class PartnerLogos
{
    public const MAX_PER_COMPANY = 12;

    public const GONE = 'Ce logo partenaire n\'existe plus : rechargez la page.';

    public function __construct(private readonly AuditRecorder $audit) {}

    /**
     * @throws ValidationException when the image is not accepted, cannot be written or the library is full
     */
    public function store(Company $company, string $name, UploadedFile $file, bool $default): PartnerLogo
    {
        $extension = CompanyBranding::detectedType($file) ?? throw ValidationException::withMessages(['logo' => CompanyBranding::TYPE_MESSAGE]);
        if (PartnerLogo::query()->where('company_id', $company->id)->count() >= self::MAX_PER_COMPANY) {
            throw ValidationException::withMessages(['logo' => 'Une société garde au plus '.self::MAX_PER_COMPANY.' logos partenaires : retirez-en un avant d\'en ajouter un autre.']);
        }
        $path = $this->directory($company).'/'.Str::uuid7().'.'.$extension;
        if (! Storage::disk(TenantStorage::DISK)->put($path, (string) file_get_contents((string) $file->getRealPath()))) {
            report(new RuntimeException('Partner logo could not be written to the private disk.'));

            throw ValidationException::withMessages(['logo' => "Le logo n'a pas pu être enregistré. Réessayez ou contactez l'administrateur."]);
        }

        try {
            return DB::transaction(function () use ($company, $name, $path, $default, $file): PartnerLogo {
                $logo = PartnerLogo::query()->create(['company_id' => $company->id, 'name' => $name, 'path' => $path, 'is_default' => $default]);
                $this->audit->record('company.partner_logo_added', $company, [], [
                    'name' => $name,
                    'is_default' => $default,
                    'size' => $file->getSize(),
                    'sha256' => hash_file('sha256', (string) $file->getRealPath()),
                ]);

                return $logo;
            });
        } catch (\Throwable $e) {
            Storage::disk(TenantStorage::DISK)->delete($path);

            throw $e;
        }
    }

    public function update(PartnerLogo $logo, string $name, bool $default): void
    {
        $old = ['name' => $logo->name, 'is_default' => $logo->is_default];
        DB::transaction(function () use ($logo, $name, $default, $old): void {
            $logo->update(['name' => $name, 'is_default' => $default]);
            $this->audit->record('company.partner_logo_changed', $this->company($logo), $old, ['name' => $name, 'is_default' => $default]);
        });
    }

    public function delete(PartnerLogo $logo): void
    {
        $company = $this->company($logo);
        DB::transaction(function () use ($logo, $company): void {
            $logo->delete();
            $this->audit->record('company.partner_logo_removed', $company, ['name' => $logo->name]);
        });
        if ($this->isOwnPath($company, $logo->path)) {
            Storage::disk(TenantStorage::DISK)->delete($logo->path);
        }
    }

    /**
     * The library of a company, oldest first.
     *
     * @return list<array{id: string, name: string, is_default: bool}>
     */
    public function list(string $companyId): array
    {
        return $this->query($companyId)->get()
            ->map(fn (PartnerLogo $l) => ['id' => $l->id, 'name' => $l->name, 'is_default' => $l->is_default])->values()->all();
    }

    /**
     * The logos a document prints: the defaults when $ids is null, else the
     * chosen ones (none for an empty list), in the order of the library. A
     * logo whose file is lost is left out.
     *
     * @param  list<string>|null  $ids
     * @return list<array{name: string, src: string}>
     *
     * @throws UserFacingHttpException 422 when an id is not a logo of the company
     */
    public function forDocument(Company $company, ?array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $query = $this->query($company->id);
        $logos = $ids === null ? $query->where('is_default', true)->get() : $query->whereIn('id', array_values(array_unique($ids)))->get();
        if ($ids !== null && $logos->count() !== count(array_unique($ids))) {
            throw new UserFacingHttpException(422, self::GONE);
        }

        return $logos->map(function (PartnerLogo $l) use ($company): ?array {
            $file = $this->file($company, $l);

            return $file === null ? null : ['name' => $l->name, 'src' => 'data:'.$file['mime'].';base64,'.base64_encode($file['content'])];
        })->filter()->values()->all();
    }

    /**
     * The first logo of the library whose name contains $word (case and
     * accents ignored) and whose file is there, as a data URI.
     */
    public function named(Company $company, string $word): ?string
    {
        $plain = fn (string $text) => Str::lower(Str::ascii($text));
        foreach ($this->query($company->id)->get() as $logo) {
            $file = str_contains($plain($logo->name), $plain($word)) ? $this->file($company, $logo) : null;
            if ($file !== null) {
                return 'data:'.$file['mime'].';base64,'.base64_encode($file['content']);
            }
        }

        return null;
    }

    /**
     * The stored image (content and MIME type); null when lost or no longer an accepted image.
     *
     * @return array{content: string, mime: string}|null
     */
    public function file(Company $company, PartnerLogo $logo): ?array
    {
        if ($logo->company_id !== $company->id || ! $this->isOwnPath($company, $logo->path)) {
            return null;
        }
        $bytes = Storage::disk(TenantStorage::DISK)->get($logo->path);
        if ($bytes === null || $bytes === '') {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        return in_array($mime, ['image/png', 'image/jpeg'], true) ? ['content' => $bytes, 'mime' => $mime] : null;
    }

    /** @return Builder<PartnerLogo> */
    private function query(string $companyId): Builder
    {
        return PartnerLogo::query()->where('company_id', $companyId)->orderBy('created_at')->orderBy('id');
    }

    private function company(PartnerLogo $logo): Company
    {
        return Company::query()->withTrashed()->findOrFail($logo->company_id);
    }

    private function directory(Company $company): string
    {
        return TenantStorage::path('companies', $company->id).'/partners';
    }

    private function isOwnPath(Company $company, string $path): bool
    {
        return str_starts_with($path, $this->directory($company).'/') && ! str_contains($path, '..') && ! str_contains($path, "\0");
    }
}
