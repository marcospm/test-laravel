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
    @if (count($pendientes))
        <div class="card mb-4" style="border-color:#fcd34d;background:#fffbeb"><div class="card-body">
            <h2 style="margin:0 0 0.5rem;font-size:1.05rem">Pendiente de tu respuesta ({{ count($pendientes) }})</h2>
            @foreach ($pendientes as $p)
                <a href="{{ $p['url'] }}" class="d-flex gap-2" style="justify-content:space-between;padding:0.45rem 0;border-bottom:1px solid #fde68a;color:inherit;text-decoration:none;flex-wrap:wrap">
                    <strong>{{ $p['titulo'] }}</strong><span class="text-muted">{{ $p['detalle'] }} →</span></a>
            @endforeach
        </div></div>
    @endif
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
    @php($hayPendientesMigrar = collect([$usuario, $supervisor, $adminSecciones])->flatten(1)->filter()->flatMap(fn ($s) => $s['botones'] ?? [])->contains(fn ($b) => ! $b['migrado']))
    @if ($hayPendientesMigrar)
        <p class="text-muted" style="margin-top:1rem;font-size:0.9rem">Los accesos marcados con ⏳ todavía se están pasando a esta versión.</p>
    @endif
</div>
@endsection
