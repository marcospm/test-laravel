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

    public const VESTUARIO_DEFECTO = [
        ['value' => 'calcons_estiu', 'label' => "Calçons d'estiu"], ['value' => 'calcons_hivern', 'label' => "Calçons d'hivern"], ['value' => 'anorak', 'label' => 'Anorak'],
        ['value' => 'xabusquero', 'label' => 'Xabusquero'], ['value' => 'polo_mc', 'label' => 'Polo M/C'], ['value' => 'polo_entretemps', 'label' => 'Polo entretemps'],
        ['value' => 'polo_hivern', 'label' => "Polo d'hivern"], ['value' => 'botes', 'label' => 'Botes'], ['value' => 'gorra', 'label' => 'Gorra'],
        ['value' => 'altre', 'label' => 'Altre uniformitat', 'requiereDetalle' => true],
    ];

    /** Clave estable del artículo, sin iconv: en producción TRANSLIT no está disponible y rompía el guardado. */
    private static function slugArticulo(string $label): string
    {
        $s = mb_strtolower($label);
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c', '·' => ' ',
        ]);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', $s), '_');

        return substr($base !== '' ? $base : 'item', 0, 48);
    }

    public static function articulos(array $r, string $tipo): array
    {
        $a = $r[$tipo]['articulos'] ?? null;
        if (! is_array($a)) {
            $a = $tipo === 'vestuario' ? self::VESTUARIO_DEFECTO : [];
        }
        $o = [];
        foreach (array_values($a) as $i => $x) {
            if (is_array($x) && ! empty($x['value'])) {
                $o[] = ['value' => (string) $x['value'], 'label' => (string) ($x['label'] ?? $x['value']), 'requiereDetalle' => ($x['requiereDetalle'] ?? false) === true,
                    'activo' => ($x['activo'] ?? true) !== false, 'orden' => (int) ($x['orden'] ?? $i + 1)];
            }
        }
        usort($o, fn ($a, $b) => $a['orden'] <=> $b['orden']);

        return $o;
    }

    public function index(AppState $state, Reglas $reglas)
    {
        $r = $state->rules();
        $todos = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
        $agentes = $todos->reject(fn ($p) => strtolower((string) $p->username) === 'admin')->values();
        $grupos = [];
        foreach (AppState::MODULOS as $id => [$label, $grupo, $solo]) {
            if ($id !== 'configuraciones') {
                $grupos[$grupo][$id] = [$label, $solo];
            }
        }

        return view('configuraciones.index', [
            'r' => $r, 'leer' => fn ($ruta, $def = null) => self::leer($r, $ruta, $def), 'agentes' => $agentes, 'todos' => $todos, 'tg' => $reglas->telegram(),
            'dias' => array_values(array_filter((array) ($r['diasEspeciales'] ?? []), 'is_array')),
            'modGrupos' => $grupos, 'visible' => fn ($id) => $state->moduloVisible($id),
            'tokenConfigurado' => (bool) config('services.telegram.bot_token'), 'grupoChat' => (string) config('services.telegram.chat_id'),
            'apDistinto' => $agentes->filter(fn ($p) => $p->dias_ap_defecto !== null),
            'vacDistinto' => $agentes->filter(fn ($p) => $p->dias_por_bloque !== null || $p->bloques_anuales_defecto !== null),
            'reglas' => $reglas, 'articulos' => ['vestuario' => self::articulos($r, 'vestuario'), 'armamento' => self::articulos($r, 'armamento')],
            'conTelegram' => $agentes->filter(fn ($p) => Reglas::chatId($p->telegram_chat_id)),
            'responsables' => collect(['vestuario' => 'ROLE_RESPONSABLE_VESTUARIO', 'armamento' => 'ROLE_RESPONSABLE_ARMAMENTO'])->map(function ($rol, $tipo) use ($r, $todos) {
                // Como idsResponsableMaterial: la lista de Configuraciones o, si está vacía, quien tenga el rol.
                $ids = array_map('intval', (array) ($r[$tipo]['destinatariosIds'] ?? []));

                return $ids ?: $todos->filter(fn ($p) => in_array($rol, $p->roles(), true))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
            })->all(),
        ]);
    }

    public function guardar(Request $request, AppState $state)
    {
        $this->aplicar($request->user(), $request->all(), $state);

        return redirect()->route('configuraciones')->with('status', 'Configuración guardada.');
    }

    /** Valida y guarda el formulario completo (separado de la petición para poder probarlo). */
    public function aplicar(Policia $u, array $in, AppState $state): void
    {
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
        // Artículos de vestuario y armamento
        foreach (['vestuario', 'armamento'] as $tipo) {
            $arts = [];
            $vistos = [];
            foreach (array_values((array) ($in['art'][$tipo] ?? [])) as $i => $a) {
                $label = mb_substr(trim((string) ($a['label'] ?? '')), 0, 80);
                $value = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($a['value'] ?? '')));
                if ($label === '' && $value === '') {
                    continue;
                }
                if ($label === '') {
                    throw new ErrorNegocio('Hay un artículo de '.$tipo.' sin nombre. Escribe el nombre o elimínalo.');
                }
                if ($value === '') {
                    $base = self::slugArticulo($label);
                    $value = $base;
                    for ($n = 2; in_array($value, $vistos, true); $n++) {
                        $value = "{$base}_{$n}";
                    }
                }
                if (in_array($value, $vistos, true)) {
                    continue;
                }
                $vistos[] = $value;
                $arts[] = ['value' => $value, 'label' => $label, 'requiereDetalle' => ! empty($a['requiereDetalle']), 'activo' => ! empty($a['activo']), 'orden' => count($arts) + 1];
            }
            $nuevos["{$tipo}.articulos"] = $arts;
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
        $rp = (int) ($in['tg_redirect_policia'] ?? 0);
        $nuevos['telegram.redirectPoliciaId'] = $redir !== '' && $rp && in_array($rp, $validos, true) ? $rp : null;
        $nuevos['telegram.notifyGrupoProlongacion'] = ! empty($in['tg_grupo_prolongacion']);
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
        // Festivos y eventos
        $dias = [];
        foreach ((array) ($in['dias'] ?? []) as $d) {
            $f = (string) ($d['fecha'] ?? '');
            if ($f === '' && trim((string) ($d['etiqueta'] ?? '')) === '') {
                continue;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
                throw new ErrorNegocio('Festivos y eventos: hay un día sin fecha válida. Pon la fecha o quítalo.');
            }
            $tipo = ($d['tipo'] ?? '') === 'evento' ? 'evento' : 'festivo';
            $dias["{$f}|{$tipo}"] = ['fecha' => $f, 'tipo' => $tipo, 'etiqueta' => mb_substr(trim((string) ($d['etiqueta'] ?? '')), 0, 80)];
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

        $state->actualizar($u, function (array &$pl) use ($nuevos) {
            $rules = (array) ($pl['meta']['rules'] ?? []);
            foreach ($nuevos as $ruta => $v) {
                self::poner($rules, $ruta, $v);
            }
            foreach (array_keys(self::NUMEROS) as $ruta) {
                if (! array_key_exists($ruta, $nuevos)) {
                    [$a, $b] = explode('.', $ruta);
                    unset($rules[$a][$b]);
                }
            }
            $rules['vacaciones']['diasVacacionesDefecto'] = ($rules['vacaciones']['maxBloquesAnualesDefecto'] ?? 5) * ($rules['vacaciones']['diasPorBloque'] ?? 2);
            $pl['meta']['rules'] = $rules;
        });
        // Quién recibe vestuario/armamento también lleva el rol (lo usa el bot y la app anterior).
        $this->sincronizarRol($u, 'ROLE_RESPONSABLE_VESTUARIO', $nuevos['vestuario.destinatariosIds']);
        $this->sincronizarRol($u, 'ROLE_RESPONSABLE_ARMAMENTO', $nuevos['armamento.destinatariosIds']);
        DB::table('app_auditoria')->insert(['accion' => 'configuraciones', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Configuraciones actualizadas', 'detalle' => 'Telegram '.($nuevos['telegram.enabled'] ? 'activado' : 'desactivado').($nuevos['telegram.redirectAll'] ? ' (modo prueba)' : '').'.', 'canal' => 'app']);
    }

    private function sincronizarRol(Policia $u, string $rol, array $ids): void
    {
        \App\Support\ComoUsuario::run($u, function () use ($rol, $ids) {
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
        if ($request->filled('chat')) {
            $chat = Reglas::chatId($request->input('chat'));
            if (! $chat) {
                throw new ErrorNegocio('Ese chat ID no es válido.');
            }
            $ok = app(Reglas::class)->telegram()['enabled'] && $avisos->enviar($chat, "🧪 Prueba del chat de pruebas de la app del cuadrante.\nEnviada por Nº ".$request->user()->etiqueta().'.');

            return $ok ? redirect()->route('configuraciones')->with('status', "Mensaje de prueba enviado al chat {$chat}.")
                : redirect()->route('configuraciones')->withErrors(['tg' => 'No se envió: Telegram está desactivado, falta el token o el chat no ha escrito antes al bot.']);
        }
        $ok = $avisos->grupo("🧪 Prueba de avisos de la app del cuadrante.\nEnviada por Nº ".$request->user()->etiqueta().'.');

        return $ok ? redirect()->route('configuraciones')->with('status', 'Mensaje de prueba enviado al grupo de Telegram.')
            : redirect()->route('configuraciones')->withErrors(['tg' => 'No se envió: revisa que Telegram esté activado (y sin modo prueba sin chat) y que TELEGRAM_BOT_TOKEN y TELEGRAM_CHAT_ID estén configurados en Wasmer.']);
    }
}
