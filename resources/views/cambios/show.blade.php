@extends('layouts.app')

@section('title', 'Cambio de turno · Policía Local de Sa Pobla')

@php
    use App\Support\CuadranteMensual as CM;
    use App\Support\Fechas as F;
    [$etq, $cls] = \App\Services\CambioTurnoService::ESTADOS[$s->estado] ?? [$s->estado, 'badge-secondary'];
    $lbl = fn ($t) => $t === 'libre' ? 'Libre' : CM::labelTurno($t);
    $paso2 = (bool) $s->aceptada_destinatario_en;
    $paso3 = $s->estado === 'aprobada';
@endphp

@section('content')
<div class="container">
    <h1>Cambio de turno #{{ $s->id }}</h1>
    <div class="card"><div class="card-body">
        <p><strong>Estado:</strong> <span class="badge {{ $cls }}">{{ $etq }}</span></p>
        <div class="d-flex gap-2" style="flex-wrap:wrap;margin:1rem 0">
            <div class="card" style="flex:1 1 16rem"><div class="card-body">
                <h3 style="margin:0 0 0.5rem;font-size:1rem">Nº {{ $sol?->numero_interno }} (solicitante)</h3>
                <p style="margin:0">Cede: <strong>{{ $lbl($s->turno_solicitante) }}</strong> · {{ F::conDia($s->fecha_solicitante) }}</p>
                <p style="margin:0">Recibe: <strong>{{ $lbl($s->turno_destinatario) }}</strong> · {{ F::conDia($s->fecha_destinatario) }}</p>
            </div></div>
            <div class="card" style="flex:1 1 16rem"><div class="card-body">
                <h3 style="margin:0 0 0.5rem;font-size:1rem">Nº {{ $dest?->numero_interno }} (compañero)</h3>
                <p style="margin:0">Cede: <strong>{{ $lbl($s->turno_destinatario) }}</strong> · {{ F::conDia($s->fecha_destinatario) }}</p>
                <p style="margin:0">Recibe: <strong>{{ $lbl($s->turno_solicitante) }}</strong> · {{ F::conDia($s->fecha_solicitante) }}</p>
            </div></div>
        </div>
        @if (trim((string) $s->motivo) !== '')<p><strong>Motivo:</strong> {{ $s->motivo }}</p>@endif
        <ol class="cambio-pasos" style="margin:1rem 0;padding-left:0;list-style:none;line-height:1.6">
            <li style="color:#166534">✓ Propuesta enviada</li>
            <li style="{{ $paso2 ? 'color:#166534' : '' }}">{{ $paso2 ? '✓' : '2.' }} El compañero acepta @if ($s->estado === 'pendiente_destinatario')<em>(en curso)</em>@endif</li>
            <li style="{{ $paso3 ? 'color:#166534' : '' }}">{{ $paso3 ? '✓' : '3.' }} El responsable aprueba y se aplica en el cuadrante
                @if ($s->estado === 'pendiente_aprobaciones')<em>(en curso)</em>@endif
                @if ($aprobador)<span class="text-muted"> · aprobado por Nº {{ $aprobador->numero_interno }}</span>@endif
            </li>
        </ol>
        @if ($s->motivo_rechazo)<p><strong>Motivo del rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if ($puedeAceptar || $puedeAprobar)
            <div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;padding:0.85rem 1rem;border-radius:8px;margin:1rem 0">
                <strong>Acción requerida:</strong> {{ $puedeAceptar ? 'tu compañero te propone este intercambio.' : 'el compañero ya ha aceptado; falta tu aprobación.' }}
            </div>
        @endif

        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($puedeAceptar)
                <form method="POST" action="{{ route('cambios.aceptar', $s->id) }}" onsubmit="return confirm('¿Aceptar el intercambio?')">@csrf<button class="btn btn-primary" type="submit">Aceptar</button></form>
            @endif
            @if ($puedeAprobar)
                <form method="POST" action="{{ route('cambios.aprobar', $s->id) }}" onsubmit="return confirm('¿Aprobar el cambio? Se aplicará en el cuadrante.')">@csrf<button class="btn btn-primary" type="submit">Aprobar y aplicar</button></form>
            @endif
            @if ($puedeRechazar)
                <details class="accion-motivo">
                    <summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route('cambios.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="motivo-rechazo">Motivo del rechazo</label>
                        <textarea class="form-control" id="motivo-rechazo" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
                    </div></form>
                </details>
            @endif
            @if ($puedeCancelar)
                <form method="POST" action="{{ route('cambios.cancelar', $s->id) }}"
                      onsubmit="return confirm(@js($s->estado === 'aprobada' ? '¿Deshacer el cambio? El cuadrante volverá a como estaba.' : '¿Eliminar esta solicitud?'))">
                    @csrf<button class="btn btn-secondary" type="submit">{{ $s->estado === 'aprobada' ? 'Deshacer cambio' : 'Eliminar solicitud' }}</button>
                </form>
            @endif
            <a href="{{ route('cambios.index') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div></div>
</div>
@endsection
