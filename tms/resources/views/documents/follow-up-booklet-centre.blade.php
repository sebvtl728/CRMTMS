{{--
    Centre part of the follow-up booklet (Sessions\Booklets\CentrePdf →
    Gotenberg). Every value is escaped with {{ }}: never {!! !!} here.
    Self-contained: inline styles, system fonts, logo and drawings as data URIs.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Livret de suivi {{ $trainee }}</title>
    <style>
        @page { size: A4; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #1f2933; }
        .page { page-break-before: always; }
        .page:first-child { page-break-before: auto; }
        h1 { font-size: 20pt; margin: 0 0 6pt; }
        h2 { font-size: 13pt; margin: 0 0 8pt; color: #102a43; border-bottom: 1pt solid #102a43; padding-bottom: 3pt; }
        .muted { color: #52606d; }
        .logo { max-height: 60pt; max-width: 200pt; }
        table { width: 99.5%; border-collapse: collapse; }
        td, th { border: 0.6pt solid #9aa5b1; padding: 3pt 5pt; vertical-align: top; text-align: left; }
        th { background: #e4e7eb; }
        td.k { width: 26%; color: #52606d; }
        td.text { white-space: pre-line; }
        td.mark { width: 40pt; text-align: center; }
        tr { page-break-inside: avoid; }
        .drawing { max-width: 160pt; max-height: 50pt; display: block; }
        .at { background: #102a43; color: #fff; font-weight: 700; }
        .cp { background: #e4e7eb; font-weight: 700; }
    </style>
</head>
<body>
    <section class="page">
        @if ($company && $company['logo'])
            <img class="logo" src="{{ $company['logo'] }}" alt="">
        @endif
        <h1>Livret de suivi - partie centre</h1>
        <p><strong>{{ $trainee }}</strong>@if ($company) <span class="muted"> - {{ $company['name'] }}</span>@endif</p>
    </section>

    @foreach ($months as $m)
        <section class="page">
            <h2>{{ $m['label'] }}</h2>
            <p class="muted">Heures au centre : {{ $m['hours'] }}</p>
            <table>
                @foreach ($weeks as $key => $label)
                    <tr>
                        <td class="k">{{ $label }} - travaux du stagiaire</td>
                        <td class="text">{{ $m['entries'][$key] ?? '' }}</td>
                    </tr>
                    <tr>
                        <td class="k">{{ $label }} - observations du formateur</td>
                        <td class="text">{{ $m['page']['observations'][$key] ?? '' }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td class="k">Signature du stagiaire</td>
                    <td>
                        @if ($m['trainee_drawing'])
                            <img class="drawing" src="{{ $m['trainee_drawing'] }}" alt="">
                        @endif
                        @if ($m['trainee_signed_at'])
                            Signé en ligne le {{ $m['trainee_signed_at'] }}
                        @elseif ($m['trainee_paper'])
                            Signé sur papier
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="k">Visa du formateur</td>
                    <td>
                        @if ($m['page']['visa'])
                            Visé le {{ $m['page']['visa']['at'] }}@if ($m['page']['visa']['by']) par {{ $m['page']['visa']['by'] }}@endif
                        @endif
                    </td>
                </tr>
            </table>
        </section>
    @endforeach

    @if (count($grid['types']) > 0)
        <section class="page">
            <h2>Grille de compétences - centre</h2>
            <p class="muted">A : acquis - ECA : en cours d'acquisition - NA : non acquis.</p>
            <table>
                @foreach ($grid['types'] as $i => $type)
                    <tr><td class="at" colspan="2">Activité type {{ $i + 1 }} - {{ $type['title'] }}</td></tr>
                    @foreach ($type['competences'] as $cp)
                        <tr><td class="cp" colspan="2">{{ $cp['title'] }}</td></tr>
                        @foreach ($cp['skills'] as $skill)
                            <tr>
                                <td>{{ $skill['title'] }}</td>
                                <td class="mark">{{ $skill['centre'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                @endforeach
            </table>
        </section>
    @endif
</body>
</html>
