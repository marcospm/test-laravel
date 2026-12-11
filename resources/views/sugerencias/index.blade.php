@extends('layouts.app')

@section('title', 'Buzón de sugerencias · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions"><div><h1>Buzón de sugerencias</h1><p class="text-muted">Propuestas para mejorar el servicio. Puedes enviarlas de forma anónima.</p></div><a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Nueva sugerencia</h2>
        @if ($hayDestinatarios)
            <form method="POST" action="{{ route('sugerencias.store') }}">@csrf
                <textarea class="form-control" name="mensaje" rows="4" minlength="10" maxlength="2000" required placeholder="Escribe tu sugerencia (mínimo 10 caracteres)">{{ old('mensaje') }}</textarea>
                <div class="d-flex gap-2" style="flex-wrap:wrap;margin:0.5rem 0">
                    <label class="d-flex gap-2" style="align-items:center"><input type="radio" name="firma" value="anonimo" checked> Anónima</label>
                    <label class="d-flex gap-2" style="align-items:center"><input type="radio" name="firma" value="nombre"> Con mi número</label>
                </div>
                <button class="btn btn-primary" type="submit">Enviar</button>
            </form>
        @else
            <p class="text-muted" style="margin:0">Todavía no hay destinatarios configurados para el buzón.</p>
        @endif
    </div></div>
    @if ($buzon)
        <div class="card mb-4"><div class="card-body">
            <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Recibidas</h2>
            @forelse ($recibidas as $s)
                @php $nueva = $svc->esDestinatario($s, auth()->user()) && ! \App\Services\SugerenciaService::leidaPor($s, (int) auth()->id()); @endphp
                <a href="{{ route('sugerencias.show', $s->id) }}" style="display:block;padding:0.5rem 0;border-bottom:1px solid #eef0f3;color:inherit;text-decoration:none;{{ $nueva ? 'font-weight:600' : '' }}">
                    @if ($nueva)<span class="badge badge-warning">Nueva</span>@endif
                    {{ \Illuminate\Support\Str::limit($s->mensaje, 140) }}<br>
                    <small class="text-muted" style="font-weight:400">{{ $svc->autorVisible($s, auth()->user()) ? 'Nº '.($nums[$s->autor_id] ?? '?') : 'Anónimo' }} · {{ (new DateTimeImmutable($s->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}</small></a>
            @empty
                <p class="text-muted" style="margin:0">Sin sugerencias.</p>
            @endforelse
        </div></div>
    @endif
    <div class="card"><div class="card-body">
        <h2 style="font-size:1.05rem;margin:0 0 0.5rem">Enviadas por mí</h2>
        @forelse ($enviadas as $s)
            <a href="{{ route('sugerencias.show', $s->id) }}" style="display:block;padding:0.5rem 0;border-bottom:1px solid #eef0f3;color:inherit;text-decoration:none">{{ \Illuminate\Support\Str::limit($s->mensaje, 140) }}<br><small class="text-muted">{{ (new DateTimeImmutable($s->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}</small></a>
        @empty
            <p class="text-muted" style="margin:0">No has enviado ninguna.</p>
        @endforelse
    </div></div>
</div>
@endsection
