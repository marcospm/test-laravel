@extends('layouts.app')

@php $H = \App\Services\HojaHorasExtraService::class; $v = fn ($k) => old("d.$k", $d[$k] ?? ''); @endphp

@section('title', 'Hoja de horas extra · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>Hoja de horas extra</h1>
    <p class="text-muted">{{ $a['municipio'] }} · {{ \App\Support\Fechas::conDia($a['fecha']) }} · {{ $a['hora_inicio'] ? $a['hora_inicio'].'–'.$a['hora_fin'] : \App\Support\CuadranteMensual::labelTurno($a['turno']) }}
        @if ($h) · @include('hojas-horas-extra._estado', ['estado' => $h->estado])@endif</p>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('hojas.guardar', [$a['origen'], $a['referencia_id']]) }}">
            @csrf
            <p class="form-help">Ningún campo es obligatorio. Puedes guardarla a medias y enviarla cuando quieras (también volver a enviarla corregida). La parte del sotinspector queda en blanco.</p>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group" style="max-width:7rem"><label class="form-label">Año</label><input class="form-control" name="d[any]" maxlength="4" value="{{ $v('any') }}"></div>
                <div class="form-group" style="max-width:5rem"><label class="form-label">Mes</label><input class="form-control" name="d[mes]" maxlength="2" value="{{ $v('mes') }}"></div>
                <div class="form-group" style="max-width:5rem"><label class="form-label">Día</label><input class="form-control" name="d[dia]" maxlength="2" value="{{ $v('dia') }}"></div>
            </div>
            <div class="form-group"><label class="form-label">Nombre y apellidos</label><input class="form-control" name="d[nombre]" maxlength="160" value="{{ $v('nombre') }}"></div>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group"><label class="form-label">Nº interno</label><input class="form-control" name="d[cpIntern]" maxlength="40" value="{{ $v('cpIntern') }}"></div>
                <div class="form-group"><label class="form-label">Categoría</label><input class="form-control" name="d[categoria]" maxlength="80" value="{{ $v('categoria') }}"></div>
            </div>
            <fieldset class="form-group"><legend class="form-label">Día de realización del servicio</legend>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    @foreach ($H::DIAS as $k => [$label])
                        <label class="d-flex gap-2" style="align-items:center"><input type="checkbox" name="d[dias][{{ $k }}]" value="1" @checked(old("d.dias.$k", $d['dias'][$k] ?? false))> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="form-group"><label class="form-label">Motivo y tareas realizadas</label><textarea class="form-control" name="d[motivoTareas]" rows="3" maxlength="2000">{{ $v('motivoTareas') }}</textarea></div>
            <div class="form-group" style="max-width:10rem"><label class="form-label">Total horas</label><input class="form-control" name="d[totalHores]" maxlength="20" value="{{ $v('totalHores') }}"></div>
            <fieldset class="form-group"><legend class="form-label">Tipo de horas</legend>
                @foreach ($H::TIPOS_HORAS as $k => [$label])<label class="d-flex gap-2" style="align-items:center"><input type="radio" name="d[tipusHores]" value="{{ $k }}" @checked($v('tipusHores') === $k)> {{ $label }}</label>@endforeach
            </fieldset>
            <fieldset class="form-group"><legend class="form-label">Tipo de compensación</legend>
                @foreach ($H::TIPOS_COMP as $k => [$label])<label class="d-flex gap-2" style="align-items:center"><input type="radio" name="d[tipusCompensacio]" value="{{ $k }}" @checked($v('tipusCompensacio') === $k)> {{ $label }}</label>@endforeach
            </fieldset>
            @foreach (collect($H::OPCIONES)->groupBy(fn ($o) => $o[0], true) as $grupo => $ops)
                <fieldset class="form-group"><legend class="form-label">{{ $grupo }}</legend>
                    @foreach ($ops as $k => $o)<label class="d-flex gap-2" style="align-items:center"><input type="radio" name="d[opcio]" value="{{ $k }}" @checked($v('opcio') === $k)> {{ $o[2] }}</label>@endforeach
                </fieldset>
            @endforeach
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <div class="form-group"><label class="form-label">Firma (nombre)</label><input class="form-control" name="d[signatura]" maxlength="160" value="{{ $v('signatura') }}"></div>
                <div class="form-group"><label class="form-label">Fecha de firma</label><input class="form-control" type="date" name="d[dataSignatura]" value="{{ $v('dataSignatura') }}"></div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" name="accion" value="enviar" onclick="return confirm('{{ $h && $h->estado !== 'borrador' ? '¿Enviar de nuevo la hoja corregida?' : '¿Enviar la hoja? Quedará disponible para quien gestiona los turnos extra.' }}')">{{ $h && $h->estado !== 'borrador' ? 'Guardar y reenviar' : 'Enviar' }}</button>
                @if (! $h || $h->estado === 'borrador')<button class="btn btn-secondary" type="submit" name="accion" value="borrador">Guardar borrador</button>@endif
                <a href="{{ route('hojas.index') }}" class="btn btn-secondary">Volver</a>
            </div>
        </form>
    </div></div>
</div>
@endsection
