<?php

use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoicePdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/invoices.php';

beforeEach(function () {
    plSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

it('prints the signature and stamp of the company on the invoice', function () {
    $x = fiSeed();
    fiDrafts()->prepare(fiManager(), [array_values(fiDue($x['dossier']->id))[0]['key']]);
    $invoice = Invoice::query()->sole();
    expect(app(InvoicePdf::class)->html($invoice))->not->toContain('alt="Signature et cachet"');

    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    app(CompanyBranding::class)->storeSignature($invoice->company, UploadedFile::fake()->createWithContent('cachet.png', $bytes));

    expect(app(InvoicePdf::class)->html($invoice->refresh()))->toContain('<img src="data:image/png;base64,'.base64_encode($bytes).'" alt="Signature et cachet">');
});
