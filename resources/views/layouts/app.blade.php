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
</head>
<body>
<div id="app-shell">
    @auth
        <nav class="navbar">
            <div class="navbar-top">
                <a href="{{ route('cuadrante') }}" class="navbar-brand">
                    <img src="{{ asset('images/logo-policia-sa-pobla.png') }}" alt="Escudo Policía Local de Sa Pobla" class="app-logo app-logo-sm" width="36" height="36">
                    <span class="navbar-brand-text">Policía Local · Sa Pobla</span>
                </a>
                <div class="navbar-meta">
                    @if (auth()->user()->isAdmin())
                        <span class="nav-rol-badge nav-rol-badge-admin">Admin</span>
                    @elseif (auth()->user()->isSupervisor())
                        <span class="nav-rol-badge nav-rol-badge-oficial">Supervisor</span>
                    @endif
                    <span class="nav-user">{{ auth()->user()->etiqueta() }}</span>
                </div>
            </div>
            <div class="navbar-nav navbar-nav-minimal">
                <a href="{{ route('cuadrante') }}" class="nav-link nav-link-main">Cuadrante</a>
                <a href="{{ route('cuadrante', ['mine' => 1]) }}" class="nav-link nav-link-main">Mi cuadrante</a>
                <form method="POST" action="{{ route('logout') }}" style="display:inline">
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
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
