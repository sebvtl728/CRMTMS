<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Documents\DocumentBatch;
use App\Modules\Documents\DocumentIssuer;
use App\Modules\Documents\Texts\DocumentType;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Public\Prescriptions;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/documents.php';

beforeEach(function () {
    fakeImportDisk();
    plSetUp();
    docGotenberg();
    $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00', 'Europe/Paris'));
});

it('is a per-trainee document with the partner logos, neither signed nor after the training', function () {
    $type = DocumentType::EntryCertificate;
    expect($type->value)->toBe('entry_certificate')
        ->and($type->label())->toBe('Attestation d\'entrée en formation')
        ->and($type->perEnrolment())->toBeTrue()
        ->and($type->afterTraining())->toBeFalse()
        ->and($type->signable())->toBeFalse()
        ->and($type->showsPartnerLogos())->toBeTrue();
});

it('issues the entry attestation once the trainee entered, with his prescription', function () {
    $dossier = l2Dossier();
    $session = l2Session(null, ['starts_on' => '2026-11-16', 'ends_on' => '2026-12-18', 'planned_hours' => '35']);
    $lea = l2Enrol($dossier, $session, makePerson('Durand', ['first_name' => 'Léa']));
    $late = l2Enrol($dossier, $session, makePerson('Petit', ['first_name' => 'Tom']));
    app(Enrolments::class)->update($late, ['entered_on' => '2026-11-23']);
    Prescriptions::register(fn (array $dossierIds): array => [$dossier->id => [
        'person_id' => $lea->person_id, 'prescriber_id' => 'x', 'prescriber_label' => 'France Travail Nantes', 'number' => 'PRE-42', 'prescribed_on' => '2026-11-02',
    ]]);
    $issuer = app(DocumentIssuer::class);

    $doc = $issuer->issueForEnrolment(admin(), DocumentType::EntryCertificate, $lea->id);
    expect($doc->type)->toBe('entry_certificate');
    expect(docSentHtml())->toContain('Attestation d&#039;entrée en formation', 'Léa Durand', 'est entré(e) en formation', 'le 16/11/2026',
        'Orienté(e) par France Travail Nantes, prescription n° PRE-42 du 02/11/2026.');

    expect(fn () => $issuer->issueForEnrolment(admin(), DocumentType::EntryCertificate, $lea->id))
        ->toThrow(UserFacingHttpException::class, 'Une attestation d\'entrée est déjà émise pour ce stagiaire : annulez-la avant d\'en émettre une nouvelle.');

    // Not entered yet.
    expect(fn () => $issuer->issueForEnrolment(admin(), DocumentType::EntryCertificate, $late->id))
        ->toThrow(UserFacingHttpException::class, 'L\'attestation d\'entrée s\'émet une fois le stagiaire entré.');
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Europe/Paris'));
    $issuer->issueForEnrolment(admin(), DocumentType::EntryCertificate, $late->id);
    // Not oriented: no prescription block.
    expect(docSentHtml())->toContain('le 23/11/2026')->not->toContain('Orienté(e) par');
});

it('prints the exit situation on the completion attestation', function () {
    $x = docFinishedSession();
    app(Enrolments::class)->recordSituations($x['lea'], ['exit_situation_id' => crmItem(ReferenceList::ExitSituation, 'Emploi')->id]);

    app(DocumentIssuer::class)->issueForEnrolment(admin(), DocumentType::CompletionCertificate, $x['lea']->id);

    expect(docSentHtml())->toContain('Situation à la sortie', 'Emploi');
});

it('issues the entry attestations of a session to the trainees already entered only', function () {
    $dossier = l2Dossier();
    $session = l2Session(null, ['starts_on' => '2026-11-16', 'ends_on' => '2026-12-18', 'planned_hours' => '35']);
    l2Enrol($dossier, $session, makePerson('Durand', ['first_name' => 'Léa']));
    $late = l2Enrol($dossier, $session, makePerson('Petit', ['first_name' => 'Tom']));
    app(Enrolments::class)->update($late, ['entered_on' => '2026-11-23']);

    expect(app(DocumentBatch::class)->issue(admin(), DocumentType::EntryCertificate, $session->id))->toBe(1);
});

it('prints only the parts of the prescription that are known', function () {
    $dossier = l2Dossier();
    $session = l2Session(null, ['starts_on' => '2026-11-16', 'ends_on' => '2026-12-18', 'planned_hours' => '35']);
    $lea = l2Enrol($dossier, $session, makePerson('Durand', ['first_name' => 'Léa']));
    Prescriptions::register(fn (array $dossierIds): array => [$dossier->id => [
        'person_id' => $lea->person_id, 'prescriber_id' => 'x', 'prescriber_label' => 'Mission locale', 'number' => null, 'prescribed_on' => null,
    ]]);

    app(DocumentIssuer::class)->issueForEnrolment(admin(), DocumentType::EntryCertificate, $lea->id);

    expect(docSentHtml())->toContain('Orienté(e) par Mission locale.')->not->toContain('n° ');
});
