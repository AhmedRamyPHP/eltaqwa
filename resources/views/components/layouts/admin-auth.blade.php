<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <title>{{ $title ?? 'تسجيل الدخول — التقوى ستور' }}</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-eltaqwa.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/logo-eltaqwa.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body
    class="min-h-screen bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-950 text-slate-800 antialiased selection:bg-indigo-600 selection:text-white"
    style="font-family: 'Cairo', sans-serif;">
    <div class="relative min-h-screen flex items-center justify-center px-4 py-8 sm:py-10 overflow-x-clip">
        <div class="pointer-events-none absolute -top-24 -left-24 h-80 w-80 rounded-full bg-indigo-500/20 blur-3xl">
        </div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-80 w-80 rounded-full bg-violet-500/20 blur-3xl">
        </div>

        <main class="relative z-10 w-full max-w-5xl">
            {{ $slot }}
        </main>
    </div>

    @livewireScripts
</body>

</html>