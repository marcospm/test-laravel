<details class="accion-motivo">
    <summary class="btn btn-secondary">Asignar por urgencia</summary>
    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'asignar']) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
        @csrf
        <input type="hidden" name="manual" value="1">
        @isset($hidden){!! $hidden !!}@endisset
        <p class="text-muted" style="margin-top:0">Para un agente que no se ha apuntado, sin seguir el orden de prioridad.</p>
        <label class="form-label" for="urg-agente">Agente</label>
        <select class="form-control" id="urg-agente" name="policia_id" required>
            <option value="">— Elige agente —</option>
            @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected(old('policia_id') == $a->id)>Nº {{ $a->numero_interno }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach
        </select>
        <label class="d-flex gap-2" style="align-items:center;margin:0.5rem 0"><input type="checkbox" name="forzar" value="1"> Asignar igualmente aunque no cumpla jornada/descanso o no queden plazas</label>
        <button class="btn btn-primary" type="submit" onclick="return confirm('¿Asignar por urgencia?')">Asignar</button>
    </div></form>
</details>
