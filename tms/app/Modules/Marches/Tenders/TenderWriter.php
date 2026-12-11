<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Funders;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Marches\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Writes the appels d'offres (spec M3): creation (an opportunity of kind
 * « tender » on the buyer, at its first open stage), conversion of an
 * opportunity, the consultation data, lots (then TenderStageSync), members
 * of the groupement and the documents of the response. Refusals are French
 * validation errors.
 */
final class TenderWriter
{
    public const KIND = 'tender';

    public const NOT_FUNDER = 'L\'acheteur doit être un financeur de l\'annuaire.';

    /** Types accepted for a document of the response (the CRM attachments' list). */
    public const MIMES = 'pdf,jpg,jpeg,png,webp,docx,xlsx,odt,ods,txt,csv,zip';

    public const MAX_KILOBYTES = 20480;

    public function __construct(
        private readonly Opportunities $opportunities,
        private readonly TenderStageSync $sync,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $by): Tender
    {
        $values = $this->validate($data, null, creating: true);
        if (app(Funders::class)->find((string) $values['buyer_organisation_id']) === null) {
            throw ValidationException::withMessages(['buyer_organisation_id' => self::NOT_FUNDER]);
        }

        return DB::transaction(function () use ($values, $by): Tender {
            try {
                $opportunityId = $this->opportunities->createOfKind(self::KIND, [
                    'title' => $values['title'],
                    'organisation_id' => $values['buyer_organisation_id'],
                    'das_id' => $values['das_id'] ?? null,
                    'responsible_user_id' => $values['responsible_user_id'] ?? $by->id,
                ], $by);
            } catch (ValidationException $e) {
                // The buyer is the account of the opportunity.
                $errors = $e->errors();
                if (isset($errors['organisation_id'])) {
                    $errors['buyer_organisation_id'] = $errors['organisation_id'];
                    unset($errors['organisation_id']);
                }
                throw ValidationException::withMessages($errors);
            }

            return $this->newTender($opportunityId, $values, $by);
        });
    }

    /** Turns an opportunity the user may write into an appel d'offres. */
    public function convert(string $opportunityId, User $by): Tender
    {
        $opportunity = $this->opportunities->find($opportunityId, $by, write: true) ?? abort(404);
        if ($opportunity['organisation_id'] === null || app(Funders::class)->find($opportunity['organisation_id']) === null) {
            throw ValidationException::withMessages(['opportunity' => self::NOT_FUNDER]);
        }

        return DB::transaction(function () use ($opportunityId, $by): Tender {
            $this->opportunities->convert($opportunityId, self::KIND);

            return $this->newTender($opportunityId, [], $by);
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Tender $tender, array $data, User $by): void
    {
        $values = $this->validate($data, $tender, creating: false);
        $tender->fill([...$values, 'updated_by' => $by->id])->save();
    }

    /** @param array<string, mixed> $data */
    public function saveLot(Tender $tender, ?TenderLot $lot, array $data): TenderLot
    {
        $data['amount'] = ($data['amount'] ?? null) === null || $data['amount'] === '' ? null : (Money::normalise($data['amount']) ?? 'invalide');
        $values = validator($data, [
            'number' => ['required', 'string', 'max:20', Rule::unique('tender_lots', 'number')->where('tender_id', $tender->id)->ignore($lot?->id)],
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'result_id' => ['nullable', ...self::item(ReferenceList::TenderLotResult, $lot?->result_id)],
        ], [
            'number.required' => 'Indiquez le numéro du lot.',
            'number.unique' => 'Ce numéro de lot existe déjà.',
            'title.required' => 'Indiquez l\'intitulé du lot.',
            'amount.numeric' => 'Montant invalide.',
            'max' => 'Texte trop long.',
            'uuid' => 'Valeur inconnue.',
            'exists' => 'Valeur inconnue.',
        ])->validate();
        $values['result_id'] ??= $lot->result_id ?? self::pendingResult();

        return DB::transaction(function () use ($tender, $lot, $values): TenderLot {
            $lot ??= new TenderLot(['tender_id' => $tender->id]);
            $lot->fill($values)->save();
            $this->sync->apply($tender);

            return $lot;
        });
    }

    public function deleteLot(Tender $tender, TenderLot $lot): void
    {
        DB::transaction(function () use ($tender, $lot): void {
            $lot->delete();
            $this->sync->apply($tender);
        });
    }

    /** @param array<string, mixed> $data */
    public function saveMember(Tender $tender, ?TenderMember $member, array $data): TenderMember
    {
        $data['share'] = ($data['share'] ?? null) === null || $data['share'] === '' ? null : str_replace(',', '.', trim((string) $data['share']));
        $values = validator($data, [
            'organisation_id' => ['required', 'uuid', Rule::unique('tender_members', 'organisation_id')->where('tender_id', $tender->id)->ignore($member?->id)],
            'role_id' => ['required', ...self::item(ReferenceList::TenderRole, $member?->role_id)],
            'share' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ], [
            'organisation_id.required' => 'Choisissez un membre.',
            'organisation_id.unique' => 'Ce membre fait déjà partie du groupement.',
            'role_id.required' => 'Choisissez son rôle.',
            'share.numeric' => 'La part est comprise entre 0 et 100 %.',
            'share.min' => 'La part est comprise entre 0 et 100 %.',
            'share.max' => 'La part est comprise entre 0 et 100 %.',
            'share.decimal' => 'La part a deux décimales au plus.',
            'uuid' => 'Valeur inconnue.',
            'exists' => 'Valeur inconnue.',
        ])->after(function ($v) use ($data): void {
            if (! $v->errors()->has('organisation_id') && app(Fiches::class)->organisation((string) $data['organisation_id']) === null) {
                $v->errors()->add('organisation_id', 'Choisissez une entreprise de l\'annuaire.');
            }
        })->validate();

        $member ??= new TenderMember(['tender_id' => $tender->id]);
        $member->fill($values)->save();

        return $member;
    }

    /**
     * Ticks or unticks a document of the response, with its comment; a file
     * replaces the previous one and ticks it.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveDocument(TenderDocument $document, array $data, ?UploadedFile $file): void
    {
        $values = validator([...$data, 'file' => $file], [
            'provided' => ['nullable', 'boolean'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'max:'.self::MAX_KILOBYTES, 'mimes:'.self::MIMES],
        ], [
            'file.max' => 'Le fichier dépasse 20 Mo.',
            'file.mimes' => 'Ce type de fichier n\'est pas accepté. Formats acceptés : PDF, JPG, PNG, WEBP, DOCX, XLSX, ODT, ODS, TXT, CSV, ZIP.',
            'comment.max' => 'Texte trop long.',
        ])->validate();

        $previous = $document->path;
        $attributes = ['provided' => (bool) ($values['provided'] ?? false), 'comment' => trim((string) ($values['comment'] ?? '')) ?: null];
        if ($file !== null) {
            $stored = Str::uuid()->toString();
            if (Storage::disk(TenantStorage::DISK)->putFileAs(TenantStorage::path('tenders'), $file, $stored) === false) {
                throw ValidationException::withMessages(['file' => 'Le fichier n\'a pas pu être enregistré. Réessayez ou contactez l\'administrateur.']);
            }
            $attributes += ['path' => TenantStorage::path('tenders', $stored), 'original_name' => self::cleanName($file->getClientOriginalName())];
            $attributes['provided'] = true;
        }
        $document->fill($attributes)->save();
        if ($file !== null && $previous !== null) {
            Storage::disk(TenantStorage::DISK)->delete($previous);
        }
    }

    public function removeFile(TenderDocument $document): void
    {
        $path = $document->path;
        $document->fill(['path' => null, 'original_name' => null])->save();
        if ($path !== null) {
            Storage::disk(TenantStorage::DISK)->delete($path);
        }
    }

    /** @param array<string, mixed> $values */
    private function newTender(string $opportunityId, array $values, User $by): Tender
    {
        $tender = Tender::query()->create([
            'opportunity_id' => $opportunityId,
            'consultation_ref' => $values['consultation_ref'] ?? null,
            'subject' => $values['subject'] ?? null,
            'platform_url' => $values['platform_url'] ?? null,
            'deadline_at' => $values['deadline_at'] ?? null,
            'answer_expected_on' => $values['answer_expected_on'] ?? null,
            'own_role_id' => $values['own_role_id'] ?? self::soloRole(),
            'created_by' => $by->id,
            'updated_by' => $by->id,
        ]);
        // The checklist: one unticked document per active type.
        foreach (ReferenceItem::query()->where('list', ReferenceList::TenderDocumentType)->where('is_active', true)->orderBy('position')->pluck('id') as $typeId) {
            TenderDocument::query()->create(['tender_id' => $tender->id, 'type_id' => $typeId]);
        }

        return $tender;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, ?Tender $tender, bool $creating): array
    {
        $tenant = app(TenantContext::class)->id();
        $rules = [
            'consultation_ref' => ['nullable', 'string', 'max:100'],
            'subject' => ['nullable', 'string', 'max:5000'],
            'platform_url' => ['nullable', 'url:http,https', 'max:500'],
            'deadline_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'answer_expected_on' => ['nullable', 'date_format:Y-m-d'],
            'own_role_id' => ['nullable', ...self::item(ReferenceList::TenderRole, $tender?->own_role_id)],
        ];
        if ($creating) {
            $rules += [
                'title' => ['required', 'string', 'max:200'],
                'buyer_organisation_id' => ['required', 'uuid'],
                'das_id' => ['required', ...self::item(ReferenceList::Das, null)],
                'responsible_user_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant)],
            ];
        }
        $values = validator($data, $rules, [
            'title.required' => 'Indiquez l\'intitulé.',
            'das_id.required' => 'Choisissez le DAS.',
            'buyer_organisation_id.required' => self::NOT_FUNDER,
            'buyer_organisation_id.uuid' => self::NOT_FUNDER,
            'platform_url.url' => 'Adresse web invalide.',
            'date_format' => 'Date invalide.',
            'max' => 'Texte trop long.',
            'uuid' => 'Valeur inconnue.',
            'exists' => 'Valeur inconnue.',
        ])->validate();

        // A deadline is an hour of Paris, stored as a timestamp.
        if (array_key_exists('deadline_at', $values)) {
            $values['deadline_at'] = $values['deadline_at'] === null ? null : CarbonImmutable::createFromFormat('Y-m-d\TH:i', $values['deadline_at'], 'Europe/Paris');
        }
        foreach (['consultation_ref', 'subject', 'platform_url'] as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = trim((string) $values[$key]) ?: null;
            }
        }

        return $values;
    }

    private static function soloRole(): ?string
    {
        return ReferenceItem::query()->where('list', ReferenceList::TenderRole)->where('is_active', true)->orderBy('position')->get(['id', 'meta'])
            ->first(fn (ReferenceItem $i) => ($i->meta['role'] ?? null) === 'solo')?->id;
    }

    private static function pendingResult(): string
    {
        $pending = ReferenceItem::query()->where('list', ReferenceList::TenderLotResult)->where('is_active', true)->orderBy('position')->get(['id', 'meta'])
            ->first(fn (ReferenceItem $i) => ($i->meta['outcome'] ?? null) === null);

        return $pending->id ?? throw ValidationException::withMessages(['result_id' => 'Choisissez le résultat du lot.']);
    }

    /**
     * An active item of $list of the organisme, or the one already stored.
     *
     * @return list<mixed>
     */
    private static function item(ReferenceList $list, ?string $keep): array
    {
        return ['bail', 'uuid', Rule::exists('reference_items', 'id')
            ->where('tenant_id', app(TenantContext::class)->id())
            ->where('list', $list->value)
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('is_active', true)->when($keep !== null, fn ($q2) => $q2->orWhere('id', $keep)))];
    }

    /** The name as shown and downloaded: no path, no control characters. */
    private static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $name))));

        return $name === '' ? 'fichier' : mb_substr($name, 0, 200);
    }
}
