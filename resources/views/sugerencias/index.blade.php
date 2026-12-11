@extends('layouts.app')

@section('title', 'Buzón de sugerencias · Policía Local de Sa Pobla')

@php
    $u = auth()->user();
    $etq = fn ($id) => ($p = $policias[$id] ?? null) ? (($p->numero_interno ?: ($p->username ?: '#'.$p->id)).($p->nombre ? ' · '.$p->nombre : '')) : '—';
    $autor = function ($s) use ($svc, $u, $etq) {
        if (! \App\Services\SugerenciaService::anonima($s)) {
            return $etq($s->autor_id);
        }
        return (int) $s->autor_id === (int) $u->id ? 'Tú · anónimo' : ($svc->autorVisible($s, $u) ? $etq($s->autor_id).' (anónima)' : 'Anónimo');
    };
    $fecha = fn ($s) => (new DateTimeImmutable($s->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i');
    $prev = fn ($t) => \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) $t)), 140, '…');
@endphp

@section('content')
<div class="container">
    <div class="d-flex gap-2 mb-3 page-actions" style="flex-wrap:wrap">
        @if ($buzon)<a href="{{ route('sugerencias.index', ['vista' => 'recibidas']) }}" class="btn btn-sm {{ $vista === 'recibidas' ? 'btn-primary' : 'btn-secondary' }}">Recibidas{{ $sinLeer ? " ({$sinLeer})" : '' }}</a>@endif
        <a href="{{ route('sugerencias.index', ['vista' => 'enviadas']) }}" class="btn btn-sm {{ $vista === 'enviadas' ? 'btn-primary' : 'btn-secondary' }}">Enviadas</a>
        <a href="{{ route('sugerencias.index', ['vista' => 'nueva']) }}" class="btn btn-sm {{ $vista === 'nueva' ? 'btn-primary' : 'btn-secondary' }}">Nueva sugerencia</a>
        <a href="{{ route('dashboard') }}" class="btn btn-sm btn-secondary">Volver</a>
    </div>

    @if ($vista === 'nueva')
        <h1>Nueva sugerencia</h1>
        <p class="text-muted">Escribe una sugerencia de servicio (no un mensaje personal). La recibirán: <strong>{{ $destinatarios->isNotEmpty() ? $destinatarios->map(fn ($p) => $p->numero_interno ?: $p->username)->implode(', ') : 'nadie configurado todavía' }}</strong>. Puedes enviarla con tu nombre o como anónima.</p>
        <div class="card"><div class="card-body">
            <form method="POST" action="{{ route('sugerencias.store') }}">
                @csrf
                <fieldset class="form-group">
                    <legend class="form-label">Quién aparece como autor</legend>
                    <label class="sug-firma-opcion"><input type="radio" name="firma" value="anonimo" @checked(old('firma', 'anonimo') === 'anonimo')> <span>Anónimo. No verán tu nombre ni tu número.</span></label>
                    <label class="sug-firma-opcion"><input type="radio" name="firma" value="nombre" @checked(old('firma') === 'nombre')> <span>Con mi nombre: <strong>{{ $etq($u->id) }}</strong></span></label>
                </fieldset>
                <div class="form-group">
                    <label class="form-label" for="sug-mensaje">Mensaje</label>
                    <textarea class="form-control" id="sug-mensaje" name="mensaje" rows="8" required minlength="10" maxlength="2000" placeholder="Describe la sugerencia de forma clara…">{{ old('mensaje') }}</textarea>
                    <p class="form-help">Entre 10 y 2000 caracteres.</p>
                </div>
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit" @disabled(! $hayDestinatarios)>Enviar</button>
                    <a href="{{ route('sugerencias.index') }}" class="btn btn-secondary">Cancelar</a>
                </div>
            </form>
        </div></div>
    @else
        @php $recib = $vista === 'recibidas'; $lista = $recib ? $recibidas : $enviadas; @endphp
        <div class="d-flex justify-content-between mb-4 page-actions" style="flex-wrap:wrap;gap:0.75rem">
            <div>
                <h1 style="margin:0">{{ $recib ? 'Buzón de sugerencias' : 'Mis sugerencias' }}</h1>
                <p class="text-muted" style="margin:0.35rem 0 0">{{ $recib ? 'Canal de servicio: no es un chat personal. Cada destinatario puede marcar el mensaje como leído.' : 'Las que has enviado al buzón de servicio.' }}</p>
            </div>
        </div>
        <div class="card"><div class="card-body"><div class="table-responsive">
            <table class="table table-stack-mobile">
                <thead><tr><th>Fecha</th><th>De</th><th>Mensaje</th><th>{{ $recib ? 'Estado' : 'Lecturas' }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($lista as $s)
                    @php
                        $paraMi = $recib && $svc->esDestinatario($s, $u);
                        $leida = $paraMi && \App\Services\SugerenciaService::leidaPor($s, (int) $u->id);
                        $dest = \App\Services\SugerenciaService::json($s->destinatario_ids);
                        $lect = count(array_filter($dest, fn ($id) => \App\Services\SugerenciaService::leidaPor($s, (int) $id)));
                    @endphp
                    <tr>
                        <td data-label="Fecha">{{ $fecha($s) }}</td>
                        <td data-label="De"><strong>{{ $autor($s) }}</strong></td>
                        <td data-label="Mensaje">{{ $prev($s->mensaje) }}</td>
                        <td data-label="Estado">@if ($paraMi)<span class="badge {{ $leida ? 'badge-success' : 'badge-warning' }}">{{ $leida ? 'Leída' : 'Sin leer' }}</span>@else<span class="badge badge-secondary">{{ $lect }}/{{ count($dest) }} leída(s)</span>@endif</td>
                        <td data-label=""><div class="d-flex gap-2" style="flex-wrap:wrap">
                            <a href="{{ route('sugerencias.show', $s->id) }}" class="btn btn-sm {{ $paraMi && ! $leida ? 'btn-primary' : 'btn-secondary' }}">{{ $paraMi && ! $leida ? 'Leer' : 'Ver' }}</a>
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted" style="text-align:center;padding:1.5rem">{{ $recib ? 'No hay sugerencias.' : 'Aún no has enviado sugerencias.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div></div></div>
    @endif
</div>
@endsection
