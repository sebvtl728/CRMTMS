<?php

namespace App\Modules\Sessions\Gdpr;

use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Booklets\FollowUpPage;
use Illuminate\Support\Facades\Storage;

/**
 * RGPD of the follow-up booklet (Crm\Public\FicheLinks). A person
 * anonymised: on all her pages, what she (or the trainer) typed, the frozen
 * names, addresses and browsers of the signatures and the drawings go; the
 * months, the dates of signature, the paper flags, the visas and the
 * A / ECA / NA marks stay (no personal data).
 */
final class BookletAnonymisation
{
    /**
     * @param  list<string>  $personIds
     */
    public static function scrub(array $personIds): void
    {
        $paths = [];
        FollowUpPage::query()->whereIn('person_id', $personIds)->chunkById(200, function ($pages) use (&$paths): void {
            foreach ($pages as $page) {
                $paths[] = $page->trainee_signature_path;
                $paths[] = $page->tutor_signature_path;
            }
        });
        FollowUpPage::query()->whereIn('person_id', $personIds)->toBase()->update([
            'entries' => null, 'observations' => null,
            'trainee_signature_path' => null, 'trainee_signer_name' => null, 'trainee_ip' => null, 'trainee_agent' => null,
            'tutor_signature_path' => null, 'tutor_signer_name' => null, 'tutor_ip' => null, 'tutor_agent' => null,
            'updated_at' => now(),
        ]);
        $paths = array_values(array_unique(array_filter($paths)));
        if ($paths !== []) {
            Storage::disk(TenantStorage::DISK)->delete($paths);
        }
    }

    /**
     * What the booklets keep of a person, for the RGPD export.
     *
     * @return list<array<string, mixed>>
     */
    public static function export(string $personId): array
    {
        return FollowUpPage::query()->where('person_id', $personId)->orderBy('part')->orderBy('month')->orderBy('created_at')->get()
            ->map(fn (FollowUpPage $p): array => [
                'partie' => match ($p->part) {
                    FollowUpPage::CENTRE => 'centre',
                    FollowUpPage::COMPANY => 'entreprise',
                    default => 'stage',
                },
                'mois' => $p->month?->format('Y-m'),
                'travaux_stagiaire' => $p->entries,
                'observations' => $p->observations,
                'signe_par_stagiaire_le' => $p->trainee_signed_at?->toIso8601String(),
                'nom_signature_stagiaire' => $p->trainee_signer_name,
                'signe_sur_papier_stagiaire' => $p->trainee_paper,
                'signe_par_tuteur_le' => $p->tutor_signed_at?->toIso8601String(),
                'nom_signature_tuteur' => $p->tutor_signer_name,
                'signe_sur_papier_tuteur' => $p->tutor_paper,
                'vise_le' => $p->visa_at?->toIso8601String(),
            ])->values()->all();
    }
}
