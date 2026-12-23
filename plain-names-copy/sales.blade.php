<?php

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/*
 * الدفع عند الاستلام: الإيراد بيتحسب من الطلبات اللي حالتها «تم التسليم» بس،
 * وبتاريخ التسليم (delivered_at). الطلبات اللي لسه في الطريق بتظهر كمبيعات متوقعة،
 * والملغي والمرتجع بيظهروا منفصلين ومش بيدخلوا في المبيعات.
 */

new
    #[Layout('components.layouts.admin')]
    class extends Component {
    public int $days = 30;

    public function setDays(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
        unset($this->kpis, $this->trend, $this->topByQty, $this->topByRevenue, $this->categoryBreakdown, $this->statuses, $this->stagnant, $this->topCustomers, $this->losses);
    }

    protected function from(): \Carbon\CarbonInterface
    {
        return now()->subDays($this->days)->startOfDay();
    }

    protected function stats($from, $to): array
    {
        $orders = DB::table('orders')
            ->where('status', Order::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to])
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total),0) as r')
            ->first();

        $items = (int) DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', Order::DELIVERED)
            ->whereBetween('orders.delivered_at', [$from, $to])
            ->sum('order_items.quantity');

        $count = (int) $orders->c;
        $revenue = (float) $orders->r;

        return [
            'revenue' => $revenue,
            'orders' => $count,
            'items' => $items,
            'avg' => $count > 0 ? $revenue / $count : 0,
        ];
    }

    protected function change(float $now, float $before): ?float
    {
        if ($before <= 0) {
            return $now > 0 ? 100.0 : null;
        }
        return (($now - $before) / $before) * 100;
    }

    #[Computed]
    public function kpis(): array
    {
        $from = $this->from();
        $cur = $this->stats($from, now());
        $prev = $this->stats($from->copy()->subDays($this->days), $from->copy()->subSecond());

        return [
            'revenue' => ['value' => $cur['revenue'], 'change' => $this->change($cur['revenue'], $prev['revenue'])],
            'orders' => ['value' => $cur['orders'], 'change' => $this->change($cur['orders'], $prev['orders'])],
            'items' => ['value' => $cur['items'], 'change' => $this->change($cur['items'], $prev['items'])],
            'avg' => ['value' => $cur['avg'], 'change' => $this->change($cur['avg'], $prev['avg'])],
        ];
    }

    #[Computed]
    public function trend(): array
    {
        $from = $this->from();

        $rows = DB::table('orders')
            ->where('status', Order::DELIVERED)
            ->whereBetween('delivered_at', [$from, now()])
            ->selectRaw('DATE(delivered_at) as d, COALESCE(SUM(total),0) as r, COUNT(*) as c')
            ->groupBy('d')
            ->get()
            ->keyBy('d');

        $itemRows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', Order::DELIVERED)
            ->whereBetween('orders.delivered_at', [$from, now()])
            ->selectRaw('DATE(orders.delivered_at) as d, COALESCE(SUM(order_items.quantity),0) as q')
            ->groupBy('d')
            ->pluck('q', 'd');

        $out = [];
        for ($i = 0; $i < $this->days; $i++) {
            $date = $from->copy()->addDays($i);
            $key = $date->toDateString();
            $out[] = [
                'date' => $date,
                'revenue' => (float) ($rows[$key]->r ?? 0),
                'orders' => (int) ($rows[$key]->c ?? 0),
                'items' => (int) ($itemRows[$key] ?? 0),
            ];
        }
        return $out;
    }

    protected function topQuery()
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.status', Order::DELIVERED)
            ->whereBetween('orders.delivered_at', [$this->from(), now()])
            ->groupBy('products.id', 'products.name', 'products.image')
            ->selectRaw('products.id, products.name, products.image, SUM(order_items.quantity) as qty, SUM(order_items.quantity * order_items.price) as revenue');
    }

    #[Computed]
    public function topByQty()
    {
        return $this->topQuery()->orderByDesc('qty')->limit(5)->get();
    }

    #[Computed]
    public function topByRevenue()
    {
        return $this->topQuery()->orderByDesc('revenue')->limit(5)->get();
    }

    #[Computed]
    public function categoryBreakdown()
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('orders.status', Order::DELIVERED)
            ->whereBetween('orders.delivered_at', [$this->from(), now()])
            ->groupBy('categories.id', 'categories.name')
            ->selectRaw('categories.name, SUM(order_items.quantity) as qty, SUM(order_items.quantity * order_items.price) as revenue')
            ->orderByDesc('revenue')
            ->get();
    }

    #[Computed]
    public function statuses()
    {
        return DB::table('orders')
            ->whereBetween('created_at', [$this->from(), now()])
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as c')
            ->orderByDesc('c')
            ->get();
    }

    #[Computed]
    public function topCustomers()
    {
        return DB::table('orders')
            ->where('status', Order::DELIVERED)
            ->whereBetween('delivered_at', [$this->from(), now()])
            ->groupBy('customer_phone')
            ->selectRaw('customer_phone, MAX(customer_name) as name, COUNT(*) as c, SUM(total) as spent')
            ->orderByDesc('spent')
            ->limit(5)
            ->get();
    }

    /** طلبات لسه في الطريق (مبيعات متوقعة): بتتحسب دلوقتي بغض النظر عن الفترة. */
    #[Computed]
    public function pipeline(): array
    {
        $row = DB::table('orders')
            ->whereIn('status', Order::OPEN_STATUSES)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total),0) as v')
            ->first();

        return ['count' => (int) $row->c, 'value' => (float) $row->v];
    }

    /** الملغي والمرتجع للطلبات اللي اتعملت في الفترة. */
    #[Computed]
    public function losses(): array
    {
        $rows = DB::table('orders')
            ->whereIn('status', Order::LOST_STATUSES)
            ->whereBetween('created_at', [$this->from(), now()])
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as c, COALESCE(SUM(total),0) as v')
            ->get()
            ->keyBy('status');

        $out = [];
        foreach (Order::LOST_STATUSES as $st) {
            $out[$st] = ['count' => (int) ($rows[$st]->c ?? 0), 'value' => (float) ($rows[$st]->v ?? 0)];
        }

        return $out;
    }

    #[Computed]
    public function recentOrders()
    {
        return DB::table('orders')->latest('created_at')->limit(6)->get();
    }

    #[Computed]
    public function lowStock()
    {
        return Product::where('is_active', true)
            ->where('stock_quantity', '<=', 5)
            ->orderBy('stock_quantity')
            ->limit(5)
            ->get();
    }

    #[Computed]
    public function stagnant()
    {
        $from = $this->from();

        return Product::where('is_active', true)
            ->whereNotExists(function ($q) use ($from) {
                $q->select(DB::raw(1))
                    ->from('order_items')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->whereColumn('order_items.product_id', 'products.id')
                    ->where('orders.status', Order::DELIVERED)
                    ->where('orders.delivered_at', '>=', $from);
            })
            ->latest('id')
            ->limit(5)
            ->get();
    }
};
?>

@php
    $fmt = fn($n) => number_format((float) $n);
    $img = function ($path) {
        if (!filled($path)) {
            return null;
        }
        return \Illuminate\Support\Str::startsWith($path, ['http://', 'https://']) ? $path : asset($path);
    };

    // [التسمية, كلاس الشارة, لون النقطة, لون hex للدونات]
    $statusMap = collect(\App\Models\Order::META)->map(fn($m) => [$m['label'], $m['badge'], $m['dot'], $m['hex']])->all();
    $statusInfo = fn($s) => $statusMap[$s] ?? [$s, 'bg-slate-100 text-slate-700', 'bg-slate-400', '#94a3b8'];

    $trend = $this->trend;
    $trendCol = collect($trend);
    $peak = $trendCol->sortByDesc('revenue')->first();
    $activeDays = $trendCol->where('orders', '>', 0)->count();
    $dailyAvg = $days > 0 ? $trendCol->sum('revenue') / $days : 0;

    $chartData = $trendCol->map(fn($t) => [
        'label' => $t['date']->format('d/m'),
        'revenue' => $t['revenue'],
        'orders' => $t['orders'],
    ])->values();

    // تحليل أيام الأسبوع (متوسط الإيراد لكل يوم)
    $dayNames = [0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت'];
    $weekdays = collect(range(0, 6))->map(function ($d) use ($trendCol, $dayNames) {
        $rows = $trendCol->filter(fn($t) => $t['date']->dayOfWeek === $d);
        return [
            'name' => $dayNames[$d],
            'revenue' => (float) $rows->sum('revenue'),
            'orders' => (int) $rows->sum('orders'),
        ];
    });
    $maxWeekday = max(1, $weekdays->max('revenue'));
    $bestWeekday = $weekdays->sortByDesc('revenue')->first();

    $topQty = $this->topByQty;
    $topRev = $this->topByRevenue;
    $maxQty = max(1, (int) ($topQty->max('qty') ?? 1));
    $maxRevList = max(1, (float) ($topRev->max('revenue') ?? 1));
    $maxCatRevenue = max(1, (float) ($this->categoryBreakdown->max('revenue') ?? 1));
    $rank = ['bg-amber-400 text-white', 'bg-slate-400 text-white', 'bg-orange-400 text-white', 'bg-slate-100 text-slate-600', 'bg-slate-100 text-slate-600'];

    $kpis = $this->kpis;
    $totalRevenue = (float) $kpis['revenue']['value'];
    $top5Share = $totalRevenue > 0 ? ($topRev->sum('revenue') / $totalRevenue) * 100 : 0;

    $statusRows = $this->statuses;
    $totalStatuses = max(1, (int) $statusRows->sum('c'));
    $cancelledCount = (int) ($statusRows->firstWhere('status', 'cancelled')->c ?? 0);
    $returnedCount = (int) ($statusRows->firstWhere('status', 'returned')->c ?? 0);
    $cancelRate = ($cancelledCount / $totalStatuses) * 100;
    $returnRate = ($returnedCount / $totalStatuses) * 100;
    $pipeline = $this->pipeline;
    $losses = $this->losses;
    $acc = 0;
    $stops = [];
    foreach ($statusRows as $row) {
        $pct = ($row->c / $totalStatuses) * 100;
        $color = $statusInfo($row->status)[3];
        $stops[] = "{$color} {$acc}% " . ($acc + $pct) . '%';
        $acc += $pct;
    }
    $donut = count($stops) ? 'conic-gradient(' . implode(', ', $stops) . ')' : 'conic-gradient(#e2e8f0 0 100%)';

    $customers = $this->topCustomers;
    $repeatCustomers = $customers->where('c', '>', 1)->count();

    // Sparkline
    $spark = function (array $vals) {
        $n = count($vals);
        if ($n < 2) {
            return '';
        }
        $max = max(1, max($vals));
        $pts = [];
        foreach ($vals as $i => $v) {
            $x = ($i / ($n - 1)) * 100;
            $y = 26 - ($v / $max) * 24;
            $pts[] = round($x, 1) . ',' . round($y, 1);
        }
        return implode(' ', $pts);
    };
    $series = [
        'revenue' => $trendCol->pluck('revenue')->all(),
        'orders' => $trendCol->pluck('orders')->all(),
        'items' => $trendCol->pluck('items')->all(),
        'avg' => $trendCol->map(fn($t) => $t['orders'] > 0 ? $t['revenue'] / $t['orders'] : 0)->all(),
    ];

    $cards = [
        ['label' => 'المبيعات المحققة', 'key' => 'revenue', 'unit' => 'ج.م', 'tone' => 'indigo', 'stroke' => '#6366f1', 'icon' => 'M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['label' => 'عدد الطلبات', 'key' => 'orders', 'unit' => 'طلب', 'tone' => 'violet', 'stroke' => '#8b5cf6', 'icon' => 'M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007z'],
        ['label' => 'القطع المباعة', 'key' => 'items', 'unit' => 'قطعة', 'tone' => 'emerald', 'stroke' => '#10b981', 'icon' => 'M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z'],
        ['label' => 'متوسط قيمة الطلب', 'key' => 'avg', 'unit' => 'ج.م', 'tone' => 'amber', 'stroke' => '#f59e0b', 'icon' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z'],
    ];
    $tones = [
        'indigo' => 'bg-indigo-50 text-indigo-600 group-hover:bg-indigo-600 group-hover:text-white',
        'violet' => 'bg-violet-50 text-violet-600 group-hover:bg-violet-600 group-hover:text-white',
        'emerald' => 'bg-emerald-50 text-emerald-600 group-hover:bg-emerald-600 group-hover:text-white',
        'amber' => 'bg-amber-50 text-amber-600 group-hover:bg-amber-500 group-hover:text-white',
    ];
    $rangeFrom = $trend[0]['date']->format('d/m/Y');
    $rangeTo = end($trend)['date']->format('d/m/Y');
@endphp

<div class="p-3.5 sm:p-6 lg:p-8 2xl:p-10 space-y-5 sm:space-y-6 2xl:space-y-8 max-w-[1680px] mx-auto">

    <!-- Hero -->
    <section
        class="relative overflow-hidden rounded-3xl bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white shadow-xl shadow-slate-900/10">
        <div class="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-indigo-500/20 blur-3xl">
        </div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-64 w-64 rounded-full bg-violet-500/20 blur-3xl">
        </div>

        <div class="relative px-5 sm:px-8 py-6 sm:py-9">
            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-5">
                <div class="max-w-2xl">
                    <div
                        class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] sm:text-xs font-bold text-indigo-200 backdrop-blur-sm mb-3">
                        <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        تحليلات المبيعات
                    </div>
                    <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-snug">
                        نظرة شاملة على <span
                            class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-300 via-violet-300 to-fuchsia-300">مبيعاتك
                            وأدائك</span>
                    </h1>
                    <p class="mt-2 text-xs sm:text-base text-slate-300 leading-relaxed max-w-xl">
                        الأرقام بتحسب الطلبات اللي اتسلمت واتدفعت بس (دفع عند الاستلام)، وأي طلب لسه في الطريق بيظهر كمبيعات متوقعة.
                    </p>
                    <p class="mt-3 text-[11px] sm:text-xs font-bold text-slate-400" dir="ltr">{{ $rangeFrom }} →
                        {{ $rangeTo }}</p>
                </div>

                <div class="flex items-center gap-2 self-start lg:self-auto">
                    <div class="inline-flex rounded-2xl bg-white/10 border border-white/15 p-1 backdrop-blur-sm">
                        @foreach ([7 => '7 أيام', 30 => '30 يوم', 90 => '90 يوم'] as $d => $label)
                            <button type="button" wire:click="setDays({{ $d }})"
                                class="px-3.5 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-extrabold transition cursor-pointer {{ $days === $d ? 'bg-white text-indigo-700 shadow' : 'text-slate-200 hover:text-white' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <button type="button" wire:click="$refresh" title="تحديث البيانات"
                        class="h-10 w-10 flex items-center justify-center rounded-2xl bg-white/10 border border-white/15 text-slate-200 hover:text-white hover:bg-white/20 transition cursor-pointer">
                        <svg wire:loading.class="animate-spin" class="w-4 h-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M16.023 9.348h4.992V4.356M2.985 19.644v-4.992h4.992m-4.7 0a9 9 0 0014.85 3.36l2.88-2.87m-.001-6.13a9 9 0 00-14.85-3.36L2.98 9.65" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <div wire:loading.class="opacity-60" wire:target="setDays"
        class="space-y-5 sm:space-y-6 2xl:space-y-8 transition-opacity">

        <!-- KPIs -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-5 2xl:gap-7">
            @foreach ($cards as $card)
                @php
                    $k = $kpis[$card['key']];
                    $ch = $k['change'];
                    $pts = $spark($series[$card['key']]);
                @endphp
                <div
                    class="group bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs hover:shadow-lg hover:shadow-slate-200/70 hover:-translate-y-0.5 transition-all duration-300 overflow-hidden">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] sm:text-xs font-bold text-slate-500">{{ $card['label'] }}</span>
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition {{ $tones[$card['tone']] }}">
                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $card['icon'] }}" />
                            </svg>
                        </span>
                    </div>
                    <p class="mt-3 text-xl sm:text-2xl xl:text-3xl font-black text-slate-900 leading-none">
                        {{ $fmt($k['value']) }}
                        <span class="text-[11px] sm:text-xs font-bold text-slate-400">{{ $card['unit'] }}</span>
                    </p>
                    <div class="mt-3 flex items-center gap-1.5 text-[11px] sm:text-xs font-bold flex-wrap">
                        @if (is_null($ch))
                            <span class="text-slate-400">لا توجد فترة سابقة</span>
                        @else
                            <span dir="ltr"
                                class="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full {{ $ch >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                {{ $ch >= 0 ? '▲' : '▼' }} {{ number_format(abs($ch), 1) }}%
                            </span>
                            <span class="text-slate-400">عن الفترة السابقة</span>
                        @endif
                    </div>
                    @if ($pts)
                        <svg viewBox="0 0 100 28" preserveAspectRatio="none" class="mt-3 w-full h-8" dir="ltr">
                            <polygon points="0,28 {{ $pts }} 100,28" fill="{{ $card['stroke'] }}" fill-opacity="0.08" />
                            <polyline points="{{ $pts }}" fill="none" stroke="{{ $card['stroke'] }}" stroke-width="1.6"
                                stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                        </svg>
                    @endif
                </div>
            @endforeach
        </div>

        <!-- متوقع / ملغي / مرتجع -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-5 2xl:gap-7">
            <a href="{{ route('admin.orders') }}"
                class="group bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs hover:shadow-lg hover:shadow-slate-200/70 hover:-translate-y-0.5 transition-all duration-300">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] sm:text-xs font-bold text-slate-500">مبيعات متوقعة (في الطريق)</span>
                    <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                </div>
                <p class="mt-3 text-xl sm:text-2xl font-black text-slate-900 leading-none">{{ $fmt($pipeline['value']) }}
                    <span class="text-[11px] font-bold text-slate-400">ج.م</span></p>
                <p class="mt-2.5 text-[11px] sm:text-xs font-bold text-slate-400">{{ $pipeline['count'] }} طلب لسه ما اتسلمش · إدارة الطلبات ←</p>
            </a>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] sm:text-xs font-bold text-slate-500">طلبات ملغية</span>
                    <span class="h-2.5 w-2.5 rounded-full bg-rose-500"></span>
                </div>
                <p class="mt-3 text-xl sm:text-2xl font-black text-rose-600 leading-none">{{ $losses['cancelled']['count'] }}
                    <span class="text-[11px] font-bold text-slate-400">طلب</span></p>
                <p class="mt-2.5 text-[11px] sm:text-xs font-bold text-slate-400">بقيمة {{ $fmt($losses['cancelled']['value']) }} ج.م · {{ number_format($cancelRate, 1) }}% من الطلبات</p>
            </div>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] sm:text-xs font-bold text-slate-500">مرتجع / فشل التسليم</span>
                    <span class="h-2.5 w-2.5 rounded-full bg-orange-500"></span>
                </div>
                <p class="mt-3 text-xl sm:text-2xl font-black text-orange-600 leading-none">{{ $losses['returned']['count'] }}
                    <span class="text-[11px] font-bold text-slate-400">طلب</span></p>
                <p class="mt-2.5 text-[11px] sm:text-xs font-bold text-slate-400">بقيمة {{ $fmt($losses['returned']['value']) }} ج.م · {{ number_format($returnRate, 1) }}% من الطلبات</p>
            </div>
        </div>

        <!-- الرسم الرئيسي + الرؤى -->
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 sm:gap-6">
            <div wire:key="chart-{{ $days }}" wire:ignore x-data="{
                    metric: 'revenue',
                    pts: @js($chartData),
                    get max() { return Math.max(1, ...this.pts.map(p => p[this.metric])) },
                    fmt(n) { return Math.round(n).toLocaleString('en-US') }
                }"
                class="xl:col-span-2 bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm sm:text-base font-extrabold text-slate-900">أداء المبيعات اليومي</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            متوسط يومي {{ $fmt($dailyAvg) }} ج.م · أيام فيها مبيعات {{ $activeDays }} من {{ $days }}
                        </p>
                    </div>
                    <div class="inline-flex rounded-xl bg-slate-100 p-1">
                        <button type="button" @click="metric = 'revenue'"
                            :class="metric === 'revenue' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-500'"
                            class="px-3.5 py-1.5 rounded-lg text-xs font-extrabold transition cursor-pointer">الإيراد</button>
                        <button type="button" @click="metric = 'orders'"
                            :class="metric === 'orders' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-500'"
                            class="px-3.5 py-1.5 rounded-lg text-xs font-extrabold transition cursor-pointer">الطلبات</button>
                    </div>
                </div>

                <div dir="ltr" class="mt-6 flex gap-3">
                    <!-- محور Y -->
                    <div
                        class="flex flex-col justify-between h-52 sm:h-64 2xl:h-80 text-[10px] sm:text-[11px] font-semibold text-slate-400 text-right w-10 sm:w-12 shrink-0">
                        <span x-text="fmt(max)"></span>
                        <span x-text="fmt(max * 0.75)"></span>
                        <span x-text="fmt(max * 0.5)"></span>
                        <span x-text="fmt(max * 0.25)"></span>
                        <span>0</span>
                    </div>
                    <div class="relative flex-1 h-52 sm:h-64 2xl:h-80">
                        <div class="absolute inset-0 flex flex-col justify-between pointer-events-none">
                            @for ($g = 0; $g < 5; $g++)
                                <div class="border-t border-dashed border-slate-200"></div>
                            @endfor
                        </div>
                        <div class="relative h-full flex items-end gap-[2px] sm:gap-1">
                            <template x-for="(p, i) in pts" :key="i">
                                <div class="group/bar relative flex-1 h-full flex items-end">
                                    <div class="w-full rounded-t-md transition-all duration-300"
                                        :class="p[metric] > 0 ? 'bg-gradient-to-t from-indigo-600 to-violet-400 group-hover/bar:from-indigo-700 group-hover/bar:to-fuchsia-400' : 'bg-slate-200'"
                                        :style="`height: ${p[metric] > 0 ? Math.max(3, (p[metric] / max) * 100) : 1.5}%`">
                                    </div>
                                    <div
                                        class="pointer-events-none absolute bottom-full mb-2 left-1/2 -translate-x-1/2 z-10 hidden group-hover/bar:block whitespace-nowrap rounded-lg bg-slate-900 px-3 py-2 text-[11px] font-bold text-white shadow-xl">
                                        <div class="text-slate-300" x-text="p.label"></div>
                                        <div><span x-text="fmt(p.revenue)"></span> ج.م · <span x-text="p.orders"></span>
                                            طلب</div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
                <div dir="ltr"
                    class="mt-2 ms-[52px] sm:ms-[60px] flex justify-between text-[10px] sm:text-xs font-semibold text-slate-400">
                    <span>{{ $trend[0]['date']->format('d/m') }}</span>
                    <span>{{ $trend[intdiv(count($trend), 2)]['date']->format('d/m') }}</span>
                    <span>{{ end($trend)['date']->format('d/m') }}</span>
                </div>
            </div>

            <!-- رؤى سريعة -->
            <div
                class="bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white rounded-2xl sm:rounded-3xl p-5 sm:p-6 shadow-xl shadow-slate-900/10 relative overflow-hidden">
                <div
                    class="pointer-events-none absolute -top-16 -left-16 h-48 w-48 rounded-full bg-indigo-500/20 blur-3xl">
                </div>
                <div class="relative">
                    <h2 class="text-sm sm:text-base font-extrabold">رؤى سريعة</h2>
                    <ul class="mt-4 space-y-4 text-sm">
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-emerald-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                @if ($topQty->count())
                                    أكتر منتج مبيعًا: <strong class="text-white">{{ $topQty->first()->name }}</strong>
                                    ({{ $fmt($topQty->first()->qty) }} قطعة).
                                @else
                                    لسه مفيش مبيعات في الفترة دي.
                                @endif
                            </span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-violet-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                @if ($peak && $peak['revenue'] > 0)
                                    أعلى يوم مبيعات: <strong class="text-white">{{ $peak['date']->format('d/m') }}</strong>
                                    بإيراد {{ $fmt($peak['revenue']) }} ج.م.
                                @else
                                    مفيش يوم مميز لسه.
                                @endif
                            </span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-sky-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                @if ($bestWeekday && $bestWeekday['revenue'] > 0)
                                    أقوى يوم في الأسبوع: <strong class="text-white">{{ $bestWeekday['name'] }}</strong>.
                                @else
                                    لسه مفيش بيانات كفاية لأيام الأسبوع.
                                @endif
                            </span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-amber-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                @if ($this->categoryBreakdown->count())
                                    أقوى تصنيف: <strong
                                        class="text-white">{{ $this->categoryBreakdown->first()->name }}</strong>، وأعلى 5
                                    منتجات بتجيب {{ number_format($top5Share, 0) }}% من الإيراد.
                                @else
                                    مفيش بيانات تصنيفات.
                                @endif
                            </span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                نسبة الإلغاء {{ number_format($cancelRate, 1) }}% والمرتجع {{ number_format($returnRate, 1) }}%،
                                و{{ $this->lowStock->count() }} منتج مخزونه قليل،
                                و{{ $this->stagnant->count() }} منتج راكد.
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- أكتر المنتجات -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6">
            @foreach ([['أكتر المنتجات مبيعًا (بالكمية)', $topQty, 'qty'], ['أعلى المنتجات إيرادًا', $topRev, 'revenue']] as [$title, $list, $mode])
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100">
                        <h2 class="text-sm sm:text-base font-extrabold text-slate-900">{{ $title }}</h2>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @forelse ($list as $i => $p)
                            @php
                                $image = $img($p->image);
                                $ratio = $mode === 'qty' ? ($p->qty / $maxQty) * 100 : ($p->revenue / $maxRevList) * 100;
                            @endphp
                            <div class="flex items-center gap-3.5 px-4 sm:px-5 py-3.5 hover:bg-slate-50/70 transition">
                                <span
                                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-black {{ $rank[$i] ?? $rank[4] }}">{{ $i + 1 }}</span>
                                <div
                                    class="h-12 w-12 shrink-0 overflow-hidden rounded-xl bg-slate-100 border border-slate-200/80">
                                    @if ($image)
                                        <img src="{{ $image }}" alt="{{ $p->name }}" loading="lazy"
                                            onerror="this.style.display='none'" class="h-full w-full object-cover">
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-extrabold text-slate-900 truncate">{{ $p->name }}</span>
                                        <span class="text-sm font-black text-slate-900 whitespace-nowrap">
                                            @if ($mode === 'qty')
                                                {{ $fmt($p->qty) }} <span class="text-[11px] font-bold text-slate-400">قطعة</span>
                                            @else
                                                {{ $fmt($p->revenue) }} <span
                                                    class="text-[11px] font-bold text-slate-400">ج.م</span>
                                            @endif
                                        </span>
                                    </div>
                                    <div class="mt-2 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                        <div class="h-full rounded-full bg-gradient-to-l from-indigo-500 to-violet-500"
                                            style="width: {{ max(4, $ratio) }}%"></div>
                                    </div>
                                    <p class="mt-1 text-[11px] text-slate-400 font-semibold">
                                        @if ($mode === 'qty')
                                            إيراد {{ $fmt($p->revenue) }} ج.م
                                        @else
                                            {{ $fmt($p->qty) }} قطعة مباعة
                                        @endif
                                    </p>
                                </div>
                            </div>
                        @empty
                            <div class="p-10 text-center text-sm font-bold text-slate-400">لا توجد مبيعات في هذه الفترة.</div>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>

        <!-- التصنيفات + أيام الأسبوع + حالة الطلبات -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 sm:gap-6">
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">المبيعات حسب التصنيف</h2>
                <div class="mt-5 space-y-4">
                    @forelse ($this->categoryBreakdown as $cat)
                        <div>
                            <div class="flex items-center justify-between gap-2 text-xs sm:text-sm">
                                <span class="font-extrabold text-slate-800 truncate">{{ $cat->name }}</span>
                                <span class="font-bold text-slate-500 whitespace-nowrap">{{ $fmt($cat->revenue) }}
                                    ج.م</span>
                            </div>
                            <div class="mt-1.5 h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full bg-gradient-to-l from-indigo-500 to-fuchsia-400"
                                    style="width: {{ max(4, ($cat->revenue / $maxCatRevenue) * 100) }}%"></div>
                            </div>
                            <p class="mt-1 text-[11px] text-slate-400 font-semibold">{{ $fmt($cat->qty) }} قطعة</p>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm font-bold text-slate-400">لا توجد بيانات.</p>
                    @endforelse
                </div>
            </div>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">المبيعات حسب أيام الأسبوع</h2>
                <div class="mt-5 space-y-3">
                    @foreach ($weekdays as $w)
                        <div class="flex items-center gap-3">
                            <span
                                class="w-14 shrink-0 text-xs font-bold {{ $bestWeekday && $w['name'] === $bestWeekday['name'] && $w['revenue'] > 0 ? 'text-indigo-700' : 'text-slate-600' }}">{{ $w['name'] }}</span>
                            <div class="flex-1 h-5 rounded-lg bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-lg {{ $bestWeekday && $w['name'] === $bestWeekday['name'] && $w['revenue'] > 0 ? 'bg-gradient-to-l from-indigo-600 to-violet-500' : 'bg-indigo-200' }}"
                                    style="width: {{ $w['revenue'] > 0 ? max(4, ($w['revenue'] / $maxWeekday) * 100) : 0 }}%">
                                </div>
                            </div>
                            <span
                                class="w-16 shrink-0 text-left text-[11px] font-bold text-slate-500">{{ $fmt($w['revenue']) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">حالة الطلبات</h2>
                <div class="mt-5 flex items-center gap-5">
                    <div class="relative h-28 w-28 sm:h-32 sm:w-32 shrink-0 rounded-full"
                        style="background: {{ $donut }}">
                        <div
                            class="absolute inset-[18%] rounded-full bg-white flex flex-col items-center justify-center">
                            <span
                                class="text-xl sm:text-2xl font-black text-slate-900 leading-none">{{ $fmt($statusRows->sum('c')) }}</span>
                            <span class="text-[10px] font-bold text-slate-400 mt-1">طلب</span>
                        </div>
                    </div>
                    <div class="flex-1 space-y-2.5 min-w-0">
                        @forelse ($statusRows as $s)
                            @php [$label, $badge, $dot] = $statusInfo($s->status); @endphp
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="inline-flex items-center gap-2 font-bold text-slate-700 truncate">
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $dot }}"></span>{{ $label }}
                                </span>
                                <span class="font-black text-slate-900">{{ $s->c }}</span>
                            </div>
                        @empty
                            <p class="text-sm font-bold text-slate-400">لا توجد طلبات.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <!-- أفضل العملاء + تنبيهات المخزون -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 sm:gap-6">
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm sm:text-base font-extrabold text-slate-900">أفضل العملاء</h2>
                    <span
                        class="text-[11px] font-bold text-indigo-600 bg-indigo-50 px-2.5 py-1 rounded-full">{{ $repeatCustomers }}
                        عميل متكرر</span>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($customers as $c)
                        <div class="flex items-center gap-3 px-4 sm:px-5 py-3">
                            <span
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-500 text-white text-sm font-black">
                                {{ \Illuminate\Support\Str::substr($c->name, 0, 1) }}
                            </span>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-extrabold text-slate-900 truncate">{{ $c->name }}</p>
                                <p class="text-[11px] text-slate-400 font-semibold">{{ $c->c }}
                                    {{ $c->c > 1 ? 'طلبات' : 'طلب' }}</p>
                            </div>
                            <span class="text-sm font-black text-slate-900 whitespace-nowrap">{{ $fmt($c->spent) }} <span
                                    class="text-[11px] text-slate-400 font-bold">ج.م</span></span>
                        </div>
                    @empty
                        <div class="p-8 text-center text-sm font-bold text-slate-400">لا توجد بيانات عملاء.</div>
                    @endforelse
                </div>
            </div>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm sm:text-base font-extrabold text-slate-900">مخزون يحتاج تدخل</h2>
                    <span class="text-[11px] font-bold text-rose-600 bg-rose-50 px-2.5 py-1 rounded-full">أقل من 6
                        قطع</span>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($this->lowStock as $p)
                        <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-3">
                            <span class="text-sm font-bold text-slate-800 truncate">{{ $p->name }}</span>
                            <span
                                class="shrink-0 px-2.5 py-1 rounded-full text-xs font-extrabold {{ (int) $p->stock_quantity === 0 ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700' }}">
                                {{ (int) $p->stock_quantity === 0 ? 'نفذت' : $p->stock_quantity . ' قطع' }}
                            </span>
                        </div>
                    @empty
                        <div class="p-8 text-center text-sm font-bold text-emerald-600">كل المنتجات مخزونها كويس 👌</div>
                    @endforelse
                </div>
            </div>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm sm:text-base font-extrabold text-slate-900">منتجات راكدة</h2>
                    <span class="text-[11px] font-bold text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">ما
                        اتباعتش</span>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($this->stagnant as $p)
                        <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-3">
                            <span class="text-sm font-bold text-slate-800 truncate">{{ $p->name }}</span>
                            <span class="shrink-0 text-xs font-bold text-slate-500">{{ $fmt($p->price) }} ج.م</span>
                        </div>
                    @empty
                        <div class="p-8 text-center text-sm font-bold text-emerald-600">كل المنتجات النشطة اتباعت 🎉</div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- آخر الطلبات -->
        <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">آخر الطلبات</h2>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($this->recentOrders as $o)
                    @php [$label, $badge] = $statusInfo($o->status); @endphp
                    <div
                        class="flex items-center justify-between gap-3 px-4 sm:px-5 py-3.5 hover:bg-slate-50/70 transition">
                        <div class="flex items-center gap-3 min-w-0">
                            <span
                                class="hidden sm:flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-xs font-black text-slate-600">#{{ $o->id }}</span>
                            <div class="min-w-0">
                                <p class="text-sm font-extrabold text-slate-900 truncate">
                                    <span class="sm:hidden text-slate-400">#{{ $o->id }} ·</span>
                                    {{ $o->customer_name ?? 'عميل' }}
                                </p>
                                <p class="text-[11px] sm:text-xs text-slate-400 font-semibold mt-0.5">
                                    {{ \Illuminate\Support\Carbon::parse($o->created_at)->format('d/m/Y · h:i A') }}
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 shrink-0">
                            <span
                                class="px-2.5 py-1 rounded-full text-[11px] sm:text-xs font-extrabold {{ $badge }}">{{ $label }}</span>
                            <span class="text-sm font-black text-slate-900 whitespace-nowrap">{{ $fmt($o->total) }} <span
                                    class="text-[11px] text-slate-400 font-bold">ج.م</span></span>
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-sm font-bold text-slate-400">لا توجد طلبات لسه.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>