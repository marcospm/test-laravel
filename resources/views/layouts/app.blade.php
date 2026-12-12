<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>@yield('title', 'Policía Local de Sa Pobla')</title>
    <link rel="icon" href="{{ asset('images/logo-policia-sa-pobla.png') }}" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('images/logo-policia-sa-pobla.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,700&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/extra.css') }}">
    <style>
        /* Botón que despliega un formulario con motivo (rechazar / cancelar). */
        details.accion-motivo > summary { list-style: none; cursor: pointer; display: inline-block; }
        details.accion-motivo > summary::-webkit-details-marker { display: none; }
        details.accion-motivo[open] > summary { opacity: .8; }
        @media (max-width: 640px) { .actions > form, .actions > details { width: 100%; } .actions > form > .btn, .actions > details > summary.btn { width: 100%; text-align: center; display: block; } }
    </style>
</head>
<body>
<div id="app-shell">
    @auth
        <nav class="navbar">
            <div class="navbar-top">
                <a href="{{ route('dashboard') }}" class="navbar-brand">
                    <img src="{{ asset('images/logo-policia-sa-pobla.png') }}" alt="Escudo Policía Local de Sa Pobla" class="app-logo app-logo-sm" width="36" height="36">
                    <span class="navbar-brand-text">Policía Local · Sa Pobla</span>
                </a>
                <div class="navbar-meta">
                    @if (auth()->user()->isAdmin())
                        <span class="nav-rol-badge nav-rol-badge-admin">Admin</span>
                    @elseif (auth()->user()->isSupervisor())
                        <span class="nav-rol-badge nav-rol-badge-oficial">Supervisor</span>
                    @endif
                    <a href="{{ route('perfil') }}" class="nav-user nav-user-link" title="Mi perfil">{{ auth()->user()->etiqueta() }}</a>
                </div>
            </div>
            <div class="navbar-nav navbar-nav-minimal">
                @php $sinLeer = \App\Http\Controllers\NotificacionController::sinLeer((int) auth()->id()); @endphp
                <a href="{{ route('notificaciones') }}" class="nav-link nav-link-main" style="position:relative" title="Notificaciones" aria-label="Notificaciones{{ $sinLeer ? ' ('.$sinLeer.' sin leer)' : '' }}">🔔@if ($sinLeer)<span class="nav-notif-badge">{{ $sinLeer > 99 ? '99+' : $sinLeer }}</span>@endif</a>
                <a href="{{ route('dashboard') }}" class="nav-link nav-link-main">Inicio</a>
                <a href="{{ route('perfil') }}" class="nav-link nav-link-main" title="Mi perfil">Perfil</a>
                <form method="POST" action="{{ route('logout') }}" id="form-logout" style="display:inline">
                    @csrf
                    <button type="submit" class="nav-link nav-link-logout">
                        <span class="nav-logout-full">Cerrar sesión</span>
                        <span class="nav-logout-short">Salir</span>
                    </button>
                </form>
            </div>
        </nav>
    @endauth
    <main id="app">
        @auth
            @if (session('impersonador_id'))
                <div class="container"><div class="alert alert-warning d-flex justify-content-between" style="align-items:center;gap:0.75rem;flex-wrap:wrap" role="status">
                    <span>Estás actuando como <strong>Nº {{ auth()->user()->etiqueta() }}</strong>. Todo lo que hagas quedará a su nombre, y en Auditoría constará que lo hiciste tú.</span>
                    <form method="POST" action="{{ route('impersonacion.salir') }}">@csrf<button class="btn btn-sm btn-primary" type="submit">Volver a mi cuenta</button></form>
                </div></div>
            @endif
            @if (session('status'))
                <div class="container"><div class="alert alert-success" role="status">{{ session('status') }}</div></div>
            @endif
            @if ($errors->any())
                <div class="container"><div class="alert alert-danger" role="alert" style="white-space:pre-line">{{ $errors->first() }}</div></div>
            @endif
        @endauth
        @yield('content')
    </main>
</div>
@auth
<script>
(function () {
    var KEY = 'cuadrante-ultimo-uso';
    var AVISO = 'cuadrante-aviso-sesion';
    var LIMITE = 5 * 60 * 1000;
    var pingCada = 30000;
    var ultimoPing = 0;
    var freno = null;
    var urlPing = @json(route('sesion.actividad'));
    var token = document.querySelector('#form-logout input[name="_token"]');
    token = token ? token.value : '';

    function ahora() { try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {} }
    function leido() {
        try { return Number(localStorage.getItem(KEY) || 0); } catch (e) { return Date.now(); }
    }
    function cerrar(motivo, mensaje) {
        if (window.__cerrandoSesion) return;
        window.__cerrandoSesion = true;
        try {
            localStorage.setItem(AVISO, mensaje);
            localStorage.removeItem(KEY);
        } catch (e) {}
        var f = document.getElementById('form-logout');
        if (!f) { location.href = @json(route('login')); return; }
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'motivo';
        input.value = motivo;
        f.appendChild(input);
        f.submit();
    }
    function ping() {
        var t = Date.now();
        if (t - ultimoPing < pingCada) return;
        ultimoPing = t;
        fetch(urlPing, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function (r) {
            if (r.status !== 401) return;
            return r.json().then(function (d) {
                cerrar('inactividad', (d && d.message) || 'La sesión ha expirado por inactividad (más de 5 minutos sin uso).');
            });
        }).catch(function () {});
    }
    function actividad() {
        if (freno) return;
        freno = setTimeout(function () { freno = null; }, 1000);
        ahora();
        ping();
    }
    ahora();
    ['click', 'keydown', 'mousemove', 'touchstart', 'scroll'].forEach(function (evt) {
        window.addEventListener(evt, actividad, { passive: true });
    });
    document.getElementById('form-logout').addEventListener('submit', function () {
        try { localStorage.removeItem(KEY); } catch (e) {}
    });
    window.addEventListener('storage', function (e) {
        if (e.key !== KEY || e.newValue) return;
        var aviso = '';
        try { aviso = localStorage.getItem(AVISO) || ''; } catch (err) {}
        cerrar(aviso ? 'inactividad' : 'otra', aviso || 'La sesión se ha cerrado en otra pestaña.');
    });
    setInterval(function () {
        if (leido() && Date.now() - leido() > LIMITE) {
            cerrar('inactividad', 'La sesión ha expirado por inactividad (más de 5 minutos sin uso).');
        }
    }, 10000);
})();
</script>
@endauth
@stack('scripts')
<script>
// Aviso al salir con cambios sin guardar en formularios largos (hojas de servicio, etc.).
document.querySelectorAll('form[data-confirmar-salida]').forEach(function (f) {
    var sucio = false;
    f.addEventListener('input', function () { sucio = true; });
    f.addEventListener('submit', function () { sucio = false; });
    window.addEventListener('beforeunload', function (e) { if (sucio) { e.preventDefault(); e.returnValue = ''; } });
    document.querySelectorAll('form:not([data-confirmar-salida])').forEach(function (o) {
        o.addEventListener('submit', function (e) {
            if (sucio && o.id === 'form-agentes' && !confirm('Tienes cambios sin guardar en la hoja. Si continúas se perderán. ¿Continuar?')) { e.preventDefault(); return; }
            if (o.id === 'form-agentes') { sucio = false; }
        });
    });
});
</script>
</body>
</html>
