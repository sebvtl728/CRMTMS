<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\Opening\BookletOpening;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\Opening\SendOpeningLink;
use App\Modules\Sessions\Booklets\Templates\BookletTemplate;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/** The template of the apprentice's training: rules (apprentice, tutor), one commitment per signer, an annex the apprentice approves. */
function opTemplate(Candidature $c): BookletTemplate
{
    $templates = app(BookletTemplates::class);
    $part = fn (string $type, string $title, string $body, array $signers) => ['type' => $type, 'title' => $title, 'body' => $body, 'signers' => $signers, 'enabled' => true];
    $data = ['kind' => 'alternance', 'name' => 'Commis', 'cover_title' => null, 'director_note' => null, 'team' => [], 'training_ids' => [$c->training_id], 'parts' => [
        $part('text', 'Règlement intérieur', 'Respecter les horaires.', ['trainee', 'tutor']),
        $part('commitment', "Engagement de l'apprenti", 'Je soussigné {apprenti} m\'engage.', ['trainee']),
        $part('commitment', 'Engagement du représentant légal', 'Je soutiens {apprenti}.', ['legal']),
        $part('commitment', "Engagement de l'entreprise", '{entreprise} forme {apprenti}.', ['employer']),
        ...TemplateParts::defaults(),
    ]];
    $template = $templates->save(null, $data, admin());
    $templates->addPdf($template, 'Charte informatique', UploadedFile::fake()->createWithContent('charte.pdf', "%PDF-1.4\ncharte\n%%EOF"));
    $parts = array_map(fn (array $p) => $p['type'] === 'pdf' ? [...$p, 'signers' => ['trainee']] : $p, $template->fresh()->parts);
    $templates->save($template->fresh(), [...$data, 'parts' => $parts], admin());

    return $template->fresh();
}

/** The company's signer of the contract: another person, or the tutor. */
function opEmployer(Candidature $c, ?string $personId = null): string
{
    $personId ??= adPerson('Patron', ['first_name' => 'Inès', 'birth_date' => null, 'email' => 'ines.patron@example.test'])->id;
    AlternanceContract::query()->where('candidature_id', $c->id)->sole()->update(['employer_signer_person_id' => $personId]);

    return $personId;
}

/** The apprentice minor (17), his legal representative with or without e-mail. */
function opMinor(Candidature $c, ?string $email = 'marc.durand@example.test'): void
{
    Person::query()->whereKey($c->person_id)->update(['birth_date' => '2009-06-01']);
    $c->forceFill(['legal_representative' => ['last_name' => 'Durand', 'first_name' => 'Marc', 'relationship' => 'Père', 'phone' => '06 99 88 77 66', 'email' => $email]])->save();
}

function opening(): BookletOpening
{
    return app(BookletOpening::class);
}

/** @return array<string, mixed> */
function opState(Candidature $c): array
{
    return opening()->state((string) $c->dossier_id, $c->person_id, admin()) ?? [];
}

/** @return array<string, array<string, mixed>> signer key => signer */
function opSigners(Candidature $c): array
{
    return collect(opState($c)['signers'])->keyBy('key')->all();
}

/** The token of the last link sent to $email (Queue faked). */
function opToken(string $email): string
{
    $token = '';
    Queue::pushed(SendOpeningLink::class)->each(function (SendOpeningLink $job) use ($email, &$token) {
        if (Commitment::query()->whereKey($job->commitmentId)->value('email') === $email) {
            $token = $job->token;
        }
    });

    return $token;
}

/** What the signer's page shows. */
function opPage(string $token): array
{
    return test()->get("/livret-ouverture/{$token}")->assertOk()->viewData('page')['props'];
}

/** Asks for a code and reads it in the last e-mail (Mail faked). */
function opCode(string $token): string
{
    test()->postJson("/livret-ouverture/{$token}/code")->assertOk();
    $code = '';
    Mail::sent(FollowUpMail::class)->each(function (FollowUpMail $mail) use (&$code) {
        if (preg_match('/\b(\d{6})\b/', $mail->text, $m) === 1) {
            $code = $m[1];
        }
    });

    return $code;
}

/** Reads, approves everything and signs by the link. */
function opSign(string $token, array $over = []): TestResponse
{
    $page = opPage($token);

    return test()->postJson("/livret-ouverture/{$token}/sign", ['approved' => array_column($page['documents'], 'id'), 'hash' => $page['hash'],
        'title' => 'Gérante', 'code' => opCode($token), 'drawing' => sigDrawing(), ...$over]);
}
