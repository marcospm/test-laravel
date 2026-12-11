@extends('layouts.app')

@section('title', 'Prioridad horas extra · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="align-items:center;gap:1rem;flex-wrap:wrap">
        <div>
            <h1 style="margin:0">Prioridad horas extra {{ $anio }}</h1>
            <p class="text-muted" style="margin:0.35rem 0 0">Orden para asignar: menos horas de cobertura en el año; si empatan, más antigüedad; después, quien no está en prácticas.</p>
        </div>
        <div class="d-flex gap-2"><a href="{{ route('turnos-extra.index') }}" class="btn btn-secondary">Turnos extra</a><a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    </div>
    <form method="GET" class="d-flex gap-2 mb-4" style="flex-wrap:wrap;align-items:center">
        <select class="form-control" name="anio" style="max-width:8rem" onchange="this.form.submit()">
            @for ($y = $actual + 1; $y >= $actual - 2; $y--)<option value="{{ $y }}" @selected($y === $anio)>{{ $y }}</option>@endfor
        </select>
        @foreach (['all' => 'Todos', 'Policía' => 'Policías', 'Oficial' => 'Oficiales'] as $k => $l)
            <button class="btn btn-sm {{ $cat === $k ? 'btn-primary' : 'btn-secondary' }}" type="submit" name="cat" value="{{ $k }}">{{ $l }}</button>
        @endforeach
    </form>
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>#</th><th>Agente</th><th>Grupo</th><th>Horas</th><th>Antigüedad</th><th></th></tr></thead>
            <tbody>
            @forelse ($agentes as $n => $p)
                @php $st = $stats[(int) $p->id] ?? \App\Support\Prioridad::vacio(); @endphp
                <tr>
                    <td data-label="#">{{ $n + 1 }}</td>
                    <td data-label="Agente">Nº {{ $p->numero_interno }} {{ $p->nombre }} @if ($p->id === auth()->id())<span class="badge badge-info">Tú</span>@endif @if (isset($desbalance[(int) $p->id]))<span class="badge badge-warning">Desbalance grupo</span>@endif</td>
                    <td data-label="Grupo">{{ $p->grupo ?? '—' }}</td>
                    <td data-label="Horas">@include('turnos-extra._horas', ['st' => $st])</td>
                    <td data-label="Antigüedad">{{ $p->fecha_antiguedad ? \App\Support\Fechas::corta($p->fecha_antiguedad) : '—' }}{{ $p->en_practicas ? ' · prácticas' : '' }}</td>
                    <td data-label=""><a class="btn btn-sm btn-secondary" href="{{ route('prioridad.show', [$p->id, 'anio' => $anio]) }}">Detalle</a></td>
                </tr>
            @empty
                <tr><td colspan="6">Sin agentes.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
