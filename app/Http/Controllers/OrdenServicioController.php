<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Órdenes de servicio en PDF (Supabase Storage, bucket público de lectura). */
class OrdenServicioController extends Controller
{
    private static function puedeGestionar(Policia $u, AppState $s): bool
    {
        return $u->isAdmin() || $u->isSupervisor() || in_array((int) $u->id, array_map('intval', (array) ($s->rules()['ordenesServicio']['gestoresIds'] ?? [])), true);
    }

    public static function urlPublica(string $path): ?string
    {
        $base = config('services.supabase.url');

        return $base ? $base.'/storage/v1/object/public/'.config('services.supabase.bucket_ordenes').'/'.implode('/', array_map('rawurlencode', explode('/', $path))) : null;
    }

    public function index(Request $request, AppState $state)
    {
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';
        $q = ['desde' => $fecha($request->query('desde')), 'hasta' => $fecha($request->query('hasta')), 'texto' => trim((string) $request->query('texto', ''))];
        try {
            $lista = DB::table('ordenes_servicio as o')->leftJoin('policias as p', 'p.id', '=', 'o.subido_por_id')->select('o.*', 'p.numero_interno as subido_num', 'p.username as subido_user')
                ->when($q['desde'], fn ($w) => $w->where('o.fecha', '>=', $q['desde']))->when($q['hasta'], fn ($w) => $w->where('o.fecha', '<=', $q['hasta']))
                ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('o.titulo', 'ilike', '%'.$q['texto'].'%')->orWhere('o.descripcion', 'ilike', '%'.$q['texto'].'%')->orWhere('o.archivo_nombre', 'ilike', '%'.$q['texto'].'%')))
                ->orderByDesc('o.fecha')->orderByDesc('o.id')->paginate(10)->withQueryString();
        } catch (Throwable $e) {
            report($e);
            $lista = null;
        }

        return view('ordenes.index', ['lista' => $lista, 'q' => $q, 'gestiona' => self::puedeGestionar($request->user(), $state), 'storage' => (bool) (config('services.supabase.url') && config('services.supabase.key'))]);
    }

    public function store(Request $request, AppState $state, Avisos $avisos)
    {
        $u = $request->user();
        if (! self::puedeGestionar($u, $state)) {
            throw new ErrorNegocio('No tienes permiso para colgar órdenes de servicio.');
        }
        $d = $request->validate(['titulo' => ['required', 'string', 'max:200'], 'fecha' => ['required', 'date_format:Y-m-d'], 'descripcion' => ['nullable', 'string', 'max:2000'],
            'pdf' => ['required', 'file', 'mimetypes:application/pdf', 'max:12288']], ['pdf.mimetypes' => 'El archivo debe ser un PDF.', 'pdf.max' => 'El PDF no puede superar 12 MB.', 'pdf.required' => 'Adjunta el PDF de la orden.']);
        [$url, $key] = [config('services.supabase.url'), config('services.supabase.key')];
        if (! $url || ! $key) {
            throw new ErrorNegocio('Falta configurar SUPABASE_URL y SUPABASE_KEY en Wasmer para poder subir PDFs.');
        }
        $f = $request->file('pdf');
        $nombre = mb_substr(preg_replace('/[^\w.\-]+/', '_', $f->getClientOriginalName() ?: 'orden.pdf'), 0, 80);
        $path = $d['fecha'].'/'.round(microtime(true) * 1000).'_'.$nombre;
        $bucket = config('services.supabase.bucket_ordenes');
        $res = Http::withHeaders(['apikey' => $key, 'Authorization' => "Bearer {$key}", 'x-upsert' => 'false'])->withBody(file_get_contents($f->getRealPath()), 'application/pdf')
            ->timeout(30)->post("{$url}/storage/v1/object/{$bucket}/{$path}");
        if (! $res->successful()) {
            report(new \RuntimeException('Subida a Storage fallida: '.$res->body()));
            throw new ErrorNegocio('No se pudo subir el PDF al almacenamiento. Inténtalo de nuevo.');
        }
        try {
            ComoUsuario::autorizado($u, fn () => DB::table('ordenes_servicio')->insert(['titulo' => trim($d['titulo']), 'fecha' => $d['fecha'], 'descripcion' => trim((string) ($d['descripcion'] ?? '')) ?: null,
                'archivo_nombre' => $f->getClientOriginalName() ?: $nombre, 'storage_path' => $path, 'subido_por_id' => $u->id]));
        } catch (Throwable $e) {
            Http::withHeaders(['apikey' => $key, 'Authorization' => "Bearer {$key}"])->delete("{$url}/storage/v1/object/{$bucket}/{$path}");
            throw $e;
        }
        $avisos->campanaPlantel('info', 'Nueva orden de servicio: '.trim($d['titulo']).'.', '/ordenes-servicio', 'ordenes-servicio', (int) $u->id);

        return redirect()->route('ordenes.index')->with('status', 'Orden de servicio publicada.');
    }

    /** Aviso al grupo de Telegram con el botón para abrir el PDF (notifyOrdenServicio). */
    public function telegram(Request $request, AppState $state, Avisos $avisos, int $id)
    {
        if (! self::puedeGestionar($request->user(), $state)) {
            throw new ErrorNegocio('No tienes permiso para avisar de órdenes.');
        }
        $o = DB::table('ordenes_servicio')->where('id', $id)->first() ?? abort(404);
        $chat = \App\Support\Reglas::chatId(config('services.telegram.chat_id'));
        if (! app(\App\Support\Reglas::class)->telegram()['enabled'] || ! $chat) {
            throw new ErrorNegocio('Telegram está desactivado o falta el chat del grupo: no se ha enviado nada.');
        }
        $url = self::urlPublica($o->storage_path);
        $lineas = ['📋 Nueva orden de servicio', '📅 '.\App\Support\Fechas::conDia($o->fecha), '📌 '.(trim((string) $o->titulo) ?: 'Sin título')];
        if (trim((string) $o->descripcion) !== '') {
            $lineas[] = '📝 '.trim($o->descripcion);
        }
        $lineas[] = $url ? 'Pulsa el botón para abrir el PDF.' : '➡️ Entra en Cuadrante → Órdenes de servicio para ver el PDF.';
        $ok = $avisos->enviar($chat, implode("\n", $lineas), $url ? ['inline_keyboard' => [[['text' => '📄 Abrir orden de servicio', 'url' => $url]]]] : null);
        if (! $ok) {
            throw new ErrorNegocio('Telegram no aceptó el mensaje. Revisa el token y el chat del grupo.');
        }

        return back()->with('status', 'Aviso enviado a Telegram.');
    }

    public function destroy(Request $request, AppState $state, int $id)
    {
        if (! self::puedeGestionar($request->user(), $state)) {
            throw new ErrorNegocio('No tienes permiso para eliminar órdenes.');
        }
        $o = DB::table('ordenes_servicio')->where('id', $id)->first() ?? abort(404);
        ComoUsuario::autorizado($request->user(), fn () => DB::table('ordenes_servicio')->where('id', $id)->delete());
        if (config('services.supabase.url') && config('services.supabase.key')) {
            rescue(fn () => Http::withHeaders(['apikey' => config('services.supabase.key'), 'Authorization' => 'Bearer '.config('services.supabase.key')])
                ->delete(config('services.supabase.url').'/storage/v1/object/'.config('services.supabase.bucket_ordenes').'/'.$o->storage_path));
        }

        return redirect()->route('ordenes.index')->with('status', 'Orden eliminada.');
    }
}
