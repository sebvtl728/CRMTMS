{{--
    Apprenticeship booklet (Sessions\Booklets\CompanyPdf → Gotenberg), one
    run of parts of its template between two annexes ($parts, in their order;
    the cover and the summary open the first run). An archive, not a form: only what was typed, never a blank
    line or signature box to fill by hand; each signature says how it was
    given (online, on site, on paper) or that it is missing. Every value is
    escaped with {{ }} (the texts of the template by BookletText): never
    {!! !!} here. Self-contained: inline styles,
    system fonts, logo as a data URI.
--}}
@php
    // The rows of a table that have a value (nothing left blank to fill by hand).
    $filled = fn (array $rows) => array_filter($rows, fn ($value) => is_string($value) && trim($value) !== '');
    $weeks = ['w1' => 'Semaine 1', 'w2' => 'Semaine 2', 'w3' => 'Semaine 3', 'w45' => 'Semaine 4-5'];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Livret d'apprentissage {{ $apprentice['name'] }}</title>
    <style>
        @page { size: A4; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #1f2933; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .page { page-break-before: always; }
        .page:first-child { page-break-before: auto; }
        h1 { font-size: 22pt; margin: 0 0 6pt; letter-spacing: 1pt; }
        h2 { font-size: 13pt; margin: 0 0 8pt; color: #102a43; border-bottom: 1pt solid #102a43; padding-bottom: 3pt; }
        h3 { font-size: 10.5pt; margin: 12pt 0 4pt; color: #102a43; }
        .muted { color: #52606d; }
        .small { font-size: 8pt; }
        /* 99.5 %: a 100 % table loses its right border at the edge of the page. */
        table { width: 99.5%; border-collapse: collapse; }
        thead { display: table-header-group; }
        td, th { border: 0.6pt solid #9aa5b1; padding: 3pt 5pt; vertical-align: top; text-align: left; }
        th { background: #e4e7eb; font-weight: 700; }
        td.k { width: 34%; color: #52606d; }
        .cover { text-align: center; padding-top: 60pt; }
        .cover img { max-height: 70pt; max-width: 220pt; }
        .cover .logos { margin-top: 22pt; }
        .cover .logos img { max-height: 45pt; max-width: 120pt; margin: 0 8pt; vertical-align: middle; }
        .prose p { margin: 0 0 7pt; }
        .prose ul { margin: 0 0 7pt; padding-left: 16pt; }
        .cover .box { margin: 22pt auto; width: 80%; border: 1pt solid #102a43; padding: 12pt; text-align: left; }
        .cover .box div { margin: 4pt 0; }
        .grid td.mark { width: 22pt; text-align: center; }
        td.text { white-space: pre-line; vertical-align: top; font-size: 9pt; }
        td.sig { vertical-align: top; }
        td.sig img { max-width: 100%; max-height: 40pt; display: block; }
        .grid tr { page-break-inside: avoid; }
        .at { background: #102a43; color: #fff; font-weight: 700; }
        .cp { background: #e4e7eb; font-weight: 700; }
        .check { display: inline-block; width: 9pt; height: 9pt; border: 0.8pt solid #1f2933; text-align: center; line-height: 8pt; font-size: 8pt; }
    </style>
</head>
<body>
@if ($cover)
    {{-- Cover --}}
    <section class="page cover">
        @if ($company && $company['logo'])
            <img src="{{ $company['logo'] }}" alt="">
        @endif
        <h1>{{ $cover_title ?? "LIVRET D'APPRENTISSAGE" }}</h1>
        <div class="muted">Centre de formation / apprenti.e / entreprise</div>
        <div class="box">
            <div><strong>Entreprise :</strong> {{ $employer['label'] ?? '' }}</div>
            <div><strong>Apprenti.e :</strong> {{ $apprentice['first_name'] ?? '' }} {{ $apprentice['last_name'] ?? '' }}</div>
            <div><strong>Période du contrat :</strong> du {{ $contract['starts_on'] }} au {{ $contract['ends_on'] }}</div>
            <div><strong>Métier / diplôme / certification visé :</strong> {{ $training['title'] }}{{ $training['rncp_code'] ? ' ('.$training['rncp_code'].')' : '' }}</div>
        </div>
        @if ($company)
            <div class="small muted">{{ $company['name'] }} - {{ $company['address'] }}{{ $company['phone'] ? ' - '.$company['phone'] : '' }}{{ $company['email'] ? ' - '.$company['email'] : '' }}</div>
            @if ($company['siret'] || $company['nda'])
                <div class="small muted">{{ $company['siret'] ? 'SIRET '.$company['siret'] : '' }}{{ $company['nda'] ? ' - Déclaration d\'activité n° '.$company['nda'] : '' }}</div>
            @endif
        @endif
        @if ($logos !== [])
            <div class="logos">
                @foreach ($logos as $logo)
                    <img src="{{ $logo }}" alt="">
                @endforeach
            </div>
        @endif
        @if ($director_note)
            <p style="margin-top: 30pt; white-space: pre-line;">{{ $director_note }}</p>
        @endif
    </section>

    @if ($summary !== [])
        <section class="page">
            <h2>Sommaire</h2>
            <ol>
                @foreach ($summary as $title)
                    <li>{{ $title }}</li>
                @endforeach
            </ol>
        </section>
    @endif
@endif

@foreach ($parts as $section)
    @switch($section['type'])
    @case('partners')
    {{-- Partners --}}
    <section class="page">
        <h2>{{ $section['title'] }}</h2>
        <h3>Apprenti.e</h3>
        <table>
            @foreach ($filled([
                'Nom' => $apprentice['last_name'] ?? null, 'Prénom(s)' => $apprentice['first_name'] ?? null,
                'Né(e) le' => $apprentice['birth_date'] ?? null, 'Adresse' => $apprentice['address'] ?? null,
                'Téléphone' => $apprentice['phone'] ?? null, 'E-mail' => $apprentice['email'] ?? null,
                'Contrat' => $contract['type'].' du '.$contract['starts_on'].' au '.$contract['ends_on'],
            ]) as $label => $value)
                <tr><td class="k">{{ $label }}</td><td>{{ $value }}</td></tr>
            @endforeach
        </table>

        @php
            $legalRows = $filled([
                'Nom' => $legal['last_name'] ?? null, 'Prénom' => $legal['first_name'] ?? null, 'Lien avec l\'apprenti.e' => $legal['relationship'] ?? null,
                'Téléphone' => $legal['phone'] ?? null, 'E-mail' => $legal['email'] ?? null,
            ]);
        @endphp
        @if ($legalRows !== [])
            <h3>Parent ou représentant légal</h3>
            <table>
                @foreach ($legalRows as $label => $value)
                    <tr><td class="k">{{ $label }}</td><td>{{ $value }}</td></tr>
                @endforeach
            </table>
        @endif

        <h3>Employeur</h3>
        <table>
            @foreach ($filled([
                'Raison sociale' => $employer['label'] ?? null, 'Activité principale' => $employer['sector'] ?? null,
                'Adresse' => $employer['address'] ?? null, 'Téléphone' => $employer['phone'] ?? null, 'E-mail' => $employer['email'] ?? null,
                'Maître d\'apprentissage' => $tutor['label'] ?? null, 'Téléphone du maître d\'apprentissage' => $tutor['phone'] ?? null,
                'E-mail du maître d\'apprentissage' => $tutor['email'] ?? null, 'OPCO' => $opco ?? null,
            ]) as $label => $value)
                <tr><td class="k">{{ $label }}</td><td>{{ $value }}</td></tr>
            @endforeach
        </table>

        <h3>Centre de formation</h3>
        <table>
            @foreach ($filled([
                'Raison sociale' => $company['name'] ?? null, 'Adresse' => $company['address'] ?? null,
                'Téléphone' => $company['phone'] ?? null, 'E-mail' => $company['email'] ?? null,
            ]) as $label => $value)
                <tr><td class="k">{{ $label }}</td><td>{{ $value }}</td></tr>
            @endforeach
        </table>
    </section>

    @break

    @case('team')
    {{-- Team --}}
    <section class="page">
        <h2>{{ $section['title'] }}</h2>
        @if ($team !== [])
            <table>
                <tr><th>Rôle</th><th>Nom</th><th>Téléphone</th><th>E-mail</th></tr>
                @foreach ($team as $member)
                    <tr><td>{{ $member['role'] }}</td><td>{{ $member['name'] }}</td><td>{{ $member['phone'] ?? '' }}</td><td>{{ $member['email'] ?? '' }}</td></tr>
                @endforeach
            </table>
        @endif
        <h3>Formateurs et domaines</h3>
        @if ($schedule !== null && $schedule['teachers'] !== [])
            <table>
                <tr><th>Formateur.trice</th><th>Domaine(s)</th></tr>
                @foreach ($schedule['teachers'] as $trainer)
                    <tr><td>{{ $trainer['name'] }}</td><td>{{ implode(', ', $trainer['modules']) }}</td></tr>
                @endforeach
            </table>
        @else
            <p class="muted">Les formateurs apparaîtront une fois les séances de la session planifiées.</p>
        @endif
    </section>

    @break

    @case('pathway')
    {{-- Individual pathway --}}
    <section class="page">
        <h2>{{ $section['title'] }}</h2>
        <table>
            <tr><td class="k">Apprenti.e</td><td>{{ $apprentice['first_name'] ?? '' }} {{ $apprentice['last_name'] ?? '' }}</td></tr>
            <tr><td class="k">Formation</td><td>{{ $training['title'] }}</td></tr>
            <tr><td class="k">Début du parcours</td><td>{{ $contract['starts_on'] }}</td></tr>
            <tr><td class="k">Fin du parcours</td><td>{{ $contract['ends_on'] }}</td></tr>
            @if ($schedule !== null)
                <tr><td class="k">Session</td><td>{{ $schedule['session'] }}</td></tr>
                <tr><td class="k">Durée en centre (séances prévues)</td><td>{{ $schedule['centre_hours'] ?? '0' }} h</td></tr>
            @endif
        </table>
        @if ($modules !== [])
            <h3>Modules</h3>
            <table>
                <tr><th>Module / compétence professionnelle</th><th style="width: 70pt;">Durée</th><th style="width: 80pt;">Dispensé</th></tr>
                @php
                    // By family, in the order of the first module of each; no family anywhere: no heading.
                    $families = collect($modules)->groupBy(fn ($m) => $m['family'] ?? '');
                @endphp
                @foreach ($families as $family => $familyModules)
                @if ($families->count() > 1 || $family !== '')
                    <tr><td colspan="3" class="cp">{{ $family !== '' ? $family : 'Autres modules' }}</td></tr>
                @endif
                @foreach ($familyModules as $module)
                    <tr>
                        <td>{{ $module['title'] }}</td>
                        <td>{{ $module['hours'] !== null ? $module['hours'].' h' : '' }}</td>
                        <td>{{ $module['dispensed'] ? 'Oui' : 'Non' }}</td>
                    </tr>
                @endforeach
                @endforeach
            </table>
        @endif
    </section>

    @break

    @case('planning')
    {{-- Planning --}}
    <section class="page">
        <h2>{{ $section['title'] }}</h2>
        <table>
            <tr><th>Mois</th><th>Centre de formation</th><th>Entreprise</th></tr>
            @foreach ($months as $month)
                <tr>
                    <td>{{ $month['label'] }}</td>
                    <td>{{ $month['centre_hours'] !== null ? $month['centre_hours'].' h' : '' }}</td>
                    <td>Oui</td>
                </tr>
            @endforeach
        </table>
        @if ($schedule !== null && $schedule['placements'] !== [])
            <h3>Périodes en entreprise</h3>
            <table>
                <tr><th>Période</th><th>Du</th><th>Au</th><th>Entreprise</th></tr>
                @foreach ($schedule['placements'] as $placement)
                    <tr><td>{{ $placement['label'] }}</td><td>{{ $placement['from'] }}</td><td>{{ $placement['to'] }}</td><td>{{ $placement['host'] ?? '' }}</td></tr>
                @endforeach
            </table>
        @endif
    </section>
    @break

    @case('months')
    {{-- Monthly follow-up pages (filled with the online follow-up, part B) --}}
    @foreach ($months as $month)
        @foreach ($month['places'] as $place)
            @php
                $where = $place === 'company' ? 'entreprise' : 'centre';
                $page = $month['pages'][$place];
            @endphp
            <section class="page">
                <h2>{{ $section['title'] }} - {{ $month['label'] }}</h2>
                <h3>Travaux effectués {{ $where === 'entreprise' ? 'en entreprise' : 'en centre de formation' }}</h3>
                <p class="small muted">
                    Ce que l'apprenti.e a décrit (activités, travaux réalisés, responsabilités confiées, initiatives prises)
                    et les observations du {{ $where === 'entreprise' ? 'tuteur ou de la tutrice' : 'formateur ou de la formatrice' }}, saisis dans le livret en ligne.
                </p>
                @php
                    $typed = array_filter($weeks, fn ($label, $week) => trim((string) ($page['entries'][$week] ?? '')) !== ''
                        || trim((string) ($page['observations'][$week] ?? '')) !== '', ARRAY_FILTER_USE_BOTH);
                    $boxes = array_filter(['Apprenti.e' => $page['apprentice'], 'Représentant légal' => $page['legal'] ?? null, 'Tuteur.trice' => $page['tutor']]);
                @endphp
                @isset($page['journal'])
                    @include('documents.partials.journal-rows', ['journal' => $page['journal']])
                @endisset
                @if ($typed === [] && ($page['journal']['rows'] ?? []) === [] && ($page['journal']['added'] ?? []) === [])
                    <p class="muted">Rien n'a été saisi pour ce mois.</p>
                @elseif ($typed !== [])
                    <table>
                        <tr><th style="width: 70pt;"></th><th>Apprenti.e</th><th>Observations du {{ $where === 'entreprise' ? 'tuteur' : 'formateur' }}</th></tr>
                        @foreach ($typed as $week => $weekLabel)
                            <tr>
                                <td>{{ $weekLabel }}</td>
                                <td class="text">{{ $page['entries'][$week] ?? '' }}</td>
                                <td class="text">{{ $page['observations'][$week] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
                <h3>Signatures</h3>
                <table>
                    <tr>
                        @foreach ($boxes as $who => $sig)
                            <th>{{ $who }}</th>
                        @endforeach
                        <th>Formateur.trice</th>
                    </tr>
                    <tr>
                        @foreach ($boxes as $sig)
                            <td class="sig">
                                @if ($sig['status'] === 'signed')
                                    @if ($sig['drawing'])<img src="{{ $sig['drawing'] }}" alt="Signature">@endif
                                    <div class="small">{{ ($sig['on_site'] ?? false) ? 'Signé sur place' : 'Signé en ligne' }} le {{ $sig['at'] }}@if ($sig['name']) par {{ $sig['name'] }}@endif</div>
                                @elseif ($sig['status'] === 'paper')
                                    <div class="small">Signé sur papier</div>
                                @else
                                    <div class="small muted">Non signée</div>
                                @endif
                            </td>
                        @endforeach
                        <td class="sig">
                            @if ($page['visa'])
                                <div class="small">Visé par {{ $page['visa']['by'] ?? '' }} le {{ $page['visa']['at'] }}</div>
                            @else
                                <div class="small muted">Non visé</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </section>
        @endforeach
    @endforeach

    @break

    @case('grid')
    {{-- Competence grids --}}
    @if ($grid !== [])
        <section class="page">
            <h2>{{ $section['title'] }} - {{ $training['title'] }}</h2>
            <p class="small muted">A : acquis - ECA : en cours d'acquisition - NA : non acquis</p>
            <table class="grid">
                <thead>
                    <tr><th></th><th colspan="3" style="text-align: center;">Centre de formation</th><th colspan="3" style="text-align: center;">Entreprise</th></tr>
                    <tr><th></th><th>A</th><th>ECA</th><th>NA</th><th>A</th><th>ECA</th><th>NA</th></tr>
                </thead>
                @foreach ($grid as $i => $activity)
                    <tr><td colspan="7" class="at">Activité type {{ $i + 1 }} - {{ $activity['title'] }}</td></tr>
                    @foreach ($activity['competences'] as $competence)
                        <tr>
                            <td class="cp">{{ $competence['title'] }}</td>
                            @foreach (['A', 'ECA', 'NA'] as $level)
                                <td class="mark">{{ ($competence['centre'] ?? null) === $level ? 'X' : '' }}</td>
                            @endforeach
                            <td colspan="3"></td>
                        </tr>
                        @foreach ($competence['skills'] as $skill)
                            <tr>
                                <td>{{ $skill['title'] }}</td>
                                @foreach (['centre', 'company'] as $side)
                                    @foreach (['A', 'ECA', 'NA'] as $level)
                                        <td class="mark">{{ $skill[$side] === $level ? 'X' : '' }}</td>
                                    @endforeach
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                @endforeach
            </table>
        </section>
    @endif

    @break

    @case('visits')
    {{-- Company visits --}}
    <section class="page">
        <h2>{{ $section['title'] }}</h2>
        <table>
            <tr><td class="k">Apprenti.e</td><td>{{ $apprentice['first_name'] ?? '' }} {{ $apprentice['last_name'] ?? '' }}</td></tr>
            <tr><td class="k">Entreprise</td><td>{{ $employer['label'] ?? '' }}</td></tr>
            <tr><td class="k">Formation</td><td>{{ $training['title'] }}</td></tr>
        </table>
        <h3>Visites</h3>
        @if ($visits === [])
            <p class="muted">Aucune visite enregistrée.</p>
        @else
            <table>
                <tr><th style="width: 60pt;">Date</th><th>Points abordés</th><th>Formateur.trice</th><th>Tuteur.trice</th><th>Apprenti.e</th></tr>
                @foreach ($visits as $visit)
                    <tr>
                        <td>{{ $visit['visited_on'] }}</td>
                        <td class="text">{{ $visit['points'] }}</td>
                        <td>{{ $visit['trainer'] ?? '' }}</td>
                        @foreach (['tutor', 'trainee'] as $signer)
                            <td class="sig">
                                @if (($visit[$signer] ?? null) !== null)
                                    @if ($visit[$signer]['drawing'])<img src="{{ $visit[$signer]['drawing'] }}" alt="Signature">@endif
                                    <div class="small">Signé sur place le {{ $visit[$signer]['at'] }}@if ($visit[$signer]['name']) par {{ $visit[$signer]['name'] }}@endif</div>
                                @else
                                    <div class="small muted">Non signée</div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        @endif
    </section>
    @break

    @default
    {{-- A text of the template, or a commitment --}}
    <section class="page prose">
        <h2>{{ $section['title'] }}</h2>
        {{ $section['html'] }}
        @if (($section['signatures'] ?? []) !== [])
            <table>
                @foreach ($section['signatures'] as $s)
                    <tr>
                        <td>{{ $s['label'] }} : {{ $s['name'] }}@if ($s['title']), {{ $s['title'] }}@endif<br>Lu et approuvé. {{ $s['how'] }} le {{ $s['at'] }}</td>
                        <td>@if ($s['drawing'])<img src="{{ $s['drawing'] }}" alt="Signature" style="max-width: 130pt; max-height: 45pt;">@endif</td>
                    </tr>
                @endforeach
            </table>
        @endif
    </section>
    @endswitch
@endforeach
</body>
</html>
