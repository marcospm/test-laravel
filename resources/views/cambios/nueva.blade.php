@extends('layouts.app')

@section('title', 'Nuevo cambio de turno · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Nuevo cambio de turno</h1>
    <p class="text-muted">Propón a un compañero cambiar un turno de trabajo por otro. Un día libre no se intercambia. Primero lo acepta él y después lo aprueba tu responsable. Antelación mínima: {{ $horas }} h.</p>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('cambios.store') }}" id="form-cambio">
            @csrf
            <h2 style="font-size:1.05rem;margin:0 0 0.75rem">Lo que cedes</h2>
            <div class="form-group">
                <label class="form-label" for="c-fsol">Tu día</label>
                <input class="form-control" type="date" id="c-fsol" name="fecha_solicitante" min="{{ $hoy }}" required value="{{ old('fecha_solicitante') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="c-tsol">Tu turno ese día</label>
                <select class="form-control" id="c-tsol" name="turno_solicitante" required data-old="{{ old('turno_solicitante') }}"><option value="">— Elige fecha —</option></select>
                <p class="form-help" id="c-tsol-msg"></p>
            </div>
            <div class="form-actions" style="margin-top:0.75rem">
                <button class="btn btn-secondary" type="button" id="cm-sugerir">Sugerir cambios</button>
            </div>
            <p class="form-help">Con el turno de arriba, muestra mes a mes los intercambios que cumplen la antelación, el descanso y el resto de reglas. Al elegir uno se rellenan el compañero y su día. El formulario de abajo sigue igual y puedes rellenarlo a mano.</p>
            <div id="cm-sugerencias" class="cm-sugerencias" aria-live="polite"></div>
            <h2 style="font-size:1.05rem;margin:1.25rem 0 0.75rem">Lo que recibes</h2>
            <div class="form-group">
                <label class="form-label" for="c-dest">Compañero</label>
                <select class="form-control" id="c-dest" name="destinatario_id" required>
                    <option value="">— Elige compañero —</option>
                    @foreach ($agentes as $a)
                        <option value="{{ $a->id }}" @selected(old('destinatario_id') == $a->id)>Nº {{ $a->numero_interno }}{{ $a->grupo !== null ? ' · Grupo '.$a->grupo : '' }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="c-fdest">Día del compañero</label>
                <input class="form-control" type="date" id="c-fdest" name="fecha_destinatario" min="{{ $hoy }}" required value="{{ old('fecha_destinatario') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="c-tdest">Turno del compañero ese día</label>
                <select class="form-control" id="c-tdest" name="turno_destinatario" required data-old="{{ old('turno_destinatario') }}"><option value="">— Elige compañero y fecha —</option></select>
                <p class="form-help" id="c-tdest-msg"></p>
            </div>
            <div class="form-group">
                <label class="form-label" for="c-motivo">Motivo (opcional)</label>
                <textarea class="form-control" id="c-motivo" name="motivo" rows="2" maxlength="1000">{{ old('motivo') }}</textarea>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Enviar propuesta</button>
                <a href="{{ route('cambios.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var url = @json(route('cambios.asignaciones'));
    var urlSugerencias = @json(route('cambios.sugerencias'));
    var meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function tituloMes(n) { var nombre = meses[n] || ''; return nombre ? nombre.charAt(0).toUpperCase() + nombre.slice(1) : String(n); }
    function cargar(fechaEl, selEl, msgEl, policiaEl, elegido) {
        var f = fechaEl.value, pid = policiaEl ? policiaEl.value : '';
        if (!f || (policiaEl && !pid)) return Promise.resolve(null);
        return fetch(url + '?fecha=' + encodeURIComponent(f) + (pid ? '&policia=' + encodeURIComponent(pid) : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (info) {
                var previo = elegido || selEl.getAttribute('data-old');
                selEl.innerHTML = info.opciones.length
                    ? info.opciones.map(function (o) { return '<option value="' + esc(o.value) + '"' + (o.value === previo ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('')
                    : '<option value="">—</option>';
                msgEl.textContent = info.mensaje || (info.dia || '');
                msgEl.className = info.opciones.length ? 'form-help' : 'form-help turno-hint-warning';
                if (elegido) selEl.removeAttribute('data-old');
                return info;
            });
    }
    var fs = document.getElementById('c-fsol'), ts = document.getElementById('c-tsol'), ms = document.getElementById('c-tsol-msg');
    var fd = document.getElementById('c-fdest'), td = document.getElementById('c-tdest'), md = document.getElementById('c-tdest-msg'), dest = document.getElementById('c-dest');
    var boton = document.getElementById('cm-sugerir'), box = document.getElementById('cm-sugerencias');
    var sugeridas = [], clave = '';
    var mio = function () { return cargar(fs, ts, ms, null); }, suyo = function (elegido) { return cargar(fd, td, md, dest, elegido); };
    function invalidar() {
        if (!clave) return;
        if (clave === fs.value + '|' + ts.value) return;
        clave = '';
        sugeridas = [];
        box.innerHTML = '<p class="form-help">Has cambiado el turno. Pulsa otra vez «Sugerir cambios».</p>';
    }
    function pintar(result) {
        if (!result || !result.ok) {
            sugeridas = [];
            clave = '';
            box.innerHTML = '<p class="form-help turno-hint-warning">' + esc(result && result.motivo ? result.motivo : 'No se han podido calcular los cambios.') + '</p>';
            return;
        }
        if (!result.total) {
            sugeridas = [];
            clave = fs.value + '|' + ts.value;
            box.innerHTML = '<p class="form-help">No hay ningún cambio factible en ' + esc(result.anio) + ' para tu ' + esc(result.turnoLabel) + ' del ' + esc(result.fechaLabel) + '. Revisa la antelación o elige otro día. También puedes rellenar el formulario a mano.</p>';
            return;
        }
        var porMes = {};
        result.items.forEach(function (item) {
            var mes = Number(String(item.fecha).slice(5, 7));
            (porMes[mes] || (porMes[mes] = [])).push(item);
        });
        sugeridas = [];
        var bloques = [], vacios = [], abierto = false;
        for (var mes = 1; mes <= 12; mes++) {
            var lista = porMes[mes] || [];
            if (!lista.length) { vacios.push(meses[mes]); continue; }
            var grupos = [], indice = {};
            lista.forEach(function (item) {
                var key = item.fecha + '|' + item.turno;
                if (!indice[key]) {
                    indice[key] = { fechaLabel: item.fechaLabel, turnoLabel: item.turnoLabel, personas: [] };
                    grupos.push(indice[key]);
                }
                indice[key].personas.push(item);
            });
            var htmlGrupos = grupos.map(function (grupo) {
                var chips = grupo.personas.map(function (item) {
                    var i = sugeridas.length;
                    sugeridas.push(item);
                    return '<button type="button" class="cm-sug-chip" data-sug="' + i + '">' + esc(item.persona) + '</button>';
                }).join('');
                return '<div class="cm-sug-grupo"><p class="cm-sug-grupo-titulo">' + esc(grupo.fechaLabel) + ' · ' + esc(grupo.turnoLabel) + '</p><div class="cm-sug-chips">' + chips + '</div></div>';
            }).join('');
            bloques.push('<details class="cm-sug-mes"' + (abierto ? '' : ' open') + '><summary>' + esc(tituloMes(mes)) + ' <span class="cm-sug-count">' + lista.length + '</span></summary><div class="cm-sug-list">' + htmlGrupos + '</div></details>');
            abierto = true;
        }
        clave = fs.value + '|' + ts.value;
        box.innerHTML = '<p class="form-help"><strong>' + result.total + '</strong> cambios factibles en ' + esc(result.anio) + ' para cambiar tu ' + esc(result.turnoLabel) + ' del ' + esc(result.fechaLabel) + '.' + (result.esExtra ? ' Es un servicio extraordinario: solo se proponen otros extraordinarios.' : '') + ' Elige un compañero para rellenar la solicitud.</p>'
            + bloques.join('')
            + (vacios.length ? '<p class="form-help">Sin cambios factibles en ' + esc(vacios.join(', ')) + '.</p>' : '')
            + '<p class="form-help" id="cm-sug-estado"></p>';
    }
    function aplicar(item, chip) {
        dest.value = String(item.destinatarioId);
        fd.value = item.fecha;
        suyo(item.turno).then(function () {
            if (td.value !== item.turno) {
                var estadoMal = document.getElementById('cm-sug-estado');
                if (estadoMal) estadoMal.textContent = 'Ese turno ya no está en el cuadrante del compañero. Elige otro.';
                return;
            }
            box.querySelectorAll('.cm-sug-chip.is-selected').forEach(function (el) {
                el.classList.remove('is-selected');
                el.setAttribute('aria-pressed', 'false');
            });
            chip.classList.add('is-selected');
            chip.setAttribute('aria-pressed', 'true');
            var estado = document.getElementById('cm-sug-estado');
            if (estado) estado.textContent = 'Compañero y día rellenados. Revisa el motivo y envía la solicitud.';
            dest.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }
    fs.addEventListener('change', function () { invalidar(); mio(); });
    ts.addEventListener('change', invalidar);
    fd.addEventListener('change', function () { suyo(); });
    dest.addEventListener('change', function () { suyo(); });
    box.addEventListener('click', function (ev) {
        var chip = ev.target.closest('[data-sug]');
        if (!chip || !box.contains(chip)) return;
        var item = sugeridas[Number(chip.getAttribute('data-sug'))];
        if (item) aplicar(item, chip);
    });
    boton.addEventListener('click', function () {
        var fecha = fs.value, turno = ts.value;
        boton.disabled = true;
        boton.textContent = 'Buscando…';
        box.innerHTML = '<p class="text-muted">Revisando el año con las reglas del cuadrante…</p>';
        fetch(urlSugerencias + '?fecha=' + encodeURIComponent(fecha) + '&turno=' + encodeURIComponent(turno), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (fs.value !== fecha || ts.value !== turno) {
                    sugeridas = [];
                    clave = '';
                    box.innerHTML = '<p class="form-help">Has cambiado el turno. Pulsa otra vez «Sugerir cambios».</p>';
                    return;
                }
                pintar(result);
            })
            .catch(function () {
                sugeridas = [];
                clave = '';
                box.innerHTML = '<p class="form-help turno-hint-warning">No se han podido calcular los cambios.</p>';
            })
            .finally(function () {
                boton.disabled = false;
                boton.textContent = 'Sugerir cambios';
            });
    });
    mio(); suyo();
})();
</script>
@endpush
