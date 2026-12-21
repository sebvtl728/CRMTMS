{{--
    The signed opening of a booklet (Sessions\Booklets\Opening\OpeningArchive
    → Gotenberg): one run of texts between two annexes, the identity first, the
    signatures last. An archive, not a form. Every value is escaped with {{ }}
    (the texts by BookletText): never {!! !!} here. Self-contained.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Ouverture du {{ $kind->booklet() }} {{ $apprentice }}</title>
    <style>
        @page { size: A4; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #1f2933; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .page { page-break-before: always; }
        .page:first-child { page-break-before: auto; }
        h1 { font-size: 17pt; margin: 10pt 0 8pt; color: #102a43; }
        h2 { font-size: 13pt; margin: 0 0 8pt; color: #102a43; border-bottom: 1pt solid #102a43; padding-bottom: 3pt; }
        h3 { font-size: 10.5pt; margin: 12pt 0 4pt; color: #102a43; }
        .muted { color: #52606d; }
        .small { font-size: 8pt; }
        .logo { max-height: 60pt; max-width: 200pt; }
        table { width: 99.5%; border-collapse: collapse; }
        td, th { border: 0.6pt solid #9aa5b1; padding: 4pt 5pt; vertical-align: top; text-align: left; }
        th { background: #e4e7eb; font-weight: 700; }
        tr { page-break-inside: avoid; }
        td.k { width: 34%; color: #52606d; }
        td img { max-width: 130pt; max-height: 45pt; display: block; }
        .prose p { margin: 0 0 7pt; }
        .prose ul { margin: 0 0 7pt; padding-left: 16pt; }
        .hash { font-size: 6.5pt; word-break: break-all; color: #52606d; }
    </style>
</head>
<body>
@if ($first)
    <section class="page">
        @if ($company && $company['logo'])
            <img class="logo" src="{{ $company['logo'] }}" alt="">
        @endif
        <h1>{{ $title }} : ouverture</h1>
        <table>
            <tr><td class="k">{{ $kind->value === 'alternance' ? 'Apprenti.e' : 'Stagiaire' }}</td><td>{{ $apprentice }}</td></tr>
            @if ($employer)<tr><td class="k">Entreprise</td><td>{{ $employer }}</td></tr>@endif
            <tr><td class="k">Formation</td><td>{{ $training }}</td></tr>
            <tr><td class="k">{{ $kind->value === 'alternance' ? 'Contrat' : 'Session' }}</td><td>du {{ $contract['starts_on'] }} au {{ $contract['ends_on'] }}</td></tr>
            @if ($company)<tr><td class="k">Centre de formation</td><td>{{ $company['name'] }}</td></tr>@endif
        </table>
    </section>
@endif
@foreach ($documents as $document)
    <section class="page prose">
        <h2>{{ $document['title'] }}</h2>
        {{ $document['html'] }}
        <p class="small muted">Lu et approuvé par {{ implode(', ', $document['signed_by']) }}.</p>
    </section>
@endforeach
@if ($signatures !== null)
    <section class="page">
        <h2>Signatures</h2>
        <table>
            <tr><th style="width: 34%;">Signataire</th><th>Documents lus et approuvés</th><th style="width: 34%;">Signature</th></tr>
            @foreach ($signatures as $s)
                <tr>
                    <td><strong>{{ $s['name'] }}</strong><br>{{ $s['label'] }}@if ($s['title'])<br>{{ $s['title'] }}@endif</td>
                    <td>
                        @foreach ($s['documents'] as $title)<div>{{ $title }}</div>@endforeach
                        <div class="hash">Empreinte sha256 : {{ $s['hash'] }}</div>
                    </td>
                    <td>@if ($s['drawing'])<img src="{{ $s['drawing'] }}" alt="Signature">@endif<div class="small">{{ $s['how'] }} {{ $s['how'] === 'Signé sur papier' ? '(noté le '.$s['at'].')' : 'le '.$s['at'] }}</div></td>
                </tr>
            @endforeach
            <tr><td><strong>{{ $visa['by'] }}</strong><br>Centre de formation</td><td>Visa d'ouverture</td><td><div class="small">Visé le {{ $visa['at'] }}</div></td></tr>
        </table>
    </section>
@endif
</body>
</html>
