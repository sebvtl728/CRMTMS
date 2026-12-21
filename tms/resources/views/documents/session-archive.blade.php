{{--
    Summary of the archive of a session (Sessions\Archive\SessionArchiveBuilder
    → Gotenberg). Every value is escaped with {{ }}: never {!! !!} here.
    Self-contained: inline styles, no external resource.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Archive de la session</title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #1f2933; margin: 0; }
        h1 { font-size: 17pt; margin: 0 0 4pt; }
        h2 { font-size: 12.5pt; margin: 16pt 0 6pt; border-bottom: 0.75pt solid #9aa5b1; padding-bottom: 2pt; }
        .muted { color: #52606d; }
        .notice { border: 0.75pt solid #e0b252; background: #fff8e6; padding: 5pt 7pt; margin: 8pt 0; font-size: 8.5pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; vertical-align: top; padding: 3pt 6pt 3pt 0; border-bottom: 0.5pt solid #cbd2d9; }
        tr { page-break-inside: avoid; }
        .family { border-bottom: 0.5pt solid #cbd2d9; padding: 6pt 0; }
        .head { display: flex; justify-content: space-between; gap: 12pt; page-break-after: avoid; }
        .title { font-weight: 700; }
        ul { margin: 3pt 0 0 14pt; padding: 0; }
        li { margin: 1pt 0; }
        .present { color: #2f7d32; } .partial, .missing, .error { color: #b54708; } .na, .hidden, .outside { color: #52606d; }
    </style>
</head>
<body>
    @php($todo = array_filter($families, fn ($f) => in_array($f['state'], ['missing', 'partial', 'hidden', 'outside'], true)))
    <h1>Archive de la session</h1>
    <div>{{ $session }}</div>
    <div>{{ $organisme }}</div>
    <div class="muted">Préparée le {{ $date }}</div>
    <div class="notice">
        Cette archive rassemble les pièces présentes dans Octopus-ERP à cette date. Elle aide à préparer un audit ; elle ne vaut pas avis de conformité.
        Numéros d'indicateurs : {{ $source }}.
    </div>

    <h2>Ce qui manque</h2>
    @if ($todo === [])
        <p>Aucune pièce manquante parmi celles qu'Octopus-ERP suit.</p>
    @else
        <ul>
            @foreach ($todo as $f)
                <li><strong>{{ $f['title'] }}</strong> - <span class="{{ $f['state'] }}">{{ $f['state_label'] }}</span> : {{ $f['text'] }}</li>
            @endforeach
        </ul>
    @endif

    <h2>Stagiaires</h2>
    @if ($trainees === [])
        <p>Aucun stagiaire inscrit.</p>
    @else
        <table>
            <thead><tr><th>Stagiaire</th>@if ($with_hours)<th>Heures prévues</th><th>Heures réalisées</th>@endif<th>Sortie anticipée</th></tr></thead>
            <tbody>
                @foreach ($trainees as $t)
                    <tr><td>{{ $t['name'] }}</td>@if ($with_hours)<td>{{ $t['planned'] ?? '-' }}</td><td>{{ $t['realised'] ?? '-' }}</td>@endif<td>{{ $t['left_on'] ?? '-' }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @unless ($with_hours)<p class="muted">Heures non visibles avec les droits de la personne qui a préparé l'archive.</p>@endunless
    @endif

    <h2>Formateurs</h2>
    @if ($trainers === [])
        <p>Aucun formateur au planning.</p>
    @else
        <ul>@foreach ($trainers as $name)<li>{{ $name }}</li>@endforeach</ul>
    @endif

    <h2>Pièces</h2>
    @foreach ($families as $f)
        <div class="family">
            <div class="head"><span class="title">{{ $f['title'] }}</span><span class="{{ $f['state'] }}">{{ $f['state_label'] }}</span></div>
            <div>{{ $f['text'] }}</div>
            <div class="muted">@if ($f['indicators'] === [])Justificatif pour le financeur, sans indicateur @else{{ count($f['indicators']) > 1 ? 'Indicateurs' : 'Indicateur' }} {{ implode(' ; ', $f['indicators']) }}@endif</div>
            @if ($f['left_out'])<div class="muted">Justificatifs non joints : données personnelles sensibles, à joindre sur demande.</div>@endif
            @if ($f['files'] !== [])
                <div class="muted">Dossier {{ $f['folder'] }}</div>
                <ul>
                    @foreach ($f['files'] as $file)
                        <li>{{ $file['name'] }} @if ($file['error'])<span class="error">- {{ $file['error'] }}, absent de l'archive</span>@else<span class="muted">- {{ $file['origin'] }}</span>@endif</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
</body>
</html>
