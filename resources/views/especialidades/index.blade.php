@extends('layouts.app')

@section('title', 'Especialidades · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div><h1>Especialidades</h1><p class="text-muted">Quién puede reportar horas de cada especialidad en «Turnos específicos».</p></div>
        <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
    </div>

    <details class="card mb-4"><summary class="card-body" style="cursor:pointer"><strong>+ Nueva especialidad</strong></summary>
        <form method="POST" action="{{ route('especialidades.store') }}" class="card-body d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            @csrf
            <div class="form-group"><label class="form-label">Código</label><input class="form-control" name="codigo" required maxlength="40" placeholder="viogen"></div>
            <div class="form-group"><label class="form-label">Nombre</label><input class="form-control" name="nombre" required maxlength="120" placeholder="VioGén"></div>
            <div class="form-group" style="flex:1"><label class="form-label">Descripción</label><input class="form-control" name="descripcion" maxlength="500"></div>
            <button class="btn btn-primary" type="submit">Crear</button>
        </form>
    </details>

    @forelse ($lista as $e)
        @php $suyos = collect($asig[$e->id] ?? [])->pluck('policia_id')->map(fn ($i) => (int) $i); @endphp
        <div class="card mb-4"><div class="card-body">
            <div class="d-flex justify-content-between" style="flex-wrap:wrap;gap:0.5rem">
                <h2 style="font-size:1.1rem;margin:0">{{ $e->nombre }} <small class="text-muted">({{ $e->codigo }})</small> @unless ($e->activo)<span class="badge badge-secondary">Inactiva</span>@endunless</h2>
                <form method="POST" action="{{ route('especialidades.destroy', $e->id) }}">@csrf<button class="btn btn-sm btn-danger" type="submit" onclick="return confirm('¿Eliminar la especialidad? Si ya tiene horas reportadas, desactívala en su lugar.')">Eliminar</button></form>
            </div>
            @if ($e->descripcion)<p class="text-muted">{{ $e->descripcion }}</p>@endif
            <p style="margin:0.5rem 0"><strong>Agentes:</strong>
                @forelse ($suyos as $pid)
                    <span class="d-inline-flex gap-2" style="align-items:center;margin-right:0.5rem">Nº {{ $nums[$pid] ?? $pid }}
                        <form method="POST" action="{{ route('especialidades.quitar', [$e->id, $pid]) }}" style="display:inline">@csrf<button class="btn btn-sm btn-secondary" type="submit" title="Quitar" onclick="return confirm('¿Quitar la especialidad a este agente?')">×</button></form>
                    </span>
                @empty
                    <span class="text-muted">ninguno</span>
                @endforelse
            </p>
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                @if ($e->activo)
                    <form method="POST" action="{{ route('especialidades.asignar', $e->id) }}" class="d-flex gap-2" style="align-items:flex-end">
                        @csrf
                        <select class="form-control" name="policia_id" required>
                            <option value="">Añadir agente…</option>
                            @foreach ($agentes as $a)@unless ($suyos->contains((int) $a->id))<option value="{{ $a->id }}">Nº {{ $a->numero_interno }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endunless @endforeach
                        </select>
                        <button class="btn btn-sm btn-primary" type="submit">Añadir</button>
                    </form>
                @endif
                <details class="accion-motivo"><summary class="btn btn-sm btn-secondary">Editar</summary>
                    <form method="POST" action="{{ route('especialidades.update', $e->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label">Código</label><input class="form-control" name="codigo" required value="{{ $e->codigo }}">
                        <label class="form-label">Nombre</label><input class="form-control" name="nombre" required value="{{ $e->nombre }}">
                        <label class="form-label">Descripción</label><input class="form-control" name="descripcion" value="{{ $e->descripcion }}">
                        <label class="d-flex gap-2" style="align-items:center;margin:0.5rem 0"><input type="checkbox" name="activo" value="1" @checked($e->activo)> Activa</label>
                        <button class="btn btn-primary" type="submit">Guardar</button>
                    </div></form>
                </details>
            </div>
        </div></div>
    @empty
        <p class="text-muted">No hay especialidades. Crea la primera.</p>
    @endforelse
</div>
@endsection
