<?php

namespace App\Modules\Documents;

use App\Modules\Core\Companies\Company;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Documents\Texts\DocumentType;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Mail\Mailable;

/**
 * The e-mail of a document: subject and message typed in the window, plain
 * text only, the archived PDF attached as « <numéro>.pdf ».
 */
class DocumentMail extends Mailable
{
    public function __construct(
        private readonly string $mailSubject,
        private readonly string $text,
        private readonly string $pdf,
        private readonly string $fileName,
    ) {}

    public function build(): self
    {
        return $this->subject($this->mailSubject)
            ->text('mail.plain-text', ['text' => $this->text])
            ->attachData($this->pdf, $this->fileName, ['mime' => 'application/pdf']);
    }

    /**
     * What the window proposes: the frozen recipient's e-mail (for a
     * document addressed to the entreprise without one: the e-mail of the
     * current contact of the dossier, else the address its quote reached,
     * signer first) and the organisme's template filled in.
     *
     * @param  array<string, mixed>|null  $dossier  Paperwork::dossier(), already read for a page
     * @return array{to: string, subject: string, body: string}
     */
    public static function defaults(Document $document, ?array $dossier = null, ?string $companyName = null): array
    {
        $type = DocumentType::from($document->type);
        $dossier ??= Paperwork::dossier($document->dossier_id);
        $snapshot = $document->recipient_snapshot;
        $text = app(MailTemplates::class)->render(DocumentMailTemplates::key($type), [
            'numero' => $document->number,
            'document' => $type->label(),
            'formation' => $dossier === null ? '' : implode(' ; ', array_map(fn (array $l) => $l['label'], array_filter($dossier['lines'], fn (array $l) => $l['kind'] === 'training'))),
            'dates' => $dossier === null ? '' : implode(' ; ', array_map(fn (array $s) => DocumentPdf::period($s['starts_on'], $s['ends_on']), $dossier['sessions'])),
            'societe' => $companyName ?? Company::query()->find($document->company_id)->name ?? '',
            'destinataire' => (string) ($snapshot['name'] ?? ''),
        ]);

        return ['to' => self::recipient($type, $snapshot, $dossier), 'subject' => $text['subject'], 'body' => $text['body']];
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @param  array<string, mixed>|null  $dossier
     */
    private static function recipient(DocumentType $type, ?array $snapshot, ?array $dossier): string
    {
        $email = trim((string) ($snapshot['email'] ?? ''));
        if ($email !== '' || ! $type->forCompany() || $dossier === null) {
            return $email;
        }
        $contact = is_string($dossier['contact_person_id'] ?? null) ? $dossier['contact_person_id'] : null;
        $email = $contact === null ? null : (app(Fiches::class)->personEmails([$contact])[$contact] ?? null);

        return trim((string) ($email ?? $dossier['quote_email'] ?? ''));
    }
}
