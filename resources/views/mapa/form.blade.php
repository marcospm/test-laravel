@extends('layouts.app')

@section('title', ($p ? 'Editar apunte' : 'Nuevo apunte').' · Mapa policial')

@section('content')
@php
    $S = \App\Services\MapaService::class;
    $v = fn ($k, $def = '') => old($k, $p[$k] ?? $def);
    $geo = old('geometria', $p['geometria'] ?? 'punto');
    $ruta = old('recorrido', $p ? json_encode($p['recorrido']) : '[]');
@endphp
@include('mapa._leaflet')
<div class="container">
    <div class="d-flex justify-content-between mb-3 page-actions">
        <div>
            <h1>{{ $p ? 'Editar apunte' : 'Nuevo apunte' }}</h1>
            <p class="text-muted">{{ $p ? 'Cualquier agente puede corregir este apunte.' : 'Elige el tipo de geometría y pulsa en el mapa para situarlo.' }}</p>
        </div>
        <a href="{{ route('mapa.index', $p ? ['punto' => $p['id']] : []) }}" class="btn btn-secondary">Volver al mapa</a>
    </div>
    <div class="mapa-layout">
        <div>
            <div id="mapa-leaflet"></div>
            <p class="text-muted" id="geo-ayuda" style="font-size:.85rem;margin-top:.4rem"></p>
            <button type="button" class="btn btn-sm btn-secondary" id="geo-deshacer">Quitar último punto</button>
            <button type="button" class="btn btn-sm btn-secondary" id="geo-limpiar">Empezar de nuevo</button>
        </div>
        <div class="card"><div class="card-body">
            <form method="POST" action="{{ $p ? route('mapa.update', $p['id']) : route('mapa.store') }}" id="form-punto">
                @csrf
                <input type="hidden" name="latitud" id="f-lat" value="{{ old('latitud', $p['latitud'] ?? ($inicio['lat'] ?? '')) }}">
                <input type="hidden" name="longitud" id="f-lng" value="{{ old('longitud', $p['longitud'] ?? ($inicio['lng'] ?? '')) }}">
                <input type="hidden" name="recorrido" id="f-ruta" value="{{ $ruta }}">
                <div class="form-group"><label for="f-nombre">Título o lugar</label><input id="f-nombre" name="nombre" class="form-control" maxlength="200" required value="{{ $v('nombre') }}"></div>
                <div class="form-group"><label for="f-cat">Tipo</label>
                    <select id="f-cat" name="categoria" class="form-control" required>
                        @foreach ($S::GRUPOS as $g => $gl)
                            <optgroup label="{{ $gl }}">
                                @foreach ($tipos as $t)
                                    @continue($t['grupo'] !== $g || (! $t['activo'] && ($p['categoria'] ?? null) !== $t['id']))
                                    <option value="{{ $t['id'] }}" data-color="{{ $t['color'] }}" data-recorrido="{{ $t['esRecorrido'] ? 1 : 0 }}" data-prioridad="{{ $S::DEFECTO[$t['id']][4] ?? 'media' }}" @selected($v('categoria') === $t['id'])>{{ $t['label'] }}{{ $t['activo'] ? '' : ' (desactivado)' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select></div>
                <div class="form-group"><label>Geometría</label>
                    <div class="d-flex gap-2" style="flex-wrap:wrap">
                        @foreach (['punto' => 'Punto', 'linea' => 'Tramo (línea)', 'zona' => 'Zona (área)'] as $k => $l)
                            <label class="d-flex gap-1" style="align-items:center"><input type="radio" name="geometria" value="{{ $k }}" @checked($geo === $k)> {{ $l }}</label>
                        @endforeach
                    </div></div>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <div class="form-group" style="flex:1;min-width:8rem"><label for="f-pri">Prioridad</label>
                        <select id="f-pri" name="prioridad" class="form-control">@foreach ($S::PRIORIDADES as $k => $l)<option value="{{ $k }}" @selected($v('prioridad', 'media') === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="form-group" style="flex:1;min-width:8rem"><label for="f-est">Estado</label>
                        <select id="f-est" name="estado" class="form-control">@foreach ($S::ESTADOS as $k => $l)<option value="{{ $k }}" @selected($v('estado', 'abierto') === $k)>{{ $l }}</option>@endforeach</select></div>
                </div>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <div class="form-group" style="flex:1;min-width:8rem"><label for="f-fecha">Fecha del hecho</label><input id="f-fecha" type="date" name="fechaHecho" class="form-control" value="{{ $v('fechaHecho', \App\Support\Fechas::hoy()) }}"></div>
                    <div class="form-group" style="width:6rem"><label for="f-color">Color</label><input id="f-color" type="color" name="color" class="form-control" style="padding:.1rem;height:2.4rem" value="{{ $v('color', '#64748b') }}"></div>
                </div>
                <div class="form-group"><label for="f-dir">Dirección</label><input id="f-dir" name="direccion" class="form-control" maxlength="300" value="{{ $v('direccion') }}"></div>
                <div class="form-group"><label for="f-desc">Descripción</label><textarea id="f-desc" name="descripcion" class="form-control" rows="4" maxlength="3000">{{ $v('descripcion') }}</textarea></div>
                <button class="btn btn-primary">{{ $p ? 'Guardar cambios' : 'Añadir al mapa' }}</button>
            </form>
            @if ($p)
                <form method="POST" action="{{ route('mapa.destroy', $p['id']) }}" class="mt-3" onsubmit="return confirm('¿Eliminar este apunte? Esta acción no se puede deshacer.')">@csrf<button class="btn btn-danger btn-sm">Eliminar apunte</button></form>
            @endif
        </div></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var lat = document.getElementById('f-lat'), lng = document.getElementById('f-lng'), ruta = document.getElementById('f-ruta'), ayuda = document.getElementById('geo-ayuda');
    var cat = document.getElementById('f-cat'), color = document.getElementById('f-color'), nuevo = @json(! $p);
    var path = []; try { path = JSON.parse(ruta.value) || []; } catch (e) { path = []; }
    function geo() { return document.querySelector('input[name=geometria]:checked').value; }
    if (!window.L) { document.getElementById('mapa-leaflet').innerHTML = '<p style="padding:1rem">No se pudo cargar el mapa. Revisa la conexión y recarga.</p>'; return; }
    var centro = lat.value && lng.value ? [+lat.value, +lng.value] : (path.length ? path[0] : @json($S::CENTRO));
    var map = L.map('mapa-leaflet').setView(centro, lat.value || path.length ? 17 : 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
    @json($otros).forEach(function (o) { L.circleMarker([o.lat, o.lng], { radius: 5, color: o.color, weight: 2, fillOpacity: .4 }).bindTooltip(o.nombre).addTo(map); });
    var marca = null, forma = null;
    function pintar() {
        if (marca) { map.removeLayer(marca); marca = null; } if (forma) { map.removeLayer(forma); forma = null; }
        var g = geo(), c = color.value;
        if (g === 'punto') {
            if (lat.value && lng.value) marca = L.marker([+lat.value, +lng.value]).addTo(map);
            ayuda.textContent = lat.value ? 'Ubicación fijada. Pulsa otra vez en el mapa para moverla.' : 'Pulsa en el mapa para fijar la ubicación.';
        } else {
            if (path.length) forma = (g === 'zona' && path.length >= 3 ? L.polygon(path, { color: c, fillOpacity: .2 }) : L.polyline(path, { color: c, weight: 5 })).addTo(map);
            var min = g === 'zona' ? 3 : 2;
            ayuda.textContent = path.length + ' punto(s). ' + (path.length < min ? 'Pulsa en el mapa para añadir puntos (mínimo ' + min + ').' : 'Puedes seguir añadiendo puntos o guardar.');
        }
        ruta.value = JSON.stringify(g === 'punto' ? [] : path);
    }
    map.on('click', function (e) {
        var p = [+e.latlng.lat.toFixed(6), +e.latlng.lng.toFixed(6)];
        if (geo() === 'punto') { lat.value = p[0]; lng.value = p[1]; } else { path.push(p); if (!lat.value) { lat.value = p[0]; lng.value = p[1]; } }
        pintar();
    });
    document.getElementById('geo-deshacer').onclick = function () { if (geo() === 'punto') { lat.value = ''; lng.value = ''; } else path.pop(); pintar(); };
    document.getElementById('geo-limpiar').onclick = function () { path = []; if (geo() === 'punto') { lat.value = ''; lng.value = ''; } pintar(); };
    document.querySelectorAll('input[name=geometria]').forEach(function (r) { r.addEventListener('change', pintar); });
    color.addEventListener('input', pintar);
    function alCambiarTipo(inicial) {
        var o = cat.selectedOptions[0]; if (!o) return;
        if (!inicial || nuevo) color.value = o.dataset.color;
        if (nuevo) { document.getElementById('f-pri').value = o.dataset.prioridad; if (o.dataset.recorrido === '1' && geo() === 'punto') { document.querySelector('input[name=geometria][value=linea]').checked = true; } }
        pintar();
    }
    cat.addEventListener('change', function () { alCambiarTipo(false); });
    if (nuevo && !@json((bool) old('categoria'))) alCambiarTipo(true); else pintar();
})();
</script>
@endpush
