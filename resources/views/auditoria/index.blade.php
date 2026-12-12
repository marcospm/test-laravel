@extends('layouts.app')

@section('title', 'Auditoría · Policía Local de Sa Pobla')

@php $A = \App\Http\Controllers\AuditoriaController::class; @endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4" style="flex-wrap:wrap;gap:0.75rem">
        <div>
            <h1>Auditoría</h1>
            <p class="text-muted">Misma lista para impersonar y para los ajustes manuales del cuadrante. Cada fila guarda cuándo se hizo y el tipo de cambio.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap"><a href="{{ route('auditoria', ['accion' => 'error_app']) }}" class="btn btn-secondary">Ver errores de la app</a><a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    </div>
    <div class="alert alert-info">Este listado es de solo lectura. No se puede editar ni borrar desde la aplicación. Para eliminar una fila hay que hacerlo directamente en la base de datos.</div>
    <form method="GET" class="card mb-3"><div class="card-body"><div class="balance-toolbar">
        <div class="balance-toolbar-field"><label class="form-label" for="au-accion">Acción</label>
            <select class="form-control" id="au-accion" name="accion" onchange="this.form.submit()"><option value="">Todas</option>@foreach ($acciones as $a)<option value="{{ $a }}" @selected($q['accion'] === $a)>{{ $A::etiqueta($a) }}</option>@endforeach</select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="au-desde">Desde</label><input class="form-control" type="date" id="au-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="au-hasta">Hasta</label><input class="form-control" type="date" id="au-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="au-texto">Buscar</label><input class="form-control" type="search" id="au-texto" name="texto" value="{{ $q['texto'] }}" placeholder="Administrador, agente, detalle…"></div>
    </div></div></form>
    @if ($lista->isEmpty() && ! array_filter($q))
        <p class="text-muted">Todavía no hay registros.</p>
    @else
        <div class="table-responsive"><table class="table table-stack-mobile">
            <thead><tr><th>Cuándo</th><th>Acción</th><th>Administrador</th><th>Agente</th><th>Detalle</th></tr></thead>
            <tbody>
            @forelse ($lista as $r)
                <tr @if ($r->accion === 'error_app') style="background:#fef2f2" @endif>
                    <td data-label="Cuándo" style="white-space:nowrap">{{ (new DateTimeImmutable($r->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}</td>
                    <td data-label="Acción">{{ $A::etiqueta($r->accion) }}</td>
                    <td data-label="Administrador">{{ $r->actor_label ?: ($r->actor_id ? ($nombres[(int) $r->actor_id] ?? '#'.$r->actor_id) : '—') }}</td>
                    @if ($r->es_trigger)
                        <td data-label="Agente">@if ($r->impersonando)<span title="El administrador actuaba en nombre de este agente">como {{ $nombres[$r->impersonando] ?? '#'.$r->impersonando }}</span>@else — @endif</td>
                    @else
                        <td data-label="Agente">{{ $r->objetivo_label ?: ($r->objetivo_id ? '#'.$r->objetivo_id : '—') }}</td>
                    @endif
                    <td data-label="Detalle">@if ($r->resumen)<div>{{ $r->resumen }}</div>@endif @if ($r->detalle)<div class="text-muted" style="white-space:pre-line">{{ $r->detalle }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5">Nada coincide con los filtros.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @include('partials.paginador', ['p' => $lista])
    @endif
</div>
@endsection
