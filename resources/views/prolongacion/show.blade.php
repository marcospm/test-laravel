@extends('layouts.app')

@section('title', 'Prolongación · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Prolongación · Nº {{ $agente?->numero_interno ?: '—' }}</h1>
    <div class="card"><div class="card-body">
        <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }} · {{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</p>
        <p><strong>Duración:</strong> {{ \App\Services\ProlongacionService::duracion((int) $s->minutos) }}</p>
        <p><strong>Motivo:</strong> {{ $s->motivo }}</p>
        <p><strong>Origen:</strong> {{ $s->origen === 'asignacion' ? 'Asignada por Nº '.($creador?->numero_interno ?: '—') : 'Comunicada por el agente' }}</p>
        <p><strong>Cuenta para horas extra:</strong> {{ $s->cuenta_para_prioridad === false ? 'No' : 'Sí' }}</p>
        <p><strong>Estado:</strong> @include('partials.estado', ['estado' => $s->estado])</p>
        @if ($s->estado === 'pendiente_aprobacion' && ! $puedeAprobar)
            <p class="text-muted">Pendiente de que la apruebe tu responsable. Tú no puedes aprobar la tuya.</p>
        @endif
        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if ($s->motivo_cancelacion)<p><strong>Motivo cancelación:</strong> {{ $s->motivo_cancelacion }}</p>@endif

        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($puedeAprobar)
                <form method="POST" action="{{ route('prolongacion.aprobar', $s->id) }}" class="d-flex gap-2" style="align-items:center;flex-wrap:wrap">
                    @csrf
                    <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="cuenta_para_prioridad" value="1" checked> Cuenta para horas extra</label>
                    <button class="btn btn-primary" type="submit">Aprobar</button>
                </form>
                <details class="accion-motivo">
                    <summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route('prolongacion.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="m-rech">Motivo del rechazo</label>
                        <textarea class="form-control" id="m-rech" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
                    </div></form>
                </details>
            @endif
            @if ($puedeEditar)<a href="{{ route('prolongacion.edit', $s->id) }}" class="btn btn-secondary">Editar</a>@endif
            @if ($puedeCancelar)
                <details class="accion-motivo">
                    <summary class="btn btn-secondary">{{ $s->estado === 'aprobada' ? 'Deshacer' : 'Eliminar solicitud' }}</summary>
                    <form method="POST" action="{{ route('prolongacion.cancelar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="m-canc">Motivo de la cancelación</label>
                        <textarea class="form-control" id="m-canc" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-secondary" type="submit" style="margin-top:0.5rem">Confirmar cancelación</button>
                    </div></form>
                </details>
            @endif
            <a href="{{ route('prolongacion.index') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div></div>
</div>
@endsection
