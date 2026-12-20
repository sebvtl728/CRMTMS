<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\BookletText;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Who signs the opening of a booklet, and what: the roles named by the
 * parts of the template (the legal representative only when the apprentice
 * is a minor on the day of the opening), read in the contract and the CRM
 * each time, so that a tutor replaced is asked in his turn; one entry per
 * person (a tutor who signs for the company has both). A role already signed
 * by the same person is never asked again; the signatures of people who no
 * longer hold their role are « former », kept.
 *
 * @phpstan-type Document array{id: string, type: string, title: string, blocks?: list<array{kind: string, lines: list<string>}>, file?: string, sha256?: ?string}
 * @phpstan-type Signer array{key: string, covers: list<string>, person_id: ?string, name: ?string, email: ?string, missing: ?string, row: ?Commitment, documents: list<Document>}
 */
final class OpeningParties
{
    /** Every role, in the order shown; BookletKind::signers names them. */
    public const ROLES = ['trainee', 'legal', 'tutor', 'employer'];

    public const CHANGED = 'Les documents ont changé depuis l\'ouverture de cette page : rechargez-la puis relisez-les.';

    public const TICK_ALL = 'Cochez « J\'ai lu et j\'approuve » pour chaque document.';

    public const TITLE_REQUIRED = 'Indiquez votre fonction dans l\'entreprise.';

    public const NO_FILE = 'Un document à lire est introuvable : ajoutez-le de nouveau dans le modèle de livret.';

    public function __construct(private readonly Fiches $fiches, private readonly BookletSubject $subject) {}

    /**
     * The kind an opening follows: its own once someone signed it, that of
     * the dossier today before (a contract of alternance may arrive after
     * the sending of a trainee's opening).
     */
    public static function kind(string $dossierId, string $personId, ?FollowUpBooklet $booklet): BookletKind
    {
        if ($booklet !== null && ($booklet->kind === BookletKind::Alternance || Commitment::query()->where('booklet_id', $booklet->id)->whereNotNull('signed_at')->exists())) {
            return $booklet->kind;
        }

        return BookletSubject::kind($dossierId, $personId);
    }

    /**
     * Whether the content has something to sign at all.
     *
     * @param  array<string, mixed>  $content  BookletTemplates::content
     */
    public static function needed(array $content): bool
    {
        return self::roles($content) !== [];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array{signers: list<Signer>, former: list<Commitment>}
     */
    public function of(string $dossierId, string $personId, array $content, ?FollowUpBooklet $booklet, BookletKind $kind): array
    {
        $alternance = $kind === BookletKind::Alternance;
        $contract = $alternance ? (Paperwork::alternance($dossierId) ?? []) : [];
        $representative = $alternance ? null : (Paperwork::legalRepresentatives([$dossierId])[$dossierId][$personId] ?? null);

        return $this->compute($personId, $content, $booklet?->opened_on, $kind, [
            'contract' => $contract,
            'header' => $this->subject->of($dossierId, $personId, $kind)['header'] ?? [],
            'legal' => $alternance ? CompanyPages::legal($dossierId, $personId)
                : CompanyPages::legalOf($representative, $this->fiches->birthDates([$personId])[$personId] ?? null),
            // The rows of an opening which changes kind are no longer its own.
            'rows' => $booklet === null || $booklet->kind !== $kind ? collect()
                : Commitment::query()->where('booklet_id', $booklet->id)->orderBy('created_at')->orderBy('id')->get(),
        ]);
    }

    /**
     * Where the openings of trainees out of alternance are (the page of a
     * group), in a fixed number of queries and without their documents.
     *
     * @param  list<array{dossier_id: string, person_id: string, content: array<string, mixed>, booklet: ?FollowUpBooklet}>  $openings
     * @param  array<string, array{training_id: ?string, header: array<string, mixed>}>  $subjects  BookletSubject::trainees
     * @return array<string, list<Signer>> by BookletProfile::key
     */
    public function trainees(array $openings, array $subjects): array
    {
        $legal = Paperwork::legalRepresentatives(array_column($openings, 'dossier_id'));
        $births = $this->fiches->birthDates(array_column($openings, 'person_id'));
        $rows = Commitment::query()->whereIn('booklet_id', array_values(array_filter(array_map(fn (array $o) => $o['booklet']?->id, $openings))))
            ->orderBy('created_at')->orderBy('id')->get()->groupBy('booklet_id');
        $out = [];
        foreach ($openings as $o) {
            $key = BookletProfile::key($o['dossier_id'], $o['person_id']);
            $out[$key] = $this->compute($o['person_id'], $o['content'], $o['booklet']?->opened_on, BookletKind::Centre, [
                'contract' => [], 'header' => $subjects[$key]['header'] ?? [],
                'legal' => CompanyPages::legalOf($legal[$o['dossier_id']][$o['person_id']] ?? null, $births[$o['person_id']] ?? null),
                'rows' => $rows->get($o['booklet']->id ?? '') ?? collect(),
            ], false)['signers'];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  array{contract: array<string, mixed>, header: array<string, mixed>, legal: array<string, mixed>, rows: Collection<int, Commitment>}  $facts
     * @return array{signers: list<Signer>, former: list<Commitment>}
     */
    private function compute(string $personId, array $content, ?CarbonImmutable $openedOn, BookletKind $kind, array $facts, bool $documents = true): array
    {
        ['contract' => $contract, 'header' => $header, 'legal' => $legal, 'rows' => $rows] = $facts;
        $fields = BookletSubject::fields($header, $kind);

        $groups = [];
        foreach (self::roles($content) as $role) {
            if ($role === 'legal' && ! self::minor($legal, $openedOn ?? CentrePages::today())) {
                continue;
            }
            $id = match ($role) {
                'trainee' => $personId,
                'tutor' => $contract['tutor_person_id'] ?? null,
                'employer' => $contract['employer_signer_person_id'] ?? null,
                default => null,
            };
            $id = is_string($id) ? $id : null;
            $same = fn (Commitment $c): bool => $role === 'legal'
                // No fiche to compare: a link still open is his only while the candidature names him; a signature given stays.
                ? in_array('legal', $c->covers, true) && ($c->signed_at !== null || $c->signer_name === $legal['name']) : $id !== null && $c->person_id === $id;
            $signed = $rows->first(fn (Commitment $c) => $c->signed_at !== null && $same($c) && in_array($role, $c->covers, true));
            $group = $signed !== null ? 'signed:'.$signed->id : 'open:'.($id ?? $role);
            $groups[$group] ??= ['covers' => [], 'person_id' => $id, 'row' => $signed ?? $rows->first(fn (Commitment $c) => $c->signed_at === null && $same($c))];
            $groups[$group]['covers'][] = $role;
        }

        $signers = [];
        foreach ($groups as $group) {
            /** @var Commitment|null $row */
            $row = $group['row'];
            $covers = $group['covers'];
            if ($row?->signed_at !== null) {
                $signers[] = ['key' => $covers[0], 'covers' => $covers, 'person_id' => $row->person_id, 'name' => $row->signer_name, 'email' => $row->email,
                    'missing' => null, 'row' => $row, 'documents' => $row->documents ?? []];

                continue;
            }
            $who = $this->who($covers[0], $group['person_id'], $legal, $header, $kind);
            $signers[] = ['key' => $covers[0], 'covers' => $covers, 'person_id' => $group['person_id'], ...$who, 'row' => $row, 'documents' => $documents ? self::documents($content, $covers, $fields) : []];
        }
        $live = array_filter(array_map(fn (array $s) => $s['row']?->id, $signers));

        return ['signers' => $signers, 'former' => $rows->filter(fn (Commitment $c) => $c->signed_at !== null && ! in_array($c->id, $live, true))->values()->all()];
    }

    /**
     * What the signer sends before any signature is taken: every document
     * ticked, the very texts he was shown, what he is in the company.
     *
     * @param  Signer  $signer
     * @param  array<string, mixed>  $data  approved, hash, title
     * @return ?string the signer's title
     *
     * @throws ValidationException
     */
    public static function approved(array $signer, array $data): ?string
    {
        $hash = is_string($data['hash'] ?? null) ? $data['hash'] : '';
        if (! hash_equals(self::hash($signer['documents']), $hash)) {
            throw new UserFacingHttpException(409, self::CHANGED);
        }
        self::requireFiles($signer['documents']);
        $errors = [];
        $approved = is_array($data['approved'] ?? null) ? $data['approved'] : [];
        if (array_diff(array_column($signer['documents'], 'id'), array_filter($approved, is_string(...))) !== []) {
            $errors['approved'] = self::TICK_ALL;
        }
        $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
        if (! in_array('employer', $signer['covers'], true)) {
            $title = '';
        } elseif ($title === '') {
            $errors['title'] = self::TITLE_REQUIRED;
        } elseif (mb_strlen($title) > 100) {
            $errors['title'] = '100 caractères au plus.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $title === '' ? null : $title;
    }

    /** @param list<Document> $documents */
    public static function requireFiles(array $documents): void
    {
        foreach ($documents as $document) {
            if ($document['type'] === TemplateParts::PDF && ($document['sha256'] ?? null) === null) {
                throw new UserFacingHttpException(409, self::NO_FILE);
            }
        }
    }

    /**
     * Writes the signature of $signer (under the lock of the booklet): the
     * documents as he read them, his name and address of that day; his link dies.
     *
     * @param  Signer  $signer
     * @param  array<string, mixed>  $how  mode, signer_title, signature_path, ip, agent
     */
    public static function stamp(FollowUpBooklet $booklet, array $signer, array $how): Commitment
    {
        $row = $signer['row'] ?? new Commitment(['booklet_id' => $booklet->id]);
        $row->forceFill([
            'covers' => $signer['covers'], 'person_id' => $signer['person_id'], 'signer_name' => $signer['name'], 'email' => $signer['email'],
            'documents' => $signer['documents'], 'documents_hash' => self::hash($signer['documents']), 'signed_at' => CarbonImmutable::now(),
            'token_hash' => null, 'code_hash' => null, ...$how,
        ])->save();

        return $row;
    }

    /**
     * The fingerprint of the documents, whatever the order of their keys
     * (PostgreSQL stores them in its own).
     *
     * @param  list<array<string, mixed>>  $documents
     */
    public static function hash(array $documents): string
    {
        $sorted = function (array $value) use (&$sorted): array {
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map(fn (mixed $v) => is_array($v) ? $sorted($v) : $v, $value);
        };

        return hash('sha256', json_encode($sorted($documents), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * @param  list<string>  $covers
     */
    public static function label(array $covers, BookletKind $kind): string
    {
        return implode(' et ', array_map(fn (string $role) => $kind->signers()[$role] ?? $role, $covers));
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private static function roles(array $content): array
    {
        $asked = array_merge([], ...array_map(fn (array $p) => $p['enabled'] ? ($p['signers'] ?? []) : [], $content['parts']));

        return array_values(array_intersect(self::ROLES, $asked));
    }

    /**
     * Whether the legal representative signs when the trainee is a minor.
     *
     * @param  array<string, mixed>  $content
     */
    public static function asksLegal(array $content): bool
    {
        return in_array('legal', self::roles($content), true);
    }

    /** @param array<string, mixed> $legal CompanyPages::legal */
    private static function minor(array $legal, CarbonImmutable $on): bool
    {
        return $legal['adult_on'] instanceof CarbonImmutable ? $on->toDateString() < $legal['adult_on']->toDateString() : $legal['recorded'];
    }

    /**
     * @param  array<string, mixed>  $legal
     * @param  array<string, mixed>  $header
     * @return array{name: ?string, email: ?string, missing: ?string}
     */
    private function who(string $role, ?string $personId, array $legal, array $header, BookletKind $kind): array
    {
        if ($role === 'legal') {
            return ['name' => $legal['name'], 'email' => $legal['email'], 'missing' => match (true) {
                $legal['name'] === null => 'Indiquez le représentant légal dans la candidature'.($kind === BookletKind::Centre ? ' liée au dossier' : '').'.',
                $legal['email'] === null => 'Ajoutez l\'e-mail du représentant légal dans la candidature.',
                default => null,
            }];
        }
        // A trainee is in the header already (read in one batch for a group).
        $card = match (true) {
            $personId === null => null,
            $kind === BookletKind::Centre => $header['apprentice'] ?? null,
            default => $this->fiches->contactCard('person', $personId),
        };
        if ($card === null) {
            return ['name' => null, 'email' => null, 'missing' => match ($role) {
                'trainee' => 'Fiche introuvable.',
                'tutor' => 'Indiquez le maître d\'apprentissage dans le contrat.',
                default => 'Indiquez qui signe pour l\'entreprise dans le contrat.',
            }];
        }
        $email = is_string($card['email']) ? trim($card['email']) : '';
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;

        return ['name' => trim(($card['first_name'] ?? '').' '.mb_strtoupper((string) $card['last_name'])), 'email' => $email,
            'missing' => $email === null ? 'Ajoutez son e-mail sur sa fiche.' : null];
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  list<string>  $covers
     * @param  array<string, ?string>  $fields
     * @return list<Document>
     */
    private static function documents(array $content, array $covers, array $fields): array
    {
        $out = [];
        foreach ($content['parts'] as $part) {
            if (! $part['enabled'] || array_intersect($part['signers'] ?? [], $covers) === []) {
                continue;
            }
            $document = ['id' => $part['id'], 'type' => $part['type'], 'title' => $part['title']];
            if ($part['type'] === TemplateParts::PDF) {
                $bytes = BookletTemplates::pdfBytes($part);
                $out[] = [...$document, 'file' => $part['file'], 'sha256' => $bytes === null ? null : hash('sha256', $bytes)];
            } else {
                $out[] = [...$document, 'blocks' => BookletText::blocks($part['body'], $fields)];
            }
        }

        return $out;
    }

    /**
     * A new token and what the row keeps of it.
     *
     * @return array{0: string, 1: string}
     */
    public static function token(): array
    {
        $token = Str::random(40);

        return [$token, hash('sha256', $token)];
    }
}
