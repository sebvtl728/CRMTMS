<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\Journal\GroupVisa;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Validation\ValidationException;

/**
 * « Ouverture du groupe »: the openings of the trainees of a session whose
 * booklet the user follows, out of alternance (the opening of an apprentice
 * involves his company: it stays in his own booklet). Each trainee is dealt
 * with by BookletOpening in his own transaction: a refusal never stops nor
 * undoes the others, and is told with its reason.
 *
 * @phpstan-type OpeningRow array{dossier_id: string, person_id: string, name: string, state: 'nothing'|'to_send'|'pending'|'ready'|'visaed', signers: list<array{key: string, label: string, name: ?string, status: 'signed'|'pending'|'to_send', missing: ?string}>}
 */
final class GroupOpening
{
    public function __construct(
        private readonly GroupVisa $group,
        private readonly BookletOpening $opening,
        private readonly OpeningParties $parties,
        private readonly BookletTemplates $templates,
        private readonly BookletSubject $subject,
        private readonly Fiches $fiches,
    ) {}

    /**
     * By name, in a fixed number of queries.
     *
     * @return list<OpeningRow>
     */
    public function rows(User $user, TrainingSession $session): array
    {
        $pairs = $this->pairs($user, $session);
        if ($pairs === []) {
            return [];
        }
        $names = $this->fiches->personLabels(array_column($pairs, 'person_id'));
        $subjects = $this->subject->trainees($pairs);
        $booklets = FollowUpBooklet::query()->where('kind', BookletKind::Centre)
            ->whereIn('dossier_id', array_column($pairs, 'dossier_id'))->whereIn('person_id', array_column($pairs, 'person_id'))->get()
            ->keyBy(fn (FollowUpBooklet $b) => BookletProfile::key($b->dossier_id, $b->person_id));
        $templates = $this->templates->resolve(array_values(array_unique(array_filter(array_column($subjects, 'training_id')))), BookletKind::Centre);
        $default = null;

        $openings = [];
        foreach ($pairs as $pair) {
            $key = BookletProfile::key($pair['dossier_id'], $pair['person_id']);
            $booklet = $booklets->get($key);
            $template = $templates[$subjects[$key]['training_id'] ?? '']['template'] ?? null;
            $openings[] = [...$pair, 'booklet' => $booklet,
                'content' => $booklet->content ?? BookletTemplates::content($template ?? $default ??= $this->templates->default(BookletKind::Centre))];
        }
        $signers = $this->parties->trainees($openings, $subjects);

        $rows = [];
        foreach ($openings as $o) {
            $own = $signers[BookletProfile::key($o['dossier_id'], $o['person_id'])];
            $status = fn (array $s): string => BookletOpening::status($s['row']);
            $rows[] = [
                'dossier_id' => $o['dossier_id'],
                'person_id' => $o['person_id'],
                'name' => $names[$o['person_id']]['label'] ?? 'Stagiaire',
                'state' => match (true) {
                    $own === [] => 'nothing',
                    $o['booklet'] !== null && BookletOpening::readyForVisa($o['booklet'], $own) => 'ready',
                    $o['booklet']?->visa_at !== null => 'visaed',
                    in_array('to_send', array_map($status, $own), true) => 'to_send',
                    default => 'pending',
                },
                'signers' => array_map(fn (array $s): array => ['key' => $s['key'], 'label' => OpeningParties::label($s['covers'], BookletKind::Centre),
                    'name' => $s['name'], 'status' => $status($s), 'missing' => $s['missing']], $own),
            ];
        }
        usort($rows, fn (array $a, array $b) => [mb_strtolower($a['name']), $a['dossier_id']] <=> [mb_strtolower($b['name']), $b['dossier_id']]);

        return $rows;
    }

    /**
     * A link to everyone who has neither signed nor an open link (a link
     * already sent keeps working).
     *
     * @return array{done: int, failed: list<string>} « failed »: name and reason
     */
    public function send(User $user, TrainingSession $session): array
    {
        $out = ['done' => 0, 'failed' => []];
        foreach ($this->rows($user, $session) as $row) {
            foreach ($row['signers'] as $signer) {
                if ($signer['status'] === 'to_send') {
                    $this->try($out, $row['name'].($signer['key'] === 'trainee' ? '' : ', '.mb_strtolower($signer['label'])),
                        fn () => $this->opening->send($row['dossier_id'], $row['person_id'], $signer['key'], $user));
                }
            }
        }

        return $out;
    }

    /**
     * @return array{done: int, failed: list<string>, heavy: list<string>} « heavy »: visaed, but the copy is too heavy for an e-mail
     */
    public function visa(User $user, TrainingSession $session): array
    {
        $out = ['done' => 0, 'failed' => []];
        $heavy = [];
        foreach ($this->rows($user, $session) as $row) {
            if ($row['state'] === 'ready') {
                $this->try($out, $row['name'], function () use ($row, $user, &$heavy): void {
                    if (! $this->opening->visa($row['dossier_id'], $row['person_id'], $user)) {
                        $heavy[] = $row['name'];
                    }
                });
            }
        }

        return [...$out, 'heavy' => $heavy];
    }

    /**
     * What a trainee reads before signing on the tablet; null once signed.
     *
     * @return array{documents: list<array<string, mixed>>, hash: string}|null
     */
    public function reading(User $user, string $dossierId, string $personId): ?array
    {
        foreach ($this->opening->state($dossierId, $personId, $user)['signers'] ?? [] as $signer) {
            if ($signer['key'] === 'trainee' && $signer['status'] !== 'signed') {
                return ['documents' => $signer['documents'], 'hash' => $signer['hash']];
            }
        }

        return null;
    }

    public function reaches(User $user, TrainingSession $session, string $dossierId, string $personId): bool
    {
        return in_array(['dossier_id' => $dossierId, 'person_id' => $personId], $this->pairs($user, $session), true);
    }

    /** The template of the session asks for a signature, or an opening of its trainees has begun. */
    public function offered(TrainingSession $session): bool
    {
        return OpeningParties::needed(BookletTemplates::content($this->templates->forTraining($session->training_id, BookletKind::Centre)))
            || FollowUpBooklet::query()->where('kind', BookletKind::Centre)->whereIn('dossier_id', Enrolment::query()->where('training_session_id', $session->id)->select('dossier_id'))->exists();
    }

    /** @return list<array{dossier_id: string, person_id: string}> */
    private function pairs(User $user, TrainingSession $session): array
    {
        $pairs = $this->group->pairs($user, $session);
        $apprentices = Paperwork::alternanceApprentices(array_values(array_unique(array_column($pairs, 'dossier_id'))));

        return array_values(array_filter($pairs, fn (array $p) => ($apprentices[$p['dossier_id']] ?? null) !== $p['person_id']));
    }

    /**
     * @param  array{done: int, failed: list<string>}  $out
     */
    private function try(array &$out, string $who, \Closure $do): void
    {
        try {
            $do();
            $out['done']++;
        } catch (UserFacingHttpException|ValidationException $e) {
            $out['failed'][] = $who.' ('.rtrim($e->getMessage(), '.').')';
        }
    }
}
