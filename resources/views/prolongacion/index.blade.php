@extends('layouts.app')

@section('title', 'Prolongación de jornada · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Prolongación de jornada</h1>
            <p class="text-muted">Comunica el tiempo que has prolongado tu turno. Cuenta para la prioridad de horas extra.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('prolongacion.create') }}" class="btn btn-primary">Comunicar prolongación</a>
            @if ($puedeAsignar)<a href="{{ route('prolongacion.asignarForm') }}" class="btn btn-secondary">Asignar a un agente</a>@endif
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>
    @include('partials.filtros-solicitudes')
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Fecha</th><th>Turno</th><th>Duración</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                    <td data-label="Turno">{{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</td>
                    <td data-label="Duración">{{ \App\Services\ProlongacionService::duracion((int) $s->minutos) }}{{ $s->origen === 'asignacion' ? ' · asignada' : '' }}</td>
                    <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                    <td data-label=""><a href="{{ route('prolongacion.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="6">Sin prolongaciones.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
