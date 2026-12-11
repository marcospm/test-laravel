@extends('layouts.app')

@section('title', 'Nueva petición de '.$tipo.' · Policía Local de Sa Pobla')

@php
    $esVest = $tipo === 'vestuario';
    $tallaLabel = $esVest ? 'Talla' : 'Talla / núm.';
    $opcional = ! $esVest;
    $u = auth()->user();
    $oldL = collect(old('lineas', []))->keyBy('articulo');
@endphp

@section('content')
<div class="container">
    @include('material._nav', ['activa' => 'nueva'])
    <h1>Nueva petición de {{ $tipo }}</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('material.store', $tipo) }}" id="form-material">
            @csrf
            <div class="form-row" style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
                <div class="form-group"><label class="form-label" for="m-fecha">Fecha</label><input class="form-control" type="date" id="m-fecha" name="fecha" min="{{ $hoy }}" value="{{ old('fecha', $hoy) }}" required></div>
                <div class="form-group"><label class="form-label">Agente</label><input class="form-control" value="{{ ($u->numero_interno ?: $u->username).($u->nombre ? ' · '.$u->nombre : '') }}" disabled></div>
            </div>
            <h2 style="font-size:1.1rem;margin:1rem 0 .5rem">Articles</h2>
            <p class="form-help">Marca lo que necesitas e indica cantidad{{ $opcional ? '. La '.mb_strtolower($tallaLabel).' es opcional.' : ' y '.mb_strtolower($tallaLabel).'.' }}</p>
            @if (empty($catalogo))
                <p class="form-help">No hay artículos configurados. El administrador debe crearlos en Configuraciones → {{ ucfirst($tipo) }}.</p>
            @else
                <div class="table-responsive">
                    <table class="table vestuario-articulos-table table-stack-mobile">
                        <thead><tr><th>{{ $esVest ? 'Article / Uniformitat' : 'Article / Armament' }}</th><th>Quantitat</th><th>{{ $tallaLabel }}{{ $opcional ? ' (opc.)' : '' }}</th></tr></thead>
                        <tbody>
                        @foreach ($catalogo as $k => [$label, $det])
                            @php $cur = $oldL[$k] ?? null; $i = $loop->index; @endphp
                            <tr data-articulo="{{ $k }}">
                                <td data-label="Artículo">
                                    <label class="vestuario-check"><input type="checkbox" class="vestuario-art-check" name="lineas[{{ $i }}][articulo]" value="{{ $k }}" @checked($cur)> <span>{{ $label }}</span></label>
                                    @if ($det)<input class="form-control vestuario-detalle mt-1" name="lineas[{{ $i }}][detalle]" maxlength="200" placeholder="Describe el artículo" value="{{ $cur['detalle'] ?? '' }}" @disabled(! $cur)>@endif
                                </td>
                                <td data-label="Cantidad"><input class="form-control vestuario-cant" type="number" min="1" max="99" name="lineas[{{ $i }}][cantidad]" value="{{ $cur['cantidad'] ?? '' }}" @disabled(! $cur)></td>
                                <td data-label="{{ $tallaLabel }}{{ $opcional ? ' (opc.)' : '' }}"><input class="form-control vestuario-talla" name="lineas[{{ $i }}][talla]" maxlength="40" placeholder="{{ $opcional ? 'Opcional' : $tallaLabel }}" value="{{ $cur['talla'] ?? '' }}" @disabled(! $cur)></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="form-group" style="margin-top:1rem"><label class="form-label" for="m-obs">Observaciones (opcional)</label><textarea class="form-control" id="m-obs" name="observaciones" rows="2" maxlength="1000">{{ old('observaciones') }}</textarea></div>
            <div class="vestuario-firma-block">
                <p class="form-label">Signatura agent</p>
                <label class="hoja-firma-check"><input type="checkbox" name="firma" value="1" id="m-firma" class="hoja-firma-checkbox"> <span class="hoja-firma-check-text" id="m-firma-label">Signar</span></label>
                <p class="hoja-firma-ayuda">Marca la casilla para firmar electrónicamente la petición (igual que en las hojas de servicio). Queda registrada la fecha y hora.</p>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" @disabled(empty($catalogo))>Enviar petición</button>
                <a class="btn btn-secondary" href="{{ route('material.index', $tipo) }}">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('form-material');
    form.querySelectorAll('.vestuario-art-check').forEach(function (chk) {
        chk.addEventListener('change', function () {
            chk.closest('tr').querySelectorAll('.vestuario-cant, .vestuario-talla, .vestuario-detalle').forEach(function (inp) {
                inp.disabled = !chk.checked;
                if (chk.checked && inp.classList.contains('vestuario-cant') && !inp.value) inp.value = '1';
            });
        });
    });
    var f = document.getElementById('m-firma'), l = document.getElementById('m-firma-label');
    f.addEventListener('change', function () {
        if (f.checked && !confirm('Firmarás la petición de {{ $tipo }} como {{ $u->numero_interno ?: $u->username }}.\n\n· Confirmas que los artículos y datos indicados son correctos.\n· Tu firma queda registrada con fecha y hora en el sistema.')) f.checked = false;
        l.textContent = f.checked ? 'Signat' : 'Signar';
    });
    form.addEventListener('submit', function (e) {
        if (!form.querySelector('.vestuario-art-check:checked')) { e.preventDefault(); alert('Marca al menos un artículo.'); return; }
        if (!f.checked) { e.preventDefault(); alert('Firma la petición antes de enviarla (casilla «Signar»).'); }
    });
})();
</script>
@endpush
