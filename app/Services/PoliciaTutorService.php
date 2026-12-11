<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Jornada;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Periodos de policía tutor (policiaTutorService.js): en el cuadrante se ve «PT» y esos turnos dejan de
 * contar como servicio; el día del cuadrante no se borra (al quitar el periodo vuelve a verse).
 */
class PoliciaTutorService
{
    public function __construct(private Ausencias $ausencias, private TurnoExtraService $te) {}

    /** Turnos de día/noche que tapa el periodo. */
    public function solapados(int $pid, string $ini, string $fin): array
    {
        $out = [];
        for ($d = new DateTimeImmutable($ini); $d->format('Y-m-d') <= $fin; $d = $d->modify('+1 day')) {
            $f = $d->format('Y-m-d');
            foreach (array_unique(array_map(fn ($t) => CuadranteMensual::normalizar($t), Jornada::turnosTrabajo($pid, $f))) as $t) {
                if ($t === 'dia' || $t === 'noche') {
                    $out[] = ['fecha' => $f, 'turno' => $t];
                }
            }
        }

        return $out;
    }

    public function crear(Policia $u, int $pid, string $ini, ?string $fin, string $hIni, string $hFin, bool $publicar): array
    {
        if (! $u->isAdmin()) {
            throw new ErrorNegocio('Solo el administrador puede gestionar periodos de policía tutor.');
        }
        $fin = $fin ?: $ini;
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica la fecha de inicio y la de fin.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha fin no puede ser anterior al inicio.');
        }
        if ((new DateTimeImmutable($fin))->diff(new DateTimeImmutable($ini))->days > 365) {
            throw new ErrorNegocio('El periodo no puede superar un año.');
        }
        if (! preg_match('/^\d{2}:\d{2}$/', $hIni) || ! preg_match('/^\d{2}:\d{2}$/', $hFin)) {
            throw new ErrorNegocio('Indica la hora de inicio y la de fin.');
        }
        if ($hFin <= $hIni) {
            throw new ErrorNegocio('La hora de fin tiene que ser posterior a la de inicio.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Policía no encontrado.');
        }
        ComoUsuario::run($u, function () use ($p, $ini, $fin, $hIni, $hFin) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["tutor|{$p->id}"]);
            $choca = DB::table('app_policia_tutor')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->first();
            if ($choca) {
                throw new ErrorNegocio('Ya hay un periodo de policía tutor del '.\App\Support\Fechas::corta($choca->fecha_inicio).' al '.\App\Support\Fechas::corta($choca->fecha_fin).'.');
            }
            if (! in_array('ROLE_POLICIA_TUTOR', $p->roles(), true)) {
                DB::table('policias')->where('id', $p->id)->update(['roles' => \App\Models\Policia::rolesParaBd([...$p->roles(), 'ROLE_POLICIA_TUTOR']), 'actualizado_en' => now()]);
            }
            DB::table('app_policia_tutor')->insert(['id' => $this->ausencias->siguienteId('app_policia_tutor', 'policiaTutor'), 'policia_id' => $p->id,
                'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hIni, 'hora_fin' => $hFin, 'creado_en' => now(), 'actualizado_en' => now()]);
        });
        $solapes = $this->solapados($pid, $ini, $fin);
        $extras = 0;
        if ($publicar) {
            foreach ($solapes as $s) {
                $extras += $this->te->publicarCoberturaTutor($u, $p, $s['fecha'], $s['turno']) ? 1 : 0;
            }
        }

        return ['solapes' => count($solapes), 'extras' => $extras];
    }

    public function quitar(Policia $u, int $periodoId): void
    {
        if (! $u->isAdmin()) {
            throw new ErrorNegocio('Solo el administrador puede gestionar periodos de policía tutor.');
        }
        ComoUsuario::run($u, fn () => DB::table('app_policia_tutor')->where('id', $periodoId)->delete()) || throw new ErrorNegocio('Periodo no encontrado.');
    }
}
