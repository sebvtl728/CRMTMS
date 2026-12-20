<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\BookletText;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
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
    public const LABELS = ['trainee' => 'Apprenti', 'legal' => 'Représentant légal', 'tutor' => 'Maître d\'apprentissage', 'employer' => 'Entreprise'];

    public const CHANGED = 'Les documents ont changé depuis l\'ouverture de cette page : rechargez-la puis relisez-les.';

    public const TICK_ALL = 'Cochez « J\'ai lu et j\'approuve » pour chaque document.';

    public const TITLE_REQUIRED = 'Indiquez votre fonction dans l\'entreprise.';

    public const NO_FILE = 'Un document à lire est introuvable : ajoutez-le de nouveau dans le modèle de livret.';

    public function __construct(private readonly Fiches $fiches) {}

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
    public function of(string $dossierId, string $personId, array $content, ?FollowUpBooklet $booklet): array
    {
        $contract = Paperwork::alternance($dossierId) ?? [];
        $header = FollowUpBooklets::companyPdfHeader($dossierId, $personId)['data'] ?? [];
        $fields = BookletSubject::fields($header, BookletKind::Alternance);
        $rows = $booklet === null ? collect() : Commitment::query()->where('booklet_id', $booklet->id)->orderBy('created_at')->orderBy('id')->get();
        $legal = CompanyPages::legal($dossierId, $personId);

        $groups = [];
        foreach (self::roles($content) as $role) {
            if ($role === 'legal' && ! self::minor($legal, $booklet->opened_on ?? CentrePages::today())) {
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
            $who = $this->who($covers[0], $group['person_id'], $legal);
            $signers[] = ['key' => $covers[0], 'covers' => $covers, 'person_id' => $group['person_id'], ...$who, 'row' => $row, 'documents' => self::documents($content, $covers, $fields)];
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
    public static function label(array $covers): string
    {
        return implode(' et ', array_map(fn (string $role) => self::LABELS[$role] ?? $role, $covers));
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private static function roles(array $content): array
    {
        $asked = array_merge([], ...array_map(fn (array $p) => $p['enabled'] ? ($p['signers'] ?? []) : [], $content['parts']));

        return array_values(array_intersect(array_keys(self::LABELS), $asked));
    }

    /** @param array<string, mixed> $legal CompanyPages::legal */
    private static function minor(array $legal, CarbonImmutable $on): bool
    {
        return $legal['adult_on'] instanceof CarbonImmutable ? $on->toDateString() < $legal['adult_on']->toDateString() : $legal['recorded'];
    }

    /**
     * @param  array<string, mixed>  $legal
     * @return array{name: ?string, email: ?string, missing: ?string}
     */
    private function who(string $role, ?string $personId, array $legal): array
    {
        if ($role === 'legal') {
            return ['name' => $legal['name'], 'email' => $legal['email'], 'missing' => match (true) {
                $legal['name'] === null => 'Indiquez le représentant légal dans la candidature.',
                $legal['email'] === null => 'Ajoutez l\'e-mail du représentant légal dans la candidature.',
                default => null,
            }];
        }
        $card = $personId === null ? null : $this->fiches->contactCard('person', $personId);
        if ($card === null) {
            return ['name' => null, 'email' => null, 'missing' => $role === 'tutor' ? 'Indiquez le maître d\'apprentissage dans le contrat.' : 'Indiquez qui signe pour l\'entreprise dans le contrat.'];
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
