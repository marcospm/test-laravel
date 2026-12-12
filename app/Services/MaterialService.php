<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Peticiones de vestuario y armamento (materialSolicitudService.js). */
class MaterialService
{
    public const TIPOS = [
        'vestuario' => ['tabla' => 'app_solicitudes_vestuario', 'rol' => 'ROLE_RESPONSABLE_VESTUARIO', 'nombre' => 'vestuario', 'talla' => true],
        'armamento' => ['tabla' => 'app_solicitudes_armamento', 'rol' => 'ROLE_RESPONSABLE_ARMAMENTO', 'nombre' => 'armamento', 'talla' => false, 'tallaOpcional' => true],
    ];

    public function __construct(private AppState $state, private Ausencias $ausencias, private Avisos $avisos) {}

    private static function cfg(string $tipo): array
    {
        return self::TIPOS[$tipo] ?? throw new ErrorNegocio('Tipo de material no válido.');
    }

    /** Catálogo activo: valor => [etiqueta, requiereDetalle]. Siempre incluye «Otro» con descripción. */
    public function catalogo(string $tipo): array
    {
        self::cfg($tipo);
        $out = [];
        // Mismo catálogo que edita Configuraciones (por defecto: prendas de vestuario; armamento vacío).
        foreach (\App\Http\Controllers\ConfiguracionController::articulos($this->state->rules(), $tipo) as $a) {
            if ($a['activo']) {
                $out[$a['value']] = [$a['label'], $a['requiereDetalle']];
            }
        }

        return $out;
    }

    public function responsables(string $tipo): Collection
    {
        $c = self::cfg($tipo);
        // Como idsResponsableMaterial(): la lista de Configuraciones manda; el rol solo cuenta si la lista está vacía.
        $ids = array_values(array_filter(array_map('intval', (array) ($this->state->rules()[$tipo]['destinatariosIds'] ?? [])), fn ($n) => $n > 0));

        return Policia::query()->get()->filter(fn ($p) => ! $p->eliminado && $p->activo !== false
            && ($ids ? in_array((int) $p->id, $ids, true) : in_array($c['rol'], $p->roles(), true)))->values();
    }

    public function esResponsable(string $tipo, Policia $u): bool
    {
        return $this->responsables($tipo)->contains('id', $u->id);
    }

    public function puedeVerHistorial(string $tipo, Policia $u): bool
    {
        return $this->esResponsable($tipo, $u) || $u->isAdmin() || $u->isSupervisor();
    }

    public function puedeVer(string $tipo, object $s, Policia $u): bool
    {
        return (int) $s->solicitante_id === (int) $u->id || $this->esResponsable($tipo, $u) || ($s->estado !== 'pendiente_aprobacion' && $this->puedeVerHistorial($tipo, $u));
    }

    public static function lineas(object $s): array
    {
        $l = is_string($s->lineas) ? json_decode($s->lineas, true) : (array) $s->lineas;

        return is_array($l) ? $l : [];
    }

    public function crear(string $tipo, Policia $u, string $fecha, array $filas, ?string $obs, bool $firmado): int
    {
        $c = self::cfg($tipo);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha < Fechas::hoy()) {
            throw new ErrorNegocio("No puedes solicitar {$c['nombre']} con fecha pasada.");
        }
        $cat = $this->catalogo($tipo);
        $lineas = [];
        foreach ($filas as $r) {
            $art = trim((string) ($r['articulo'] ?? ''));
            $cant = (int) ($r['cantidad'] ?? 0);
            if ($art === '' || ! isset($cat[$art]) || $cant <= 0) {
                continue;
            }
            [$label, $det] = $cat[$art];
            $talla = mb_substr(trim((string) ($r['talla'] ?? '')), 0, 40);
            $detalle = mb_substr(trim((string) ($r['detalle'] ?? '')), 0, 200);
            if ($c['talla'] && $talla === '') {
                throw new ErrorNegocio("Indica la talla / referencia de: {$label}.");
            }
            if ($det && $detalle === '') {
                throw new ErrorNegocio("Describe el artículo «{$label}».");
            }
            if ($cant > 99) {
                throw new ErrorNegocio("Cantidad no válida en «{$label}».");
            }
            $lineas[$art.'|'.$detalle] = ['articulo' => $art, 'label' => $label, 'cantidad' => $cant, 'talla' => $talla, 'detalle' => $det ? $detalle : null, 'requiereDetalle' => $det];
        }
        if (! $lineas) {
            throw new ErrorNegocio($c['talla'] ? 'Indica al menos un artículo con cantidad y talla / referencia.' : 'Indica al menos un artículo con cantidad.');
        }
        if (! $firmado) {
            throw new ErrorNegocio('Debes firmar la petición marcando la casilla de firma.');
        }
        $id = ComoUsuario::run($u, function () use ($c, $u, $fecha, $lineas, $obs, $tipo) {
            $id = $this->ausencias->siguienteId($c['tabla'], $tipo === 'vestuario' ? 'solicitudesVestuario' : 'solicitudesArmamento');
            DB::table($c['tabla'])->insert(['id' => $id, 'solicitante_id' => $u->id, 'fecha' => $fecha, 'lineas' => json_encode(array_values($lineas), JSON_UNESCAPED_UNICODE),
                'observaciones' => mb_substr(trim((string) $obs), 0, 1000), 'firmado_agente' => true, 'firmado_en' => now(), 'estado' => 'pendiente_aprobacion', 'creado_en' => now()]);

            return $id;
        });
        $num = $u->etiqueta();
        foreach ($this->responsables($tipo)->reject(fn ($p) => (int) $p->id === (int) $u->id) as $r) {
            $this->avisos->campana((int) $r->id, 'info', "Nueva petición de {$c['nombre']} de Nº {$num} (".Fechas::corta($fecha).').', "/{$tipo}/{$id}", $tipo);
            $this->avisos->telegram($r, "📦 Nueva petición de {$c['nombre']}\nAgente: Nº {$num}\n📅 ".Fechas::conDia($fecha)."\n".collect($lineas)->map(fn ($l) => "• {$l['cantidad']} × {$l['label']}".($l['talla'] ? " ({$l['talla']})" : '').($l['detalle'] ? " – {$l['detalle']}" : ''))->implode("\n")."\n➡️ Cuadrante → ".ucfirst($c['nombre']), $tipo);
        }

        return $id;
    }

    private function cargar(string $tipo, int $id): object
    {
        return DB::table(self::cfg($tipo)['tabla'])->where('id', $id)->first() ?? throw new ErrorNegocio('Solicitud no encontrada.');
    }

    public function resolver(string $tipo, Policia $u, int $id, bool $aprobar, ?string $motivo): void
    {
        $c = self::cfg($tipo);
        $s = $this->cargar($tipo, $id);
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->esResponsable($tipo, $u)) {
            throw new ErrorNegocio("Solo el responsable de {$c['nombre']} puede ".($aprobar ? 'aprobar.' : 'rechazar.'));
        }
        // Una petición propia la resuelve otro responsable, si lo hay.
        if ((int) $s->solicitante_id === (int) $u->id && $this->responsables($tipo)->contains(fn ($p) => (int) $p->id !== (int) $u->id)) {
            throw new ErrorNegocio("Es tu propia petición: la tiene que resolver otro responsable de {$c['nombre']}.");
        }
        if (! $aprobar && trim((string) $motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $cambios = $aprobar ? ['estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id]
            : ['estado' => 'rechazada', 'rechazada_en' => now(), 'rechazada_por_id' => $u->id, 'motivo_rechazo' => trim($motivo)];
        ComoUsuario::autorizado($u, fn () => DB::table($c['tabla'])->where('id', $id)->where('estado', 'pendiente_aprobacion')->update($cambios))
            || throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        $txt = $aprobar ? 'aprobada' : 'rechazada';
        $this->avisos->campana((int) $s->solicitante_id, $aprobar ? 'success' : 'warning', "Tu petición de {$c['nombre']} del ".Fechas::corta($s->fecha)." ha sido {$txt}.".($aprobar ? '' : ' Motivo: '.trim((string) $motivo)), "/{$tipo}/{$id}", $tipo);
        $this->avisos->telegram(Policia::find($s->solicitante_id), ($aprobar ? '✅' : '❌')." Tu petición de {$c['nombre']} ha sido {$txt}\n📅 ".Fechas::conDia($s->fecha).($aprobar ? '' : "\nMotivo: ".trim($motivo))."\n➡️ Cuadrante → ".ucfirst($c['nombre']), $tipo);
    }

    public function cancelar(string $tipo, Policia $u, int $id): void
    {
        $c = self::cfg($tipo);
        $s = $this->cargar($tipo, $id);
        $pendiente = $s->estado === 'pendiente_aprobacion';
        $suya = (int) $s->solicitante_id === (int) $u->id;
        if ($s->estado === 'aprobada') {
            if (! $u->isAdmin()) {
                throw new ErrorNegocio('Solo un administrador puede deshacer una petición ya aprobada.');
            }
        } elseif (! $pendiente || (! $suya && ! $u->isAdmin())) {
            throw new ErrorNegocio('Solo se puede eliminar una petición que todavía está solicitada.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table($c['tabla'])->where('id', $id)->where('estado', $s->estado)->update(['estado' => 'cancelada']));
        if ((int) $s->solicitante_id !== (int) $u->id) {
            $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu petición de '.$c['nombre'].' del '.Fechas::corta($s->fecha).' ha sido '.($s->estado === 'aprobada' ? 'deshecha' : 'eliminada').'.', "/{$tipo}/{$id}", $tipo);
        }
        foreach ($this->responsables($tipo)->reject(fn ($p) => (int) $p->id === (int) $u->id) as $r) {
            $this->avisos->campana((int) $r->id, 'warning', 'Nº '.$u->etiqueta().' ha '.($s->estado === 'aprobada' ? 'deshecho' : 'eliminado')." la petición de {$c['nombre']} del ".Fechas::corta($s->fecha).'.', "/{$tipo}/{$id}", $tipo);
        }
    }
}
