@extends('layouts.app')

@section('title', 'Inicio · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="mb-4">
        <h1>Bienvenido, {{ $saludo }}</h1>
        <p class="text-muted">
            Rol: <strong>{{ $rol }}</strong>
            · Categoría: <strong>{{ $user->categoria }}</strong>
        </p>
    </div>
    <div class="modulos-grid">
        <section class="modulo-card modulo-cuadrante">
            <div class="modulo-card-header">
                <span class="modulo-icono" aria-hidden="true">📅</span>
                <div>
                    <h2 class="modulo-titulo">Gestión del servicio</h2>
                    <p class="modulo-descripcion">Cuadrante, permisos, horas, informes, material y buzón.</p>
                </div>
            </div>
            <div class="modulo-card-body modulo-acciones-por-rol">
                @if ($usuario)
                    @include('partials.dashboard-grupo', ['titulo' => $admin ? 'Operativa diaria' : 'Usuario', 'secciones' => $usuario, 'clase' => ''])
                @endif
                @if ($supervisor)
                    @include('partials.dashboard-grupo', ['titulo' => 'Supervisor', 'secciones' => $supervisor, 'clase' => 'oficial'])
                @endif
                @if ($adminSecciones)
                    @include('partials.dashboard-grupo', ['titulo' => 'Gestión de administrador', 'secciones' => $adminSecciones, 'clase' => 'admin'])
                @endif
                @if (!$usuario && !$supervisor && !$adminSecciones)
                    <p class="text-muted">No hay accesos visibles.</p>
                @endif
            </div>
        </section>
    </div>
    <p class="text-muted" style="margin-top:1rem;font-size:0.9rem">
        Los accesos marcados con ⏳ todavía se están pasando a esta versión.
    </p>
</div>
@endsection
