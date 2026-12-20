{{-- The complete séances of a month (MonthJournal::complete), then those added after the trainee's signature. Escaped, never raw. --}}
@foreach (['rows' => null, 'added' => 'Ajouté après la signature'] as $part => $heading)
    @if (($journal[$part] ?? []) !== [])
        @if ($heading)<h3>{{ $heading }}</h3>@endif
        <table class="grid">
            <thead><tr><th style="width: 16%;">Date</th><th style="width: 18%;">Module</th><th>Travail réalisé</th><th style="width: 28%;">Observation du formateur</th></tr></thead>
            <tbody>
            @foreach ($journal[$part] as $row)
                <tr>
                    <td>{{ \Carbon\CarbonImmutable::parse($row['date'])->format('d/m/Y') }}<br>{{ $row['start'] }}–{{ $row['end'] }}</td>
                    <td>{{ $row['module'] }}</td>
                    <td style="white-space: pre-line;">{{ $row['status'] === 'absent' ? 'Absent' : $row['work'] }}</td>
                    <td style="white-space: pre-line;">{{ $row['observation'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endforeach
