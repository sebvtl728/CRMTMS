<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplate;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The opening of a booklet (of an apprentice, or of a trainee), on the centre's side (spec
 * 2026-12-20 § 6): what is missing on the fiches, the links sent together
 * (the texts are frozen at the first one), a signature on the centre's
 * screen or on paper, then the centre's visa, last, which archives the PDF
 * and sends everyone his copy. The monthly follow-up never waits for it.
 * The signers' side is OpeningAnswering; who signs what is OpeningParties.
 *
 * @phpstan-import-type Signer from OpeningParties
 * @phpstan-import-type Document from OpeningParties
 */
final class BookletOpening
{
    public const NOTHING = 'Le modèle de livret ne demande aucune signature.';

    public const NO_BOOKLET = 'Ce stagiaire n\'a plus de livret de suivi : l\'ouverture reste lisible, mais rien ne part.';

    public const SIGNED_BEFORE = 'Cette ouverture a été signée avant le contrat d\'alternance : elle reste celle du livret de suivi.';

    public const SIGNED = 'Ce signataire a déjà signé.';

    /** An e-mail with a heavier attachment is refused by most servers. */
    public const MAX_COPY_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly OpeningParties $parties,
        private readonly OpeningArchive $archive,
        private readonly BookletTemplates $templates,
        private readonly Fiches $fiches,
        private readonly BookletSubject $subject,
    ) {}

    public static function bookletOf(string $dossierId, string $personId): ?FollowUpBooklet
    {
        return Str::isUuid($dossierId) && Str::isUuid($personId)
            ? FollowUpBooklet::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->first() : null;
    }

    /** Whether the booklet has an opening to show: something to sign in its texts, or one begun (of the same kind: see state). */
    public function shown(string $dossierId, string $personId): bool
    {
        $booklet = self::bookletOf($dossierId, $personId);
        $kind = OpeningParties::kind($dossierId, $personId, $booklet);

        return $booklet?->kind === $kind || OpeningParties::needed($this->current($dossierId, $personId, $kind));
    }

    /**
     * What the « Ouverture » tab shows; null when there is nothing to sign.
     *
     * @return array<string, mixed>|null
     */
    public function state(string $dossierId, string $personId, User $viewer): ?array
    {
        $booklet = self::bookletOf($dossierId, $personId);
        $kind = OpeningParties::kind($dossierId, $personId, $booklet);
        $current = $this->current($dossierId, $personId, $kind);
        if ($booklet?->kind !== $kind) {
            // Not signed yet when the contract of alternance arrived: to send again, with the other texts.
            $booklet = null;
        }
        $content = $booklet->content ?? $current;
        if ($booklet === null && ! OpeningParties::needed($content)) {
            return null;
        }
        $parties = $this->parties->of($dossierId, $personId, $content, $booklet, $kind);
        $signers = $parties['signers'];
        $ids = [$dossierId, $personId];
        $signed = fn (Commitment $c): array => ['mode' => $c->mode, 'at' => self::moment($c->signed_at), 'title' => $c->signer_title];

        return [
            'opened_on' => $booklet?->opened_on->format('d/m/Y'),
            'template' => $content['name'],
            // Read only once the contract or the enrolment is gone.
            'editable' => BookletSubject::active($dossierId, $personId, $kind),
            'notice' => $kind === BookletKind::Centre && BookletSubject::kind($dossierId, $personId) === BookletKind::Alternance ? self::SIGNED_BEFORE : null,
            'can_refresh' => $booklet !== null && ! $this->anySigned($booklet) && OpeningParties::hash([$current]) !== OpeningParties::hash([$content]),
            'checklist' => $this->checklist($dossierId, $personId, $signers, $viewer, $kind),
            'signers' => array_map(fn (array $s): array => [
                'key' => $s['key'],
                'label' => OpeningParties::label($s['covers'], $kind),
                'name' => $s['name'],
                'email' => $s['email'],
                'missing' => $s['missing'],
                'needs_title' => in_array('employer', $s['covers'], true),
                'status' => self::status($s['row']),
                'signature' => $s['row']?->signed_at !== null ? $signed($s['row']) : null,
                'link' => $s['row']?->isOpen() === true ? [
                    'email_status' => $s['row']->email_status,
                    'sent_on' => $s['row']->sent_at?->setTimezone('Europe/Paris')->format('d/m/Y'),
                    'expires_on' => $s['row']->expires_at?->setTimezone('Europe/Paris')->format('d/m/Y'),
                ] : null,
                'documents' => self::shownDocuments($s['documents'], fn (string $id) => route('sessions.booklets.opening.document', [...$ids, $id], false)),
                'hash' => OpeningParties::hash($s['documents']),
            ], $signers),
            // Those of a signer replaced since too: the centre closes each one.
            'notes' => $booklet === null ? [] : Commitment::query()->where('booklet_id', $booklet->id)->whereNotNull('note')->orderBy('note_at')->get()
                ->map(fn (Commitment $c): array => ['id' => $c->id, 'label' => OpeningParties::label($c->covers, $kind), 'name' => $c->signer_name,
                    'text' => (string) $c->note, 'at' => self::moment($c->note_at)])->all(),
            'former' => array_map(fn (Commitment $c): array => ['label' => OpeningParties::label($c->covers, $kind), 'name' => $c->signer_name, ...$signed($c)], $parties['former']),
            'visa' => $booklet?->visa_at === null ? null : [
                'by' => $booklet->visa_by === null ? null : User::query()->whereKey($booklet->visa_by)->value('name'),
                'at' => self::moment($booklet->visa_at),
            ],
            'can_visa' => $booklet !== null && self::readyForVisa($booklet, $signers),
            'archives' => array_map(fn (array $a): array => [
                'at' => self::moment(CarbonImmutable::parse($a['at'])), 'url' => route('sessions.booklets.opening.archive', [...$ids, $a['id']], false),
            ], array_reverse($booklet->archives ?? [])),
        ];
    }

    /**
     * Sends (again: the former link dies) his link to $signer, or to
     * everyone who has not signed; $by null for a reminder. Without an
     * address, a signer is skipped (a refusal when he is the one asked).
     *
     * @return array{sent: list<string>, missing: list<string>} addresses, and who could not be reached
     */
    public function send(string $dossierId, string $personId, ?string $signer, ?User $by): array
    {
        return DB::transaction(function () use ($dossierId, $personId, $signer, $by): array {
            $booklet = $this->locked($dossierId, $personId, $by);
            $targets = $signer === null
                ? array_filter($this->parties->of($dossierId, $personId, $booklet->content, $booklet, $booklet->kind)['signers'], fn (array $s) => $s['row']?->signed_at === null)
                : [$this->unsigned($booklet, $signer)];
            if ($targets === []) {
                throw new UserFacingHttpException(409, 'Tout le monde a signé.');
            }
            $out = ['sent' => [], 'missing' => []];
            foreach ($targets as $target) {
                if ($target['email'] === null) {
                    $out['missing'][] = OpeningParties::label($target['covers'], $booklet->kind);

                    continue;
                }
                OpeningParties::requireFiles($target['documents']);
                [$token, $hash] = OpeningParties::token();
                $row = $target['row'] ?? new Commitment(['booklet_id' => $booklet->id, 'created_by' => $by?->id]);
                $row->forceFill([
                    'covers' => $target['covers'], 'person_id' => $target['person_id'], 'signer_name' => $target['name'], 'email' => $target['email'],
                    'token_hash' => $hash, 'expires_at' => CarbonImmutable::now('Europe/Paris')->startOfDay()->addDays(FollowUpLinks::VALID_DAYS)->endOfDay(),
                    'first_sent_at' => $row->first_sent_at ?? CarbonImmutable::now(), 'code_hash' => null, 'code_sent_at' => null,
                    'email_status' => 'pending', 'email_error_code' => null,
                ])->save();
                SendOpeningLink::dispatch($row->id, $token)->afterCommit();
                $out['sent'][] = $target['email'];
            }
            if ($out['sent'] === []) {
                throw new UserFacingHttpException(409, $signer !== null && isset(reset($targets)['missing']) ? (string) reset($targets)['missing'] : 'Aucun signataire n\'a d\'adresse e-mail : complétez leurs fiches.');
            }

            return $out;
        });
    }

    /** Takes the template as it is now, while nobody has signed. */
    public function refresh(string $dossierId, string $personId, User $by): void
    {
        DB::transaction(function () use ($dossierId, $personId, $by): void {
            $booklet = $this->locked($dossierId, $personId, $by);
            if ($this->anySigned($booklet)) {
                throw new UserFacingHttpException(409, 'Quelqu\'un a déjà signé : les textes du livret ne changent plus.');
            }
            $template = $this->template($dossierId, $personId, $booklet->kind);
            $booklet->forceFill(['content' => BookletTemplates::content($template), 'template_id' => $template->id])->save();
        });
    }

    /**
     * The signer reads, ticks and signs on the centre's screen (no code: the centre sees him).
     *
     * @param  array<string, mixed>  $data  approved, hash, title, drawing
     */
    public function signOnSite(string $dossierId, string $personId, string $signer, array $data, User $by): void
    {
        $png = SignatureDrawing::decode(is_string($data['drawing'] ?? null) ? $data['drawing'] : '');
        $path = TenantStorage::path('booklet_signatures', 'opening-'.Str::uuid7()->toString().'.png');
        try {
            DB::transaction(function () use ($dossierId, $personId, $signer, $data, $png, $path, $by): void {
                $booklet = $this->locked($dossierId, $personId, $by);
                $target = $this->unsigned($booklet, $signer);
                $this->requireName($target);
                $title = OpeningParties::approved($target, $data);
                Storage::disk(TenantStorage::DISK)->put($path, $png);
                OpeningParties::stamp($booklet, $target, ['mode' => 'on_site', 'signer_title' => $title, 'signature_path' => $path, 'created_by' => $by->id]);
            });
        } catch (Throwable $e) {
            Storage::disk(TenantStorage::DISK)->delete($path);

            throw $e;
        }
    }

    /** « Signé sur papier »: the fallback, without a drawing. */
    public function paper(string $dossierId, string $personId, string $signer, User $by): void
    {
        DB::transaction(function () use ($dossierId, $personId, $signer, $by): void {
            $booklet = $this->locked($dossierId, $personId, $by);
            $target = $this->unsigned($booklet, $signer);
            $this->requireName($target);
            OpeningParties::requireFiles($target['documents']);
            OpeningParties::stamp($booklet, $target, ['mode' => 'paper', 'created_by' => $by->id]);
        });
    }

    /** The error a signer reported is dealt with (he may have been replaced since). */
    public function noteDone(string $dossierId, string $personId, string $commitmentId): void
    {
        $booklet = self::bookletOf($dossierId, $personId);
        $row = $booklet === null ? null : Commitment::query()->where('booklet_id', $booklet->id)->find($commitmentId);
        if ($row === null) {
            throw new UserFacingHttpException(404, 'Erreur signalée introuvable.');
        }
        $row->forceFill(['note' => null, 'note_at' => null])->save();
    }

    /**
     * The centre's visa, once everyone has signed (again when a new signer
     * came after it): the PDF is archived with its fingerprint, then each
     * signer receives his copy. False when the PDF is too heavy for an e-mail.
     */
    public function visa(string $dossierId, string $personId, User $by): bool
    {
        $path = null;
        try {
            return DB::transaction(function () use ($dossierId, $personId, $by, &$path): bool {
                $booklet = self::bookletOf($dossierId, $personId) === null ? throw new UserFacingHttpException(409, 'L\'ouverture n\'a pas encore été envoyée.')
                    : $this->locked($dossierId, $personId, $by);
                $parties = $this->parties->of($dossierId, $personId, $booklet->content, $booklet, $booklet->kind);
                if (! self::readyForVisa($booklet, $parties['signers'])) {
                    throw new UserFacingHttpException(409, $booklet->visa_at !== null ? 'L\'ouverture est déjà visée.' : 'Il manque des signatures : le visa du centre vient en dernier.');
                }
                $now = CarbonImmutable::now();
                $rows = [...array_filter(array_map(fn (array $s) => $s['row'], $parties['signers'])), ...$parties['former']];
                $pdf = $this->archive->render($booklet, $rows, (string) $by->name, $now);
                $id = (string) Str::uuid7();
                $path = TenantStorage::path('booklet_signatures', 'openings/'.$id.'.pdf');
                Storage::disk(TenantStorage::DISK)->put($path, $pdf);
                $booklet->forceFill(['visa_at' => $now, 'visa_by' => $by->id,
                    'archives' => [...$booklet->archives, ['id' => $id, 'path' => $path, 'sha256' => hash('sha256', $pdf), 'at' => $now->toIso8601String()]]])->save();
                if (strlen($pdf) > self::MAX_COPY_BYTES) {
                    return false;
                }
                foreach ($parties['signers'] as $signer) {
                    if ($signer['email'] !== null && $signer['row'] !== null) {
                        SendOpeningCopy::dispatch($booklet->id, $id, $signer['row']->id)->afterCommit();
                    }
                }

                return true;
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk(TenantStorage::DISK)->delete($path);
            }

            throw $e;
        }
    }

    /** An annex of the opening, as its signers read it. */
    public function document(string $dossierId, string $personId, string $documentId): ?string
    {
        $booklet = self::bookletOf($dossierId, $personId);
        $kind = OpeningParties::kind($dossierId, $personId, $booklet);
        $content = $booklet?->kind === $kind ? $booklet->content : $this->current($dossierId, $personId, $kind);
        foreach ($content['parts'] as $part) {
            if ($part['id'] === $documentId && $part['type'] === TemplateParts::PDF) {
                return BookletTemplates::pdfBytes($part);
            }
        }

        return null;
    }

    /**
     * The documents for a page: never the storage id of an annex, its address instead.
     *
     * @param  list<Document>  $documents
     * @param  \Closure(string): string  $url
     * @return list<array{id: string, type: string, title: string, blocks: list<array{kind: string, lines: list<string>}>, url: ?string}>
     */
    public static function shownDocuments(array $documents, \Closure $url): array
    {
        return array_map(fn (array $d) => ['id' => $d['id'], 'type' => $d['type'], 'title' => $d['title'], 'blocks' => $d['blocks'] ?? [],
            'url' => $d['type'] === TemplateParts::PDF ? $url($d['id']) : null], $documents);
    }

    /** @param list<Signer> $signers */
    public static function readyForVisa(FollowUpBooklet $booklet, array $signers): bool
    {
        $dates = array_map(fn (array $s) => $s['row']?->signed_at, $signers);

        return $dates !== [] && ! in_array(null, $dates, true) && ($booklet->visa_at === null || max($dates) > $booklet->visa_at);
    }

    /** @return 'signed'|'pending'|'to_send' */
    public static function status(?Commitment $row): string
    {
        return match (true) {
            $row?->signed_at !== null => 'signed',
            $row?->isOpen() === true => 'pending',
            default => 'to_send',
        };
    }

    private static function moment(?CarbonImmutable $at): ?string
    {
        return $at?->setTimezone('Europe/Paris')->format('d/m/Y à H:i');
    }

    private function template(string $dossierId, string $personId, BookletKind $kind): BookletTemplate
    {
        return $this->templates->forTraining($this->subject->trainingId($dossierId, $personId, $kind), $kind);
    }

    /** @return array<string, mixed> */
    private function current(string $dossierId, string $personId, BookletKind $kind): array
    {
        return BookletTemplates::content($this->template($dossierId, $personId, $kind));
    }

    private function anySigned(FollowUpBooklet $booklet): bool
    {
        return Commitment::query()->where('booklet_id', $booklet->id)->whereNotNull('signed_at')->exists();
    }

    /**
     * The booklet locked, its texts frozen when it begins (taken again in the
     * other kind when a contract arrived before any signature: the links of
     * the former texts die). Inside a transaction.
     */
    private function locked(string $dossierId, string $personId, ?User $by): FollowUpBooklet
    {
        $kind = OpeningParties::kind($dossierId, $personId, self::bookletOf($dossierId, $personId));
        if (! BookletSubject::active($dossierId, $personId, $kind)) {
            throw new UserFacingHttpException(409, $kind === BookletKind::Alternance ? CompanyPdf::NO_CONTRACT : self::NO_BOOKLET);
        }
        if (self::bookletOf($dossierId, $personId) === null) {
            $template = $this->template($dossierId, $personId, $kind);
            $content = BookletTemplates::content($template);
            if (! OpeningParties::needed($content)) {
                throw new UserFacingHttpException(409, self::NOTHING);
            }
            // Two sendings at once: the unique key keeps the first one.
            FollowUpBooklet::query()->createOrFirst(['dossier_id' => $dossierId, 'person_id' => $personId],
                ['template_id' => $template->id, 'kind' => $kind, 'content' => $content, 'opened_on' => CentrePages::today()->toDateString(), 'created_by' => $by?->id]);
        }

        $booklet = FollowUpBooklet::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->lockForUpdate()->firstOrFail();
        if (($now = OpeningParties::kind($dossierId, $personId, $booklet)) !== $booklet->kind) {
            $template = $this->template($dossierId, $personId, $now);
            $content = BookletTemplates::content($template);
            if (! OpeningParties::needed($content)) {
                throw new UserFacingHttpException(409, self::NOTHING);
            }
            // Nobody signed: the rows go, and the reminders with them (counted by row); a remark stays to be read.
            Commitment::query()->where('booklet_id', $booklet->id)->whereNull('note')->get()->each(fn (Commitment $c) => $c->delete());
            Commitment::query()->where('booklet_id', $booklet->id)->toBase()->update(['token_hash' => null, 'code_hash' => null, 'first_sent_at' => null, 'updated_at' => now()]);
            $booklet->forceFill(['template_id' => $template->id, 'kind' => $now, 'content' => $content, 'opened_on' => CentrePages::today()->toDateString()])->save();
        }

        return $booklet;
    }

    /** @return Signer */
    private function unsigned(FollowUpBooklet $booklet, string $key): array
    {
        $signed = false;
        foreach ($this->parties->of($booklet->dossier_id, $booklet->person_id, $booklet->content, $booklet, $booklet->kind)['signers'] as $signer) {
            if (in_array($key, $signer['covers'], true)) {
                if ($signer['row']?->signed_at === null) {
                    return $signer;
                }
                $signed = true;
            }
        }

        throw $signed ? new UserFacingHttpException(409, self::SIGNED) : new UserFacingHttpException(404, 'Signataire inconnu.');
    }

    /** @param Signer $signer */
    private function requireName(array $signer): void
    {
        if ($signer['name'] === null) {
            throw new UserFacingHttpException(409, (string) $signer['missing']);
        }
    }

    /**
     * What the fiches must hold before the sending, each with where to fill it.
     *
     * @param  list<Signer>  $signers
     * @return list<array{label: string, ok: bool, url: ?string}>
     */
    private function checklist(string $dossierId, string $personId, array $signers, User $viewer, BookletKind $kind): array
    {
        $alternance = $kind === BookletKind::Alternance;
        // Where the legal representative is typed: the candidature, that of the contract or of the trainee.
        $contract = $alternance ? Paperwork::alternance($dossierId) : (Paperwork::legalRepresentatives([$dossierId])[$dossierId][$personId] ?? null);
        $fiche = fn (string $route, mixed $id): ?string => is_string($id) && $viewer->can('crm.fiches.view') ? route($route, $id, false) : null;
        $file = $contract !== null && $viewer->can($contract['url_permission'] ?? '') ? $contract['url'] ?? null : null;
        $person = $this->fiches->contactCard('person', $personId);
        $employerId = $contract['employer_organisation_id'] ?? null;
        $employer = is_string($employerId) ? $this->fiches->contactCard('organisation', $employerId) : null;
        $own = $fiche('crm.people.show', $personId);
        $rows = ! $alternance ? [['label' => 'Date de naissance du stagiaire', 'ok' => ($person['birth_date'] ?? null) !== null, 'url' => $own]] : [
            ['label' => 'Date de naissance de l\'apprenti', 'ok' => ($person['birth_date'] ?? null) !== null, 'url' => $own],
            ['label' => 'Adresse de l\'apprenti', 'ok' => ($person['address'] ?? null) !== null, 'url' => $own],
            ['label' => 'Adresse de l\'entreprise', 'ok' => ($employer['address'] ?? null) !== null, 'url' => $fiche('crm.organisations.show', $employerId)],
        ];
        foreach ($signers as $s) {
            if ($s['row']?->signed_at !== null) {
                continue;
            }
            $label = OpeningParties::label($s['covers'], $kind);
            $inContract = $s['key'] === 'legal' || $s['person_id'] === null;
            $rows[] = ['label' => $s['missing'] === null ? $label.' : nom et e-mail' : $label.' : '.lcfirst($s['missing']), 'ok' => $s['missing'] === null,
                'url' => $inContract ? $file : $fiche('crm.people.show', $s['person_id'])];
        }

        return $rows;
    }
}
