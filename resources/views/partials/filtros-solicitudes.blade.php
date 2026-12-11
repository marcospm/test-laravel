<form method="GET" class="card mb-3"><div class="card-body">
    <div class="balance-toolbar">
        <div class="balance-toolbar-field">
            <label class="form-label" for="flt-estado">Estado</label>
            <select class="form-control" id="flt-estado" name="estado" onchange="this.form.submit()">
                <option value="all" @selected($q['estado'] === 'all')>Todos</option>
                @foreach (\App\Support\Ausencias::ESTADOS as $valor => [$etq])
                    <option value="{{ $valor }}" @selected($q['estado'] === $valor)>{{ $etq }}</option>
                @endforeach
            </select>
        </div>
        <div class="balance-toolbar-field">
            <label class="form-label" for="flt-desde">Desde</label>
            <input class="form-control" type="date" id="flt-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()">
        </div>
        <div class="balance-toolbar-field">
            <label class="form-label" for="flt-hasta">Hasta</label>
            <input class="form-control" type="date" id="flt-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()">
        </div>
        @isset($agentesFiltro)
            <div class="balance-toolbar-field">
                <label class="form-label" for="flt-agente">Agente</label>
                <select class="form-control" id="flt-agente" name="agente" onchange="this.form.submit()">
                    <option value="all" @selected(($q['agente'] ?? 'all') === 'all')>Todos</option>
                    @foreach ($agentesFiltro as $a)<option value="{{ $a->id }}" @selected((string) ($q['agente'] ?? '') === (string) $a->id)>{{ $a->numero_interno ?: ($a->username ?: '#'.$a->id) }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach
                </select>
            </div>
        @endisset
        <div class="balance-toolbar-field balance-toolbar-search">
            <label class="form-label" for="flt-texto">Buscar</label>
            <input class="form-control" type="search" id="flt-texto" name="texto" value="{{ $q['texto'] }}" placeholder="{{ $placeholder ?? 'Nº agente, motivo…' }}">
        </div>
    </div>
</div></form>
