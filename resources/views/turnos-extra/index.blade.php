@extends('layouts.app')

@section('title', 'Turnos extra · Policía Local de Sa Pobla')

@php
    $badge = ['abierto' => ['Abierto', 'badge-success'], 'cubierto' => ['Cubierto', 'badge-info'], 'cerrado' => ['Cerrado', 'badge-secondary']];
    $tabs = ['abiertos' => 'Abiertos', 'mios' => 'Mis turnos', 'historial' => 'Historial'];
@endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="align-items:center;gap:1rem;flex-wrap:wrap">
        <div>
            <h1 style="margin:0">Turnos extra</h1>
            <p class="text-muted" style="margin:0.35rem 0 0">Apúntate a los que puedas cubrir. Se asigna por prioridad entre los apuntados (menos horas en el año, después antigüedad).</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            @if ($puedeCrear)<a href="{{ route('turnos-extra.create') }}" class="btn btn-primary">Nuevo turno extra</a><a href="{{ route('turnos-extra.vacaciones') }}" class="btn btn-secondary">Cubrir vacaciones</a>@endif
            <a href="{{ route('prioridad.index') }}" class="btn btn-secondary">Prioridad</a>
            <a href="{{ route('hojas.index') }}" class="btn btn-secondary">Mis hojas de horas</a>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    <div class="d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:center">
        @foreach ($tabs as $k => $t)
            <a href="{{ route('turnos-extra.index', ['vista' => $k]) }}" class="btn btn-sm {{ $vista === $k ? 'btn-primary' : 'btn-secondary' }}">{{ $t }}</a>
        @endforeach
        <form method="GET" action="{{ route('turnos-extra.index') }}" class="d-flex gap-2" style="margin-left:auto;flex-wrap:wrap">
            <input type="hidden" name="vista" value="{{ $vista }}">
            <input class="form-control" type="search" name="q" value="{{ $q }}" placeholder="Buscar municipio, motivo, fecha…" style="min-width:14rem">
            <button class="btn btn-sm btn-secondary" type="submit">Buscar</button>
        </form>
    </div>

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Lugar y horario</th><th>Motivo</th><th>Plazas</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($items as $it)
                <tr>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($it['fecha']) }}@if ($it['fechaFin'] !== $it['fecha']) – {{ \App\Support\Fechas::corta($it['fechaFin']) }}@endif</td>
                    <td data-label="Lugar y horario">
                        <strong>{{ $it['municipio'] }}</strong> · {{ $it['horario'] }}
                        @if ($it['urgente'])<span class="badge badge-danger">Urgente</span>@endif
                    </td>
                    <td data-label="Motivo">{{ $it['motivo'] }}</td>
                    <td data-label="Plazas">
                        {{ count($it['asignados']) }}/{{ $it['plazas'] ?? '∞' }} asignadas · {{ count($it['inscritos']) }} apuntado(s)
                        @if ($it['asignados'])<br><small class="text-muted">Nº {{ collect($it['asignados'])->map(fn ($i) => $nums[$i] ?? $i)->implode(', ') }}</small>@endif
                    </td>
                    <td data-label="Estado">
                        <span class="badge {{ $badge[$it['estado']][1] }}">{{ $badge[$it['estado']][0] }}</span>
                        @if ($it['yoAsignado'])<span class="badge badge-success">Asignado</span>@elseif ($it['yoInscrito'])<span class="badge badge-warning">Apuntado</span>@endif
                    </td>
                    <td data-label=""><a href="{{ route('turnos-extra.show', $it['ref']) }}" class="btn btn-sm {{ $vista === 'abiertos' && ! $it['yoInscrito'] && ! $it['yoAsignado'] ? 'btn-primary' : 'btn-secondary' }}">{{ $vista === 'abiertos' && ! $it['yoInscrito'] && ! $it['yoAsignado'] ? 'Ver y apuntarme' : 'Ver' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6">{{ $vista === 'abiertos' ? 'No hay turnos extra abiertos ahora mismo.' : 'Sin turnos extra.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
