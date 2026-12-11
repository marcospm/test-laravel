@extends('layouts.app')

@section('title', 'Reporte · '.$titulo)

@section('content')
@php $P = \App\Support\Prioridad::class; $tutor = $tipo === 'policia-tutor'; $cols = $tutor ? 5 : 4; @endphp
@include('reportes._print')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions no-print">
        <div>
            <h1>Reporte · {{ $titulo }}</h1>
            <p class="text-muted">{{ \App\Services\ReporteService::TIPOS[$tipo][1] }}</p>
        </div>
        <a href="{{ route('reportes.index') }}" class="btn btn-secondary">Volver a Reportes</a>
    </div>

    <div class="card mb-4 no-print"><div class="card-body">
        <form method="GET" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="margin:0"><label for="r-desde">Desde</label><input id="r-desde" class="form-control" type="date" name="desde" value="{{ $desde }}"></div>
            <div class="form-group" style="margin:0"><label for="r-hasta">Hasta</label><input id="r-hasta" class="form-control" type="date" name="hasta" value="{{ $hasta }}"></div>
            @if ($tipo === 'prolongacion')
                <div class="form-group" style="margin:0"><label for="r-pri">Prioridad</label>
                    <select id="r-pri" name="prioridad" class="form-control"><option value="">Todas</option><option value="si" @selected($prioridad === 'si')>Cuentan para prioridad</option><option value="no" @selected($prioridad === 'no')>No cuentan</option></select></div>
            @endif
            <button class="btn btn-secondary">Filtrar</button>
            @if ($desde || $hasta || $prioridad)<a href="{{ route('reportes.ver', $tipo) }}" class="btn btn-secondary">Quitar filtro</a>@endif
        </form>
    </div></div>

    @if ($resumen)
        <div class="card mb-4"><div class="card-body">
            <div class="d-flex justify-content-between mb-3 no-print" style="flex-wrap:wrap;gap:.5rem;align-items:center">
                <h2 style="margin:0;font-size:1.15rem">Resultado del reporte</h2>
                <button type="button" class="btn btn-sm btn-primary" onclick="window.print()">Imprimir horizontal (A4) / PDF</button>
            </div>
            <div style="font-family:Arial,Helvetica,sans-serif">
                <div style="font-size:16px;font-weight:700;margin:0 0 4px;color:#1a3a5c">Reporte {{ mb_strtolower($titulo) }}</div>
                <div style="font-size:12px;color:#444;margin:0 0 10px">{{ $resumen['partidas'] }} línea(s) · {{ $resumen['asignaciones'] }} asignación(es) · {{ count($resumen['agentes']) }} agente(s) · <b>{{ $P::formatoHoras($resumen['totalHoras']) }} h</b> en total @if ($desde || $hasta) · {{ $desde ? \App\Support\Fechas::corta($desde) : '…' }} → {{ $hasta ? \App\Support\Fechas::corta($hasta) : '…' }}@endif</div>
                <div class="rep-scroll"><table class="rep-tabla">
                    <thead><tr><th style="width:26%">Agente</th><th style="width:22%">{{ $tutor ? 'Concepto' : 'Lugar' }}</th><th style="width:22%">Fecha</th><th style="width:18%">Horario</th>@if ($tutor)<th class="num" style="width:8%">Días</th>@endif<th class="num" style="width:12%">Horas</th></tr></thead>
                    <tbody>
                    @foreach ($resumen['agentes'] as $a)
                        @foreach ($a['lineas'] as $l)
                            <tr><td>{{ $a['label'] }}</td><td>{{ $l['lugar'] }}</td><td>{{ $l['fecha'] }}</td><td>{{ $l['horario'] }}</td>@if ($tutor)<td class="num">{{ $l['dias'] }}</td>@endif<td class="num">{{ $P::formatoHoras($l['horas']) }}</td></tr>
                        @endforeach
                        <tr class="sub"><td colspan="{{ $cols }}"><b>Total {{ $a['label'] }}</b> · {{ $a['total'] }} {{ $tutor ? 'periodo(s)' : 'línea(s)' }}</td>@if ($tutor)<td class="num"><b>{{ $a['dias'] }}</b></td>@endif<td class="num"><b>{{ $P::formatoHoras($a['horas']) }} h</b></td></tr>
                    @endforeach
                    <tr class="tot"><td colspan="{{ $cols + ($tutor ? 1 : 0) }}"><b>Total general</b></td><td class="num"><b>{{ $P::formatoHoras($resumen['totalHoras']) }} h</b></td></tr>
                    </tbody>
                </table></div>
            </div>
        </div></div>
    @endif

    <form method="GET" class="card mb-4 no-print" id="form-sel">
        <input type="hidden" name="generar" value="1">
        @if ($desde)<input type="hidden" name="desde" value="{{ $desde }}">@endif
        @if ($hasta)<input type="hidden" name="hasta" value="{{ $hasta }}">@endif
        @if ($prioridad)<input type="hidden" name="prioridad" value="{{ $prioridad }}">@endif
        <div class="card-body">
            <div class="d-flex justify-content-between mb-3" style="flex-wrap:wrap;gap:.5rem;align-items:center">
                <h2 style="margin:0;font-size:1.15rem">{{ $tipo === 'turnos-extra' ? 'Turnos cubiertos' : ($tutor ? 'Periodos' : 'Aprobadas') }} ({{ count($partidas) }})</h2>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.querySelectorAll('.rep-check').forEach(c => c.checked = true)">Seleccionar todos</button>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.querySelectorAll('.rep-check').forEach(c => c.checked = false)">Ninguno</button>
                    <button class="btn btn-sm btn-primary" @disabled(! count($partidas))>Generar reporte</button>
                </div>
            </div>
            <table class="table table-stack-mobile">
                <thead><tr><th style="width:2.5rem"></th><th>{{ $tutor ? 'Agente' : 'Lugar' }}</th><th>Fecha</th><th>Horario</th>@if (! $tutor)<th>Agente(s)</th>@endif<th>Horas</th></tr></thead>
                <tbody>
                @forelse ($partidas as $it)
                    <tr>
                        <td data-label=""><input type="checkbox" class="rep-check" name="sel[]" value="{{ $it['id'] }}" @checked($sel === null || in_array($it['id'], $sel, true)) aria-label="Incluir"></td>
                        <td data-label="{{ $tutor ? 'Agente' : 'Lugar' }}">@if ($tutor)núm. {{ $nums[$it['agentes'][0]] ?? $it['agentes'][0] }} @else<strong>{{ $it['lugar'] }}</strong>@endif
                            @if ($it['detalle'])<div class="text-muted" style="font-size:.8rem">{{ $it['detalle'] }}</div>@endif</td>
                        <td data-label="Fecha">{{ $it['fecha'] }}</td>
                        <td data-label="Horario">{{ $it['horario'] }}@if ($tutor) · {{ $it['dias'] }} día(s)@endif</td>
                        @if (! $tutor)<td data-label="Agente(s)">{{ collect($it['agentes'])->map(fn ($p) => $nums[$p] ?? $p)->implode(', ') }}@if (array_key_exists('plazas', $it))<div class="text-muted" style="font-size:.8rem">{{ count($it['agentes']) }}/{{ $it['plazas'] ?? '∞' }}</div>@endif</td>@endif
                        <td data-label="Horas">{{ $P::formatoHoras($it['horas']) }} h</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted" style="text-align:center;padding:1.5rem">No hay datos en este periodo.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
@endsection
