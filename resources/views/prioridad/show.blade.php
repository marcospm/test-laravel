@extends('layouts.app')

@section('title', 'Coberturas · Policía Local de Sa Pobla')

@php
    $h = fn ($v) => \App\Support\Prioridad::formatoHoras((float) $v);
    $T = \App\Http\Controllers\PrioridadController::TIPOS;
    $url = fn ($pg) => route('prioridad.show', [$p->id] + array_filter($q + ['anio' => $anio], fn ($v) => $v !== '' && $v !== 'all') + ['page' => $pg]);
@endphp

@section('content')
<div class="container">
    <div class="mb-3"><a href="{{ route('turnos-extra.index') }}" class="btn btn-secondary btn-sm">← Turnos extra</a> <a href="{{ route('prioridad.index', ['anio' => $anio]) }}" class="btn btn-secondary btn-sm">← Prioridad</a></div>
    <div class="card mb-4"><div class="card-body">
        <h1>Coberturas · {{ $p->numero_interno ?: $p->username }}{{ $p->nombre ? ' · '.$p->nombre : '' }}</h1>
        <p class="text-muted">Detalle de turnos extra, otros municipios, prolongaciones y turnos específicos en {{ $anio }}.</p>
        <p><strong>{{ $h($st['total']) }} h</strong> que cuentan · extra {{ $h($st['extra']) }} h · otro mun. {{ $h($st['mun']) }} h ·
            prol. {{ $h($st['prol']) }} h{{ $st['prolSin'] > 0 ? ' (+'.$h($st['prolSin']).' h no cuentan)' : '' }} ·
            esp. {{ $h($st['esp']) }} h{{ $st['espSin'] > 0 ? ' (+'.$h($st['espSin']).' h no cuentan)' : '' }}
            · antigüedad {{ preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $p->fecha_antiguedad) ? \App\Support\Fechas::corta($p->fecha_antiguedad) : '—' }}</p>
    </div></div>

    <form method="GET" class="card mb-3"><div class="card-body"><div class="balance-toolbar">
        <div class="balance-toolbar-field"><label class="form-label" for="cob-anio">Año</label>
            <select class="form-control" id="cob-anio" name="anio" onchange="this.form.submit()">@for ($y = max($actual + 1, $anio); $y >= min($actual - 5, $anio); $y--)<option value="{{ $y }}" @selected($y === $anio)>{{ $y }}</option>@endfor</select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="cob-tipo">Tipo</label>
            <select class="form-control" id="cob-tipo" name="tipo" onchange="this.form.submit()">@foreach ($T as $k => $l)<option value="{{ $k }}" @selected($q['tipo'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="cob-cuenta">¿Cuenta prioridad?</label>
            <select class="form-control" id="cob-cuenta" name="cuenta" onchange="this.form.submit()"><option value="all">Todas</option><option value="si" @selected($q['cuenta'] === 'si')>Sí cuentan</option><option value="no" @selected($q['cuenta'] === 'no')>No cuentan</option></select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="cob-desde">Desde</label><input class="form-control" type="date" id="cob-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="cob-hasta">Hasta</label><input class="form-control" type="date" id="cob-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="cob-texto">Buscar</label><input class="form-control" type="search" id="cob-texto" name="texto" value="{{ $q['texto'] }}" placeholder="Municipio, motivo, horario…"></div>
    </div></div></form>

    <div class="card"><div class="card-body">
        <h2 class="turnos-extra-h2">Registros ({{ $total }}{{ $total !== $todas ? " de {$todas}" : '' }})</h2>
        <div class="table-responsive">
            <table class="table table-stack-mobile">
                <thead><tr><th>Fecha</th><th>Tipo</th><th>Lugar / especialidad</th><th>Horario</th><th>Duración</th><th>Detalle</th><th>Prioridad</th></tr></thead>
                <tbody>
                @forelse ($filas as $r)
                    <tr>
                        <td data-label="Fecha">@if ($r['url'])<a href="{{ $r['url'] }}">{{ \App\Support\Fechas::conDia($r['fecha']) }}</a>@else{{ \App\Support\Fechas::conDia($r['fecha']) }}@endif</td>
                        <td data-label="Tipo">{{ $T[$r['tipo']] }}</td>
                        <td data-label="Lugar">{{ $r['lugar'] }}</td>
                        <td data-label="Horario">{{ $r['horario'] }}</td>
                        <td data-label="Duración">{{ $r['duracion'] ?: '—' }}</td>
                        <td data-label="Detalle">{{ $r['detalle'] ?: '—' }}</td>
                        <td data-label="Prioridad">@if ($r['cuenta'])<span class="badge badge-success">Cuenta</span>@else<span class="badge badge-secondary">No cuenta</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted" style="text-align:center;padding:1.5rem">Sin registros con estos filtros.</td></tr>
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
@endsection
