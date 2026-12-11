<form method="GET" action="{{ route('cuadrante') }}" class="cuadrante-mes-selector no-print">
    <label class="form-label" for="cuadrante-mes">Mes</label>
    <select id="cuadrante-mes" name="mes" class="form-control" onchange="this.form.submit()">
        @foreach ($opcionesMes as $valor => $etiqueta)
            <option value="{{ $valor }}" @selected($valor === $vista['mes'])>{{ $etiqueta }}</option>
        @endforeach
    </select>
    @if ($soloMio)
        <input type="hidden" name="mine" value="1">
    @endif
    <noscript><button type="submit" class="btn btn-secondary">Ver</button></noscript>
</form>
