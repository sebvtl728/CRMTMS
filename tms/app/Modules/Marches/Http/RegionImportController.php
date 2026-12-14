<?php

namespace App\Modules\Marches\Http;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Region\RegionEntryForm;
use App\Modules\Marches\Region\RegionFile;
use App\Modules\Marches\Region\RegionLines;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The Région trainee import file of a commitment or of one lot (Marchés M6b):
 * complete trainees only, by default those never exported; writing it marks
 * their forms exported. Managers of the commitment only (403), commitments
 * without Région export are not found (404). Never stored.
 */
class RegionImportController extends Controller
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function download(Request $request, PublicCommitment $commitment): Response
    {
        self::regional($request, $commitment);
        $lotId = $request->query('lot');
        $lotIds = is_string($lotId) && $lotId !== ''
            ? [CommitmentController::lot($commitment, $lotId)->id]
            : $commitment->lots()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $onlyNew = $request->query('new', '1') !== '0';

        $lines = array_values(array_filter(RegionLines::forLots($lotIds), fn (array $l) => $l['complete'] && (! $onlyNew || $l['exported_at'] === null)));
        if ($lines === []) {
            throw new UserFacingHttpException(422, 'Aucun stagiaire complet à exporter.');
        }
        $body = RegionFile::write($lines);
        RegionEntryForm::query()->whereIn('id', array_column($lines, 'form_id'))->update(['exported_at' => now()]);
        $this->audit->record('marches.region.exported', $commitment, [], ['lot_id' => is_string($lotId) && $lotId !== '' ? $lotIds[0] : null, 'rows' => count($lines)], CommitmentController::user($request));

        $name = 'import_stagiaires_'.(Str::slug((string) $commitment->reference) ?: 'engagement').'_'.CarbonImmutable::now('Europe/Paris')->format('Ymd').'.csv';

        return response($body, 200, [
            'Content-Type' => 'text/csv; charset=windows-1252',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function unmark(Request $request, PublicCommitment $commitment, string $enrolmentId): RedirectResponse
    {
        self::regional($request, $commitment);
        abort_unless(Str::isUuid($enrolmentId), 404);
        $line = collect(RegionLines::forLots($commitment->lots()->pluck('id')->map(fn ($id) => (string) $id)->all()))->firstWhere('enrolment_id', $enrolmentId);
        abort_if($line === null || $line['form_id'] === null, 404);
        RegionEntryForm::query()->whereKey($line['form_id'])->update(['exported_at' => null]);
        $this->audit->record('marches.region.unmarked', $commitment, [], ['enrolment_id' => $enrolmentId], CommitmentController::user($request));

        return back()->with('success', 'Stagiaire marqué comme non exporté.');
    }

    private static function regional(Request $request, PublicCommitment $commitment): void
    {
        abort_unless((bool) $commitment->region_export, 404);
        CommitmentController::manageable($request, $commitment);
    }
}
