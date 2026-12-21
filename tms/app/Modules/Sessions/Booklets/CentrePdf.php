<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Opening\BookletOpening;
use App\Modules\Sessions\Booklets\Opening\OpeningArchive;
use App\Modules\Sessions\Booklets\Opening\OpeningParties;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Planning\IndividualPlanning;
use App\Modules\Sessions\Public\Admission;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The follow-up booklet of a trainee as a PDF, laid out by his template
 * (cover, team, texts with their signatures, annexes, order of the parts):
 * every month (hours at the centre, what the trainee typed, the trainer's
 * observations, signatures, visa) then the centre column of the competence
 * grid. Rendered on demand by Gotenberg, never stored.
 */
final class CentrePdf
{
    public function __construct(
        private readonly PrintedParts $parts,
        private readonly Fiches $fiches,
        private readonly FollowUpGrid $grid,
        private readonly BookletSubject $subject,
        private readonly BookletTemplates $templates,
    ) {}

    public static function fileName(string $trainee): string
    {
        return 'livret-de-suivi-centre-'.Str::slug($trainee).'.pdf';
    }

    public function trainee(string $personId): string
    {
        return $this->fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire';
    }

    public function pdf(string $dossierId, string $personId): string
    {
        return $this->assemble($this->data($dossierId, $personId), $this->content($dossierId, $personId));
    }

    /**
     * The template of the booklet of a trainee; null for an apprentice: the
     * centre part alone, his template being that of the company booklet.
     *
     * @return array<string, mixed>|null
     */
    private function content(string $dossierId, string $personId): ?array
    {
        $booklet = BookletOpening::bookletOf($dossierId, $personId);
        if ($booklet?->kind === BookletKind::Centre && OpeningParties::kind($dossierId, $personId, $booklet) === BookletKind::Centre) {
            // Once opened, the booklet keeps its own texts: as signed for the parts signed.
            return [...$booklet->content, 'signed' => OpeningArchive::byPart($booklet)];
        }
        if (BookletSubject::kind($dossierId, $personId) !== BookletKind::Centre) {
            return null;
        }

        return BookletTemplates::content($this->templates->forTraining($this->subject->of($dossierId, $personId, BookletKind::Centre)['training_id'] ?? null, BookletKind::Centre));
    }

    /**
     * The cover, then the parts of the template in their order (PrintedParts).
     *
     * @param  array<string, mixed>  $data  data()
     * @param  array<string, mixed>|null  $content  null: no cover, the months then the grid
     */
    public function assemble(array $data, ?array $content): string
    {
        // Nobody typed: the trainers alone, but in the default template, which adds the cover only.
        $empty = [...($data['grid']['types'] === [] ? ['grid'] : []), ...(($content['team'] ?? []) === [] && (($data['teachers'] ?? []) === [] || ($content['is_default'] ?? false)) ? ['team'] : [])];
        $parts = $content === null ? array_filter([
            ['type' => 'months', 'title' => 'Partie centre de formation'], ['type' => 'grid', 'title' => 'Grille de compétences - centre'],
        ], fn (array $p) => ! in_array($p['type'], $empty, true))
            : PrintedParts::of($content, BookletSubject::fields($data['header'] ?? [], BookletKind::Centre), $empty);

        return $this->parts->pdf($parts, fn (array $run, bool $first) => view('documents.follow-up-booklet-centre', [
            ...$data,
            // The shared header of the training documents (documents/partials/training-header).
            'title' => 'Livret de suivi',
            'number' => null,
            'issued_on' => CarbonImmutable::now('Europe/Paris')->format('d/m/Y'),
            'company' => self::issuer(),
            'weeks' => CentrePages::WEEKS,
            'first' => $first,
            'cover' => $first ? $content : null,
            'logos' => $first && $content !== null ? BookletTemplates::logoUris($content['logos']) : [],
            'team' => $content['team'] ?? [],
            'parts' => $run,
        ])->render(), view('documents.document-footer', ['label' => 'Livret de suivi - '.$data['trainee']])->render());
    }

    /** @return array{name: string, logo: ?string, address: list<string>, nda_number: ?string} */
    private static function issuer(): array
    {
        $company = Brand::company();

        return [
            'name' => $company === null ? '' : $company->name,
            'logo' => $company === null ? null : app(CompanyBranding::class)->logoDataUri($company),
            'address' => $company === null ? [] : array_values(array_filter([$company->address_line1, $company->address_line2,
                trim(($company->address_postal_code ?? '').' '.($company->address_city ?? ''))], fn (?string $l) => $l !== null && trim($l) !== '')),
            'nda_number' => $company?->nda_number,
        ];
    }

    /** @return array<string, mixed> */
    public function data(string $dossierId, string $personId): array
    {
        $disk = Storage::disk(TenantStorage::DISK);
        $drawing = function (?string $path) use ($disk): ?string {
            $bytes = $path === null ? null : $disk->get($path);

            return is_string($bytes) && $bytes !== '' ? 'data:image/png;base64,'.base64_encode($bytes) : null;
        };
        $trainee = CentrePages::traineeParts($dossierId, $personId);
        $journals = MonthJournal::forMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? [];
        $months = array_map(function (array $m) use ($trainee, $drawing, $journals): array {
            $own = $trainee[$m['month']] ?? null;

            return [
                ...$m,
                'hours' => self::hours($m['minutes']),
                'journal' => MonthJournal::printed($journals[$m['month']] ?? null),
                'entries' => $own['entries'] ?? [],
                'trainee_signed_at' => ($own['signed_at'] ?? null)?->setTimezone('Europe/Paris')->format('d/m/Y'),
                'trainee_paper' => $own['paper'] ?? false,
                'trainee_on_site' => $own['on_site'] ?? false,
                'trainee_drawing' => $drawing($own['signature_path'] ?? null),
            ];
        }, CentrePages::months($dossierId, $personId, whole: true));

        $sessions = TrainingSession::withTrashed()
            ->whereKey(array_map(fn ($e) => $e->training_session_id, BookletProfile::centreEnrolments($dossierId, $personId)))
            ->orderBy('starts_on')->get();
        $titles = app(Trainings::class)->findMany($sessions->pluck('training_id')->unique()->values()->all());

        $header = $this->subject->of($dossierId, $personId, BookletKind::Centre)['header'] ?? null;

        return [
            'header' => $header,
            'partners' => $this->partners($dossierId, $personId, $header),
            'pathway' => $this->pathway(BookletProfile::centreEnrolments($dossierId, $personId), $sessions->keyBy('id')->all(), $titles),
            'dossier_number' => Dossier::withTrashed()->whereKey($dossierId)->value('number'),
            'trainee' => $this->trainee($personId),
            'teachers' => Admission::booklet($dossierId, $personId)['teachers'] ?? [],
            'sessions' => $sessions->map(fn (TrainingSession $s) => [
                'label' => $s->label($titles[$s->training_id]->title ?? null),
                'dates' => $s->starts_on->format('d/m/Y').' au '.$s->ends_on->format('d/m/Y'),
            ])->values()->all(),
            'months' => $months,
            'grid' => $this->grid->tree($dossierId, $personId, [FollowUpPage::CENTRE]),
        ];
    }

    /**
     * Who takes part in the training of the trainee (the « partners » part):
     * his contact card, his legal representative, the entreprise of the
     * dossier, the centre.
     *
     * @param  array<string, mixed>|null  $header
     * @return array{trainee: array<string, ?string>, legal: array<string, ?string>, employer: array<string, ?string>|null, centre: array<string, ?string>|null}
     */
    private function partners(string $dossierId, string $personId, ?array $header): array
    {
        $card = $this->fiches->contactCard('person', $personId) ?? [];
        $account = Dossier::withTrashed()->whereKey($dossierId)->value('account_organisation_id');
        $employer = is_string($account) ? $this->fiches->contactCard('organisation', $account) : null;
        $centre = $header['company'] ?? $this->subject->organisation();

        return [
            'trainee' => [
                'Nom' => isset($card['last_name']) ? mb_strtoupper((string) $card['last_name']) : null,
                'Prénom' => $card['first_name'] ?? null,
                'Né(e) le' => isset($card['birth_date']) ? CarbonImmutable::parse($card['birth_date'])->format('d/m/Y') : null,
                'Adresse' => $card['address'] ?? null,
                'Téléphone' => $card['phone'] ?? null,
                'E-mail' => $card['email'] ?? null,
            ],
            'legal' => [
                'Nom' => trim(($header['legal']['first_name'] ?? '').' '.($header['legal']['last_name'] ?? '')) ?: null,
                'E-mail' => $header['legal']['email'] ?? null,
            ],
            'employer' => $employer === null ? null : [
                'Raison sociale' => $employer['label'], 'Activité principale' => $employer['sector'],
                'Adresse' => $employer['address'], 'Téléphone' => $employer['phone'], 'E-mail' => $employer['email'],
            ],
            'centre' => $centre === null ? null : [
                'Raison sociale' => $centre['name'], 'Adresse' => $centre['address'] ?: null,
                'Téléphone' => $centre['phone'] ?? null, 'E-mail' => $centre['email'] ?? null,
            ],
        ];
    }

    /**
     * The pathway of the trainee (the « pathway » part): each session he
     * follows, its dates, his planned hours, then its modules with their
     * duration and those he is exempted from (IndividualPlanning).
     *
     * @param  list<Enrolment>  $enrolments
     * @param  array<string, TrainingSession>  $sessions
     * @param  array<string, mixed>  $titles
     * @return list<array{label: string, dates: string, hours: ?string, modules: list<array{title: string, hours: ?string, dispensed: bool}>}>
     */
    private function pathway(array $enrolments, array $sessions, array $titles): array
    {
        $exempt = IndividualPlanning::exemptModules(array_map(fn (Enrolment $e) => $e->id, $enrolments));
        $modules = SessionModule::query()->whereIn('training_session_id', array_map(fn (Enrolment $e) => $e->training_session_id, $enrolments))
            ->orderBy('position')->orderBy('id')->get(['id', 'training_session_id', 'title', 'planned_minutes'])->groupBy('training_session_id');
        $out = [];
        foreach ($enrolments as $enrolment) {
            $session = $sessions[$enrolment->training_session_id] ?? null;
            if ($session === null) {
                continue;
            }
            $out[] = [
                'label' => $session->label($titles[$session->training_id]->title ?? null),
                'dates' => $session->starts_on->format('d/m/Y').' au '.$session->ends_on->format('d/m/Y'),
                'hours' => $enrolment->planned_hours === null ? null : self::hours((int) round((float) $enrolment->planned_hours * 60)),
                'modules' => ($modules[$session->id] ?? collect())->map(fn (SessionModule $m) => [
                    'title' => $m->title,
                    'hours' => $m->planned_minutes === null ? null : self::hours((int) $m->planned_minutes),
                    'dispensed' => in_array($m->id, $exempt[$enrolment->id] ?? [], true),
                ])->values()->all(),
            ];
        }

        return $out;
    }

    /** « 3 h », « 3 h 30 ». */
    private static function hours(int $minutes): string
    {
        $m = $minutes % 60;

        return intdiv($minutes, 60).' h'.($m === 0 ? '' : ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT));
    }
}
