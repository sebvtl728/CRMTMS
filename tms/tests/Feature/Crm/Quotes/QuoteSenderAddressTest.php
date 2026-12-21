<?php

use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;

require_once __DIR__.'/../Support/quote-smtp.php';

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    fakeImportDisk();
    fakeQuoteGotenberg();
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
});

it('sends and reminds a quote from the address of its company, the other e-mails from the connector', function () {
    $from = [];
    $config = quoteSmtp(function (Email $m) use (&$from): void {
        $from[] = $m->getFrom()[0]->getAddress().'|'.$m->getFrom()[0]->getName();
    });
    $this->actingAs(chargeRelations());
    $quote = sendableQuote('Étude');
    $quote->company->update(['quote_from_address' => 'commercial@cap.test']);

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $p) => $p->where('send.from', 'commercial@cap.test'));
    $this->post("/crm/quotes/{$quote->id}/send", quoteMessage())->assertSessionHasNoErrors();
    $this->post("/crm/quotes/{$quote->id}/remind", quoteMessage())->assertSessionHasNoErrors();
    TenantMailer::for($quote->company)->raw('Facture', fn (Message $m) => $m->to('lea.durand@example.test')->subject('Facture'));

    expect($from)->toBe(['commercial@cap.test|CAP', 'commercial@cap.test|CAP', 'devis@cap.test|CAP'])
        ->and($config->refresh()->settings['from_address'])->toBe('devis@cap.test');
});

it('sends from the connector address when the company has none', function () {
    $from = [];
    quoteSmtp(function (Email $m) use (&$from): void {
        $from[] = $m->getFrom()[0]->getAddress();
    });
    $this->actingAs(chargeRelations());
    $quote = sendableQuote('Étude');

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $p) => $p->where('send.from', 'devis@cap.test'));
    $this->post("/crm/quotes/{$quote->id}/send", quoteMessage())->assertSessionHasNoErrors();
    expect($from)->toBe(['devis@cap.test']);
});

it('sends from the given mailbox through the instance mailer, whose own sender is left as it is', function () {
    config(['mail.default' => 'array']);
    Mail::purge('array');
    TenantMailer::for(null, 'commercial@cap.test')->raw('Devis', fn (Message $m) => $m->to('a@example.test'));
    TenantMailer::for()->raw('Autre', fn (Message $m) => $m->to('a@example.test'));

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($sent->map(fn ($m) => $m->getOriginalMessage()->getFrom()[0]->getAddress())->all())->toBe(['commercial@cap.test', config('mail.from.address')]);
});

it('validates the address on the company form and empties it', function () {
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();
    $payload = fn (?string $address) => [
        'name' => $company->name, 'legal_form' => 'sarl', 'capital_amount' => '10000', 'capital_variable' => false, 'siret' => $company->siret,
        'vat_regime' => 'subject', 'address_country' => 'FR', 'is_default' => true, 'quote_from_address' => $address,
    ];

    $this->put(route('admin.companies.update', $company), $payload('pas une adresse'))
        ->assertSessionHasErrors(['quote_from_address' => 'Indiquez une adresse e-mail valide.']);
    $this->put(route('admin.companies.update', $company), $payload('commercial@cap.test'))->assertSessionHasNoErrors();
    expect($company->refresh()->quote_from_address)->toBe('commercial@cap.test');
    $this->put(route('admin.companies.update', $company), $payload(''))->assertSessionHasNoErrors();
    expect($company->refresh()->quote_from_address)->toBeNull();
});
