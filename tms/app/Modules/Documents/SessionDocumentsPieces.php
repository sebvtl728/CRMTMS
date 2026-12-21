<?php

namespace App\Modules\Documents;

use App\Modules\Core\Signatures\Signatures;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Documents\Texts\DocumentType;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Support\Collection;

/**
 * The documents of a session in its archive (Sessions\Public\ArchivePieces):
 * agreements, convocations, attestations, certificates of the trainees whose
 * dossier the viewer may see the documents of. Always the archived PDF, the
 * signed one when there is one. The image rights are no proof of the
 * training: left out.
 */
final class SessionDocumentsPieces
{
    private const AGREEMENTS = [DocumentType::Convention, DocumentType::Contract, DocumentType::ApprenticeshipConvention, DocumentType::ProfessionalisationConvention];

    private const DOCUMENTS = '?etape=stagiaires#documents';

    /** @return list<ArchiveFamily> */
    public static function for(string $sessionId, User $viewer): array
    {
        $trainees = Paperwork::sessionTrainees($sessionId);
        $viewable = array_flip(Paperwork::allowedDossiers($viewer, Permissions::VIEW, array_column($trainees, 'dossier_id')));
        $visible = array_values(array_filter($trainees, fn (array $e) => isset($viewable[$e['dossier_id']])));
        if ($trainees !== [] && $visible === []) {
            return [
                ArchiveFamily::hidden('agreements', 'Conventions et contrats', '02-conventions-contrats', [5]),
                ArchiveFamily::hidden('convocations', 'Convocations', '03-convocations', [9]),
                ArchiveFamily::hidden('attestations', 'Attestations', '10-attestations', [11]),
                ArchiveFamily::hidden('certificates', 'Certificats de réalisation', '11-certificats-realisation', []),
            ];
        }

        $dossierIds = array_values(array_unique(array_column($visible, 'dossier_id')));
        $enrolmentIds = array_column($visible, 'id');
        /** @var Collection<int, Document> $documents */
        $documents = $visible === [] ? collect() : Document::query()->where('status', '!=', DocumentStatus::Cancelled->value)
            ->where(fn ($q) => $q
                ->where(fn ($d) => $d->whereIn('dossier_id', $dossierIds)->whereNull('enrolment_id')->whereIn('type', self::values(self::AGREEMENTS)))
                ->orWhereIn('enrolment_id', $enrolmentIds))
            ->orderBy('issued_at')->orderBy('number')->get();
        $unseen = count($trainees) - count($visible);
        $persons = array_column($visible, 'person_id', 'id');
        $of = fn (DocumentType ...$types): Collection => $documents->filter(fn (Document $d) => in_array($d->type, self::values(array_values($types)), true))->values();
        $files = fn (Collection $docs): ?\Closure => $docs->isEmpty() ? null : fn (): array => self::files($docs, $persons);

        $agreements = $of(...self::AGREEMENTS);
        $signed = $agreements->where('status', DocumentStatus::Signed)->pluck('dossier_id')->unique()->count();
        $total = count($dossierIds);
        $issued = $agreements->pluck('dossier_id')->unique()->count();

        $convocations = $of(DocumentType::Convocation);
        $sent = $convocations->whereNotNull('sent_at')->pluck('enrolment_id')->unique()->count();
        $attestations = $of(DocumentType::CompletionCertificate);
        $certificates = $of(DocumentType::RealisationCertificate);
        $n = count($visible);

        return [
            new ArchiveFamily('agreements', 'Conventions et contrats', '02-conventions-contrats', [5],
                $signed === 0 && $issued > 0 ? ArchiveFamily::PARTIAL : ArchiveFamily::progress($signed, $total),
                self::sentence($total, "{$signed} signé".self::s($signed)." sur {$total}".($issued < $total ? ' ; '.($total - $issued).' à émettre' : ''), $unseen),
                // One dossier: its page issues and sends the agreement.
                $total === 1 ? '/dossiers/'.$dossierIds[0] : '?etape=stagiaires#enrolments',
                $files($agreements)),
            new ArchiveFamily('convocations', 'Convocations', '03-convocations', [9],
                $sent === 0 && $convocations->isNotEmpty() ? ArchiveFamily::PARTIAL : ArchiveFamily::progress($sent, $n),
                self::sentence($n, "{$sent} envoyée".self::s($sent)." sur {$n}", $unseen), self::DOCUMENTS,
                $files($of(DocumentType::Convocation, DocumentType::IndividualContract, DocumentType::InternalRules))),
            self::perTrainee('attestations', 'Attestations', '10-attestations', [11], $attestations, $n, $unseen,
                $files($of(DocumentType::EntryCertificate, DocumentType::CompletionCertificate))),
            // The funder's proof: no indicator of the referential asks for it.
            self::perTrainee('certificates', 'Certificats de réalisation', '11-certificats-realisation', [], $certificates, $n, $unseen, $files($certificates)),
        ];
    }

    /**
     * @param  list<int>  $indicators
     * @param  Collection<int, Document>  $documents
     */
    private static function perTrainee(string $key, string $title, string $folder, array $indicators, Collection $documents, int $total, int $unseen, ?\Closure $files): ArchiveFamily
    {
        $done = $documents->pluck('enrolment_id')->unique()->count();
        $word = $key === 'attestations' ? 'émise' : 'émis';

        return new ArchiveFamily($key, $title, $folder, $indicators, ArchiveFamily::progress($done, $total),
            self::sentence($total, "{$done} {$word}".($word === 'émise' ? self::s($done) : '')." sur {$total}", $unseen), self::DOCUMENTS, $files);
    }

    private static function sentence(int $total, string $text, int $unseen): string
    {
        return $total === 0 ? 'Aucun stagiaire inscrit.' : $text.'.'.($unseen === 0 ? '' : " {$unseen} stagiaire".self::s($unseen).' non visible'.self::s($unseen).' avec vos droits.');
    }

    private static function s(int $n): string
    {
        return $n > 1 ? 's' : '';
    }

    /**
     * @param  Collection<int, Document>  $documents
     * @param  array<string, string>  $persons  person id by enrolment
     * @return list<ArchiveFile>
     */
    private static function files(Collection $documents, array $persons): array
    {
        $names = app(Fiches::class)->personLabels(array_values(array_unique($persons)));
        $signatures = Signatures::latestForMany(DocumentSignatures::SUBJECT, $documents->pluck('id')->all());

        return $documents->map(function (Document $d) use ($names, $persons, $signatures): ArchiveFile {
            $request = $signatures[$d->id] ?? null;
            $signed = $d->status === DocumentStatus::Signed ? $request : null;
            $name = implode(' - ', array_filter([
                $d->enrolment_id === null ? null : ($names[$persons[$d->enrolment_id] ?? '']['label'] ?? 'Stagiaire'),
                DocumentType::labelOf($d->type),
                $d->number,
                $signed === null && DocumentType::tryFrom($d->type)?->signable() ? 'non signé' : null,
            ]));

            return ArchiveFile::archived($name.'.pdf', fn (): string => $signed === null ? DocumentPdf::archived($d) : Signatures::signedPdf($signed));
        })->values()->all();
    }

    /**
     * @param  list<DocumentType>  $types
     * @return list<string>
     */
    private static function values(array $types): array
    {
        return array_map(fn (DocumentType $t) => $t->value, $types);
    }
}
