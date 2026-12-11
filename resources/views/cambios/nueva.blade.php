@extends('layouts.app')

@section('title', 'Nuevo cambio de turno · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Nuevo cambio de turno</h1>
    <p class="text-muted">Propón a un compañero intercambiar un servicio. Primero lo acepta él y después lo aprueba tu responsable. Antelación mínima: {{ $horas }} h.</p>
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
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function cargar(fechaEl, selEl, msgEl, policiaEl) {
        var f = fechaEl.value, pid = policiaEl ? policiaEl.value : '';
        if (!f || (policiaEl && !pid)) return;
        fetch(url + '?fecha=' + encodeURIComponent(f) + (pid ? '&policia=' + encodeURIComponent(pid) : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (info) {
                var previo = selEl.getAttribute('data-old');
                selEl.innerHTML = info.opciones.length
                    ? info.opciones.map(function (o) { return '<option value="' + esc(o.value) + '"' + (o.value === previo ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('')
                    : '<option value="">—</option>';
                msgEl.textContent = info.mensaje || (info.dia || '');
                msgEl.className = info.opciones.length ? 'form-help' : 'form-help turno-hint-warning';
            });
    }
    var fs = document.getElementById('c-fsol'), ts = document.getElementById('c-tsol'), ms = document.getElementById('c-tsol-msg');
    var fd = document.getElementById('c-fdest'), td = document.getElementById('c-tdest'), md = document.getElementById('c-tdest-msg'), dest = document.getElementById('c-dest');
    var mio = function () { cargar(fs, ts, ms, null); }, suyo = function () { cargar(fd, td, md, dest); };
    fs.addEventListener('change', mio); fd.addEventListener('change', suyo); dest.addEventListener('change', suyo);
    mio(); suyo();
})();
</script>
@endpush
