{{--
    Quote PDF (QuotePdf::html → Gotenberg). Every typed value is escaped with
    {{ }}: never {!! !!} here. Self-contained: inline styles, system fonts,
    logo as a data URI; the CSP below forbids any fetch.
    $part: 'all' (the quote and its terms), 'quote' (without the terms) or
    'terms' (the terms annex alone), for a quote joined with programmes.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Devis {{ $quote['number'] }}</title>
    <style>
        @page { size: A4; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif;
            font-size: 9.5pt; line-height: 1.4; color: #1f2933;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        .watermark {
            position: fixed; top: 42%; left: 0; right: 0; text-align: center;
            transform: rotate(-30deg); font-size: 72pt; font-weight: 700; letter-spacing: 4pt;
            color: rgba(200, 30, 30, 0.12); z-index: 10;
        }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24pt; }
        .issuer { max-width: 55%; }
        .issuer img { max-height: 60pt; max-width: 180pt; margin-bottom: 6pt; display: block; }
        .issuer .name { font-size: 12pt; font-weight: 700; }
        .muted { color: #52606d; }
        .small { font-size: 8pt; }
        .title { text-align: right; }
        .title h1 { margin: 0 0 4pt; font-size: 20pt; letter-spacing: 1pt; }
        .title table td { padding: 1pt 0 1pt 10pt; text-align: right; }
        .recipient {
            margin: 18pt 0 0 auto; width: 46%; padding: 8pt 10pt;
            border: 0.75pt solid #cbd2d9; border-radius: 3pt;
        }
        .recipient .name { font-weight: 700; }
        .subject { margin: 18pt 0 8pt; }
        .beneficiaries { margin: 0 0 8pt; }
        .subject + .beneficiaries { margin-top: -4pt; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 6pt; }
        table.lines th {
            background: #f0f4f8; text-align: left; font-weight: 700; font-size: 8.5pt;
            padding: 5pt 6pt; border-bottom: 0.75pt solid #9aa5b1;
        }
        table.lines td { padding: 5pt 6pt; border-bottom: 0.5pt solid #e4e7eb; vertical-align: top; }
        table.lines th.num, table.vat th.num { text-align: right; }
        table.lines tr { page-break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        .session { font-size: 8.5pt; font-weight: 700; }
        .certification { font-size: 8.5pt; }
        ul.modules { margin: 2pt 0 0; padding-left: 12pt; font-size: 8.5pt; }
        ul.modules .hours { white-space: nowrap; }
        .modules-total { font-size: 8.5pt; font-weight: 700; }
        .issued-by { margin-top: 6pt; text-align: right; font-size: 8.5pt; }
        .description { color: #52606d; font-size: 8.5pt; white-space: pre-line; }
        .summary { display: flex; justify-content: space-between; align-items: flex-start; gap: 24pt; margin-top: 14pt; page-break-inside: avoid; }
        table.vat { border-collapse: collapse; font-size: 8.5pt; }
        table.vat th, table.vat td { padding: 3pt 6pt; border-bottom: 0.5pt solid #e4e7eb; }
        table.vat th { text-align: left; color: #52606d; font-weight: 400; }
        table.totals { border-collapse: collapse; margin-left: auto; min-width: 42%; }
        table.totals td { padding: 4pt 6pt; }
        table.totals tr.ttc td { font-weight: 700; font-size: 11pt; border-top: 1pt solid #1f2933; }
        .notice { margin-top: 8pt; font-style: italic; }
        section.block { margin-top: 16pt; page-break-inside: avoid; }
        section.block h2 { font-size: 9.5pt; margin: 0 0 3pt; }
        .pre { white-space: pre-line; }
        .agreement { margin-top: 20pt; display: flex; justify-content: flex-end; gap: 16pt; page-break-inside: avoid; }
        .agreement > div { width: 46%; border: 0.75pt dashed #9aa5b1; padding: 8pt 10pt; min-height: 70pt; }
        .agreement img { max-height: 70pt; max-width: 200pt; display: block; margin-top: 6pt; }
        section.terms { page-break-before: always; }
        section.terms.alone { page-break-before: auto; }
        .terms-stamp { margin-top: 16pt; margin-left: auto; width: 46%; page-break-inside: avoid; }
        .terms-stamp img { max-height: 70pt; max-width: 200pt; display: block; margin-top: 6pt; }
        footer.legal { margin-top: 20pt; padding-top: 6pt; border-top: 0.5pt solid #cbd2d9; text-align: center; }
    </style>
</head>
<body>
@if ($watermark)
    <div class="watermark">BROUILLON</div>
@endif

@if ($part !== 'terms')
<header>
    <div class="issuer">
        @if ($company['logo'])
            <img src="{{ $company['logo'] }}" alt="">
        @endif
        <div class="name">{{ $company['name'] }}</div>
        @foreach ($company['address'] as $line)
            <div>{{ $line }}</div>
        @endforeach
        @if ($company['phone'])<div class="muted">Tél. {{ $company['phone'] }}</div>@endif
        @if ($company['email'])<div class="muted">{{ $company['email'] }}</div>@endif
    </div>
    <div class="title">
        <h1>DEVIS</h1>
        <table>
            <tr><td class="muted">N°</td><td><strong>{{ $quote['number'] }}</strong></td></tr>
            <tr><td class="muted">Date</td><td>{{ $quote['issued_on'] }}</td></tr>
            <tr><td class="muted">Valable jusqu'au</td><td>{{ $quote['valid_until'] }}</td></tr>
            @if ($quote['funding'])<tr><td class="muted">Financement envisagé</td><td>{{ $quote['funding'] }}</td></tr>@endif
        </table>
        @if ($issuer)
            <div class="issued-by">
                <div class="muted">Devis établi par</div>
                <div><strong>{{ $issuer['name'] }}</strong></div>
                <div>{{ $issuer['email'] }}</div>
            </div>
        @endif
    </div>
</header>

<div class="recipient">
    <div class="name">{{ $recipient['name'] }}</div>
    @if ($recipient['attention'])<div>À l'attention de {{ $recipient['attention'] }}</div>@endif
    @if ($recipient['address_line1'])<div>{{ $recipient['address_line1'] }}</div>@endif
    @if ($recipient['address_line2'])<div>{{ $recipient['address_line2'] }}</div>@endif
    @if ($recipient['postal_code'] || $recipient['city'])<div>{{ trim(($recipient['postal_code'] ?? '').' '.($recipient['city'] ?? '')) }}</div>@endif
    @if ($recipient['email'])<div class="muted">{{ $recipient['email'] }}</div>@endif
</div>

@if ($quote['subject'])
    <p class="subject"><strong>Objet :</strong> {{ $quote['subject'] }}</p>
@endif
@if ($quote['beneficiaries'])
    <p class="beneficiaries"><strong>{{ count($quote['beneficiaries']) > 1 ? 'Bénéficiaires' : 'Bénéficiaire' }} :</strong> {{ implode(', ', $quote['beneficiaries']) }}</p>
@endif

<table class="lines">
    <thead>
        <tr>
            <th>Désignation</th>
            <th class="num">Qté</th>
            <th>Unité</th>
            <th class="num">Prix unitaire HT</th>
            @if ($hasDiscount)<th class="num">Remise</th>@endif
            @unless ($quote['vat_exempt'])<th class="num">TVA</th>@endunless
            <th class="num">Total HT</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td>
                    <div>{{ $line['label'] }}</div>
                    @foreach ($line['certifications'] as $certification)
                        <div class="certification">Certification : {{ $certification }}</div>
                    @endforeach
                    @if ($line['session'])<div class="session">{{ $line['session'] }}</div>@endif
                    @if ($line['modules'])
                        <ul class="modules">
                            @foreach ($line['modules'] as $module)
                                <li>{{ $module['title'] }}@if ($module['hours']) <span class="hours">: {{ $module['hours'] }}</span>@endif</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($line['hours_total'])<div class="modules-total">{{ $line['has_hidden'] ? 'Total de la formation' : 'Total' }} : {{ $line['hours_total'] }}</div>@endif
                    @if ($line['description'])<div class="description">{{ $line['description'] }}</div>@endif
                </td>
                <td class="num">{{ $line['quantity'] }}</td>
                <td>{{ $line['unit'] }}</td>
                <td class="num">{{ $line['unit_price'] }}</td>
                @if ($hasDiscount)<td class="num">{{ $line['discount'] }}</td>@endif
                @unless ($quote['vat_exempt'])<td class="num">{{ $line['vat_rate'] }}</td>@endunless
                <td class="num">{{ $line['total_ht'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="summary">
    <div>
        @unless ($quote['vat_exempt'])
            <table class="vat">
                <thead><tr><th>Taux de TVA</th><th class="num">Base HT</th><th class="num">Montant TVA</th></tr></thead>
                <tbody>
                    @foreach ($vatByRate as $row)
                        <tr><td>{{ $row['rate'] }}</td><td class="num">{{ $row['base'] }}</td><td class="num">{{ $row['vat'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endunless
    </div>
    <table class="totals">
        <tr><td>Total HT</td><td class="num">{{ $totals['ht'] }}</td></tr>
        @unless ($quote['vat_exempt'])
            <tr><td>Total TVA</td><td class="num">{{ $totals['vat'] }}</td></tr>
        @endunless
        <tr class="ttc"><td>{{ $quote['vat_exempt'] ? 'Net à payer' : 'Total TTC' }}</td><td class="num">{{ $totals['ttc'] }}</td></tr>
    </table>
</div>
@if ($quote['vat_notice'])
    <p class="notice">{{ $quote['vat_notice'] }}</p>
@endif

@if ($quote['notes'])
    <section class="block">
        <h2>Mentions particulières</h2>
        <div class="pre">{{ $quote['notes'] }}</div>
    </section>
@endif

<div class="agreement">
    @if ($company['signature'])
        <div>
            <div class="small">Pour {{ $company['name'] }} :</div>
            <img src="{{ $company['signature'] }}" alt="Signature et cachet">
        </div>
    @endif
    <div>
        <div class="small">Bon pour accord - date, nom, signature et cachet :</div>
        <div class="signature-slot"></div>
    </div>
</div>

<footer class="legal small muted">
    @if ($company['footer'])<div class="pre">{{ $company['footer'] }}</div>@endif
    <div>{{ $company['legal'] }}</div>
    @if ($company['vat_number'] || $company['nda_number'])
        <div>
            @if ($company['vat_number'])N° TVA intracommunautaire : {{ $company['vat_number'] }}@endif
            @if ($company['vat_number'] && $company['nda_number']) – @endif
            @if ($company['nda_number'])Déclaration d'activité enregistrée sous le n° {{ $company['nda_number'] }}@endif
        </div>
    @endif
</footer>
@endif

@if ($part !== 'quote' && $company['terms'])
    <section class="terms{{ $part === 'terms' ? ' alone' : '' }}">
        <h2>Conditions générales de vente</h2>
        <div class="pre small">{{ $company['terms'] }}</div>
        @if ($company['signature'])
            <div class="terms-stamp">
                <div class="small">Pour {{ $company['name'] }} :</div>
                <img src="{{ $company['signature'] }}" alt="Cachet de l'entreprise">
            </div>
        @endif
    </section>
@endif
</body>
</html>
