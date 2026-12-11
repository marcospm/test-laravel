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
            <p class="text-muted">@if ($puedeRevisar || $puedeCrear)Arriba están las ausencias aprobadas y el formulario para publicar. Debajo, los turnos ya convocados, del más reciente al más antiguo.@else Los turnos ya convocados, del más reciente al más antiguo.@endif</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('hojas.index') }}" class="btn btn-secondary">Mis hojas de horas extra</a>
            @if ($puedeCrear)<a href="{{ route('hojas.pendientes') }}" class="btn btn-primary">Hojas pendientes{{ $hojasPendientes ? " ({$hojasPendientes})" : '' }}</a>@endif
            <a href="{{ route('prioridad.index') }}" class="btn btn-secondary">Prioridad horas extra</a>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    @if ($puedeRevisar)
        @php
            $listaAus = collect($ausencias);
            $pendientesAus = $listaAus->where('cubierto', false)->where('pasado', false)->count();
            $cubiertasAus = $listaAus->where('cubierto', true)->count();
            $porMes = $listaAus->groupBy(fn ($a) => substr($a['fecha'], 0, 7));
            $meses = \App\Support\CuadranteMensual::MESES;
        @endphp
        <details class="card te-plegable mb-4" @if ($pendientesAus) open @endif>
            <summary>
                <span>Ausencias aprobadas por cubrir</span>
                <span class="text-muted te-plegable-meta">{{ $pendientesAus }} pendiente(s)@if ($cubiertasAus) · {{ $cubiertasAus }} cubierta(s)@endif</span>
            </summary>
            <div class="te-plegable-body">
                <p class="text-muted" style="margin-top:0">Vacaciones, asuntos propios y días de compensación ya aplicados, de hoy en adelante. Creas el turno extra solo si hace falta. Cuando está publicado, la fila queda cubierta.</p>
                @if ($listaAus->isEmpty())
                    <p class="text-muted" style="margin-bottom:0">No hay ninguna a partir de hoy.</p>
                @else
                    @foreach ($porMes as $ym => $filas)
                        @php
                            $nPend = $filas->where('cubierto', false)->where('pasado', false)->count();
                            [$y, $m] = array_map('intval', explode('-', $ym));
                        @endphp
                        <details class="te-mes" @if ($nPend) open @endif>
                            <summary>{{ ucfirst($meses[$m] ?? $ym) }} {{ $y }} <span class="text-muted">· {{ $nPend }} pendiente(s)</span></summary>
                            <div class="table-responsive">
                                <table class="table table-stack-mobile">
                                    <thead><tr><th>Tipo</th><th>Agente</th><th>Fecha</th><th>Turno</th><th>Estado</th><th></th></tr></thead>
                                    <tbody>
                                    @foreach ($filas as $a)
                                        <tr>
                                            <td data-label="Tipo">{{ $a['etiqueta'] }}</td>
                                            <td data-label="Agente">Nº {{ $a['agente']->numero }}@if ($a['agente']->nombre) · {{ $a['agente']->nombre }}@endif</td>
                                            <td data-label="Fecha">{{ $F::conDia($a['fecha']) }}</td>
                                            <td data-label="Turno"><span class="turno-badge turno-{{ $CM::normalizar($a['turno']) }}">{{ $CM::labelTurno($a['turno']) }}</span></td>
                                            <td data-label="Estado">
                                                @if ($a['cubierto'])<span class="badge badge-secondary">Cubierto</span>
                                                @elseif ($a['pasado'])<span class="badge badge-secondary">Pasado</span>
                                                @else<span class="badge badge-warning">Pendiente</span>@endif
                                            </td>
                                            <td data-label="">
                                                @if (! $a['cubierto'] && ! $a['pasado'])
                                                    <form method="POST" action="{{ route('turnos-extra.publicarCobertura') }}">@csrf
                                                        <input type="hidden" name="tipo" value="{{ $a['tipo'] }}">
                                                        <input type="hidden" name="fecha" value="{{ $a['fecha'] }}">
                                                        <input type="hidden" name="turno" value="{{ $a['turno'] }}">
                                                        <input type="hidden" name="policia_id" value="{{ $a['agente']->id }}">
                                                        <button class="btn btn-sm btn-primary" type="submit" onclick="return confirm('¿Crear el turno extra {{ $CM::labelTurno($a['turno']) }} del {{ $F::corta($a['fecha']) }} para cubrir {{ $a['etiqueta'] === 'AP' ? 'el AP' : ($a['etiqueta'] === 'Vacaciones' ? 'las vacaciones' : 'la compensación') }} del Nº {{ $a['agente']->numero }}? Se avisará a la plantilla.')">Crear turno extra</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endforeach
                @endif
            </div>
        </details>
    @endif

    @if ($puedeCrear)
        <details class="card te-plegable mb-4" id="card-publicar-extra" @if ($crearFecha) open @endif>
            <summary><span>Publicar turno extra</span><span class="text-muted te-plegable-meta">Día suelto o convocatoria</span></summary>
            <div class="te-plegable-body">
                @if ($crearFecha)<p class="aviso-dotacion-nota">Vienes del aviso de dotación. La fecha ya está puesta: revisa día o noche y publica el turno extra.</p>@endif
                <form method="POST" action="{{ route('turnos-extra.store') }}" id="te-form">
                    @csrf
                    @include('turnos-extra._campos', ['modo' => 'nuevo', 'd' => array_filter(['fecha' => $crearFecha, 'turno' => $crearTurno ?? null]), 'origen' => 'local', 'ref' => null])
                    <div class="form-actions"><button class="btn btn-primary" type="submit">Publicar</button></div>
                </form>
            </div>
        </details>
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
