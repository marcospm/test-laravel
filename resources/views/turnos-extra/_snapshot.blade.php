@if (! empty($snap['ranking']))
<div class="card mb-4"><div class="card-body">
    <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Prioridad al cubrir ({{ $snap['anio'] ?? '' }})</h2>
    <p class="text-muted" style="margin:0 0 0.5rem">Ranking congelado el {{ isset($snap['cerradoEn']) ? (new DateTimeImmutable($snap['cerradoEn']))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') : '—' }}.</p>
    <table class="table table-stack-mobile">
        <thead><tr><th>#</th><th>Agente</th><th>Horas</th><th>Antigüedad</th><th>Situación</th></tr></thead>
        <tbody>
        @foreach ($snap['ranking'] as $n => $r)
            <tr>
                <td data-label="#">{{ $n + 1 }}</td>
                <td data-label="Agente">Nº {{ $r['numeroInterno'] ?? '—' }} {{ $r['nombre'] ?? '' }}</td>
                <td data-label="Horas">{{ \App\Support\Prioridad::formatoHoras((float) ($r['totalCoberturas'] ?? 0)) }} h</td>
                <td data-label="Antigüedad">{{ ! empty($r['antiguedad']) ? \App\Support\Fechas::corta($r['antiguedad']) : '—' }}{{ ! empty($r['enPracticas']) ? ' · prácticas' : '' }}</td>
                <td data-label="Situación">
                    @if (($r['estado'] ?? '') === 'asignado')<span class="badge badge-success">Asignado</span>
                    @elseif (empty($r['elegible']))<span class="badge badge-secondary">{{ $r['motivoNoElegible'] ?? 'No elegible' }}</span>
                    @else<span class="badge badge-warning">Apuntado</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>
@endif
