@php $sel = isset($seleccion) ? $seleccion : array_map('intval', (array) $leer($ruta, [])); $campoL = 'l['.str_replace('.', '_', $ruta).'][]'; @endphp
<div class="form-group">
    <label class="form-label">{{ $label }} <small class="text-muted">({{ count(array_intersect($sel, $lista->pluck('id')->map(fn ($i) => (int) $i)->all())) }} marcados)</small></label>
    <input type="search" class="form-control cfg-list-filter" placeholder="Buscar agente" autocomplete="off" aria-label="Buscar en {{ mb_strtolower($label) }}">
    <div class="cfg-people-list">
        @foreach ($lista as $p)
            <label><input type="checkbox" name="{{ $campoL }}" value="{{ $p->id }}" @checked(in_array((int) $p->id, $sel, true))>
                <span>{{ $p->numero_interno ?: ($p->username ?: '#'.$p->id) }}{{ $p->nombre ? ' · '.$p->nombre : '' }}{{ $extra ? $extra($p) : '' }}</span></label>
        @endforeach
    </div>
</div>
