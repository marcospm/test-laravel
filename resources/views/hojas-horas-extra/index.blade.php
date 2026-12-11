@extends('layouts.app')

@section('title', 'Hojas de horas extra · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Mis hojas de horas extra</h1>
            <p class="text-muted">Una hoja por cada turno extra que tienes asignado. Al enviarla queda disponible (para imprimir o en PDF) para quien gestiona los turnos extra.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            @if ($gestor)<a href="{{ route('hojas.pendientes') }}" class="btn btn-primary">Hojas enviadas{{ $pendientes ? " ({$pendientes})" : '' }}</a>@endif
            <a href="{{ route('turnos-extra.index') }}" class="btn btn-secondary">Turnos extra</a>
        </div>
    </div>
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Turno</th><th>Motivo</th><th>Hoja</th><th></th></tr></thead>
            <tbody>
            @forelse ($asig as $a)
                @php $h = $hojas[$a['origen'].'|'.$a['referencia_id']] ?? null; @endphp
                <tr>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($a['fecha']) }}@if ($a['fecha_fin'] !== $a['fecha']) – {{ \App\Support\Fechas::corta($a['fecha_fin']) }}@endif</td>
                    <td data-label="Turno">{{ $a['municipio'] }} · {{ $a['hora_inicio'] ? $a['hora_inicio'].'–'.$a['hora_fin'] : \App\Support\CuadranteMensual::labelTurno($a['turno']) }}</td>
                    <td data-label="Motivo">{{ $a['motivo'] }}</td>
                    <td data-label="Hoja">@include('hojas-horas-extra._estado', ['estado' => $h->estado ?? null])</td>
                    <td data-label="" class="d-flex gap-2" style="flex-wrap:wrap">
                        <a class="btn btn-sm {{ $h ? 'btn-secondary' : 'btn-primary' }}" href="{{ route('hojas.form', [$a['origen'], $a['referencia_id']]) }}">{{ $h ? 'Editar' : 'Rellenar' }}</a>
                        @if ($h && $h->estado !== 'borrador')<a class="btn btn-sm btn-secondary" href="{{ route('hojas.show', $h->id) }}">Ver / PDF</a>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No tienes turnos extra asignados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
