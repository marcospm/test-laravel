<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\EspecialidadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Administración de especialidades (solo admin; la ruta lleva middleware rol:admin). */
class EspecialidadController extends Controller
{
    public function __construct(private EspecialidadService $svc) {}

    public function index()
    {
        $asig = DB::table('app_especialidades_asignacion')->get()->groupBy('especialidad_id');
        $agentes = Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return view('especialidades.index', ['lista' => $this->svc->todas(), 'asig' => $asig, 'agentes' => $agentes, 'nums' => $agentes->pluck('numero_interno', 'id')]);
    }

    public function guardar(Request $request, ?int $id = null)
    {
        $d = $request->validate(['codigo' => ['required', 'string', 'max:40'], 'nombre' => ['required', 'string', 'max:120'], 'descripcion' => ['nullable', 'string', 'max:500']]);
        $this->svc->guardar($request->user(), $id, $d['codigo'], $d['nombre'], $d['descripcion'] ?? null, $id ? $request->boolean('activo') : true);

        return redirect()->route('especialidades.index')->with('status', $id ? 'Especialidad actualizada.' : 'Especialidad creada.');
    }

    public function eliminar(Request $request, int $id)
    {
        $this->svc->eliminar($request->user(), $id);

        return redirect()->route('especialidades.index')->with('status', 'Especialidad eliminada.');
    }

    public function asignar(Request $request, int $id)
    {
        $this->svc->asignar($request->user(), $id, (int) $request->input('policia_id'));

        return redirect()->route('especialidades.index')->with('status', 'Especialidad asignada.');
    }

    public function quitar(Request $request, int $id, int $pid)
    {
        $this->svc->quitar($request->user(), $id, $pid);

        return redirect()->route('especialidades.index')->with('status', 'Especialidad retirada al agente.');
    }
}
