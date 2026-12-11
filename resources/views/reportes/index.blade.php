@extends('layouts.app')

@section('title', 'Reportes · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Reportes</h1>
            <p class="text-muted">Informes con filtros por fechas y exportación/impresión. Todos ven los mismos datos de plantilla.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
    </div>
    <div class="modulos-grid" style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(16rem,1fr))">
        @foreach ($tipos as $k => [$t, $d])
            <a href="{{ route('reportes.ver', $k) }}" class="card" style="text-decoration:none;color:inherit"><div class="card-body">
                <h2 style="margin:0 0 .5rem;font-size:1.15rem">{{ $t }}</h2><p class="text-muted" style="margin:0">{{ $d }}</p>
            </div></a>
        @endforeach
        <a href="{{ route('reportes.balance') }}" class="card" style="text-decoration:none;color:inherit"><div class="card-body">
            <h2 style="margin:0 0 .5rem;font-size:1.15rem">Balance de servicios</h2><p class="text-muted" style="margin:0">Cobertura acumulada por agente, con impresión/PDF.</p>
        </div></a>
        <a href="{{ route('informes-fds.index') }}" class="card" style="text-decoration:none;color:inherit"><div class="card-body">
            <h2 style="margin:0 0 .5rem;font-size:1.15rem">Informe fin de semana</h2><p class="text-muted" style="margin:0">Comunicados vie–dom guardados.</p>
        </div></a>
    </div>
</div>
@endsection
