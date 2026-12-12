<?php

namespace App\Http\Controllers;

use App\Services\ReporteService;
use Illuminate\Http\Request;

class ReporteController extends Controller
{
    public function __construct(private ReporteService $svc) {}

    public function index()
    {
        return view('reportes.index', ['tipos' => ReporteService::TIPOS]);
    }

    private static function fecha(?string $v): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? $v : null;
    }

    public function ver(Request $request, string $tipo)
    {
        abort_unless(isset(ReporteService::TIPOS[$tipo]), 404);
        $desde = self::fecha($request->query('desde'));
        $hasta = self::fecha($request->query('hasta'));
        $prioridad = in_array($request->query('prioridad'), ['si', 'no'], true) ? $request->query('prioridad') : '';
        $partidas = $this->svc->partidas($tipo, $desde, $hasta, ['prioridad' => $prioridad]);
        $resumen = null;
        $sel = null;
        if ($request->has('generar')) {
            $sel = array_map('strval', (array) $request->query('sel', []));
            $elegidas = array_values(array_filter($partidas, fn ($p) => in_array($p['id'], $sel, true)));
            if (! $elegidas) {
                return redirect()->route('reportes.ver', [$tipo] + $request->only('desde', 'hasta', 'prioridad'))->withErrors(['sel' => 'Selecciona al menos una línea para generar el reporte.']);
            }
            $resumen = $this->svc->resumen($elegidas);
        }

        return view('reportes.ver', ['tipo' => $tipo, 'titulo' => ReporteService::TIPOS[$tipo][0], 'partidas' => $partidas, 'resumen' => $resumen,
            'sel' => $sel, 'desde' => $desde, 'hasta' => $hasta, 'prioridad' => $prioridad, 'nums' => \App\Models\Policia::pluck('numero_interno', 'id')]);
    }

    public function balance(Request $request)
    {
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? $request->query('mes') : null;
        $cat = in_array($request->query('cat'), ['Policía', 'Oficial'], true) ? $request->query('cat') : 'all';
        $q = trim((string) $request->query('q'));
        // Año natural (la prioridad se cuenta por año). Por defecto, el actual; se puede elegir el siguiente o el anterior.
        $actual = (int) substr(\App\Support\Fechas::hoy(), 0, 4);
        $anios = [$actual - 1, $actual, $actual + 1];
        $anio = in_array((int) $request->query('anio'), $anios, true) ? (int) $request->query('anio') : $actual;
        if ($mes) {
            $anio = (int) substr($mes, 0, 4);
        }

        return view('reportes.balance', $this->svc->balance($mes, $q, $cat, $anio) + ['mes' => $mes, 'cat' => $cat, 'q' => $q, 'anio' => $anio, 'anios' => array_values(array_unique([...$anios, $anio]))]);
    }
}
