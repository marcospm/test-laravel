@extends('layouts.app')

@section('title', 'Mi perfil · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="flex-wrap:wrap;gap:0.75rem">
        <div>
            <h1>Mi perfil</h1>
            <p class="text-muted">Puedes actualizar tu chat de Telegram, tu fecha de antigüedad y tu contraseña.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
    </div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="margin:0 0 1rem;font-size:1.1rem">Datos de la ficha</h2>
        <div class="form-group" style="max-width:22rem">
            <label class="form-label" for="perfil-numero-interno">Nº interno</label>
            <input class="form-control" id="perfil-numero-interno" value="{{ $user->numero_interno }}" readonly>
        </div>
        <div class="form-group" style="max-width:22rem">
            <label class="form-label" for="perfil-numero-autonomico">Nº autonómico</label>
            <input class="form-control" id="perfil-numero-autonomico" value="{{ $user->numero_autonomica }}" readonly>
        </div>
        <p class="form-help">El número interno y el autonómico solo los puede cambiar un administrador.</p>
        <p><strong>Usuario:</strong> {{ $user->username ?: '—' }}</p>
        <p><strong>Nombre:</strong> {{ $user->nombre ?: '—' }}</p>
        <p><strong>Categoría:</strong> {{ $user->categoria ?: '—' }}</p>
        <p><strong>Roles:</strong> {{ $roles }}</p>
        <p class="text-muted" style="margin:0">El resto de datos (roles, grupo, email Auth…) también los cambia un administrador.</p>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="margin:0 0 1rem;font-size:1.1rem">Telegram</h2>
        <p class="text-muted">Puedes guardar tu chat ID y comprobar que el bot te llega.</p>
        <form method="POST" action="{{ route('perfil.telegram') }}">
            @csrf
            <div class="form-group" style="max-width:22rem">
                <label class="form-label" for="perfil-telegram">Chat ID</label>
                <input class="form-control" id="perfil-telegram" name="telegram_chat_id"
                       placeholder="ej. 401628454 o @canal" value="{{ old('telegram_chat_id', $user->telegram_chat_id) }}">
            </div>
            <p class="form-help">Número del chat, o @ de un canal. Antes escríbele hola a
                <a href="https://t.me/{{ $botTelegram }}" target="_blank" rel="noopener">{{ '@'.$botTelegram }}</a>.
                El ID de @IDBot no sirve hasta haberle escrito a este bot.</p>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                <button type="submit" class="btn btn-primary">Guardar chat ID</button>
                <button type="submit" class="btn btn-secondary" formaction="{{ route('perfil.telegram.probar') }}" @disabled(!$user->telegram_chat_id)>Probar Telegram</button>
            </div>
        </form>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="margin:0 0 1rem;font-size:1.1rem">Fecha de antigüedad</h2>
        <p class="text-muted">Se usa para el desempate de horas extra. Si las horas y la antigüedad empatan, tiene prioridad quien no está en prácticas.</p>
        <p class="form-help">En prácticas: {{ $user->en_practicas ? 'sí' : 'no' }}. Lo cambia un administrador en la ficha del policía.</p>
        <form method="POST" action="{{ route('perfil.antiguedad') }}">
            @csrf
            <div class="form-group" style="max-width:16rem">
                <label class="form-label" for="perfil-antiguedad">Fecha</label>
                <input class="form-control" type="date" id="perfil-antiguedad" name="fecha_antiguedad"
                       value="{{ old('fecha_antiguedad', $user->fecha_antiguedad ? substr($user->fecha_antiguedad, 0, 10) : '') }}">
            </div>
            <p class="form-help">Actual: {{ $user->fecha_antiguedad ? date('d/m/Y', strtotime($user->fecha_antiguedad)) : 'sin indicar' }}.</p>
            <button type="submit" class="btn btn-primary">Guardar antigüedad</button>
        </form>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="margin:0 0 1rem;font-size:1.1rem">Cambiar contraseña</h2>
        <form method="POST" action="{{ route('perfil.password') }}" autocomplete="off">
            @csrf
            <div class="form-group" style="max-width:22rem">
                <label class="form-label" for="perfil-pwd-actual">Contraseña actual</label>
                <input class="form-control" type="password" id="perfil-pwd-actual" name="actual" autocomplete="current-password" required>
            </div>
            <div class="form-group" style="max-width:22rem">
                <label class="form-label" for="perfil-pwd-nueva">Nueva contraseña</label>
                <input class="form-control" type="password" id="perfil-pwd-nueva" name="nueva" autocomplete="new-password" required minlength="8">
            </div>
            <div class="form-group" style="max-width:22rem">
                <label class="form-label" for="perfil-pwd-nueva2">Repetir nueva contraseña</label>
                <input class="form-control" type="password" id="perfil-pwd-nueva2" name="nueva2" autocomplete="new-password" required minlength="8">
            </div>
            <p class="form-help">Mínimo 8 caracteres. Es la misma contraseña de la aplicación anterior.</p>
            <button type="submit" class="btn btn-primary">Cambiar contraseña</button>
        </form>
    </div></div>
</div>
@endsection
