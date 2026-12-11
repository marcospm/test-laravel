@extends('layouts.app')

@section('title', 'Coberturas · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Coberturas {{ $anio }} · Nº {{ $p->numero_interno }} {{ $p->nombre }}</h1>
    <div class="card mb-4"><div class="card-body">
        <p style="margin:0"><strong>Total que cuenta:</strong> @include('turnos-extra._horas', ['st' => $st])</p>
        @if ($st['prolSin'] || $st['espSin'])<p class="text-muted" style="margin:0.4rem 0 0">No cuentan: prolongaciones {{ \App\Support\Prioridad::formatoHoras($st['prolSin']) }} h · específicos {{ \App\Support\Prioridad::formatoHoras($st['espSin']) }} h</p>@endif
    </div></div>
    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Tipo</th><th>Detalle</th><th>Horas</th></tr></thead>
            <tbody>
            @forelse ($filas as $f)
                <tr>
                    <td data-label="Fecha">{{ \App\Support\Fechas::conDia($f['fecha']) }}</td>
                    <td data-label="Tipo">@if ($f['url'])<a href="{{ $f['url'] }}">{{ $f['tipo'] }}</a>@else{{ $f['tipo'] }}@endif</td>
                    <td data-label="Detalle">{{ $f['detalle'] }}</td>
                    <td data-label="Horas">{{ \App\Support\Prioridad::formatoHoras($f['horas']) }} h @unless ($f['cuenta'])<span class="badge badge-secondary">No cuenta</span>@endunless</td>
                </tr>
            @empty
                <tr><td colspan="4">Sin coberturas este año.</td></tr>
            @endforelse
            </tbody>
        </table>
        <a href="{{ route('prioridad.index', ['anio' => $anio]) }}" class="btn btn-secondary">Volver</a>
    </div></div>
</div>
@endsection
