@extends('layouts.app')

@section('title', 'Cuadrantes · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div><h1>Cuadrantes</h1><p class="text-muted">Ciclo 2+4: Día (06–18) → Noche (18–06) → 4 libres. Los agentes del mismo grupo comparten fase.</p></div>
        <div class="d-flex gap-2" style="flex-wrap:wrap"><a href="{{ route('cuadrantes.ajuste') }}" class="btn btn-secondary">Ajustar un día a mano</a><a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.1rem;margin:0 0 0.5rem">Generar</h2>
        <form method="POST" action="{{ route('cuadrantes.generar') }}" id="gen-form">
            @csrf
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                <div class="form-group"><label class="form-label">Grupo</label>
                    <select class="form-control" name="grupo" id="gen-grupo">
                        <option value="">Todos (alineados con su fase guardada)</option>
                        @foreach ($grupos as $g)<option value="{{ $g['id'] }}">Grupo {{ $g['id'] }} · Nº {{ $g['miembros']->pluck('numero_interno')->implode(', ') }}</option>@endforeach
                    </select></div>
                <div class="form-group"><label class="form-label">Desde</label><input class="form-control" type="date" name="desde" required value="{{ old('desde', $desde) }}"></div>
                <div class="form-group"><label class="form-label">Hasta</label><input class="form-control" type="date" name="hasta" required value="{{ old('hasta', $hasta) }}"></div>
            </div>
            <fieldset class="form-group" id="gen-fases" style="display:none"><legend class="form-label">¿Cómo empieza el primer día?</legend>
                @foreach ($fases as $off => $fz)
                    <label class="d-flex gap-2" style="align-items:center;margin-bottom:0.25rem"><input type="radio" name="fase" value="{{ $off }}" @checked($off === 0)>
                        <span style="font-family:monospace;letter-spacing:2px">{{ implode('', $fz['muestra']) }}</span> {{ $fz['titulo'] }}</label>
                @endforeach
            </fieldset>
            <label class="d-flex gap-2" style="align-items:center;margin:0.5rem 0"><input type="checkbox" name="forzar" value="1"> Regenerar igualmente aunque haya solicitudes o turnos extra en el periodo</label>
            <p class="form-help">Sustituye los días de esos agentes en el periodo (incluidas AP, vacaciones y ajustes marcados). Sin la casilla, se avisa antes si hay algo que se perdería.</p>
            <button class="btn btn-primary" type="submit" onclick="return confirm('¿Generar el cuadrante? Se sustituirán los días del periodo.')">Generar</button>
        </form>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.1rem;margin:0 0 0.5rem">Generado</h2>
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Grupo</th><th>Desde</th><th>Hasta</th><th>Tramos</th></tr></thead>
            <tbody>
            @forelse ($resumen as $r)
                <tr><td data-label="Agente">Nº {{ $r->numero_interno }} {{ $r->nombre }}</td><td data-label="Grupo">{{ $r->grupo ?? '—' }}</td><td data-label="Desde">{{ \App\Support\Fechas::corta($r->desde) }}</td><td data-label="Hasta">{{ \App\Support\Fechas::corta($r->hasta) }}</td><td data-label="Tramos">{{ $r->tramos }}</td></tr>
            @empty
                <tr><td colspan="5">No hay cuadrante generado.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>

    <div class="card" style="border-color:#fca5a5"><div class="card-body">
        <h2 style="font-size:1.1rem;margin:0 0 0.5rem;color:#991b1b">Borrar cuadrante</h2>
        <form method="POST" action="{{ route('cuadrantes.eliminar') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            @csrf
            <div class="form-group"><label class="form-label">Qué</label>
                <select class="form-control" name="alcance" id="del-alcance"><option value="agente">Un agente</option><option value="grupo">Un grupo</option><option value="todo">Todo el plantel</option></select></div>
            <div class="form-group" data-del="agente"><label class="form-label">Agente</label><select class="form-control" name="policia_id">@foreach ($agentes as $a)<option value="{{ $a->id }}">Nº {{ $a->numero_interno }} {{ $a->nombre }}</option>@endforeach</select></div>
            <div class="form-group" data-del="grupo"><label class="form-label">Grupo</label><select class="form-control" name="grupo">@foreach ($grupos as $g)<option value="{{ $g['id'] }}">Grupo {{ $g['id'] }}</option>@endforeach</select></div>
            <div class="form-group"><label class="form-label">Escribe BORRAR</label><input class="form-control" name="confirmacion" required autocomplete="off"></div>
            <button class="btn btn-danger" type="submit">Borrar</button>
        </form>
        <p class="form-help">Las solicitudes no se modifican; los grupos de la ficha de cada policía se mantienen.</p>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var g = document.getElementById('gen-grupo'), fs = document.getElementById('gen-fases');
    function f() { fs.style.display = g.value ? '' : 'none'; fs.querySelectorAll('input').forEach(function (i) { i.disabled = !g.value; }); }
    g.addEventListener('change', f); f();
    var a = document.getElementById('del-alcance');
    function d() { document.querySelectorAll('[data-del]').forEach(function (el) { var on = el.getAttribute('data-del') === a.value; el.style.display = on ? '' : 'none'; el.querySelector('select').disabled = !on; }); }
    a.addEventListener('change', d); d();
})();
</script>
@endpush
