@php
    $f = fn ($h) => \App\Support\Prioridad::formatoHoras($h);
    $det = 'extra '.$f($st['extra']).' · mun '.$f($st['mun']).($st['prol'] ? ' · prol '.$f($st['prol']) : '').($st['esp'] ? ' · esp '.$f($st['esp']) : '');
@endphp
{{ $f($st['total']) }} h <small class="text-muted">({{ $det }})</small>
