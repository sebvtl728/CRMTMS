<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Funders;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderDocument;
use App\Modules\Marches\Tenders\TenderLot;
use App\Modules\Marches\Tenders\TenderMember;
use App\Modules\Marches\Tenders\TenderWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Appels d'offres (spec M3): read and written with the rights and scope of
 * the opportunities (Route::bind « tender » answers 404 out of reading
 * reach; a write out of writing reach is a 403).
 */
class TenderController extends Controller
{
    public function __construct(private readonly TenderWriter $writer) {}

    /** « Nouvel appel d'offres »: the buyer among the funders of the directory. */
    public function create(): Response
    {
        $options = fn (ReferenceList $list) => ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();

        return Inertia::render('marches/tenders/create', ['options' => [
            'buyers' => array_map(fn (array $b) => ['value' => $b['id'], 'label' => $b['name']], app(Funders::class)->all()),
            'das' => $options(ReferenceList::Das),
            'users' => User::query()->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->all(),
        ]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tender = $this->writer->create($request->all(), self::user($request));

        return to_route('crm.opportunities.show', $tender->opportunity_id)->with('status', 'Appel d\'offres créé.');
    }

    public function convert(Request $request, string $opportunityId): RedirectResponse
    {
        $tender = $this->writer->convert($opportunityId, self::user($request));

        return to_route('crm.opportunities.show', $tender->opportunity_id)->with('status', 'L\'opportunité est devenue un appel d\'offres.');
    }

    public function update(Request $request, Tender $tender): RedirectResponse
    {
        self::writable($request, $tender);
        $this->writer->update($tender, $request->all(), self::user($request));

        return back()->with('status', 'Appel d\'offres enregistré.');
    }

    public function storeLot(Request $request, Tender $tender): RedirectResponse
    {
        self::writable($request, $tender);
        $this->writer->saveLot($tender, null, $request->all());

        return back()->with('status', 'Lot enregistré.');
    }

    public function updateLot(Request $request, Tender $tender, string $lotId): RedirectResponse
    {
        self::writable($request, $tender);
        $this->writer->saveLot($tender, self::lot($tender, $lotId), $request->all());

        return back()->with('status', 'Lot enregistré.');
    }

    public function destroyLot(Request $request, Tender $tender, string $lotId): RedirectResponse
    {
        self::writable($request, $tender);
        $this->writer->deleteLot($tender, self::lot($tender, $lotId));

        return back()->with('status', 'Lot supprimé.');
    }

    public function storeMember(Request $request, Tender $tender): RedirectResponse
    {
        self::writable($request, $tender);
        $this->writer->saveMember($tender, null, $request->all());

        return back()->with('status', 'Membre enregistré.');
    }

    public function updateMember(Request $request, Tender $tender, string $memberId): RedirectResponse
    {
        self::writable($request, $tender);
        $this->writer->saveMember($tender, self::member($tender, $memberId), $request->all());

        return back()->with('status', 'Membre enregistré.');
    }

    public function destroyMember(Request $request, Tender $tender, string $memberId): RedirectResponse
    {
        self::writable($request, $tender);
        self::member($tender, $memberId)->delete();

        return back()->with('status', 'Membre retiré.');
    }

    public function updateDocument(Request $request, Tender $tender, string $documentId): RedirectResponse
    {
        self::writable($request, $tender);
        $file = $request->file('file');
        $this->writer->saveDocument(self::document($tender, $documentId), $request->only(['provided', 'comment']), $file instanceof UploadedFile ? $file : null);

        return back()->with('status', 'Pièce enregistrée.');
    }

    public function destroyFile(Request $request, Tender $tender, string $documentId): RedirectResponse
    {
        self::writable($request, $tender);
        $this->writer->removeFile(self::document($tender, $documentId));

        return back()->with('status', 'Fichier retiré.');
    }

    public function downloadFile(Tender $tender, string $documentId): StreamedResponse
    {
        $document = self::document($tender, $documentId);
        $disk = Storage::disk(TenantStorage::DISK);
        abort_if($document->path === null || ! $disk->exists($document->path), 404);
        $name = (string) $document->original_name;
        $fallback = Str::of(Str::ascii($name))->replaceMatches('/[^A-Za-z0-9._ -]/', '_')->toString();

        return $disk->response($document->path, $name, [
            'Content-Disposition' => 'attachment; filename="'.$fallback."\"; filename*=UTF-8''".rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Entreprises of the CRM by name, for a member of a groupement (marches.manage or crm.opportunities.update). */
    public function searchOrganisations(Request $request, Fiches $fiches): JsonResponse
    {
        $user = self::user($request);
        abort_unless($user->can(Permissions::MANAGE) || $user->can('crm.opportunities.update'), 403);
        $q = $request->query('q');

        return response()->json(['entreprises' => is_string($q) && mb_strlen(trim($q)) >= 2 ? $fiches->searchOrganisations(mb_substr($q, 0, 100)) : []]);
    }

    /** The user may write the opportunity of the appel d'offres (403 otherwise). */
    private static function writable(Request $request, Tender $tender): void
    {
        abort_if(app(Opportunities::class)->find($tender->opportunity_id, self::user($request), write: true) === null, 403);
    }

    private static function lot(Tender $tender, string $id): TenderLot
    {
        return TenderLot::query()->where('tender_id', $tender->id)->findOrFail(Str::isUuid($id) ? $id : null);
    }

    private static function member(Tender $tender, string $id): TenderMember
    {
        return TenderMember::query()->where('tender_id', $tender->id)->findOrFail(Str::isUuid($id) ? $id : null);
    }

    private static function document(Tender $tender, string $id): TenderDocument
    {
        return TenderDocument::query()->where('tender_id', $tender->id)->findOrFail(Str::isUuid($id) ? $id : null);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
