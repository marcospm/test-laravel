@extends('layouts.app')

@section('title', $i->nombre.' · Informe de fin de semana')

@section('content')
@php
    $S = \App\Services\InformeFdsService::class;
    $tv = fn ($k, $campo) => old("turnos.$k.$campo", $turnos[$k][$campo]);
@endphp
<div class="container">
    <div class="d-flex justify-content-between mb-3 page-actions" style="flex-wrap:wrap;gap:.75rem">
        <div>
            <h1>{{ $i->nombre }}</h1>
            <p class="text-muted"><span class="fds-rango-badge">{{ $L['diasLabel']['viernes'] }} {{ $S::es($rango['viernes']) }} – {{ $L['diasLabel']['domingo'] }} {{ $S::es($rango['domingo']) }}</span>
                · Última edición {{ $i->actualizado_en ? \App\Support\Fechas::fechaHora(new DateTimeImmutable($i->actualizado_en)) : '—' }}@if ($i->actualizado_por_id) por núm. {{ $nums[$i->actualizado_por_id] ?? '—' }}@endif</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:center">
            <button type="submit" form="form-fds" class="btn btn-primary">Guardar</button>
            <a href="{{ route('informes-fds.index') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    <div class="fds-layout">
        <div>
            <form method="POST" action="{{ route('informes-fds.update', $i->id) }}" id="form-fds" data-confirmar-salida>
                @csrf
                <input type="hidden" name="version" value="{{ $i->actualizado_en }}">
                <div class="card mb-3"><div class="card-body">
                    <h2 style="margin:0 0 .75rem;font-size:1.1rem">Datos del comunicado</h2>
                    <div class="form-group"><label for="fds-nombre">Nombre</label><input id="fds-nombre" name="nombre" class="form-control" maxlength="200" value="{{ old('nombre', $i->nombre) }}"></div>
                    <div class="form-group"><label>Idioma</label>
                        <div class="fds-idioma-toggle">
                            <label class="btn btn-secondary btn-sm"><input type="radio" name="idioma" value="ca" data-fds @checked(old('idioma', $i->idioma) !== 'es')> Català</label>
                            <label class="btn btn-secondary btn-sm"><input type="radio" name="idioma" value="es" data-fds @checked(old('idioma', $i->idioma) === 'es')> Castellano</label>
                        </div>
                        <small class="text-muted">Al cambiar de idioma, guarda para que la vista previa use los textos del otro idioma.</small></div>
                    <div class="form-group"><label for="fds-red">Agente que redacta</label>
                        <select id="fds-red" name="redactor_id" class="form-control" data-fds>
                            <option value="">— Seleccionar —</option>
                            @foreach ($plantel as $p)<option value="{{ $p->id }}" data-num="{{ $p->numero_interno ?: $p->username }}" @selected((int) old('redactor_id', $i->redactor_id) === (int) $p->id)>{{ $p->numero_interno ?: $p->username }}{{ $p->nombre ? ' · '.$p->nombre : '' }}</option>@endforeach
                        </select></div>
                    <div class="d-flex gap-2" style="flex-wrap:wrap">
                        <div class="form-group" style="flex:1;min-width:9rem"><label for="fds-fe">Fecha de elaboración</label><input id="fds-fe" type="date" name="fecha_elaboracion" class="form-control" value="{{ old('fecha_elaboracion', substr((string) $i->fecha_elaboracion, 0, 10)) }}"></div>
                        <div class="form-group" style="flex:1;min-width:7rem"><label for="fds-he">Hora</label><input id="fds-he" type="time" name="hora_elaboracion" class="form-control" value="{{ old('hora_elaboracion', $i->hora_elaboracion) }}"></div>
                    </div>
                </div></div>

                <div class="card mb-3"><div class="card-body">
                    <h2 style="margin:0 0 .5rem;font-size:1.1rem">Turnos del fin de semana</h2>
                    <p class="text-muted" style="font-size:.9rem">Marca a mano los agentes de cada turno. No hace falta que exista cuadrante. Un servicio por línea.</p>
                    @foreach ($S::DIAS as $n => $dia)
                        <details class="fds-dia-block" @if ($n === 0) open @endif>
                            <summary>{{ $L['diasLabel'][$dia] }} · {{ $S::es($rango[$dia]) }}</summary>
                            <div class="fds-dia-body">
                            @foreach ($S::TURNOS as $tu)
                                @php $k = "{$dia}_{$tu}"; $sel = array_map('strval', (array) $tv($k, 'agentes')); @endphp
                                <div class="fds-turno-block">
                                    <div class="fds-turno-title">{{ sprintf($L['turnoTitulo'], $L['turnos'][$tu]) }}</div>
                                    <div class="fds-agentes-chips">
                                        @foreach ($plantel as $p)
                                            @php $num = (string) ($p->numero_interno ?: $p->id); $on = in_array($num, $sel, true); @endphp
                                            <label class="fds-agente-chip{{ $on ? ' selected' : '' }}" title="{{ $num }}{{ $p->nombre ? ' · '.$p->nombre : '' }}">
                                                <input type="checkbox" name="turnos[{{ $k }}][agentes][]" value="{{ $num }}" data-fds data-turno="{{ $k }}" @checked($on) style="position:absolute;opacity:0;width:1px;height:1px">
                                                <span class="num">{{ $num }}</span> <span>{{ explode(' ', (string) $p->nombre)[0] }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <label class="form-label" for="t-{{ $k }}">Servicios destacados</label>
                                    <textarea class="form-control fds-texto-turno" id="t-{{ $k }}" name="turnos[{{ $k }}][texto]" rows="4" maxlength="6000" placeholder="Un servicio por línea" data-fds data-turno="{{ $k }}">{{ $tv($k, 'texto') }}</textarea>
                                </div>
                            @endforeach
                            </div>
                        </details>
                    @endforeach
                </div></div>
                <div class="d-flex gap-2 mb-3" style="justify-content:flex-end"><button class="btn btn-primary">Guardar</button></div>
            </form>

            <div class="card mb-3"><div class="card-body">
                <h2 style="margin:0 0 .5rem;font-size:1.1rem">Copiar de las hojas de servicio</h2>
                <p class="text-muted" style="font-size:.9rem">Copia los servicios anotados en las hojas de servicio de este fin de semana (no modifica las hojas). Guarda antes lo que hayas escrito.</p>
                <form method="POST" action="{{ route('informes-fds.importar', $i->id) }}" class="d-flex gap-2" style="flex-wrap:wrap">
                    @csrf
                    <button class="btn btn-secondary" name="todos" value="0">Rellenar turnos vacíos</button>
                    <button class="btn btn-secondary" name="todos" value="1" onclick="return confirm('Se sustituirán los textos de los turnos que tengan hoja de servicio. ¿Continuar?')">Reemplazar con las hojas</button>
                </form>
            </div></div>
        </div>

        <div>
            <div class="fds-toolbar d-flex gap-2 mb-2" style="flex-wrap:wrap">
                <button type="button" class="btn btn-primary" id="fds-pdf">Descargar PDF</button>
                <a class="btn btn-secondary" href="{{ route('informes-fds.word', $i->id) }}">Word</a>
                <button type="button" class="btn btn-secondary" id="fds-copiar">Copiar texto</button>
                @if ($telegram)<button type="button" class="btn btn-secondary" onclick="document.getElementById('fds-tg').hidden = !document.getElementById('fds-tg').hidden">Enviar por Telegram</button>@endif
            </div>
            <p class="text-muted" style="font-size:.85rem">La vista previa se actualiza mientras escribes. PDF, Word y Telegram usan lo <strong>guardado</strong>.</p>
            <p id="fds-status" class="fds-status" aria-live="polite"></p>
            @if ($telegram)
                <form method="POST" action="{{ route('informes-fds.telegram', $i->id) }}" enctype="multipart/form-data" id="fds-tg" class="card mb-3" hidden>
                    @csrf
                    <div class="card-body">
                        <p style="margin-top:0">Confirma a quién enviar el PDF del informe.</p>
                        <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="grupo" value="1" checked> Grupo de la plantilla</label>
                        <details class="mt-2" @if ($destTg) open @endif><summary>Agentes concretos{{ $destTg ? " (marcados los destinatarios de Configuraciones)" : "" }}</summary>
                            <div class="fds-agentes-chips mt-2">
                                @foreach ($plantel as $p)<label class="d-flex gap-1" style="align-items:center;margin-right:.6rem"><input type="checkbox" name="policias[]" value="{{ $p->id }}" @checked(in_array((int) $p->id, $destTg, true))> {{ $p->numero_interno ?: $p->username }}</label>@endforeach
                            </div>
                        </details>
                        <input type="file" name="pdf" id="fds-tg-pdf" hidden>
                        <button type="submit" class="btn btn-primary mt-2" id="fds-tg-enviar">Enviar PDF</button>
                    </div>
                </form>
            @endif
            <div class="fds-preview-wrap"><div class="fds-preview-page" id="fds-preview">
                <div class="fds-preview-logos"><img src="{{ asset('images/logo-policia-sa-pobla.png') }}" alt="Escudo Policía Local"></div>
                <p class="fds-preview-titulo">{{ $doc['titulo'] }}</p>
                <p class="fds-preview-subtitulo" id="fds-sub">{{ $doc['subtitulo'] }}</p>
                <p id="fds-intro">{!! sprintf(e($doc['introTpl']), '<strong>'.e($doc['num']).'</strong>', '<strong>'.e($doc['f1']).'</strong>', '<strong>'.e($doc['f2']).'</strong>') !!}</p>
                <div id="fds-bloques">
                    @forelse ($doc['bloques'] as $b)
                        <div class="fds-preview-bloque"><p class="fds-cabecera-turno"><strong>{{ $b['cabecera'] }}</strong></p>
                            @if (count($b['servicios']) === 1)<p>{{ $b['servicios'][0] }}</p>@elseif ($b['servicios'])<ul class="fds-preview-servicios">@foreach ($b['servicios'] as $s)<li>{{ $s }}</li>@endforeach</ul>@endif
                        </div>
                    @empty
                        <p class="fds-vacio">{{ $doc['vacio'] }}</p>
                    @endforelse
                </div>
            </div></div>
            <pre id="fds-texto-plano" hidden>{{ $S::textoPlano($doc) }}</pre>
        </div>
    </div>

    @if ($puedeEliminar)
        <form method="POST" action="{{ route('informes-fds.destroy', $i->id) }}" class="mt-4" onsubmit="return confirm('¿Eliminar este informe de fin de semana? Esta acción no se puede deshacer.')">
            @csrf<button class="btn btn-danger btn-sm">Eliminar informe</button>
        </form>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" defer></script>
<script>
(function () {
    var L = @json($L), R = @json($rango), F = { viernes: @json($S::es($rango['viernes'])), sabado: @json($S::es($rango['sabado'])), domingo: @json($S::es($rango['domingo'])) };
    var form = document.getElementById('form-fds'), status = document.getElementById('fds-status');
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function fmt(t) { var a = [].slice.call(arguments, 1), i = 0; return t.replace(/%s/g, function () { return a[i++]; }); }
    function lista(n) { n = n.slice().sort(function (a, b) { return (+a - +b) || a.localeCompare(b); }); if (n.length < 2) return n[0] || ''; return n.slice(0, -1).join(', ') + ' ' + L.y + ' ' + n[n.length - 1]; }
    function servicios(t) { return t.split(/\r?\n+/).map(function (l) { return l.replace(/^\s*(?:[-*•·]|\d+[.)])\s*/, '').trim(); }).filter(Boolean); }
    function pintar() {
        form.querySelectorAll('.fds-agente-chip').forEach(function (c) { c.classList.toggle('selected', c.querySelector('input').checked); });
        var red = form.querySelector('#fds-red'), num = red.selectedOptions[0] && red.value ? red.selectedOptions[0].dataset.num : L.seleccionar;
        document.getElementById('fds-intro').innerHTML = fmt(esc(L.intro), '<strong>' + esc(num) + '</strong>', '<strong>' + esc(F.viernes) + '</strong>', '<strong>' + esc(F.domingo) + '</strong>');
        var html = '';
        ['viernes', 'sabado', 'domingo'].forEach(function (d) { ['dia', 'noche'].forEach(function (t) {
            var k = d + '_' + t, ag = [].map.call(form.querySelectorAll('input[data-turno="' + k + '"]:checked'), function (x) { return x.value; });
            var sv = servicios(form.querySelector('textarea[data-turno="' + k + '"]').value);
            if (!ag.length && !sv.length) return;
            var n = lista(ag), cab = n ? fmt(L.conAgentes, L.turnos[t], L.dias[d], F[d], n) : fmt(L.sinAgentes, L.turnos[t], L.dias[d], F[d]);
            html += '<div class="fds-preview-bloque"><p class="fds-cabecera-turno"><strong>' + esc(cab) + '</strong></p>' +
                (sv.length === 1 ? '<p>' + esc(sv[0]) + '</p>' : sv.length ? '<ul class="fds-preview-servicios">' + sv.map(function (s) { return '<li>' + esc(s) + '</li>'; }).join('') + '</ul>' : '') + '</div>';
        }); });
        document.getElementById('fds-bloques').innerHTML = html || '<p class="fds-vacio">' + esc(L.vacio) + '</p>';
    }
    form.addEventListener('input', pintar); form.addEventListener('change', pintar);
    var archivo = @json($doc['archivo'] . '.pdf');
    var sucio = false; form.addEventListener('input', function () { sucio = true; });
    function pdf() {
        if (typeof window.html2pdf !== 'function') return Promise.reject(new Error('No está cargado el generador de PDF. Recarga la página.'));
        return window.html2pdf().set({ margin: [18, 16, 20, 16], filename: archivo, image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2, backgroundColor: '#ffffff' }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }, pagebreak: { mode: ['css', 'legacy'], avoid: ['.fds-preview-bloque'] } })
            .from(document.getElementById('fds-preview'));
    }
    function aviso(t, ok) { status.textContent = t; status.style.color = ok === false ? '#b91c1c' : ''; }
    document.getElementById('fds-pdf').addEventListener('click', function () {
        if (sucio && !confirm('Hay cambios sin guardar. El PDF mostrará lo que ves en la vista previa. ¿Continuar?')) return;
        aviso('Generando PDF…'); pdf().then(function (w) { return w.save(); }).then(function () { aviso('PDF descargado.'); }).catch(function (e) { aviso(e.message, false); });
    });
    document.getElementById('fds-copiar').addEventListener('click', function () {
        var t = document.getElementById('fds-texto-plano').textContent;
        (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { aviso('Texto copiado (versión guardada).'); }, function () { aviso('No se pudo copiar automáticamente.', false); });
    });
    var tg = document.getElementById('fds-tg');
    if (tg) tg.addEventListener('submit', function (e) {
        var inp = document.getElementById('fds-tg-pdf');
        if (inp.files.length) return;
        e.preventDefault();
        if (sucio) { aviso('Guarda antes de enviar por Telegram.', false); return; }
        var b = document.getElementById('fds-tg-enviar'); b.disabled = true; b.textContent = 'Generando PDF…';
        pdf().then(function (w) { return w.outputPdf('blob'); }).then(function (blob) {
            var dt = new DataTransfer(); dt.items.add(new File([blob], archivo, { type: 'application/pdf' })); inp.files = dt.files;
            b.textContent = 'Enviando…'; tg.submit();
        }).catch(function (err) { b.disabled = false; b.textContent = 'Enviar PDF'; aviso(err.message || 'No se pudo generar el PDF.', false); });
    });
})();
</script>
@endpush
