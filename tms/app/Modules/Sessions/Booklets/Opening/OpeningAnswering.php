<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\SigningCode;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * What a signer of the opening does by his link: he checks what the centre
 * holds about him (and reports an error: he changes nothing himself), reads
 * and ticks each document, then signs once with a code and a drawing. He
 * sees his own information and what the contract says, never another
 * person's address or phone.
 *
 * @phpstan-import-type Signer from OpeningParties
 */
final class OpeningAnswering
{
    public const MAX_NOTE = 1000;

    public function __construct(
        private readonly OpeningParties $parties,
        private readonly SigningCode $codes,
        private readonly Fiches $fiches,
        private readonly BookletSubject $subject,
    ) {}

    /** The open commitment of $token; null for anything invalid (the public page answers the same 404). */
    public function find(string $token): ?Commitment
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $row = Commitment::query()->where('token_hash', hash('sha256', $token))->first();

        return $row !== null && $this->signer($row) !== null ? $row : null;
    }

    /**
     * The signer a link still belongs to: open, the dossier and its contract
     * (or enrolment) there, the person of the booklet not anonymised, the person still in the role.
     *
     * @return Signer|null
     */
    public function signer(Commitment $row, ?FollowUpBooklet $booklet = null): ?array
    {
        $booklet ??= FollowUpBooklet::query()->find($row->booklet_id);
        if (! $row->isOpen() || $booklet === null || ! Dossier::query()->whereKey($booklet->dossier_id)->exists()
            // The contract or the enrolment gone, or a contract arrived before any signature: the texts are no longer those.
            || ! BookletSubject::active($booklet->dossier_id, $booklet->person_id, $booklet->kind)
            || OpeningParties::kind($booklet->dossier_id, $booklet->person_id, $booklet) !== $booklet->kind
            || $this->fiches->anonymisedIds([$booklet->person_id]) !== []) {
            return null;
        }
        foreach ($this->parties->of($booklet->dossier_id, $booklet->person_id, $booklet->content, $booklet, $booklet->kind)['signers'] as $signer) {
            if ($signer['row']?->id === $row->id) {
                return $signer;
            }
        }

        return null;
    }

    /**
     * The props of the public page.
     *
     * @param  \Closure(string): string  $documentUrl
     * @return array<string, mixed>
     */
    public function view(Commitment $row, \Closure $documentUrl): array
    {
        $booklet = FollowUpBooklet::query()->findOrFail($row->booklet_id);
        $signer = $this->signer($row, $booklet) ?? abort(404);

        return [
            'state' => 'open',
            'title' => $booklet->kind->defaultName().' : ouverture',
            'role' => OpeningParties::label($signer['covers'], $booklet->kind),
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
            'name' => $signer['name'],
            'expires_on' => $row->expires_at?->setTimezone('Europe/Paris')->format('d/m/Y'),
            'information' => $this->information($booklet, $signer),
            'documents' => BookletOpening::shownDocuments($signer['documents'], $documentUrl),
            'hash' => OpeningParties::hash($signer['documents']),
            'needs_title' => in_array('employer', $signer['covers'], true),
            'reported' => $row->note !== null,
        ];
    }

    /** @return array{bytes: string}|null an annex this signer must read */
    public function document(Commitment $row, string $documentId): ?array
    {
        $documents = $this->signer($row)['documents'] ?? [];
        foreach ($documents as $document) {
            if ($document['id'] === $documentId && isset($document['file'])) {
                $bytes = BookletTemplates::pdfBytes($document);

                return $bytes === null ? null : ['bytes' => $bytes];
            }
        }

        return null;
    }

    public function report(Commitment $row, mixed $note): void
    {
        $note = is_string($note) ? trim($note) : '';
        if ($note === '' || mb_strlen($note) > self::MAX_NOTE) {
            throw ValidationException::withMessages(['note' => $note === '' ? 'Dites ce qui est faux.' : '1 000 caractères au plus.']);
        }
        $row->forceFill(['note' => $note, 'note_at' => CarbonImmutable::now()])->save();
    }

    public function sendCode(Commitment $row): void
    {
        [$template, $email, $code] = DB::transaction(function () use ($row): array {
            [$booklet, $locked] = $this->lockOpen($row);

            return [OpeningMail::key(OpeningMail::CODE, $booklet->kind), (string) $locked->email, SigningCode::issue($locked)];
        });
        $this->codes->mail($template, $email, $code);
    }

    /**
     * @param  array<string, mixed>  $data  approved, hash, title, code, drawing
     *
     * @throws ValidationException
     */
    public function sign(Commitment $row, array $data, string $ip, string $agent): void
    {
        $png = SignatureDrawing::decode(is_string($data['drawing'] ?? null) ? $data['drawing'] : '');
        $signed = DB::transaction(function () use ($row, $data, $png, $ip, $agent): bool {
            [$booklet, $locked, $signer] = $this->lockOpen($row);
            $title = OpeningParties::approved($signer, $data);
            if (! SigningCode::accepts($locked, is_string($data['code'] ?? null) ? $data['code'] : '')) {
                return false; // the try is counted (committed), then refused below
            }
            $path = TenantStorage::path('booklet_signatures', 'opening-'.$locked->id.'.png');
            Storage::disk(TenantStorage::DISK)->put($path, $png);
            // The address the code went to, not one changed on the fiche since.
            OpeningParties::stamp($booklet, [...$signer, 'row' => $locked, 'email' => $locked->email], [
                'mode' => 'online', 'signer_title' => $title, 'signature_path' => $path, 'ip' => mb_substr($ip, 0, 45), 'agent' => mb_substr($agent, 0, 500),
            ]);

            return true;
        });
        if (! $signed) {
            throw ValidationException::withMessages(['code' => SigningCode::WRONG]);
        }
    }

    /**
     * The booklet then the row locked, the link still the signer's.
     *
     * @return array{0: FollowUpBooklet, 1: Commitment, 2: Signer}
     */
    private function lockOpen(Commitment $row): array
    {
        $booklet = FollowUpBooklet::query()->whereKey($row->booklet_id)->lockForUpdate()->firstOrFail();
        $locked = Commitment::query()->lockForUpdate()->findOrFail($row->id);
        $signer = $locked->token_hash === $row->token_hash ? $this->signer($locked, $booklet) : null;
        if ($signer === null) {
            throw new UserFacingHttpException(409, 'Ce lien n\'est plus valable : il a servi ou a été renouvelé.');
        }

        return [$booklet, $locked, $signer];
    }

    /**
     * @param  Signer  $signer
     * @return list<array{title: string, rows: list<array{label: string, value: string}>}>
     */
    private function information(FollowUpBooklet $booklet, array $signer): array
    {
        $data = $this->subject->of($booklet->dossier_id, $booklet->person_id, $booklet->kind)['header'] ?? [];
        $alternance = $booklet->kind === BookletKind::Alternance;
        if (! $alternance && in_array('trainee', $signer['covers'], true)) {
            $own = $this->fiches->contactCard('person', $booklet->person_id);
            $data['apprentice'] = [...($data['apprentice'] ?? []), 'address' => $own['address'] ?? null, 'phone' => $own['phone'] ?? null];
        }
        $card = fn (?array $c, string $name): array => [$name => $c['label'] ?? null, 'Adresse' => $c['address'] ?? null, 'Téléphone' => $c['phone'] ?? null, 'E-mail' => $c['email'] ?? null];
        $blocks = [];
        foreach ($signer['covers'] as $role) {
            $blocks[match ($role) {
                'employer' => 'Votre entreprise',
                default => 'Vous',
            }] = match ($role) {
                'trainee' => ['Nom' => $data['apprentice']['name'] ?? null, 'Date de naissance' => $data['apprentice']['birth_date'] ?? null,
                    'Adresse' => $data['apprentice']['address'] ?? null, 'Téléphone' => $data['apprentice']['phone'] ?? null, 'E-mail' => $data['apprentice']['email'] ?? null],
                'legal' => ! $alternance ? ['Nom' => $signer['name'], 'E-mail' => $signer['email']] : ['Nom' => $signer['name'], 'Lien avec l\'apprenti' => $data['legal']['relationship'] ?? null,
                    'Téléphone' => $data['legal']['phone'] ?? null, 'E-mail' => $data['legal']['email'] ?? null],
                'tutor' => ['Nom' => $signer['name'], 'Téléphone' => $data['tutor']['phone'] ?? null, 'E-mail' => $data['tutor']['email'] ?? null],
                default => [...$card($data['employer'] ?? null, 'Entreprise'), 'Signataire' => $signer['name']],
            };
        }
        $dates = isset($data['contract']) ? 'du '.$data['contract']['starts_on'].' au '.$data['contract']['ends_on'] : null;
        $blocks[$alternance ? 'Le contrat' : 'La formation'] = ! $alternance ? [
            'Stagiaire' => $data['apprentice']['name'] ?? null,
            'Formation' => $data['training']['title'] ?? null,
            ...(isset($data['employer']) ? ['Entreprise' => $data['employer']['label']] : []),
            'Dates' => $dates,
        ] : [
            'Apprenti' => $data['apprentice']['name'] ?? null,
            'Entreprise' => $data['employer']['label'] ?? null,
            'Maître d\'apprentissage' => $data['tutor']['label'] ?? null,
            'Formation' => $data['training']['title'] ?? null,
            'Dates' => $dates,
        ];

        return array_map(fn (string $title, array $rows) => ['title' => $title, 'rows' => array_map(
            fn (string $label, ?string $value) => ['label' => $label, 'value' => $value ?? 'non renseigné'], array_keys($rows), array_values($rows),
        )], array_keys($blocks), array_values($blocks));
    }
}
