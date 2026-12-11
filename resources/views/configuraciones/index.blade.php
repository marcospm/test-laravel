@extends('layouts.app')

@section('title', 'Configuraciones · Policía Local de Sa Pobla')

@php
    $C = \App\Http\Controllers\ConfiguracionController::class;
    $R = \App\Support\Reglas::class;
    // Valor efectivo (guardado o por defecto) para un campo numérico.
    $num = function (string $ruta) use ($C, $leer) { $v = $leer($ruta); return $v === null || $v === '' ? $C::NUMEROS[$ruta][3] : $v; };
    $campo = function (string $ruta, string $id, ?string $label = null, ?string $ayuda = null) use ($C, $num) {
        [$l, $min, $max, $def] = $C::NUMEROS[$ruta];
        $name = 'n['.str_replace('.', '_', $ruta).']';

        return '<div class="form-group"><label class="form-label" for="'.$id.'">'.e($label ?? $l).'</label>'
            .'<input class="form-control" type="number" id="'.$id.'" name="'.$name.'" min="'.$min.'" max="'.$max.'" required value="'.e($num($ruta)).'" data-def="'.$def.'">'
            .'<p class="form-help">'.e($ayuda ?? 'Por defecto: '.$def.'.').'</p></div>';
    };
    $etq = fn ($p) => ($p->numero_interno ?: ($p->username ?: '#'.$p->id)).($p->nombre ? ' · '.$p->nombre : '');
@endphp

@section('content')
<div class="container" style="max-width:1100px">
    <h1>Configuraciones</h1>
    <p class="text-muted">
        Parámetros operativos según las normas del cuadrante 2027 (cambios, vacaciones, AP, Sant Antoni) y avisos de Telegram.
        Solo el administrador puede modificarlos. Para el contenido de la web pública usa <a href="{{ route('web.edit') }}">Configuración web</a>.
    </p>

    <form method="POST" action="{{ route('configuraciones.guardar') }}" id="form-reglas" data-confirmar-salida>
        @csrf
        <div class="form-actions" style="margin-top:0">
            <button type="submit" class="btn btn-admin">Guardar configuraciones</button>
            <button type="button" class="btn btn-secondary" id="btn-restaurar">Restaurar valores por defecto</button>
            <button type="button" class="btn btn-secondary" id="btn-cfg-abrir">Abrir todas</button>
            <button type="button" class="btn btn-secondary" id="btn-cfg-cerrar">Cerrar todas</button>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>

        {{-- Menú del inicio --}}
        <details class="config-section card mb-4" open>
            <summary class="config-section-summary"><span class="config-section-title">Menú del inicio</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Cada acceso del inicio es un interruptor. Encendido se ve en el inicio; apagado no. Por defecto están encendidos el buzón de sugerencias, el informe semanal, las órdenes de servicio y la auditoría. Los accesos de administrador (Policías, Configuraciones…) se ven siempre para el administrador.</p>
                @foreach ($modGrupos as $grupo => $items)
                    <div class="form-group">
                        <p class="form-label">{{ $grupo }}</p>
                        <div class="dashboard-toggles">
                            @foreach ($items as $id => [$label, $solo])
                                <label class="config-toggle">
                                    <input type="checkbox" name="mod[{{ $id }}]" value="1" @checked($visible($id))>
                                    <span class="config-toggle-ui" aria-hidden="true"></span>
                                    <span class="config-toggle-text"><strong>{{ $label }}</strong>
                                        @if ($solo === 'admin')<span class="form-help" style="margin:0">Solo administrador</span>@elseif ($solo === 'mando')<span class="form-help" style="margin:0">Administrador o supervisor</span>@endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </details>

        {{-- AP --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Asuntos propios (AP)</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Cuota de AP de la plantilla. Se puede personalizar en cada ficha de policía.</p>
                <div class="cuota-stat cuota-stat-ap">
                    <label class="form-label" for="ap-dias">Días de AP / año</label>
                    <input class="form-control" type="number" id="ap-dias" name="n[ap_diasApDefecto]" min="0" max="366" required value="{{ $num('ap.diasApDefecto') }}" data-def="{{ $C::NUMEROS['ap.diasApDefecto'][3] }}">
                    <span class="cuota-stat-hint">Norma base: {{ $C::NUMEROS['ap.diasApDefecto'][3] }}</span>
                </div>
                @if ($apDistinto->isEmpty())
                    <p class="cuota-overrides-empty">Nadie tiene un AP distinto: toda la plantilla usa este número.</p>
                @else
                    <div class="cuota-overrides"><p class="cuota-overrides-title">{{ $apDistinto->count() }} policía{{ $apDistinto->count() === 1 ? '' : 's' }} con AP distinto</p>
                        <ul class="cuota-overrides-list">@foreach ($apDistinto as $p)<li><a href="{{ route('policias.edit', $p->id) }}">{{ $etq($p) }} <em>{{ $p->dias_ap_defecto }} días AP</em></a></li>@endforeach</ul></div>
                @endif
                <div class="cuota-year-box">
                    <p class="cuota-year-title">Condiciones para solicitar un AP</p>
                    <div class="cuota-limits-grid">
                        {!! $campo('ap.minHorasAntelacion', 'ap-min-h', 'Antelación mínima (horas, Art. 22)') !!}
                        {!! $campo('ap.maxHorasAntelacion', 'ap-max-h', 'Antelación máxima (horas, Art. 22)', 'Por defecto: 720 h (~1 mes).') !!}
                        {!! $campo('ap.minAgentesEnTurno', 'ap-min-ag', 'Mín. agentes en turno (Art. 20)', 'Por defecto: 3. 0 no exige un mínimo de agentes.') !!}
                    </div>
                </div>
            </div>
        </details>

        {{-- Compensación --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Días de compensación</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">La noche (18:00–06:00) no se puede compensar en viernes ni en sábado, ni en festivo o evento de alta asistencia.</p>
                <div style="max-width:22rem">{!! $campo('compensacion.minAgentesEnTurno', 'comp-min-ag', 'Dotación mínima en el turno', 'Por defecto: 1. Para pedir y para aprobar el día tienen que quedar al menos estos agentes en el turno. 0 no exige un mínimo.') !!}</div>
            </div>
        </details>

        {{-- Vacaciones --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Vacaciones</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Cuota anual de servicios de vacaciones (bloques × días por bloque). El agente elige el periodo; cuentan los servicios de trabajo y los libres del ciclo no consumen cuota. Se puede personalizar en cada ficha de policía.</p>
                <div class="cuota-formula" aria-label="Cálculo de cuota de vacaciones">
                    <div class="cuota-stat cuota-stat-vac"><label class="form-label" for="vac-bloques">Bloques anuales</label>
                        <input class="form-control" type="number" id="vac-bloques" name="n[vacaciones_maxBloquesAnualesDefecto]" min="1" max="50" required value="{{ $num('vacaciones.maxBloquesAnualesDefecto') }}" data-def="5">
                        <span class="cuota-stat-hint">Norma base: 5</span></div>
                    <span class="cuota-formula-op" aria-hidden="true">×</span>
                    <div class="cuota-stat cuota-stat-vac"><label class="form-label" for="vac-dias">Días por bloque</label>
                        <input class="form-control" type="number" id="vac-dias" name="n[vacaciones_diasPorBloque]" min="1" max="30" required value="{{ $num('vacaciones.diasPorBloque') }}" data-def="2">
                        <span class="cuota-stat-hint">Norma base: 2</span></div>
                    <span class="cuota-formula-op" aria-hidden="true">=</span>
                    <div class="cuota-stat cuota-stat-total"><span class="cuota-stat-label">Vacaciones / año</span><strong id="vac-total">{{ $num('vacaciones.maxBloquesAnualesDefecto') * $num('vacaciones.diasPorBloque') }}</strong><span class="cuota-stat-unit">servicios</span></div>
                </div>
                @if ($vacDistinto->isEmpty())
                    <p class="cuota-overrides-empty">Nadie tiene vacaciones distintas: toda la plantilla usa esta cuota.</p>
                @else
                    <div class="cuota-overrides"><p class="cuota-overrides-title">{{ $vacDistinto->count() }} policía{{ $vacDistinto->count() === 1 ? '' : 's' }} con vacaciones distintas</p>
                        <ul class="cuota-overrides-list">@foreach ($vacDistinto as $p)@php $v = $reglas->vacaciones($p); @endphp<li><a href="{{ route('policias.edit', $p->id) }}">{{ $etq($p) }} <em>{{ $v['maxBloquesAnualesDefecto'] }} × {{ $v['diasPorBloque'] }} = {{ $v['diasVacacionesDefecto'] }} días</em></a></li>@endforeach</ul></div>
                @endif
                <div class="cuota-year-box">
                    <p class="cuota-year-title">Límites al pedir vacaciones</p>
                    <div class="cuota-limits-grid">
                        {!! $campo('vacaciones.maxPersonasPorGrupo', 'vac-grupo', 'Máx. del mismo grupo / día', 'Por defecto: 2. Al menos uno del grupo sigue de servicio.') !!}
                        {!! $campo('vacaciones.maxPersonasPlantilla', 'vac-plantilla', 'Máx. de toda la plantilla / día (Art. 17)') !!}
                        {!! $campo('vacaciones.minDotacionPorTurno', 'vac-dotacion', 'Dotación mínima del turno') !!}
                    </div>
                </div>
            </div>
        </details>
        <p class="form-help" style="margin:-.35rem 0 1.25rem"><a href="{{ route('policias.index') }}">Abrir gestión de policías</a> para asignar una cuota distinta a un agente.</p>

        {{-- Telegram --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Telegram
                @if (! $tg['enabled'])<span class="badge badge-secondary">Desactivado</span>@elseif ($tg['redirectAll'])<span class="badge badge-warning">Modo prueba</span>@else<span class="badge badge-success">Activo</span>@endif</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                @unless ($tokenConfigurado)<p class="alert alert-warning">Falta TELEGRAM_BOT_TOKEN en las variables de entorno de Wasmer: no se enviará nada.</p>@endunless
                <label class="config-toggle"><input type="checkbox" name="tg_enabled" value="1" @checked($tg['enabled'])><span class="config-toggle-ui" aria-hidden="true"></span>
                    <span class="config-toggle-text"><strong>Avisos de Telegram</strong><span class="form-help" style="margin:0">Si está desactivado, no se envía ningún mensaje: ni avisos, ni documentos, ni el informe semanal. Los avisos siguen apareciendo dentro de la app.</span></span></label>
                <label class="config-toggle" style="margin-top:1rem"><input type="checkbox" name="tg_grupo_prolongacion" value="1" @checked($tg['notifyGrupoProlongacion'])><span class="config-toggle-ui" aria-hidden="true"></span>
                    <span class="config-toggle-text"><strong>Avisar al grupo al solicitar prolongación</strong><span class="form-help" style="margin:0">Cuando un agente pida una prolongación de jornada se avisa por Telegram a los demás miembros de su grupo de cuadrante.</span></span></label>
                <label class="config-toggle" style="margin-top:1rem"><input type="checkbox" name="tg_redirect_all" value="1" @checked($tg['redirectAll'])><span class="config-toggle-ui" aria-hidden="true"></span>
                    <span class="config-toggle-text"><strong>Modo prueba: todo a un solo chat</strong><span class="form-help" style="margin:0">Todas las notificaciones de Telegram (avisos y documentos) se envían a este chat y no a los agentes. Sirve para probar sin avisar a la plantilla.</span></span></label>
                <div class="form-group" style="margin-top:.75rem;max-width:36rem">
                    <label class="form-label" for="tg-redirect-agente">Chat de un agente</label>
                    <select class="form-control" id="tg-redirect-agente" name="tg_redirect_policia" @disabled($conTelegram->isEmpty())>
                        <option value="">{{ $conTelegram->isEmpty() ? 'Ningún agente tiene chat de Telegram' : 'Elegir un agente…' }}</option>
                        @foreach ($conTelegram as $p)<option value="{{ $p->id }}" data-chat="{{ $R::chatId($p->telegram_chat_id) }}" @selected((int) $leer('telegram.redirectPoliciaId') === (int) $p->id)>{{ $etq($p) }}</option>@endforeach
                    </select>
                    <label class="form-label" for="tg-redirect-chat" style="margin-top:.75rem">Chat ID de prueba</label>
                    <input class="form-control" type="text" inputmode="numeric" id="tg-redirect-chat" name="tg_redirect_chat" autocomplete="off" spellcheck="false" placeholder="Ej. 123456789 o -1001234567890" value="{{ $tg['redirectChatId'] }}">
                    <p class="form-help" style="margin-bottom:0">Elige el chat guardado de un agente, o escribe un ID (el de @userinfobot o un grupo de pruebas). Guarda para que empiece a aplicarse.</p>
                </div>
                <div class="d-flex gap-2" style="flex-wrap:wrap;margin-top:1rem;align-items:center">
                    <button type="submit" form="form-tg-grupo" class="btn btn-secondary">Probar envío al grupo</button>
                    <button type="submit" form="form-tg-chat" class="btn btn-secondary" id="btn-tg-chat">Probar este chat</button>
                    <span class="form-help" style="margin:0">Chat grupo: <code>{{ $grupoChat ?: '— (falta TELEGRAM_CHAT_ID)' }}</code></span>
                </div>
            </div>
        </details>

        {{-- Buzón de sugerencias --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Buzón de sugerencias</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Quien escribe elige en cada sugerencia si aparece su nombre o si se envía como anónima.</p>
                <p class="form-help" style="margin-top:1rem">Elige qué usuarios reciben las sugerencias de servicio (no son mensajes personales). Aparecen todos los usuarios activos (incluido el administrador y el Subinspector). Si no marcas a nadie, solo las recibirán los administradores. Cada destinatario solo puede marcarlas como leídas.</p>
                @include('configuraciones._personas', ['ruta' => 'sugerencias.destinatariosIds', 'label' => 'Destinatarios', 'lista' => $todos, 'extra' => function ($p) {
                    $x = array_filter([$p->isAdmin() ? 'Admin' : null, $p->isSupervisor() ? 'Supervisor' : null, $p->categoria === 'Subinspector' ? 'Subinspector' : null]);
                    return $x ? ' ('.implode(', ', $x).')' : '';
                }])
            </div>
        </details>

        {{-- Informe fin de semana --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Informe fin de semana (Telegram)</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Marca quién debe recibir el PDF del comunicado de fin de semana. Al pulsar «Enviar por Telegram» saldrán preseleccionados (solo les llega si tienen Telegram vinculado).</p>
                @include('configuraciones._personas', ['ruta' => 'informeFinDeSemana.destinatariosTelegramIds', 'label' => 'Destinatarios del PDF', 'lista' => $agentes, 'extra' => fn ($p) => $R::chatId($p->telegram_chat_id) ? '' : ' · sin Telegram'])
            </div>
        </details>

        {{-- Vestuario y armamento --}}
        @foreach (['vestuario' => ['Vestuario', 'Elige quién recibe y resuelve las peticiones de vestuario (avisos en la app y Telegram). Quien marques podrá ver pendientes, aprobar y rechazar.', 'Estos ítems aparecen en la petición de vestuario. Puedes añadir, editar el nombre, ocultarlos o eliminarlos. «Pedir descripción» sirve para artículos tipo «Altre uniformitat».'],
                   'armamento' => ['Armamento', 'Indica quién recibe y resuelve las peticiones de armamento.', 'Crea pistolas, cargadores, sprays, etc. Si no hay ninguno, el agente no podrá enviar peticiones hasta que añadas ítems.']] as $tipo => [$titulo, $ayuda, $ayudaArt])
            <details class="config-section card mb-4">
                <summary class="config-section-summary"><span class="config-section-title">{{ $titulo }}</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
                <div class="config-section-body card-body">
                    <p class="form-help">{{ $ayuda }}</p>
                    @include('configuraciones._personas', ['ruta' => "{$tipo}.destinatariosIds", 'label' => 'Quién recibe las peticiones', 'lista' => $agentes, 'extra' => null, 'seleccion' => $responsables[$tipo]])
                    <h3 style="font-size:1.05rem;margin:1.25rem 0 .5rem">Artículos del formulario</h3>
                    <p class="form-help">{{ $ayudaArt }}</p>
                    <div class="table-responsive">
                        <table class="table table-stack-mobile">
                            <thead><tr><th>Nombre</th><th>Descripción extra</th><th>Visible</th><th></th></tr></thead>
                            <tbody id="art-{{ $tipo }}" data-tipo="{{ $tipo }}">
                            @forelse ($articulos[$tipo] as $i => $a)
                                <tr data-art>
                                    <td data-label="Nombre"><input type="hidden" name="art[{{ $tipo }}][{{ $i }}][value]" value="{{ $a['value'] }}"><input class="form-control" name="art[{{ $tipo }}][{{ $i }}][label]" value="{{ $a['label'] }}" maxlength="80" required aria-label="Nombre del artículo"></td>
                                    <td data-label="Descripción"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[{{ $tipo }}][{{ $i }}][requiereDetalle]" value="1" @checked($a['requiereDetalle'])> Pedir descripción</label></td>
                                    <td data-label="Activo"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[{{ $tipo }}][{{ $i }}][activo]" value="1" @checked($a['activo'])> En el formulario</label></td>
                                    <td data-label=""><button type="button" class="btn btn-sm btn-danger" data-art-del>Eliminar</button></td>
                                </tr>
                            @empty
                                <tr class="art-vacio"><td colspan="4" class="text-muted">Sin artículos. Añade el primero.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex gap-2" style="flex-wrap:wrap;margin-top:.75rem;align-items:flex-end">
                        <div class="form-group" style="margin:0;flex:1;min-width:180px"><label class="form-label" for="art-nuevo-{{ $tipo }}">Nuevo artículo</label>
                            <input class="form-control" id="art-nuevo-{{ $tipo }}" maxlength="80" placeholder="{{ $tipo === 'vestuario' ? 'Nombre (ej. Polo hivern)' : 'Nombre (ej. Cargador)' }}"></div>
                        <button type="button" class="btn btn-secondary" data-art-add="{{ $tipo }}">Añadir</button>
                    </div>
                    <p class="form-help">Las peticiones antiguas conservan el nombre aunque elimines el artículo.</p>
                </div>
            </details>
        @endforeach

        {{-- Cambios de turno --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Cambios de turno</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Un servicio por otro, dentro del mismo año, sin tope de número. Tiene que respetar la jornada y el descanso.</p>
                <div style="max-width:22rem">{!! $campo('cambiosTurno.minHorasAntelacion', 'ct-antelacion', 'Horas de antelación mínimas', 'Por defecto: 72 h. 0 no exige antelación.') !!}</div>
            </div>
        </details>

        {{-- Festivos y eventos --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Festivos y eventos</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Esos días no se puede disfrutar un día de compensación en el turno de noche (18:00–06:00). El turno de día sí, si queda la dotación mínima.</p>
                <div id="dias-especiales">
                    @foreach ($dias as $i => $d)
                        <div class="dia-especial-row">
                            <input class="form-control de-fecha" type="date" name="dias[{{ $i }}][fecha]" value="{{ $d['fecha'] ?? '' }}" aria-label="Fecha">
                            <select class="form-control de-tipo" name="dias[{{ $i }}][tipo]" aria-label="Tipo"><option value="festivo" @selected(($d['tipo'] ?? '') !== 'evento')>Festivo</option><option value="evento" @selected(($d['tipo'] ?? '') === 'evento')>Evento</option></select>
                            <input class="form-control de-etiqueta" type="text" maxlength="80" placeholder="Nombre" name="dias[{{ $i }}][etiqueta]" value="{{ $d['etiqueta'] ?? '' }}" aria-label="Nombre">
                            <button type="button" class="btn btn-secondary btn-sm de-quitar">Quitar</button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-secondary btn-sm" id="de-anadir">Añadir día</button>
            </div>
        </details>

        {{-- Prolongación --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Prolongación de jornada</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <div style="max-width:28rem">{!! $campo('prolongacion.maxHorasPlazoSolicitud', 'prol-plazo', 'Plazo para solicitar (horas tras fin de turno prolongado)', 'Por defecto: 6 h. El agente tiene estas horas tras finalizar su turno prolongado para registrar la solicitud.') !!}</div>
            </div>
        </details>

        {{-- Turnos específicos --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Turnos extra específicos</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <div style="max-width:28rem">{!! $campo('turnoEspecifico.maxHorasPlazoSolicitud', 'tesp-plazo', 'Plazo para reportar (horas tras fin de turno)', 'Por defecto: 6 h. El agente tiene este plazo tras terminar su turno para reportar horas de especialidad.') !!}</div>
                <p class="form-help" style="margin-top:1rem">Usuarios autorizados para asignar turnos específicos. Además de admin/supervisor y responsables de equipo.</p>
                @include('configuraciones._personas', ['ruta' => 'turnoEspecifico.asignadoresIds', 'label' => 'Usuarios autorizados para asignar turnos específicos', 'lista' => $agentes, 'extra' => null])
            </div>
        </details>

        {{-- Turnos extra (creación) --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Turnos extra (creación)</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Además de admin/supervisor y responsables de equipo, puedes autorizar aquí a usuarios concretos para crear turnos extra.</p>
                @include('configuraciones._personas', ['ruta' => 'turnosExtra.creadoresIds', 'label' => 'Usuarios autorizados', 'lista' => $agentes, 'extra' => null])
            </div>
        </details>

        {{-- Turnos extra (asignación) --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Turnos extra (asignación de personas)</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Además de admin/supervisor, puedes autorizar aquí a usuarios concretos para asignar o desasignar agentes en turnos extra.</p>
                @include('configuraciones._personas', ['ruta' => 'turnosExtra.asignadoresIds', 'label' => 'Usuarios autorizados', 'lista' => $agentes, 'extra' => null])
            </div>
        </details>

        {{-- Órdenes de servicio --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Órdenes de servicio (PDF)</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Además de admin y supervisor, marca quién puede colgar y eliminar órdenes de servicio. Todo el plantel puede consultarlas.</p>
                @include('configuraciones._personas', ['ruta' => 'ordenesServicio.gestoresIds', 'label' => 'Usuarios autorizados', 'lista' => $agentes, 'extra' => null])
            </div>
        </details>

        {{-- Prioridad horas extra --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Prioridad horas extra (equidad)</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <div class="cuota-limits-grid">
                    {!! $campo('prioridadExtra.desbalanceMinHoras', 'px-min-h', 'Umbral fijo de desbalance (horas)', 'Por defecto: 6 h.') !!}
                    {!! $campo('prioridadExtra.desbalancePctMedia', 'px-pct', 'Porcentaje sobre la media del grupo (%)', 'Por defecto: 35%.') !!}
                    {!! $campo('prioridadExtra.desbalanceMinPersonasGrupo', 'px-min-g', 'Mínimo de personas para evaluar grupo', 'Por defecto: 3.') !!}
                </div>
            </div>
        </details>

        {{-- Sant Antoni --}}
        <details class="config-section card mb-4">
            <summary class="config-section-summary"><span class="config-section-title">Sant Antoni (Art. 19 y 26)</span><span class="config-section-chevron" aria-hidden="true"></span></summary>
            <div class="config-section-body card-body">
                <p class="form-help">Si ambas fechas están, no se admiten vacaciones ni AP en ese periodo.</p>
                <div class="cuota-limits-grid">
                    <div class="form-group"><label class="form-label" for="sa-inicio">Inicio</label><input class="form-control" type="date" id="sa-inicio" name="sa_inicio" value="{{ $leer('santAntoni.inicio') }}"></div>
                    <div class="form-group"><label class="form-label" for="sa-fin">Fin</label><input class="form-control" type="date" id="sa-fin" name="sa_fin" value="{{ $leer('santAntoni.fin') }}"></div>
                </div>
            </div>
        </details>

        <div class="form-actions">
            <button type="submit" class="btn btn-admin">Guardar configuraciones</button>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </form>
    <form method="POST" action="{{ route('configuraciones.probarTelegram') }}" id="form-tg-grupo">@csrf</form>
    <form method="POST" action="{{ route('configuraciones.probarTelegram') }}" id="form-tg-chat">@csrf<input type="hidden" name="chat" id="tg-chat-probar"></form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('form-reglas');
    // Total de vacaciones
    var b = document.getElementById('vac-bloques'), d = document.getElementById('vac-dias'), t = document.getElementById('vac-total');
    function total() { t.textContent = (parseInt(b.value, 10) || 0) * (parseInt(d.value, 10) || 0); }
    b.addEventListener('input', total); d.addEventListener('input', total);
    // Abrir / cerrar todas
    document.getElementById('btn-cfg-abrir').onclick = function () { document.querySelectorAll('details.config-section').forEach(function (x) { x.open = true; }); };
    document.getElementById('btn-cfg-cerrar').onclick = function () { document.querySelectorAll('details.config-section').forEach(function (x) { x.open = false; }); };
    // Restaurar valores de norma (solo números; Telegram, personas y artículos no se tocan)
    document.getElementById('btn-restaurar').onclick = function () {
        if (!confirm('¿Restaurar los valores de norma en el formulario? Telegram, las personas autorizadas y los artículos no se cambian. Después hay que pulsar Guardar.')) return;
        form.querySelectorAll('input[data-def]').forEach(function (i) { i.value = i.dataset.def; });
        form.querySelectorAll('input[name="sa_inicio"], input[name="sa_fin"]').forEach(function (i) { i.value = ''; });
        total(); form.dispatchEvent(new Event('input', { bubbles: true }));
        document.querySelectorAll('details.config-section').forEach(function (x) { x.open = true; });
    };
    // Buscar en listas de personas
    document.querySelectorAll('.cfg-list-filter').forEach(function (inp) {
        inp.addEventListener('input', function () {
            var q = inp.value.trim().toLowerCase();
            inp.nextElementSibling.querySelectorAll('label').forEach(function (l) { l.style.display = !q || l.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none'; });
        });
        inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    });
    // Telegram: chat de un agente → chat de prueba
    var sel = document.getElementById('tg-redirect-agente'), chat = document.getElementById('tg-redirect-chat');
    sel.addEventListener('change', function () { var o = sel.selectedOptions[0]; if (o && o.dataset.chat) chat.value = o.dataset.chat; });
    chat.addEventListener('input', function () { var o = sel.selectedOptions[0]; if (o && o.dataset.chat !== chat.value.trim()) sel.value = ''; });
    document.getElementById('form-tg-chat').addEventListener('submit', function (e) {
        if (!chat.value.trim()) { e.preventDefault(); alert('Escribe o elige primero un chat de prueba.'); return; }
        document.getElementById('tg-chat-probar').value = chat.value.trim();
    });
    // Festivos y eventos
    var cont = document.getElementById('dias-especiales'), n = cont.children.length + 100;
    document.getElementById('de-anadir').onclick = function () {
        var i = n++, div = document.createElement('div'); div.className = 'dia-especial-row';
        div.innerHTML = '<input class="form-control de-fecha" type="date" name="dias[' + i + '][fecha]" aria-label="Fecha" required>' +
            '<select class="form-control de-tipo" name="dias[' + i + '][tipo]" aria-label="Tipo"><option value="festivo">Festivo</option><option value="evento">Evento</option></select>' +
            '<input class="form-control de-etiqueta" type="text" maxlength="80" placeholder="Nombre" name="dias[' + i + '][etiqueta]" aria-label="Nombre">' +
            '<button type="button" class="btn btn-secondary btn-sm de-quitar">Quitar</button>';
        cont.appendChild(div); div.querySelector('input').focus(); form.dispatchEvent(new Event('input', { bubbles: true }));
    };
    cont.addEventListener('click', function (e) { if (e.target.classList.contains('de-quitar')) { e.target.closest('.dia-especial-row').remove(); form.dispatchEvent(new Event('input', { bubbles: true })); } });
    // Artículos de vestuario / armamento
    var k = 1000;
    function filaArt(tipo, label) {
        var i = k++, tr = document.createElement('tr'); tr.setAttribute('data-art', '');
        tr.innerHTML = '<td data-label="Nombre"><input type="hidden" name="art[' + tipo + '][' + i + '][value]" value=""><input class="form-control" name="art[' + tipo + '][' + i + '][label]" maxlength="80" required aria-label="Nombre del artículo"></td>' +
            '<td data-label="Descripción"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[' + tipo + '][' + i + '][requiereDetalle]" value="1"> Pedir descripción</label></td>' +
            '<td data-label="Activo"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[' + tipo + '][' + i + '][activo]" value="1" checked> En el formulario</label></td>' +
            '<td data-label=""><button type="button" class="btn btn-sm btn-danger" data-art-del>Eliminar</button></td>';
        tr.querySelector('input[maxlength]').value = label;
        return tr;
    }
    document.querySelectorAll('[data-art-add]').forEach(function (btn) {
        var tipo = btn.dataset.artAdd, inp = document.getElementById('art-nuevo-' + tipo), body = document.getElementById('art-' + tipo);
        function add() {
            var l = inp.value.trim(); if (!l) { alert('Escribe el nombre del artículo.'); inp.focus(); return; }
            var v = body.querySelector('.art-vacio'); if (v) v.remove();
            body.appendChild(filaArt(tipo, l)); inp.value = ''; inp.focus(); form.dispatchEvent(new Event('input', { bubbles: true }));
        }
        btn.onclick = add;
        inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
    });
    document.addEventListener('click', function (e) {
        if (!e.target.hasAttribute('data-art-del')) return;
        var tr = e.target.closest('tr'), nombre = tr.querySelector('input[maxlength]').value || 'este artículo';
        if (!confirm('¿Eliminar «' + nombre + '» del catálogo? Las peticiones antiguas conservarán el nombre.')) return;
        var body = tr.parentNode; tr.remove();
        if (!body.querySelector('tr[data-art]')) body.innerHTML = '<tr class="art-vacio"><td colspan="4" class="text-muted">Sin artículos. Añade el primero.</td></tr>';
        form.dispatchEvent(new Event('input', { bubbles: true }));
    });
})();
</script>
@endpush
