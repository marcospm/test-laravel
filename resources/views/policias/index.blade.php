@extends('layouts.app')

@section('title', 'Policías · Policía Local de Sa Pobla')

@php $rolLabel = \App\Services\PoliciaAdminService::ROLES; @endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div><h1>Policías</h1><p class="text-muted">Alta, edición y baja lógica de usuarios.</p></div>
        <div class="d-flex gap-2"><a href="{{ route('policias.create') }}" class="btn btn-primary">Nuevo policía</a><a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    </div>
    <form method="GET" class="card mb-4"><div class="card-body d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
        <div class="form-group" style="flex:1;min-width:12rem"><label class="form-label">Buscar</label><input class="form-control" type="search" name="texto" value="{{ $f['texto'] }}" placeholder="Nº, usuario, nombre…"></div>
        <div class="form-group"><label class="form-label">Rol</label><select class="form-control" name="rol"><option value="all">Todos</option>@foreach ($rolLabel as $k => $l)<option value="{{ $k }}" @selected($f['rol'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label">Grupo</label><select class="form-control" name="grupo"><option value="all">Todos</option><option value="sin" @selected($f['grupo'] === 'sin')>Sin grupo</option>@foreach ($grupos as $g)<option value="{{ $g }}" @selected($f['grupo'] === (string) $g)>Grupo {{ $g }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label">Estado</label><select class="form-control" name="estado">@foreach (['activos' => 'Activos', 'inactivos' => 'Inactivos', 'todos' => 'Activos e inactivos', 'eliminados' => 'Eliminados'] as $k => $l)<option value="{{ $k }}" @selected($f['estado'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn btn-secondary" type="submit">Filtrar</button>
    </div></form>
    <div class="card"><div class="card-body">
        <p class="text-muted">{{ $lista->count() }} policía(s)</p>
        <table class="table table-stack-mobile">
            <thead><tr><th>Nº</th><th>Nombre</th><th>Categoría</th><th>Grupo</th><th>Roles</th><th>Depende de</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $p)
                <tr>
                    <td data-label="Nº">{{ $p->numero_interno }}</td>
                    <td data-label="Nombre">{{ $p->nombre ?: $p->username }} @if ($p->activo === false)<span class="badge badge-secondary">Inactivo</span>@endif @unless ($p->auth_user_id)<span class="badge badge-warning" title="No puede iniciar sesión">Sin acceso</span>@endunless</td>
                    <td data-label="Categoría">{{ $p->categoria }}</td>
                    <td data-label="Grupo">{{ $p->grupo ?? '—' }}</td>
                    <td data-label="Roles">{{ collect($p->roles())->map(fn ($r) => $rolLabel[$r] ?? str_replace(['ROLE_RESPONSABLE_VESTUARIO', 'ROLE_RESPONSABLE_ARMAMENTO'], ['Resp. vestuario', 'Resp. armamento'], $r))->implode(', ') }}</td>
                    <td data-label="Depende de">{{ $p->depende_de_id ? 'Nº '.($nums[$p->depende_de_id] ?? $p->depende_de_id) : '—' }}</td>
                    <td data-label="" class="d-flex gap-2" style="flex-wrap:wrap">
                        @unless ($p->eliminado)
                            <a class="btn btn-sm btn-secondary" href="{{ route('policias.edit', $p->id) }}">Editar</a>
                            @if ($p->id !== auth()->id() && $p->activo !== false)
                                <form method="POST" action="{{ route('policias.impersonar', $p->id) }}">@csrf<button class="btn btn-sm btn-secondary" type="submit" onclick="return confirm('¿Entrar como Nº {{ $p->numero_interno }}? Verás y usarás la aplicación igual que esa persona. Quedará registrado en Auditoría.')">Entrar como</button></form>
                            @endif
                            @if ($p->id !== auth()->id())
                                <form method="POST" action="{{ route('policias.destroy', $p->id) }}">@csrf<button class="btn btn-sm btn-danger" type="submit" onclick="return confirm('¿Marcar a Nº {{ $p->numero_interno }} como eliminado? No podrá entrar; su historial se conserva.')">Eliminar</button></form>
                            @endif
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">Sin resultados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
