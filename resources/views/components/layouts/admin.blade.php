<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <title>{{ $title ?? 'لوحة التحكم — التقوى ستور' }}</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-eltaqwa.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    <style>
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }

        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
    </style>
</head>

@php
/*
 * عدّل المسارات هنا لو مختلفة عندك.
 * 'match' = الأنماط اللي تخلي الرابط يظهر "نشط" (دعم *).
 */
$nav = [
    [
        'label' => 'المبيعات',
        'long' => 'المبيعات والتحليلات',
        'href' => url('/admin-sales'),
        'match' => ['admin-sales*'],
        'icon' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
    ],
    [
        'label' => 'الطلبات',
        'long' => 'إدارة الطلبات',
        'href' => route('admin.orders'),
        'match' => ['admin-orders*'],
        'icon' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z',
    ],
    [
        'label' => 'الجملة',
        'long' => 'طلبات الجملة',
        'href' => route('admin.wholesale'),
        'match' => ['admin-wholesale*'],
        'badge' => (int) rescue(fn() => \App\Models\WholesaleRequest::where('status', 'new')->count(), 0, false),
        'icon' => 'M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z',
    ],
    [
        'label' => 'الفيديو',
        'long' => 'فيديوهات العروض',
        'href' => route('admin.videos'),
        'match' => ['admin-videos*'],
        'icon' => 'M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 010 1.972l-11.54 6.347a1.125 1.125 0 01-1.667-.986V5.653z',
    ],
    [
        'label' => 'المنتجات',
        'long' => 'المنتجات والتصنيفات',
        'href' => url('/admin-dashboard'),
        'match' => ['admin-dashboard*'],
        'icon' => 'M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z',
    ],
];
$isActive = fn(array $item) => request()->is(...$item['match']);
@endphp

<body class="bg-[#f8fafc] text-slate-800 antialiased selection:bg-indigo-600 selection:text-white"
    style="font-family: 'Cairo', sans-serif;">
    <div class="min-h-screen flex flex-col">

        <!-- الشريط العلوي -->
        <header
            class="sticky top-0 z-40 bg-gradient-to-l from-indigo-950 via-slate-900 to-slate-900 text-white shadow-lg shadow-slate-900/10">
            <div
                class="max-w-[1680px] mx-auto px-3.5 sm:px-6 lg:px-8 2xl:px-10 h-16 flex items-center justify-between gap-4">

                <!-- الشعار -->
                <a href="{{ $nav[0]['href'] }}" class="flex items-center gap-3 shrink-0">
                    <span
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white p-1 shadow-lg shadow-indigo-950/40 overflow-hidden">
                        <img src="{{ asset('images/logo-eltaqwa.png') }}" alt="التقوى ستور"
                            class="h-full w-full object-contain scale-110">
                    </span>
                    <span class="leading-tight">
                        <span class="flex items-center gap-2">
                            <span class="font-extrabold text-sm sm:text-base">التقوى ستور</span>
                            <span
                                class="text-[10px] sm:text-[11px] font-bold px-2 py-0.5 rounded-full bg-white/10 text-indigo-200 border border-white/15">Admin</span>
                        </span>
                        <span class="hidden sm:block text-[11px] text-slate-400 font-semibold">لوحة الإدارة</span>
                    </span>
                </a>

                <!-- التنقل (ديسكتوب / تابلت) -->
                <nav class="hidden md:flex items-center gap-1.5 rounded-2xl bg-white/10 border border-white/10 p-1">
                    @foreach ($nav as $item)
                        @php $active = $isActive($item); @endphp
                        <a href="{{ $item['href'] }}" @if ($active) aria-current="page" @endif
                            class="inline-flex items-center gap-2 px-4 lg:px-5 py-2 rounded-xl text-sm font-extrabold transition {{ $active ? 'bg-white text-indigo-700 shadow' : 'text-slate-300 hover:text-white hover:bg-white/10' }}">
                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="1.9">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            <span class="lg:hidden">{{ $item['label'] }}</span>
                            <span class="hidden lg:inline">{{ $item['long'] }}</span>
                            @if (!empty($item['badge']))
                                <span
                                    class="min-w-5 h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-black flex items-center justify-center">{{ $item['badge'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </nav>

                <!-- أزرار -->
                <div class="flex items-center gap-2 shrink-0">
                    <a href="/products" target="_blank" rel="noopener"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold bg-white text-indigo-700 hover:bg-indigo-50 active:scale-95 transition">
                        <span>فتح المتجر</span>
                        <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                        </svg>
                    </a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        @csrf
                        <button type="submit" title="تسجيل الخروج"
                            class="inline-flex items-center gap-1.5 h-9 sm:h-auto px-2.5 sm:px-3.5 sm:py-2 rounded-xl text-xs sm:text-sm font-bold bg-white/10 border border-white/15 text-slate-200 hover:bg-rose-500 hover:border-rose-500 hover:text-white active:scale-95 transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" />
                            </svg>
                            <span class="hidden sm:inline">خروج</span>
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <!-- المحتوى: كل صفحة بتحدد عرضها و padding بنفسها -->
        <main class="flex-1 w-full min-w-0 pb-24 md:pb-8">
            {{ $slot }}
        </main>
    </div>

    <!-- تنقل سفلي للموبايل -->
    <nav
        class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md border-t border-slate-200 shadow-[0_-4px_20px_rgba(15,23,42,0.06)] pb-[env(safe-area-inset-bottom)]">
        <div class="grid grid-cols-5 px-2 py-1.5">
            @foreach ($nav as $item)
                @php $active = $isActive($item); @endphp
                <a href="{{ $item['href'] }}" @if ($active) aria-current="page" @endif
                    class="flex flex-col items-center gap-1 py-1.5 rounded-xl text-[11px] font-extrabold transition {{ $active ? 'text-indigo-600' : 'text-slate-500' }}">
                    <span
                        class="relative flex h-8 w-14 items-center justify-center rounded-full transition {{ $active ? 'bg-indigo-50' : '' }}">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                        </svg>
                        @if (!empty($item['badge']))
                            <span
                                class="absolute -top-0.5 end-2 min-w-4 h-4 px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center">{{ $item['badge'] }}</span>
                        @endif
                    </span>
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>

    @livewireScripts
</body>

</html>