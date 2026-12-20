<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\Opening\OpeningReminders;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The automation of the apprenticeship booklet, now on the follow-up
 * booklet (spec 2026-11-30, § 8, unchanged for the organismes; réglage
 * « Livret d'apprentissage », off by default): each morning
 * (DailyAutomations « booklet »), the link of the past month's company page
 * to the apprentice of every alternance contract covering that month
 * (Paperwork::alternanceCovering), unless his part is signed (online or on
 * paper) or a link of his is open, once per page (AutomationSends
 * `booklet`, page, `trainee`: the claims of the former automation were
 * taken over under the same key); his part signed, the legal
 * representative's link of a minor (`booklet`, page, `legal`) when it has
 * not gone with the apprentice's online signature; then reminders at J+7 and J+14 of the
 * first link of a part still unsigned with a link open (`booklet_reminder`,
 * page, `<signer>:<n>`): a new link, the former one closed. A link that
 * leads nowhere any more (former tutor, contract gone) reminds nobody; a
 * sending that cannot leave (no e-mail) gives its claim back and is tried
 * again the next days. Never a dossier in the trash, nor an apprentice in
 * the trash or anonymised (no monthly link nor reminder of his pages), nor
 * a reminder to a signer in the trash. The reminders of the opening of the
 * booklet (Opening\OpeningReminders) run with them.
 */
final class CompanyAutomation
{
    public const REMINDER_DAYS = [1 => 7, 2 => 14];

    public function __construct(private readonly FollowUpLinks $links, private readonly Fiches $fiches, private readonly OpeningReminders $opening) {}

    /** The number of links sent. */
    public function run(CarbonImmutable $today): int
    {
        if (! AutomationSettings::booklet()) {
            return 0;
        }
        $today = $today->setTimezone('Europe/Paris')->startOfDay();

        return $this->monthly($today) + $this->reminders($today) + $this->opening->run($today);
    }

    private function monthly(CarbonImmutable $today): int
    {
        $month = $today->startOfMonth()->subMonth();
        $covering = Paperwork::alternanceCovering($month->toDateString(), $month->endOfMonth()->toDateString());
        if ($covering === []) {
            return 0;
        }
        $live = array_flip(Dossier::query()->whereKey(array_keys($covering))->pluck('id')->map(fn ($id) => (string) $id)->all());
        $personIds = array_values(array_unique($covering));
        $people = $this->fiches->personLabels($personIds);
        $anonymised = array_flip($this->fiches->anonymisedIds($personIds));
        $pages = FollowUpPage::query()->whereIn('dossier_id', array_keys($covering))->where('part', FollowUpPage::COMPANY)
            ->where('month', $month->toDateString())->get()->keyBy(fn (FollowUpPage $p) => BookletProfile::key($p->dossier_id, $p->person_id));

        $sent = 0;
        foreach ($covering as $dossierId => $personId) {
            if (! isset($live[$dossierId]) || ($people[$personId]['trashed'] ?? true) || isset($anonymised[$personId])) {
                continue;
            }
            $page = $pages->get(BookletProfile::key((string) $dossierId, $personId));
            if ($page !== null && CompanyPages::signedBy($page, FollowUpLink::TRAINEE)) {
                $sent += $this->legal($page);

                continue;
            }
            if ($page !== null && FollowUpLinks::openFor($page, FollowUpLink::TRAINEE) !== null) {
                continue;
            }
            try {
                $page ??= CompanyPages::page((string) $dossierId, $personId, $month->format('Y-m'));
            } catch (ValidationException) {
                continue; // the contract of the dossier no longer has this month for this apprentice
            }
            $sent += $this->send($page, FollowUpLink::TRAINEE, AutomationSends::BOOKLET, FollowUpLink::TRAINEE);
        }

        return $sent;
    }

    /**
     * The legal representative's link of a month the apprentice signed (on
     * paper too: his link went with no online signature), for a minor, when
     * he has neither signed nor an open link; once per page (`booklet`,
     * page, `legal`), tried again the next days without an address.
     */
    private function legal(FollowUpPage $page): int
    {
        if (CompanyPages::signedBy($page, FollowUpLink::LEGAL) || FollowUpLinks::openFor($page, FollowUpLink::LEGAL) !== null
            || ! CompanyPages::legalRequired($page)) {
            return 0;
        }

        return $this->send($page, FollowUpLink::LEGAL, AutomationSends::BOOKLET, FollowUpLink::LEGAL);
    }

    private function reminders(CarbonImmutable $today): int
    {
        $sent = 0;
        $open = FollowUpLink::query()->whereNull('closed_at')->where('expires_at', '>', now())
            ->whereIn('follow_up_page_id', FollowUpPage::query()->where('part', FollowUpPage::COMPANY)
                ->whereIn('dossier_id', Dossier::query()->select('id'))->select('id'))
            ->get();
        $pages = FollowUpPage::query()->whereKey($open->pluck('follow_up_page_id')->unique()->values()->all())->get()->keyBy('id');
        // As the monthly link: never through the pages of an apprentice in the trash or anonymised, nor to a signer in the trash.
        $personIds = array_values(array_unique([...$pages->pluck('person_id')->all(), ...$open->pluck('person_id')->filter()->all()]));
        $people = $this->fiches->personLabels($personIds);
        $anonymised = array_flip($this->fiches->anonymisedIds($personIds));
        $gone = fn (?string $id) => $id !== null && (($people[$id]['trashed'] ?? true) || isset($anonymised[$id]));
        foreach ($open as $link) {
            $page = $pages->get($link->follow_up_page_id);
            // A former tutor's link, a contract gone, an apprentice anonymised: nobody is reminded through it.
            if ($page === null || $gone($page->person_id) || $gone($link->person_id)
                || CompanyPages::signedBy($page, $link->signer) || ! FollowUpLinks::usable($link)) {
                continue;
            }
            // Counted from the first link of the part (as the former automation, whose claims are taken over).
            $first = FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', $link->signer)->min('created_at');
            $days = (int) CarbonImmutable::parse((string) $first)->setTimezone('Europe/Paris')->startOfDay()->diffInDays($today, false);
            // The reminders due and not sent yet: one e-mail, every due reminder claimed with it.
            $due = array_keys(array_filter(self::REMINDER_DAYS, fn (int $after) => $days >= $after));
            $claimed = array_values(array_filter($due, fn (int $n) => AutomationSends::claim(AutomationSends::BOOKLET_REMINDER, $page->id, $link->signer.':'.$n)));
            if ($claimed === []) {
                continue;
            }
            try {
                $this->links->send($page, $link->signer, null);
                $sent++;
            } catch (Throwable $e) {
                // No e-mail, signed meanwhile or an unexpected error: tried again the next days.
                foreach ($claimed as $n) {
                    AutomationSends::release(AutomationSends::BOOKLET_REMINDER, $page->id, $link->signer.':'.$n);
                }
                self::unexpected($e, $page);
            }
        }

        return $sent;
    }

    private function send(FollowUpPage $page, string $signer, string $kind, string $occurrence): int
    {
        if (! AutomationSends::claim($kind, $page->id, $occurrence)) {
            return 0;
        }
        try {
            $this->links->send($page, $signer, null);

            return 1;
        } catch (Throwable $e) {
            // No e-mail, signed on paper meanwhile or an unexpected error: tried again the next days.
            AutomationSends::release($kind, $page->id, $occurrence);
            self::unexpected($e, $page);

            return 0;
        }
    }

    /** An unexpected error is logged (without personal data); an expected refusal is not. */
    private static function unexpected(Throwable $e, FollowUpPage $page): void
    {
        if (! $e instanceof UserFacingHttpException) {
            Log::warning('Automatic booklet link skipped.', ['page' => $page->id, 'error' => $e::class]);
        }
    }
}
