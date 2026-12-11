@extends('layouts.app')

@section('title', 'Auditoría · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div><h1>Auditoría</h1><p class="text-muted">Registro de acciones sensibles (impersonación, ajustes manuales, cuadrantes, configuración…). No se puede modificar desde la app.</p></div>
        <div class="d-flex gap-2"><a href="{{ route('auditoria', ['accion' => 'error_app']) }}" class="btn btn-secondary">Ver errores de la app</a><a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    </div>
    <form method="GET" class="card mb-4"><div class="card-body d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
        <div class="form-group" style="flex:1;min-width:12rem"><label class="form-label">Buscar</label><input class="form-control" type="search" name="texto" value="{{ $q['texto'] }}"></div>
        <div class="form-group"><label class="form-label">Acción</label><select class="form-control" name="accion"><option value="">Todas</option>@foreach ($acciones as $a)<option @selected($q['accion'] === $a)>{{ $a }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label">Desde</label><input class="form-control" type="date" name="desde" value="{{ $q['desde'] }}"></div>
        <div class="form-group"><label class="form-label">Hasta</label><input class="form-control" type="date" name="hasta" value="{{ $q['hasta'] }}"></div>
        <button class="btn btn-secondary" type="submit">Filtrar</button>
    </div></form>
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Quién</th><th>Acción</th><th>Resumen</th></tr></thead>
            <tbody>
            @forelse ($lista as $r)
                <tr @if ($r->accion === 'error_app') style="background:#fef2f2" @endif>
                    <td data-label="Fecha" style="white-space:nowrap">{{ (new DateTimeImmutable($r->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}</td>
                    <td data-label="Quién">{{ $r->actor_label ?: ($r->actor_id ? '#'.$r->actor_id : '—') }}</td>
                    <td data-label="Acción"><code>{{ $r->accion }}</code></td>
                    <td data-label="Resumen">{{ $r->resumen }}@if ($r->detalle)<br><small class="text-muted">{{ $r->detalle }}</small>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4">Sin registros.</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
