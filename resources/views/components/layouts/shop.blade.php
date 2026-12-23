<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'التقوى ستور — هدايا ومنتجات مطبوعة' }}</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-eltaqwa.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body class="bg-slate-50 text-slate-800 antialiased overflow-x-hidden selection:bg-indigo-600 selection:text-white"
    style="font-family: 'Cairo', sans-serif;">

    @php
$onWholesale = request()->is('wholesale*');
$onOffers = request()->is('offers*');
$maxDiscount = collect((array) config('shop.wholesale.tiers', []))->max();
    @endphp

    {{-- شريط تنبيه الجملة (بيظهر في كل الصفحات ما عدا صفحة الجملة نفسها) --}}
    @unless ($onWholesale || $onOffers)
        <a href="/wholesale"
            class="block bg-gradient-to-l from-indigo-700 via-violet-700 to-indigo-700 text-white text-center px-3 py-2 text-[11px] sm:text-sm font-bold hover:brightness-110 transition">
            🏷️ بتشتري بكميات كبيرة؟
            @if ($maxDiscount)
                خصم يوصل لحد {{ $maxDiscount }}%
            @endif
            <span class="underline underline-offset-4 decoration-white/60 whitespace-nowrap">اطلب جملة ←</span>
        </a>
    @endunless

<header class="sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-slate-200/80 overflow-x-clip">
    <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-2">
        <a href="{{ url('/') }}" class="inline-flex items-center gap-2 sm:gap-3 shrink-0 min-w-0">
            <span
                class="flex h-10 w-10 sm:h-12 sm:w-12 shrink-0 items-center justify-center rounded-xl sm:rounded-2xl bg-white p-1 ring-1 ring-slate-200/80 shadow-xs overflow-hidden">
                <img src="{{ asset('images/logo-eltaqwa.png') }}" alt="التقوى ستور"
                    class="h-full w-full object-contain scale-110">
            </span>
            <span class="font-black text-sm sm:text-xl tracking-tight text-slate-900 truncate">التقوى ستور</span>
        </a>

        <nav class="flex items-center gap-1 sm:gap-2.5 text-xs sm:text-sm font-bold shrink-0">
            <a href="/products"
                class="px-2.5 sm:px-4 py-1.5 rounded-full whitespace-nowrap transition {{ ($onWholesale || $onOffers) ? 'text-slate-600 hover:bg-slate-100' : 'bg-indigo-50 text-indigo-700' }}">
                المنتجات
            </a>
            <a href="/offers"
                class="px-2.5 sm:px-4 py-1.5 rounded-full whitespace-nowrap transition {{ $onOffers ? 'bg-rose-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100' }}">
                العروض
                <span class="hidden sm:inline">🔥</span>
            </a>
            <a href="/wholesale"
                class="px-2.5 sm:px-4 py-1.5 rounded-full whitespace-nowrap transition {{ $onWholesale ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100' }}">
                جملة
                <span
                    class="hidden md:inline text-[10px] font-extrabold bg-emerald-100 text-emerald-700 px-1.5 py-0.5 rounded-full me-0.5">خصومات</span>
            </a>
        </nav>
    </div>
</header>

    <main class="overflow-x-hidden">
        {{ $slot }}
    </main>

    @livewireScripts
</body>

</html>