@extends('layouts.app')

@section('title', 'Órdenes de servicio · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Órdenes de servicio</h1>
            <p class="text-muted">PDF colgados por admin, supervisor o usuarios autorizados en Configuraciones. Todos pueden consultarlos.</p>
        </div>
        <div class="d-flex gap-2">
            @if ($gestiona)<button type="button" class="btn btn-primary" onclick="var d=document.getElementById('os-nueva');d.hidden=!d.hidden;if(!d.hidden)d.querySelector('input').focus()">Colgar PDF</button>@endif
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>
    @if ($gestiona)
        <div class="card mb-4" id="os-nueva" @if (! $errors->any()) hidden @endif><div class="card-body">
            <h2 style="margin-top:0;font-size:1.15rem">Colgar orden de servicio</h2>
            <p class="text-muted">Sube un PDF. Quedará visible para todo el plantel.</p>
            @unless ($storage)<p class="alert alert-warning">Para subir PDFs falta configurar SUPABASE_URL y SUPABASE_KEY en Wasmer.</p>@endunless
            <form method="POST" action="{{ route('ordenes.store') }}" enctype="multipart/form-data" onsubmit="var b=this.querySelector('button[type=submit]');b.disabled=true;b.textContent='Subiendo…'">
                @csrf
                <div class="form-group"><label class="form-label" for="orden-titulo">Título</label><input class="form-control" id="orden-titulo" name="titulo" required maxlength="160" placeholder="Ej: Orden semanal 12–18 ago" value="{{ old('titulo') }}"></div>
                <div class="form-group"><label class="form-label" for="orden-fecha">Fecha</label><input class="form-control" type="date" id="orden-fecha" name="fecha" required value="{{ old('fecha', \App\Support\Fechas::hoy()) }}"></div>
                <div class="form-group"><label class="form-label" for="orden-desc">Descripción (opcional)</label><textarea class="form-control" id="orden-desc" name="descripcion" rows="2" maxlength="500">{{ old('descripcion') }}</textarea></div>
                <div class="form-group"><label class="form-label" for="orden-file">PDF</label><input class="form-control" type="file" id="orden-file" name="pdf" accept="application/pdf,.pdf" required></div>
                <button class="btn btn-primary" type="submit">Subir</button>
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('os-nueva').hidden=true">Cancelar</button>
            </form>
        </div></div>
    @endif

    @if ($lista === null)
        <div class="alert alert-warning">No se pudieron cargar las órdenes. Ejecuta <code>supabase/ordenes_servicio.sql</code> en el SQL Editor de Supabase.</div>
    @else
        <form method="GET" class="card mb-3"><div class="card-body"><div class="balance-toolbar">
            <div class="balance-toolbar-field"><label class="form-label" for="os-desde">Desde</label><input class="form-control" type="date" id="os-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
            <div class="balance-toolbar-field"><label class="form-label" for="os-hasta">Hasta</label><input class="form-control" type="date" id="os-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
            <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="os-texto">Buscar</label><input class="form-control" type="search" id="os-texto" name="texto" value="{{ $q['texto'] }}" placeholder="Título o descripción…"></div>
        </div></div></form>
        <div class="card"><div class="card-body">
            <div class="table-responsive">
                <table class="table table-stack-mobile">
                    <thead><tr><th>Fecha</th><th>Título</th><th>Subido por</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($lista as $o)
                        @php $url = \App\Http\Controllers\OrdenServicioController::urlPublica($o->storage_path); @endphp
                        <tr>
                            <td data-label="Fecha">{{ \App\Support\Fechas::conDia($o->fecha) }}</td>
                            <td data-label="Título"><strong>{{ $o->titulo }}</strong>@if ($o->descripcion)<div class="text-muted" style="font-size:0.85rem">{{ $o->descripcion }}</div>@endif</td>
                            <td data-label="Subido por">Nº {{ $o->subido_num ?: ($o->subido_user ?: '—') }}</td>
                            <td data-label="">
                                <div class="d-flex gap-2" style="flex-wrap:wrap">
                                    @if ($url)<a class="btn btn-sm btn-primary" href="{{ $url }}" target="_blank" rel="noopener">Ver PDF</a>@endif
                                    @if ($gestiona)
                                        <form method="POST" action="{{ route('ordenes.telegram', $o->id) }}">@csrf<button class="btn btn-sm btn-secondary" type="submit">Enviar a Telegram</button></form>
                                        <form method="POST" action="{{ route('ordenes.destroy', $o->id) }}">@csrf<button class="btn btn-sm btn-danger" type="submit" onclick="return confirm('¿Eliminar esta orden de servicio?')">Eliminar</button></form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">No hay órdenes con esos filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('partials.paginador', ['p' => $lista])
        </div></div>
    @endif
</div>
@endsection
