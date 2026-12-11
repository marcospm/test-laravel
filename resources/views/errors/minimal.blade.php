<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') · Policía Local de Sa Pobla</title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<div class="container" style="padding-top:4rem;text-align:center;max-width:36rem">
    <img src="/images/logo-policia-sa-pobla.png" alt="" width="96" height="96" style="margin-bottom:1rem">
    <h1>@yield('title')</h1>
    <p class="text-muted">@yield('message')</p>
    <p style="margin-top:1.5rem"><a class="btn btn-primary" href="/inicio">Volver al inicio</a></p>
</div>
</body>
</html>
