<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Auditoría (solo lectura, admin). */
class AuditoriaController extends Controller
{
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

        return view('auditoria.index', ['lista' => $lista, 'q' => $q, 'acciones' => DB::table('app_auditoria')->distinct()->orderBy('accion')->pluck('accion')]);
    }
}
