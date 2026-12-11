<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Distribución de grupos</title>
<style>
@page { size: A4 portrait; margin: 12mm; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #fff; color: #111; font-family: Arial, Helvetica, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.print-sheet { width: 130mm; max-width: 100%; margin: 0 auto; padding: 8mm 0; }
th { border: 1px solid #bbb; padding: 6px 8px; background: #e8eef4; font-weight: 700; text-align: left; font-size: 11px; }
td { border: 1px solid #bbb; padding: 5px 8px; font-size: 11px; vertical-align: top; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.print-block { margin: 0 0 10px; break-inside: avoid; }
h2 { margin: 0 0 4px; font-size: 13px; color: #1a3a5c; text-align: center; }
h2 span { font-weight: 400; color: #555; }
.no-print { text-align: center; margin: 1rem 0; }
@media print { .no-print { display: none; } }
</style>
</head>
<body>
<div class="print-sheet">
    <div class="no-print"><button onclick="window.print()">Imprimir / guardar PDF</button></div>
    <div style="font-size:11px;color:#444;margin:0 0 12px;text-align:center">Policía Local Sa Pobla · Generado el {{ \App\Support\Fechas::corta(\App\Support\Fechas::hoy()) }} · {{ $total }} agentes en plantel</div>
    @foreach ($porGrupo->all() + ($sinGrupo->isNotEmpty() ? ['Sin grupo' => $sinGrupo] : []) as $g => $agentes)
        <section class="print-block">
            <h2>{{ is_numeric($g) ? 'Grupo '.$g : $g }}<span> · {{ count($agentes) }} agente{{ count($agentes) === 1 ? '' : 's' }}</span></h2>
            <table><thead><tr><th style="width:18%">Nº interno</th><th>Nombre</th><th style="width:22%">Categoría</th></tr></thead>
                <tbody>@foreach ($agentes as $p)<tr><td>{{ $p->numero_interno ?: '—' }}</td><td>{{ $p->nombre ?: ($p->username ?: '—') }}</td><td>{{ $p->categoria ?: '—' }}</td></tr>@endforeach</tbody></table>
        </section>
    @endforeach
    @if (! $total)<p style="text-align:center">No hay agentes activos para mostrar.</p>@endif
</div>
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
</body>
</html>
