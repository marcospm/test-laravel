@if (! empty($snap['ranking']))
@php
    $anioS = (int) ($snap['anio'] ?? 0);
    $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras((float) $h);
    $ranking = collect($snap['ranking']);
    $primeroSnap = $ranking->first(fn ($r) => ! empty($r['elegible'])) ?: $ranking->first();
    $asignadosSnap = $ranking->filter(fn ($r) => ($r['estado'] ?? '') === 'asignado')->values();
    $como = fn ($r) => (object) [
        'id' => $r['policiaId'] ?? 0,
        'numero_interno' => $r['numeroInterno'] ?? '',
        'fecha_antiguedad' => $r['antiguedad'] ?? null,
        'en_practicas' => ! empty($r['enPracticas']),
    ];
    $statsSnap = $ranking->mapWithKeys(fn ($r) => [(int) ($r['policiaId'] ?? 0) => ['total' => (float) ($r['totalCoberturas'] ?? 0)]])->all();
    $elegSnap = $ranking->filter(fn ($r) => ! empty($r['elegible']))->values();
@endphp
<div class="card mb-4"><div class="card-body">
    <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Prioridad al cubrir ({{ $snap['anio'] ?? '' }})</h2>
    <p class="text-muted" style="margin:0 0 0.5rem">Ranking congelado el {{ isset($snap['cerradoEn']) ? (new DateTimeImmutable($snap['cerradoEn']))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') : '—' }}. Horas de {{ $anioS }} tal como estaban entonces.</p>
    @if ($puedeAsignar ?? false)
        <p class="extra-prioridad-resumen extra-prioridad-resumen-historico">
            @if ($asignadosSnap->count() === 1 && $primeroSnap)
                Se asignó a Nº {{ $asignadosSnap[0]['numeroInterno'] ?? '—' }}
                con {{ $fmt($asignadosSnap[0]['totalCoberturas'] ?? 0) }} h
                (extra {{ $fmt($asignadosSnap[0]['extra'] ?? 0) }} · otro mun. {{ $fmt($asignadosSnap[0]['mun'] ?? 0) }} · prol. {{ $fmt($asignadosSnap[0]['prol'] ?? 0) }} · esp. {{ $fmt($asignadosSnap[0]['esp'] ?? 0) }}).
                @if ((int) ($asignadosSnap[0]['policiaId'] ?? 0) === (int) ($primeroSnap['policiaId'] ?? -1))
                    Le correspondía por prioridad entre los inscritos.
                @else
                    Entre los inscritos la prioridad era de Nº {{ $primeroSnap['numeroInterno'] ?? '—' }} ({{ $fmt($primeroSnap['totalCoberturas'] ?? 0) }} h).
                @endif
            @elseif ($primeroSnap)
                Al cerrarse, la prioridad correspondía a Nº {{ $primeroSnap['numeroInterno'] ?? '—' }} con {{ $fmt($primeroSnap['totalCoberturas'] ?? 0) }} h.
            @endif
        </p>
    @endif
    <table class="table table-stack-mobile">
        <thead><tr><th>#</th><th>Agente</th><th>Horas</th><th>Antigüedad</th>@if ($puedeAsignar ?? false)<th>Por qué</th>@endif<th>Situación</th></tr></thead>
        <tbody>
        @foreach ($ranking as $n => $r)
            @php
                $pos = ! empty($r['elegible']) ? $elegSnap->search(fn ($x) => (int) ($x['policiaId'] ?? 0) === (int) ($r['policiaId'] ?? 0)) : false;
                $delante = is_int($pos) && $pos > 0 ? $como($elegSnap[$pos - 1]) : null;
                $esPrimero = $primeroSnap && (int) ($r['policiaId'] ?? 0) === (int) ($primeroSnap['policiaId'] ?? -1);
            @endphp
            <tr @class(['extra-prioridad-primero' => $esPrimero && ! empty($r['elegible'])])>
                <td data-label="#">{{ $n + 1 }}</td>
                <td data-label="Agente">Nº {{ $r['numeroInterno'] ?? '—' }} {{ $r['nombre'] ?? '' }}</td>
                <td data-label="Horas">
                    <strong>{{ $fmt($r['totalCoberturas'] ?? 0) }} h</strong>
                    <div class="extra-prioridad-detalle">extra {{ $fmt($r['extra'] ?? 0) }} h · otro mun. {{ $fmt($r['mun'] ?? 0) }} h · prol. {{ $fmt($r['prol'] ?? 0) }} h · esp. {{ $fmt($r['esp'] ?? 0) }} h</div>
                </td>
                <td data-label="Antigüedad">{{ ! empty($r['antiguedad']) ? \App\Support\Fechas::corta($r['antiguedad']) : '—' }}{{ ! empty($r['enPracticas']) ? ' · prácticas' : '' }}</td>
                @if ($puedeAsignar ?? false)
                    <td data-label="Por qué">
                        @if (! empty($r['elegible']))
                            {{ \App\Support\Prioridad::motivoFrenteA($delante, $como($r), $statsSnap, $anioS) }}
                        @else
                            <div class="extra-prioridad-no-cuenta">{{ $r['motivoNoElegible'] ?? 'No elegible' }}</div>
                        @endif
                    </td>
                @endif
                <td data-label="Situación">
                    @if (($r['estado'] ?? '') === 'asignado')<span class="badge badge-success">Asignado</span>
                    @elseif (empty($r['elegible']))<span class="badge badge-secondary">No elegible</span>
                    @elseif ($esPrimero)<span class="badge badge-success">Le tocaba</span>
                    @else<span class="badge badge-warning">Apuntado</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>
@endif
