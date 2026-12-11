@extends('layouts.app')

@section('title', 'Asuntos personales (AP) · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Asuntos personales (AP)</h1>
            <p class="text-muted">Días que aún puedes pedir este año: <strong>{{ $restantes }}</strong></p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('ap.create') }}" class="btn btn-primary">Nueva solicitud</a>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    @include('partials.filtros-solicitudes')

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Fecha</th><th>Turno</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                    <td data-label="Turno"><span class="turno-badge turno-{{ $s->turno }}">{{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</span></td>
                    <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                    <td data-label=""><a href="{{ route('ap.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="5">Sin solicitudes.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
