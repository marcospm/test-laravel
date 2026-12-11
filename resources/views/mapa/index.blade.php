@extends('layouts.app')

@section('title', 'Mapa policial · Policía Local de Sa Pobla')

@section('content')
@php $S = \App\Services\MapaService::class; @endphp
@include('mapa._leaflet')
<div class="container">
    <div class="d-flex justify-content-between mb-3 page-actions" style="flex-wrap:wrap;gap:.75rem">
        <div>
            <h1>Mapa policial</h1>
            <p class="text-muted">Incidencias, regulación urbana y puntos operativos. Pulsa en el mapa para añadir un apunte; cualquier agente puede corregirlos.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('mapa.create') }}" class="btn btn-primary">Nuevo apunte</a>
            <a href="{{ route('mapa.tipos') }}" class="btn btn-secondary">Gestionar tipos</a>
        </div>
    </div>

    <form method="GET" class="card mb-3"><div class="card-body">
        <div class="d-flex gap-2 mb-2" style="flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="margin:0;flex:1;min-width:12rem"><label for="m-q">Buscar</label><input id="m-q" name="q" class="form-control" value="{{ $f['q'] }}" placeholder="Lugar, calle, descripción…"></div>
            <label class="d-flex gap-1" style="align-items:center"><input type="checkbox" name="cerrados" value="1" @checked($f['cerrados'])> Incluir cerrados</label>
            <button class="btn btn-secondary">Filtrar</button>
            @if ($f['q'] || $f['categorias'] || $f['cerrados'])<a href="{{ route('mapa.index') }}" class="btn btn-secondary">Quitar filtros</a>@endif
        </div>
        <details @if ($f['categorias']) open @endif><summary style="cursor:pointer;font-weight:600">Filtrar por tipo{{ $f['categorias'] ? ' ('.count($f['categorias']).' seleccionados)' : '' }}</summary>
        @foreach ($S::GRUPOS as $g => $gl)
            @php $deG = array_filter($tipos, fn ($t) => $t['grupo'] === $g && $t['activo']); @endphp
            @continue(! $deG)
            <div class="mb-2"><small class="text-muted" style="font-weight:700">{{ $gl }}</small>
                <div class="mapa-chips">
                    @foreach ($deG as $t)
                        <label class="mapa-chip"><input type="checkbox" name="cat[]" value="{{ $t['id'] }}" @checked(in_array($t['id'], $f['categorias'], true)) onchange="this.form.submit()"><i style="background:{{ $t['color'] }}"></i>{{ $t['label'] }} ({{ $conteo[$t['id']] ?? 0 }})</label>
                    @endforeach
                </div></div>
        @endforeach
        </details>
    </div></form>

    <div class="mapa-layout">
        <div id="mapa-leaflet" role="application" aria-label="Mapa de Sa Pobla"></div>
        <div class="card"><div class="card-body mapa-lista">
            <h2 style="margin:0 0 .5rem;font-size:1.05rem">Apuntes ({{ count($puntos) }})</h2>
            @forelse ($puntos as $p)
                <div class="mapa-item" id="punto-{{ $p['id'] }}" style="border-left-color:{{ $p['color'] }}">
                    <div class="d-flex justify-content-between" style="gap:.5rem"><strong>{{ $p['nombre'] }}</strong><span class="badge {{ $p['estado'] === 'cerrado' ? 'badge-secondary' : ($p['estado'] === 'seguimiento' ? 'badge-warning' : 'badge-info') }}">{{ $S::ESTADOS[$p['estado']] }}</span></div>
                    <div class="text-muted" style="font-size:.82rem">{{ $p['categoriaLabel'] }} · Prioridad {{ mb_strtolower($S::PRIORIDADES[$p['prioridad']]) }}@if ($p['fechaHecho']) · {{ \App\Support\Fechas::corta($p['fechaHecho']) }}@endif @if ($p['creadoPorId']) · núm. {{ $nums[$p['creadoPorId']] ?? '—' }}@endif</div>
                    @if ($p['direccion'])<div style="font-size:.85rem">{{ $p['direccion'] }}</div>@endif
                    @if ($p['descripcion'])<div style="font-size:.85rem;white-space:pre-line">{{ \Illuminate\Support\Str::limit($p['descripcion'], 220) }}</div>@endif
                    <div class="d-flex gap-1 mt-1" style="flex-wrap:wrap">
                        <button type="button" class="btn btn-sm btn-secondary" data-ver="{{ $p['id'] }}">Ver</button>
                        <a class="btn btn-sm btn-secondary" href="{{ route('mapa.edit', $p['id']) }}">Editar</a>
                        <form method="POST" action="{{ route('mapa.estado', $p['id']) }}" class="d-flex gap-1">@csrf
                            <select name="estado" class="form-control" style="padding:.1rem .3rem;height:auto;font-size:.8rem" onchange="this.form.submit()" aria-label="Estado">
                                @foreach ($S::ESTADOS as $k => $l)<option value="{{ $k }}" @selected($p['estado'] === $k)>{{ $l }}</option>@endforeach
                            </select></form>
                    </div>
                </div>
            @empty
                <p class="text-muted">No hay apuntes con estos filtros.</p>
            @endforelse
        </div></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    if (!window.L) { document.getElementById('mapa-leaflet').innerHTML = '<p style="padding:1rem">No se pudo cargar el mapa. Revisa la conexión y recarga.</p>'; return; }
    var puntos = @json($puntos), foco = @json($foco), editar = @json(route('mapa.edit', '__ID__')), nuevo = @json(route('mapa.create'));
    var map = L.map('mapa-leaflet').setView(@json($S::CENTRO), 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
    var capas = {};
    puntos.forEach(function (p) {
        var pop = '<strong>' + esc(p.nombre) + '</strong><br><small>' + esc(p.categoriaLabel) + '</small>' + (p.direccion ? '<br>' + esc(p.direccion) : '') +
            '<br><a href="' + editar.replace('__ID__', p.id) + '">Editar</a>';
        var icon = L.divIcon({ className: 'mapa-pin' + (p.estado === 'cerrado' ? ' cerrado' : ''), html: '<span style="background:' + p.color + '">' + esc(p.abrev) + '</span>', iconSize: null });
        var capa;
        if (p.geometria === 'zona') capa = L.polygon(p.recorrido, { color: p.color, weight: 3, fillOpacity: .18 });
        else if (p.geometria === 'linea') capa = L.polyline(p.recorrido, { color: p.color, weight: 5 });
        if (capa) capa.bindPopup(pop).addTo(map);
        var m = L.marker([p.lat, p.lng], { icon: icon }).bindPopup(pop).addTo(map);
        capas[p.id] = m;
    });
    var ids = Object.keys(capas);
    if (foco && capas[foco]) { map.setView(capas[foco].getLatLng(), 17); capas[foco].openPopup(); }
    else if (ids.length) { map.fitBounds(L.featureGroup(ids.map(function (k) { return capas[k]; })).getBounds().pad(0.2), { maxZoom: 17 }); }
    document.querySelectorAll('[data-ver]').forEach(function (b) { b.addEventListener('click', function () {
        var m = capas[b.dataset.ver]; if (!m) return; map.setView(m.getLatLng(), Math.max(map.getZoom(), 17)); m.openPopup();
        document.getElementById('mapa-leaflet').scrollIntoView({ behavior: 'smooth', block: 'center' });
    }); });
    map.on('click', function (e) {
        L.popup().setLatLng(e.latlng).setContent('<a class="btn btn-sm btn-primary" style="color:#fff" href="' + nuevo + '?lat=' + e.latlng.lat.toFixed(6) + '&lng=' + e.latlng.lng.toFixed(6) + '">Añadir apunte aquí</a>').openOn(map);
    });
})();
</script>
@endpush
