@extends('layouts.app')

@section('title', $cfg['titulo'].' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    @if ($cfg['ruta'] === 'vacaciones' && app(\App\Services\TurnoExtraService::class)->puedeGestionar(auth()->user()))
        <div class="card" style="margin-bottom:1rem"><div class="card-body">
            <h2 style="margin-top:0">Cubrir vacaciones con turnos extra</h2>
            <p class="text-muted" style="margin-top:0">Elige un tramo. Aparece un turno sugerido por cada servicio de vacaciones ya aprobado. Publicas el que quieras, uno a uno. No mira la dotación mínima.</p>
            <form method="GET" action="{{ route('turnos-extra.vacaciones') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                <div class="form-group" style="margin:0"><label class="form-label" for="vac-extra-desde">Desde</label><input class="form-control" type="date" id="vac-extra-desde" name="desde" required></div>
                <div class="form-group" style="margin:0"><label class="form-label" for="vac-extra-hasta">Hasta</label><input class="form-control" type="date" id="vac-extra-hasta" name="hasta" required></div>
                <button class="btn btn-secondary" type="submit">Ver turnos sugeridos</button>
            </form>
        </div></div>
    @endif
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>{{ $cfg['titulo'] }}</h1>
            @if ($resumen)<p class="text-muted">{!! $resumen !!}</p>@endif
            @if (($pendientes ?? collect())->count())
                <p class="text-muted" style="margin:0.35rem 0 0">Tienes <strong>{{ $pendientes->count() }}</strong> solicitud(es) pendientes de tu aprobación.</p>
            @endif
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route($cfg['ruta'].'.create') }}" class="btn btn-primary">{{ $cfg['boton'] }}</a>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    @if (($pendientes ?? collect())->count())
        <div class="card mb-4" style="border-color:#bfdbfe;background:#eff6ff"><div class="card-body">
            <h2 style="margin:0 0 0.75rem;font-size:1.05rem;color:#1e40af">Pendientes de tu aprobación</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Agente</th><th>Cuándo</th><th></th></tr></thead>
                <tbody>
                @foreach ($pendientes as $s)
                    <tr>
                        <td data-label="Agente">{{ $s->numero_interno ?: '—' }}{{ $s->nombre ? ' · '.$s->nombre : '' }}</td>
                        <td data-label="Cuándo">
                            @if ($cfg['modo'] === 'rango')
                                {{ \App\Support\Fechas::corta($s->fecha_inicio) }}@if (substr((string) $s->fecha_fin, 0, 10) !== substr((string) $s->fecha_inicio, 0, 10)) — {{ \App\Support\Fechas::corta($s->fecha_fin) }}@endif
                            @else
                                {{ \App\Support\Fechas::conDia($s->fecha) }} · {{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}
                            @endif
                        </td>
                        <td data-label=""><a href="{{ route($cfg['ruta'].'.show', $s->id) }}" class="btn btn-sm btn-primary">Ver y aprobar</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif

    @include('partials.filtros-solicitudes')

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr>
                <th>Agente</th>
                @if ($cfg['ruta'] === 'vacaciones')<th>Periodo</th><th>Prioridad bloque</th>@elseif ($cfg['modo'] === 'rango')<th>Inicio</th><th>Fin</th>@else<th>Fecha</th><th>Turno</th>@endif
                <th>Estado</th><th></th>
            </tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Agente">{{ $s->numero_interno ?: '—' }}</td>
                    @if ($cfg['ruta'] === 'vacaciones')
                        @php $pr = app(\App\Services\VacacionesService::class)->prioridad($s); $a = substr($s->fecha_inicio, 0, 10); $b = substr((string) ($s->fecha_fin ?: $a), 0, 10); @endphp
                        <td data-label="Periodo">{{ \App\Support\Fechas::corta($a) }}@if ($b !== $a) — {{ \App\Support\Fechas::corta($b) }}@endif</td>
                        <td data-label="Prioridad">{{ $pr ? $pr['rank'].'/'.$pr['total'].($pr['entra'] ? '' : ' (fuera de cupo)') : '—' }}</td>
                    @elseif ($cfg['modo'] === 'rango')
                        <td data-label="Inicio">{{ \App\Support\Fechas::corta($s->fecha_inicio) }}</td>
                        <td data-label="Fin">{{ \App\Support\Fechas::corta($s->fecha_fin) }}</td>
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
