<?php

namespace App\Modules\Documents;

use App\Modules\Documents\Texts\DocumentType;
use App\Modules\Sessions\Public\Paperwork;

/**
 * The documents of a session's trainees and dossiers already sent, or
 * signed, with its dates on them (Sessions\Public\SentPapers): by type and
 * number only, never a name.
 */
final class SessionPapersSent
{
    /** @var list<DocumentType> */
    private const DATED = [
        DocumentType::Convention, DocumentType::Contract, DocumentType::Convocation, DocumentType::ApprenticeshipConvention,
        DocumentType::ProfessionalisationConvention, DocumentType::IndividualContract,
    ];

    /** @return list<string> « Convocation (3) » */
    public static function of(string $sessionId): array
    {
        $trainees = Paperwork::sessionTrainees($sessionId);
        if ($trainees === []) {
            return [];
        }
        $counts = Document::query()->whereIn('type', array_map(fn (DocumentType $t) => $t->value, self::DATED))
            ->where('status', '!=', DocumentStatus::Cancelled->value)
            ->where(fn ($q) => $q->whereNotNull('sent_at')->orWhereIn('status', [DocumentStatus::SignaturePending->value, DocumentStatus::Signed->value]))
            ->where(fn ($q) => $q->whereIn('enrolment_id', array_column($trainees, 'id'))
                ->orWhere(fn ($d) => $d->whereNull('enrolment_id')->whereIn('dossier_id', array_unique(array_column($trainees, 'dossier_id')))))
            ->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type');

        return array_values(array_filter(array_map(
            fn (DocumentType $t) => isset($counts[$t->value]) ? $t->label().' ('.$counts[$t->value].')' : null, self::DATED)));
    }
}
