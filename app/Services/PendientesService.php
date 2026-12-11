<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** Lo que espera una respuesta del usuario (pendientesService.js). */
class PendientesService
{
    public function items(Policia $u): array
    {
        $nums = Policia::pluck('numero_interno', 'id');
        $out = [];
        $cambios = app(CambioTurnoService::class);
        foreach (DB::table(CambioTurnoService::TABLA)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])->orderBy('id')->get() as $s) {
            if ($s->estado === 'pendiente_destinatario' && $cambios->puedeAceptar($s, $u)) {
                $out[] = ['tipo' => 'cambios', 'titulo' => 'Cambio de turno por responder', 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' · '.Fechas::corta($s->fecha_solicitante), 'url' => route('cambios.show', $s->id)];
            } elseif ($s->estado === 'pendiente_aprobaciones' && $cambios->puedeAprobar($s, $u)) {
                $out[] = ['tipo' => 'cambios', 'titulo' => 'Cambio de turno por aprobar', 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' ↔ Nº '.($nums[$s->destinatario_id] ?? '?'), 'url' => route('cambios.show', $s->id)];
            }
        }
        $aus = ['ap' => [ApService::class, 'AP por aprobar', 'fecha'], 'compensacion' => [CompensacionService::class, 'Compensación por aprobar', 'fecha'],
            'bajas' => [BajaService::class, 'Baja por aprobar', 'fecha_inicio'], 'vacaciones' => [VacacionesService::class, 'Vacaciones por aprobar', 'fecha_inicio']];
        foreach ($aus as $ruta => [$cls, $titulo, $col]) {
            $svc = app($cls);
            foreach (DB::table($cls::TABLA)->where('estado', 'pendiente_aprobacion')->where('solicitante_id', '!=', $u->id)->orderBy($col)->get() as $s) {
                if ($svc->puedeAprobar($s, $u)) {
                    $out[] = ['tipo' => $ruta, 'titulo' => $titulo, 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' · '.Fechas::corta($s->{$col}), 'url' => route("{$ruta}.show", $s->id)];
                }
            }
        }
        foreach (['prolongacion' => [ProlongacionService::class, 'Prolongación por aprobar'], 'turnos-especificos' => [TurnoEspecificoService::class, 'Turno específico por aprobar']] as $ruta => [$cls, $titulo]) {
            $svc = app($cls);
            foreach (DB::table($cls::TABLA)->where('estado', 'pendiente_aprobacion')->where('solicitante_id', '!=', $u->id)->orderBy('fecha')->get() as $s) {
                if ($svc->puedeAprobar($s, $u)) {
                    $out[] = ['tipo' => $ruta, 'titulo' => $titulo, 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' · '.Fechas::corta($s->fecha), 'url' => route("{$ruta}.show", $s->id)];
                }
            }
        }
        $mat = app(MaterialService::class);
        foreach (['vestuario' => 'Vestuario por revisar', 'armamento' => 'Armamento por revisar'] as $tipo => $titulo) {
            if (! $mat->esResponsable($tipo, $u)) {
                continue;
            }
            foreach (DB::table(MaterialService::TIPOS[$tipo]['tabla'])->where('estado', 'pendiente_aprobacion')->where('solicitante_id', '!=', $u->id)->orderBy('fecha')->get() as $s) {
                $out[] = ['tipo' => $tipo, 'titulo' => $titulo, 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' · '.Fechas::corta($s->fecha), 'url' => route('material.show', [$tipo, $s->id])];
            }
        }
        $sug = app(SugerenciaService::class);
        foreach (DB::table(SugerenciaService::TABLA)->orderByDesc('id')->limit(200)->get() as $s) {
            if (! $sug->esDestinatario($s, $u) || SugerenciaService::leidaPor($s, (int) $u->id)) {
                continue;
            }
            $preview = preg_replace('/\s+/u', ' ', trim((string) $s->mensaje)) ?: '';
            if (mb_strlen($preview) > 120) {
                $preview = mb_substr($preview, 0, 120).'…';
            }
            $out[] = ['tipo' => 'sugerencias', 'titulo' => 'Sugerencia por leer', 'detalle' => $preview, 'url' => route('sugerencias.show', $s->id)];
        }
        $hojas = app(HojaHorasExtraService::class);
        if ($hojas->puedeGestionar($u) && ($n = DB::table(HojaHorasExtraService::TABLA)->where('estado', 'enviada')->count())) {
            $out[] = ['tipo' => 'hojasHorasExtra', 'titulo' => "{$n} hoja(s) de horas extra por procesar", 'detalle' => '', 'url' => route('hojas.pendientes')];
        }

        return $out;
    }
}
