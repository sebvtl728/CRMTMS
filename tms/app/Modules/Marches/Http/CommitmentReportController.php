<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Exports\XlsxExporter;
use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Money;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Reports\CommitmentReport;
use App\Modules\Marches\Reports\TraineeRows;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports of a commitment (Marchés M6a): its report as a CSV or a PDF (right
 * marches.view, its scope given by Route::bind), its nominative list as a CSV
 * (marches.manage on the commitment: personal data). CSV « ; », UTF-8 with
 * BOM, French dates, hours and amounts; each export journalled without any
 * personal data.
 */
class CommitmentReportController extends Controller
{
    private const FAMILIES = ['employment' => 'Emploi', 'training' => 'Formation', 'seeking' => 'Recherche d\'emploi', 'other' => 'Autre', 'none' => 'Non renseignée'];

    public function __construct(private readonly AuditRecorder $audit) {}

    public function csv(Request $request, PublicCommitment $commitment): StreamedResponse
    {
        $report = CommitmentReport::for($commitment);
        $this->audit->record('marches.report.exported', $commitment, [], ['format' => 'csv'], CommitmentController::user($request));
        $families = self::FAMILIES;

        return self::stream(self::filename('bilan', $report['header']).'.csv', function (callable $row) use ($report, $families): void {
            $row(['Lot', 'Intitulé', 'Formations', 'Places achetées', 'Entrées', 'Abandons', 'Liste d\'attente', 'Places restantes',
                'Places commandées', 'Heures commandées', 'Heures réalisées', 'Sessions réalisées', 'Sessions annulées facturées', 'Montant consommé', 'Orientés', 'Entrés', 'Sortis',
                ...array_map(fn (string $f) => 'Sortie : '.$f, $families), ...array_map(fn (string $f) => '6 mois : '.$f, $families)]);
            $line = fn (string $number, ?string $title, array $trainings, array $b) => $row([
                $number, $title, implode(', ', $trainings),
                self::int($b['places']['bought'] ?? null), self::int($b['places']['entered'] ?? null), self::int($b['places']['abandoned'] ?? null),
                self::int($b['places']['waitlisted'] ?? null), self::int($b['places']['remaining'] ?? null),
                self::int($b['ordered']['places']), self::hours($b['ordered']['minutes']), self::hours($b['consumed']['minutes']),
                self::int($b['sessions']['due'] ?? null), self::int($b['sessions']['cancelled_billed'] ?? null), self::amount($b['consumed']['amount_cents']),
                self::int($b['oriented'] ?? null), self::int($b['entered'] ?? null), self::int($b['exited'] ?? null),
                ...array_map(fn (string $f) => self::int($b['exits']['at_exit'][$f] ?? 0), array_keys($families)),
                ...array_map(fn (string $f) => self::int($b['exits']['at_six_months'][$f] ?? 0), array_keys($families)),
            ]);
            foreach ($report['lots'] as $lot) {
                $line($lot['number'], $lot['title'], $lot['training_titles'], [...$lot, ...self::orientation($lot['prescribers'])]);
            }
            $line('Total', null, [], [...$report['total'], ...self::orientation(array_merge([], ...array_column($report['lots'], 'prescribers')))]);
        });
    }

    public function pdf(Request $request, PublicCommitment $commitment, PdfRenderer $renderer): Response
    {
        $report = CommitmentReport::for($commitment);
        $this->audit->record('marches.report.exported', $commitment, [], ['format' => 'pdf'], CommitmentController::user($request));
        $html = view('documents.marches-report', [
            'header' => $report['header'],
            'lots' => $report['lots'],
            'total' => $report['total'],
            'families' => self::FAMILIES,
            'date' => fn (?string $d) => $d === null ? '—' : CarbonImmutable::parse($d)->format('d/m/Y'),
            'int' => fn (?int $n) => $n === null ? '—' : number_format($n, 0, ',', ' '),
            'hours' => fn (?int $m) => $m === null ? '—' : CommitmentAlerts::hours($m),
            'amount' => fn (?int $c) => $c === null ? '—' : Money::display($c),
        ])->render();

        return response($renderer->fromHtml($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.self::filename('bilan', $report['header']).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function trainees(Request $request, PublicCommitment $commitment): StreamedResponse
    {
        $user = CommitmentController::user($request);
        abort_unless($user->can(Permissions::MANAGE), 403);
        CommitmentController::manageable($request, $commitment);
        $rows = TraineeRows::for($commitment);
        $header = CommitmentReport::header($commitment);
        $this->audit->record('marches.report.exported', $commitment, [], ['format' => 'trainees'], $user);

        return self::stream(self::filename('stagiaires', $header).'.csv', function (callable $row) use ($rows): void {
            $row(['Lot', 'Intitulé du lot', 'Session', 'Début', 'Fin', 'Nom', 'Prénom', 'Prescripteur', 'N° de prescription', 'Date de prescription',
                'État', 'Financement accordé', 'Entrée', 'Sortie', 'Motif d\'abandon', 'Heures prévues', 'Heures réalisées',
                'Situation à la sortie', 'Situation à 6 mois', 'Nouvelles le']);
            foreach ($rows as $r) {
                $row([$r['lot'], $r['lot_title'], $r['session_label'], self::date($r['session_starts_on']), self::date($r['session_ends_on']),
                    $r['last_name'], $r['first_name'], $r['prescriber'], $r['prescription_number'], self::date($r['prescribed_on']),
                    $r['status'], $r['agreed'] ? 'Oui' : 'Non', self::date($r['entered_on']), self::date($r['exit_on']), $r['abandon_reason'],
                    self::hours($r['planned_minutes']), self::hours($r['realised_minutes']),
                    $r['exit_situation'], $r['followup_situation'], self::date($r['followup_on'])]);
            }
        });
    }

    /**
     * @param  list<array{oriented: int, entered: int, exited: int}>  $prescribers
     * @return array{oriented: int, entered: int, exited: int}
     */
    private static function orientation(array $prescribers): array
    {
        return [
            'oriented' => array_sum(array_column($prescribers, 'oriented')),
            'entered' => array_sum(array_column($prescribers, 'entered')),
            'exited' => array_sum(array_column($prescribers, 'exited')),
        ];
    }

    /** @param  array<string, ?string>  $header */
    private static function filename(string $kind, array $header): string
    {
        return $kind.'-'.(Str::slug((string) $header['reference']) ?: 'engagement').'-'.$header['as_of'];
    }

    private static function stream(string $filename, callable $write): StreamedResponse
    {
        return response()->streamDownload(function () use ($write): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            $write(fn (array $cells) => fwrite($out, implode(';', array_map(fn ($c) => self::cell($c === null ? null : (string) $c), $cells))."\r\n"));
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function cell(?string $value): string
    {
        // A plain French number (« -2 », « 1 234,56 ») is no formula: kept as is so spreadsheets read a number.
        $value = preg_match('/^-?\d[\d ]*(,\d+)?$/', (string) $value) === 1 ? (string) $value : (string) XlsxExporter::neutralise($value);

        return preg_match('/[;"\r\n]/', $value) === 1 ? '"'.str_replace('"', '""', $value).'"' : $value;
    }

    private static function int(?int $n): ?string
    {
        return $n === null ? null : (string) $n;
    }

    /** 750 minutes → « 12,5 », 40 → « 0,67 » (hours rounded half up to the hundredth). */
    public static function hours(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }
        $hours = BigDecimal::of($minutes)->dividedBy(60, 2, RoundingMode::HALF_UP)->stripTrailingZeros();

        return str_replace('.', ',', (string) $hours);
    }

    /** 13500 → « 135,00 ». */
    private static function amount(?int $cents): ?string
    {
        return $cents === null ? null : trim(str_replace('€', '', Money::display($cents)));
    }

    private static function date(?string $d): ?string
    {
        return $d === null ? null : CarbonImmutable::parse($d)->format('d/m/Y');
    }
}
