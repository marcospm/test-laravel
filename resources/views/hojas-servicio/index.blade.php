@extends('layouts.app')

@section('title', 'Hojas de servicio · Policía Local de Sa Pobla')

@section('content')
@php $CM = \App\Support\CuadranteMensual::class; $F = \App\Support\Fechas::class; @endphp
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Hojas de servicio</h1>
            <p class="text-muted">Una hoja por día y turno (anverso + reverso, 10 servicios). Cualquier agente puede seguir rellenándola.</p>
        </div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <h3>Nueva hoja</h3>
        <p class="text-muted">Por defecto es hoy; puedes elegir cualquier otro día y turno. Si ya existe, se abre la misma.</p>
        <form method="POST" action="{{ route('hojas-servicio.store') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            @csrf
            <div class="form-group"><label for="hs-fecha">Fecha</label><input id="hs-fecha" type="date" name="fecha" class="form-control" value="{{ old('fecha', $hoy) }}" required></div>
            <div class="form-group"><label for="hs-turno">Turno</label>
                <select id="hs-turno" name="turno" class="form-control" required>
                    <option value="dia" @selected(old('turno', (int) date('G') >= 18 || (int) date('G') < 6 ? 'noche' : 'dia') === 'dia')>Día</option>
                    <option value="noche" @selected(old('turno', (int) date('G') >= 18 || (int) date('G') < 6 ? 'noche' : 'dia') === 'noche')>Noche</option>
                </select></div>
            <div class="form-group"><button class="btn btn-primary">Crear / abrir hoja</button></div>
        </form>
    </div></div>

    <div class="card"><div class="card-body">
        <form method="GET" class="d-flex gap-2 mb-3" style="flex-wrap:wrap;align-items:flex-end">
            <div class="form-group"><label for="hs-mes">Mes</label><input id="hs-mes" type="month" name="mes" class="form-control" value="{{ $mes }}"></div>
            <div class="form-group"><button class="btn btn-secondary">Filtrar</button> @if ($mes)<a href="{{ route('hojas-servicio.index') }}" class="btn btn-secondary">Todas</a>@endif</div>
        </form>
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Turno</th><th>Agentes</th><th>Firmas</th><th>Última edición</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $h)
                @php $ag = \App\Services\HojaServicioService::json($h->agentes); $firm = collect($ag)->where('firmado', true)->count(); @endphp
                <tr>
                    <td data-label="Fecha">{{ $F::conDia($h->fecha) }}</td>
                    <td data-label="Turno">{{ $CM::labelTurno($h->turno) }}</td>
                    <td data-label="Agentes">{{ count($ag) }}</td>
                    <td data-label="Firmas"><span class="badge {{ count($ag) && $firm === count($ag) ? 'badge-success' : 'badge-warning' }}">{{ $firm }}/{{ count($ag) }}</span></td>
                    <td data-label="Última edición">{{ $h->actualizado_en ? $F::fechaHora(new DateTimeImmutable($h->actualizado_en)) : '—' }}@if ($h->actualizado_por_id) · núm. {{ $nums[$h->actualizado_por_id] ?? '—' }}@endif</td>
                    <td data-label="" class="d-flex gap-2" style="flex-wrap:wrap">
                        <a class="btn btn-sm btn-primary" href="{{ route('hojas-servicio.edit', $h->id) }}">Editar</a>
                        <a class="btn btn-sm btn-secondary" href="{{ route('hojas-servicio.show', $h->id) }}">Consultar</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">No hay hojas de servicio{{ $mes ? ' en ese mes' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $lista->links() }}
    </div></div>
</div>
@endsection
