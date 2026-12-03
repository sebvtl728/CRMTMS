<?php

use App\Modules\Catalogue\Brochures\Brochure;
use App\Modules\Catalogue\Brochures\BrochureVersion;
use App\Modules\Core\Tenancy\TenantStorage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * A brochure whose current version is written on the private disk.
 */
function sendingBrochure(string $title, string $content = "%PDF-1.4 plaquette\n", ?int $size = null): BrochureVersion
{
    $brochure = new Brochure;
    $brochure->forceFill(['title' => $title])->save();

    return sendingVersion($brochure, $content, $size);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sendingPayload(BrochureVersion|array $versions, string $recipientId, array $overrides = []): array
{
    return [
        'versions' => array_map(fn (BrochureVersion $v) => $v->id, is_array($versions) ? $versions : [$versions]),
        'recipient_person_id' => $recipientId,
        'subject' => 'Nos formations',
        'message' => "Bonjour,\n\nVoici nos plaquettes.",
        ...$overrides,
    ];
}

/** The sending entry of a timeline response. */
function brochureEntry(TestResponse $response): array
{
    return collect($response->assertOk()->json('entries'))->firstWhere('type', 'brochure_sending') ?? [];
}

function sendingVersion(Brochure $brochure, string $content, ?int $size = null): BrochureVersion
{
    $path = TenantStorage::path('brochures', $brochure->id.'/'.Str::uuid()->toString().'.pdf');
    Storage::disk(TenantStorage::DISK)->put($path, $content);
    $version = $brochure->versions()->create([
        'path' => $path, 'original_name' => Str::slug($brochure->title).'.pdf', 'size' => $size ?? strlen($content), 'sha256' => hash('sha256', $content),
    ]);
    $brochure->forceFill(['current_version_id' => $version->id])->save();

    return $version;
}
