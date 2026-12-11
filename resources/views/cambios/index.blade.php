@extends('layouts.app')

@section('title', ($historial ? 'Historial de cambios' : 'Cambios de turno').' · Policía Local de Sa Pobla')

@php
    $resumen = function ($s) {
        $g = fn ($n, $grupo) => e($n ?: '—').($grupo !== null ? ' · G'.$grupo : '');
        if (($s->tipo ?? '') === 'cobertura') {
            return 'Nº '.$g($s->num_sol, $s->grupo_sol).' '.e(\App\Support\CuadranteMensual::labelTurno($s->turno_solicitante)).' ('.e(\App\Support\Fechas::conDia($s->fecha_solicitante)).')'
                .' ← cubre Nº '.$g($s->num_dest, $s->grupo_dest).' <em>(cobertura)</em>';
        }
        return 'Nº '.$g($s->num_sol, $s->grupo_sol).' '.e(\App\Support\CuadranteMensual::labelTurno($s->turno_solicitante)).' ('.e(\App\Support\Fechas::conDia($s->fecha_solicitante)).')'
            .' ↔ Nº '.$g($s->num_dest, $s->grupo_dest).' '.e($s->turno_destinatario === 'libre' ? 'Libre' : \App\Support\CuadranteMensual::labelTurno($s->turno_destinatario)).' ('.e(\App\Support\Fechas::conDia($s->fecha_destinatario)).')';
    };
    $estado = fn ($v) => \App\Services\CambioTurnoService::ESTADOS[$v] ?? [$v, 'badge-secondary'];
@endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="align-items:center;gap:1rem;flex-wrap:wrap">
        <div>
            <h1 style="margin:0">{{ $historial ? 'Historial de cambios de turno' : 'Cambios de turno' }}</h1>
            @if ($pendientes->count())
                <p class="text-muted" style="margin:0.35rem 0 0">Tienes <strong>{{ $pendientes->count() }}</strong> cambio(s) pendientes de tu respuesta.</p>
            @endif
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            @unless ($historial)<a href="{{ route('cambios.create') }}" class="btn btn-primary">Nuevo cambio</a>@endunless
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    @if ($pendientes->count())
        <div class="card mb-4" style="border-color:#bfdbfe;background:#eff6ff"><div class="card-body">
            <h2 style="margin:0 0 0.75rem;font-size:1.05rem;color:#1e40af">Pendientes de tu respuesta</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Resumen</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($pendientes as $s)
                    <tr>
                        <td data-label="Resumen">{!! $resumen($s) !!}</td>
                        <td data-label="Estado"><span class="badge {{ $estado($s->estado)[1] }}">{{ $estado($s->estado)[0] }}</span></td>
                        <td data-label="" style="white-space:nowrap"><a href="{{ route('cambios.show', $s->id) }}" class="btn btn-sm btn-primary">Ver y responder</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif

    <form method="GET" class="card mb-3"><div class="card-body"><div class="balance-toolbar">
        @if ($historial)
            <div class="balance-toolbar-field">
                <label class="form-label" for="flt-policia">Policía</label>
                <select class="form-control" id="flt-policia" name="policia" onchange="this.form.submit()">
                    <option value="all">Todos</option>
                    @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected($q['policia'] == $a->id)>{{ $a->numero_interno }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="balance-toolbar-field">
            <label class="form-label" for="flt-estado">Estado</label>
            <select class="form-control" id="flt-estado" name="estado" onchange="this.form.submit()">
                <option value="all">Todos</option>
                @foreach (\App\Services\CambioTurnoService::ESTADOS as $v => [$etq])<option value="{{ $v }}" @selected($q['estado'] === $v)>{{ $etq }}</option>@endforeach
            </select>
        </div>
        <div class="balance-toolbar-field"><label class="form-label" for="flt-desde">Desde</label><input class="form-control" type="date" id="flt-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="flt-hasta">Hasta</label><input class="form-control" type="date" id="flt-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="flt-texto">Buscar</label><input class="form-control" type="search" id="flt-texto" name="texto" value="{{ $q['texto'] }}" placeholder="{{ $historial ? 'ID, nº, nombre o motivo' : 'Nº agente, motivo…' }}"></div>
    </div>
    @if ($historial)<div class="balance-list-meta"><span>{{ $lista->total() }} resultado(s)</span> <span class="text-muted">·</span> <span class="text-muted">Total historial: {{ $total }}</span></div>@endif
    </div></form>

    <div class="card"><div class="card-body">
        @if ($historial)
            <table class="table table-stack-mobile">
                <thead><tr><th>ID</th><th>Agentes</th><th>Fechas</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($lista as $s)
                    @php $cob = ($s->tipo ?? '') === 'cobertura'; @endphp
                    <tr>
                        <td data-label="ID">{{ $s->id }}</td>
                        <td data-label="Agentes">{{ $s->num_sol ?: '—' }} {{ $cob ? '←' : '↔' }} {{ $s->num_dest ?: '—' }}@if ($cob) <em>(cobertura)</em>@endif</td>
                        <td data-label="Fechas">{{ \App\Support\Fechas::conDia($s->fecha_solicitante) }}@unless ($cob) ↔ {{ \App\Support\Fechas::conDia($s->fecha_destinatario) }}@endunless</td>
                        <td data-label="Estado"><span class="badge {{ $estado($s->estado)[1] }}">{{ $estado($s->estado)[0] }}</span></td>
                        <td data-label=""><a href="{{ route('cambios.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">Vacío.</td></tr>
                @endforelse
                </tbody>
            </table>
        @else
            @if ($pendientes->count())<h2 style="margin:0 0 0.75rem;font-size:1.05rem">Resto de solicitudes</h2>@endif
            <table class="table table-stack-mobile">
                <thead><tr><th>Resumen</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($lista as $s)
                    <tr>
                        <td data-label="Resumen">{!! $resumen($s) !!}</td>
                        <td data-label="Estado"><span class="badge {{ $estado($s->estado)[1] }}">{{ $estado($s->estado)[0] }}</span></td>
                        <td data-label="" style="white-space:nowrap"><a href="{{ route('cambios.show', $s->id) }}" class="btn btn-sm btn-secondary">Ver</a></td>
                    </tr>
                @empty
                    <tr><td colspan="3">Sin solicitudes.</td></tr>
                @endforelse
                </tbody>
            </table>
        @endif
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
