@extends('layouts.app')

@section('title', $cfg['titulo'].' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>{{ $cfg['titulo'] }}</h1>
            @if ($resumen)<p class="text-muted">{!! $resumen !!}</p>@endif
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route($cfg['ruta'].'.create') }}" class="btn btn-primary">{{ $cfg['boton'] }}</a>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    @include('partials.filtros-solicitudes')

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr>
                <th>Agente</th>
                @if ($cfg['modo'] === 'rango')<th>Desde</th><th>Hasta</th>@else<th>Fecha</th><th>Turno</th>@endif
                <th>Estado</th><th></th>
            </tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    @if ($cfg['modo'] === 'rango')
                        <td data-label="Desde">{{ \App\Support\Fechas::corta($s->fecha_inicio) }}</td>
                        <td data-label="Hasta">{{ \App\Support\Fechas::corta($s->fecha_fin) }}</td>
                    @else
                        <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                        <td data-label="Turno"><span class="turno-badge turno-{{ $s->turno }}">{{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</span></td>
                    @endif
                    <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                    <td data-label=""><a href="{{ route($cfg['ruta'].'.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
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
