<?php

namespace App\Http\Controllers;

use App\Support\AppState;
use App\Support\ErrorNegocio;
use App\Support\WebContent;
use Illuminate\Http\Request;

/** Web pública y su edición (Configuración web, solo admin). */
class WebController extends Controller
{
    public function home(AppState $state)
    {
        return view('web.home', ['w' => WebContent::actual($state)]);
    }

    public function edit(AppState $state)
    {
        $w = WebContent::actual($state);

        return view('web.edit', ['w' => $w, 'secciones' => json_encode($w['info']['sections'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    public function update(Request $request, AppState $state)
    {
        $in = $request->all();
        $secs = json_decode((string) ($in['secciones'] ?? ''), true);
        if (! is_array($secs) || ! $secs) {
            throw new ErrorNegocio('Las secciones no tienen un formato válido (JSON). Revisa comas y comillas, o recarga la página para descartar.');
        }
        $lineas = fn ($k) => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($in[$k] ?? '')))));
        $raw = [
            'brandShort' => $in['brandShort'] ?? '', 'intranetLabel' => $in['intranetLabel'] ?? '',
            'hero' => (array) ($in['hero'] ?? []),
            'contact' => (array) ($in['contact'] ?? []) + [
                'phones' => array_map(fn ($l) => ['label' => trim(explode('|', $l)[0]), 'tel' => trim(explode('|', $l)[1] ?? '')], $lineas('telefonos')),
                'social' => array_map(fn ($l) => ['label' => trim(explode('|', $l)[0]), 'href' => trim(explode('|', $l)[1] ?? '')], $lineas('redes')),
            ],
            'info' => ['title' => $in['info_title'] ?? '', 'lead' => $in['info_lead'] ?? '', 'sections' => $secs],
            'footer' => (array) ($in['footer'] ?? []),
        ];
        $w = WebContent::normalizar($raw);
        if (! str_contains($w['contact']['email'], '@')) {
            throw new ErrorNegocio('Indica un correo de contacto válido.');
        }
        $state->actualizar($request->user(), function (array &$pl) use ($w) {
            $pl['meta']['webContent'] = $w;
        });

        return redirect()->route('web.edit')->with('status', 'Web pública guardada.');
    }
}
