@extends('layouts.app')

@php
    $titulo = ['nueva' => 'Comunicar prolongación', 'asignar' => 'Asignar prolongación', 'editar' => 'Editar prolongación'][$modo];
    $accion = ['nueva' => route('prolongacion.store'), 'asignar' => route('prolongacion.asignar'), 'editar' => $s ? route('prolongacion.update', $s->id) : ''][$modo];
    $min = $s ? (int) $s->minutos : null;
@endphp

@section('title', $titulo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>{{ $titulo }}</h1>
    @if ($modo === 'nueva')
        <p class="text-muted">Se comunica cuando el turno ya se ha hecho, dentro de las {{ app(\App\Support\Reglas::class)->prolongacion()['maxHorasPlazoSolicitud'] }} horas siguientes a su fin (la cifra se cambia en Configuraciones). Queda pendiente hasta que la apruebe tu responsable. Tú no puedes aprobar la tuya.</p>
    @endif
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $accion }}">
            @csrf
            @if ($modo === 'asignar')
                <div class="form-group">
                    <label class="form-label" for="p-agente">Agente</label>
                    <select class="form-control" id="p-agente" name="policia_id" required>
                        <option value="">— Elige agente —</option>
                        @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected(old('policia_id') == $a->id)>Nº {{ $a->numero_interno }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="form-group">
                <label class="form-label" for="p-fecha">Fecha del turno prolongado</label>
                <input class="form-control" type="date" id="p-fecha" name="fecha" required @if ($modo === 'nueva') max="{{ $hoy }}" @endif value="{{ old('fecha', $s ? substr($s->fecha, 0, 10) : '') }}">
            </div>
            <div class="form-group">
                <label class="form-label" for="p-turno">Turno</label>
                <select class="form-control" id="p-turno" name="turno" required data-old="{{ old('turno', $s->turno ?? '') }}">
                    <option value="dia" @selected(old('turno', $s->turno ?? '') === 'dia')>Día (06:00–18:00)</option>
                    <option value="noche" @selected(old('turno', $s->turno ?? '') === 'noche')>Noche (18:00–06:00)</option>
                </select>
                <p class="form-help" id="p-turno-msg"></p>
            </div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group" style="max-width:9rem">
                    <label class="form-label" for="p-horas">Horas</label>
                    <input class="form-control" type="number" min="0" max="16" step="1" id="p-horas" name="horas" value="{{ old('horas', $min !== null ? intdiv($min, 60) : '') }}">
                </div>
                <div class="form-group" style="max-width:9rem">
                    <label class="form-label" for="p-min">Minutos</label>
                    <input class="form-control" type="number" min="0" max="59" step="1" id="p-min" name="minutos" value="{{ old('minutos', $min !== null ? $min % 60 : '') }}">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="p-motivo">Motivo</label>
                <textarea class="form-control" id="p-motivo" name="motivo" rows="2" required minlength="5">{{ old('motivo', $s->motivo ?? '') }}</textarea>
            </div>
            @if ($modo !== 'nueva')
                <label class="d-flex gap-2" style="align-items:center;margin-bottom:1rem">
                    <input type="checkbox" name="cuenta_para_prioridad" value="1" @checked(old('cuenta_para_prioridad', $s ? $s->cuenta_para_prioridad !== false : true))>
                    Cuenta para la prioridad de horas extra
                </label>
            @endif
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Guardar</button>
                <a href="{{ $s ? route('prolongacion.show', $s->id) : route('prolongacion.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var f = document.getElementById('p-fecha'), sel = document.getElementById('p-turno'), msg = document.getElementById('p-turno-msg'), ag = document.getElementById('p-agente');
    function cargar() {
        if (!f.value || (ag && !ag.value)) return;
        fetch(@json(route('prolongacion.turnos')) + '?fecha=' + encodeURIComponent(f.value) + (ag ? '&policia=' + encodeURIComponent(ag.value) : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (i) {
                msg.textContent = i.turnos.length ? 'Turno en cuadrante: ' + i.turnos.map(function (t) { return t.label; }).join(', ') : 'Sin turno de trabajo en el cuadrante ese día.';
                msg.className = i.turnos.length ? 'form-help' : 'form-help turno-hint-warning';
                if (i.turnos.length === 1) sel.value = i.turnos[0].value;
            });
    }
    f.addEventListener('change', cargar); if (ag) ag.addEventListener('change', cargar); cargar();
})();
</script>
@endpush
