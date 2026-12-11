@extends('layouts.app')

@section('title', 'Turnos específicos · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Turnos específicos</h1>
            <p class="text-muted">Horas de una especialidad (VioGén, juicios…) fuera del turno. Cuentan para la prioridad de horas extra.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            @if ($puedeReportar)<a href="{{ route('turnos-especificos.create') }}" class="btn btn-primary">Reportar horas</a>@endif
            @if ($puedeAsignar)<a href="{{ route('turnos-especificos.asignarForm') }}" class="btn btn-secondary">Asignar a un agente</a>@endif
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>
    @include('partials.filtros-solicitudes')
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Especialidad</th><th>Fecha</th><th>Duración</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    <td data-label="Especialidad">{{ $s->esp_nombre ?: '—' }}</td>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                    <td data-label="Duración">{{ \App\Services\ProlongacionService::duracion((int) $s->minutos) }}{{ $s->origen === 'asignacion' ? ' · asignado' : '' }}</td>
                    <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                    <td data-label=""><a href="{{ route('turnos-especificos.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="6">Sin turnos específicos.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
