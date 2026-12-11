@extends('layouts.app')

@section('title', 'Petición de '.$tipo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Petición de {{ $tipo }} · Nº {{ $agente?->numero_interno }}</h1>
    <div class="card"><div class="card-body">
        <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }} · @include('partials.estado', ['estado' => $s->estado])</p>
        <ul>@foreach (\App\Services\MaterialService::lineas($s) as $l)<li>{{ $l['cantidad'] }} × {{ $l['label'] }}{{ ! empty($l['talla']) ? ' ('.$l['talla'].')' : '' }}{{ ! empty($l['detalle']) ? ' – '.$l['detalle'] : '' }}</li>@endforeach</ul>
        @if ($s->observaciones)<p><strong>Observaciones:</strong> {{ $s->observaciones }}</p>@endif
        <p class="text-muted">Firmada por el agente{{ $s->firmado_en ? ' el '.(new DateTimeImmutable($s->firmado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') : '' }}.</p>
        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        <div class="actions d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
            @if ($s->estado === 'pendiente_aprobacion' && $responsable)
                <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'aprobar']) }}">@csrf<button class="btn btn-primary" type="submit">Aprobar</button></form>
                <details class="accion-motivo"><summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'rechazar']) }}" class="card" style="margin-top:0.5rem"><div class="card-body">@csrf
                        <textarea class="form-control" name="motivo" rows="2" required placeholder="Motivo"></textarea><button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button></div></form></details>
            @endif
            @if ($s->estado === 'pendiente_aprobacion' && ((int) $s->solicitante_id === (int) auth()->id() || auth()->user()->isAdmin()))
                <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'cancelar']) }}">@csrf<button class="btn btn-secondary" type="submit" onclick="return confirm('¿Eliminar esta petición?')">Eliminar petición</button></form>
            @endif
            @if ($s->estado === 'aprobada' && auth()->user()->isAdmin())
                <form method="POST" action="{{ route('material.accion', [$tipo, $s->id, 'cancelar']) }}">@csrf<button class="btn btn-secondary" type="submit" onclick="return confirm('¿Deshacer esta petición aprobada?')">Deshacer</button></form>
            @endif
            <a href="{{ route('material.index', $tipo) }}" class="btn btn-secondary">Volver</a>
        </div>
    </div></div>
</div>
@endsection
