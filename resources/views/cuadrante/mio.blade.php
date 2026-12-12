@extends('layouts.app')

@section('title', 'Mi cuadrante · Policía Local de Sa Pobla')

@php
    $tono = function (?array $celda) {
        if (!$celda) return null;
        $c = $celda['clase'];
        foreach (['compensacion', 'vacaciones', 'baja', 'extra', 'noche', 'libre'] as $t) {
            if (str_contains($c, $t)) return $t;
        }
        if (str_contains($c, 'celda-ap')) return 'ap';
        if (str_contains($c, 'dia') || str_contains($c, 'manana')) return 'dia';
        return null;
    };
    $colorVar = [
        'dia' => 'var(--cuad-manana-bg)', 'noche' => 'var(--cuad-noche-bg)', 'extra' => 'var(--cuad-extra-bg)',
        'libre' => 'var(--cuad-libre-bg)', 'vacaciones' => 'var(--cuad-vacaciones-bg)', 'ap' => 'var(--cuad-ap-bg)',
        'compensacion' => 'var(--cuad-compensacion-bg)', 'baja' => 'var(--cuad-baja-bg)',
    ];
    // Semanas L–D del mes.
    $primerDow = (int) date('N', strtotime($vista['mes'].'-01'));
    $celdas = array_merge(array_fill(0, $primerDow - 1, null), range(1, $vista['daysInMonth']));
    while (count($celdas) % 7) $celdas[] = null;
    $semanas = array_chunk($celdas, 7);
    $hoy = now(config('cuadrante.timezone'))->toDateString();
@endphp

@section('content')
<div class="container">
<div class="cuadrante-mensual-page is-mine-only is-mine-calendar">
    <div class="cuadrante-mensual-header d-flex justify-content-between mb-4">
        <div class="cuadrante-mensual-header-text">
            <h1>Mi cuadrante · {{ $user->etiqueta() }}</h1>
            <p class="text-muted">Día (06:00–18:00): 06:00–18:00 · Noche (18:00–06:00): 18:00–06:00</p>
        </div>
        <div class="cuadrante-mensual-actions d-flex gap-2 no-print">
            <a href="{{ route('cuadrante', ['mes' => $vista['prevMonth'], 'mine' => 1]) }}" class="btn btn-secondary" aria-label="Mes anterior">← Mes anterior</a>
            <a href="{{ route('cuadrante', ['mes' => $vista['nextMonth'], 'mine' => 1]) }}" class="btn btn-secondary" aria-label="Mes siguiente">Mes siguiente →</a>
            <a href="{{ route('cuadrante', ['mes' => $vista['mes']]) }}" class="btn btn-secondary" title="Ver el cuadrante de todo el plantel">Ver plantel</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / PDF</button>
        </div>
    </div>

    @include('partials.selector-mes')

    <h2 class="cuadrante-mensual-titulo mi-cal-titulo">{{ $vista['monthLabel'] }}</h2>
    <div class="card cuadrante-show-card mi-cal-card"><div class="card-body cuadrante-cal-table-wrap">
        <table class="table cuadrante-cal-table mi-cal-table">
            <thead><tr>@foreach (['L', 'M', 'X', 'J', 'V', 'S', 'D'] as $d)<th>{{ $d }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($semanas as $semana)
                <tr>
                @foreach ($semana as $day)
                    @if ($day === null)
                        <td class="mi-cal-day mi-cal-out"></td>
                    @else
                        @php
                            $celda = $fila['celdas'][$day] ?? null;
                            $fecha = $vista['mes'].'-'.str_pad($day, 2, '0', STR_PAD_LEFT);
                            $partes = count($celda['partes'] ?? []) > 1
                                ? array_values(array_filter(array_map(fn ($p) => $tono($p), $celda['partes'])))
                                : array_values(array_filter([$tono($celda)]));
                            $clases = ['mi-cal-day'];
                            if ($fecha === $hoy) $clases[] = 'mi-cal-hoy';
                            $estilo = '';
                            if (count($partes) === 1) {
                                $clases[] = 'mi-cal-bg-'.$partes[0];
                            } elseif (count($partes) > 1) {
                                $clases[] = 'mi-cal-bg-combo';
                                $n = count($partes);
                                $stops = [];
                                foreach ($partes as $i => $t) {
                                    $stops[] = $colorVar[$t].' '.round($i / $n * 100, 1).'% '.round(($i + 1) / $n * 100, 1).'%';
                                }
                                $estilo = 'background: linear-gradient(180deg, '.implode(', ', $stops).');';
                            }
                        @endphp
                        <td class="{{ implode(' ', $clases) }}" @if ($estilo) style="{{ $estilo }}" @endif @if ($celda) title="{{ $celda['title'] }}" @endif>
                            <div class="cal-day-num">{{ $day }}</div>
                            @if ($celda)
                                <span class="mi-cal-codigos" title="{{ $celda['title'] }}">{{ $celda['codigo'] }}</span>
                            @endif
                        </td>
                    @endif
                @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>

    @if (!$fila)
        <p class="text-muted text-center">No tienes días asignados en este mes.</p>
    @endif

    @include('partials.leyenda')
</div>
</div>
@endsection
