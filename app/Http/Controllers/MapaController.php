<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\MapaService;
use Illuminate\Http\Request;

class MapaController extends Controller
{
    public function __construct(private MapaService $svc) {}

    public function index(Request $request)
    {
        $tipos = $this->svc->tipos();
        $cats = array_values(array_intersect((array) $request->query('cat', []), array_keys($tipos)));
        $f = ['categorias' => $cats, 'q' => (string) $request->query('q', ''), 'cerrados' => $request->boolean('cerrados')];
        $puntos = $this->svc->lista($f);
        $conteo = array_count_values(array_column($this->svc->lista(['q' => $f['q'], 'cerrados' => $f['cerrados']]), 'categoria'));

        return view('mapa.index', ['puntos' => $puntos, 'tipos' => $tipos, 'f' => $f, 'conteo' => $conteo, 'nums' => Policia::pluck('numero_interno', 'id'), 'foco' => $request->integer('punto') ?: null]);
    }

    private function form(?array $p, Request $request)
    {
        return view('mapa.form', ['p' => $p, 'tipos' => $this->svc->tipos(), 'otros' => array_values(array_filter($this->svc->lista(['cerrados' => true]), fn ($x) => ! $p || $x['id'] !== $p['id'])),
            'inicio' => $request->only('lat', 'lng')]);
    }

    public function create(Request $request)
    {
        return $this->form(null, $request);
    }

    public function store(Request $request)
    {
        $id = $this->svc->crear($request->user(), $request->all());

        return redirect()->route('mapa.index', ['punto' => $id])->with('status', 'Apunte añadido al mapa.');
    }

    public function edit(Request $request, int $id)
    {
        return $this->form($this->svc->find($id) ?? abort(404), $request);
    }

    public function update(Request $request, int $id)
    {
        $this->svc->actualizar($request->user(), $id, $request->all());

        return redirect()->route('mapa.index', ['punto' => $id])->with('status', 'Apunte actualizado.');
    }

    public function estado(Request $request, int $id)
    {
        $this->svc->cambiarEstado($request->user(), $id, (string) $request->input('estado'));

        return back()->with('status', 'Estado actualizado.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->svc->eliminar($request->user(), $id);

        return redirect()->route('mapa.index')->with('status', 'Apunte eliminado.');
    }

    public function tipos()
    {
        return view('mapa.tipos', ['tipos' => $this->svc->tipos(), 'usos' => \Illuminate\Support\Facades\DB::table(MapaService::TABLA)->selectRaw('categoria, count(*) n')->groupBy('categoria')->pluck('n', 'categoria')]);
    }

    public function guardarTipo(Request $request, ?string $id = null)
    {
        $this->svc->guardarTipo($request->user(), $id, $request->only('label', 'color', 'abrev', 'grupo', 'esRecorrido', 'activo') + ($id ? ['activo' => $request->boolean('activo')] : []));

        return redirect()->route('mapa.tipos')->with('status', $id ? 'Tipo actualizado.' : 'Tipo creado.');
    }

    public function eliminarTipo(Request $request, string $id)
    {
        $r = $this->svc->eliminarTipo($request->user(), $id);

        return redirect()->route('mapa.tipos')->with('status', $r === 'desactivado' ? 'Hay apuntes con ese tipo: se ha desactivado en lugar de borrarse.' : 'Tipo eliminado.');
    }
}
