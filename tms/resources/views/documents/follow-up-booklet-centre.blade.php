{{--
    Centre part of the follow-up booklet (Sessions\Booklets\CentrePdf →
    Gotenberg), on the shared layout of the training documents (head,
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
</style>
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

<section>
    <h2>Partie centre de formation</h2>
    <div class="text">Chaque mois de formation au centre : les travaux réalisés par le stagiaire semaine par semaine, les observations du formateur, la signature du stagiaire et le visa du formateur. La grille de compétences (colonne centre) figure en fin de livret.</div>
</section>

@foreach ($months as $m)
    <section class="month">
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

@if (count($grid['types']) > 0)
    <section class="month">
        <h2>Grille de compétences - centre</h2>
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
@endif
</body>
</html>
