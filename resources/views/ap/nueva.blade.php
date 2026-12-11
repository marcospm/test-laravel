@extends('layouts.app')

@section('title', 'Nueva solicitud de AP · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Nueva solicitud de AP</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('ap.store') }}" id="form-ap">
            @csrf
            <div class="form-group">
                <label class="form-label" for="ap-fecha">Fecha</label>
                <input class="form-control" type="date" name="fecha" id="ap-fecha" required min="{{ $hoy }}" value="{{ old('fecha') }}">
                <p class="form-help" id="ap-fecha-dia"></p>
            </div>
            <div class="form-group">
                <label class="form-label" for="ap-turno">Turno</label>
                <select class="form-control" name="turno" id="ap-turno" required data-old="{{ old('turno') }}">
                    <option value="">— Elige fecha primero —</option>
                </select>
                <p class="form-help" id="ap-turno-hint"></p>
            </div>
            <p class="form-help" id="ap-conflictos"></p>
            <div class="form-group">
                <label class="form-label" for="ap-motivo">Motivo</label>
                <textarea class="form-control" name="motivo" id="ap-motivo" rows="3" required minlength="5">{{ old('motivo') }}</textarea>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Enviar</button>
                <a href="{{ route('ap.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var fecha = document.getElementById('ap-fecha');
    var sel = document.getElementById('ap-turno');
    var hint = document.getElementById('ap-turno-hint');
    var dia = document.getElementById('ap-fecha-dia');
    var conf = document.getElementById('ap-conflictos');
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function cargar() {
        if (!fecha.value) return;
        fetch(@json(route('ap.turnos')) + '?fecha=' + encodeURIComponent(fecha.value), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (info) {
                dia.textContent = info.dia;
                var previo = sel.getAttribute('data-old');
                sel.innerHTML = info.turnos.length
                    ? info.turnos.map(function (t) { return '<option value="' + esc(t.value) + '"' + (t.value === previo ? ' selected' : '') + '>' + esc(t.label) + ' · ' + esc(info.dia) + '</option>'; }).join('')
                    : '<option value="">—</option>';
                if (!info.turnos.length) {
                    hint.textContent = 'No tienes turno de trabajo ese día en el cuadrante.';
                    hint.className = 'form-help turno-hint-warning';
                } else if (info.turnos.length > 1) {
                    hint.textContent = info.dia + ': tienes varios turnos; elige cuál solicitas como AP.';
                    hint.className = 'form-help';
                } else {
                    hint.textContent = 'Turno en cuadrante: ' + info.turnos[0].label + ' · ' + info.dia;
                    hint.className = 'form-help';
                }
                conf.innerHTML = info.conflictos.map(function (c) { return '• ' + esc(c); }).join('<br>');
                conf.className = info.conflictos.length ? 'form-help turno-hint-warning' : 'form-help';
            });
    }
    fecha.addEventListener('change', cargar);
    cargar();
})();
</script>
@endpush
