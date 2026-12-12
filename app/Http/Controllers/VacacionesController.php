<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\VacacionesService;
use App\Support\Ausencias;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;

class VacacionesController extends AusenciaController
{
    public function __construct(private VacacionesService $vac) {}

    protected function servicio(): AusenciaService
    {
        return $this->vac;
    }

    protected function cfg(): array
    {
        return [
            'ruta' => 'vacaciones', 'modo' => 'rango', 'clave' => 'vacaciones', 'excluir' => 'vacacionesId',
            'titulo' => 'Vacaciones', 'corto' => 'Vacaciones', 'nueva' => 'Solicitar vacaciones',
            'flujoAprobacion' => true,
            'boton' => 'Solicitar vacaciones', 'aplicada' => 'Si se aprueba, los servicios del periodo se marcan como vacaciones',
            'creada' => 'Solicitud de vacaciones enviada. Queda pendiente de aprobación.', 'creadaAprobada' => 'Vacaciones creadas y aprobadas.',
            'aprobada' => 'Vacaciones aprobadas y aplicadas.', 'confirmarAprobar' => '¿Aprobar estas vacaciones? Se aplicarán en el cuadrante.',
            'confirmarCancelarAprobada' => '¿Cancelar las vacaciones aprobadas? Se restaurarán los turnos de trabajo.',
            'sinMotivo' => true, 'eliminar' => true, 'periodo' => true,
        ];
    }

    protected function resumen(Policia $user): ?string
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);

        $txt = "Cuota anual: te quedan <strong>{$this->vac->diasRestantes($user, $anio)}</strong> de {$this->vac->maxDiasAnuales($user, $anio)} días en {$anio}";
        // A final de año ya se planifican las del siguiente: se enseñan los dos saldos.
        if ((int) substr(Fechas::hoy(), 5, 2) >= 10) {
            $sig = $anio + 1;
            $txt .= " · <strong>{$this->vac->diasRestantes($user, $sig)}</strong> de {$this->vac->maxDiasAnuales($user, $sig)} en {$sig}";
        }

        return $txt.'. Se puede pedir un solo día.';
    }

    protected function crear(Policia $user, array $data): object
    {
        return $this->vac->crear($user, $data['fecha_inicio'], $data['fecha_fin']);
    }

    /** Además de los conflictos, el desglose de días del periodo. */
    public function turnos(Request $request, Ausencias $ausencias)
    {
        $res = parent::turnos($request, $ausencias)->getData(true);
        $ini = (string) $request->query('fecha', '');
        $fin = (string) $request->query('hasta', $ini);
        $res['periodo'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini)
            ? $this->vac->describirPeriodo((int) $request->user()->id, $ini, $fin)
            : null;

        return response()->json($res);
    }

    public function show(Request $request, int $id, Ausencias $ausencias)
    {
        $vista = parent::show($request, $id, $ausencias);
        if ($vista instanceof \Illuminate\View\View && ($s = $this->vac->find($id))) {
            $vista->with('prioridad', $this->vac->prioridad($s));
        }

        return $vista;
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->vac->find($id) ?? abort(404);
        if (! $this->vac->puedeEditar($s, $request->user())) {
            return redirect()->route('vacaciones.show', $id)->withErrors(['solicitud' => 'Solo un administrador puede editar vacaciones no aprobadas.']);
        }

        return view('ausencias.nueva', ['cfg' => ['nueva' => 'Editar vacaciones'] + $this->cfg(), 'hoy' => Fechas::hoy(), 's' => $s]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
        ]);
        try {
            $this->vac->editar($request->user(), $id, $data['fecha_inicio'], $data['fecha_fin']);
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('vacaciones.show', $id)->with('status', 'Solicitud actualizada.');
    }

    public function destroy(Request $request, int $id)
    {
        try {
            $this->vac->eliminar($request->user(), $id);
        } catch (ErrorNegocio $e) {
            return redirect()->route('vacaciones.show', $id)->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('vacaciones.index')->with('status', 'Solicitud eliminada.');
    }
}
