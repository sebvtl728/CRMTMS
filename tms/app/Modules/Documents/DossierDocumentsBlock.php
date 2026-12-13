<?php

namespace App\Modules\Documents;

use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\PartnerLogos;
use App\Modules\Core\Signatures\Signatures;
use App\Modules\Core\Users\User;
use App\Modules\Documents\Texts\DocumentType;
use App\Modules\Sessions\Public\Paperwork;

/**
 * The « Documents » block of a dossier page (Sessions\Public\DossierBlocks):
 * its documents, newest first, and what the viewer may do. Null without
 * documents.view on the dossier.
 */
final class DossierDocumentsBlock
{
    /**
     * @return array{title: string, empty: string, rows: list<array<string, mixed>>, component: string, props: array<string, mixed>}|null
     */
    public static function for(string $dossierId, User $viewer): ?array
    {
        if (! Paperwork::allows($viewer, Permissions::VIEW, $dossierId)) {
            return null;
        }
        $dossier = Paperwork::dossier($dossierId);
        if ($dossier === null) {
            return null;
        }
        $canManage = Paperwork::allows($viewer, Permissions::MANAGE, $dossierId);
        $documents = Document::query()->where('dossier_id', $dossierId)->orderByDesc('issued_at')->orderByDesc('id')->get();
        // Read once for the whole list: signatures, last failed sendings, companies.
        $signatures = Signatures::latestForMany(DocumentSignatures::SUBJECT, $documents->pluck('id')->all());
        $failures = DocumentSending::query()->whereIn('document_id', $documents->where('email_status', 'failed')->pluck('id')->all())
            ->where('status', 'failed')->orderByDesc('created_at')->get(['document_id', 'error'])->unique('document_id')->pluck('error', 'document_id');
        $companies = Company::query()->whereKey($documents->pluck('company_id')->unique()->values()->all())->pluck('name', 'id');
        // An alternance dossier: the convention of its contract type replaces the classic one.
        // A document for the entreprise issued but neither sent nor sent for signature, for want of an address (automatic convention).
        $unsent = $documents->first(fn (Document $d) => $d->status === DocumentStatus::Issued && $d->sent_at === null
            && (DocumentType::tryFrom($d->type)?->forCompany() ?? false)
            && DocumentMail::defaults($d, $dossier, '')['to'] === '');
        $issuable = $dossier['alternance'] !== null ? DocumentType::forContract((string) $dossier['alternance']['contract_type'])
            : ($dossier['contractor']['type'] === 'organisation' ? DocumentType::Convention : DocumentType::Contract);

        return [
            'title' => 'Documents',
            // The component lists the documents itself: the empty text only when there is none.
            'empty' => $documents->isEmpty() ? 'Aucun document émis.' : '',
            'rows' => [],
            'component' => 'documents.dossier',
            'props' => [
                'dossier_id' => $dossierId,
                'can_manage' => $canManage,
                'unsent' => $unsent === null ? null
                    : DocumentType::labelOf($unsent->type)." {$unsent->number} non envoyée : aucune adresse e-mail pour le contact du dossier. Choisissez un contact avec une adresse e-mail (carte Informations du dossier), ou « Faire signer » en saisissant l'adresse du signataire.",
                // The document of the dossier, then the trainee's forms (one per trainee).
                'issuable' => $canManage ? array_map(fn (DocumentType $t) => ['value' => $t->value, 'label' => $t->label(), 'per_trainee' => $t->perEnrolment(),
                    'partner_logos' => $t->showsPartnerLogos()], [$issuable, ...DocumentType::fromDossier()]) : [],
                // The partner logos of the issuing company, offered at the issue (defaults checked).
                'partner_logos' => $canManage && $dossier['company_id'] !== null ? app(PartnerLogos::class)->list((string) $dossier['company_id']) : [],
                'documents' => $documents->map(fn (Document $d) => [
                    'id' => $d->id,
                    'type' => $d->type,
                    'type_label' => DocumentType::labelOf($d->type),
                    'number' => $d->number,
                    'status' => $d->status->value,
                    'status_label' => $d->status->label(),
                    'issued_at' => $d->issued_at->toIso8601String(),
                    'recipient' => $d->recipient_snapshot['name'] ?? null,
                    'sent_at' => $d->sent_at?->toIso8601String(),
                    'email_status' => $d->email_status,
                    'email_error' => $d->email_status === 'failed' ? ($failures[$d->id] ?? null) : null,
                    'cancel_reason' => $d->cancel_reason,
                    'defaults' => $canManage && ! $d->isCancelled() && DocumentType::tryFrom($d->type) !== null ? DocumentMail::defaults($d, $dossier, (string) ($companies[$d->company_id] ?? '')) : null,
                    'signature' => DocumentSignatures::state($d, $signatures[$d->id] ?? null, true),
                    'can_sign' => $canManage && (DocumentType::tryFrom($d->type)?->signable() ?? false)
                        && ! $d->isCancelled() && $d->status !== DocumentStatus::Signed,
                ])->values()->all(),
            ],
        ];
    }
}
