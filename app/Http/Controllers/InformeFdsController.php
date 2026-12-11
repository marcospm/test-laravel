<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\InformeFdsService as S;
use App\Support\Avisos;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InformeFdsController extends Controller
{
    public function __construct(private S $svc) {}

    private function plantel()
    {
        return Policia::where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where('activo', true)
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->orderByRaw("lpad(coalesce(numero_interno::text,''), 10, '0')")->get(['id', 'numero_interno', 'nombre', 'username']);
    }

    public function index(Request $request)
    {
        $q = DB::table(S::TABLA)->orderByDesc('fecha_viernes')->orderByDesc('id');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('desde'))) {
            $q->where('fecha_viernes', '>=', $request->query('desde'));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('hasta'))) {
            $q->where('fecha_viernes', '<=', $request->query('hasta'));
        }
        if ($t = trim((string) $request->query('texto'))) {
            $q->where(fn ($w) => $w->where('nombre', 'ilike', '%'.addcslashes($t, '%_\\').'%')->orWhereRaw('fecha_viernes::text like ?', ['%'.addcslashes($t, '%_\\').'%']));
        }

        return view('informes-fds.index', ['lista' => $q->paginate(10)->withQueryString(), 'f' => $request->only('desde', 'hasta', 'texto'), 'nums' => Policia::pluck('numero_interno', 'id')]);
    }

    public function create()
    {
        $ref = S::refPorDefecto();

        return view('informes-fds.create', ['ref' => $ref, 'rango' => S::rango($ref), 'plantel' => $this->plantel()]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['fecha_ref' => ['required', 'date_format:Y-m-d'], 'idioma' => ['required', 'in:ca,es'], 'redactor_id' => ['nullable', 'integer'], 'nombre' => ['nullable', 'string', 'max:200']],
            [], ['fecha_ref' => 'fin de semana', 'redactor_id' => 'redactor']);
        $id = $this->svc->crear($request->user(), $d['fecha_ref'], $d['idioma'], $d['redactor_id'] ?? null, (string) ($d['nombre'] ?? ''));

        return redirect()->route('informes-fds.edit', $id)->with('status', 'Informe creado. Se han copiado los textos de las hojas de servicio que había; marca los agentes de cada turno.');
    }

    public function edit(Request $request, int $id)
    {
        $i = $this->svc->find($id) ?? abort(404);
        $tg = app(Reglas::class)->telegram();

        return view('informes-fds.edit', ['i' => $i, 'doc' => S::documento($i), 'turnos' => S::normalizar($i->turnos), 'rango' => S::rango(substr($i->fecha_viernes, 0, 10)),
            'plantel' => $this->plantel(), 'L' => S::I18N[$i->idioma === 'es' ? 'es' : 'ca'], 'puedeEliminar' => $this->svc->puedeEliminar($i, $request->user()),
            'telegram' => $tg['enabled'] && config('services.telegram.bot_token'), 'destTg' => array_map('intval', (array) (app(\App\Support\AppState::class)->rules()['informeFinDeSemana']['destinatariosTelegramIds'] ?? [])), 'nums' => Policia::pluck('numero_interno', 'id')]);
    }

    public function update(Request $request, int $id)
    {
        $this->svc->actualizar($request->user(), $id, $request->only('nombre', 'idioma', 'fecha_elaboracion', 'hora_elaboracion', 'redactor_id', 'turnos'), $request->input('version'));

        return redirect()->route('informes-fds.edit', $id)->with('status', 'Informe guardado.');
    }

    public function importar(Request $request, int $id)
    {
        $r = $this->svc->importar($request->user(), $id, ! $request->boolean('todos'));

        return redirect()->route('informes-fds.edit', $id)->with('status', $r['importados']
            ? "Textos copiados de {$r['importados']} hoja(s) de servicio."
            : 'No había textos nuevos que copiar de las hojas de servicio'.($request->boolean('todos') ? '.' : ' (solo se rellenan los turnos vacíos).'));
    }

    /** Descarga en Word (.doc HTML, como el original). */
    public function word(int $id)
    {
        $i = $this->svc->find($id) ?? abort(404);
        $doc = S::documento($i);

        return response()->view('informes-fds.word', ['doc' => $doc, 'logo' => 'data:image/png;base64,'.base64_encode((string) @file_get_contents(public_path('images/logo-policia-sa-pobla.png')))])
            ->header('Content-Type', 'application/msword; charset=utf-8')->header('Content-Disposition', 'attachment; filename="'.$doc['archivo'].'.doc"');
    }

    /** Envía el PDF (generado en el navegador) por Telegram al grupo y/o a agentes. */
    public function telegram(Request $request, int $id, Avisos $avisos)
    {
        $i = $this->svc->find($id) ?? abort(404);
        $request->validate(['pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'], 'policias' => ['array'], 'policias.*' => ['integer']]);
        $tg = app(Reglas::class)->telegram();
        if (! $tg['enabled'] || ! config('services.telegram.bot_token')) {
            throw new ErrorNegocio('Telegram está desactivado en Configuraciones: no se ha enviado nada.');
        }
        $grupo = $request->boolean('grupo');
        $ids = array_map('intval', (array) $request->input('policias', []));
        if (! $grupo && ! $ids) {
            throw new ErrorNegocio('Selecciona al menos un destinatario.');
        }
        $doc = S::documento($i);
        $ruta = $request->file('pdf')->getRealPath();
        $pie = $doc['titulo']."\n".$doc['f1'].' – '.$doc['f2'];
        $ok = 0;
        $fallos = [];
        if ($grupo) {
            $chat = Reglas::chatId(config('services.telegram.chat_id'));
            $chat && $avisos->enviarDocumento($chat, $ruta, $doc['archivo'].'.pdf', $pie) ? $ok++ : $fallos[] = 'grupo';
        }
        foreach (Policia::whereIn('id', $ids)->get() as $p) {
            $chat = Reglas::chatId($p->telegram_chat_id) ?? app(Reglas::class)->chatIdRespaldo((int) $p->id);
            $chat && $avisos->enviarDocumento($chat, $ruta, $doc['archivo'].'.pdf', $pie) ? $ok++ : $fallos[] = 'núm. '.($p->numero_interno ?: $p->id);
        }
        Log::info('Informe FDS enviado por Telegram', ['informe' => $id, 'ok' => $ok, 'fallos' => $fallos, 'usuario' => $request->user()->id]);
        if (! $ok) {
            throw new ErrorNegocio('No se pudo enviar a ningún destinatario ('.implode(', ', $fallos).'). Revisa que tengan Telegram vinculado.');
        }

        return back()->with('status', "PDF enviado a {$ok} destinatario(s).".($fallos ? ' Sin enviar: '.implode(', ', $fallos).'.' : ''));
    }

    public function destroy(Request $request, int $id)
    {
        $this->svc->eliminar($request->user(), $id);

        return redirect()->route('informes-fds.index')->with('status', 'Informe eliminado.');
    }
}
