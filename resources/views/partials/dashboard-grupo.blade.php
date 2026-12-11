<div class="modulo-acciones-grupo{{ $clase ? ' modulo-acciones-grupo-'.$clase : '' }}">
    <h3 class="modulo-acciones-titulo">{{ $titulo }}</h3>
    <div class="modulo-rol-secciones">
        @foreach ($secciones as $sec)
            <section class="modulo-rol-seccion{{ $clase ? ' modulo-rol-seccion-'.$clase : '' }}" aria-label="{{ $sec['titulo'] }}">
                <h4 class="modulo-rol-subtitulo">{{ $sec['titulo'] }}</h4>
                <div class="d-flex gap-2 modulo-acciones">
                    @foreach ($sec['botones'] as $b)
                        <a href="{{ $b['href'] }}" class="btn {{ $b['clase'] }}">{{ $b['label'] }}@unless ($b['migrado']) ⏳@endunless</a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</div>
