@extends('layouts.app')

@section('title', 'Turnos extra · Policía Local de Sa Pobla')

@php
    $badge = ['abierto' => ['Abierto', 'badge-success'], 'cubierto' => ['Cubierto', 'badge-secondary'], 'cerrado' => ['Cerrado', 'badge-secondary']];
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $url = fn ($p) => route('turnos-extra.index', array_filter($q, fn ($v) => $v !== '' && $v !== 'all') + ['page' => $p]);
@endphp

@section('content')
<div class="container">
<div class="turnos-extra-page">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Turnos extra</h1>
            <p class="text-muted">Todos los turnos, de la fecha más reciente a la más antigua. Los filtros de abajo acotan la lista.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('hojas.index') }}" class="btn btn-secondary">Mis hojas de horas extra</a>
            @if ($puedeCrear)<a href="{{ route('hojas.pendientes') }}" class="btn btn-primary">Hojas pendientes{{ $hojasPendientes ? " ({$hojasPendientes})" : '' }}</a>@endif
            <a href="{{ route('prioridad.index') }}" class="btn btn-secondary">Prioridad horas extra</a>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    @if ($puedeCrear)
        <div class="card mb-4" id="card-publicar-extra"><div class="card-body">
            <h2 class="turnos-extra-h2">Publicar turno extra</h2>
            @if ($crearFecha)<p class="aviso-dotacion-nota">Vienes del aviso de dotación. La fecha ya está puesta: revisa día o noche y publica el turno extra.</p>@endif
            <form method="POST" action="{{ route('turnos-extra.store') }}" id="te-form">
                @csrf
                @include('turnos-extra._campos', ['modo' => 'nuevo', 'd' => array_filter(['fecha' => $crearFecha, 'turno' => $crearTurno ?? null]), 'origen' => 'local', 'ref' => null])
                <div class="form-actions"><button class="btn btn-primary" type="submit">Publicar</button></div>
            </form>
        </div></div>
    @endif

    <form method="GET" class="card mb-3"><div class="card-body"><div class="balance-toolbar">
        <div class="balance-toolbar-field"><label class="form-label" for="te-estado">Estado</label>
            <select class="form-control" id="te-estado" name="estado" onchange="this.form.submit()"><option value="all">Todos</option>@foreach ($badge as $k => [$l])<option value="{{ $k }}" @selected($q['estado'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="te-desde">Desde</label><input class="form-control" type="date" id="te-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="te-hasta">Hasta</label><input class="form-control" type="date" id="te-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="te-agente">Agente</label>
            <select class="form-control" id="te-agente" name="agente" onchange="this.form.submit()"><option value="all">Todos</option>
                @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected((string) $q['agente'] === (string) $a->id)>{{ $a->numero_interno ?: $a->username }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach</select></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="te-texto">Buscar</label><input class="form-control" type="search" id="te-texto" name="texto" value="{{ $q['texto'] }}" placeholder="Municipio, motivo, agente…"></div>
    </div></div></form>

    <div class="card"><div class="card-body">
        <h2 class="turnos-extra-h2">Turnos extra ({{ $total }}{{ $total !== $todos ? " de {$todos}" : '' }})</h2>
        <div class="table-responsive">
            <table class="table table-vacantes table-stack-mobile">
                <thead><tr><th>Municipio</th><th>Fecha</th><th>Horario</th><th>Plazas</th><th>Asignados</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($items as $it)
                    @php $libres = $it['plazas'] !== null ? max(0, $it['plazas'] - count($it['asignados'])) : 0; @endphp
                    <tr>
                        <td data-label="Municipio"><strong>{{ $it['municipio'] }}</strong>
                            <div class="text-muted" style="font-size:0.8rem">{{ $it['origen'] === 'local' ? 'Local' : 'Otro municipio' }}{{ $it['motivo'] ? ' · '.$it['motivo'] : '' }}</div></td>
                        <td data-label="Fecha">@if ($it['fechaFin'] === $it['fecha']){{ $F::conDia($it['fecha']) }}@else{{ $F::corta($it['fecha']) }} – {{ $F::corta($it['fechaFin']) }}@endif</td>
                        <td data-label="Horario">@if ($it['origen'] === 'local')<span class="turno-badge turno-{{ $CM::normalizar($it['turno']) }}">{{ $it['horario'] }}</span>@else{{ $it['horario'] }}@endif</td>
                        <td data-label="Plazas">@if ($it['plazas'] === null){{ count($it['asignados']) }} asignado(s) · sin límite @else{{ count($it['asignados']) }}/{{ $it['plazas'] }}{{ $libres ? " · {$libres} libre(s)" : '' }}@endif</td>
                        <td data-label="Asignados">{{ collect($it['asignados'])->map(fn ($i) => $nums[$i] ?? $i)->implode(', ') ?: '—' }}</td>
                        <td data-label="Estado"><span class="badge {{ $badge[$it['estado']][1] }}">{{ $badge[$it['estado']][0] }}</span>@if ($it['urgente']) <span class="badge badge-danger" title="Convocatoria urgente">Urgente</span>@endif
                            @if ($it['yoAsignado']) <span class="badge badge-success">Tú: asignado</span>@elseif ($it['yoInscrito']) <span class="badge badge-warning">Tú: apuntado</span>@endif</td>
                        <td data-label=""><a href="{{ route('turnos-extra.show', $it['ref']) }}" class="btn btn-sm btn-primary">Ver</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted" style="text-align:center;padding:1.5rem">No hay turnos en esta vista.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($total > 10)
            <div class="pager">
                @if ($pagina > 1)<a class="btn btn-sm btn-secondary" href="{{ $url($pagina - 1) }}">Anterior</a>@else<button type="button" class="btn btn-sm btn-secondary" disabled>Anterior</button>@endif
                <span class="pager-meta">{{ ($pagina - 1) * 10 + 1 }}–{{ min($pagina * 10, $total) }} de {{ $total }} · pág. {{ $pagina }}/{{ $paginas }}</span>
                @if ($pagina < $paginas)<a class="btn btn-sm btn-secondary" href="{{ $url($pagina + 1) }}">Siguiente</a>@else<button type="button" class="btn btn-sm btn-secondary" disabled>Siguiente</button>@endif
            </div>
        @elseif ($total)
            <p class="pager-meta text-muted">{{ $total }} resultado(s)</p>
        @endif
    </div></div>
</div>
</div>
@endsection

@if ($puedeCrear)
@push('scripts')
@include('turnos-extra._campos-js')
@endpush
@endif
