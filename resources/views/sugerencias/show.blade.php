@extends('layouts.app')

@section('title', 'Sugerencia · Policía Local de Sa Pobla')

@php $mia = (int) $s->autor_id === (int) auth()->id(); @endphp

@section('content')
<div class="container">
    <h1>Sugerencia</h1>
    <div class="card"><div class="card-body">
        <p class="text-muted">De: {{ $svc->autorVisible($s, auth()->user()) ? 'Nº '.($nums[$s->autor_id] ?? '?') : 'Anónimo' }}{{ \App\Services\SugerenciaService::anonima($s) && $mia ? ' (enviada como anónima)' : '' }}
            · {{ (new DateTimeImmutable($s->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}@if ($s->editado_en ?? null) · editada @endif</p>
        <p style="white-space:pre-wrap">{{ $s->mensaje }}</p>
        @if ($mia)
            @php $leidas = collect(\App\Services\SugerenciaService::json($s->lecturas))->reject(fn ($v, $k) => str_starts_with((string) $k, '__'))->count(); @endphp
            <p class="text-muted">Leída por {{ $leidas }} de {{ count(\App\Services\SugerenciaService::json($s->destinatario_ids)) }} destinatario(s).</p>
            <div class="actions d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                <details class="accion-motivo"><summary class="btn btn-secondary">Editar</summary>
                    <form method="POST" action="{{ route('sugerencias.update', $s->id) }}" class="card" style="margin-top:0.5rem"><div class="card-body">@csrf
                        <textarea class="form-control" name="mensaje" rows="4" minlength="10" maxlength="2000" required>{{ $s->mensaje }}</textarea>
                        <button class="btn btn-primary" type="submit" style="margin-top:0.5rem">Guardar</button></div></form></details>
                <form method="POST" action="{{ route('sugerencias.destroy', $s->id) }}">@csrf<button class="btn btn-danger" type="submit" onclick="return confirm('¿Retirar esta sugerencia del buzón?')">Eliminar</button></form>
            </div>
        @endif
        <p style="margin-top:1rem"><a href="{{ route('sugerencias.index') }}" class="btn btn-secondary">Volver</a></p>
    </div></div>
</div>
@endsection
