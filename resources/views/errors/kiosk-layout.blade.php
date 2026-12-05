<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="60">
    <title>@yield('title')</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        html {
            color-scheme: dark;
            background-color: #000000;
            color: #f3f4f6;
        }

        body {
            margin: 0;
            padding: 1.5rem;
            min-height: 100vh;
            min-height: 100dvh;
            background-color: #000000;
            color: #f3f4f6;
            font-family: 'Instrument Sans', 'Inter', 'Roboto', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            -webkit-font-smoothing: antialiased;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        main {
            width: 100%;
            max-width: 28rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1rem;
        }

        .error-icon {
            width: 3rem;
            height: 3rem;
            color: #d1d5db;
            flex-shrink: 0;
        }

        .error-code {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 600;
            letter-spacing: 0.16em;
            color: #9ca3af;
        }

        h1 {
            margin: 0;
            font-size: clamp(1.375rem, 4.5vw, 2rem);
            font-weight: 600;
            line-height: 1.3;
            color: #ffffff;
            text-wrap: balance;
        }

        .error-note {
            margin: 0;
            font-size: 0.875rem;
            line-height: 1.5;
            color: #9ca3af;
        }
    </style>
</head>
<body>
    <main>
        @yield('icon')
        <p class="error-code">@yield('code')</p>
        <h1>@yield('message')</h1>
        <p class="error-note">Deze pagina ververst automatisch elke minuut.</p>
    </main>

    <script>
        window.setTimeout(function () {
            window.location.reload();
        }, 60000);
    </script>
</body>
</html>
