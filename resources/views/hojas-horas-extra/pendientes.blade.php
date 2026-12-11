@extends('layouts.app')

@section('title', 'Hojas enviadas · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <h1>Hojas de horas extra {{ $estado === 'procesada' ? 'procesadas' : 'enviadas' }}</h1>
        <div class="d-flex gap-2">
            <a class="btn btn-sm {{ $estado === 'enviada' ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('hojas.pendientes') }}">Pendientes</a>
            <a class="btn btn-sm {{ $estado === 'procesada' ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('hojas.pendientes', ['estado' => 'procesada']) }}">Procesadas</a>
            <a href="{{ route('hojas.index') }}" class="btn btn-sm btn-secondary">Volver</a>
        </div>
    </div>
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Fecha</th><th>Turno</th><th>Horas</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $h)
                @php $d = \App\Services\HojaHorasExtraService::datos($h); @endphp
                <tr>
                    <td data-label="Agente">Nº {{ $nums[$h->policia_id] ?? $h->policia_id }}</td>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($h->fecha) }}</td>
                    <td data-label="Turno">{{ $h->municipio }} · {{ $h->hora_inicio ? $h->hora_inicio.'–'.$h->hora_fin : \App\Support\CuadranteMensual::labelTurno($h->turno) }}</td>
                    <td data-label="Horas">{{ $d['totalHores'] ?? '' }}</td>
                    <td data-label="" class="d-flex gap-2" style="flex-wrap:wrap">
                        <a class="btn btn-sm btn-secondary" href="{{ route('hojas.show', $h->id) }}">Ver / PDF</a>
                        @if ($h->estado === 'enviada')
                            <form method="POST" action="{{ route('hojas.procesar', $h->id) }}">@csrf<button class="btn btn-sm btn-primary" type="submit">Marcar procesada</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No hay hojas.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
