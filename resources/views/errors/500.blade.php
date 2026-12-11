<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Algo ha fallado · Policía Local de Sa Pobla</title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<div class="container" style="padding-top:2rem;padding-bottom:3rem;max-width:960px">
    <h1>Algo ha fallado</h1>
    <p class="text-muted">Referencia {{ \App\Support\RegistroErrores::ref() }}. La traza también queda en el registro de la aplicación.</p>
    @php
        $cadena = [];
        $actual = $exception ?? null;
        while ($actual instanceof Throwable) {
            $cadena[] = $actual;
            $actual = $actual->getPrevious();
        }
    @endphp
    @foreach ($cadena as $i => $e)
        <h2 style="font-size:1.05rem;margin-top:1.5rem">{{ $i === 0 ? 'Error' : 'Causa anterior' }}</h2>
        <p><strong>{{ $e::class }}</strong></p>
        <p style="white-space:pre-wrap">{{ $e->getMessage() }}</p>
        <p class="text-muted">{{ $e->getFile() }}:{{ $e->getLine() }}</p>
        <pre style="text-align:left;white-space:pre-wrap;overflow:auto;background:#0f172a;color:#e2e8f0;padding:1rem;border-radius:8px;font-size:0.82rem">{{ $e->getTraceAsString() }}</pre>
    @endforeach
    <p style="margin-top:1.5rem"><a class="btn btn-primary" href="/inicio">Volver al inicio</a></p>
</div>
</body>
</html>
