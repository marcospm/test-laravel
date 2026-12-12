@extends('layouts.app')

@section('title', $cfg['nueva'].' · Policía Local de Sa Pobla')

@php $rango = $cfg['modo'] === 'rango'; @endphp

@section('content')
<div class="container">
    <h1>{{ $cfg['nueva'] }}</h1>
    @if ($cfg['flujoAprobacion'] ?? false)
        <p class="text-muted">Queda pendiente hasta que la apruebe tu responsable, un supervisor o un administrador. No hace falta que la acepte un compañero, y tú no puedes aprobar la tuya.</p>
    @endif
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $s ? route($cfg['ruta'].'.update', $s->id) : route($cfg['ruta'].'.store') }}" id="form-ausencia">
            @csrf
            @if ($rango)
                <div class="form-group">
                    <label class="form-label" for="f-inicio">Fecha de inicio</label>
                    <input class="form-control" type="date" name="fecha_inicio" id="f-inicio" required @unless($s) min="{{ $hoy }}" @endunless
                           value="{{ old('fecha_inicio', $s ? substr($s->fecha_inicio, 0, 10) : '') }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="f-fin">Fecha de fin</label>
                    <input class="form-control" type="date" name="fecha_fin" id="f-fin" required
                           value="{{ old('fecha_fin', $s ? substr($s->fecha_fin, 0, 10) : '') }}">
                </div>
            @else
                <div class="form-group">
                    <label class="form-label" for="f-fecha">Fecha</label>
                    <input class="form-control" type="date" name="fecha" id="f-fecha" required min="{{ $hoy }}" value="{{ old('fecha') }}">
                    <p class="form-help" id="f-fecha-dia"></p>
                </div>
                <div class="form-group">
                    <label class="form-label" for="f-turno">Turno</label>
                    <select class="form-control" name="turno" id="f-turno" required data-old="{{ old('turno') }}">
                        <option value="">— Elige fecha primero —</option>
                    </select>
                    <p class="form-help" id="f-turno-hint"></p>
                </div>
            @endif
            @if (!empty($cfg['periodo']))
                <div id="f-periodo" class="form-help" style="display:none"></div>
            @endif
            <p class="form-help" id="f-conflictos"></p>
            @unless (!empty($cfg['sinMotivo']))
            <div class="form-group">
                <label class="form-label" for="f-motivo">Motivo{{ ($cfg['motivoObligatorio'] ?? true) ? '' : ' (opcional)' }}</label>
                <textarea class="form-control" name="motivo" id="f-motivo" rows="3"
                          @if ($cfg['motivoObligatorio'] ?? true) required minlength="5" @endif>{{ old('motivo', $s->motivo ?? '') }}</textarea>
            </div>
            @endunless
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">{{ $s ? 'Guardar' : 'Enviar' }}</button>
                <a href="{{ $s ? route($cfg['ruta'].'.show', $s->id) : route($cfg['ruta'].'.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var url = @json(route($cfg['ruta'].'.turnos'));
    var rango = @json($rango);
    var varios = @json($cfg['varios'] ?? '');
    var conf = document.getElementById('f-conflictos');
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function pintarConflictos(lista) {
        conf.innerHTML = lista.map(function (c) { return '• ' + esc(c); }).join('<br>');
        conf.className = lista.length ? 'form-help turno-hint-warning' : 'form-help';
    }
    function pedir(desde, hasta, cb) {
        fetch(url + '?fecha=' + encodeURIComponent(desde) + (hasta ? '&hasta=' + encodeURIComponent(hasta) : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).then(cb);
    }
    if (rango) {
        var ini = document.getElementById('f-inicio'), fin = document.getElementById('f-fin');
        var per = document.getElementById('f-periodo');
        var turnoPeticion = 0;
        var act = function () {
            if (!ini.value || !fin.value) return;
            var mia = ++turnoPeticion;
            pedir(ini.value, fin.value, function (i) {
                if (mia !== turnoPeticion) return; // llegó tarde: ya hay otra fecha elegida

                pintarConflictos(i.conflictos);
                if (per && i.periodo) {
                    per.style.display = '';
                    per.className = 'form-help' + (i.periodo.ok ? '' : ' turno-hint-warning');
                    per.innerHTML = '<strong>' + esc(i.periodo.mensaje) + '</strong>' + (i.periodo.lineas.length ? '<br>' + i.periodo.lineas.map(esc).join('<br>') : '');
                }
            });
        };
        ini.addEventListener('change', function () { if (!fin.value || fin.value < ini.value) fin.value = ini.value; fin.min = ini.value; act(); });
        fin.addEventListener('change', act);
        act();
        return;
    }
    var fecha = document.getElementById('f-fecha'), sel = document.getElementById('f-turno');
    var hint = document.getElementById('f-turno-hint'), dia = document.getElementById('f-fecha-dia');
    function cargar() {
        if (!fecha.value) return;
        pedir(fecha.value, null, function (info) {
            dia.textContent = info.dia;
            var previo = sel.getAttribute('data-old');
            sel.innerHTML = info.turnos.length
                ? info.turnos.map(function (t) { return '<option value="' + esc(t.value) + '"' + (t.value === previo ? ' selected' : '') + '>' + esc(t.label) + ' · ' + esc(info.dia) + '</option>'; }).join('')
                : '<option value="">—</option>';
            if (!info.turnos.length) { hint.textContent = 'No tienes turno de trabajo ese día en el cuadrante.'; hint.className = 'form-help turno-hint-warning'; }
            else if (info.turnos.length > 1) { hint.textContent = info.dia + ': ' + varios; hint.className = 'form-help'; }
            else { hint.textContent = 'Turno en cuadrante: ' + info.turnos[0].label + ' · ' + info.dia; hint.className = 'form-help'; }
            pintarConflictos(info.conflictos);
        });
    }
    fecha.addEventListener('change', cargar);
    cargar();
})();
</script>
@endpush
