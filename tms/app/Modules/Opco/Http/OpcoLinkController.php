<?php

namespace App\Modules\Opco\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Opco\Linking\OpcoLinker;
use App\Modules\Opco\Models\OpcoDossier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Linking a funding to its OPCO dossier by hand (preview, link) and unlinking it. */
class OpcoLinkController extends Controller
{
    public function __construct(private readonly OpcoLinker $linker) {}

    public function preview(Request $request, string $funding): JsonResponse
    {
        [$externe, $deca] = $this->numbers($request);

        return response()->json($this->linker->previewManual($this->user($request), $this->uuid($funding), $externe, $deca));
    }

    public function link(Request $request, string $funding): RedirectResponse
    {
        [$externe, $deca] = $this->numbers($request);
        $this->linker->linkManual($this->user($request), $this->uuid($funding), $externe, $deca);

        return back()->with('status', 'Financement relié au dossier OPCO.');
    }

    public function unlink(Request $request, string $opcoDossier): RedirectResponse
    {
        $this->linker->unlink($this->user($request), OpcoDossier::query()->find($this->uuid($opcoDossier)) ?? throw new NotFoundHttpException);

        return back()->with('status', 'Dossier OPCO délié.');
    }

    /** @return array{0: string, 1: string} */
    private function numbers(Request $request): array
    {
        $data = $request->validate([
            'numero_externe' => ['required', 'string', 'max:50'],
            'numero_deca' => ['required', 'string', 'max:50'],
        ], [
            'numero_externe.*' => 'Indiquez le numéro du dossier OPCO.',
            'numero_deca.*' => 'Indiquez le numéro DECA.',
        ]);

        return [(string) $data['numero_externe'], (string) $data['numero_deca']];
    }

    private function uuid(string $id): string
    {
        return Str::isUuid($id) ? $id : throw new NotFoundHttpException;
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : abort(403);
    }
}
