<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;

/**
 * Whom a booklet is about: its kind (the apprentice of the contract of the
 * dossier, or a trainee), the training that gives its template, and what its
 * cover and the fields of its texts print. The header of a trainee has the
 * keys of the one Admissions gives for an apprentice
 * (FollowUpBooklets::companyPdfHeader), « apprentice » being the person the
 * booklet is about, « contract » the dates of his session and « employer »
 * the company of the dossier if any.
 *
 * @phpstan-type Header array{company: ?array<string, mixed>, apprentice: array<string, mixed>, legal: array<string, mixed>, contract: array<string, mixed>, employer: ?array<string, mixed>, tutor: ?array<string, mixed>, training: array<string, mixed>}&array<string, mixed>
 */
final class BookletSubject
{
    public function __construct(
        private readonly Fiches $fiches,
        private readonly Trainings $trainings,
        private readonly CompanyBranding $branding,
    ) {}

    public static function kind(string $dossierId, string $personId): BookletKind
    {
        return (Paperwork::alternance($dossierId)['apprentice_person_id'] ?? null) === $personId ? BookletKind::Alternance : BookletKind::Centre;
    }

    /** The training that gives the template. */
    public function trainingId(string $dossierId, string $personId, BookletKind $kind): ?string
    {
        $id = $kind === BookletKind::Alternance ? (Paperwork::alternance($dossierId)['training_id'] ?? null) : ($this->of($dossierId, $personId, $kind)['training_id'] ?? null);

        return is_string($id) ? $id : null;
    }

    /** Whether a booklet of this kind still goes on: the apprentice of the contract, or a live enrolment whose training has the booklet. */
    public static function active(string $dossierId, string $personId, BookletKind $kind): bool
    {
        return $kind === BookletKind::Alternance ? self::kind($dossierId, $personId) === $kind : BookletProfile::centreEnrolments($dossierId, $personId) !== [];
    }

    /**
     * The training and the header of a booklet of this kind; null when
     * there is nothing to tell (no contract, no enrolment).
     *
     * @return array{training_id: ?string, header: Header}|null
     */
    public function of(string $dossierId, string $personId, BookletKind $kind): ?array
    {
        if ($kind === BookletKind::Alternance) {
            $header = FollowUpBooklets::companyPdfHeader($dossierId, $personId);
            $trainingId = Paperwork::alternance($dossierId)['training_id'] ?? null;

            return $header === null ? null : ['training_id' => is_string($trainingId) ? $trainingId : null, 'header' => $header['data']];
        }

        return $this->trainees([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? null;
    }

    /**
     * The trainees out of alternance, in a fixed number of queries. The
     * session is the first started of those whose training has the booklet;
     * without any (box unticked, enrolment cancelled), of all his sessions.
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, array{training_id: ?string, header: Header}> by 'dossier|person'
     */
    public function trainees(array $pairs): array
    {
        $enrolments = BookletProfile::centreEnrolmentsMany($pairs);
        $others = array_values(array_filter($pairs, fn (array $p) => ! isset($enrolments[BookletProfile::key($p['dossier_id'], $p['person_id'])])));
        if ($others !== []) {
            foreach (Enrolment::query()->whereIn('dossier_id', array_column($others, 'dossier_id'))->whereIn('person_id', array_column($others, 'person_id'))->get() as $e) {
                $key = BookletProfile::key($e->dossier_id, $e->person_id);
                if (in_array(['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id], $others, true)) {
                    $enrolments[$key][] = $e;
                }
            }
        }
        if ($enrolments === []) {
            return [];
        }
        $sessions = TrainingSession::withTrashed()->whereKey(array_values(array_unique(array_map(fn (Enrolment $e) => $e->training_session_id, array_merge(...array_values($enrolments))))))->get()->keyBy('id');
        $trainings = $this->trainings->findMany($sessions->pluck('training_id')->filter()->unique()->values()->all());
        $dossierIds = array_values(array_unique(array_column($pairs, 'dossier_id')));
        $personIds = array_values(array_unique(array_column($pairs, 'person_id')));
        $accounts = Dossier::withTrashed()->whereKey($dossierIds)->pluck('account_organisation_id', 'id');
        $companies = $this->fiches->organisationLabels($accounts->filter()->unique()->values()->all());
        $names = $this->fiches->personLabels($personIds);
        $births = $this->fiches->birthDates($personIds);
        $emails = $this->fiches->personEmails($personIds);
        $legal = Paperwork::legalRepresentatives($dossierIds);
        $organisation = $this->organisation();

        $out = [];
        foreach ($enrolments as $key => $own) {
            [$dossierId, $personId] = [$own[0]->dossier_id, $own[0]->person_id];
            $session = collect($own)->map(fn (Enrolment $e) => $sessions->get($e->training_session_id))->filter()
                ->sortBy(fn (TrainingSession $s) => $s->starts_on->toDateString().$s->id)->first();
            if ($session === null) {
                continue;
            }
            $person = $names[$personId] ?? null;
            $account = $accounts[$dossierId] ?? null;
            $representative = $legal[$dossierId][$personId] ?? null;
            $name = trim(($person['first_name'] ?? '').' '.mb_strtoupper((string) ($person['last_name'] ?? '')));
            $out[$key] = ['training_id' => $session->training_id, 'header' => [
                'company' => $organisation,
                'apprentice' => [
                    'name' => $name === '' ? 'Stagiaire' : $name,
                    'first_name' => $person['first_name'] ?? null, 'last_name' => $person['last_name'] ?? null,
                    'birth_date' => isset($births[$personId]) ? CarbonImmutable::parse($births[$personId])->format('d/m/Y') : null,
                    'email' => $emails[$personId] ?? null,
                ],
                'legal' => array_filter(['first_name' => $representative['legal_first_name'] ?? null, 'last_name' => $representative['legal_last_name'] ?? null, 'email' => $representative['legal_email'] ?? null]),
                'contract' => ['type' => null, 'starts_on' => $session->starts_on->format('d/m/Y'), 'ends_on' => $session->ends_on->format('d/m/Y')],
                'employer' => $account === null || ! isset($companies[$account]) ? null : ['label' => $companies[$account]['label']],
                'tutor' => null,
                'training' => ['title' => $trainings[$session->training_id]->title ?? 'Formation à préciser', 'rncp_code' => $trainings[$session->training_id]->rncp_code ?? null],
            ]];
        }

        return $out;
    }

    /** @return array{name: string, logo: ?string, address: string, phone: ?string, email: ?string, siret: ?string, nda: ?string}|null */
    public function organisation(): ?array
    {
        $company = Brand::company();

        return $company === null ? null : [
            'name' => $company->name,
            'logo' => $this->branding->logoDataUri($company),
            'address' => trim(implode(' ', array_filter([$company->address_line1, $company->address_line2, $company->address_postal_code, $company->address_city]))),
            'phone' => $company->phone, 'email' => $company->email, 'siret' => $company->siret, 'nda' => $company->nda_number,
        ];
    }

    /**
     * The values of the fields of the texts (BookletKind::fields).
     *
     * @param  array<string, mixed>  $header
     * @return array<string, ?string>
     */
    public static function fields(array $header, BookletKind $kind): array
    {
        $name = $header['apprentice']['name'] ?? null;

        return [
            ...($kind === BookletKind::Alternance ? ['apprenti' => $name, 'tuteur' => $header['tutor']['label'] ?? null] : ['stagiaire' => $name]),
            'entreprise' => $header['employer']['label'] ?? null,
            'representant_legal' => trim(($header['legal']['first_name'] ?? '').' '.($header['legal']['last_name'] ?? '')),
            'formation' => $header['training']['title'] ?? null,
            'debut' => $header['contract']['starts_on'] ?? null,
            'fin' => $header['contract']['ends_on'] ?? null,
            'organisme' => $header['company']['name'] ?? null,
        ];
    }
}
