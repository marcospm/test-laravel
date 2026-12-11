@extends('layouts.app')

@section('title', 'Hojas enviadas · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Hojas de horas extra</h1>
            <p class="text-muted">Las enviadas por el plantel. Márcalas de una en una cuando ya las hayas tramitado.</p>
        </div>
        <a href="{{ route('turnos-extra.index') }}" class="btn btn-secondary">Volver</a>
    </div>
    <div class="d-flex gap-2 mb-3">
        <a class="btn btn-sm {{ $estado === 'enviada' ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('hojas.pendientes') }}">Pendientes</a>
        <a class="btn btn-sm {{ $estado === 'procesada' ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('hojas.pendientes', ['estado' => 'procesada']) }}">Procesadas</a>
    </div>
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Agente</th><th>Turno</th><th>Horas</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $h)
                @php $d = \App\Services\HojaHorasExtraService::datos($h); @endphp
                <tr>
                    <td data-label="Fecha">{{ \App\Support\Fechas::corta($h->fecha) }}@if (($h->fecha_fin ?? null) && substr($h->fecha_fin, 0, 10) !== substr($h->fecha, 0, 10)) – {{ \App\Support\Fechas::corta($h->fecha_fin) }}@endif</td>
                    <td data-label="Agente">{{ $nums[$h->policia_id] ?? $h->policia_id }}</td>
                    <td data-label="Turno">{{ $h->municipio }} · {{ $h->hora_inicio ? $h->hora_inicio.'–'.$h->hora_fin : \App\Support\CuadranteMensual::labelTurno($h->turno) }}</td>
                    <td data-label="Horas">{{ ($d['totalHores'] ?? '') ?: '—' }}</td>
                    <td data-label="Estado">@include('hojas-horas-extra._estado', ['estado' => $h->estado])</td>
                    <td data-label="" class="d-flex gap-2" style="flex-wrap:wrap">
                        <a class="btn btn-sm btn-secondary" href="{{ route('hojas.show', $h->id) }}">Ver</a>
                        <a class="btn btn-sm btn-secondary" href="{{ route('hojas.show', [$h->id, 'imprimir' => 1]) }}" target="_blank" rel="noopener">Imprimir</a>
                        <a class="btn btn-sm btn-secondary" href="{{ route('hojas.show', [$h->id, 'pdf' => 1]) }}">PDF</a>
                        @if ($h->estado === 'enviada')
                            <form method="POST" action="{{ route('hojas.procesar', $h->id) }}" onsubmit="return confirm('¿Marcar como procesada la hoja de {{ $nums[$h->policia_id] ?? '' }} del {{ \App\Support\Fechas::corta($h->fecha) }}?')">@csrf<button class="btn btn-sm btn-primary" type="submit">Procesada</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">{{ $estado === 'procesada' ? 'No hay hojas procesadas.' : 'No hay hojas pendientes.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
