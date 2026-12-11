@extends('layouts.app')

@section('title', ucfirst($tipo).' · Policía Local de Sa Pobla')

@php $fila = fn ($s) => '<td data-label="Fecha">'.e(\App\Support\Fechas::corta($s->fecha)).'</td><td data-label="Artículos">'.e(collect(\App\Services\MaterialService::lineas($s))->map(fn ($l) => $l['cantidad'].' × '.$l['label'])->implode(', ')).'</td>'; @endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <h1>{{ ucfirst($tipo) }}</h1>
        <div class="d-flex gap-2">@if ($hayResponsables)<a href="{{ route('material.create', $tipo) }}" class="btn btn-primary">Nueva petición</a>@endif<a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    </div>
    @unless ($hayResponsables)<p class="alert alert-warning">Todavía no hay responsable de {{ $tipo }}. El administrador lo indica en Configuraciones.</p>@endunless
    @foreach (['Pendientes de revisar' => $pendientes, 'Mis peticiones' => $mias, 'Historial' => $historial] as $titulo => $lista)
        @if ($lista->count() || $titulo === 'Mis peticiones')
            <div class="card mb-4"><div class="card-body">
                <h2 style="font-size:1.05rem;margin:0 0 0.5rem">{{ $titulo }}</h2>
                <table class="table table-stack-mobile"><thead><tr>@if ($titulo !== 'Mis peticiones')<th>Agente</th>@endif<th>Fecha</th><th>Artículos</th><th>Estado</th><th></th></tr></thead><tbody>
                @forelse ($lista as $s)
                    <tr>@if ($titulo !== 'Mis peticiones')<td data-label="Agente">Nº {{ $nums[$s->solicitante_id] ?? '?' }}</td>@endif{!! $fila($s) !!}
                        <td data-label="Estado">@include('partials.estado', ['estado' => $s->estado])</td>
                        <td data-label=""><a class="btn btn-sm btn-secondary" href="{{ route('material.show', [$tipo, $s->id]) }}">Ver</a></td></tr>
                @empty
                    <tr><td colspan="5">Sin peticiones.</td></tr>
                @endforelse
                </tbody></table>
            </div></div>
        @endif
    @endforeach
</div>
@endsection
