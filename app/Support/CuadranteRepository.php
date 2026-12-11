<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lecturas de Supabase para la vista mensual del cuadrante.
 */
class CuadranteRepository
{
    public function vistaMensual(int $year, int $month, string $hoy): array
    {
        $nDays = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $mesInicio = sprintf('%04d-%02d-01', $year, $month);
        $mesFin = sprintf('%04d-%02d-%02d', $year, $month, $nDays);

        $dias = DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->whereBetween('d.fecha', [$mesInicio, $mesFin])
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->select([
                'p.id as policia_id',
                'p.numero_interno',
                'c.id as cuadrante_id',
                'c.fecha_inicio',
                'c.fecha_fin',
                DB::raw('COALESCE(c.grupo_id, p.grupo) as grupo_id'),
                'd.fecha',
                'd.tipo',
                'd.turno',
            ])
            ->orderBy('d.fecha')
            ->orderBy('d.id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $ausencias = [];
        foreach (['app_solicitudes_baja' => 'baja', 'app_solicitudes_vacaciones' => 'vacaciones'] as $tabla => $tipo) {
            $rows = DB::table($tabla)
                ->where('estado', 'aprobada')
                ->where('fecha_inicio', '<=', $mesFin)
                ->where('fecha_fin', '>=', $mesInicio)
                ->get(['solicitante_id as policia_id', 'fecha_inicio', 'fecha_fin']);
            foreach ($rows as $r) {
                $ausencias[] = (array) $r + ['tipo' => $tipo];
            }
        }

        // Cap de Policía: subinspectores activos sin grupo (no tienen turno).
        $caps = DB::table('policias')
            ->where('categoria', 'Subinspector')
            ->whereNull('grupo')
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->get(['id as policia_id', 'numero_interno', 'nombre', 'username'])
            // Fuera la cuenta técnica "admin" (esCuentaAdminSistema en la app original).
            ->reject(fn ($r) => strtolower(trim((string) $r->username)) === 'admin' || strtolower(trim((string) $r->nombre)) === 'admin')
            ->map(fn ($r) => (array) $r)
            ->values()
            ->all();

        $ultima = DB::table('app_cuadrante_dias')
            ->whereBetween('fecha', [$mesInicio, $mesFin])
            ->max('actualizado_en');

        $vista = CuadranteMensual::build($year, $month, $hoy, $dias, $ausencias, $caps, $this->ordenMiembros());
        $vista['ultimaActualizacion'] = $ultima;

        return $vista;
    }

    /** Orden de los miembros dentro de cada grupo, guardado en cuadrante_app_state.payload.meta. */
    private function ordenMiembros(): array
    {
        try {
            $payload = DB::table('cuadrante_app_state')->where('id', 1)->value('payload');
            $data = is_string($payload) ? json_decode($payload, true) : (array) $payload;
            $grupos = $data['meta']['gruposCuadrante'] ?? $data['gruposCuadrante'] ?? [];
        } catch (Throwable) {
            return [];
        }

        $orden = [];
        foreach ((array) $grupos as $g) {
            foreach (array_values((array) ($g['miembros'] ?? [])) as $i => $mid) {
                $orden[(int) ($g['id'] ?? 0).':'.(int) $mid] = $i;
            }
        }

        return $orden;
    }
}
