<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Auditoría (solo lectura, admin). */
class AuditoriaController extends Controller
{
    /** Etiquetas como labelAuditAction del original (+ las acciones nuevas). */
    public const ACCIONES = [
        'create' => 'Crear', 'approve' => 'Aprobar', 'reject' => 'Rechazar', 'cancel' => 'Cancelar', 'accept' => 'Aceptar', 'assign' => 'Asignar',
        'edit' => 'Editar', 'update' => 'Actualizar', 'insert' => 'Alta', 'delete' => 'Borrado', 'enroll' => 'Apuntarse', 'decline' => 'No apuntarse', 'apply' => 'Aplicar',
        'ajuste_manual' => 'Ajuste manual', 'ajuste_dia' => 'Ajuste manual · Día', 'ajuste_noche' => 'Ajuste manual · Noche', 'ajuste_doble' => 'Ajuste manual · Día y noche',
        'ajuste_libre' => 'Ajuste manual · Libre', 'ajuste_vacaciones' => 'Ajuste manual · Vacaciones', 'ajuste_ap' => 'Ajuste manual · AP', 'ajuste_baja' => 'Ajuste manual · Baja',
        'ajuste_restaurar' => 'Ajuste manual · Restaurar ciclo', 'eliminar_cuadrante_todo' => 'Eliminar cuadrante · Todo el plantel', 'eliminar_cuadrante_grupo' => 'Eliminar cuadrante · Grupo',
        'eliminar_cuadrante_agente' => 'Eliminar cuadrante · Agente', 'eliminar_cuadrante' => 'Eliminar cuadrante', 'impersonar' => 'Impersonar', 'dejar_impersonar' => 'Dejar de impersonar',
        'accion' => 'Acción', 'configuraciones' => 'Configuraciones', 'eliminar_hoja_servicio' => 'Eliminar hoja de servicio', 'eliminar_punto_mapa' => 'Eliminar apunte del mapa',
        'error_app' => 'Error de la aplicación', 'generar_cuadrante' => 'Generar cuadrante',
    ];

    public static function etiqueta(?string $a): string
    {
        return self::ACCIONES[strtolower((string) $a)] ?? ($a ?: 'Evento');
    }

    public function index(Request $request)
    {
        $q = ['texto' => trim((string) $request->query('texto', '')), 'accion' => (string) $request->query('accion', ''), 'desde' => (string) $request->query('desde', ''), 'hasta' => (string) $request->query('hasta', '')];
        $f = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $lista = DB::table('app_auditoria')
            ->when($q['accion'] !== '', fn ($w) => $w->where('accion', $q['accion']))
            ->when($f($q['desde']), fn ($w) => $w->where('creado_en', '>=', $q['desde']))
            ->when($f($q['hasta']), fn ($w) => $w->where('creado_en', '<', date('Y-m-d', strtotime($q['hasta'].' +1 day'))))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('resumen', 'ilike', '%'.$q['texto'].'%')->orWhere('detalle', 'ilike', '%'.$q['texto'].'%')
                ->orWhere('actor_label', 'ilike', '%'.$q['texto'].'%')->orWhere('objetivo_label', 'ilike', '%'.$q['texto'].'%')))
            ->orderByDesc('creado_en')->orderByDesc('id')->paginate(30)->withQueryString();

        // Filas del trigger: objetivo_id es el id de la fila cambiada (no un agente). El agente en cuyo
        // nombre se actuaba va en detalle.impersonando. Se ponen nombres en vez de números.
        $ids = [];
        foreach ($lista as $r) {
            $r->es_trigger = $r->canal === 'trigger';
            $r->impersonando = null;
            if ($r->es_trigger && preg_match('/"impersonando":\s*(\d+)/', (string) $r->detalle, $m)) {
                $r->impersonando = (int) $m[1];
                $ids[] = $r->impersonando;
            }
            if (! $r->actor_label && $r->actor_id) {
                $ids[] = (int) $r->actor_id;
            }
        }
        $nombres = $ids ? DB::table('policias')->whereIn('id', array_unique($ids))->get(['id', 'numero_interno', 'username', 'nombre'])
            ->mapWithKeys(fn ($p) => [(int) $p->id => trim(($p->numero_interno ?: $p->username).' · '.$p->nombre, ' ·')])->all() : [];

        return view('auditoria.index', ['lista' => $lista, 'q' => $q, 'nombres' => $nombres, 'acciones' => DB::table('app_auditoria')->distinct()->orderBy('accion')->pluck('accion')]);
    }
}
