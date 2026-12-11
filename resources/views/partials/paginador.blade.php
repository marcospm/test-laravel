{{-- Igual que renderPager del original: «1–10 de 34 · pág. 1/4», o «N resultado(s)» si cabe en una página. --}}
@if ($p->lastPage() > 1)
    <div class="pager">
        @if ($p->onFirstPage())
            <button type="button" class="btn btn-sm btn-secondary" disabled>Anterior</button>
        @else
            <a class="btn btn-sm btn-secondary" href="{{ $p->previousPageUrl() }}">Anterior</a>
        @endif
        <span class="pager-meta">{{ $p->firstItem() }}–{{ $p->lastItem() }} de {{ $p->total() }} · pág. {{ $p->currentPage() }}/{{ $p->lastPage() }}</span>
        @if ($p->hasMorePages())
            <a class="btn btn-sm btn-secondary" href="{{ $p->nextPageUrl() }}">Siguiente</a>
        @else
            <button type="button" class="btn btn-sm btn-secondary" disabled>Siguiente</button>
        @endif
    </div>
@elseif ($p->total())
    <p class="pager-meta text-muted">{{ $p->total() }} resultado(s)</p>
@endif
