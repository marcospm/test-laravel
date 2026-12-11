@extends('layouts.app')

@section('title', 'Informes de fin de semana · Policía Local de Sa Pobla')

@section('content')
@php $S = \App\Services\InformeFdsService::class; @endphp
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Informes de fin de semana</h1>
            <p class="text-muted">Comunicado de intervenciones (vie–dom). Los agentes de cada turno se eligen a mano.</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <a href="{{ route('informes-fds.create') }}" class="btn btn-primary">Nuevo informe</a>
            <a href="{{ route('hojas-servicio.index') }}" class="btn btn-secondary">Hojas de servicio</a>
        </div>
    </div>
    <div class="card"><div class="card-body">
        <form method="GET" class="d-flex gap-2 mb-3" style="flex-wrap:wrap;align-items:flex-end">
            <div class="form-group"><label for="f-desde">Desde (viernes)</label><input id="f-desde" type="date" name="desde" class="form-control" value="{{ $f['desde'] ?? '' }}"></div>
            <div class="form-group"><label for="f-hasta">Hasta (viernes)</label><input id="f-hasta" type="date" name="hasta" class="form-control" value="{{ $f['hasta'] ?? '' }}"></div>
            <div class="form-group"><label for="f-texto">Buscar</label><input id="f-texto" name="texto" class="form-control" value="{{ $f['texto'] ?? '' }}" placeholder="Nombre o fecha"></div>
            <div class="form-group"><button class="btn btn-secondary">Filtrar</button> @if (array_filter($f))<a href="{{ route('informes-fds.index') }}" class="btn btn-secondary">Quitar filtro</a>@endif</div>
        </form>
        <table class="table table-stack-mobile">
            <thead><tr><th>Fin de semana</th><th>Nombre</th><th>Idioma</th><th>Redactor</th><th></th></tr></thead>
            <tbody>
            @forelse ($lista as $i)
                <tr>
                    <td data-label="Fin de semana">{{ $S::es(substr($i->fecha_viernes, 0, 10)) }} – {{ $S::es(substr($i->fecha_domingo, 0, 10)) }}</td>
                    <td data-label="Nombre">{{ $i->nombre }}</td>
                    <td data-label="Idioma">{{ $i->idioma === 'es' ? 'Castellano' : 'Català' }}</td>
                    <td data-label="Redactor">{{ $i->redactor_id ? 'núm. '.($nums[$i->redactor_id] ?? '—') : '—' }}</td>
                    <td data-label=""><a class="btn btn-sm btn-primary" href="{{ route('informes-fds.edit', $i->id) }}">Abrir</a></td>
                </tr>
            @empty
                <tr><td colspan="5">No hay informes{{ array_filter($f) ? ' con ese filtro' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $lista->links() }}
    </div></div>
</div>
@endsection
