@extends('layouts.app')

@section('title', 'Notificaciones · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <h1>Mis notificaciones</h1>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <form method="POST" action="{{ route('notificaciones.leerTodas') }}">@csrf<button class="btn btn-secondary" type="submit">Marcar todo leído</button></form>
            <form method="POST" action="{{ route('notificaciones.borrarLeidas') }}">@csrf<button class="btn btn-secondary" type="submit" onclick="return confirm('¿Borrar las notificaciones ya leídas?')">Borrar leídas</button></form>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
        </div>
    </div>
    <div class="card mb-4"><div class="card-body">
        @forelse ($lista as $n)
            <a href="{{ route('notificaciones.abrir', $n->id) }}" class="d-flex gap-2" style="align-items:flex-start;padding:0.6rem 0;border-bottom:1px solid #eef0f3;color:inherit;text-decoration:none;{{ $n->read ? 'opacity:.65' : 'font-weight:600' }}">
                <span class="badge {{ ['success' => 'badge-success', 'warning' => 'badge-warning', 'error' => 'badge-danger'][$n->type] ?? 'badge-info' }}" style="flex:none">{{ $n->read ? 'Leída' : 'Nueva' }}</span>
                <span style="flex:1">{{ $n->message }}<br><small class="text-muted" style="font-weight:400">{{ (new DateTimeImmutable($n->created_at))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}</small></span>
            </a>
        @empty
            <p class="text-muted" style="margin:0">No tienes notificaciones.</p>
        @endforelse
        @include('partials.paginador', ['p' => $lista])
    </div></div>

    <details class="card"><summary class="card-body" style="cursor:pointer"><strong>Qué avisos quiero recibir</strong></summary>
        <form method="POST" action="{{ route('notificaciones.preferencias') }}" class="card-body" style="padding-top:0">
            @csrf
            <label class="d-flex gap-2" style="align-items:center;margin-bottom:0.75rem"><input type="checkbox" name="app_enabled" value="1" @checked($prefs['appEnabled'])> Recibir avisos en la aplicación</label>
            <table class="table table-stack-mobile">
                <thead><tr><th>Tipo</th><th>App</th><th>Telegram</th></tr></thead>
                <tbody>
                @foreach (\App\Http\Controllers\NotificacionController::CLAVES as $k => $l)
                    <tr><td data-label="Tipo">{{ $l }}</td>
                        <td data-label="App"><input type="checkbox" name="app[{{ $k }}]" value="1" @checked(($prefs['appByKey'][$k] ?? true) !== false)></td>
                        <td data-label="Telegram"><input type="checkbox" name="tg[{{ $k }}]" value="1" @checked(($prefs['telegramByKey'][$k] ?? true) !== false)></td></tr>
                @endforeach
                </tbody>
            </table>
            <p class="form-help">Las convocatorias de turnos extra llegan por Telegram a toda la plantilla aunque desactives ese tipo.</p>
            <button class="btn btn-primary" type="submit">Guardar preferencias</button>
        </form>
    </details>
</div>
@endsection
