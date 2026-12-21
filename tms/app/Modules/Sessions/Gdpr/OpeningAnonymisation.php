<?php

namespace App\Modules\Sessions\Gdpr;

use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Booklets\Opening\OpeningParties;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use Illuminate\Database\Eloquent\Builder;

/**
 * RGPD of the opening of the booklets. Anonymised, an
 * apprentice or a trainee loses everything his signers left (names, addresses, browsers,
 * drawings, texts, remarks; the links die); a tutor or the company's signer
 * loses what he left. The role, the mode, the date and the fingerprint
 * stay, and so do the archived PDFs: the proof of a signed commitment, kept
 * as the other signed documents.
 */
final class OpeningAnonymisation
{
    /**
     * @param  list<string>  $personIds
     * @return list<string|null> the drawings to delete
     */
    public static function scrub(array $personIds): array
    {
        return self::wipe(Commitment::query()->where(fn ($q) => $q->whereIn('person_id', $personIds)
            ->orWhereIn('booklet_id', FollowUpBooklet::query()->whereIn('person_id', $personIds)->select('id'))));
    }

    /** @return list<string|null> */
    public static function scrubParcours(string $dossierId, string $personId): array
    {
        return self::wipe(Commitment::query()->whereIn('booklet_id', FollowUpBooklet::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->select('id')));
    }

    /** @return list<array<string, mixed>> */
    public static function export(string $personId): array
    {
        $own = FollowUpBooklet::query()->where('person_id', $personId)->pluck('id')->flip();
        $rows = Commitment::query()->where(fn ($q) => $q->where('person_id', $personId)->orWhereIn('booklet_id', $own->keys()->all()))
            ->orderBy('created_at')->orderBy('id')->get();
        $kinds = FollowUpBooklet::query()->whereKey($rows->pluck('booklet_id')->unique()->values()->all())->get(['id', 'kind'])->keyBy('id');

        return $rows
            ->map(fn (Commitment $c): array => [
                'signataire' => OpeningParties::label($c->covers, $kinds->get($c->booklet_id)->kind ?? BookletKind::Alternance),
                'nom' => $c->signer_name,
                // Another person's address, function and remark are his own.
                ...($c->person_id === $personId ? ['email' => $c->email, 'fonction' => $c->signer_title, 'remarque' => $c->note] : []),
                'envoye_le' => $c->first_sent_at?->toIso8601String(),
                'signe_le' => $c->signed_at?->toIso8601String(),
                'mode' => $c->mode,
                'documents' => array_column($c->documents ?? [], 'title'),
            ])->values()->all();
    }

    /**
     * Merge of two people: the absorbed one's booklet goes to the kept one;
     * when both have one on a dossier, its signatures and archives join the kept.
     */
    public static function merge(string $keepId, string $dropId): void
    {
        foreach (FollowUpBooklet::query()->where('person_id', $dropId)->get() as $booklet) {
            $kept = FollowUpBooklet::query()->where('person_id', $keepId)->where('dossier_id', $booklet->dossier_id)->first();
            if ($kept === null) {
                $booklet->forceFill(['person_id' => $keepId])->save();

                continue;
            }
            Commitment::query()->where('booklet_id', $booklet->id)->whereNotNull('signed_at')->toBase()->update(['booklet_id' => $kept->id, 'updated_at' => now()]);
            $visa = $kept->visa_at === null ? ['visa_at' => $booklet->visa_at, 'visa_by' => $booklet->visa_by] : [];
            $kept->forceFill(['archives' => [...$kept->archives, ...$booklet->archives], ...$visa])->save();
            $booklet->delete();
        }
        Commitment::query()->where('person_id', $dropId)->toBase()->update(['person_id' => $keepId, 'updated_at' => now()]);
    }

    /**
     * @param  Builder<Commitment>  $query
     * @return list<string|null>
     */
    private static function wipe(Builder $query): array
    {
        $paths = array_values((clone $query)->pluck('signature_path')->all());
        $query->toBase()->update([
            'signer_name' => null, 'signer_title' => null, 'email' => null, 'token_hash' => null, 'code_hash' => null, 'note' => null, 'note_at' => null,
            'documents' => null, 'signature_path' => null, 'ip' => null, 'agent' => null, 'updated_at' => now(),
        ]);

        return $paths;
    }
}
