<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Support\Facades\DB;

/**
 * Base común de AP, compensación, bajas y vacaciones: permisos, lectura
 * y la transacción SQL app_resolver_ausencia de la app original.
 */
abstract class AusenciaService
{
    /** Tabla de Supabase (app_solicitudes_…). */
    public const TABLA = '';

    /** p_kind de app_resolver_ausencia: ap | compensacion | baja | vacaciones. */
    public const KIND = '';

    /** Colección de nextIds en el payload (solicitudesAp…). */
    public const COLECCION = '';

    public function __construct(
        protected Reglas $reglas,
        protected Ausencias $ausencias,
        protected Avisos $avisos,
    ) {}

    public function find(int $id): ?object
    {
        return DB::table(static::TABLA)->where('id', $id)->first();
    }

    public function puedeVer(Policia $user, int $solicitanteId): bool
    {
        if ($user->isAdmin() || $user->isSupervisor() || (int) $user->id === $solicitanteId) {
            return true;
        }

        return (int) Policia::whereKey($solicitanteId)->value('depende_de_id') === (int) $user->id;
    }

    /** Admin, supervisor o responsable directo (que no resuelve solicitudes de un admin). */
    protected function esResponsable(object $s, Policia $user): bool
    {
        if ($user->isAdmin() || $user->isSupervisor()) {
            return true;
        }
        $sol = Policia::find($s->solicitante_id);

        return $sol && ! $sol->isAdmin() && (int) $sol->depende_de_id === (int) $user->id;
    }

    /**
     * Quien pide no se aprueba a sí mismo, aunque sea administrador o supervisor.
     * La solicitud la resuelve la persona de la que depende (o, si no hay, otro mando).
     */
    protected function exigeAprobacionAjena(): bool
    {
        return false;
    }

    public function puedeAprobar(object $s, Policia $user): bool
    {
        if ($s->estado !== 'pendiente_aprobacion') {
            return false;
        }
        if ($this->exigeAprobacionAjena() && (int) $s->solicitante_id === (int) $user->id) {
            return false;
        }

        return $this->esResponsable($s, $user);
    }

    public function puedeCancelar(object $s, Policia $user): bool
    {
        if (! in_array($s->estado, Ausencias::ACTIVOS, true)) {
            return false;
        }
        if ($s->estado === 'aprobada') {
            return $user->isAdmin();
        }

        return (int) $s->solicitante_id === (int) $user->id || $this->esResponsable($s, $user);
    }

    protected function cargarPendiente(int $id, Policia $user, string $verbo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $user)) {
            throw new ErrorNegocio("No tienes permiso para {$verbo} esta solicitud.");
        }

        return $s;
    }

    protected function cargarCancelable(int $id, Policia $user, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeCancelar($s, $user)) {
            throw new ErrorNegocio('No tienes permiso para cancelar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo de la cancelación.');
        }

        return $s;
    }

    /** Inserta la solicitud como el agente (RLS) con el siguiente id libre. */
    protected function insertar(Policia $user, array $fila): int
    {
        return ComoUsuario::run($user, function () use ($user, $fila) {
            $id = $this->ausencias->siguienteId(static::TABLA, static::COLECCION);
            DB::table(static::TABLA)->insert($fila + [
                'id' => $id,
                'solicitante_id' => $user->id,
                'estado' => 'pendiente_aprobacion',
                'creado_en' => now(),
            ]);

            return $id;
        });
    }

    /** Reservado. Las solicitudes propias no se autoaprueban: las resuelve quien depende de esa persona. */
    protected function autoaprobar(Policia $user, int $id): ?object
    {
        if (! $user->isAdmin() && ! $user->isSupervisor()) {
            return null;
        }
        try {
            return $this->aprobar($user, $id);
        } catch (ErrorNegocio $e) {
            $e->solicitudId = $id;
            throw $e;
        }
    }

    abstract public function aprobar(Policia $user, int $id): object;

    /** app_resolver_ausencia: cambia la solicitud y los días del cuadrante en la misma transacción. */
    protected function resolver(Policia $user, int $id, string $accion, ?string $motivo = null, ?\Closure $despues = null): void
    {
        ComoUsuario::run($user, function () use ($id, $accion, $motivo, $despues) {
            DB::select('select public.app_resolver_ausencia(?, ?, ?, ?) as r', [
                static::KIND, $id, $accion, $motivo !== null ? trim($motivo) : null,
            ]);
            if ($despues) {
                $despues();
            }
        });
    }

    protected function lineaMotivo(object $s): ?string
    {
        $m = trim((string) ($s->motivo ?? ''));

        return $m !== '' ? "📝 Motivo: {$m}" : null;
    }

    /**
     * Avisa a quien tiene que aprobar (responsable, o admin/supervisor si no hay).
     * Campana siempre. Los botones de Telegram solo si el webhook ya los atiende ($prefijoBoton).
     */
    protected function avisarPendiente(Policia $sol, int $id, string $campana, string $telegram, string $clave, ?string $prefijoBoton = null): void
    {
        foreach ($this->avisos->aprobadores((int) $sol->id) as $p) {
            $this->avisos->campana((int) $p->id, 'info', $campana, "/{$clave}/{$id}", $clave);
            $teclado = $prefijoBoton ? ['inline_keyboard' => [[
                ['text' => '✅ Aprobar', 'callback_data' => "{$prefijoBoton}y|{$id}|{$p->id}"],
                ['text' => '❌ Rechazar', 'callback_data' => "{$prefijoBoton}n|{$id}|{$p->id}"],
            ]]] : null;
            $this->avisos->telegram($p, $telegram, $clave, $teclado);
        }
    }
}
