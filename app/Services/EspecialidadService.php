<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Especialidades (VioGén, PREFACTURA…) y qué agentes las tienen. Solo el administrador las gestiona. */
class EspecialidadService
{
    public function __construct(private Ausencias $ausencias) {}

    public static function codigo(?string $c): string
    {
        return preg_replace('/\s+/', '_', mb_strtolower(trim((string) $c)));
    }

    public function todas(bool $soloActivas = false): Collection
    {
        return DB::table('app_especialidades')->when($soloActivas, fn ($q) => $q->where('activo', true))->orderBy('nombre')->get();
    }

    public function find(int $id): ?object
    {
        return DB::table('app_especialidades')->where('id', $id)->first();
    }

    public function dePolicia(int $pid, bool $soloActivas = true): Collection
    {
        return DB::table('app_especialidades as e')->join('app_especialidades_asignacion as a', 'a.especialidad_id', '=', 'e.id')
            ->where('a.policia_id', $pid)->when($soloActivas, fn ($q) => $q->where('e.activo', true))->orderBy('e.nombre')->get(['e.*']);
    }

    public function tiene(int $pid, int $espId): bool
    {
        return DB::table('app_especialidades_asignacion')->where('policia_id', $pid)->where('especialidad_id', $espId)->exists();
    }

    private function assertAdmin(Policia $u): void
    {
        if (! $u->isAdmin()) {
            throw new ErrorNegocio('Solo el administrador puede gestionar especialidades.');
        }
    }

    public function guardar(Policia $u, ?int $id, string $codigo, string $nombre, ?string $descripcion, bool $activo): int
    {
        $this->assertAdmin($u);
        $codigo = self::codigo($codigo);
        $nombre = trim($nombre);
        if ($codigo === '') {
            throw new ErrorNegocio('Indica un código (ej. viogen).');
        }
        if ($nombre === '') {
            throw new ErrorNegocio('Indica el nombre de la especialidad.');
        }

        return ComoUsuario::run($u, function () use ($id, $codigo, $nombre, $descripcion, $activo, $u) {
            if (DB::table('app_especialidades')->whereRaw('lower(codigo) = ?', [$codigo])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw new ErrorNegocio("Ya existe una especialidad con el código «{$codigo}».");
            }
            $datos = ['codigo' => $codigo, 'nombre' => $nombre, 'descripcion' => trim((string) $descripcion), 'activo' => $activo, 'actualizado_en' => now()];
            if ($id) {
                DB::table('app_especialidades')->where('id', $id)->update($datos) || throw new ErrorNegocio('Especialidad no encontrada.');

                return $id;
            }
            $id = $this->ausencias->siguienteId('app_especialidades', 'especialidades');
            DB::table('app_especialidades')->insert($datos + ['id' => $id, 'creado_en' => now(), 'creado_por_id' => $u->id]);

            return $id;
        });
    }

    public function eliminar(Policia $u, int $id): void
    {
        $this->assertAdmin($u);
        if (DB::table('app_solicitudes_turno_especifico')->where('especialidad_id', $id)->exists()) {
            throw new ErrorNegocio('No se puede eliminar: hay horas reportadas de esta especialidad. Desactívala.');
        }
        ComoUsuario::run($u, function () use ($id) {
            DB::table('app_especialidades_asignacion')->where('especialidad_id', $id)->delete();
            DB::table('app_especialidades')->where('id', $id)->delete() || throw new ErrorNegocio('Especialidad no encontrada.');
        });
    }

    public function asignar(Policia $u, int $espId, int $pid): void
    {
        $this->assertAdmin($u);
        $e = $this->find($espId);
        if (! $e || ! $e->activo) {
            throw new ErrorNegocio('Especialidad no disponible.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado || $p->activo === false) {
            throw new ErrorNegocio('Agente no encontrado o inactivo.');
        }
        if ($this->tiene($pid, $espId)) {
            throw new ErrorNegocio('Este agente ya tiene esa especialidad.');
        }
        ComoUsuario::run($u, fn () => DB::table('app_especialidades_asignacion')->insert([
            'id' => $this->ausencias->siguienteId('app_especialidades_asignacion', 'especialidadesAsignacion'),
            'especialidad_id' => $espId, 'policia_id' => $pid, 'asignado_en' => now(), 'asignado_por_id' => $u->id,
        ]));
    }

    public function quitar(Policia $u, int $espId, int $pid): void
    {
        $this->assertAdmin($u);
        ComoUsuario::run($u, fn () => DB::table('app_especialidades_asignacion')->where('especialidad_id', $espId)->where('policia_id', $pid)->delete())
            || throw new ErrorNegocio('Ese agente no tenía la especialidad asignada.');
    }
}
