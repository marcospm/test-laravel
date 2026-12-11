@extends('layouts.app')

@section('title', $cfg['corto'].' · Policía Local de Sa Pobla')

@php
    $resuelta = in_array($s->estado, ['aprobada', 'rechazada', 'cancelada'], true);
    $aprobada = $s->estado === 'aprobada';
    $rango = $cfg['modo'] === 'rango';
    $ruta = $cfg['ruta'];
@endphp

@section('content')
<div class="container">
    <h1>{{ $cfg['corto'] }} · {{ $agente?->numero_interno ?: '—' }}</h1>
    <div class="card"><div class="card-body">
        @if ($rango)
            <p><strong>Desde:</strong> {{ \App\Support\Fechas::conDia($s->fecha_inicio) }}</p>
            <p><strong>Hasta:</strong> {{ \App\Support\Fechas::conDia($s->fecha_fin) }}</p>
        @else
            <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }}</p>
            <p><strong>Turno:</strong> {{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</p>
        @endif
        @if (isset($s->dias_bloque) && $s->dias_bloque)<p><strong>Servicios:</strong> {{ $s->dias_bloque }}</p>@endif
        @if (trim((string) ($s->motivo ?? '')) !== '')<p><strong>Motivo:</strong> {{ $s->motivo }}</p>@endif
        @if (!empty($prioridad))
            <p class="text-muted">Prioridad por antigüedad en este periodo: {{ $prioridad['rank'] }}.º de {{ $prioridad['total'] }}
                (máximo {{ $prioridad['max'] }} a la vez){{ $prioridad['entra'] ? '' : ' · fuera del cupo' }}.</p>
        @endif
        <p><strong>Estado:</strong> @include('partials.estado', ['estado' => $s->estado])</p>
        <ol class="cambio-pasos" style="margin:1rem 0;padding-left:0;list-style:none;line-height:1.6">
            @if ($cfg['flujoAprobacion'] ?? false)
                <li style="color:#166534">✓ Solicitud enviada</li>
                <li style="{{ $aprobada ? 'color:#166534' : '' }}">
                    {{ $aprobada ? '✓' : '2.' }} El responsable aprueba y se aplica en el cuadrante
                    @if ($s->estado === 'pendiente_aprobacion') <em>(en curso)</em> @endif
                </li>
            @else
                <li style="color:#166534">✓ Solicitud registrada</li>
                <li style="{{ $resuelta ? 'color:#166534' : '' }}">
                    {{ $resuelta ? '✓' : '2.' }} El responsable (o supervisor) revisa y decide
                    @if ($s->estado === 'pendiente_aprobacion') <em>(en curso)</em> @endif
                </li>
                <li style="{{ $aprobada ? 'color:#166534' : '' }}">{{ $aprobada ? '✓' : '3.' }} {{ $cfg['aplicada'] }}</li>
            @endif
        </ol>
        @if ($s->estado === 'pendiente_aprobacion' && !$puedeAprobar)
            <p class="text-muted">Tu solicitud está pendiente de revisión por el responsable.</p>
        @endif
        @if ($puedeAprobar)
            <div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;padding:0.85rem 1rem;border-radius:8px;margin:1rem 0">
                <strong>Acción requerida:</strong> esta solicitud está pendiente y puedes aprobarla o rechazarla.
            </div>
        @endif
        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if (!empty($s->motivo_cancelacion))<p><strong>Motivo cancelación:</strong> {{ $s->motivo_cancelacion }}</p>@endif
        @if ($avisos)
            <div class="alert alert-warning">
                <strong>Antes de aprobar</strong>
                <ul style="margin:0.35rem 0 0 1rem">@foreach ($avisos as $a)<li>{{ $a }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($puedeAprobar)
                <form method="POST" action="{{ route($ruta.'.aprobar', $s->id) }}"
                      onsubmit="return confirm(@js($avisos ? $cfg['confirmarAprobar']."\n\nAvisos:\n- ".implode("\n- ", $avisos) : $cfg['confirmarAprobar']))">
                    @csrf
                    <button class="btn btn-primary" type="submit">{{ ($cfg['flujoAprobacion'] ?? false) ? 'Aprobar y aplicar' : 'Aprobar' }}</button>
                </form>
                <details class="accion-motivo">
                    <summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route($ruta.'.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="motivo-rechazo">Motivo del rechazo</label>
                        <textarea class="form-control" id="motivo-rechazo" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
                    </div></form>
                </details>
            @endif
            @if ($puedeEditar)
                <a href="{{ route($ruta.'.edit', $s->id) }}" class="btn btn-secondary">Editar</a>
                @if (!empty($cfg['eliminar']))
                    <form method="POST" action="{{ route($ruta.'.destroy', $s->id) }}" onsubmit="return confirm('¿Eliminar esta solicitud? No se puede deshacer.')">
                        @csrf
                        <button class="btn btn-danger" type="submit">Eliminar</button>
                    </form>
                @endif
            @endif
            @if ($puedeCancelar)
                <details class="accion-motivo">
                    <summary class="btn btn-secondary">{{ $aprobada ? 'Deshacer' : 'Eliminar solicitud' }}</summary>
                    <form method="POST" action="{{ route($ruta.'.cancelar', $s->id) }}" class="card" style="margin-top:0.5rem"
                          onsubmit="return confirm(@js($aprobada ? $cfg['confirmarCancelarAprobada'] : '¿Eliminar esta solicitud?'))"><div class="card-body">
                        @csrf
                        <label class="form-label" for="motivo-cancelacion">Motivo de la cancelación</label>
                        <textarea class="form-control" id="motivo-cancelacion" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-secondary" type="submit" style="margin-top:0.5rem">Confirmar cancelación</button>
                    </div></form>
                </details>
            @endif
            <a href="{{ route($ruta.'.index') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div></div>
</div>
@endsection
