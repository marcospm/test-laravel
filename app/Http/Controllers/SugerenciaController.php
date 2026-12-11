<?php

namespace App\Http\Controllers;

use App\Services\SugerenciaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SugerenciaController extends Controller
{
    public function __construct(private SugerenciaService $svc) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $buzon = $this->svc->puedeVerBuzon($u);
        $recibidas = $buzon ? DB::table(SugerenciaService::TABLA)->when(! $u->isAdmin(), fn ($q) => $q->whereRaw('destinatario_ids @> ?::jsonb', [json_encode([(int) $u->id])]))
            ->orderByDesc('id')->limit(200)->get() : collect();

        $vista = in_array($request->query('vista'), ['recibidas', 'enviadas', 'nueva'], true) ? $request->query('vista') : ($buzon ? 'recibidas' : 'enviadas');
        if ($vista === 'recibidas' && ! $buzon) {
            $vista = 'enviadas';
        }

        return view('sugerencias.index', ['vista' => $vista, 'buzon' => $buzon, 'recibidas' => $recibidas,
            'sinLeer' => $recibidas->filter(fn ($s) => $this->svc->esDestinatario($s, $u) && ! SugerenciaService::leidaPor($s, (int) $u->id))->count(),
            'destinatarios' => $this->svc->destinatarios()->reject(fn ($p) => $p->id === $u->id), 'enviadas' => DB::table(SugerenciaService::TABLA)->where('autor_id', $u->id)->orderByDesc('id')->get(),
            'policias' => \App\Models\Policia::all()->keyBy('id'), 'svc' => $this->svc, 'hayDestinatarios' => $this->svc->destinatarios()->reject(fn ($p) => $p->id === $u->id)->isNotEmpty()]);
    }

    public function store(Request $request)
    {
        $request->validate(['mensaje' => ['required', 'string', 'max:2000']]);
        $id = $this->svc->crear($request->user(), (string) $request->input('mensaje'), $request->input('firma') !== 'nombre');

        return redirect()->route('sugerencias.show', $id)->with('status', 'Sugerencia enviada. Gracias.');
    }

    public function show(Request $request, int $id)
    {
        SugerenciaService::asegurarEditadoEn();
        $s = DB::table(SugerenciaService::TABLA)->where('id', $id)->first() ?? abort(404);
        abort_unless($this->svc->puedeVer($s, $request->user()), 403);
        $this->svc->marcarLeida($request->user(), $s);

        return view('sugerencias.show', ['s' => DB::table(SugerenciaService::TABLA)->where('id', $id)->first(), 'svc' => $this->svc, 'nums' => \App\Models\Policia::pluck('numero_interno', 'id')]);
    }

    public function update(Request $request, int $id)
    {
        $this->svc->editar($request->user(), $id, (string) $request->input('mensaje'));

        return redirect()->route('sugerencias.show', $id)->with('status', 'Sugerencia actualizada.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->svc->eliminar($request->user(), $id);

        return redirect()->route('sugerencias.index')->with('status', 'Sugerencia eliminada.');
    }
}
