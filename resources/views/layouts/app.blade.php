<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Panel') · Ripper Gym</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { ripper: { DEFAULT: '#FACC15', dark: '#0A0A0A', card: '#141414', line: '#262626' } } } } }
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
    @stack('head')
</head>
<body class="bg-ripper-dark text-neutral-100 min-h-screen antialiased">
    @yield('contenido')
    @stack('scripts')
</body>
</html>
