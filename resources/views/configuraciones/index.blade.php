@extends('layouts.app')

@section('title', 'Configuraciones · Policía Local de Sa Pobla')

@php
    $C = \App\Http\Controllers\ConfiguracionController::class;
    $secciones = [
        'AP (asuntos propios)' => ['ap.diasApDefecto', 'ap.minHorasAntelacion', 'ap.maxHorasAntelacion', 'ap.minAgentesEnTurno'],
        'Vacaciones' => ['vacaciones.maxBloquesAnualesDefecto', 'vacaciones.diasPorBloque', 'vacaciones.maxPersonasPorGrupo', 'vacaciones.maxPersonasPlantilla', 'vacaciones.minDotacionPorTurno'],
        'Compensación y cambios de turno' => ['compensacion.minAgentesEnTurno', 'cambiosTurno.minHorasAntelacion'],
        'Prolongación y turnos específicos' => ['prolongacion.maxHorasPlazoSolicitud', 'turnoEspecifico.maxHorasPlazoSolicitud'],
        'Prioridad de horas extra' => ['prioridadExtra.desbalanceMinHoras', 'prioridadExtra.desbalancePctMedia', 'prioridadExtra.desbalanceMinPersonasGrupo'],
    ];
@endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div><h1>Configuraciones</h1><p class="text-muted">Reglas de la aplicación. Solo el administrador puede cambiarlas. Un campo vacío usa el valor por defecto.</p></div>
        <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
    </div>
    <form method="POST" action="{{ route('configuraciones.guardar') }}">
        @csrf
        <details class="card mb-4" open><summary class="card-body" style="cursor:pointer"><strong>Telegram</strong>
            @if (! $tg['enabled'])<span class="badge badge-secondary">Desactivado</span>@elseif ($tg['redirectAll'])<span class="badge badge-warning">Modo prueba</span>@else<span class="badge badge-success">Activo</span>@endif</summary>
            <div class="card-body" style="padding-top:0">
                @unless ($tokenConfigurado)<p class="alert alert-warning">Falta TELEGRAM_BOT_TOKEN en las variables de entorno de Wasmer: no se enviará nada.</p>@endunless
                <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="tg_enabled" value="1" @checked($tg['enabled'])> Enviar avisos por Telegram</label>
                <p class="form-help">Si lo desactivas, la aplicación no envía ningún mensaje (los avisos siguen apareciendo dentro de la app).</p>
                <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="tg_redirect_all" value="1" @checked($tg['redirectAll'])> Modo prueba: enviar todos los avisos a un solo chat</label>
                <div class="form-group" style="max-width:20rem"><label class="form-label">Chat del modo prueba</label><input class="form-control" name="tg_redirect_chat" value="{{ $tg['redirectChatId'] }}" placeholder="ej. 401628454"></div>
                <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="tg_grupo_prolongacion" value="1" @checked($tg['notifyGrupoProlongacion'])> Avisar a los compañeros del grupo cuando alguien comunica una prolongación</label>
            </div>
        </details>

        @foreach ($secciones as $titulo => $rutas)
            <details class="card mb-4"><summary class="card-body" style="cursor:pointer"><strong>{{ $titulo }}</strong></summary>
                <div class="card-body d-flex gap-2" style="flex-wrap:wrap;padding-top:0">
                    @foreach ($rutas as $ruta)
                        @php [$label, $min, $max, $def] = $C::NUMEROS[$ruta]; @endphp
                        <div class="form-group" style="min-width:14rem;flex:1"><label class="form-label">{{ $label }}</label>
                            <input class="form-control" type="number" min="{{ $min }}" max="{{ $max }}" name="n[{{ str_replace('.', '_', $ruta) }}]" value="{{ $leer($ruta) }}" placeholder="por defecto: {{ $def }}"></div>
                    @endforeach
                </div>
            </details>
        @endforeach

        <details class="card mb-4"><summary class="card-body" style="cursor:pointer"><strong>Sant Antoni y días especiales</strong></summary>
            <div class="card-body" style="padding-top:0">
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <div class="form-group"><label class="form-label">Sant Antoni: inicio</label><input class="form-control" type="date" name="sa_inicio" value="{{ $leer('santAntoni.inicio') }}"></div>
                    <div class="form-group"><label class="form-label">Fin</label><input class="form-control" type="date" name="sa_fin" value="{{ $leer('santAntoni.fin') }}"></div>
                </div>
                <div class="form-group"><label class="form-label">Días especiales (uno por línea: AAAA-MM-DD;festivo|evento;Etiqueta)</label>
                    <textarea class="form-control" name="dias_especiales" rows="5" placeholder="2027-07-25;festivo;Sant Jaume">{{ $dias }}</textarea></div>
            </div>
        </details>

        <details class="card mb-4"><summary class="card-body" style="cursor:pointer"><strong>Personas autorizadas y destinatarios</strong></summary>
            <div class="card-body" style="padding-top:0">
                @foreach ($C::LISTAS as $ruta => $label)
                    @php $sel = array_map('intval', (array) $leer($ruta, [])); @endphp
                    <fieldset class="form-group"><legend class="form-label">{{ $label }}</legend>
                        <div class="d-flex gap-2" style="flex-wrap:wrap">
                            @foreach ($agentes as $a)
                                <label class="d-flex gap-2" style="align-items:center;min-width:7rem"><input type="checkbox" name="l[{{ str_replace('.', '_', $ruta) }}][]" value="{{ $a->id }}" @checked(in_array((int) $a->id, $sel, true))> Nº {{ $a->numero_interno }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
                <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="sugerencias_anonimas" value="1" @checked($leer('sugerencias.anonimas', false))> Sugerencias anónimas (quien las recibe no ve al autor)</label>
            </div>
        </details>

        <details class="card mb-4"><summary class="card-body" style="cursor:pointer"><strong>Accesos del inicio</strong></summary>
            <div class="card-body d-flex gap-2" style="flex-wrap:wrap;padding-top:0">
                @foreach ($modulos as $id => [$label, $grupo])
                    <label class="d-flex gap-2" style="align-items:center;min-width:14rem"><input type="checkbox" name="mod[{{ $id }}]" value="1" @checked($visible($id))> {{ $label }} <small class="text-muted">({{ $grupo }})</small></label>
                @endforeach
            </div>
        </details>

        <div class="form-actions"><button class="btn btn-primary" type="submit">Guardar configuración</button></div>
    </form>
    <form method="POST" action="{{ route('configuraciones.probarTelegram') }}" style="margin-top:1rem">@csrf<button class="btn btn-secondary" type="submit">Probar Telegram (grupo)</button></form>
</div>
@endsection
