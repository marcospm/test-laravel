@php $badge = ['abierto' => ['Abierto', 'badge-success'], 'cubierto' => ['Cubierto', 'badge-info'], 'cerrado' => ['Cerrado', 'badge-secondary']]; @endphp
<h1>Turno extra · {{ $item['municipio'] }}</h1>
<div class="card mb-4"><div class="card-body">
    <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($item['fecha']) }}@if ($item['fechaFin'] !== $item['fecha']) – {{ \App\Support\Fechas::conDia($item['fechaFin']) }}@endif · {{ $item['horario'] }}</p>
    <p><strong>Motivo:</strong> {{ $item['motivo'] }}</p>
    <p><strong>Plazas:</strong> {{ count($item['asignados']) }} asignada(s) de {{ $item['plazas'] ?? 'sin límite' }} · {{ count($item['inscritos']) }} apuntado(s)</p>
    @if ($item['limite'])<p><strong>Apuntarse hasta:</strong> {{ (new DateTimeImmutable($item['limite']))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}@unless ($plazoAbierto) <span class="badge badge-secondary">Plazo terminado</span>@endunless</p>@endif
    <p><strong>Estado:</strong> <span class="badge {{ $badge[$item['estado']][1] }}">{{ $badge[$item['estado']][0] }}</span>
        @if ($item['urgente'])<span class="badge badge-danger">Urgente</span>@endif
        @if ($item['yoAsignado'])<span class="badge badge-success">Estás asignado</span>@elseif ($item['yoInscrito'])<span class="badge badge-warning">Estás apuntado</span>@endif
    </p>
</div></div>
