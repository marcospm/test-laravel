@php $f = fn ($h) => \App\Support\Prioridad::formatoHoras($h); @endphp
<strong>{{ $f($st['total']) }} h</strong>
<div class="extra-prioridad-detalle">extra {{ $f($st['extra']) }} h · otro mun. {{ $f($st['mun']) }} h · prol. {{ $f($st['prol']) }} h · esp. {{ $f($st['esp']) }} h</div>
