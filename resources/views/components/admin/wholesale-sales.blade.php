<?php

use App\Models\WholesaleRequest;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/*
 * مبيعات الجملة (منفصلة تمامًا عن مبيعات القطاعي).
 * المبيعات المحققة = صفقات حالتها "تم التسليم" فقط، بتاريخ التسليم وبالسعر المتفق عليه
 * (final_total لو اتحدد، وإلا الإجمالي التقديري).
 */
new
    #[Layout('components.layouts.admin')]
    class extends Component {
    public int $days = 30;

    public function setDays(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
        unset($this->kpis, $this->trend, $this->deals, $this->products, $this->merchants, $this->tiers, $this->funnel, $this->statuses);
    }

    protected function from(): \Carbon\CarbonInterface
    {
        return now()->subDays($this->days)->startOfDay();
    }

    /** صفقات اتسلّمت في الفترة. */
    protected function delivered($from, $to)
    {
        return WholesaleRequest::query()
            ->where('status', WholesaleRequest::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to]);
    }

    protected function stats($from, $to): array
    {
        $rows = $this->delivered($from, $to)->get(['total', 'final_total', 'total_quantity']);

        $count = $rows->count();
        $revenue = (float) $rows->sum(fn ($r) => $r->final_total ?? $r->total);

        return [
            'revenue' => $revenue,
            'deals' => $count,
            'pieces' => (int) $rows->sum('total_quantity'),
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

        return collect($cur)->map(fn ($v, $k) => ['value' => $v, 'change' => $this->change($v, $prev[$k])])->all();
    }

    #[Computed]
    public function trend(): array
    {
        $from = $this->from();
        $rows = $this->delivered($from, now())->get(['total', 'final_total', 'total_quantity', 'delivered_at'])
            ->groupBy(fn ($r) => $r->delivered_at->toDateString());

        $out = [];
        for ($i = 0; $i < $this->days; $i++) {
            $date = $from->copy()->addDays($i);
            $day = $rows[$date->toDateString()] ?? collect();
            $out[] = [
                'date' => $date,
                'revenue' => (float) $day->sum(fn ($r) => $r->final_total ?? $r->total),
                'orders' => $day->count(),
                'pieces' => (int) $day->sum('total_quantity'),
            ];
        }
        return $out;
    }

    /** الصفقات المسلّمة بالتفصيل (للأصناف والتجار والشرائح). */
    #[Computed]
    public function deals()
    {
        return $this->delivered($this->from(), now())->latest('delivered_at')->get();
    }

    #[Computed]
    public function products()
    {
        $map = [];
        foreach ($this->deals as $d) {
            // لو اتفقنا على سعر مختلف عن التقديري، نوزّع الفرق على الأصناف بنفس النسبة
            $ratio = $d->total > 0 ? $d->amount() / (float) $d->total : 1;
            foreach ($d->items as $i) {
                $key = $i['product_id'] ?? $i['name'];
                $map[$key] ??= ['name' => $i['name'], 'qty' => 0, 'revenue' => 0.0];
                $map[$key]['qty'] += (int) $i['quantity'];
                $map[$key]['revenue'] += (float) $i['line_total'] * $ratio;
            }
        }
        return collect($map)->values();
    }

    #[Computed]
    public function merchants()
    {
        return $this->deals->groupBy('phone')->map(fn ($g) => [
            'name' => $g->first()->business_name ?: $g->first()->customer_name,
            'phone' => $g->first()->phone,
            'deals' => $g->count(),
            'pieces' => (int) $g->sum('total_quantity'),
            'spent' => (float) $g->sum(fn ($r) => $r->amount()),
        ])->sortByDesc('spent')->values()->take(5);
    }

    /** توزيع الصفقات على شرائح الخصم. */
    #[Computed]
    public function tiers()
    {
        return $this->deals->groupBy(fn ($d) => (string) (float) $d->discount_percent)->map(fn ($g, $p) => [
            'percent' => (float) $p,
            'deals' => $g->count(),
            'pieces' => (int) $g->sum('total_quantity'),
            'revenue' => (float) $g->sum(fn ($r) => $r->amount()),
        ])->sortBy('percent')->values();
    }

    /** مبيعات متوقعة وخسائر + معدل التحويل. */
    #[Computed]
    public function funnel(): array
    {
        $amount = DB::raw('COALESCE(final_total, total)');
        $sum = fn (array $st) => (float) DB::table('wholesale_requests')->whereIn('status', $st)->sum($amount);
        $cnt = fn (array $st) => (int) DB::table('wholesale_requests')->whereIn('status', $st)->count();

        $from = $this->from();
        $inPeriod = DB::table('wholesale_requests')->whereBetween('created_at', [$from, now()]);
        $received = (clone $inPeriod)->count();
        $agreed = (clone $inPeriod)->whereIn('status', [...WholesaleRequest::CONFIRMED_OPEN, WholesaleRequest::DELIVERED])->count();
        $delivered = (clone $inPeriod)->where('status', WholesaleRequest::DELIVERED)->count();

        $lost = fn (string $s) => [
            'count' => (int) DB::table('wholesale_requests')->where('status', $s)->whereBetween('created_at', [$from, now()])->count(),
            'value' => (float) DB::table('wholesale_requests')->where('status', $s)->whereBetween('created_at', [$from, now()])->sum($amount),
        ];

        return [
            'negotiating' => ['count' => $cnt(WholesaleRequest::NEGOTIATING), 'value' => $sum(WholesaleRequest::NEGOTIATING)],
            'confirmed' => ['count' => $cnt(WholesaleRequest::CONFIRMED_OPEN), 'value' => $sum(WholesaleRequest::CONFIRMED_OPEN)],
            'lost' => $lost(WholesaleRequest::LOST),
            'cancelled' => $lost(WholesaleRequest::CANCELLED),
            'returned' => $lost(WholesaleRequest::RETURNED),
            'received' => $received,
            'agreed' => $agreed,
            'delivered' => $delivered,
        ];
    }

    #[Computed]
    public function statuses()
    {
        return DB::table('wholesale_requests')
            ->whereBetween('created_at', [$this->from(), now()])
            ->groupBy('status')->selectRaw('status, COUNT(*) as c')->orderByDesc('c')->get();
    }

    #[Computed]
    public function recent()
    {
        return WholesaleRequest::where('status', WholesaleRequest::DELIVERED)->latest('delivered_at')->limit(6)->get();
    }
};
?>

@php
    $M = \App\Models\WholesaleRequest::class;
    $fmt = fn ($n) => number_format((float) $n);

    $trend = $this->trend;
    $trendCol = collect($trend);
    $peak = $trendCol->sortByDesc('revenue')->first();
    $activeDays = $trendCol->where('orders', '>', 0)->count();
    $dailyAvg = $days > 0 ? $trendCol->sum('revenue') / $days : 0;
    $chartData = $trendCol->map(fn ($t) => ['label' => $t['date']->format('d/m'), 'revenue' => $t['revenue'], 'orders' => $t['orders']])->values();

    $kpis = $this->kpis;
    $funnel = $this->funnel;
    $products = $this->products;
    $topQty = $products->sortByDesc('qty')->values()->take(5);
    $topRev = $products->sortByDesc('revenue')->values()->take(5);
    $maxQty = max(1, (int) ($topQty->max('qty') ?? 1));
    $maxRev = max(1, (float) ($topRev->max('revenue') ?? 1));
    $rank = ['bg-amber-400 text-white', 'bg-slate-400 text-white', 'bg-orange-400 text-white', 'bg-slate-100 text-slate-600', 'bg-slate-100 text-slate-600'];
    $merchants = $this->merchants;
    $tiers = $this->tiers;
    $maxTierRev = max(1, (float) ($tiers->max('revenue') ?? 1));
    $conv = $funnel['received'] > 0 ? ($funnel['delivered'] / $funnel['received']) * 100 : 0;
    $agreeRate = $funnel['received'] > 0 ? ($funnel['agreed'] / $funnel['received']) * 100 : 0;

    $statusRows = $this->statuses;
    $totalStatuses = max(1, (int) $statusRows->sum('c'));
    $acc = 0; $stops = [];
    foreach ($statusRows as $row) {
        $pct = ($row->c / $totalStatuses) * 100;
        $stops[] = $M::meta($row->status)['hex'] . " {$acc}% " . ($acc + $pct) . '%';
        $acc += $pct;
    }
    $donut = count($stops) ? 'conic-gradient(' . implode(', ', $stops) . ')' : 'conic-gradient(#e2e8f0 0 100%)';

    $spark = function (array $vals) {
        $n = count($vals);
        if ($n < 2) return '';
        $max = max(1, max($vals));
        $pts = [];
        foreach ($vals as $i => $v) {
            $pts[] = round(($i / ($n - 1)) * 100, 1) . ',' . round(26 - ($v / $max) * 24, 1);
        }
        return implode(' ', $pts);
    };
    $series = [
        'revenue' => $trendCol->pluck('revenue')->all(),
        'deals' => $trendCol->pluck('orders')->all(),
        'pieces' => $trendCol->pluck('pieces')->all(),
        'avg' => $trendCol->map(fn ($t) => $t['orders'] > 0 ? $t['revenue'] / $t['orders'] : 0)->all(),
    ];
    $cards = [
        ['label' => 'مبيعات الجملة المحققة', 'key' => 'revenue', 'unit' => 'ج.م', 'stroke' => '#6366f1', 'tone' => 'bg-indigo-50 text-indigo-600'],
        ['label' => 'صفقات اتسلّمت', 'key' => 'deals', 'unit' => 'صفقة', 'stroke' => '#8b5cf6', 'tone' => 'bg-violet-50 text-violet-600'],
        ['label' => 'قطع اتباعت جملة', 'key' => 'pieces', 'unit' => 'قطعة', 'stroke' => '#10b981', 'tone' => 'bg-emerald-50 text-emerald-600'],
        ['label' => 'متوسط قيمة الصفقة', 'key' => 'avg', 'unit' => 'ج.م', 'stroke' => '#f59e0b', 'tone' => 'bg-amber-50 text-amber-600'],
    ];
    $rangeFrom = $trend[0]['date']->format('d/m/Y');
    $rangeTo = end($trend)['date']->format('d/m/Y');
@endphp

<div class="p-3.5 sm:p-6 lg:p-8 2xl:p-10 space-y-5 sm:space-y-6 2xl:space-y-8 max-w-[1680px] mx-auto">

    <!-- Hero -->
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white shadow-xl shadow-slate-900/10">
        <div class="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-indigo-500/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-64 w-64 rounded-full bg-violet-500/20 blur-3xl"></div>
        <div class="relative px-5 sm:px-8 py-6 sm:py-9 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] sm:text-xs font-bold text-indigo-200">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    تحليلات مبيعات الجملة
                </span>
                @include('components.admin.partials.wholesale-tabs')
            </div>

            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-5">
                <div class="max-w-2xl">
                    <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-snug">
                        مبيعات <span class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-300 via-violet-300 to-fuchsia-300">التجار والجملة</span>
                    </h1>
                    <p class="mt-2 text-xs sm:text-base text-slate-300 leading-relaxed">
                        مين اشترى بكام، وأنهي منتجات واتباعت بكميات، وأنهي شريحة خصم بتجيب أكتر. بتتحسب لما الصفقة تتسلّم بس.
                    </p>
                    <p class="mt-3 text-[11px] sm:text-xs font-bold text-slate-400" dir="ltr">{{ $rangeFrom }} → {{ $rangeTo }}</p>
                </div>
                <div class="inline-flex self-start lg:self-auto rounded-2xl bg-white/10 border border-white/15 p-1 backdrop-blur-sm">
                    @foreach ([7 => '7 أيام', 30 => '30 يوم', 90 => '90 يوم'] as $d => $label)
                        <button type="button" wire:click="setDays({{ $d }})"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-extrabold transition cursor-pointer {{ $days === $d ? 'bg-white text-indigo-700 shadow' : 'text-slate-200 hover:text-white' }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <div wire:loading.class="opacity-60" wire:target="setDays" class="space-y-5 sm:space-y-6 2xl:space-y-8 transition-opacity">

        <!-- KPIs -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-5 2xl:gap-7">
            @foreach ($cards as $card)
                @php $k = $kpis[$card['key']]; $ch = $k['change']; $pts = $spark($series[$card['key']]); @endphp
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs hover:shadow-lg hover:shadow-slate-200/70 hover:-translate-y-0.5 transition-all duration-300 overflow-hidden">
                    <span class="text-[11px] sm:text-xs font-bold text-slate-500">{{ $card['label'] }}</span>
                    <p class="mt-3 text-xl sm:text-2xl xl:text-3xl font-black text-slate-900 leading-none">{{ $fmt($k['value']) }}
                        <span class="text-[11px] sm:text-xs font-bold text-slate-400">{{ $card['unit'] }}</span></p>
                    <div class="mt-3 flex items-center gap-1.5 text-[11px] sm:text-xs font-bold flex-wrap">
                        @if (is_null($ch))
                            <span class="text-slate-400">لا توجد فترة سابقة</span>
                        @else
                            <span dir="ltr" class="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full {{ $ch >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ $ch >= 0 ? '▲' : '▼' }} {{ number_format(abs($ch), 1) }}%</span>
                            <span class="text-slate-400">عن الفترة السابقة</span>
                        @endif
                    </div>
                    @if ($pts)
                        <svg viewBox="0 0 100 28" preserveAspectRatio="none" class="mt-3 w-full h-8" dir="ltr">
                            <polygon points="0,28 {{ $pts }} 100,28" fill="{{ $card['stroke'] }}" fill-opacity="0.08" />
                            <polyline points="{{ $pts }}" fill="none" stroke="{{ $card['stroke'] }}" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                        </svg>
                    @endif
                </div>
            @endforeach
        </div>

        <!-- متوقع / خسائر -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-5">
            @foreach ([
                ['في التفاوض', $funnel['negotiating'], 'جديد وتم التواصل', 'bg-sky-50 text-sky-700 border-sky-200'],
                ['متفق عليها (جاري التنفيذ)', $funnel['confirmed'], 'اتفاق / تجهيز / شحن، متوقع يتحقق', 'bg-violet-50 text-violet-700 border-violet-200'],
                ['مرفوضة / ملغاة', ['count' => $funnel['lost']['count'] + $funnel['cancelled']['count'], 'value' => $funnel['lost']['value'] + $funnel['cancelled']['value']], 'في الفترة المختارة', 'bg-slate-50 text-slate-600 border-slate-200'],
                ['مرتجعة', $funnel['returned'], 'في الفترة المختارة', 'bg-orange-50 text-orange-700 border-orange-200'],
            ] as [$label, $v, $hint, $cls])
                <div class="rounded-2xl sm:rounded-3xl border p-4 sm:p-5 {{ $cls }}">
                    <p class="text-xs font-extrabold">{{ $label }}</p>
                    <p class="mt-2 text-xl sm:text-2xl font-black text-slate-900">{{ $fmt($v['value']) }} <span class="text-xs font-bold text-slate-400">ج.م</span></p>
                    <p class="mt-1 text-[11px] font-bold opacity-80">{{ $v['count'] }} صفقة · {{ $hint }}</p>
                </div>
            @endforeach
        </div>

        <!-- الرسم + الرؤى -->
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 sm:gap-6">
            <div wire:key="wchart-{{ $days }}" wire:ignore x-data="{
                    metric: 'revenue',
                    pts: @js($chartData),
                    get max() { return Math.max(1, ...this.pts.map(p => p[this.metric])) },
                    fmt(n) { return Math.round(n).toLocaleString('en-US') }
                }" class="xl:col-span-2 bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm sm:text-base font-extrabold text-slate-900">مبيعات الجملة اليومية</h2>
                        <p class="text-xs text-slate-500 mt-0.5">متوسط يومي {{ $fmt($dailyAvg) }} ج.م · أيام فيها تسليم {{ $activeDays }} من {{ $days }}</p>
                    </div>
                    <div class="inline-flex rounded-xl bg-slate-100 p-1">
                        <button type="button" @click="metric = 'revenue'" :class="metric === 'revenue' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-500'" class="px-3.5 py-1.5 rounded-lg text-xs font-extrabold transition cursor-pointer">الإيراد</button>
                        <button type="button" @click="metric = 'orders'" :class="metric === 'orders' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-500'" class="px-3.5 py-1.5 rounded-lg text-xs font-extrabold transition cursor-pointer">الصفقات</button>
                    </div>
                </div>
                <div dir="ltr" class="mt-6 flex gap-3">
                    <div class="flex flex-col justify-between h-52 sm:h-64 2xl:h-80 text-[10px] sm:text-[11px] font-semibold text-slate-400 text-right w-10 sm:w-12 shrink-0">
                        <span x-text="fmt(max)"></span><span x-text="fmt(max * 0.75)"></span><span x-text="fmt(max * 0.5)"></span><span x-text="fmt(max * 0.25)"></span><span>0</span>
                    </div>
                    <div class="relative flex-1 h-52 sm:h-64 2xl:h-80">
                        <div class="absolute inset-0 flex flex-col justify-between pointer-events-none">
                            @for ($g = 0; $g < 5; $g++)<div class="border-t border-dashed border-slate-200"></div>@endfor
                        </div>
                        <div class="relative h-full flex items-end gap-[2px] sm:gap-1">
                            <template x-for="(p, i) in pts" :key="i">
                                <div class="group/bar relative flex-1 h-full flex items-end">
                                    <div class="w-full rounded-t-md transition-all duration-300"
                                        :class="p[metric] > 0 ? 'bg-gradient-to-t from-indigo-600 to-violet-400 group-hover/bar:from-indigo-700 group-hover/bar:to-fuchsia-400' : 'bg-slate-200'"
                                        :style="`height: ${p[metric] > 0 ? Math.max(3, (p[metric] / max) * 100) : 1.5}%`"></div>
                                    <div class="pointer-events-none absolute bottom-full mb-2 left-1/2 -translate-x-1/2 z-10 hidden group-hover/bar:block whitespace-nowrap rounded-lg bg-slate-900 px-3 py-2 text-[11px] font-bold text-white shadow-xl">
                                        <div class="text-slate-300" x-text="p.label"></div>
                                        <div><span x-text="fmt(p.revenue)"></span> ج.م · <span x-text="p.orders"></span> صفقة</div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
                <div dir="ltr" class="mt-2 ms-[52px] sm:ms-[60px] flex justify-between text-[10px] sm:text-xs font-semibold text-slate-400">
                    <span>{{ $trend[0]['date']->format('d/m') }}</span>
                    <span>{{ $trend[intdiv(count($trend), 2)]['date']->format('d/m') }}</span>
                    <span>{{ end($trend)['date']->format('d/m') }}</span>
                </div>
            </div>

            <div class="bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white rounded-2xl sm:rounded-3xl p-5 sm:p-6 shadow-xl shadow-slate-900/10 relative overflow-hidden">
                <div class="pointer-events-none absolute -top-16 -left-16 h-48 w-48 rounded-full bg-indigo-500/20 blur-3xl"></div>
                <div class="relative">
                    <h2 class="text-sm sm:text-base font-extrabold">رؤى سريعة</h2>
                    <ul class="mt-4 space-y-4 text-sm">
                        <li class="flex gap-3"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-emerald-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                @if ($topQty->count()) أكتر منتج بيتباع جملة: <strong class="text-white">{{ $topQty->first()['name'] }}</strong> ({{ $fmt($topQty->first()['qty']) }} قطعة).
                                @else لسه مفيش صفقات اتسلّمت في الفترة دي. @endif
                            </span></li>
                        <li class="flex gap-3"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-violet-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                @if ($merchants->count()) أكبر تاجر: <strong class="text-white">{{ $merchants->first()['name'] }}</strong> بـ {{ $fmt($merchants->first()['spent']) }} ج.م.
                                @else مفيش تجار لسه. @endif
                            </span></li>
                        <li class="flex gap-3"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-sky-400"></span>
                            <span class="text-slate-200 leading-relaxed">
                                @if ($peak && $peak['revenue'] > 0) أعلى يوم تسليم: <strong class="text-white">{{ $peak['date']->format('d/m') }}</strong> بإيراد {{ $fmt($peak['revenue']) }} ج.م.
                                @else مفيش يوم مميز لسه. @endif
                            </span></li>
                        <li class="flex gap-3"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-amber-400"></span>
                            <span class="text-slate-200 leading-relaxed">من {{ $funnel['received'] }} طلب عرض سعر: {{ number_format($agreeRate, 0) }}% اتفقنا عليهم، و{{ number_format($conv, 0) }}% اتسلّموا ودفعوا.</span></li>
                        <li class="flex gap-3"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-400"></span>
                            <span class="text-slate-200 leading-relaxed">{{ $fmt($funnel['confirmed']['value']) }} ج.م متفق عليها وجاري تنفيذها، و{{ $fmt($funnel['negotiating']['value']) }} ج.م لسه بتتفاوض عليها.</span></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- المنتجات -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6">
            @foreach ([['أكتر المنتجات مبيعًا جملة (بالكمية)', $topQty, 'qty'], ['أعلى المنتجات إيرادًا في الجملة', $topRev, 'revenue']] as [$title, $list, $mode])
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100"><h2 class="text-sm sm:text-base font-extrabold text-slate-900">{{ $title }}</h2></div>
                    <div class="divide-y divide-slate-100">
                        @forelse ($list as $i => $p)
                            @php $ratio = $mode === 'qty' ? ($p['qty'] / $maxQty) * 100 : ($p['revenue'] / $maxRev) * 100; @endphp
                            <div class="flex items-center gap-3.5 px-4 sm:px-5 py-3.5 hover:bg-slate-50/70 transition">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-black {{ $rank[$i] ?? $rank[4] }}">{{ $i + 1 }}</span>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-extrabold text-slate-900 truncate">{{ $p['name'] }}</span>
                                        <span class="text-sm font-black text-slate-900 whitespace-nowrap">
                                            @if ($mode === 'qty') {{ $fmt($p['qty']) }} <span class="text-[11px] font-bold text-slate-400">قطعة</span>
                                            @else {{ $fmt($p['revenue']) }} <span class="text-[11px] font-bold text-slate-400">ج.م</span> @endif
                                        </span>
                                    </div>
                                    <div class="mt-2 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-gradient-to-l from-indigo-500 to-violet-500" style="width: {{ max(4, $ratio) }}%"></div></div>
                                    <p class="mt-1 text-[11px] text-slate-400 font-semibold">{{ $mode === 'qty' ? 'إيراد ' . $fmt($p['revenue']) . ' ج.م' : $fmt($p['qty']) . ' قطعة' }}</p>
                                </div>
                            </div>
                        @empty
                            <div class="p-10 text-center text-sm font-bold text-slate-400">لا توجد صفقات مسلّمة في هذه الفترة.</div>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>

        <!-- شرائح الخصم + حالات + تجار -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 sm:gap-6">
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">المبيعات حسب شريحة الخصم</h2>
                <div class="mt-5 space-y-4">
                    @forelse ($tiers as $t)
                        <div>
                            <div class="flex items-center justify-between gap-2 text-xs sm:text-sm">
                                <span class="font-extrabold text-slate-800">{{ $t['percent'] > 0 ? 'خصم ' . rtrim(rtrim(number_format($t['percent'], 2), '0'), '.') . '%' : 'بدون خصم' }}</span>
                                <span class="font-bold text-slate-500 whitespace-nowrap">{{ $fmt($t['revenue']) }} ج.م</span>
                            </div>
                            <div class="mt-1.5 h-2.5 w-full rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-gradient-to-l from-indigo-500 to-fuchsia-400" style="width: {{ max(4, ($t['revenue'] / $maxTierRev) * 100) }}%"></div></div>
                            <p class="mt-1 text-[11px] text-slate-400 font-semibold">{{ $t['deals'] }} صفقة · {{ $fmt($t['pieces']) }} قطعة</p>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm font-bold text-slate-400">لا توجد بيانات.</p>
                    @endforelse
                </div>
            </div>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-4 sm:p-6">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">حالة طلبات الجملة</h2>
                <div class="mt-5 flex items-center gap-5">
                    <div class="relative h-28 w-28 sm:h-32 sm:w-32 shrink-0 rounded-full" style="background: {{ $donut }}">
                        <div class="absolute inset-[18%] rounded-full bg-white flex flex-col items-center justify-center">
                            <span class="text-xl sm:text-2xl font-black text-slate-900 leading-none">{{ $fmt($statusRows->sum('c')) }}</span>
                            <span class="text-[10px] font-bold text-slate-400 mt-1">طلب</span>
                        </div>
                    </div>
                    <div class="flex-1 space-y-2.5 min-w-0">
                        @forelse ($statusRows as $s)
                            @php $sm = $M::meta($s->status); @endphp
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="inline-flex items-center gap-2 font-bold text-slate-700 truncate"><span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $sm['dot'] }}"></span>{{ $sm['label'] }}</span>
                                <span class="font-black text-slate-900">{{ $s->c }}</span>
                            </div>
                        @empty
                            <p class="text-sm font-bold text-slate-400">لا توجد طلبات.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100"><h2 class="text-sm sm:text-base font-extrabold text-slate-900">أفضل التجار</h2></div>
                <div class="divide-y divide-slate-100">
                    @forelse ($merchants as $m)
                        <div class="flex items-center gap-3 px-4 sm:px-5 py-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-500 text-white text-sm font-black">{{ \Illuminate\Support\Str::substr($m['name'], 0, 1) }}</span>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-extrabold text-slate-900 truncate">{{ $m['name'] }}</p>
                                <p class="text-[11px] text-slate-400 font-semibold">{{ $m['deals'] }} {{ $m['deals'] > 1 ? 'صفقات' : 'صفقة' }} · {{ $fmt($m['pieces']) }} قطعة</p>
                            </div>
                            <span class="text-sm font-black text-slate-900 whitespace-nowrap">{{ $fmt($m['spent']) }} <span class="text-[11px] text-slate-400 font-bold">ج.م</span></span>
                        </div>
                    @empty
                        <div class="p-8 text-center text-sm font-bold text-slate-400">لا توجد بيانات تجار.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- آخر الصفقات المسلّمة -->
        <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100"><h2 class="text-sm sm:text-base font-extrabold text-slate-900">آخر صفقات اتسلّمت</h2></div>
            <div class="divide-y divide-slate-100">
                @forelse ($this->recent as $d)
                    <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-3.5 hover:bg-slate-50/70 transition">
                        <div class="min-w-0">
                            <p class="text-sm font-extrabold text-slate-900 truncate"><span class="text-slate-400" dir="ltr">{{ $d->reference() }} ·</span> {{ $d->business_name ?: $d->customer_name }}</p>
                            <p class="text-[11px] sm:text-xs text-slate-400 font-semibold mt-0.5">{{ $d->total_quantity }} قطعة · {{ $d->delivered_at?->format('d/m/Y · h:i A') }}</p>
                        </div>
                        <span class="text-sm font-black text-slate-900 whitespace-nowrap">{{ $fmt($d->amount()) }} <span class="text-[11px] text-slate-400 font-bold">ج.م</span></span>
                    </div>
                @empty
                    <div class="p-10 text-center text-sm font-bold text-slate-400">لسه مفيش صفقات اتسلّمت.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
