@extends('layouts.app')

@section('title', 'Cubrir vacaciones · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Turnos extra para cubrir vacaciones</h1>
            <p class="text-muted">Un turno sugerido por cada servicio de vacaciones aprobado. No mira la dotación mínima: publica solo los que haga falta cubrir.</p>
        </div>
        <a href="{{ route('turnos-extra.index') }}" class="btn btn-secondary">Volver</a>
    </div>
    <form method="GET" class="d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:flex-end">
        <div class="form-group"><label class="form-label">Desde</label><input class="form-control" type="date" name="desde" value="{{ $desde }}" required></div>
        <div class="form-group"><label class="form-label">Hasta</label><input class="form-control" type="date" name="hasta" value="{{ $hasta }}" required></div>
        <button class="btn btn-secondary" type="submit">Ver</button>
    </form>
    @isset($error)<div class="alert alert-warning">{{ $error }}</div>@endisset
    @if ($sinIdentificar)<p class="alert alert-warning">Hay {{ $sinIdentificar }} plaza(s) de cobertura ya publicada(s) en este tramo que no indican el agente. No las marco como publicadas: revísalas en Turnos extra antes de duplicar.</p>@endif
    <div class="card"><div class="card-body">
        @php $pend = collect($sugerencias)->where('publicado', false)->count(); @endphp
        <p class="text-muted">{{ count($sugerencias) }} turno(s) sugerido(s) · {{ $pend }} por publicar.</p>
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Turno</th><th>Cubre a</th><th></th></tr></thead>
            <tbody>
            @forelse ($sugerencias as $s)
                <tr>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s['fecha']) }}</td>
                    <td data-label="Turno">{{ \App\Support\CuadranteMensual::labelTurno($s['turno']) }}</td>
                    <td data-label="Cubre a">Nº {{ $s['agente']->numero }}</td>
                    <td data-label="">
                        @if ($s['publicado'])<span class="badge badge-success">Publicado</span>
                        @elseif ($s['fecha'] < $hoy)<span class="badge badge-secondary">Pasado</span>
                        @else
                            <form method="POST" action="{{ route('turnos-extra.publicarVacacion') }}">@csrf
                                <input type="hidden" name="fecha" value="{{ $s['fecha'] }}"><input type="hidden" name="turno" value="{{ $s['turno'] }}"><input type="hidden" name="policia_id" value="{{ $s['agente']->id }}">
                                <input type="hidden" name="desde" value="{{ $desde }}"><input type="hidden" name="hasta" value="{{ $hasta }}">
                                <button class="btn btn-sm btn-primary" type="submit" onclick="return confirm('¿Publicar el turno extra para cubrir al Nº {{ $s['agente']->numero }}? Se avisará a la plantilla.')">Publicar</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">No hay vacaciones aprobadas en esas fechas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
