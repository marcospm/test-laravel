@extends('layouts.app')

@php
    $v = fn ($k, $def = '') => old($k, $d[$k] ?? $def);
    $titulo = $modo === 'nuevo' ? 'Nuevo turno extra' : 'Editar turno extra';
    $esLocal = $origen === 'local';
@endphp

@section('title', $titulo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>{{ $titulo }}</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $modo === 'nuevo' ? route('turnos-extra.store') : route('turnos-extra.update', $ref) }}" id="te-form">
            @csrf
            <div class="form-group">
                <label class="form-label" for="te-mun">Municipio</label>
                @if ($modo === 'nuevo' && $puedeMunicipal)
                    <input class="form-control" id="te-mun" name="municipio" list="te-muns" value="{{ $v('municipio', 'Sa Pobla') }}" required>
                    <datalist id="te-muns"><option value="Sa Pobla"></datalist>
                    <p class="form-help">«Sa Pobla» entra en el cuadrante. Otro municipio no entra en el cuadrante pero cuenta horas.</p>
                @elseif ($modo === 'nuevo')
                    <input class="form-control" id="te-mun" value="Sa Pobla" disabled><input type="hidden" name="municipio" value="Sa Pobla">
                    <p class="form-help">Los turnos en otros municipios los crea el administrador o el supervisor.</p>
                @else
                    <input class="form-control" id="te-mun" name="municipio" value="{{ $v('municipio') }}" {{ $esLocal ? 'readonly' : 'required' }}>
                @endif
            </div>
            <div class="form-group">
                <span class="form-label">Horario</span>
                <label class="d-flex gap-2" style="align-items:center"><input type="radio" name="modalidad" value="turno12" @checked($v('modalidad', 'turno12') === 'turno12')> Turno de 12 h (día o noche)</label>
                <label class="d-flex gap-2" style="align-items:center"><input type="radio" name="modalidad" value="rango" @checked($v('modalidad') === 'rango')> Rango de horas</label>
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group">
                    <label class="form-label" for="te-fecha">Fecha</label>
                    <input class="form-control" type="date" id="te-fecha" name="fecha" required value="{{ $v('fecha') }}">
                </div>
                <div class="form-group" data-solo="otro">
                    <label class="form-label" for="te-ffin">Hasta (varios días)</label>
                    <input class="form-control" type="date" id="te-ffin" name="fecha_fin" value="{{ $v('fecha_fin') }}">
                </div>
            </div>
            <div class="form-group" data-modo="turno12">
                <label class="form-label" for="te-turno">Turno</label>
                <select class="form-control" id="te-turno" name="turno">
                    <option value="dia" @selected($v('turno', 'dia') === 'dia')>Día (06:00–18:00)</option>
                    <option value="noche" @selected($v('turno') === 'noche')>Noche (18:00–06:00)</option>
                </select>
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap" data-modo="rango">
                <div class="form-group"><label class="form-label" for="te-hi">Desde</label><input class="form-control" type="time" id="te-hi" name="hora_inicio" value="{{ $v('hora_inicio') }}"></div>
                <div class="form-group"><label class="form-label" for="te-hf">Hasta</label><input class="form-control" type="time" id="te-hf" name="hora_fin" value="{{ $v('hora_fin') }}"></div>
            </div>
            <div class="form-group" style="max-width:12rem">
                <label class="form-label" for="te-plazas">Plazas</label>
                <input class="form-control" type="number" min="1" max="50" id="te-plazas" name="plazas" value="{{ $v('plazas', $modo === 'nuevo' ? 1 : '') }}">
                <p class="form-help">Vacío = sin límite (se marca cubierto a mano).</p>
            </div>
            <div class="form-group">
                <label class="form-label" for="te-motivo">Motivo / detalle</label>
                <textarea class="form-control" id="te-motivo" name="motivo" rows="2" required maxlength="500">{{ $v('motivo') }}</textarea>
            </div>
            <div class="form-group" style="max-width:16rem">
                <label class="form-label" for="te-limite">Apuntarse hasta (opcional)</label>
                <input class="form-control" type="datetime-local" id="te-limite" name="inscripcion_hasta" value="{{ $v('inscripcion_hasta') }}">
            </div>
            <label class="d-flex gap-2" style="align-items:center;margin-bottom:1rem"><input type="checkbox" name="urgente" value="1" @checked($v('urgente'))> Urgente</label>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">{{ $modo === 'nuevo' ? 'Publicar y avisar' : 'Guardar cambios' }}</button>
                <a href="{{ $ref ? route('turnos-extra.show', $ref) : route('turnos-extra.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var f = document.getElementById('te-form'), mun = document.getElementById('te-mun');
    function act() {
        var modo = (f.querySelector('input[name=modalidad]:checked') || {}).value;
        var local = !mun || /^\s*(sa pobla)?\s*$/i.test(mun.value);
        f.querySelectorAll('[data-modo]').forEach(function (el) { el.style.display = el.getAttribute('data-modo') === modo ? '' : 'none'; });
        f.querySelectorAll('[data-solo=otro]').forEach(function (el) { el.style.display = (!local && modo === 'rango') ? '' : 'none'; });
    }
    f.addEventListener('change', act); if (mun) mun.addEventListener('input', act); act();
    f.addEventListener('submit', function () { f.querySelector('button[type=submit]').disabled = true; });
})();
</script>
@endpush
