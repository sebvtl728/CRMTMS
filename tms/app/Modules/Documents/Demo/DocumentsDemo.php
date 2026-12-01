<?php

namespace App\Modules\Documents\Demo;

use App\Modules\Core\Documents\PdfRenderingFailed;
use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Documents\DocumentIssuer;
use App\Modules\Documents\Texts\DocumentType;

/**
 * The `documents` contributor of the demo data (after `sessions`): the
 * convention of the first demo dossier (the entreprise of the accepted
 * quote), issued by the admin account. Without the PDF engine nothing is
 * issued (the issue is rolled back) and a note says so. Gives
 * `documents.convention_id` (null when not issued).
 */
final class DocumentsDemo
{
    public static function seed(DemoContext $context): void
    {
        $context->set('documents.convention_id', null);
        /** @var list<string> $dossiers */
        $dossiers = $context->has('sessions.dossier_ids') ? $context->get('sessions.dossier_ids') : [];
        if ($dossiers === []) {
            $context->note('Documents : aucun dossier de formation, convention non émise.');

            return;
        }

        try {
            $document = $context->as('admin', fn () => app(DocumentIssuer::class)->issue($context->user('admin'), DocumentType::Convention, $dossiers[0]));
            $context->set('documents.convention_id', $document->id);
        } catch (PdfRenderingFailed) {
            $context->note('Documents : moteur PDF indisponible, convention non émise.');
        }
    }
}
