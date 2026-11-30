<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;

/**
 * The « Entreprise » sub-tab of a trainee's follow-up booklet (Sessions,
 * FollowUpBooklets::registerCompanyPart): the company months of his
 * apprenticeship booklet — what the apprentice and the tutor typed, their
 * signatures and links, the visa — with what the send buttons need, and
 * the booklet PDF. The centre pages are not here: the follow-up booklet
 * shows them itself. Null when the viewer does not follow the
 * apprenticeship booklet (BookletAccess, unchanged). Actions go to the
 * routes of the apprenticeship booklet, which redirect back.
 */
final class CompanyPart
{
    /**
     * @return array{candidature: array{id: string, apprentice: string, apprentice_email: ?string, tutor: ?string, tutor_email: ?string, employer: ?string}, months: list<array<string, mixed>>, pdf_url: string}|null
     */
    public static function for(string $dossierId, string $personId, User $viewer, bool $withMonths): ?array
    {
        $c = BookletAccess::candidatures(Candidature::query(), $viewer)
            ->where('dossier_id', $dossierId)->where('person_id', $personId)->orderByDesc('created_at')->first();
        if ($c === null) {
            return null;
        }
        $contract = AlternanceContract::query()->where('candidature_id', $c->id)->first();
        if ($contract === null) {
            return null;
        }
        $fiches = app(Fiches::class);
        $person = $fiches->contactCard('person', $c->person_id);
        $tutor = $contract->tutor_person_id === null ? null : $fiches->contactCard('person', $contract->tutor_person_id);
        $employer = $fiches->contactCard('organisation', $contract->employer_organisation_id);

        return [
            'candidature' => [
                'id' => (string) $c->id,
                'apprentice' => $person['label'] ?? 'Apprenti',
                'apprentice_email' => $person['email'] ?? null,
                'tutor' => $tutor['label'] ?? null,
                'tutor_email' => $tutor['email'] ?? null,
                'employer' => $employer['label'] ?? null,
            ],
            'months' => $withMonths ? array_map(fn (array $m) => [
                ...$m,
                'places' => [BookletMonth::COMPANY],
                'pages' => [BookletMonth::COMPANY => self::withoutDrawings($m['pages'][BookletMonth::COMPANY])],
            ], BookletMonths::months($c)) : [],
            'pdf_url' => route('admissions.booklet.pdf', $c->id, false),
        ];
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private static function withoutDrawings(array $page): array
    {
        foreach (['apprentice', 'tutor'] as $signer) {
            if (is_array($page[$signer] ?? null)) {
                unset($page[$signer]['drawing']);
            }
        }

        return $page;
    }
}
