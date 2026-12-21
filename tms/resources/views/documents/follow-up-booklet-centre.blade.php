{{--
    The follow-up booklet of a trainee (Sessions\Booklets\CentrePdf →
    Gotenberg): its cover, then one run of the parts of the template, on the shared layout of the training documents (head,
    header, parties, grid tables, signature boxes). Every value is escaped
    with {{ }}: never {!! !!} here. Self-contained: inline styles, logo and
    drawings as data URIs.
--}}
@include('documents.partials.training-head')
<style>
    .month { page-break-before: always; }
    .weeks td.week { width: 18%; font-weight: 700; }
    .weeks td.text { white-space: pre-line; width: 41%; }
    .signatures .state { margin-top: 6pt; }
    table.grid td.mark { width: 48pt; text-align: center; font-weight: 700; }
    table.grid tr.activity td { background: #f0f4f8; font-weight: 700; }
    table.grid tr.competence td { font-weight: 700; color: #52606d; }
    tr { page-break-inside: avoid; }
    .cover { page-break-after: always; text-align: center; padding-top: 60pt; }
    .cover .logo { max-height: 90pt; max-width: 260pt; }
    .cover h1 { font-size: 26pt; margin: 40pt 0 8pt; color: #102a43; }
    .cover .box { margin: 22pt auto; width: 80%; border: 1pt solid #102a43; padding: 12pt; text-align: left; }
    .cover .box div { margin: 4pt 0; }
    .cover .note { margin-top: 30pt; white-space: pre-line; }
    .logos { margin-top: 24pt; }
    .logos img { max-height: 45pt; max-width: 110pt; margin: 0 8pt; }
    .part { page-break-before: always; page-break-inside: auto; }
    .part h2, .prose h2 { font-size: 13pt; margin: 0 0 8pt; color: #102a43; }
    .first h2 { margin-top: 16pt; }
    .prose p { margin: 0 0 7pt; }
    .prose ul { margin: 0 0 7pt; padding-left: 16pt; }
    .prose img { max-width: 130pt; max-height: 45pt; display: block; }
</style>
@if ($first && $cover !== null)
    <section class="cover">
        @if ($company['logo'])
            <img class="logo" src="{{ $company['logo'] }}" alt="">
        @endif
        <h1>{{ $cover['cover_title'] ?? 'Livret de suivi' }}</h1>
        <div class="box">
            <div><strong>Stagiaire :</strong> {{ $trainee }}</div>
            <div><strong>Formation :</strong> {{ $header['training']['title'] ?? '' }}</div>
            @if ($header)<div><strong>Session :</strong> du {{ $header['contract']['starts_on'] }} au {{ $header['contract']['ends_on'] }}</div>@endif
            @if ($header['employer'] ?? null)<div><strong>Entreprise :</strong> {{ $header['employer']['label'] }}</div>@endif
            <div><strong>Centre de formation :</strong> {{ $company['name'] }}</div>
        </div>
        @if ($logos !== [])
            <div class="logos">
                @foreach ($logos as $logo)
                    <img src="{{ $logo }}" alt="">
                @endforeach
            </div>
        @endif
        @if ($cover['director_note'])
            <p class="note">{{ $cover['director_note'] }}</p>
        @endif
    </section>
@endif
@if ($first)
@include('documents.partials.training-header')

<div class="parties">
    <div>
        <div class="label">Stagiaire</div>
        <div class="name">{{ $trainee }}</div>
    </div>
    <div>
        <div class="label">Formation</div>
        @forelse ($sessions as $s)
            <div class="name">{{ $s['label'] }}</div>
            <div class="muted small">Du {{ $s['dates'] }}</div>
        @empty
            <div class="muted">-</div>
        @endforelse
    </div>
</div>
@endif

@foreach ($parts as $section)
@switch($section['type'])
@case('partners')
    <section class="{{ $first && $loop->first ? 'first ' : 'part' }}">
        <h2>{{ $section['title'] }}</h2>
        @foreach (array_filter([
            'Stagiaire' => $partners['trainee'],
            'Représentant légal' => $partners['legal'],
            'Entreprise' => $partners['employer'],
            'Centre de formation' => $partners['centre'],
        ], fn ($rows) => is_array($rows) && array_filter($rows, fn ($v) => $v !== null && $v !== '') !== []) as $who => $rows)
            <h3>{{ $who }}</h3>
            <table class="grid">
                <tbody>
                @foreach (array_filter($rows, fn ($v) => $v !== null && $v !== '') as $label => $value)
                    <tr><td style="width: 150pt;">{{ $label }}</td><td>{{ $value }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endforeach
    </section>
@break
@case('pathway')
    <section class="{{ $first && $loop->first ? 'first ' : 'part' }}">
        <h2>{{ $section['title'] }}</h2>
        @forelse ($pathway as $p)
            <h3>{{ $p['label'] }}</h3>
            <p class="muted small">Du {{ $p['dates'] }}@if ($p['hours']) · {{ $p['hours'] }} prévues pour le stagiaire @endif</p>
            @if ($p['modules'] !== [])
                <table class="grid">
                    <thead><tr><th>Module</th><th style="width: 70pt;">Durée</th><th style="width: 80pt;">Dispensé</th></tr></thead>
                    <tbody>
                    @foreach ($p['modules'] as $module)
                        <tr><td>{{ $module['title'] }}</td><td>{{ $module['hours'] ?? '' }}</td><td>{{ $module['dispensed'] ? 'Oui' : 'Non' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        @empty
            <p class="muted">Aucune session suivie.</p>
        @endforelse
    </section>
@break
@case('team')
    <section class="{{ $first && $loop->first ? 'first ' : 'part' }}">
        <h2>{{ $section['title'] }}</h2>
        <table class="grid">
            <thead><tr><th>Rôle</th><th>Nom</th><th>Téléphone</th><th>E-mail</th></tr></thead>
            <tbody>
            @foreach ($team as $member)
                <tr><td>{{ $member['role'] }}</td><td>{{ $member['name'] }}</td><td>{{ $member['phone'] ?? '' }}</td><td>{{ $member['email'] ?? '' }}</td></tr>
            @endforeach
            @foreach ($teachers as $teacher)
                <tr><td>Formateur{{ $teacher['modules'] === [] ? '' : ' ('.implode(', ', $teacher['modules']).')' }}</td><td>{{ $teacher['name'] }}</td><td></td><td></td></tr>
            @endforeach
            </tbody>
        </table>
    </section>
@break
@case('months')
<section class="{{ $first && $loop->first ? 'first ' : 'part' }}">
    <h2>{{ $section['title'] }}</h2>
    <div class="text">Chaque mois de formation au centre : les travaux réalisés par le stagiaire semaine par semaine, les observations du formateur, la signature du stagiaire et le visa du formateur. La grille de compétences (colonne centre) figure aussi dans ce livret.</div>
</section>

@foreach ($months as $m)
    {{-- The first month follows the introduction, unless that one follows the header. --}}
    <section class="{{ $loop->first && ! ($first && $loop->parent->first) ? '' : 'month' }}">
        <h2>{{ $m['label'] }} <span class="muted small">· {{ $m['hours'] }} au centre</span></h2>
        @include('documents.partials.journal-rows', ['journal' => $m['journal']])
        @php($typed = array_filter($weeks, fn ($label, $key) => trim(($m['entries'][$key] ?? '').($m['page']['observations'][$key] ?? '')) !== '', ARRAY_FILTER_USE_BOTH))
        {{-- The free texts by week, when there are some (or nothing else to show). --}}
        @if ($typed !== [] || ($m['journal']['rows'] === [] && $m['journal']['added'] === []))
        <table class="grid weeks">
            <thead><tr><th>Semaine</th><th>Travaux du stagiaire</th><th>Observations du formateur</th></tr></thead>
            <tbody>
            @foreach ($typed ?: $weeks as $key => $label)
                <tr>
                    <td class="week">{{ $label }}</td>
                    <td class="text">{{ $m['entries'][$key] ?? '' }}</td>
                    <td class="text">{{ $m['page']['observations'][$key] ?? '' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif

        <div class="signatures">
            <div>
                <div class="muted small">Signature du stagiaire</div>
                @if ($m['trainee_drawing'])
                    <img src="{{ $m['trainee_drawing'] }}" alt="">
                @endif
                <div class="state small">
                    @if ($m['trainee_signed_at'])
                        {{ $m['trainee_on_site'] ? 'Signé sur place' : 'Signé en ligne' }} le {{ $m['trainee_signed_at'] }}
                    @elseif ($m['trainee_paper'])
                        Signé sur papier
                    @endif
                </div>
            </div>
            <div>
                <div class="muted small">Visa du formateur</div>
                <div class="state small">
                    @if ($m['page']['visa'])
                        Visé le {{ $m['page']['visa']['at'] }}@if ($m['page']['visa']['by']) par {{ $m['page']['visa']['by'] }}@endif
                    @endif
                </div>
            </div>
        </div>
    </section>
@endforeach
@break
@case('grid')
    <section class="month">
        <h2>{{ $section['title'] }}</h2>
        <p class="muted small">A : acquis · ECA : en cours d'acquisition · NA : non acquis.</p>
        <table class="grid">
            <thead><tr><th>Compétences et savoir-faire</th><th class="num">Centre</th></tr></thead>
            <tbody>
            @foreach ($grid['types'] as $i => $type)
                <tr class="activity"><td colspan="2">Activité type {{ $i + 1 }} - {{ $type['title'] }}</td></tr>
                @foreach ($type['competences'] as $cp)
                    <tr class="competence"><td>{{ $cp['title'] }}</td><td class="mark">{{ $cp['centre'] ?? '' }}</td></tr>
                    @foreach ($cp['skills'] as $skill)
                        <tr><td>{{ $skill['title'] }}</td><td class="mark">{{ $skill['centre'] ?? '' }}</td></tr>
                    @endforeach
                @endforeach
            @endforeach
            </tbody>
        </table>
    </section>
@break
@default
    {{-- A text of the template, or a commitment --}}
    <section class="{{ $first && $loop->first ? 'first ' : 'part ' }}prose">
        <h2>{{ $section['title'] }}</h2>
        {{ $section['html'] }}
        @if (($section['signatures'] ?? []) !== [])
            <table class="grid">
                @foreach ($section['signatures'] as $s)
                    <tr>
                        <td>{{ $s['label'] }} : {{ $s['name'] }}@if ($s['title']), {{ $s['title'] }}@endif<br>Lu et approuvé. {{ $s['how'] }} le {{ $s['at'] }}</td>
                        <td>@if ($s['drawing'])<img src="{{ $s['drawing'] }}" alt="Signature">@endif</td>
                    </tr>
                @endforeach
            </table>
        @endif
    </section>
@endswitch
@endforeach
</body>
</html>
