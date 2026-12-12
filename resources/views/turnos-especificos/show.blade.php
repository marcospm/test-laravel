@extends('layouts.app')

@section('title', 'Turno específico · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Turno específico · Nº {{ $agente?->numero_interno ?: '—' }}</h1>
    <div class="card"><div class="card-body">
        <p><strong>Especialidad:</strong> {{ $esp }}</p>
        <p><strong>Fecha:</strong> {{ \App\Support\Fechas::conDia($s->fecha) }}</p>
        <p><strong>Duración:</strong> {{ \App\Services\ProlongacionService::duracion((int) $s->minutos) }}</p>
        @if ($s->motivo)<p><strong>Detalle:</strong> {{ $s->motivo }}</p>@endif
        <p><strong>Origen:</strong> {{ $s->origen === 'asignacion' ? 'Asignado por Nº '.($creador?->numero_interno ?: '—') : 'Reportado por el agente' }}</p>
        <p><strong>Cuenta para horas extra:</strong> {{ $s->cuenta_para_prioridad === false ? 'No' : 'Sí' }}{{ $s->cuenta_para_prioridad === false && ($s->motivo_no_prioridad ?? null) ? ' · '.$s->motivo_no_prioridad : '' }}</p>
        <p><strong>Estado:</strong> @include('partials.estado', ['estado' => $s->estado])</p>
        @if ($s->estado === 'pendiente_aprobacion' && ! $puedeAprobar)
            <p class="text-muted">Pendiente de que la apruebe tu responsable. Tú no puedes aprobar la tuya.</p>
        @endif
        @if ($s->motivo_rechazo)<p><strong>Motivo rechazo:</strong> {{ $s->motivo_rechazo }}</p>@endif
        @if ($s->motivo_cancelacion)<p><strong>Motivo cancelación:</strong> {{ $s->motivo_cancelacion }}</p>@endif

        <div class="actions d-flex gap-2" style="margin-top:1rem;flex-wrap:wrap;align-items:flex-start">
            @if ($puedeAprobar)
                <details class="accion-motivo" open>
                    <summary class="btn btn-primary">Aprobar</summary>
                    <form method="POST" action="{{ route('turnos-especificos.aprobar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="cuenta_para_prioridad" value="1" checked onchange="this.form.querySelector('.mnp').style.display = this.checked ? 'none' : ''"> Cuenta para horas extra</label>
                        <div class="mnp" style="display:none;margin-top:0.5rem"><label class="form-label">Motivo por el que no cuenta</label><input class="form-control" name="motivo_no_prioridad" maxlength="500"></div>
                        <button class="btn btn-primary" type="submit" style="margin-top:0.5rem">Confirmar aprobación</button>
                    </div></form>
                </details>
                <details class="accion-motivo">
                    <summary class="btn btn-danger">Rechazar</summary>
                    <form method="POST" action="{{ route('turnos-especificos.rechazar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="m-rech">Motivo del rechazo</label>
                        <textarea class="form-control" id="m-rech" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-danger" type="submit" style="margin-top:0.5rem">Confirmar rechazo</button>
                    </div></form>
                </details>
            @endif
            @if ($puedeEditar)<a href="{{ route('turnos-especificos.edit', $s->id) }}" class="btn btn-secondary">Editar</a>@endif
            @if ($puedeCancelar)
                <details class="accion-motivo">
                    <summary class="btn btn-secondary">{{ $s->estado === 'aprobada' ? 'Deshacer' : 'Eliminar solicitud' }}</summary>
                    <form method="POST" action="{{ route('turnos-especificos.cancelar', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">
                        @csrf
                        <label class="form-label" for="m-canc">Motivo de la cancelación</label>
                        <textarea class="form-control" id="m-canc" name="motivo" rows="2" required></textarea>
                        <button class="btn btn-secondary" type="submit" style="margin-top:0.5rem">Confirmar cancelación</button>
                    </div></form>
                </details>
            @endif
            <a href="{{ route('turnos-especificos.index') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div></div>
</div>
@endsection
