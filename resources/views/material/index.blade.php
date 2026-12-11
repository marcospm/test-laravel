@extends('layouts.app')

@section('title', ucfirst($tipo).' · Policía Local de Sa Pobla')

@php
    $art = fn ($s) => collect(\App\Services\MaterialService::lineas($s))->map(fn ($l) => $l['cantidad'].' × '.$l['label'].(! empty($l['talla']) ? ' ('.$l['talla'].')' : ''))->implode(', ');
    $conAgente = $vista !== 'mias';
    $conEstado = $vista !== 'pendientes';
    $cols = 2 + ($conAgente ? 1 : 0) + ($conEstado ? 1 : 0) + 1;
@endphp

@section('content')
<div class="container">
    @include('material._nav', ['activa' => $vista])
    @if ($vista === 'mias')
        <div class="d-flex justify-content-between mb-4 page-actions">
            <div><h1>Peticiones de {{ $tipo }}</h1><p class="text-muted">Formulario online equivalente a la petició en paper.</p></div>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    @elseif ($vista === 'pendientes')
        <h1>Pendientes de {{ $tipo }}</h1>
        <p class="text-muted">Solo visibles para el responsable de {{ $tipo }}.</p>
    @else
        <h1>Historial de {{ $tipo }}</h1>
        <p class="text-muted">Visible para responsable de {{ $tipo }}, supervisores y administradores.</p>
    @endif
    @unless ($hayResponsables)<p class="alert alert-warning">Todavía no hay responsable de {{ $tipo }}. El administrador lo indica en Configuraciones.</p>@endunless

    <form method="GET" class="card mb-3"><div class="card-body"><div class="balance-toolbar">
        <input type="hidden" name="vista" value="{{ $vista }}">
        @if ($conEstado)
            <div class="balance-toolbar-field"><label class="form-label" for="m-estado">Estado</label>
                <select class="form-control" id="m-estado" name="estado" onchange="this.form.submit()"><option value="all">Todos</option>@foreach (\App\Support\Ausencias::ESTADOS as $v => [$e])<option value="{{ $v }}" @selected($q['estado'] === $v)>{{ $e }}</option>@endforeach</select></div>
        @endif
        <div class="balance-toolbar-field"><label class="form-label" for="m-desde">Desde</label><input class="form-control" type="date" id="m-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="m-hasta">Hasta</label><input class="form-control" type="date" id="m-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="m-texto">Buscar</label><input class="form-control" type="search" id="m-texto" name="texto" value="{{ $q['texto'] }}" placeholder="{{ $vista === 'mias' ? 'Artículos, fecha…' : 'Nº agente, artículos…' }}"></div>
    </div></div></form>

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th>@if ($conAgente)<th>Agente</th>@endif<th>Artículos</th>@if ($conEstado)<th>Estado</th>@endif<th></th></tr></thead>
            <tbody>
            @forelse ($lista as $s)
                <tr>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($s->fecha) }}</td>
                    @if ($conAgente)<td data-label="Agente">{{ $nums[$s->solicitante_id] ?? '—' }}</td>@endif
                    <td data-label="Artículos">{{ $art($s) }}</td>
                    @if ($conEstado)<td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>@endif
                    <td data-label=""><a class="btn btn-sm {{ $vista === 'pendientes' ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('material.show', [$tipo, $s->id]) }}">{{ $vista === 'pendientes' ? 'Revisar' : 'Ver' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="{{ $cols }}" class="text-muted">{{ ['mias' => 'Aún no tienes peticiones.', 'pendientes' => 'No hay peticiones pendientes.', 'historial' => 'Sin historial.'][$vista] }}</td></tr>
            @endforelse
            </tbody>
        </table>
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection
