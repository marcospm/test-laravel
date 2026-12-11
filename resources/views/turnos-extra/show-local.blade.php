@extends('layouts.app')

@section('title', 'Turno extra · Policía Local de Sa Pobla')

@php
    $oculto = '<input type="hidden" name="_fecha" value="'.e($g['fecha']).'"><input type="hidden" name="_turno" value="'.e($g['turno']).'">';
    $primero = $candidatos->first(fn ($c) => $c->ok);
@endphp

@section('content')
<div class="container">
    @include('turnos-extra._cabecera')

    {{-- Acciones del propio agente --}}
    <div class="actions d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:flex-start">
        @if ($item['yoAsignado'])
            @php $miPlaza = $g['asignadas']->first(fn ($v) => (int) $v->policia_asignado_id === (int) auth()->id()); @endphp
            @if (! $empezado || $puedeAsignar)
                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desasignar']) }}">@csrf {!! $oculto !!}
                    <input type="hidden" name="vacante_id" value="{{ $miPlaza->id }}">
                    <button class="btn btn-danger" type="submit" onclick="return confirm('¿Renunciar a este turno extra? Se quitará de tu cuadrante y se volverá a anunciar.')">Renunciar al turno</button>
                </form>
            @endif
        @elseif ($item['yoInscrito'])
            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desapuntarse']) }}">@csrf {!! $oculto !!}<button class="btn btn-secondary" type="submit">Desapuntarme</button></form>
        @elseif ($item['estado'] === 'abierto' && ! $empezado)
            @if (! $plazoAbierto)
                <p class="text-muted">El plazo para apuntarse ha terminado.</p>
            @elseif ($miValidacion['ok'])
                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'apuntarse']) }}">@csrf {!! $oculto !!}<button class="btn btn-primary" type="submit">Apuntarme</button></form>
            @else
                <p class="alert alert-warning" style="margin:0">{{ $miValidacion['self'] }}</p>
            @endif
        @endif
        <a href="{{ route('turnos-extra.index') }}" class="btn btn-secondary">Volver</a>
    </div>

    {{-- Asignados --}}
    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Asignados</h2>
        @forelse ($g['asignadas'] as $v)
            <div class="d-flex gap-2" style="align-items:center;flex-wrap:wrap;margin-bottom:0.4rem">
                <span>Nº {{ $nums[$v->policia_asignado_id] ?? $v->policia_asignado_id }}</span>
                @if (collect(\App\Services\TurnoExtraService::inscripciones($v))->contains(fn ($i) => ($i['via'] ?? null) === 'urgencia'))<span class="badge badge-warning">Urgencia</span>@endif
                @if ($puedeAsignar)
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'desasignar']) }}">@csrf {!! $oculto !!}
                        <input type="hidden" name="vacante_id" value="{{ $v->id }}">
                        <button class="btn btn-sm btn-secondary" type="submit" onclick="return confirm('¿Desasignar a este agente? Se quitará de su cuadrante.')">Desasignar</button>
                    </form>
                    @if ($otrosAsignados->isNotEmpty())
                        <details class="accion-motivo"><summary class="btn btn-sm btn-secondary">Intercambiar (Art. 13)</summary>
                            <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'intercambiar']) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                                @csrf {!! $oculto !!}<input type="hidden" name="vacante_id" value="{{ $v->id }}">
                                <label class="form-label">Con el extra de</label>
                                <select class="form-control" name="otra_id" required>
                                    @foreach ($otrosAsignados as $o)<option value="{{ $o->id }}">Nº {{ $nums[$o->policia_asignado_id] ?? $o->policia_asignado_id }} · {{ \App\Support\Fechas::corta($o->fecha) }} · {{ \App\Support\CuadranteMensual::labelTurno($o->turno) }}</option>@endforeach
                                </select>
                                <button class="btn btn-primary" type="submit" style="margin-top:0.5rem">Intercambiar</button>
                            </div></form>
                        </details>
                    @endif
                @endif
            </div>
        @empty
            <p class="text-muted" style="margin:0">Todavía nadie.</p>
        @endforelse
    </div></div>

    {{-- Apuntados por orden de prioridad --}}
    @php
        $anioP = (int) substr($g['fecha'], 0, 4);
        $elegibles = $candidatos->where('ok', true)->values();
        $fmt = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    @endphp
    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Apuntados (orden de prioridad)</h2>
        @if ($puedeAsignar && $item['estado'] === 'abierto')
            <p class="form-help extra-prioridad-ayuda">Prioridad: menos <strong>horas</strong> de cobertura en <strong>{{ $anioP }}</strong> (extra, otro municipio, prolongaciones y específicos que cuentan). Si empatan, más antigüedad. Si horas y antigüedad siguen empatadas, quien no está en prácticas.</p>
            @if ($primero)
                <p class="extra-prioridad-resumen">Ahora le correspondería a Nº {{ $primero->policia->numero_interno }}{{ $primero->policia->nombre ? ' · '.$primero->policia->nombre : '' }}
                    con <strong>{{ $fmt($primero->stats['total']) }} h</strong> en {{ $anioP }}
                    (extra {{ $fmt($primero->stats['extra']) }} · otro mun. {{ $fmt($primero->stats['mun']) }} · prol. {{ $fmt($primero->stats['prol']) }} · esp. {{ $fmt($primero->stats['esp']) }};
                    antigüedad {{ $primero->policia->fecha_antiguedad ? \App\Support\Fechas::corta($primero->policia->fecha_antiguedad) : '—' }}{{ $primero->policia->en_practicas ? ' · en prácticas' : '' }}).</p>
            @endif
        @endif
        <table class="table table-stack-mobile">
            <thead><tr><th>#</th><th>Agente</th><th>Horas {{ $anioP }}</th><th>Antigüedad</th>@if ($puedeAsignar)<th>Por qué</th>@endif<th></th></tr></thead>
            <tbody>
            @forelse ($candidatos as $n => $c)
                @php
                    $pos = $c->ok ? $elegibles->search(fn ($x) => (int) $x->policia->id === (int) $c->policia->id) : false;
                    $delante = is_int($pos) && $pos > 0 ? $elegibles[$pos - 1]->policia : null;
                    $esPrimero = $c->ok && $primero && (int) $primero->policia->id === (int) $c->policia->id;
                @endphp
                <tr @class(['extra-prioridad-primero' => $esPrimero])>
                    <td data-label="#">{{ $c->ok ? $n + 1 : '—' }}</td>
                    <td data-label="Agente">@if ($puedeAsignar)<a href="{{ route('prioridad.show', ['id' => $c->policia->id, 'anio' => $anioP]) }}" title="Ver sus coberturas">Nº {{ $c->policia->numero_interno }}</a>@else Nº {{ $c->policia->numero_interno }}@endif {{ $c->policia->nombre }}</td>
                    <td data-label="Horas">@include('turnos-extra._horas', ['st' => $c->stats])</td>
                    <td data-label="Antigüedad">{{ $c->policia->fecha_antiguedad ? \App\Support\Fechas::corta($c->policia->fecha_antiguedad) : '—' }}{{ $c->policia->en_practicas ? ' · prácticas' : '' }}</td>
                    @if ($puedeAsignar)
                        <td data-label="Por qué">
                            @if ($c->ok)
                                {{ \App\Support\Prioridad::motivoFrenteA($delante, $c->policia, $elegibles->mapWithKeys(fn ($x) => [(int) $x->policia->id => $x->stats])->all(), $anioP) }}
                            @else
                                <div class="extra-prioridad-no-cuenta">No se puede asignar: {{ $c->motivo }}</div>
                            @endif
                        </td>
                    @endif
                    <td data-label="">
                        @if (! $c->ok)
                            <span class="badge badge-secondary">No: {{ $c->motivo }}</span>
                        @elseif ($puedeAsignar && $item['estado'] === 'abierto')
                            @if ($primero && $primero->policia->id === $c->policia->id)
                                <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'asignar']) }}">@csrf {!! $oculto !!}
                                    <input type="hidden" name="policia_id" value="{{ $c->policia->id }}">
                                    <button class="btn btn-sm btn-primary" type="submit">Asignar</button>
                                </form>
                            @else
                                <span class="text-muted" title="Por prioridad, primero Nº {{ $primero?->policia->numero_interno }}">En espera</span>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $puedeAsignar ? 6 : 5 }}">Nadie apuntado todavía.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>

    @if ($item['estado'] === 'cubierto')
        @include('turnos-extra._snapshot', ['snap' => $g['snapshot']])
    @endif

    @if ($puedeAsignar || $puedeEditar)
        <div class="card"><div class="card-body">
            <h2 style="font-size:1.05rem;margin:0 0 0.75rem">Gestión</h2>
            <div class="actions d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                @if ($puedeAsignar)
                    @include('turnos-extra._urgencia', ['hidden' => $oculto])
                    @if ($g['sinLimite'] && $item['estado'] === 'abierto')
                        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'cubrir']) }}">@csrf {!! $oculto !!}
                            <button class="btn btn-secondary" type="submit" onclick="return confirm('¿Dar el turno por cubierto? No se admitirán más apuntados.')">Marcar cubierto</button>
                        </form>
                    @endif
                @endif
                @if ($puedeEditar)
                    <a href="{{ route('turnos-extra.edit', $ref) }}" class="btn btn-secondary">Editar</a>
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'eliminar']) }}">@csrf
                        <button class="btn btn-danger" type="submit" onclick="return confirm('¿Eliminar la convocatoria completa?{{ $g['asignadas']->count() ? ' Se desasignará a '.$g['asignadas']->count().' agente(s) y se quitará de su cuadrante.' : '' }}')">Eliminar</button>
                    </form>
                @endif
            </div>
        </div></div>
    @endif
</div>
@endsection
