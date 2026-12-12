@extends('layouts.app')

@section('title', 'Balance de servicios · Policía Local de Sa Pobla')

@section('content')
@php $P = \App\Support\Prioridad::class; @endphp
@include('reportes._print')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions no-print">
        <div>
            <h1>Reporte balance de servicios</h1>
            <p class="text-muted">Horas de cobertura de toda la plantilla{{ $mes ? '' : ' en '.$anio }}. El orden es el de prioridad para horas extra (Art. 12).</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / PDF</button>
            <a href="{{ route('reportes.index') }}" class="btn btn-secondary">Volver a Reportes</a>
        </div>
    </div>
    <div class="card mb-4 no-print"><div class="card-body">
        <form method="GET" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="margin:0"><label for="b-anio">Año</label><select id="b-anio" name="anio" class="form-control">@foreach ($anios as $a)<option value="{{ $a }}" @selected($a === $anio)>{{ $a }}</option>@endforeach</select></div>
            <div class="form-group" style="margin:0"><label for="b-mes">Mes (opcional)</label><input id="b-mes" type="month" name="mes" class="form-control" value="{{ $mes }}"></div>
            <div class="form-group" style="margin:0"><label for="b-cat">Categoría</label><select id="b-cat" name="cat" class="form-control"><option value="all">Todos</option><option value="Policía" @selected($cat === 'Policía')>Policías</option><option value="Oficial" @selected($cat === 'Oficial')>Oficiales</option></select></div>
            <div class="form-group" style="margin:0"><label for="b-q">Buscar</label><input id="b-q" name="q" class="form-control" value="{{ $q }}" placeholder="Número o nombre"></div>
            <button class="btn btn-secondary">Filtrar</button>
            @if ($mes || $q || $cat !== 'all')<a href="{{ route('reportes.balance') }}" class="btn btn-secondary">Quitar filtro</a>@endif
        </form>
    </div></div>
    <div class="card"><div class="card-body">
        <div style="font-size:16px;font-weight:700;margin:0 0 6px;color:#1a3a5c">Balance de servicios · {{ \App\Support\Fechas::corta($ini) }} – {{ \App\Support\Fechas::corta($fin) }}</div>
        <div class="rep-scroll"><table class="rep-tabla">
            <thead><tr><th style="width:6%">#</th><th style="width:28%">Agente</th><th style="width:12%">Categoría</th><th class="num">Extra</th><th class="num">Otro mun.</th><th class="num">Prolong.</th><th class="num">Específ.</th><th class="num">Total</th></tr></thead>
            <tbody>
            @forelse ($filas as $r)
                <tr>
                    <td>{{ $r['prioridad'] }}</td>
                    <td>{{ $r['p']->numero_interno ?: $r['p']->username }}{{ $r['p']->nombre ? ' · '.$r['p']->nombre : '' }}</td>
                    <td>{{ $r['p']->categoria }}</td>
                    <td class="num">{{ $P::formatoHoras($r['s']['extra']) }}</td>
                    <td class="num">{{ $P::formatoHoras($r['s']['mun']) }}</td>
                    <td class="num">{{ $P::formatoHoras($r['s']['prol']) }}@if ($r['s']['prolSin'] > 0)<small class="text-muted"> (+{{ $P::formatoHoras($r['s']['prolSin']) }})</small>@endif</td>
                    <td class="num">{{ $P::formatoHoras($r['s']['esp']) }}@if ($r['s']['espSin'] > 0)<small class="text-muted"> (+{{ $P::formatoHoras($r['s']['espSin']) }})</small>@endif</td>
                    <td class="num"><b>{{ $P::formatoHoras($r['s']['total']) }} h</b></td>
                </tr>
            @empty
                <tr><td colspan="8">No hay agentes con ese filtro.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <p class="text-muted" style="font-size:.8rem;margin-top:.5rem">Entre paréntesis: horas aprobadas que no cuentan para la prioridad.</p>
    </div></div>
</div>
@endsection
