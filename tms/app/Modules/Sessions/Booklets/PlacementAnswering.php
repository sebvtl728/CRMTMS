<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What the trainee and the tutor do by their placement link: read their
 * page, save what they type (merged, as they type), receive a code by
 * e-mail (HMAC, 10 minutes, 5 tries, one a minute) and sign with a drawing.
 * The trainee writes his activities; the tutor reads them, writes his
 * appreciation and marks the placement side of the grid for this period
 * only. Neither sees the centre pages nor another placement. The trainee's
 * signature sends the tutor his link after the commit; when it cannot go
 * (no tutor, no e-mail) the signature stays and the trainer sees it on the
 * booklet.
 */
final class PlacementAnswering
{
    public const CODE_MINUTES = 10;

    public const CODE_TRIES = 5;

    public const WAIT = 'Patientez une minute avant de demander un nouveau code.';

    public const NO_CODE = 'Demandez d\'abord votre code.';

    public const EXPIRED = 'Ce code a expiré : demandez-en un nouveau.';

    public const TOO_MANY = 'Trop d\'essais : demandez un nouveau code.';

    public const WRONG = 'Code incorrect.';

    public const MAIL_FAILED = 'Le code n\'a pas pu être envoyé : réessayez dans un instant.';

    public function __construct(
        private readonly Fiches $fiches,
        private readonly Trainings $trainings,
        private readonly FollowUpGrid $grid,
        private readonly FollowUpLinks $links,
        private readonly MailTemplates $templates,
    ) {}

    /**
     * The props of the public page.
     *
     * @return array<string, mixed>
     */
    public function view(FollowUpLink $link): array
    {
        $page = FollowUpPage::query()->findOrFail($link->follow_up_page_id);
        $placement = PlacementPages::placementOf($page) ?? abort(404);
        $isTutor = $link->signer === FollowUpLink::TUTOR;
        $trainee = $this->fiches->contactCard('person', $page->person_id);
        $initial = mb_substr((string) ($trainee['last_name'] ?? ''), 0, 1);
        $traineeShort = trim(($trainee['first_name'] ?? '').' '.($initial === '' ? '' : mb_strtoupper($initial).'.'));
        $organisationId = $placement['host']?->organisation_id;
        $host = $organisationId === null ? null : ($this->fiches->contactCard('organisation', $organisationId)['label'] ?? null);
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Europe/Paris')->format('d/m/Y');
        $where = ($host === null ? '' : ' chez '.$host).' du '.$day($placement['from']).' au '.$day($placement['to']);
        $session = TrainingSession::withTrashed()->find($placement['period']->training_session_id);

        return [
            'state' => 'open',
            'signer' => $link->signer,
            'heading' => $isTutor ? 'Stage de '.$traineeShort.$where : 'Votre stage'.$where,
            'placement' => $placement['period']->label,
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
            'trainee' => $isTutor ? $traineeShort : (string) ($trainee['label'] ?? ''),
            'training' => $session?->training_id === null ? null : $this->trainings->find($session->training_id)?->title,
            'expires_on' => $link->expires_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'missions' => self::text($page->entries, 'missions'),
            'appreciation' => $isTutor ? self::text($page->observations, 'appreciation') : null,
            'grid' => $isTutor ? $this->periodGrid($page) : null,
        ];
    }

    /**
     * Saves what was typed (only the keys of the signer): the trainee's
     * activities; the tutor's appreciation and placement marks.
     *
     * @param  array<string, mixed>  $data  missions | appreciation, marks: list<{key, level}>
     *
     * @throws ValidationException
     */
    public function save(FollowUpLink $link, array $data): void
    {
        DB::transaction(function () use ($link, $data): void {
            [, $page] = $this->lockOpen($link);
            if ($link->signer === FollowUpLink::TRAINEE) {
                if (array_key_exists('missions', $data)) {
                    $page->forceFill(['entries' => [...($page->entries ?? []), 'missions' => PlacementPages::cleanText($data['missions'], 'missions')]])->save();
                }

                return;
            }
            if (array_key_exists('appreciation', $data)) {
                $page->forceFill(['observations' => [...($page->observations ?? []), 'appreciation' => PlacementPages::cleanText($data['appreciation'], 'appreciation')]])->save();
            }
            // The last mark of each skill; unknown skills ignored, the grid read once (setPlacementMarks).
            $levels = [];
            foreach (is_array($data['marks'] ?? null) ? $data['marks'] : [] as $mark) {
                if (! is_array($mark) || ! is_string($mark['key'] ?? null)) {
                    throw ValidationException::withMessages(['marks' => 'Évaluation invalide.']);
                }
                $levels[$mark['key']] = is_string($mark['level'] ?? null) && $mark['level'] !== '' ? $mark['level'] : null;
            }
            if ($levels !== []) {
                $this->grid->setPlacementMarks($page->dossier_id, $page->person_id, (string) $page->placement_period_id, $levels);
            }
        });
    }

    public function sendCode(FollowUpLink $link): void
    {
        $code = DB::transaction(function () use ($link): string {
            [$locked] = $this->lockOpen($link);
            if ($locked->code_sent_at !== null && $locked->code_sent_at->addMinute()->isFuture()) {
                throw new UserFacingHttpException(429, self::WAIT);
            }
            $code = sprintf('%06d', random_int(0, 999999));
            $locked->forceFill([
                'code_hash' => self::codeHash($locked, $code),
                'code_expires_at' => CarbonImmutable::now()->addMinutes(self::CODE_MINUTES),
                'code_tries' => 0,
                'code_sent_at' => CarbonImmutable::now(),
            ])->save();

            return $code;
        });
        $text = $this->templates->render(FollowUpMail::PLACEMENT_CODE, [
            'code' => $code,
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ]);
        try {
            TenantMailer::for(null)->to((string) $link->email)->send(new FollowUpMail($text['subject'], $text['body']));
        } catch (Throwable $e) {
            Log::warning('Placement booklet code e-mail failed.', ['error' => $e::class]);

            throw new UserFacingHttpException(503, self::MAIL_FAILED);
        }
    }

    /**
     * Checks the drawing (a refused drawing costs no try), then the code,
     * then signs the signer's part and closes the link; the trainee's
     * signature sends the tutor his link after the commit.
     *
     * @throws ValidationException
     */
    public function sign(FollowUpLink $link, string $code, string $drawing, string $ip, string $agent): void
    {
        $png = SignatureDrawing::decode($drawing);
        $signed = DB::transaction(function () use ($link, $code, $png, $ip, $agent): ?FollowUpPage {
            [$locked, $page] = $this->lockOpen($link);
            if ($locked->code_hash === null) {
                throw ValidationException::withMessages(['code' => self::NO_CODE]);
            }
            if ($locked->code_tries >= self::CODE_TRIES) {
                throw ValidationException::withMessages(['code' => self::TOO_MANY]);
            }
            if ($locked->code_expires_at === null || ! $locked->code_expires_at->isFuture()) {
                throw ValidationException::withMessages(['code' => self::EXPIRED]);
            }
            if (! hash_equals((string) $locked->code_hash, self::codeHash($locked, trim($code)))) {
                // The try is counted (committed), then refused below.
                $locked->forceFill(['code_tries' => $locked->code_tries + 1])->save();

                return null;
            }

            $signer = $locked->signer;
            $path = TenantStorage::path('booklet_signatures', $locked->id.'.png');
            Storage::disk(TenantStorage::DISK)->put($path, $png);
            $page->forceFill([
                $signer.'_signed_at' => CarbonImmutable::now(),
                $signer.'_signature_path' => $path,
                $signer.'_signer_name' => $locked->signer_name,
                $signer.'_ip' => mb_substr($ip, 0, 45),
                $signer.'_agent' => mb_substr($agent, 0, 500),
                $signer.'_link_id' => $locked->id,
            ])->save();
            $locked->forceFill(['closed_at' => CarbonImmutable::now(), 'code_hash' => null])->save();

            return $page;
        });
        if ($signed === null) {
            throw ValidationException::withMessages(['code' => self::WRONG]);
        }
        if ($link->signer === FollowUpLink::TRAINEE) {
            $this->chainTutor($signed);
        }
    }

    /** After the trainee: the tutor's link, unless he has one open, signed already, or has no tutor / e-mail. */
    private function chainTutor(FollowUpPage $page): void
    {
        if (FollowUpLinks::openFor($page, FollowUpLink::TUTOR) !== null) {
            return;
        }
        try {
            $this->links->send($page, FollowUpLink::TUTOR, null);
        } catch (UserFacingHttpException) {
            // No tutor, no e-mail or signed on paper already: the trainer sees it on the booklet.
        }
    }

    /**
     * The link and its page locked, the link still open and its signer's
     * part unsigned; 409 otherwise (signed meanwhile, closed, expired).
     *
     * @return array{0: FollowUpLink, 1: FollowUpPage}
     */
    private function lockOpen(FollowUpLink $link): array
    {
        $page = FollowUpPage::query()->whereKey($link->follow_up_page_id)->lockForUpdate()->firstOrFail();
        $locked = FollowUpLink::query()->lockForUpdate()->findOrFail($link->id);
        if (! $locked->isOpen() || PlacementPages::signedBy($page, $locked->signer)) {
            throw new UserFacingHttpException(409, PlacementPages::SIGNED);
        }

        return [$locked, $page];
    }

    /**
     * The grid with the placement level of this period only.
     *
     * @return list<array{title: string, competences: list<array{title: string, skills: list<array{key: string, title: string, level: ?string}>}>}>
     */
    private function periodGrid(FollowUpPage $page): array
    {
        $period = (string) $page->placement_period_id;

        return array_map(fn (array $at) => [
            'title' => $at['title'],
            'competences' => array_map(fn (array $cp) => [
                'title' => $cp['title'],
                'skills' => array_map(fn (array $s) => ['key' => (string) $s['key'], 'title' => (string) $s['title'], 'level' => $s['placement'][$period] ?? null], $cp['skills']),
            ], $at['competences']),
        ], $this->grid->tree($page->dossier_id, $page->person_id, [], [$period])['types']);
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    private static function text(?array $values, string $key): ?string
    {
        return is_string($values[$key] ?? null) ? $values[$key] : null;
    }

    private static function codeHash(FollowUpLink $link, string $code): string
    {
        return hash_hmac('sha256', $link->id.'|'.$code, (string) config('app.key'));
    }
}
