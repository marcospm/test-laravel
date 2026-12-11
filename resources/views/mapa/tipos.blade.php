@extends('layouts.app')

@section('title', 'Tipos del mapa · Policía Local de Sa Pobla')

@section('content')
@php $S = \App\Services\MapaService::class; @endphp
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Tipos del mapa</h1>
            <p class="text-muted">Cualquier agente puede crear, editar o desactivar tipos. Los cambios son para todo el plantel.</p>
        </div>
        <a href="{{ route('mapa.index') }}" class="btn btn-secondary">Volver al mapa</a>
    </div>
    <div class="card mb-4"><div class="card-body">
        <h2 style="margin:0 0 .5rem;font-size:1.1rem">Nuevo tipo</h2>
        <form method="POST" action="{{ route('mapa.tipos.store') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            @csrf
            <div class="form-group" style="margin:0;flex:1;min-width:12rem"><label for="t-label">Nombre</label><input id="t-label" name="label" class="form-control" maxlength="80" required value="{{ old('label') }}"></div>
            <div class="form-group" style="margin:0;width:6rem"><label for="t-ab">Abrev.</label><input id="t-ab" name="abrev" class="form-control" maxlength="4" value="{{ old('abrev') }}"></div>
            <div class="form-group" style="margin:0;width:5rem"><label for="t-color">Color</label><input id="t-color" type="color" name="color" class="form-control" style="padding:.1rem;height:2.4rem" value="{{ old('color', '#64748b') }}"></div>
            <div class="form-group" style="margin:0"><label for="t-g">Capa</label><select id="t-g" name="grupo" class="form-control">@foreach ($S::GRUPOS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <label class="d-flex gap-1" style="align-items:center"><input type="checkbox" name="esRecorrido" value="1"> Por defecto es un tramo</label>
            <button class="btn btn-primary">Crear tipo</button>
        </form>
    </div></div>
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Tipo</th><th>Capa</th><th>Abrev. / color</th><th>Tramo</th><th>Activo</th><th>Apuntes</th><th></th></tr></thead>
            <tbody>
            @foreach ($tipos as $t)
                <tr>
                    <form method="POST" action="{{ route('mapa.tipos.update', $t['id']) }}" id="ft-{{ $t['id'] }}">@csrf</form>
                    <td data-label="Tipo"><input form="ft-{{ $t['id'] }}" name="label" class="form-control" maxlength="80" value="{{ $t['label'] }}" required aria-label="Nombre"></td>
                    <td data-label="Capa"><select form="ft-{{ $t['id'] }}" name="grupo" class="form-control" aria-label="Capa">@foreach ($S::GRUPOS as $k => $l)<option value="{{ $k }}" @selected($t['grupo'] === $k)>{{ $l }}</option>@endforeach</select></td>
                    <td data-label="Abrev. / color" class="d-flex gap-1"><input form="ft-{{ $t['id'] }}" name="abrev" class="form-control" style="width:4.5rem" maxlength="4" value="{{ $t['abrev'] }}" aria-label="Abreviatura"><input form="ft-{{ $t['id'] }}" type="color" name="color" class="form-control" style="width:3.2rem;padding:.1rem;height:2.4rem" value="{{ $t['color'] }}" aria-label="Color"></td>
                    <td data-label="Tramo"><input form="ft-{{ $t['id'] }}" type="checkbox" name="esRecorrido" value="1" @checked($t['esRecorrido']) aria-label="Tramo por defecto"></td>
                    <td data-label="Activo"><input form="ft-{{ $t['id'] }}" type="checkbox" name="activo" value="1" @checked($t['activo']) aria-label="Activo"></td>
                    <td data-label="Apuntes">{{ $usos[$t['id']] ?? 0 }}</td>
                    <td data-label="" class="d-flex gap-1" style="flex-wrap:wrap">
                        <button form="ft-{{ $t['id'] }}" class="btn btn-sm btn-primary">Guardar</button>
                        <form method="POST" action="{{ route('mapa.tipos.destroy', $t['id']) }}" onsubmit="return confirm('¿Eliminar este tipo? Si hay apuntes que lo usan, se desactivará en su lugar.')">@csrf<button class="btn btn-sm btn-danger">Eliminar</button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="text-muted" style="font-size:.85rem">Los tipos de fábrica que se eliminen vuelven a aparecer (como en la app anterior); para ocultarlos, desactívalos.</p>
    </div></div>
</div>
@endsection
