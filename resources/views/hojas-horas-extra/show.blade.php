@extends('layouts.app')

@php
    $H = \App\Services\HojaHorasExtraService::class;
    $c = fn ($on) => '<span class="hx-casilla">'.($on ? 'X' : '&nbsp;').'</span>';
    $archivo = 'hores-extres_'.preg_replace('/[^\w.-]+/', '_', (string) ($d['cpIntern'] ?? $h->policia_id)).'_'.substr($h->fecha, 0, 10).'.pdf';
@endphp

@section('title', 'Hoja de horas extra · Policía Local de Sa Pobla')

@section('content')
<style>
    .hx { color:#111; font-family:Arial,Helvetica,sans-serif; background:#fff; max-width:186mm; margin:0 auto; padding:8px; }
    .hx table { width:100%; border-collapse:collapse; }
    .hx td, .hx .c { border:1px solid #111; padding:3px 5px; font-size:10px; vertical-align:top; }
    .hx .th { font-weight:700; background:#f4f4f4; }
    .hx-casilla { display:inline-block; width:12px; height:12px; border:1px solid #111; text-align:center; line-height:10px; font-size:9px; font-weight:700; vertical-align:-1px; }
    @media print { body * { visibility:hidden; } #hx-hoja, #hx-hoja * { visibility:visible; } #hx-hoja { position:absolute; left:0; top:0; } }
</style>
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="flex-wrap:wrap;gap:0.5rem">
        <div><h1 style="margin:0">Hoja de horas extra · Nº {{ $agente?->numero_interno }}</h1>@include('hojas-horas-extra._estado', ['estado' => $h->estado])</div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <button class="btn btn-secondary" type="button" onclick="window.print()">Imprimir</button>
            <button class="btn btn-primary" type="button" id="hx-pdf">Descargar PDF</button>
            @if ($gestor && $h->estado === 'enviada')
                <form method="POST" action="{{ route('hojas.procesar', $h->id) }}">@csrf<button class="btn btn-secondary" type="submit">Marcar procesada</button></form>
            @endif
            @if ((int) $h->policia_id === (int) auth()->id())<a class="btn btn-secondary" href="{{ route('hojas.form', [$h->origen, $h->referencia_id]) }}">Corregir</a>@endif
            <a class="btn btn-secondary" href="{{ $gestor && (int) $h->policia_id !== (int) auth()->id() ? route('hojas.pendientes') : route('hojas.index') }}">Volver</a>
        </div>
    </div>
    <div style="overflow-x:auto"><div class="hx" id="hx-hoja">
        <div style="text-align:center;font-weight:700;font-size:11px">Ajuntament de Sa Pobla</div>
        <div style="text-align:center;font-weight:700;font-size:12px;border:1px solid #111;padding:4px;margin:6px 0 8px">RELACIÓ D'HORES EXTRES TREBALLADORS DEL COS DE LA POLICIA LOCAL</div>
        <table style="margin-bottom:6px">
            <tr><td style="width:33%">ANY: <strong>{{ $d['any'] ?? '' }}</strong></td><td style="width:33%">MES: <strong>{{ $d['mes'] ?? '' }}</strong></td><td>DIA: <strong>{{ $d['dia'] ?? '' }}</strong></td></tr>
            <tr><td colspan="3">NOM I LLINATGES: <strong>{{ $d['nombre'] ?? '' }}</strong></td></tr>
            <tr><td colspan="2">CP INTERN SA POBLA: <strong>{{ $d['cpIntern'] ?? '' }}</strong></td><td>CATEGORIA: <strong>{{ $d['categoria'] ?? '' }}</strong></td></tr>
        </table>
        <div class="c th">DIA DE REALITZACIÓ DE SERVEI:</div>
        <table style="margin-bottom:6px"><tr>
            @foreach ($H::DIAS as $k => [, $pdf])<td style="text-align:center;width:14%"><div style="font-size:8px;font-weight:700">{{ $pdf }}</div><div style="font-size:14px">{!! $c(! empty($d['dias'][$k])) !!}</div></td>@endforeach
        </tr></table>
        <div class="c th">MOTIU REALITZACIÓ HORES I TASQUES REALITZADES:</div>
        <div class="c" style="min-height:64px;white-space:pre-wrap">{{ $d['motivoTareas'] ?? '' }}</div>
        <div class="c" style="margin-top:-1px">TOTAL HORES REALITZADES: <strong>{{ $d['totalHores'] ?? '' }}</strong></div>
        <div class="c">TIPUS D'HORES:&nbsp;&nbsp; @foreach ($H::TIPOS_HORAS as $k => [, $pdf]){{ $pdf }} {!! $c(($d['tipusHores'] ?? '') === $k) !!}&nbsp;&nbsp;&nbsp;@endforeach</div>
        <table style="margin-top:-1px"><tr>
            <td style="width:42%"><div style="font-weight:700;margin-bottom:4px">TIPUS DE COMPENSACIÓ</div>@foreach ($H::TIPOS_COMP as $k => [, $pdf]){{ $pdf }} {!! $c(($d['tipusCompensacio'] ?? '') === $k) !!}&nbsp;&nbsp;&nbsp;@endforeach</td>
            <td><div style="font-weight:700;margin-bottom:4px">MARCAR LA OPCIÓ:</div>
                @foreach (collect($H::OPCIONES)->groupBy(fn ($o) => $o[1], true) as $g => $ops)
                    <div style="margin:0 0 4px"><div style="font-weight:700;font-size:9px">{{ $g }}:</div>
                    @foreach ($ops as $k => $o)<div style="font-size:9px;line-height:1.35">{!! $c(($d['opcio'] ?? '') === $k) !!} {{ $o[3] }}</div>@endforeach</div>
                @endforeach
            </td>
        </tr></table>
        <div class="c th" style="border-top:0">RELLENAR PEL SOTINSPECTOR</div>
        <table><tr><td style="width:33%">HORES REALS</td><td style="width:33%">HORES A COBRAR</td><td>TOTAL A PAGAR</td></tr><tr><td style="height:28px"></td><td></td><td></td></tr></table>
        <table style="margin-top:-1px"><tr>
            @foreach (['SIGNATURA INTERESSAT', 'SIGNATURA SOTINSPECTOR', 'SIGNATURA REGIDOR'] as $t)
                <td style="width:33%;height:78px"><div style="font-size:8px;font-weight:700">{{ $t }}</div>
                    <div style="min-height:36px;padding-top:8px">{{ $loop->first ? ($d['signatura'] ?? '') : '' }}</div>
                    <div style="font-size:9px">DATA: {{ $loop->first && ! empty($d['dataSignatura']) ? \App\Support\Fechas::corta($d['dataSignatura']) : '' }}</div></td>
            @endforeach
        </tr></table>
        <div style="text-align:center;font-size:8px;margin-top:8px;line-height:1.35">AJUNTAMENT DE SA POBLA<br>Plaça Constitució, 1 · 07420 Sa Pobla (Illes Balears) · C.I.F. P-0704400-A · Tel. 971 540 050 · Fax. 971 862 131<br>www.sapobla.cat · sepobla.eadministracio.cat</div>
    </div></div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" defer></script>
<script>
document.getElementById('hx-pdf').addEventListener('click', function () {
    if (typeof window.html2pdf !== 'function') { window.print(); return; }
    var b = this; b.disabled = true;
    window.html2pdf().set({ margin: [8, 8, 8, 8], filename: @json($archivo), image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2, backgroundColor: '#ffffff' }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' } })
        .from(document.getElementById('hx-hoja')).save().then(function () { b.disabled = false; }, function () { b.disabled = false; window.print(); });
});
// Desde la lista: «Imprimir» abre el diálogo y «PDF» lo descarga directamente.
window.addEventListener('load', function () {
    var q = new URLSearchParams(location.search);
    if (q.has('imprimir')) setTimeout(function () { window.print(); }, 300);
    else if (q.has('pdf')) setTimeout(function () { document.getElementById('hx-pdf').click(); }, 300);
});
</script>
@endpush
