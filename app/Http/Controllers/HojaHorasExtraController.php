<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\HojaHorasExtraService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HojaHorasExtraController extends Controller
{
    public function __construct(private HojaHorasExtraService $svc) {}

    /** Mis hojas: una por cada turno extra asignado. */
    public function index(Request $request)
    {
        $u = $request->user();
        $asig = $this->svc->asignaciones((int) $u->id);
        $hojas = DB::table(HojaHorasExtraService::TABLA)->where('policia_id', $u->id)->get()->keyBy(fn ($h) => "{$h->origen}|{$h->referencia_id}");

        return view('hojas-horas-extra.index', ['asig' => $asig, 'hojas' => $hojas, 'gestor' => $this->svc->puedeGestionar($u),
            'pendientes' => $this->svc->puedeGestionar($u) ? DB::table(HojaHorasExtraService::TABLA)->where('estado', 'enviada')->count() : 0]);
    }

    /** Hojas enviadas (para quien gestiona turnos extra). */
    public function pendientes(Request $request)
    {
        if (! $this->svc->puedeGestionar($request->user())) {
            return redirect()->route('hojas.index')->withErrors(['permiso' => 'No tienes permiso para ver las hojas enviadas.']);
        }
        $estado = $request->query('estado') === 'procesada' ? 'procesada' : 'enviada';
        $lista = DB::table(HojaHorasExtraService::TABLA)->where('estado', $estado)->orderByDesc('fecha')->paginate(20)->withQueryString();

        return view('hojas-horas-extra.pendientes', ['lista' => $lista, 'estado' => $estado, 'nums' => Policia::pluck('numero_interno', 'id')]);
    }

    public function form(Request $request, string $origen, int $ref)
    {
        $u = $request->user();
        $a = $this->svc->asignacion($origen, $ref, (int) $u->id);
        if (! $a) {
            return redirect()->route('hojas.index')->withErrors(['hoja' => 'Esa asignación ya no existe o no es tuya.']);
        }
        $h = $this->svc->hojaDe($origen, $ref, (int) $u->id);

        return view('hojas-horas-extra.form', ['a' => $a, 'h' => $h, 'd' => $h ? HojaHorasExtraService::datos($h) : $this->svc->inicial($a, $u)]);
    }

    public function guardar(Request $request, string $origen, int $ref)
    {
        $enviar = $request->input('accion') === 'enviar';
        $h = $this->svc->guardar($request->user(), $origen, $ref, $request->input('d', []), $enviar);

        return redirect()->route($enviar ? 'hojas.show' : 'hojas.form', $enviar ? $h->id : [$origen, $ref])
            ->with('status', $enviar ? 'Hoja enviada. Ya se puede imprimir o descargar en PDF.' : 'Borrador guardado.');
    }

    public function show(Request $request, int $id)
    {
        $h = $this->svc->find($id) ?? abort(404);
        abort_unless($this->svc->puedeVer($h, $request->user()), 403);

        return view('hojas-horas-extra.show', ['h' => $h, 'd' => HojaHorasExtraService::datos($h), 'gestor' => $this->svc->puedeGestionar($request->user()), 'agente' => Policia::find($h->policia_id)]);
    }

    public function procesar(Request $request, int $id)
    {
        $this->svc->procesar($request->user(), $id);

        return redirect()->route('hojas.pendientes')->with('status', 'Hoja marcada como procesada.');
    }
}
