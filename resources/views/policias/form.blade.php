@extends('layouts.app')

@php
    $v = fn ($k, $def = '') => old($k, $p?->{$k} ?? $def);
    $roles = old('roles', $p ? $p->roles() : ['ROLE_POLICIA']);
@endphp

@section('title', ($p ? 'Editar policía' : 'Nuevo policía').' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>{{ $p ? 'Editar policía · Nº '.$p->numero_interno : 'Nuevo policía' }}</h1>
    <div class="card mb-4"><div class="card-body">
        <form method="POST" action="{{ $p ? route('policias.update', $p->id) : route('policias.store') }}" id="pol-form">
            @csrf
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group"><label class="form-label">Usuario</label><input class="form-control" name="username" required maxlength="60" value="{{ $v('username') }}"></div>
                <div class="form-group" style="flex:1"><label class="form-label">Nombre</label><input class="form-control" name="nombre" maxlength="160" value="{{ $v('nombre') }}"></div>
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group"><label class="form-label">Nº interno</label><input class="form-control" name="numero_interno" required maxlength="20" value="{{ $v('numero_interno') }}"></div>
                <div class="form-group"><label class="form-label">Nº autonómica</label><input class="form-control" name="numero_autonomica" maxlength="20" value="{{ $v('numero_autonomica') }}"></div>
                <div class="form-group"><label class="form-label">Categoría</label>
                    <select class="form-control" name="categoria" id="pol-cat" required>@foreach (\App\Services\PoliciaAdminService::CATEGORIAS as $c)<option @selected($v('categoria', 'Policía') === $c)>{{ $c }}</option>@endforeach</select></div>
            </div>
            <fieldset class="form-group"><legend class="form-label">Roles</legend>
                @foreach (\App\Services\PoliciaAdminService::ROLES as $k => $l)
                    <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="roles[]" value="{{ $k }}" @checked(in_array($k, $roles, true)) @if ($k === 'ROLE_POLICIA') checked onclick="return false" @endif> {{ $l }}</label>
                @endforeach
                <p class="form-help">Todo policía es Usuario. Admin y Supervisor se suman. Los responsables de vestuario/armamento se eligen en Configuraciones.</p>
            </fieldset>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group" style="flex:1;min-width:14rem"><label class="form-label">Depende de (responsable que aprueba)</label>
                    <select class="form-control" name="depende_de_id"><option value="">—</option>@foreach ($responsables as $r)<option value="{{ $r->id }}" @selected((string) $v('depende_de_id') === (string) $r->id)>Nº {{ $r->numero_interno }} ({{ $r->nombre ?: $r->username }})</option>@endforeach</select></div>
                <div class="form-group" style="max-width:8rem"><label class="form-label">Grupo</label><input class="form-control" type="number" min="1" max="99" name="grupo" id="pol-grupo" value="{{ $v('grupo') }}"></div>
                <div class="form-group"><label class="form-label">Fecha antigüedad</label><input class="form-control" type="date" name="fecha_antiguedad" value="{{ substr((string) $v('fecha_antiguedad'), 0, 10) }}"></div>
            </div>
            <p class="form-help" id="pol-grupo-help">El Subinspector no pertenece a ningún grupo.</p>
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                <label class="d-flex gap-2" style="align-items:center"><input type="hidden" name="en_practicas" value="0"><input type="checkbox" name="en_practicas" value="1" @checked((bool) $v('en_practicas', false))> En prácticas</label>
                <label class="d-flex gap-2" style="align-items:center"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked((bool) $v('activo', true))> Activo</label>
                <div class="form-group" style="max-width:12rem"><label class="form-label">Días compensación / año</label><input class="form-control" type="number" min="0" max="366" name="dias_compensacion" value="{{ $v('dias_compensacion', 0) }}"></div>
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group" style="flex:1;min-width:14rem"><label class="form-label">Email de acceso</label><input class="form-control" type="email" name="email" value="{{ $v('email') }}" placeholder="vacío = usuario@{{ config('cuadrante.auth_email_domain') }}"></div>
                <div class="form-group"><label class="form-label">Telegram chat ID</label><input class="form-control" name="telegram_chat_id" value="{{ $v('telegram_chat_id') }}" placeholder="401628454"></div>
            </div>
            <div class="form-group"><label class="form-label">UUID de Authentication</label><input class="form-control" name="auth_user_id" value="{{ $v('auth_user_id') }}" placeholder="se rellena solo al crear el acceso">
                <p class="form-help">Solo si el usuario ya existe en Supabase → Authentication. Si no, crea el acceso con una contraseña inicial (abajo).</p></div>
            <fieldset class="form-group"><legend class="form-label">Cuotas propias (vacío = plantilla general)</legend>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <div class="form-group"><label class="form-label">Días AP / año (gral. {{ $general['ap'] }})</label><input class="form-control" type="number" min="0" max="366" name="dias_ap_defecto" value="{{ $v('dias_ap_defecto') }}"></div>
                    <div class="form-group"><label class="form-label">Bloques vacaciones (gral. {{ $general['bloques'] }})</label><input class="form-control" type="number" min="1" max="50" name="bloques_anuales_defecto" value="{{ $v('bloques_anuales_defecto') }}"></div>
                    <div class="form-group"><label class="form-label">Días por bloque (gral. {{ $general['diasBloque'] }})</label><input class="form-control" type="number" min="1" max="30" name="dias_por_bloque" value="{{ $v('dias_por_bloque') }}"></div>
                </div>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <div class="form-group"><label class="form-label">Días AP {{ $anio }}</label><input class="form-control" type="number" min="0" max="366" name="cuota_dias_ap" value="{{ old('cuota_dias_ap', $cuota->dias_ap ?? '') }}" placeholder="según cuota"></div>
                    <div class="form-group"><label class="form-label">Días vacaciones {{ $anio }}</label><input class="form-control" type="number" min="0" max="366" name="cuota_dias_vacaciones" value="{{ old('cuota_dias_vacaciones', $cuota->dias_vacaciones ?? '') }}" placeholder="según cuota"></div>
                </div>
            </fieldset>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">{{ $p ? 'Guardar' : 'Crear' }}</button>
                <a href="{{ route('policias.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>

    @if ($p)
        <div class="card mb-4"><div class="card-body">
            <h2 style="font-size:1.1rem;margin:0 0 0.5rem">Acceso a la aplicación</h2>
            <p class="text-muted">{{ $tieneAcceso ? 'Tiene acceso. Aquí puedes ponerle una contraseña nueva (si la ha olvidado).' : 'No tiene acceso todavía: ponle una contraseña inicial para crearlo.' }}</p>
            <form method="POST" action="{{ route('policias.acceso', $p->id) }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end" autocomplete="off">
                @csrf
                <div class="form-group"><label class="form-label">Contraseña</label><input class="form-control" type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"></div>
                <div class="form-group"><label class="form-label">Repetir</label><input class="form-control" type="password" name="password_confirmation" minlength="8" maxlength="72" required autocomplete="new-password"></div>
                <button class="btn btn-secondary" type="submit">{{ $tieneAcceso ? 'Cambiar contraseña' : 'Crear acceso' }}</button>
            </form>
        </div></div>

        <div class="card"><div class="card-body">
            <h2 style="font-size:1.1rem;margin:0 0 0.5rem">Policía tutor</h2>
            <p class="text-muted">En el cuadrante se verá «PT» y esos turnos dejan de contar como servicio. Al quitar el periodo vuelve a verse el turno.</p>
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
            <form method="POST" action="{{ route('policias.tutorCrear', $p->id) }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                @csrf
                <div class="form-group"><label class="form-label">Desde</label><input class="form-control" type="date" name="fecha_inicio" required></div>
                <div class="form-group"><label class="form-label">Hasta</label><input class="form-control" type="date" name="fecha_fin"></div>
                <div class="form-group"><label class="form-label">Hora inicio</label><input class="form-control" type="time" name="hora_inicio" required value="08:00"></div>
                <div class="form-group"><label class="form-label">Hora fin</label><input class="form-control" type="time" name="hora_fin" required value="15:00"></div>
                <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="publicar_extras" value="1"> Publicar turnos extra para cubrir los turnos que tape</label>
                <button class="btn btn-secondary" type="submit">Añadir periodo</button>
            </form>
        </div></div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var c = document.getElementById('pol-cat'), g = document.getElementById('pol-grupo');
    function f() { var sub = c.value === 'Subinspector'; g.disabled = sub; if (sub) g.value = ''; }
    c.addEventListener('change', f); f();
})();
</script>
@endpush
