@extends('layouts.app')

@php
    $v = fn ($k, $def = '') => old($k, $p?->{$k} ?? $def);
    $roles = old('roles', $p ? $p->roles() : ['ROLE_POLICIA']);
    $esTutor = in_array('ROLE_POLICIA_TUTOR', $roles, true);
    $ov = fn ($k) => old($k, $p?->{$k});
    $apOwn = $ov('dias_ap_defecto');
    $blOwn = $ov('bloques_anuales_defecto');
    $dbOwn = $ov('dias_por_bloque');
    $gVacTotal = (int) $general['bloques'] * (int) $general['diasBloque'];
    $fila = function (string $name, string $label, int $min, int $max, $gen, $cur) {
        $custom = $cur !== null && $cur !== '';

        return '<div class="cuota-override-row" data-field="'.$name.'" data-general="'.e($gen).'">'
            .'<div class="cuota-override-head"><span class="cuota-override-name">'.e($label).'</span>'
            .'<div class="cuota-seg" role="radiogroup" aria-label="'.e($label).'">'
            .'<label class="cuota-seg-opt"><input type="radio" name="src-'.$name.'" value="general" '.($custom ? '' : 'checked').'><span>Plantilla <strong>'.e($gen).'</strong></span></label>'
            .'<label class="cuota-seg-opt"><input type="radio" name="src-'.$name.'" value="custom" '.($custom ? 'checked' : '').'><span>Este policía</span></label>'
            .'</div></div>'
            .'<div class="cuota-override-custom '.($custom ? '' : 'is-hidden').'"><input class="form-control" type="number" name="'.$name.'" min="'.$min.'" max="'.$max.'" '.($custom ? '' : 'disabled').' value="'.e($custom ? $cur : $gen).'"></div>'
            .'</div>';
    };
@endphp

@section('title', ($p ? 'Editar policía' : 'Nuevo policía').' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>{{ $p ? 'Editar policía · '.$p->numero_interno : 'Nuevo policía' }}</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $p ? route('policias.update', $p->id) : route('policias.store') }}" id="form-policia" data-confirmar-salida>
            @csrf
            <div class="form-group"><label class="form-label" for="f-user">Usuario</label><input class="form-control" id="f-user" name="username" required maxlength="60" value="{{ $v('username') }}"></div>
            <div class="form-group"><label class="form-label" for="f-nombre">Nombre</label><input class="form-control" id="f-nombre" name="nombre" maxlength="160" value="{{ $v('nombre') }}"></div>
            <div class="form-group"><label class="form-label" for="f-num">Nº interno</label><input class="form-control" id="f-num" name="numero_interno" required maxlength="20" value="{{ $v('numero_interno') }}"></div>
            <div class="form-group"><label class="form-label" for="f-auto">Nº autonómica</label><input class="form-control" id="f-auto" name="numero_autonomica" maxlength="20" value="{{ $v('numero_autonomica') }}"></div>
            <div class="form-group"><label class="form-label" for="pol-cat">Categoría</label>
                <select class="form-control" name="categoria" id="pol-cat" required>@foreach (\App\Services\PoliciaAdminService::CATEGORIAS as $c)<option value="{{ $c }}" @selected($v('categoria', 'Policía') === $c)>{{ $c }}</option>@endforeach</select></div>

            <fieldset class="form-fieldset">
                <legend>Roles</legend>
                <div class="form-group" id="policia-roles">
                    @foreach (\App\Services\PoliciaAdminService::ROLES as $k => $l)
                        <label style="display:block;margin-bottom:.35rem"><input type="checkbox" name="roles[]" value="{{ $k }}" data-role="{{ $k }}" @checked(in_array($k, $roles, true) || $k === 'ROLE_POLICIA')> {{ $l }}</label>
                    @endforeach
                    <p class="form-help">Puedes combinar varios. <strong>Usuario</strong> va siempre (también si solo marcas Admin o Supervisor). Si hay Admin y Supervisor, prevalece Administrador en menús y permisos elevados. Quién recibe vestuario o armamento se elige en Configuraciones. <strong>Policía tutor</strong> se suma al rol principal y permite marcar periodos en esta ficha.</p>
                </div>
            </fieldset>

            @unless ($p)
                <div id="policia-tutor-box" class="form-fieldset" style="margin-bottom:1rem;{{ $esTutor ? '' : 'display:none' }}">
                    <h2 style="margin:0 0 .35rem;font-size:1.05rem">Periodos de policía tutor</h2>
                    <p class="form-help">Guarda el policía con este rol. Después, al editar la ficha, podrás añadir los periodos.</p>
                </div>
            @endunless

            <div class="form-group"><label class="form-label" for="f-dep">Depende de</label>
                <select class="form-control" id="f-dep" name="depende_de_id"><option value="">—</option>@foreach ($responsables as $r)<option value="{{ $r->id }}" @selected((string) $v('depende_de_id') === (string) $r->id)>{{ $r->numero_interno }} ({{ $r->username }})</option>@endforeach</select>
                <p class="form-help">Responsable de equipo: quien aprueba las solicitudes de este agente (puede ser cualquier policía).</p></div>
            <div class="form-group"><label class="form-label" for="pol-grupo">Grupo de cuadrante</label>
                <input class="form-control" type="number" min="1" max="99" step="1" name="grupo" id="pol-grupo" placeholder="ej. 1" value="{{ $v('grupo') }}">
                <p class="form-help" id="pol-grupo-help">Los agentes del mismo grupo coinciden en el ciclo (misma fase y turno día/noche). El Subinspector no entra en grupos.</p></div>
            <div class="form-group"><label class="form-label" for="f-ant">Fecha antigüedad</label><input class="form-control" type="date" id="f-ant" name="fecha_antiguedad" value="{{ substr((string) $v('fecha_antiguedad'), 0, 10) }}"></div>
            <div class="form-group"><label><input type="hidden" name="en_practicas" value="0"><input type="checkbox" name="en_practicas" value="1" @checked((bool) $v('en_practicas', false))> En prácticas</label>
                <p class="form-help">Si empatan las horas extra y la antigüedad, tiene prioridad quien no está en prácticas.</p></div>
            <div class="form-group"><label class="form-label" for="f-comp">Días de compensación / año</label><input class="form-control" type="number" min="0" max="366" step="1" id="f-comp" name="dias_compensacion" value="{{ $v('dias_compensacion', 0) ?? 0 }}">
                <p class="form-help">Saldo anual que puede pedir el agente. Lo fija el administrador; la app no lo calcula.</p></div>
            <div class="form-group"><label class="form-label" for="f-email">Email Authentication</label><input class="form-control" type="email" id="f-email" name="email" value="{{ $v('email') }}" placeholder="ej. 82{{ '@'.config('cuadrante.auth_email_domain') }}">
                <p class="form-help">Si se deja vacío, se usará <code>{usuario}{{ '@'.config('cuadrante.auth_email_domain') }}</code> al iniciar sesión.</p></div>
            <div class="form-group"><label class="form-label" for="f-tg">Telegram chat ID</label><input class="form-control" id="f-tg" name="telegram_chat_id" inputmode="numeric" value="{{ $v('telegram_chat_id') }}" placeholder="ej. 401628454 o -5404252759">
                <p class="form-help">ID del chat personal, grupo o @canal. El agente tiene que haber escrito hola a <a href="https://t.me/{{ (config('services.telegram.bot_username') ?: 'plsapobla_bot') }}" target="_blank" rel="noopener">{{ '@'.(config('services.telegram.bot_username') ?: 'plsapobla_bot') }}</a>.</p>
                @if ($p)<button type="submit" form="form-tg-probar" class="btn btn-secondary">Probar Telegram</button>@endif</div>
            <div class="form-group"><label class="form-label" for="f-uuid">UUID Auth (<code>auth_user_id</code>)</label><input class="form-control" id="f-uuid" name="auth_user_id" value="{{ $v('auth_user_id') }}" placeholder="UUID de Authentication">
                <p class="form-help">Copia el UUID del usuario en Supabase → Authentication. Si no tiene, crea el acceso con una contraseña inicial más abajo.</p></div>
            <div class="form-group"><label><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked((bool) $v('activo', true))> Activo</label></div>

            <div class="cuota-perfil-grid">
                <fieldset class="form-fieldset cuota-block cuota-block-ap">
                    <legend>Asuntos propios (AP)</legend>
                    <p class="form-help">Días de AP de este agente. Plantilla general: <strong>{{ $general['ap'] }}</strong> días / año.</p>
                    {!! $fila('dias_ap_defecto', 'Días de AP / año', 0, 366, $general['ap'], $apOwn) !!}
                    <div class="cuota-result">
                        <div class="cuota-result-card is-ap"><span class="cuota-stat-label">Cuota AP de este policía</span><span class="cuota-result-num" id="pol-res-ap">{{ $apOwn !== null && $apOwn !== '' ? $apOwn : $general['ap'] }}</span><span class="cuota-stat-hint">días / año</span></div>
                        <span class="badge cuota-result-badge" id="pol-res-badge-ap"></span>
                    </div>
                    <div class="cuota-year-box">
                        <p class="cuota-year-title">Asignación {{ $anio }}</p>
                        <p class="form-help">Lo que tiene este año. Si no existe, al guardar se crea con la cuota de arriba.</p>
                        <div class="cuota-stat cuota-stat-ap"><label class="form-label" for="f-cap">Días AP {{ $anio }}</label>
                            <input class="form-control" type="number" min="0" max="366" id="f-cap" name="cuota_dias_ap" value="{{ old('cuota_dias_ap', $cuota->dias_ap ?? ($apOwn !== null && $apOwn !== '' ? $apOwn : $general['ap'])) }}"></div>
                        <button type="button" class="btn btn-secondary btn-sm" id="cuota-aplicar-ap">Igualar {{ $anio }} a la cuota AP de este policía</button>
                    </div>
                </fieldset>
                <fieldset class="form-fieldset cuota-block cuota-block-vac">
                    <legend>Vacaciones</legend>
                    <p class="form-help">Cuota de vacaciones de este agente. Plantilla general: <strong>{{ $general['bloques'] }}</strong> bloques × <strong>{{ $general['diasBloque'] }}</strong> días = <strong>{{ $gVacTotal }}</strong> días.</p>
                    {!! $fila('bloques_anuales_defecto', 'Bloques anuales', 1, 50, $general['bloques'], $blOwn) !!}
                    {!! $fila('dias_por_bloque', 'Días por bloque (referencia cuota)', 1, 30, $general['diasBloque'], $dbOwn) !!}
                    <div class="cuota-result">
                        <div class="cuota-result-card is-vac"><span class="cuota-stat-label">Cuota vacaciones de este policía</span><span class="cuota-result-num" id="pol-res-vac"></span><span class="cuota-stat-hint" id="pol-res-vac-hint"></span></div>
                        <span class="badge cuota-result-badge" id="pol-res-badge-vac"></span>
                    </div>
                    <div class="cuota-year-box">
                        <p class="cuota-year-title">Asignación {{ $anio }}</p>
                        <p class="form-help">Lo que tiene este año. Si no existe, al guardar se crea con la cuota de arriba.</p>
                        <div class="cuota-stat cuota-stat-vac"><label class="form-label" for="f-cvac">Días vacaciones {{ $anio }}</label>
                            <input class="form-control" type="number" min="0" max="366" id="f-cvac" name="cuota_dias_vacaciones" value="{{ old('cuota_dias_vacaciones', $cuota->dias_vacaciones ?? (($blOwn ?: $general['bloques']) * ($dbOwn ?: $general['diasBloque']))) }}"></div>
                        <button type="button" class="btn btn-secondary btn-sm" id="cuota-aplicar-vac">Igualar {{ $anio }} a la cuota de vacaciones de este policía</button>
                    </div>
                </fieldset>
            </div>
            <button type="submit" class="btn btn-primary">{{ $p ? 'Guardar' : 'Crear' }}</button>
            <a href="{{ route('policias.index') }}" class="btn btn-secondary">Cancelar</a>
        </form>
    </div></div>

    @if ($p)
        <form method="POST" action="{{ route('policias.probarTelegram', $p->id) }}" id="form-tg-probar">@csrf</form>

        <div id="policia-tutor-box" class="card mt-4" style="{{ $esTutor ? '' : 'display:none' }}"><div class="card-body">
            <h2 style="margin:0 0 .35rem;font-size:1.05rem">Periodos de policía tutor</h2>
            <p class="form-help">Cada periodo lleva fecha de inicio, fecha de fin y una franja horaria. En el cuadrante sale como PT en verde y tapa el turno de ese día. Si quitas el periodo, el turno que había vuelve a verse. Si el periodo coincide con un turno, puedes crear el turno extra en ese momento o dejarlo para después.</p>
            @unless (in_array('ROLE_POLICIA_TUTOR', $p->roles(), true))<p class="alert alert-warning">Guarda la ficha con el rol de policía tutor para poder añadir periodos.</p>@endunless
            <table class="table table-stack-mobile">
                <thead><tr><th>Desde</th><th>Hasta</th><th>Horas</th><th></th></tr></thead>
                <tbody>
                @forelse ($tutor as $t)
                    <tr><td data-label="Desde">{{ \App\Support\Fechas::corta($t->fecha_inicio) }}</td><td data-label="Hasta">{{ \App\Support\Fechas::corta($t->fecha_fin) }}</td><td data-label="Horas">{{ $t->hora_inicio }}–{{ $t->hora_fin }}</td>
                        <td data-label=""><form method="POST" action="{{ route('policias.tutorQuitar', [$p->id, $t->id]) }}">@csrf<button class="btn btn-sm btn-secondary" type="submit" onclick="return confirm('¿Quitar este periodo? Los turnos extra ya publicados siguen activos.')">Quitar</button></form></td></tr>
                @empty
                    <tr><td colspan="4">Sin periodos.</td></tr>
                @endforelse
                </tbody>
            </table>
            <form method="POST" action="{{ route('policias.tutorCrear', $p->id) }}">
                @csrf
                <div class="cuota-limits-grid" style="margin-top:.75rem">
                    <div class="form-group"><label class="form-label" for="pt-inicio">Desde</label><input class="form-control" type="date" id="pt-inicio" name="fecha_inicio" required></div>
                    <div class="form-group"><label class="form-label" for="pt-fin">Hasta</label><input class="form-control" type="date" id="pt-fin" name="fecha_fin"></div>
                    <div class="form-group"><label class="form-label" for="pt-hi">Hora inicio</label><input class="form-control" type="time" id="pt-hi" name="hora_inicio" required></div>
                    <div class="form-group"><label class="form-label" for="pt-hf">Hora fin</label><input class="form-control" type="time" id="pt-hf" name="hora_fin" required></div>
                </div>
                <label class="d-flex gap-2 mb-2" style="align-items:center"><input type="checkbox" name="publicar_extras" value="1"> Si el periodo tapa turnos, crear ahora los turnos extra para cubrirlos</label>
                <button class="btn btn-secondary" type="submit">Añadir periodo</button>
            </form>
        </div></div>

        <div class="card mt-4"><div class="card-body">
            <h2 style="font-size:1.05rem;margin:0 0 .5rem">Acceso a la aplicación</h2>
            <p class="text-muted">{{ $tieneAcceso ? 'Tiene acceso. Aquí puedes ponerle una contraseña nueva (si la ha olvidado).' : 'No tiene acceso todavía: ponle una contraseña inicial para crearlo.' }}</p>
            <form method="POST" action="{{ route('policias.acceso', $p->id) }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end" autocomplete="off">
                @csrf
                <div class="form-group"><label class="form-label" for="a-pw">Contraseña</label><input class="form-control" id="a-pw" type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"></div>
                <div class="form-group"><label class="form-label" for="a-pw2">Repetir</label><input class="form-control" id="a-pw2" type="password" name="password_confirmation" minlength="8" maxlength="72" required autocomplete="new-password"></div>
                <button class="btn btn-secondary" type="submit">{{ $tieneAcceso ? 'Cambiar contraseña' : 'Crear acceso' }}</button>
            </form>
        </div></div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('form-policia');
    // Categoría ↔ grupo
    var c = document.getElementById('pol-cat'), g = document.getElementById('pol-grupo'), gh = document.getElementById('pol-grupo-help');
    function cat() {
        var sub = c.value === 'Subinspector'; g.disabled = sub; if (sub) g.value = '';
        gh.textContent = sub ? 'El Subinspector no pertenece a ningún grupo: va por libre.' : 'Los agentes del mismo grupo coinciden en el ciclo (misma fase y turno día/noche). El Subinspector no entra en grupos.';
    }
    c.addEventListener('change', cat); cat();
    // Roles: Usuario siempre; tutor muestra sus periodos
    var roles = document.getElementById('policia-roles'), usuario = roles.querySelector('[data-role="ROLE_POLICIA"]'), tutor = roles.querySelector('[data-role="ROLE_POLICIA_TUTOR"]');
    usuario.addEventListener('click', function (e) { e.preventDefault(); });
    function tut() { var b = document.getElementById('policia-tutor-box'); if (b) b.style.display = tutor.checked ? '' : 'none'; }
    tutor.addEventListener('change', tut); tut();
    // Cuotas: plantilla / este policía
    function val(name) {
        var row = form.querySelector('.cuota-override-row[data-field="' + name + '"]'), custom = row.querySelector('input[value="custom"]').checked, inp = row.querySelector('input[type=number]');
        return { custom: custom, v: custom ? (parseInt(inp.value, 10) || 0) : parseInt(row.dataset.general, 10) };
    }
    function resultado() {
        var ap = val('dias_ap_defecto'), bl = val('bloques_anuales_defecto'), db = val('dias_por_bloque');
        document.getElementById('pol-res-ap').textContent = ap.v;
        var bAp = document.getElementById('pol-res-badge-ap'); bAp.textContent = ap.custom ? 'AP personalizado' : 'AP según plantilla'; bAp.className = 'badge cuota-result-badge ' + (ap.custom ? 'badge-warning' : 'badge-secondary');
        document.getElementById('pol-res-vac').textContent = bl.v * db.v;
        document.getElementById('pol-res-vac-hint').textContent = bl.v + ' bloques × ' + db.v + ' días';
        var pv = bl.custom || db.custom, bV = document.getElementById('pol-res-badge-vac'); bV.textContent = pv ? 'Vacaciones personalizadas' : 'Vacaciones según plantilla'; bV.className = 'badge cuota-result-badge ' + (pv ? 'badge-warning' : 'badge-secondary');
        document.getElementById('f-cvac').step = Math.max(1, db.v);
        return { ap: ap.v, vac: bl.v * db.v };
    }
    form.querySelectorAll('.cuota-override-row').forEach(function (row) {
        var inp = row.querySelector('input[type=number]'), box = row.querySelector('.cuota-override-custom');
        row.querySelectorAll('input[type=radio]').forEach(function (r) { r.addEventListener('change', function () {
            var custom = row.querySelector('input[value="custom"]').checked;
            inp.disabled = !custom; box.classList.toggle('is-hidden', !custom); if (!custom) inp.value = row.dataset.general; else inp.focus();
            resultado();
        }); });
        inp.addEventListener('input', resultado);
    });
    document.getElementById('cuota-aplicar-ap').onclick = function () { document.getElementById('f-cap').value = resultado().ap; };
    document.getElementById('cuota-aplicar-vac').onclick = function () { document.getElementById('f-cvac').value = resultado().vac; };
    resultado();
})();
</script>
@endpush
