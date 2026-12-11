<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hello World</title>
    <style>
        :root {
            color-scheme: light dark;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            font-family: "Segoe UI", sans-serif;
            background: #0f172a;
            color: #f8fafc;
        }

        main {
            text-align: center;
            padding: 2rem;
        }

        h1 {
            margin: 0 0 0.5rem;
            font-size: clamp(2.5rem, 6vw, 4.5rem);
            letter-spacing: -0.04em;
        }

        p {
            margin: 0;
            color: #94a3b8;
            font-size: 1.125rem;
        }
    </style>
</head>
<body>
    <main>
        <h1>Hello World</h1>
        <p>Laravel {{ app()->version() }}</p>
    </main>
</body>
</html>
