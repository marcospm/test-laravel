@extends('layouts.app')

@section('title', 'Órdenes de servicio · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions"><h1>Órdenes de servicio</h1><a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a></div>
    @if ($gestiona)
        <details class="card mb-4"><summary class="card-body" style="cursor:pointer"><strong>+ Colgar orden (PDF)</strong></summary>
            <form method="POST" action="{{ route('ordenes.store') }}" enctype="multipart/form-data" class="card-body" style="padding-top:0">
                @csrf
                @unless ($storage)<p class="alert alert-warning">Para subir PDFs falta configurar SUPABASE_URL y SUPABASE_KEY en Wasmer.</p>@endunless
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <div class="form-group" style="flex:1;min-width:14rem"><label class="form-label">Título</label><input class="form-control" name="titulo" required maxlength="200"></div>
                    <div class="form-group"><label class="form-label">Fecha</label><input class="form-control" type="date" name="fecha" required value="{{ \App\Support\Fechas::hoy() }}"></div>
                </div>
                <div class="form-group"><label class="form-label">Descripción</label><textarea class="form-control" name="descripcion" rows="2" maxlength="2000"></textarea></div>
                <div class="form-group"><label class="form-label">PDF (máx. 12 MB)</label><input class="form-control" type="file" name="pdf" accept="application/pdf" required></div>
                <button class="btn btn-primary" type="submit">Publicar</button>
            </form>
        </details>
    @endif
    <div class="card"><div class="card-body">
        @if ($lista === null)
            <p class="text-muted">Las órdenes de servicio no están disponibles (falta la tabla en la base de datos).</p>
        @else
            <table class="table table-stack-mobile"><thead><tr><th>Fecha</th><th>Título</th><th></th></tr></thead><tbody>
            @forelse ($lista as $o)
                @php $url = \App\Http\Controllers\OrdenServicioController::urlPublica($o->storage_path); @endphp
                <tr><td data-label="Fecha">{{ \App\Support\Fechas::corta($o->fecha) }}</td>
                    <td data-label="Título"><strong>{{ $o->titulo }}</strong>@if ($o->descripcion)<br><small class="text-muted">{{ $o->descripcion }}</small>@endif</td>
                    <td data-label="" class="d-flex gap-2" style="flex-wrap:wrap">
                        @if ($url)<a class="btn btn-sm btn-primary" href="{{ $url }}" target="_blank" rel="noopener">Abrir PDF</a>@endif
                        @if ($gestiona)<form method="POST" action="{{ route('ordenes.destroy', $o->id) }}">@csrf<button class="btn btn-sm btn-danger" type="submit" onclick="return confirm('¿Eliminar esta orden y su PDF?')">Eliminar</button></form>@endif
                    </td></tr>
            @empty
                <tr><td colspan="3">No hay órdenes publicadas.</td></tr>
            @endforelse
            </tbody></table>
            @include('partials.paginador', ['p' => $lista])
        @endif
    </div></div>
</div>
@endsection
