<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Configuraciones (reglas.js): meta.rules en cuadrante_app_state. Solo admin (ruta con rol:admin y,
 * además, la base de datos solo deja cambiar meta.rules a un administrador).
 */
class ConfiguracionController extends Controller
{
    /** Campos numéricos: ruta en rules => [etiqueta, min, max, defecto]. */
    public const NUMEROS = [
        'ap.diasApDefecto' => ['Días de AP / año', 0, 366, 5],
        'ap.minHorasAntelacion' => ['Antelación mínima AP (horas, Art. 22)', 0, 8760, 24],
        'ap.maxHorasAntelacion' => ['Antelación máxima AP (horas, Art. 22)', 1, 8760, 720],
        'ap.minAgentesEnTurno' => ['Mín. agentes en turno tras conceder AP (Art. 20)', 0, 50, 3],
        'compensacion.minAgentesEnTurno' => ['Mín. agentes en turno tras conceder compensación', 0, 50, 1],
        'vacaciones.maxBloquesAnualesDefecto' => ['Bloques anuales de vacaciones', 1, 50, 5],
        'vacaciones.diasPorBloque' => ['Días por bloque', 1, 30, 2],
        'vacaciones.maxPersonasPorGrupo' => ['Máx. del mismo grupo de vacaciones el mismo día', 1, 50, 2],
        'vacaciones.maxPersonasPlantilla' => ['Máx. de la plantilla de vacaciones el mismo día (Art. 17)', 1, 100, 3],
        'vacaciones.minDotacionPorTurno' => ['Dotación mínima del turno con vacaciones', 0, 50, 3],
        'cambiosTurno.minHorasAntelacion' => ['Antelación mínima de un cambio de turno (horas)', 0, 8760, 72],
        'prolongacion.maxHorasPlazoSolicitud' => ['Plazo para comunicar una prolongación (horas tras el turno)', 0, 720, 6],
        'turnoEspecifico.maxHorasPlazoSolicitud' => ['Plazo para reportar un turno específico (horas tras el turno)', 0, 720, 6],
        'prioridadExtra.desbalanceMinHoras' => ['Desbalance: umbral fijo (horas)', 0, 1000, 6],
        'prioridadExtra.desbalancePctMedia' => ['Desbalance: % sobre la media del grupo', 0, 1000, 35],
        'prioridadExtra.desbalanceMinPersonasGrupo' => ['Desbalance: mínimo de personas para evaluar un grupo', 0, 100, 3],
    ];

    /** Listas de agentes: ruta => etiqueta. */
    public const LISTAS = [
        'turnosExtra.creadoresIds' => 'Pueden crear turnos extra (además de admin, supervisor y responsables de equipo)',
        'turnosExtra.asignadoresIds' => 'Pueden asignar y desasignar turnos extra (además de admin y supervisor)',
        'turnoEspecifico.asignadoresIds' => 'Pueden asignar turnos específicos a cualquiera',
        'ordenesServicio.gestoresIds' => 'Gestionan órdenes de servicio',
        'sugerencias.destinatariosIds' => 'Reciben las sugerencias del buzón',
        'informeFinDeSemana.destinatariosTelegramIds' => 'Reciben por Telegram el informe semanal',
        'vestuario.destinatariosIds' => 'Reciben las peticiones de vestuario',
        'armamento.destinatariosIds' => 'Reciben las peticiones de armamento',
    ];

    private static function leer(array $r, string $ruta, mixed $def = null): mixed
    {
        foreach (explode('.', $ruta) as $k) {
            if (! is_array($r) || ! array_key_exists($k, $r)) {
                return $def;
            }
            $r = $r[$k];
        }

        return $r;
    }

    private static function poner(array &$r, string $ruta, mixed $v): void
    {
        $ref = &$r;
        foreach (explode('.', $ruta) as $k) {
            if (! isset($ref[$k]) || ! is_array($ref[$k])) {
                $ref[$k] = [];
            }
            $ref = &$ref[$k];
        }
        $ref = $v;
    }

    public function index(AppState $state, Reglas $reglas)
    {
        $r = $state->rules();
        $agentes = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return view('configuraciones.index', [
            'r' => $r, 'leer' => fn ($ruta, $def = null) => self::leer($r, $ruta, $def), 'agentes' => $agentes, 'tg' => $reglas->telegram(),
            'dias' => collect($r['diasEspeciales'] ?? [])->map(fn ($d) => ($d['fecha'] ?? '').';'.($d['tipo'] ?? 'festivo').';'.($d['etiqueta'] ?? ''))->implode("\n"),
            'modulos' => collect(AppState::MODULOS)->except(['configuraciones']), 'visible' => fn ($id) => $state->moduloVisible($id),
            'tokenConfigurado' => (bool) config('services.telegram.bot_token'), 'grupoConfigurado' => (bool) config('services.telegram.chat_id'),
        ]);
    }

    public function guardar(Request $request, AppState $state)
    {
        $in = $request->all();
        $nuevos = [];
        foreach (self::NUMEROS as $ruta => [$label, $min, $max]) {
            $v = trim((string) ($in['n'][str_replace('.', '_', $ruta)] ?? ''));
            if ($v === '') {
                continue; // vacío = valor por defecto
            }
            if (! preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
                throw new ErrorNegocio("{$label}: debe ser un número entre {$min} y {$max}.");
            }
            $nuevos[$ruta] = (int) $v;
        }
        if (isset($nuevos['ap.minHorasAntelacion'], $nuevos['ap.maxHorasAntelacion']) && $nuevos['ap.maxHorasAntelacion'] < $nuevos['ap.minHorasAntelacion']) {
            throw new ErrorNegocio('La antelación máxima de AP no puede ser menor que la mínima.');
        }
        $validos = Policia::query()->pluck('id')->map(fn ($i) => (int) $i)->all();
        foreach (array_keys(self::LISTAS) as $ruta) {
            $ids = array_map('intval', (array) ($in['l'][str_replace('.', '_', $ruta)] ?? []));
            $nuevos[$ruta] = array_values(array_unique(array_intersect($ids, $validos)));
        }
        // Telegram
        $redir = trim((string) ($in['tg_redirect_chat'] ?? ''));
        if ($redir !== '' && ! Reglas::chatId($redir)) {
            throw new ErrorNegocio('El chat de pruebas de Telegram no es válido.');
        }
        if (! empty($in['tg_redirect_all']) && $redir === '') {
            throw new ErrorNegocio('Para el modo prueba de Telegram indica el chat al que se redirigen los avisos.');
        }
        $nuevos['telegram.enabled'] = ! empty($in['tg_enabled']);
        $nuevos['telegram.redirectAll'] = ! empty($in['tg_redirect_all']);
        $nuevos['telegram.redirectChatId'] = $redir;
        $nuevos['telegram.notifyGrupoProlongacion'] = ! empty($in['tg_grupo_prolongacion']);
        $nuevos['sugerencias.anonimas'] = ! empty($in['sugerencias_anonimas']);
        // Sant Antoni
        foreach (['inicio', 'fin'] as $k) {
            $v = (string) ($in["sa_{$k}"] ?? '');
            if ($v !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                throw new ErrorNegocio('Fechas de Sant Antoni no válidas.');
            }
            $nuevos["santAntoni.{$k}"] = $v ?: null;
        }
        if ($nuevos['santAntoni.inicio'] && $nuevos['santAntoni.fin'] && $nuevos['santAntoni.fin'] < $nuevos['santAntoni.inicio']) {
            throw new ErrorNegocio('Sant Antoni: la fecha de fin es anterior a la de inicio.');
        }
        // Días especiales: «AAAA-MM-DD;festivo|evento;Etiqueta» por línea
        $dias = [];
        foreach (preg_split('/\R/', (string) ($in['dias_especiales'] ?? '')) as $n => $linea) {
            if (trim($linea) === '') {
                continue;
            }
            $p = array_map('trim', explode(';', $linea, 3));
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $p[0])) {
                throw new ErrorNegocio('Días especiales, línea '.($n + 1).': la fecha debe ser AAAA-MM-DD.');
            }
            $dias[$p[0].'|'.($p[1] ?? '')] = ['fecha' => $p[0], 'tipo' => ($p[1] ?? '') === 'evento' ? 'evento' : 'festivo', 'etiqueta' => mb_substr($p[2] ?? '', 0, 80)];
        }
        ksort($dias);
        $nuevos['diasEspeciales'] = array_values($dias);
        // Inicio: módulos visibles
        $mods = [];
        foreach (array_keys(AppState::MODULOS) as $id) {
            if ($id !== 'configuraciones') {
                $mods[$id] = ! empty($in['mod'][$id]);
            }
        }
        $nuevos['dashboard.modulos'] = $mods;

        $state->actualizar($request->user(), function (array &$pl) use ($nuevos) {
            $rules = (array) ($pl['meta']['rules'] ?? []);
            foreach ($nuevos as $ruta => $v) {
                self::poner($rules, $ruta, $v);
            }
            // Los valores numéricos vaciados vuelven al defecto.
            foreach (array_keys(self::NUMEROS) as $ruta) {
                if (! array_key_exists($ruta, $nuevos)) {
                    [$a, $b] = explode('.', $ruta);
                    unset($rules[$a][$b]);
                }
            }
            if (isset($nuevos['vacaciones.maxBloquesAnualesDefecto']) || isset($nuevos['vacaciones.diasPorBloque'])) {
                $rules['vacaciones']['diasVacacionesDefecto'] = ($rules['vacaciones']['maxBloquesAnualesDefecto'] ?? 5) * ($rules['vacaciones']['diasPorBloque'] ?? 2);
            }
            $pl['meta']['rules'] = $rules;
        });
        // Quién recibe vestuario/armamento también lleva el rol (lo usa el bot y la app anterior).
        $this->sincronizarRol($request, 'ROLE_RESPONSABLE_VESTUARIO', $nuevos['vestuario.destinatariosIds']);
        $this->sincronizarRol($request, 'ROLE_RESPONSABLE_ARMAMENTO', $nuevos['armamento.destinatariosIds']);
        DB::table('app_auditoria')->insert(['accion' => 'configuraciones', 'actor_id' => $request->user()->id, 'actor_label' => $request->user()->nombre ?: $request->user()->username,
            'resumen' => 'Configuraciones actualizadas', 'detalle' => 'Telegram '.($nuevos['telegram.enabled'] ? 'activado' : 'desactivado').($nuevos['telegram.redirectAll'] ? ' (modo prueba)' : '').'.', 'canal' => 'app']);

        return redirect()->route('configuraciones')->with('status', 'Configuración guardada.');
    }

    private function sincronizarRol(Request $request, string $rol, array $ids): void
    {
        \App\Support\ComoUsuario::run($request->user(), function () use ($rol, $ids) {
            foreach (Policia::query()->get() as $p) {
                $tiene = in_array($rol, $p->roles(), true);
                $debe = in_array((int) $p->id, $ids, true);
                if ($tiene !== $debe) {
                    $roles = $debe ? [...$p->roles(), $rol] : array_values(array_diff($p->roles(), [$rol]));
                    DB::table('policias')->where('id', $p->id)->update(['roles' => \App\Models\Policia::rolesParaBd($roles), 'actualizado_en' => now()]);
                }
            }
        });
    }

    public function probarTelegram(Request $request, Avisos $avisos)
    {
        $ok = $avisos->grupo("🧪 Prueba de avisos de la app del cuadrante.\nEnviada por Nº ".$request->user()->etiqueta().'.');

        return $ok ? redirect()->route('configuraciones')->with('status', 'Mensaje de prueba enviado al grupo de Telegram.')
            : redirect()->route('configuraciones')->withErrors(['tg' => 'No se envió: revisa que Telegram esté activado (y sin modo prueba sin chat) y que TELEGRAM_BOT_TOKEN y TELEGRAM_CHAT_ID estén configurados en Wasmer.']);
    }
}
