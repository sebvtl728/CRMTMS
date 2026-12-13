<?php

use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Core\Signatures\SignatureRequest;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Quotes\QuoteStatus;
use App\Modules\Documents\Document;
use App\Modules\Documents\DocumentStatus;
use App\Modules\Documents\DossierDocumentsBlock;
use App\Modules\Sessions\Public\DossierHooks;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/documents.php';

beforeEach(function () {
    fakeImportDisk();
    plSetUp();
    docGotenberg();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00', 'Europe/Paris'));
});

it('issues the convention and asks its signature when a dossier is created from a signed quote', function () {
    AutomationSettings::save(['convention_on_quote' => true]);
    $dossier = docCompanyDossier();

    DossierHooks::createdFromQuote($dossier->id, admin());

    $convention = Document::query()->where('dossier_id', $dossier->id)->sole();
    expect($convention->type)->toBe('convention')
        ->and($convention->status)->toBe(DocumentStatus::SignaturePending)
        ->and(SignatureRequest::query()->sole()->signer_email)->toBe('claire.martin@hotel-parc.test');
});

it('does nothing while the automatism is off (the default)', function () {
    DossierHooks::createdFromQuote(docCompanyDossier()->id, admin());

    expect(Document::query()->count())->toBe(0)
        ->and(AutomationSettings::all()['convention_on_quote'])->toBeFalse();
});

it('never issues a second convention', function () {
    AutomationSettings::save(['convention_on_quote' => true]);
    $dossier = docCompanyDossier();

    DossierHooks::createdFromQuote($dossier->id, admin());
    DossierHooks::createdFromQuote($dossier->id, admin());

    expect(Document::query()->where('type', 'convention')->count())->toBe(1);
});

it('issues the convention without signature request when the contact has no e-mail', function () {
    AutomationSettings::save(['convention_on_quote' => true]);
    $dossier = l2Dossier();
    l2Enrol($dossier, l2Session(null, ['planned_hours' => '21']), makePerson('Durand', ['first_name' => 'Léa']));

    DossierHooks::createdFromQuote($dossier->id, admin());

    expect(Document::query()->where('type', 'convention')->sole()->status)->toBe(DocumentStatus::Issued)
        ->and(SignatureRequest::query()->count())->toBe(0);
});

it('leaves the dossier of a particulier alone (a contract, issued by hand)', function () {
    AutomationSettings::save(['convention_on_quote' => true]);
    $dossier = l2Dossier(makePerson('Roux', ['first_name' => 'Ana', 'is_individual' => true, 'email' => 'ana@example.test']));

    DossierHooks::createdFromQuote($dossier->id, admin());

    expect(Document::query()->count())->toBe(0);
});

it('asks the signature of the address the quote was signed by when the dossier has no contact', function () {
    AutomationSettings::save(['convention_on_quote' => true]);
    $organisation = Organisation::query()->create(['name' => 'Hôtel des Pins']);
    $quote = makeQuote(makeOpportunity($organisation));
    $quote->forceFill(['status' => QuoteStatus::Accepted, 'accepted_on' => '2026-11-18', 'email_message' => ['to' => 'achats@hotel-pins.test']])->save();
    $dossier = l2Dossier($organisation, null, ['quote_id' => $quote->id]);
    DB::table('dossiers')->where('id', $dossier->id)->update(['quote_id' => $quote->id]);
    l2Enrol($dossier, l2Session(null, ['planned_hours' => '21']), makePerson('Durand', ['first_name' => 'Léa']));

    DossierHooks::createdFromQuote($dossier->id, admin());

    $convention = Document::query()->where('type', 'convention')->sole();
    expect($convention->status)->toBe(DocumentStatus::SignaturePending)
        ->and(SignatureRequest::query()->sole()->signer_email)->toBe('achats@hotel-pins.test');

    // Signed online: the signer's address wins over the one it was sent to.
    SignatureRequest::query()->create([
        'subject_type' => 'quote', 'subject_id' => $quote->id, 'title' => 'Devis', 'pdf_path' => 'x.pdf', 'pdf_sha256' => str_repeat('a', 64),
        'signer_name' => 'Marc', 'signer_email' => 'direction@hotel-pins.test', 'token_hash' => str_repeat('b', 64),
        'expires_at' => now()->addDays(30), 'status' => 'signed',
    ]);
    expect(Paperwork::dossier($dossier->id)['quote_email'])->toBe('direction@hotel-pins.test');
});

it('tells on the dossier that the convention was not sent for want of an address', function () {
    AutomationSettings::save(['convention_on_quote' => true]);
    $dossier = l2Dossier();
    l2Enrol($dossier, l2Session(null, ['planned_hours' => '21']), makePerson('Durand', ['first_name' => 'Léa']));
    DossierHooks::createdFromQuote($dossier->id, admin());

    $block = DossierDocumentsBlock::for($dossier->id, admin());
    expect($block['props']['unsent'])->toContain('aucune adresse e-mail');

    // A contact chosen afterwards: « Faire signer » proposes its address, nothing left to flag.
    $contact = makePerson('Martin', ['first_name' => 'Claire', 'email' => 'claire@hotel.test']);
    DB::table('dossiers')->where('id', $dossier->id)->update(['contact_person_id' => $contact->id]);
    $block = DossierDocumentsBlock::for($dossier->id, admin());
    expect($block['props']['unsent'])->toBeNull()
        ->and($block['props']['documents'][0]['defaults']['to'])->toBe('claire@hotel.test');
});
