@extends('layouts.app')

@section('title', 'Iniciar sesión · Cuadrante')

@section('content')
<div class="container">
    <div class="login-page">
        <div class="login-brand">
            <img src="{{ asset('images/logo-policia-sa-pobla.png') }}" alt="Policía Local de Sa Pobla" class="app-logo app-logo-lg" width="140" height="140">
            <h1 class="login-brand-title">Iniciar sesión</h1>
            <p class="text-muted login-brand-subtitle">Escribe tu número de usuario y tu contraseña.</p>
        </div>
        <div class="card login-card">
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif
                <div class="alert alert-danger" id="aviso-sesion" hidden></div>
                <form method="POST" action="{{ url('/login') }}">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="username">Nº de usuario</label>
                        <div class="login-user-field">
                            <input class="form-control login-user-input" type="text" id="username" name="username"
                                   value="{{ old('username') }}" autocomplete="username" placeholder="Ej: 82" required autofocus>
                            <span class="login-user-suffix">{{ '@'.$dominio }}</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="password">Contraseña</label>
                        <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">Entrar</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var aviso = '';
    try { aviso = localStorage.getItem('cuadrante-aviso-sesion') || ''; localStorage.removeItem('cuadrante-aviso-sesion'); } catch (e) {}
    var ya = document.querySelector('.login-card .alert:not(#aviso-sesion)');
    var box = document.getElementById('aviso-sesion');
    if (!aviso || !box) return;
    if (ya && ya.textContent.trim() && ya.textContent.indexOf('caducado') === -1) return;
    if (ya) ya.hidden = true;
    box.hidden = false;
    box.textContent = aviso;
})();
</script>
@endpush
