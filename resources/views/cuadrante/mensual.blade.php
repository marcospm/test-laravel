@extends('layouts.app')

@section('title', 'Cuadrante mensual · Policía Local de Sa Pobla')

@php
    $uid = (int) $user->id;
    $esAdmin = $user->isAdmin();
    $hayGrupo = collect($vista['filas'])->contains(fn ($f) => $f['grupoId'] !== null);
    $ultimoGrupo = false;
@endphp

@section('content')
<div class="container-wide">
<div class="cuadrante-mensual-page">
    <div class="cuadrante-mensual-header d-flex justify-content-between mb-4">
        <div class="cuadrante-mensual-header-text">
            <h1>Cuadrante mensual</h1>
            <p class="text-muted">Día (06:00–18:00): 06:00–18:00 · Noche (18:00–06:00): 18:00–06:00</p>
            @include('partials.actualizado')
        </div>
        <div class="cuadrante-mensual-actions d-flex gap-2 no-print">
            <a href="{{ route('cuadrante', ['mes' => $vista['prevMonth']]) }}" class="btn btn-secondary" aria-label="Mes anterior">← Mes anterior</a>
            <a href="{{ route('cuadrante', ['mes' => $vista['nextMonth']]) }}" class="btn btn-secondary" aria-label="Mes siguiente">Mes siguiente →</a>
            <a href="{{ route('cuadrante', ['mes' => $vista['mes'], 'mine' => 1]) }}" class="btn btn-primary" title="Ver solo tus turnos">Mi cuadrante</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / PDF</button>
        </div>
    </div>

    @include('partials.selector-mes')

    <p class="cuadrante-scroll-hint no-print">↔ Desliza horizontalmente para ver todos los días del mes.</p>
    <p class="text-muted no-print cuadrante-dia-filter-help">Toca un día para ver solo esa columna. Vuelve a tocarlo para mostrar todo.</p>

    <div class="cuadrante-mensual-wrapper">
        <h2 class="cuadrante-mensual-titulo">{{ $vista['monthLabel'] }}</h2>
        <table class="cuadrante-mensual-grid">
            <thead>
            <tr>
                <th class="col-agente">Agente</th>
                @foreach ($vista['columnas'] as $col)
                    @php
                        $dot = $col['dotacion'] ?? ['partes' => [], 'texto' => ''];
                        $bajo = count($dot['partes']) > 0;
                        $aviso = $dot['texto'];
                        $turnoAviso = count($dot['partes']) === 1 ? $dot['partes'][0]['turno'] : null;
                    @endphp
                    <th data-day="{{ $col['day'] }}" @class(['col-dia', 'dia-sabado' => $col['isSabado'], 'dia-domingo' => $col['isDomingo'], 'dia-hoy' => $col['isHoy'], 'dia-dotacion-baja' => $bajo]) @if ($aviso) title="{{ $aviso }}" @endif>
                        <button type="button" class="dia-toggle-btn" data-day="{{ $col['day'] }}" title="Filtrar por día {{ $col['day'] }}">
                            <div>{{ $col['day'] }}</div>
                        </button>
                        @if ($bajo)
                            @if ($puedeCrearExtra)
                                <a href="{{ route('turnos-extra.index', array_filter(['crearFecha' => $col['fecha'], 'crearTurno' => $turnoAviso])) }}" class="dia-dotacion-link" title="Crear turno extra. {{ $aviso }}">!</a>
                            @else
                                <span class="dia-dotacion-marca" title="{{ $aviso }}">!</span>
                            @endif
                        @endif
                        <div class="col-dia-inicial">{{ $col['inicial'] }}</div>
                    </th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @forelse ($vista['filas'] as $fila)
                @php $gid = $fila['grupoId']; @endphp
                @if ($hayGrupo && $gid !== $ultimoGrupo)
                    <tr class="fila-grupo" data-grupo="{{ $gid ?? 'sin' }}">
                        <td class="col-agente col-grupo">{{ $gid === null ? 'Sin grupo' : 'Grupo '.$gid }}</td>
                        @foreach ($vista['columnas'] as $col)
                            <td data-day="{{ $col['day'] }}" class="col-celda col-grupo-fill"></td>
                        @endforeach
                    </tr>
                    @php $ultimoGrupo = $gid; @endphp
                @endif
                <tr @class(['fila-mia' => $fila['policiaId'] === $uid]) data-policia="{{ $fila['policiaId'] }}">
                    <td class="col-agente">{{ $fila['numeroInterno'] }}</td>
                    @foreach ($vista['columnas'] as $col)
                        @php $celda = $fila['celdas'][$col['day']]; @endphp
                        @if (!$celda)
                            <td data-day="{{ $col['day'] }}" class="col-celda celda-vacia">—</td>
                        @else
                            <td data-day="{{ $col['day'] }}"
                                class="col-celda {{ $celda['clase'] }}{{ count($celda['partes'] ?? []) > 1 ? ' is-combo' : '' }}{{ ! empty($celda['manual']) ? ' celda-ajuste-manual' : '' }}"
                                @if ($estilo = \App\Support\CuadranteMensual::estiloCombo($celda)) style="{{ $estilo }}" @endif
                                title="{{ $celda['title'] }}">@if ($esAdmin)<a href="{{ route('cuadrantes.ajuste', ['policia' => $fila['policiaId'], 'fecha' => $col['fecha']]) }}" style="color:inherit;text-decoration:none;display:block">{{ $celda['codigo'] }}</a>@else{{ $celda['codigo'] }}@endif</td>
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
                    <tr @class(['fila-cap', 'fila-mia' => (int) $cap['policia_id'] === $uid]) data-policia="{{ $cap['policia_id'] }}" data-grupo="cap">
                        <td class="col-agente" title="Cap de Policia">{{ $cap['numero_interno'] ?: ($cap['nombre'] ?: 'CP') }}</td>
                        @foreach ($vista['columnas'] as $col)
                            <td data-day="{{ $col['day'] }}" class="col-celda celda-cap" title="Cap de Policia">CP</td>
                        @endforeach
                    </tr>
                @endforeach
            @endif
            </tbody>
        </table>
    </div>

    @include('partials.leyenda', ['clase' => 'no-print', 'conCap' => count($vista['caps']) > 0, 'dotacion' => true, 'puedeCrearExtra' => $puedeCrearExtra])
</div>
</div>
@endsection

@push('scripts')
<script>
// Filtro por día: al tocar la cabecera se muestra solo esa columna.
(function () {
    var tabla = document.querySelector('.cuadrante-mensual-grid');
    if (!tabla) return;
    var activo = null;
    tabla.querySelectorAll('.dia-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var day = btn.getAttribute('data-day');
            activo = activo === day ? null : day;
            tabla.querySelectorAll('[data-day]').forEach(function (el) {
                if (el.classList.contains('dia-toggle-btn')) return;
                el.style.display = !activo || el.getAttribute('data-day') === activo ? '' : 'none';
            });
            tabla.classList.toggle('is-dia-filtrado', !!activo);
        });
    });
})();
</script>
@endpush
