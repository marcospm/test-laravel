@extends('layouts.app')

@section('title', 'Cuadrante mensual · Policía Local de Sa Pobla')

@php
    $hayGrupo = collect($vista['filas'])->contains(fn ($f) => $f['grupoId'] !== null);
    $ultimoGrupo = false;
@endphp

@section('content')
<div class="container-wide">
<div class="cuadrante-mensual-page">
    <div class="cuadrante-mensual-header d-flex justify-content-between mb-4">
        <div class="cuadrante-mensual-header-text">
            <h1>Cuadrante mensual</h1>
            <p class="text-muted">Consulta rápida (sin iniciar sesión). Se actualiza sola cada minuto.</p>
            <p class="text-muted">Día (06:00–18:00): 06:00–18:00 · Noche (18:00–06:00): 18:00–06:00</p>
            @include('partials.actualizado')
        </div>
        <div class="cuadrante-mensual-actions d-flex gap-2 no-print">
            <a href="{{ route('vista', ['mes' => $vista['prevMonth']]) }}" class="btn btn-secondary" aria-label="Mes anterior">←</a>
            <a href="{{ route('vista', ['mes' => $vista['nextMonth']]) }}" class="btn btn-secondary" aria-label="Mes siguiente">→</a>
            <a href="{{ route('login') }}" class="btn btn-secondary">Gestión (login)</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / PDF</button>
        </div>
    </div>

    <form method="GET" action="{{ route('vista') }}" class="cuadrante-mes-selector no-print">
        <label class="form-label" for="vista-mes">Mes</label>
        <select id="vista-mes" name="mes" class="form-control" onchange="this.form.submit()">
            @foreach ($opcionesMes as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected($valor === $vista['mes'])>{{ $etiqueta }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="btn btn-secondary">Ver</button></noscript>
    </form>

    <p class="cuadrante-scroll-hint no-print">↔ Desliza horizontalmente para ver todos los días del mes.</p>
    <p class="text-muted no-print cuadrante-dia-filter-help">Toca un día para ver solo esa columna. Vuelve a tocarlo para mostrar todo.</p>

    <div class="cuadrante-mensual-wrapper">
        <h2 class="cuadrante-mensual-titulo">{{ $vista['monthLabel'] }}</h2>
        <table class="cuadrante-mensual-grid">
            <thead>
            <tr>
                <th class="col-agente">Agente</th>
                @foreach ($vista['columnas'] as $col)
                    <th data-day="{{ $col['day'] }}" @class(['col-dia', 'dia-sabado' => $col['isSabado'], 'dia-domingo' => $col['isDomingo'], 'dia-hoy' => $col['isHoy']])>
                        <button type="button" class="dia-toggle-btn" data-day="{{ $col['day'] }}" title="Filtrar por día {{ $col['day'] }}">
                            <div>{{ $col['day'] }}</div>
                        </button>
                        <div class="col-dia-inicial">{{ $col['inicial'] }}</div>
                    </th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @forelse ($vista['filas'] as $fila)
                @php $gid = $fila['grupoId']; $clave = $gid === null ? 'sin' : $gid; @endphp
                @if ($hayGrupo && $gid !== $ultimoGrupo)
                    <tr class="fila-grupo" data-grupo="{{ $clave }}">
                        <td class="col-agente col-grupo">{{ $gid === null ? 'Sin grupo' : 'Grupo '.$gid }}</td>
                        @foreach ($vista['columnas'] as $col)
                            <td data-day="{{ $col['day'] }}" class="col-celda col-grupo-fill"></td>
                        @endforeach
                    </tr>
                    @php $ultimoGrupo = $gid; @endphp
                @endif
                <tr data-policia="{{ $fila['policiaId'] }}" @if ($hayGrupo) data-grupo="{{ $clave }}" @endif>
                    <td class="col-agente">{{ $fila['numeroInterno'] }}</td>
                    @foreach ($vista['columnas'] as $col)
                        @php $celda = $fila['celdas'][$col['day']]; @endphp
                        @if (! $celda)
                            <td data-day="{{ $col['day'] }}" class="col-celda celda-vacia">—</td>
                        @else
                            <td data-day="{{ $col['day'] }}"
                                class="col-celda {{ $celda['clase'] }}{{ count($celda['partes'] ?? []) > 1 ? ' is-combo' : '' }}"
                                @if ($estilo = \App\Support\CuadranteMensual::estiloCombo($celda)) style="{{ $estilo }}" @endif
                                title="{{ $celda['title'] }}">{{ $celda['codigo'] }}</td>
                        @endif
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ $vista['daysInMonth'] + 1 }}">Sin datos este mes.</td></tr>
            @endforelse

            @if (count($vista['caps']))
                <tr class="fila-grupo fila-cap" data-grupo="cap">
                    <td class="col-agente col-grupo">Cap de Policia</td>
                    @foreach ($vista['columnas'] as $col)
                        <td data-day="{{ $col['day'] }}" class="col-celda col-grupo-fill"></td>
                    @endforeach
                </tr>
                @foreach ($vista['caps'] as $cap)
                    <tr class="fila-cap" data-policia="{{ $cap['policia_id'] }}" data-grupo="cap">
                        <td class="col-agente" title="Cap de Policia">{{ $cap['numero_interno'] ?: ($cap['nombre'] ?: 'CP') }}</td>
                        @foreach ($vista['columnas'] as $col)
                            <td data-day="{{ $col['day'] }}" class="col-celda celda-cap" title="Cap de Policia">CP</td>
                        @endforeach
                    </tr>
                @endforeach
            @endif

            @foreach ($vacantes as $fv)
                <tr class="fila-vacantes">
                    <td class="col-agente">Vacantes {{ $fv['codigo'] }}</td>
                    @foreach ($vista['columnas'] as $col)
                        @php $n = (int) ($fv['celdas'][$col['day']] ?? 0); @endphp
                        <td data-day="{{ $col['day'] }}" class="col-celda col-vacante-turno {{ $n > 0 ? 'celda-vacante celda-vacante-alerta' : 'celda-vacante' }}" @if ($n) title="{{ $n }} turno{{ $n === 1 ? '' : 's' }} extra {{ $fv['turno'] === 'extra' ? 'por horas' : strtolower(\App\Support\CuadranteMensual::labelTurno($fv['turno'])) }}" @endif>{{ $n ?: '' }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @include('partials.leyenda', ['clase' => 'no-print', 'conCap' => count($vista['caps']) > 0, 'vacantes' => true])
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var page = document.querySelector('.cuadrante-mensual-page');
    var tabla = document.querySelector('.cuadrante-mensual-grid');
    if (!tabla || !page) return;
    var activo = @json($dia ? (string) $dia : null);

    function apply() {
        tabla.querySelectorAll('[data-day]').forEach(function (el) {
            if (el.classList.contains('dia-toggle-btn')) return;
            var day = el.getAttribute('data-day');
            el.classList.toggle('is-dia-hidden', !!activo && day !== String(activo));
            el.classList.toggle('is-dia-selected', !!activo && day === String(activo));
        });
        tabla.querySelectorAll('tbody tr[data-policia]').forEach(function (row) {
            if (!activo) {
                row.classList.remove('is-fila-libre-hidden');
                return;
            }
            var celda = row.querySelector('td[data-day="' + activo + '"]');
            row.classList.toggle('is-fila-libre-hidden', !!(celda && celda.classList.contains('celda-libre')));
        });
        tabla.querySelectorAll('tr.fila-grupo').forEach(function (header) {
            if (!activo) {
                header.classList.remove('is-fila-libre-hidden');
                return;
            }
            var grupo = header.getAttribute('data-grupo');
            var miembros = tabla.querySelectorAll('tr[data-policia][data-grupo="' + grupo + '"]');
            var alguno = false;
            miembros.forEach(function (m) {
                if (!m.classList.contains('is-fila-libre-hidden')) alguno = true;
            });
            header.classList.toggle('is-fila-libre-hidden', miembros.length > 0 && !alguno);
        });
        page.classList.toggle('is-day-focus', !!activo);
        var url = new URL(location.href);
        if (activo) url.searchParams.set('dia', activo);
        else url.searchParams.delete('dia');
        history.replaceState({}, '', url);
    }

    tabla.querySelectorAll('.dia-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var day = btn.getAttribute('data-day');
            activo = String(activo) === day ? null : day;
            apply();
        });
    });
    apply();
    setInterval(function () { location.reload(); }, 60000);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') location.reload();
    });
})();
</script>
@endpush
