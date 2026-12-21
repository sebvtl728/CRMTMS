<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes the booklet templates. For each kind (BookletKind), a
 * training uses its own template, else the one of its DAS, else the default
 * one of the organisme (resolve()); an archived template is ignored and the
 * last link of a training or of a DAS wins. The
 * files (annexes, logos) lie in the « admissions » area under booklet/,
 * where those of the former settings already were; a file may be shared by
 * copies: it is deleted once no template refers to it any more.
 *
 * @phpstan-import-type Part from TemplateParts
 */
final class BookletTemplates
{
    public const MAX_TEAM = 25;

    public const MAX_LOGOS = 5;

    public const MAX_PDF_KB = 20480;

    public const MAX_LOGO_KB = 1024;

    public function __construct(private readonly Trainings $trainings) {}

    public static function filePath(string $id): string
    {
        return TenantStorage::path('admissions', 'booklet/'.$id.'.pdf');
    }

    public static function logoPath(string $id): string
    {
        return TenantStorage::path('admissions', 'booklet/'.$id.'.img');
    }

    /**
     * What a booklet prints of its template.
     *
     * @return array{name: string, cover_title: ?string, director_note: ?string, team: list<array<string, ?string>>, logos: list<array{file: string, mime: string, size: int}>, parts: list<Part>, is_default: bool}
     */
    public static function content(BookletTemplate $template): array
    {
        return $template->only(['name', 'cover_title', 'director_note', 'team', 'logos', 'parts', 'is_default']);
    }

    /**
     * The annex of a PDF part, null when its file is missing, is no PDF or
     * is not the one recorded.
     *
     * @param  array<string, mixed>  $part  a part, or the document signed from it (file, sha256)
     */
    public static function pdfBytes(array $part): ?string
    {
        $id = $part['file'] ?? null;
        $bytes = is_string($id) && Str::isUuid($id) ? Storage::disk(TenantStorage::DISK)->get(self::filePath($id)) : null;
        $hash = $part['sha256'] ?? null;

        return is_string($bytes) && str_starts_with($bytes, '%PDF-') && ($hash === null || $hash === hash('sha256', $bytes)) ? $bytes : null;
    }

    /**
     * @param  list<array{file: string, mime: string, size: int}>  $logos
     * @return list<string> data URIs
     */
    public static function logoUris(array $logos): array
    {
        $out = [];
        foreach ($logos as $logo) {
            $bytes = Storage::disk(TenantStorage::DISK)->get(self::logoPath($logo['file']));
            if (is_string($bytes) && $bytes !== '') {
                $out[] = 'data:'.$logo['mime'].';base64,'.base64_encode($bytes);
            }
        }

        return $out;
    }

    public function default(BookletKind $kind = BookletKind::Alternance): BookletTemplate
    {
        $found = BookletTemplate::query()->where('is_default', true)->where('kind', $kind)->first();
        if ($found !== null) {
            return $found;
        }
        // Two first reads at once: the partial unique index keeps one.
        DB::table('follow_up_templates')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'tenant_id' => app(TenantContext::class)->id(), 'kind' => $kind->value, 'name' => $kind->defaultName(),
            'team' => '[]', 'logos' => '[]', 'parts' => json_encode(TemplateParts::defaults($kind)), 'is_default' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return BookletTemplate::query()->where('is_default', true)->where('kind', $kind)->firstOrFail();
    }

    public function forTraining(?string $trainingId, BookletKind $kind = BookletKind::Alternance): BookletTemplate
    {
        return $trainingId === null ? $this->default($kind) : $this->resolve([$trainingId], $kind)[$trainingId]['template'];
    }

    /**
     * The template of each training and why: its own, that of its DAS, or
     * the default one. In a fixed number of queries.
     *
     * @param  list<string>  $trainingIds
     * @return array<string, array{template: BookletTemplate, why: 'training'|'das'|'default'}> by training id
     */
    public function resolve(array $trainingIds, BookletKind $kind): array
    {
        $ids = array_values(array_unique(array_filter($trainingIds, Str::isUuid(...))));
        $trainings = $ids === [] ? [] : $this->trainings->findMany($ids);
        $own = BookletTemplateTraining::query()->where('kind', $kind)->whereIn('training_id', $ids)->pluck('template_id', 'training_id');
        $das = BookletTemplateDas::query()->where('kind', $kind)->whereIn('das_id', array_unique(array_map(fn ($t) => $t->das_id, $trainings)))->pluck('template_id', 'das_id');
        $templates = BookletTemplate::query()->whereNull('archived_at')->whereKey($own->concat($das)->unique()->values()->all())->get()->keyBy('id');
        $default = null;

        $out = [];
        foreach ($trainingIds as $id) {
            $template = $templates->get($own[$id] ?? '');
            $why = 'training';
            if ($template === null) {
                [$template, $why] = [$templates->get($das[$trainings[$id]->das_id ?? ''] ?? ''), 'das'];
            }
            $out[$id] = $template === null ? ['template' => $default ??= $this->default($kind), 'why' => 'default'] : ['template' => $template, 'why' => $why];
        }

        return $out;
    }

    /** @return list<string> */
    public function trainingIds(BookletTemplate $template): array
    {
        return BookletTemplateTraining::query()->where('template_id', $template->id)->orderBy('created_at')->orderBy('id')->pluck('training_id')->all();
    }

    /** @return list<string> */
    public function dasIds(BookletTemplate $template): array
    {
        return BookletTemplateDas::query()->where('template_id', $template->id)->orderBy('created_at')->orderBy('id')->pluck('das_id')->all();
    }

    /**
     * @param  array<string, mixed>  $data  kind (read at the creation only), name, cover_title, director_note, team, parts, training_ids, das_ids
     *
     * @throws ValidationException
     */
    public function save(?BookletTemplate $template, array $data, User $by): BookletTemplate
    {
        $valid = $this->validated($data);
        $kind = $template->kind ?? BookletKind::tryFrom(is_string($data['kind'] ?? null) ? $data['kind'] : '')
            ?? throw ValidationException::withMessages(['kind' => 'Choisissez à qui sert ce modèle : alternance ou formation continue.']);

        return DB::transaction(function () use ($template, $data, $valid, $kind, $by): BookletTemplate {
            $locked = $template === null ? null : BookletTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $before = $locked === null ? [] : $locked->parts;
            $parts = TemplateParts::validate($data['parts'] ?? null, self::files($before), $kind);
            ['training_ids' => $trainingIds, 'das_ids' => $dasIds] = $valid;
            unset($valid['training_ids'], $valid['das_ids']);

            $locked ??= new BookletTemplate(['kind' => $kind, 'logos' => [], 'is_default' => false, 'created_by' => $by->id]);
            $locked->fill([...$valid, 'parts' => $parts, 'updated_by' => $by->id])->save();
            // The default one serves every training without one: it is never linked.
            if (! $locked->is_default) {
                self::link(BookletTemplateTraining::class, 'training_id', $locked, $trainingIds);
                self::link(BookletTemplateDas::class, 'das_id', $locked, $dasIds);
            }
            $this->deleteUnused(array_diff(array_keys(self::files($before)), array_keys(self::files($parts))));

            return $locked;
        });
    }

    /**
     * A copy, linked to nothing; of the other kind, without what does not
     * exist there (TemplateParts::convert).
     *
     * @return array{template: BookletTemplate, removed: list<string>}
     */
    public function duplicate(BookletTemplate $source, User $by, ?BookletKind $kind = null): array
    {
        $kind ??= $source->kind;
        ['parts' => $parts, 'removed' => $removed] = $kind === $source->kind ? ['parts' => $source->parts, 'removed' => []]
            : TemplateParts::convert($source->parts, $source->kind, $kind);
        $copy = BookletTemplate::query()->create([
            'kind' => $kind,
            'name' => mb_substr('Copie de '.$source->name, 0, 150),
            'cover_title' => $source->cover_title, 'director_note' => $source->director_note, 'team' => $source->team, 'logos' => $source->logos,
            'parts' => array_map(fn (array $p) => [...$p, 'id' => (string) Str::uuid7()], $parts),
            'is_default' => false, 'created_by' => $by->id, 'updated_by' => $by->id,
        ]);

        return ['template' => $copy, 'removed' => $removed];
    }

    public function archive(BookletTemplate $template): void
    {
        if ($template->is_default) {
            throw new UserFacingHttpException(409, 'Le modèle par défaut sert aux formations sans modèle : il ne peut pas être archivé.');
        }
        $template->forceFill(['archived_at' => $template->archived_at ?? now()])->save();
    }

    public function restore(BookletTemplate $template): void
    {
        $template->forceFill(['archived_at' => null])->save();
    }

    /**
     * Adds an annex (content checked), after the planning and the annexes
     * already there; it is then moved as any part.
     *
     * @throws ValidationException
     */
    public function addPdf(BookletTemplate $template, string $title, mixed $file): void
    {
        Validator::make(['title' => $title, 'file' => $file], [
            'title' => ['required', 'string', 'max:150'], 'file' => ['required', 'file', 'max:'.self::MAX_PDF_KB],
        ], [
            'title.required' => 'Indiquez le titre du document.', 'title.max' => '150 caractères au plus.',
            'file.required' => 'Choisissez un fichier PDF.', 'file.max' => 'Le fichier dépasse 20 Mo.', 'file.uploaded' => 'Le fichier dépasse 20 Mo.',
        ])->validate();
        assert($file instanceof UploadedFile);
        $bytes = (string) file_get_contents($file->getRealPath());
        if (! str_starts_with($bytes, '%PDF-')) {
            throw ValidationException::withMessages(['file' => 'Le fichier n\'est pas un PDF.']);
        }
        $id = (string) Str::uuid7();
        $part = ['id' => (string) Str::uuid7(), 'type' => TemplateParts::PDF, 'title' => trim($title), 'enabled' => true, 'signers' => [],
            'file' => $id, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        DB::transaction(function () use ($template, $part): void {
            $locked = BookletTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $parts = $locked->parts;
            if (count($parts) >= TemplateParts::MAX_PARTS) {
                throw ValidationException::withMessages(['file' => TemplateParts::MAX_PARTS.' parties au plus.']);
            }
            $types = array_column($parts, 'type');
            $after = array_keys(array_filter($types, fn (string $t) => in_array($t, ['planning', TemplateParts::PDF], true)));
            array_splice($parts, $after === [] ? count($parts) : max($after) + 1, 0, [$part]);
            $locked->forceFill(['parts' => $parts])->save();
        });
        Storage::disk(TenantStorage::DISK)->put(self::filePath($id), $bytes);
    }

    /** @throws ValidationException */
    public function addLogo(BookletTemplate $template, mixed $file): void
    {
        Validator::make(['logo' => $file], ['logo' => ['required', 'file', 'max:'.self::MAX_LOGO_KB]], [
            'logo.required' => 'Choisissez une image PNG ou JPEG.', 'logo.max' => 'L\'image dépasse 1 Mo.', 'logo.uploaded' => 'L\'image dépasse 1 Mo.',
        ])->validate();
        assert($file instanceof UploadedFile);
        $bytes = (string) file_get_contents($file->getRealPath());
        $mime = (@getimagesizefromstring($bytes) ?: [])['mime'] ?? null;
        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            throw ValidationException::withMessages(['logo' => 'Choisissez une image PNG ou JPEG.']);
        }
        $id = (string) Str::uuid7();
        DB::transaction(function () use ($template, $id, $mime, $bytes): void {
            $locked = BookletTemplate::query()->lockForUpdate()->findOrFail($template->id);
            if (count($locked->logos) >= self::MAX_LOGOS) {
                throw ValidationException::withMessages(['logo' => self::MAX_LOGOS.' logos au plus.']);
            }
            $locked->forceFill(['logos' => [...$locked->logos, ['file' => $id, 'mime' => $mime, 'size' => strlen($bytes)]]])->save();
        });
        Storage::disk(TenantStorage::DISK)->put(self::logoPath($id), $bytes);
    }

    public function removeLogo(BookletTemplate $template, string $id): void
    {
        DB::transaction(function () use ($template, $id): void {
            $locked = BookletTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $logos = array_values(array_filter($locked->logos, fn (array $l) => $l['file'] !== $id));
            if (count($logos) === count($locked->logos)) {
                return;
            }
            $locked->forceFill(['logos' => $logos])->save();
            $this->deleteUnused([$id]);
        });
    }

    /**
     * The PDF parts by file id.
     *
     * @param  list<Part>  $parts
     * @return array<string, Part>
     */
    private static function files(array $parts): array
    {
        return array_column(array_filter($parts, fn (array $p) => $p['type'] === TemplateParts::PDF), null, 'file');
    }

    /**
     * Deletes, once the transaction is committed, the files no template
     * refers to any more.
     *
     * @param  array<string>  $ids
     */
    private function deleteUnused(array $ids): void
    {
        foreach ($ids as $id) {
            if (Str::isUuid($id) && ! self::referred($id)) {
                $paths = [self::filePath($id), self::logoPath($id)];
                DB::afterCommit(fn () => Storage::disk(TenantStorage::DISK)->delete($paths));
            }
        }
    }

    private static function referred(string $id): bool
    {
        // The copies frozen by the booklets and the documents signed still read their files.
        return BookletTemplate::query()->where(fn ($q) => $q->whereRaw('parts::text like ?', ["%$id%"])->orWhereRaw('logos::text like ?', ["%$id%"]))->exists()
            || FollowUpBooklet::query()->whereRaw('content::text like ?', ["%$id%"])->exists()
            || Commitment::query()->whereRaw('documents::text like ?', ["%$id%"])->exists();
    }

    /**
     * The trainings or the DAS the template serves; each leaves the one it had in this kind.
     *
     * @param  class-string<BookletTemplateTraining|BookletTemplateDas>  $model
     * @param  list<string>  $ids
     */
    private static function link(string $model, string $column, BookletTemplate $template, array $ids): void
    {
        foreach ($model::query()->where('template_id', $template->id)->whereNotIn($column, $ids)->get() as $gone) {
            $gone->delete();
        }
        foreach ($ids as $id) {
            $model::query()->updateOrCreate([$column => $id, 'kind' => $template->kind], ['template_id' => $template->id]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, cover_title: ?string, director_note: ?string, team: list<array{role: string, name: string, phone: ?string, email: ?string}>, training_ids: list<string>, das_ids: list<string>}
     *
     * @throws ValidationException
     */
    private function validated(array $data): array
    {
        $clean = fn (mixed $v) => is_string($v) && trim($v) !== '' ? trim($v) : null;
        $valid = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'cover_title' => ['nullable', 'string', 'max:150'],
            'director_note' => ['nullable', 'string', 'max:3000'],
            'team' => ['nullable', 'array', 'max:'.self::MAX_TEAM],
            'team.*.role' => ['required', 'string', 'max:100'],
            'team.*.name' => ['required', 'string', 'max:200'],
            'team.*.phone' => ['nullable', 'string', 'max:30'],
            'team.*.email' => ['nullable', 'email', 'max:255'],
            'training_ids' => ['nullable', 'array', 'max:500'],
            'training_ids.*' => ['uuid'],
            'das_ids' => ['nullable', 'array', 'max:500'],
            'das_ids.*' => ['uuid'],
        ], [
            'name.required' => 'Indiquez le nom du modèle.',
            'team.max' => self::MAX_TEAM.' lignes au plus.',
            'team.*.role.required' => 'Indiquez le rôle.',
            'team.*.name.required' => 'Indiquez le nom.',
            'team.*.email.email' => 'Adresse e-mail invalide.',
            'director_note.max' => '3 000 caractères au plus.',
            'max' => 'Texte trop long.',
            'training_ids.*.uuid' => 'Formation inconnue.',
            'das_ids.*.uuid' => 'DAS inconnu.',
        ])->validate();
        $trainingIds = array_values(array_unique($valid['training_ids'] ?? []));
        if (count($this->trainings->findMany($trainingIds)) !== count($trainingIds)) {
            throw ValidationException::withMessages(['training_ids' => 'Formation inconnue.']);
        }
        $dasIds = array_values(array_unique($valid['das_ids'] ?? []));
        if ($dasIds !== [] && ReferenceItem::query()->where('list', ReferenceList::Das)->whereKey($dasIds)->count() !== count($dasIds)) {
            throw ValidationException::withMessages(['das_ids' => 'DAS inconnu.']);
        }

        return [
            'name' => trim($valid['name']),
            'cover_title' => $clean($valid['cover_title'] ?? null),
            'director_note' => $clean($valid['director_note'] ?? null),
            'team' => array_map(fn (array $m) => [
                'role' => trim($m['role']), 'name' => trim($m['name']), 'phone' => $clean($m['phone'] ?? null), 'email' => $clean($m['email'] ?? null),
            ], array_values($valid['team'] ?? [])),
            'training_ids' => $trainingIds,
            'das_ids' => $dasIds,
        ];
    }
}
