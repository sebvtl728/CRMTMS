<?php

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Smtp\SmtpTransportFactory;
use App\Modules\Core\Guide\SendUserGuide;
use App\Modules\Core\Guide\UserGuideMail;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantUrl;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

beforeEach(fn () => tenant());

it('mails the link with the template', function () {
    Mail::fake();
    $user = User::factory()->create(['name' => 'Claire Martin', 'email' => 'claire@example.test']);

    (new SendUserGuide($user->id))->handle(app(MailTemplates::class), app(TenantContext::class));

    $mail = Mail::sent(UserGuideMail::class)->sole();
    expect($mail->hasTo('claire@example.test'))->toBeTrue();
    $mail->assertHasSubject('Votre documentation Octopus-ERP');
    $mail->assertSeeInText(TenantUrl::route('guide.show'));
    $mail->assertSeeInText('Bonjour Claire Martin,');
    $mail->assertSeeInText('(-)');
    expect($mail->textView)->toBe('mail.plain-text')->and($mail->view)->toBeNull();
});

it('links to the organisme address in multi mode, never the worker host', function () {
    config(['tms.mode' => 'multi', 'app.url' => 'http://worker.internal']);
    Mail::fake();
    $tenant = tenantOnHost('cap.example.test');

    app(TenantContext::class)->run($tenant, function () {
        $user = User::factory()->create(['email' => 'claire@example.test']);
        (new SendUserGuide($user->id))->handle(app(MailTemplates::class), app(TenantContext::class));
    });

    $mail = Mail::sent(UserGuideMail::class)->sole();
    $mail->assertSeeInText('https://cap.example.test'.route('guide.show', [], false));
    $mail->assertDontSeeInText('worker.internal');
});

it('sends nothing to a user deactivated after queuing', function () {
    Mail::fake();
    $user = User::factory()->create();
    $job = new SendUserGuide($user->id);
    $user->deactivate();

    $job->handle(app(MailTemplates::class), app(TenantContext::class));

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('sends nothing to a user who no longer exists', function () {
    Mail::fake();

    (new SendUserGuide('0195f000-0000-7000-8000-000000000000'))->handle(app(MailTemplates::class), app(TenantContext::class));

    Mail::assertNothingSent();
});

it('keeps the server text out of failures', function () {
    $transport = new class implements TransportInterface
    {
        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            throw new TransportException('550 5.1.1 <claire@example.test>: Recipient address rejected for user cap-user', 550);
        }

        public function __toString(): string
        {
            return 'guide://';
        }
    };
    ConnectorConfig::create([
        'connector_key' => 'smtp',
        'enabled' => true,
        'settings' => ['host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'contact@cap.test', 'from_name' => 'CAP'],
        'secrets' => ['username' => 'cap-user', 'password' => 's3cret'],
    ]);
    app()->instance(SmtpTransportFactory::class, new class($transport) extends SmtpTransportFactory
    {
        public function __construct(private readonly TransportInterface $fake) {}

        public function make(array $settings, array $secrets): TransportInterface
        {
            return $this->fake;
        }
    });
    $user = User::factory()->create(['email' => 'claire@example.test']);

    try {
        (new SendUserGuide($user->id))->handle(app(MailTemplates::class), app(TenantContext::class));
        $thrown = null;
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->not->toBeNull()
        ->and($thrown->getMessage())->toBe('Le serveur d\'envoi a refusé le message (code 550).')
        ->and($thrown->getMessage())->not->toContain('Recipient address rejected')->not->toContain('cap-user')->not->toContain('s3cret');
});
