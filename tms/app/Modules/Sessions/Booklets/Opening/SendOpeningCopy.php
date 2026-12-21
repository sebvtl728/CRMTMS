<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Sends a signer the archived PDF of the opening (its fingerprint checked) once the centre has visaed it. */
class SendOpeningCopy implements ShouldQueue
{
    use SendsOpeningMail;

    public function __construct(public string $bookletId, public string $archiveId, public string $commitmentId)
    {
        $this->captureTenant();
    }

    public function handle(): void
    {
        $booklet = FollowUpBooklet::query()->find($this->bookletId);
        $row = Commitment::query()->find($this->commitmentId);
        $pdf = $booklet === null ? null : self::archive($booklet, $this->archiveId);
        if ($booklet === null || $row?->email === null || $pdf === null) {
            return;
        }
        $text = $this->text(OpeningMail::COPY, $row, $booklet);
        $this->deliver($row->email, new FollowUpMail($text['subject'], $text['body'], ['name' => $booklet->kind === BookletKind::Centre ? 'Livret-de-suivi-ouverture.pdf' : 'Livret-apprentissage-ouverture.pdf', 'content' => $pdf]),
            'Copie de l\'ouverture du '.$booklet->kind->booklet().' envoyée par e-mail.', 'follow_up_commitment:'.$row->id);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('Booklet opening copy not sent.', ['commitment' => $this->commitmentId, 'error' => $e === null ? null : $e::class]);
    }

    /** The archived PDF; null when unknown, missing or changed since. */
    public static function archive(FollowUpBooklet $booklet, string $archiveId): ?string
    {
        foreach ($booklet->archives as $archive) {
            if ($archive['id'] === $archiveId) {
                $bytes = Storage::disk(TenantStorage::DISK)->get($archive['path']);

                return is_string($bytes) && hash_equals($archive['sha256'], hash('sha256', $bytes)) ? $bytes : null;
            }
        }

        return null;
    }
}
