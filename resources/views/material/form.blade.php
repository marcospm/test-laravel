@extends('layouts.app')

@section('title', 'Nueva petición de '.$tipo.' · Policía Local de Sa Pobla')

@php $talla = \App\Services\MaterialService::TIPOS[$tipo]['talla']; @endphp

@section('content')
<div class="container">
    <h1>Nueva petición de {{ $tipo }}</h1>
    <div class="card"><div class="card-body">
        @if (empty($catalogo))
            <p class="alert alert-warning">Todavía no hay artículos de {{ $tipo }} para pedir. El administrador debe añadirlos en Configuraciones → {{ ucfirst($tipo) }}.</p>
        @endif
        <form method="POST" action="{{ route('material.store', $tipo) }}">
            @csrf
            <div class="form-group" style="max-width:12rem"><label class="form-label">Fecha</label><input class="form-control" type="date" name="fecha" min="{{ $hoy }}" value="{{ old('fecha', $hoy) }}" required></div>
            <table class="table table-stack-mobile">
                <thead><tr><th>Artículo</th><th>Cantidad</th>@if ($talla)<th>Talla / referencia</th>@endif<th>Descripción (si es «otro»)</th></tr></thead>
                <tbody>
                @for ($i = 0; $i < 6; $i++)
                    <tr>
                        <td data-label="Artículo"><select class="form-control" name="lineas[{{ $i }}][articulo]"><option value="">—</option>@foreach ($catalogo as $k => [$l])<option value="{{ $k }}" @selected(old("lineas.$i.articulo") === $k)>{{ $l }}</option>@endforeach</select></td>
                        <td data-label="Cantidad"><input class="form-control" type="number" min="1" max="99" name="lineas[{{ $i }}][cantidad]" value="{{ old("lineas.$i.cantidad") }}" style="max-width:6rem"></td>
                        @if ($talla)<td data-label="Talla"><input class="form-control" name="lineas[{{ $i }}][talla]" maxlength="40" value="{{ old("lineas.$i.talla") }}"></td>@endif
                        <td data-label="Descripción"><input class="form-control" name="lineas[{{ $i }}][detalle]" maxlength="200" value="{{ old("lineas.$i.detalle") }}"></td>
                    </tr>
                @endfor
                </tbody>
            </table>
            <div class="form-group"><label class="form-label">Observaciones</label><textarea class="form-control" name="observaciones" rows="2" maxlength="1000">{{ old('observaciones') }}</textarea></div>
            <label class="d-flex gap-2" style="align-items:center;margin-bottom:1rem"><input type="checkbox" name="firma" value="1" required> Firmo esta petición</label>
            <div class="form-actions"><button class="btn btn-primary" type="submit" @disabled(empty($catalogo))>Enviar</button><a class="btn btn-secondary" href="{{ route('material.index', $tipo) }}">Cancelar</a></div>
        </form>
    </div></div>
</div>
@endsection
