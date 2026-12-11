@if (!empty($vista['ultimaActualizacion']))
    <p class="cuadrante-actualizado text-muted">
        Última actualización:
        {{ \Illuminate\Support\Carbon::parse($vista['ultimaActualizacion'])->timezone(config('cuadrante.timezone'))->format('d/m/Y H:i') }}
    </p>
@endif
