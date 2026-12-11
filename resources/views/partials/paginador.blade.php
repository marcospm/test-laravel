@if ($p->lastPage() > 1)
    <nav class="d-flex gap-2" style="justify-content:center;align-items:center;margin-top:1rem" aria-label="Páginas">
        @if ($p->onFirstPage())
            <span class="btn btn-sm btn-secondary" style="opacity:.5">← Anterior</span>
        @else
            <a class="btn btn-sm btn-secondary" href="{{ $p->previousPageUrl() }}">← Anterior</a>
        @endif
        <span class="text-muted">Página {{ $p->currentPage() }} de {{ $p->lastPage() }} · {{ $p->total() }} en total</span>
        @if ($p->hasMorePages())
            <a class="btn btn-sm btn-secondary" href="{{ $p->nextPageUrl() }}">Siguiente →</a>
        @else
            <span class="btn btn-sm btn-secondary" style="opacity:.5">Siguiente →</span>
        @endif
    </nav>
@endif
