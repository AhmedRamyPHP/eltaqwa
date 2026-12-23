<?php

use App\Actions\Orders\PlaceOrder;
use App\Models\Category;
use App\Models\Product;
use App\Models\WholesaleRequest;
use App\Support\WholesalePricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Js;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
    #[Layout('components.layouts.shop')]
    class extends Component {
    /** @var array<int, int|string> product_id => quantity */
    public array $qty = [];

    public string $search = '';
    public ?int $categoryId = null;

    public string $business_name = '';
    public string $customer_name = '';
    public string $phone = '';
    public string $city = '';
    public string $notes = '';
    public bool $needs_printing = false;
    public string $website = ''; // honeypot

    public bool $sent = false;
    public ?string $reference = null;
    public ?string $waUrl = null;

    public function selectCategory(?int $id): void
    {
        $this->categoryId = $id;
    }

    public function addQty(int $productId, int $by): void
    {
        $this->setQty($productId, (int) ($this->qty[$productId] ?? 0) + $by);
    }

    public function setQty(int $productId, int $quantity): void
    {
        $quantity = max(0, min($quantity, WholesalePricing::maximumQuantity()));

        if ($quantity === 0) {
            unset($this->qty[$productId]);
        } else {
            $this->qty[$productId] = $quantity;
        }
    }

    public function updatedQty(): void
    {
        $clean = [];
        foreach ($this->qty as $id => $value) {
            $value = (int) $value;
            if ($value > 0) {
                $clean[(int) $id] = min($value, WholesalePricing::maximumQuantity());
            }
        }
        $this->qty = array_slice($clean, 0, 60, true);
    }

    public function clearAll(): void
    {
        $this->qty = [];
    }

    #[Computed]
    public function categories()
    {
        return Category::where('is_active', true)->orderBy('sort_order')->get();
    }

    #[Computed]
    public function products()
    {
        return Product::with('category')
            ->where('is_active', true)
            ->when($this->categoryId, fn($q) => $q->where('category_id', $this->categoryId))
            ->when(filled($this->search), fn($q) => $q->where('name', 'like', '%' . trim($this->search) . '%'))
            ->orderBy('name')
            ->limit(60)
            ->get();
    }

    /** السطور المختارة، والسعر بيتاخد من قاعدة البيانات مش من المتصفح */
    #[Computed]
    public function lines(): array
    {
        $ids = array_keys(array_filter($this->qty, fn($q) => (int) $q > 0));
        if (!$ids) {
            return [];
        }

        $products = Product::whereIn('id', $ids)->where('is_active', true)->get()->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            $p = $products[$id] ?? null;
            if (!$p) {
                continue;
            }
            $out[] = [
                'id' => $p->id,
                'name' => $p->name,
                'image' => $p->image,
                'price' => (float) $p->price,
                'quantity' => (int) $this->qty[$id],
                'stock' => (int) $p->stock_quantity,
            ];
        }

        return $out;
    }

    #[Computed]
    public function quote(): array
    {
        return WholesalePricing::quote($this->lines);
    }

    public function submit(): void
    {
        // honeypot: البوتات بتملا الحقل ده، فبنوريها نجاح وهمي من غير ما نحفظ
        if (filled($this->website)) {
            $this->sent = true;
            return;
        }

        $this->phone = PlaceOrder::normalizePhone($this->phone);

        $this->validate([
            'customer_name' => ['required', 'string', 'min:3', 'max:80'],
            'business_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string'],
            'city' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'required' => 'الحقل ده مطلوب.',
            'min' => 'القيمة قصيرة جدًا.',
            'max' => 'القيمة طويلة جدًا.',
        ], [
            'customer_name' => 'الاسم',
            'phone' => 'رقم الموبايل',
        ]);

        if (!PlaceOrder::isValidPhone($this->phone)) {
            $this->addError('phone', 'اكتب رقم موبايل مصري صحيح (مثال: 01012345678).');
            return;
        }

        $quote = $this->quote;
        $min = WholesalePricing::minimumQuantity();

        if (!count($quote['lines'])) {
            $this->addError('qty', 'اختار منتج واحد على الأقل.');
            return;
        }

        if ($quote['quantity'] < $min) {
            $this->addError('qty', "أقل كمية لطلب الجملة {$min} قطعة، اختارت {$quote['quantity']} بس.");
            return;
        }

        $key = 'wholesale:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->addError('form', 'بعتّ كذا طلب ورا بعض، استنى شوية وحاول تاني.');
            return;
        }
        RateLimiter::hit($key, 600);

        $request = DB::transaction(fn() => WholesaleRequest::create([
            'business_name' => filled($this->business_name) ? $this->business_name : null,
            'customer_name' => $this->customer_name,
            'phone' => $this->phone,
            'city' => filled($this->city) ? $this->city : null,
            'needs_printing' => $this->needs_printing,
            'notes' => filled($this->notes) ? $this->notes : null,
            'items' => collect($quote['lines'])->map(fn($l) => [
                'product_id' => $l['id'],
                'name' => $l['name'],
                'quantity' => $l['quantity'],
                'price' => $l['price'],
                'unit' => $l['unit'],
                'line_total' => $l['line_total'],
            ])->all(),
            'total_quantity' => $quote['quantity'],
            'subtotal' => $quote['subtotal'],
            'discount_percent' => $quote['percent'],
            'discount_amount' => $quote['discount'],
            'total' => $quote['total'],
        ]));

        $this->reference = $request->reference();
        $this->waUrl = $request->whatsappUrl();
        $this->sent = true;

        $this->js('window.open(' . Js::from($this->waUrl) . ", '_blank')");
    }

    public function startOver(): void
    {
        $this->reset(['qty', 'business_name', 'customer_name', 'phone', 'city', 'notes', 'needs_printing', 'sent', 'reference', 'waUrl']);
        $this->resetErrorBag();
    }
};
?>

@php
    $fmt = function ($n) {
        $s = number_format((float) $n, 2);
        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    };
    $img = function ($path) {
        if (!filled($path)) {
            return null;
        }
        return \Illuminate\Support\Str::startsWith($path, ['http://', 'https://']) ? $path : asset($path);
    };

    $tiers = \App\Support\WholesalePricing::tiers();
    $minQty = \App\Support\WholesalePricing::minimumQuantity();
    $quote = $this->quote;
    $qtyTotal = $quote['quantity'];
    $maxTier = $tiers ? end($tiers)['min'] : 1;
    $progress = min(100, ($qtyTotal / max(1, $maxTier)) * 100);
    $percent = $quote['percent'];
    $next = $quote['next'];
@endphp

<div class="pb-44 lg:pb-16">

    <!-- Hero -->
    <section class="relative overflow-hidden bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white">
        <div class="pointer-events-none absolute -top-24 -left-24 h-72 w-72 rounded-full bg-indigo-500/20 blur-3xl">
        </div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-72 w-72 rounded-full bg-violet-500/20 blur-3xl">
        </div>

        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-16 lg:py-20">
            <div class="max-w-3xl">
                <span
                    class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] sm:text-xs font-bold text-indigo-200 mb-4">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    للتجار والشركات والمؤسسات
                </span>
                <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight leading-snug">
                    اطلب بالجملة،
                    <span
                        class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-300 via-violet-300 to-fuchsia-300">وكل
                        ما تزوّد الكمية يقل السعر</span>
                </h1>
                <p class="mt-3 sm:mt-4 text-sm sm:text-lg text-slate-300 leading-relaxed max-w-2xl">
                    اختار منتجاتك، وشوف الخصم والسعر النهائي لحظة بلحظة، وابعت طلب عرض السعر على واتساب وهنرد عليك.
                    خصم يوصل لحد {{ $fmt(end($tiers)['percent'] ?? 0) }}% على الكميات الكبيرة.
                </p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="#products"
                        class="px-6 py-3 rounded-2xl bg-white text-indigo-700 font-extrabold text-sm sm:text-base hover:bg-indigo-50 transition">ابدأ
                        اختار المنتجات</a>
                    <a href="#tiers"
                        class="px-6 py-3 rounded-2xl bg-white/10 border border-white/20 text-white font-bold text-sm sm:text-base hover:bg-white/20 transition">شوف
                        شرائح الخصم</a>
                </div>
            </div>
        </div>
    </section>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10 sm:space-y-14 mt-8 sm:mt-12">

        <!-- شرائح الخصم -->
        <section id="tiers" class="scroll-mt-24">
            <div class="text-center max-w-2xl mx-auto">
                <h2 class="text-xl sm:text-3xl font-extrabold text-slate-900">كل ما تطلب أكتر، توفّر أكتر</h2>
                <p class="mt-2 text-sm sm:text-base text-slate-500">الخصم بيتحسب على إجمالي عدد القطع في الطلب كله، حتى
                    لو من
                    أكتر من منتج.</p>
            </div>

            <div class="mt-6 sm:mt-8 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4">
                @foreach ($tiers as $i => $t)
                    @php
                        $active = $quote['tier'] && $quote['tier']['min'] === $t['min'];
                    @endphp
                    <div
                        class="relative rounded-2xl sm:rounded-3xl border p-4 sm:p-5 text-center transition {{ $active ? 'border-indigo-500 bg-indigo-50 ring-2 ring-indigo-500/30 shadow-lg shadow-indigo-100' : 'border-slate-200 bg-white' }}">
                        @if ($active)
                            <span
                                class="absolute -top-2.5 left-1/2 -translate-x-1/2 text-[10px] font-extrabold bg-indigo-600 text-white px-2.5 py-0.5 rounded-full">شريحتك
                                الحالية</span>
                        @endif
                        <p class="text-xs sm:text-sm font-bold text-slate-500">
                            @if (isset($tiers[$i + 1]))
                                {{ $t['min'] }} – {{ $tiers[$i + 1]['min'] - 1 }} قطعة
                            @else
                                {{ $t['min'] }}+ قطعة
                            @endif
                        </p>
                        <p class="mt-1.5 text-3xl sm:text-4xl font-black text-indigo-600">{{ $fmt($t['percent']) }}<span
                                class="text-lg">%</span></p>
                        <p class="text-[11px] sm:text-xs font-bold text-slate-400 mt-0.5">خصم</p>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-center text-xs text-slate-400 font-semibold">أقل كمية للطلب {{ $minQty }} قطعة · السعر
                النهائي بيتأكد معاك على واتساب قبل التنفيذ.</p>
        </section>

        <!-- المنتجات + الملخص -->
        <section id="products" class="scroll-mt-24">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8 items-start">

                <!-- المنتجات -->
                <div class="lg:col-span-2 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                        <h2 class="text-lg sm:text-2xl font-extrabold text-slate-900 sm:flex-1">اختار منتجاتك والكميات
                        </h2>
                        <div class="relative w-full sm:w-72">
                            <input type="search" wire:model.live.debounce.300ms="search" placeholder="ابحث عن منتج..."
                                class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400">
                        </div>
                    </div>

                    <div class="flex gap-2 overflow-x-auto pb-1 -mx-4 px-4 sm:mx-0 sm:px-0">
                        <button type="button" wire:click="selectCategory(null)"
                            class="shrink-0 px-4 py-2 rounded-full text-xs sm:text-sm font-bold transition cursor-pointer {{ $categoryId === null ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-indigo-300' }}">الكل</button>
                        @foreach ($this->categories as $cat)
                            <button type="button" wire:click="selectCategory({{ $cat->id }})" wire:key="cat-{{ $cat->id }}"
                                class="shrink-0 px-4 py-2 rounded-full text-xs sm:text-sm font-bold transition cursor-pointer {{ $categoryId === $cat->id ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-indigo-300' }}">{{ $cat->name }}</button>
                        @endforeach
                    </div>

                    @error('qty')
                        <div
                            class="rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-bold px-4 py-3">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        @forelse ($this->products as $p)
                            @php
                                $q = (int) ($qty[$p->id] ?? 0);
                                $image = $img($p->image);
                                $unit = round($p->price * (1 - $percent / 100), 2);
                            @endphp
                            <div wire:key="p-{{ $p->id }}" id="{{ 'id-' . $p->id }}"
                                class="bg-white rounded-2xl sm:rounded-3xl border p-3.5 sm:p-4 flex gap-3.5 transition {{ $q > 0 ? 'border-indigo-400 shadow-md shadow-indigo-100/60' : 'border-slate-200' }}">
                                <div
                                    class="h-20 w-20 sm:h-24 sm:w-24 shrink-0 overflow-hidden rounded-xl sm:rounded-2xl bg-slate-100 border border-slate-200/80">
                                    @if ($image)
                                        <img src="{{ $image }}" alt="{{ $p->name }}" loading="lazy"
                                            onerror="this.style.display='none'" class="h-full w-full object-cover">
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0 flex flex-col">
                                    <p class="text-[11px] font-bold text-indigo-600 truncate">{{ $p->category->name ?? '' }}
                                    </p>
                                    <h3
                                        class="text-sm sm:text-base font-extrabold text-slate-900 leading-snug line-clamp-2">
                                        {{ $p->name }}
                                    </h3>
                                    <div class="mt-1 flex items-baseline gap-2 flex-wrap">
                                        @if ($percent > 0)
                                            <span class="text-base sm:text-lg font-black text-emerald-600">{{ $fmt($unit) }}
                                                <span class="text-[11px] font-bold">ج.م</span></span>
                                            <span
                                                class="text-xs font-bold text-slate-400 line-through">{{ $fmt($p->price) }}</span>
                                        @else
                                            <span class="text-base sm:text-lg font-black text-slate-900">{{ $fmt($p->price) }}
                                                <span class="text-[11px] font-bold text-slate-400">ج.م</span></span>
                                        @endif
                                    </div>

                                    <div class="mt-auto pt-2.5 flex items-center gap-2">
                                        <div
                                            class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 overflow-hidden">
                                            <button type="button" wire:click="addQty({{ $p->id }}, -1)"
                                                class="h-9 w-9 text-lg font-black text-slate-600 hover:bg-slate-200 transition cursor-pointer">−</button>
                                            <input type="number" min="0" inputmode="numeric" placeholder="0"
                                                wire:model.live.debounce.500ms="qty.{{ $p->id }}"
                                                class="h-9 w-14 bg-white text-center text-sm font-extrabold focus:outline-none [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                            <button type="button" wire:click="addQty({{ $p->id }}, 1)"
                                                class="h-9 w-9 text-lg font-black text-slate-600 hover:bg-slate-200 transition cursor-pointer">+</button>
                                        </div>
                                        <button type="button" wire:click="addQty({{ $p->id }}, 10)"
                                            class="h-9 px-3 rounded-xl bg-indigo-50 text-indigo-700 text-xs font-extrabold hover:bg-indigo-600 hover:text-white transition cursor-pointer">+10</button>
                                    </div>

                                    @if ($q > (int) $p->stock_quantity)
                                        <p class="mt-1.5 text-[11px] font-bold text-amber-600">الكمية أكبر من المتاح حاليًا،
                                            هنأكد معاك مدة التجهيز.</p>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div
                                class="sm:col-span-2 rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm font-bold text-slate-400">
                                مفيش منتجات مطابقة للبحث.</div>
                        @endforelse
                    </div>
                </div>

                <!-- الملخص -->
                <aside id="summary" class="lg:sticky lg:top-20 space-y-4">
                    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
                        <div
                            class="px-5 py-4 bg-gradient-to-l from-indigo-600 to-violet-600 text-white flex items-center justify-between">
                            <h3 class="font-extrabold">ملخص طلبك</h3>
                            @if ($qtyTotal > 0)
                                <button type="button" wire:click="clearAll" wire:confirm="تمسح كل الاختيارات؟"
                                    class="text-xs font-bold text-white/80 hover:text-white cursor-pointer">مسح
                                    الكل</button>
                            @endif
                        </div>

                        <div class="p-5 space-y-4">
                            <!-- شريط التقدم -->
                            <div>
                                <div class="flex items-center justify-between text-xs font-bold">
                                    <span class="text-slate-500">{{ $qtyTotal }} قطعة</span>
                                    <span class="{{ $percent > 0 ? 'text-emerald-600' : 'text-slate-400' }}">خصمك الحالي
                                        {{ $fmt($percent) }}%</span>
                                </div>
                                <div class="relative mt-2 h-3 rounded-full bg-slate-100">
                                    <div class="absolute inset-y-0 right-0 rounded-full bg-gradient-to-l from-indigo-500 to-emerald-400 transition-all duration-500"
                                        style="width: {{ $progress }}%"></div>
                                    @foreach ($tiers as $t)
                                        <span
                                            class="absolute top-1/2 h-4 w-4 rounded-full border-2 border-white {{ $qtyTotal >= $t['min'] ? 'bg-emerald-500' : 'bg-slate-300' }}"
                                            style="right: {{ min(100, ($t['min'] / max(1, $maxTier)) * 100) }}%; transform: translate(50%, -50%);"></span>
                                    @endforeach
                                </div>
                            </div>

                            @if ($next)
                                <div class="rounded-2xl bg-amber-50 border border-amber-200 p-3.5 text-sm leading-relaxed">
                                    <p class="font-extrabold text-amber-800">
                                        زوّد {{ $next['need'] }} {{ $next['need'] > 10 ? 'قطعة' : 'قطع' }} بس
                                        وخد خصم {{ $fmt($next['percent']) }}% 🎯
                                    </p>
                                    <p class="text-amber-700 text-xs font-semibold mt-1">
                                        سعر القطعة هينزل لـ {{ $fmt($next['new_unit']) }} ج.م
                                        @if ($next['extra'] <= 0)
                                            · وهتدفع <strong>{{ $fmt(abs($next['extra'])) }} ج.م أقل</strong> من دلوقتي!
                                        @else
                                            · بزيادة {{ $fmt($next['extra']) }} ج.م بس في الإجمالي.
                                        @endif
                                    </p>
                                </div>
                            @elseif ($qtyTotal > 0 && $quote['tier'])
                                <div
                                    class="rounded-2xl bg-emerald-50 border border-emerald-200 p-3.5 text-sm font-extrabold text-emerald-700">
                                    وصلت لأعلى شريحة خصم 🎉
                                </div>
                            @elseif ($qtyTotal === 0)
                                <p class="text-sm text-slate-400 font-semibold text-center py-4">اختار منتجات وحدد الكميات
                                    وهتشوف
                                    السعر هنا.</p>
                            @endif

                            @if ($qtyTotal > 0 && $qtyTotal < $minQty)
                                <p class="text-xs font-bold text-rose-600">محتاج {{ $minQty - $qtyTotal }} قطعة كمان لتوصل
                                    للحد
                                    الأدنى ({{ $minQty }}).</p>
                            @endif

                            <!-- السطور -->
                            @if ($qtyTotal > 0)
                                <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto -mx-1 px-1">
                                    @foreach ($quote['lines'] as $l)
                                        <div class="py-2.5 flex items-start justify-between gap-3 text-sm">
                                            <div class="min-w-0">
                                                <p class="font-bold text-slate-800 truncate">{{ $l['name'] }}</p>
                                                <p class="text-[11px] text-slate-400 font-semibold">{{ $l['quantity'] }} ×
                                                    {{ $fmt($l['unit']) }} ج.م
                                                </p>
                                            </div>
                                            <span
                                                class="font-extrabold text-slate-900 whitespace-nowrap">{{ $fmt($l['line_total']) }}</span>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="space-y-1.5 text-sm border-t border-slate-100 pt-3">
                                    <div class="flex justify-between text-slate-500 font-semibold">
                                        <span>قبل الخصم</span><span>{{ $fmt($quote['subtotal']) }} ج.م</span>
                                    </div>
                                    @if ($quote['discount'] > 0)
                                        <div class="flex justify-between text-emerald-600 font-extrabold">
                                            <span>خصم {{ $fmt($percent) }}%</span><span>− {{ $fmt($quote['discount']) }}
                                                ج.م</span>
                                        </div>
                                    @endif
                                    <div class="flex justify-between items-baseline text-slate-900 pt-1.5">
                                        <span class="font-extrabold">الإجمالي التقديري</span>
                                        <span class="text-2xl font-black">{{ $fmt($quote['total']) }} <span
                                                class="text-xs text-slate-400">ج.م</span></span>
                                    </div>
                                    <p class="text-[11px] text-slate-400 font-semibold text-left">متوسط القطعة
                                        {{ $fmt($quote['unit_avg']) }}
                                        ج.م · الشحن بيتحدد معاك على واتساب</p>
                                </div>
                            @endif
                        </div>
                    </div>
                </aside>
            </div>
        </section>

        <!-- نموذج الطلب -->
        <section id="quote-form" class="scroll-mt-24 max-w-3xl mx-auto w-full">
            @if ($sent)
                <div
                    class="bg-white rounded-3xl border border-emerald-200 shadow-lg shadow-emerald-100/60 p-6 sm:p-10 text-center">
                    <div
                        class="mx-auto h-16 w-16 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-3xl">
                        ✓</div>
                    <h2 class="mt-4 text-xl sm:text-2xl font-extrabold text-slate-900">وصلنا طلب عرض السعر</h2>
                    @if ($reference)
                        <p class="mt-1 text-sm font-bold text-slate-500">رقم الطلب <span class="text-indigo-600"
                                dir="ltr">{{ $reference }}</span></p>
                    @endif
                    <p class="mt-3 text-sm sm:text-base text-slate-600 leading-relaxed">
                        كمّل بإرسال الرسالة على واتساب علشان نأكد معاك السعر والتفاصيل. لو الواتساب ما اتفتحش لوحده اضغط
                        الزر.
                    </p>
                    <div class="mt-6 flex flex-col sm:flex-row gap-3 justify-center">
                        @if ($waUrl)
                            <a href="{{ $waUrl }}" target="_blank" rel="noopener"
                                class="px-6 py-3 rounded-2xl bg-emerald-500 text-white font-extrabold hover:bg-emerald-600 transition">إرسال
                                على واتساب</a>
                        @endif
                        <button type="button" wire:click="startOver"
                            class="px-6 py-3 rounded-2xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200 transition cursor-pointer">طلب
                            جديد</button>
                    </div>
                </div>
            @else
                <form wire:submit="submit"
                    class="bg-white rounded-3xl border border-slate-200 shadow-sm p-5 sm:p-8 space-y-5">
                    <div>
                        <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900">ابعت طلب عرض السعر</h2>
                        <p class="mt-1 text-sm text-slate-500">سيب بياناتك وهنكلمك على واتساب لتأكيد السعر والتفاصيل. مفيش
                            دفع
                            دلوقتي.</p>
                    </div>

                    @error('form')
                        <div class="rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-bold px-4 py-3">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">الاسم *</label>
                            <input type="text" wire:model="customer_name" autocomplete="name"
                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400">
                            @error('customer_name')
                            <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">اسم المحل / الشركة</label>
                            <input type="text" wire:model="business_name" autocomplete="organization"
                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400">
                            @error('business_name')
                            <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">رقم الموبايل (واتساب)
                                *</label>
                            <input type="tel" wire:model="phone" inputmode="tel" dir="ltr" placeholder="01012345678"
                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-semibold text-right focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400">
                            @error('phone')
                            <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">المحافظة / المدينة</label>
                            <input type="text" wire:model="city"
                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400">
                        </div>
                    </div>

                    <label
                        class="flex items-start gap-3 rounded-2xl bg-slate-50 border border-slate-200 p-4 cursor-pointer">
                        <input type="checkbox" wire:model="needs_printing"
                            class="mt-0.5 h-5 w-5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="block text-sm font-extrabold text-slate-800">عاوز طباعة (لوجو / اسم / تصميم)</span>
                            <span class="block text-xs text-slate-500 font-semibold mt-0.5">اكتب التفاصيل في الملاحظات
                                وهنراجع
                                التصميم معاك قبل التنفيذ.</span>
                        </span>
                    </label>

                    <div>
                        <label class="block text-xs font-extrabold text-slate-600 mb-1.5">ملاحظات</label>
                        <textarea wire:model="notes" rows="3"
                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400"></textarea>
                    </div>

                    <!-- honeypot -->
                    <div class="hidden" aria-hidden="true">
                        <input type="text" wire:model="website" tabindex="-1" autocomplete="off">
                    </div>

                    <button type="submit" wire:loading.attr="disabled" wire:target="submit"
                        class="w-full rounded-2xl bg-gradient-to-l from-indigo-600 to-violet-600 py-3.5 text-white font-extrabold text-base shadow-lg shadow-indigo-200 hover:brightness-110 disabled:opacity-60 transition cursor-pointer">
                        <span wire:loading.remove wire:target="submit">
                            ابعت طلب عرض السعر
                            @if ($qtyTotal > 0)
                                · {{ $fmt($quote['total']) }} ج.م
                            @endif
                        </span>
                        <span wire:loading wire:target="submit">جاري الإرسال...</span>
                    </button>
                </form>
            @endif
        </section>

        <!-- أسئلة شائعة -->
        <section class="max-w-3xl mx-auto w-full">
            <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900 text-center">أسئلة شائعة</h2>
            <div class="mt-5 space-y-3">
                @foreach ([
                        ['الخصم بيتحسب إزاي؟', 'على إجمالي عدد القطع في الطلب كله. لو طلبت منتجات مختلفة بتتجمع كلها وتحدد الشريحة.'],
                        ['السعر اللي بيظهر نهائي؟', 'هو سعر تقديري. بنأكده معاك على واتساب قبل التنفيذ، والشحن بيتحدد حسب مكانك.'],
                        ['أقدر أطبع اسمي أو لوجو؟', 'أيوة، علّم على خيار الطباعة واكتب التفاصيل في الملاحظات، وهنراجع التصميم معاك قبل ما نبدأ.'],
                        ['مدة التجهيز قد إيه؟', 'بتختلف حسب الكمية ونوع الطباعة، وبنحددها معاك وقت تأكيد العرض.'],
                        ['الدفع بيتم إزاي؟', 'بنتفق عليه معاك وقت تأكيد العرض، ومفيش أي دفع وقت إرسال الطلب.'],
                    ] as [$qq, $aa])
                    <details class="group bg-white rounded-2xl border border-slate-200 px-5 py-4">
                        <summary
                            class="flex items-center justify-between gap-3 cursor-pointer list-none text-sm sm:text-base font-extrabold text-slate-800">
                            {{ $qq }}
                            <span class="text-indigo-600 text-xl transition group-open:rotate-45">+</span>
                        </summary>
                        <p class="mt-3 text-sm text-slate-500 leading-relaxed font-semibold">{{ $aa }}</p>
                    </details>
                @endforeach
            </div>
        </section>
    </div>

    <!-- شريط الموبايل: ملخص + مشترياتي + اطلب العرض -->
    @if ($qtyTotal > 0 && !$sent)
        <div x-data="{ open: false }" @keydown.escape.window="open = false" class="lg:hidden">

            <!-- قائمة المشتريات (Bottom sheet) -->
            <div x-show="open" style="display: none" class="fixed inset-0 z-50" aria-modal="true" role="dialog">
                <div x-show="open" x-transition.opacity.duration.200ms @click="open = false"
                    class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"></div>

                <div x-show="open" x-transition:enter="transition ease-out duration-300"
                    x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
                    x-transition:leave="transition ease-in duration-200" x-transition:leave-start="translate-y-0"
                    x-transition:leave-end="translate-y-full"
                    class="absolute bottom-0 inset-x-0 max-h-[88vh] flex flex-col bg-white rounded-t-3xl shadow-2xl"
                    style="padding-bottom: env(safe-area-inset-bottom);">

                    <div class="flex justify-center pt-2.5"><span class="h-1.5 w-12 rounded-full bg-slate-200"></span></div>

                    <div class="flex items-center justify-between gap-3 px-5 pt-3 pb-3 border-b border-slate-100">
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">مشترياتي</h3>
                            <p class="text-xs font-bold text-slate-400">{{ count($quote['lines']) }} منتج · {{ $qtyTotal }}
                                قطعة</p>
                        </div>
                        <button type="button" @click="open = false"
                            class="h-9 w-9 rounded-xl bg-slate-100 text-slate-500 text-lg font-black active:scale-95 transition cursor-pointer">×</button>
                    </div>

                    <div class="flex-1 overflow-y-auto overscroll-contain px-5 divide-y divide-slate-100">
                        @foreach ($quote['lines'] as $l)
                            @php $limg = $img($l['image'] ?? null); @endphp
                            <div wire:key="sheet-{{ $l['id'] }}" class="py-3.5 flex items-center gap-3">
                                <div
                                    class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-slate-100 border border-slate-200/80">
                                    @if ($limg)
                                        <img src="{{ $limg }}" alt="{{ $l['name'] }}" loading="lazy"
                                            onerror="this.style.display='none'" class="h-full w-full object-cover">
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-extrabold text-slate-900 truncate">{{ $l['name'] }}</p>
                                    <p class="text-[11px] font-bold text-slate-400">{{ $fmt($l['unit']) }} ج.م للقطعة</p>
                                    <div
                                        class="mt-1.5 inline-flex items-center rounded-lg border border-slate-200 bg-slate-50 overflow-hidden">
                                        <button type="button" wire:click="addQty({{ $l['id'] }}, -1)"
                                            class="h-8 w-8 text-base font-black text-slate-600 active:bg-slate-200 cursor-pointer">−</button>
                                        <span
                                            class="min-w-9 px-1 text-center text-sm font-extrabold text-slate-900">{{ $l['quantity'] }}</span>
                                        <button type="button" wire:click="addQty({{ $l['id'] }}, 1)"
                                            class="h-8 w-8 text-base font-black text-slate-600 active:bg-slate-200 cursor-pointer">+</button>
                                    </div>
                                </div>
                                <div class="flex flex-col items-end gap-2 shrink-0">
                                    <span class="text-sm font-black text-slate-900">{{ $fmt($l['line_total']) }} <span
                                            class="text-[10px] text-slate-400">ج.م</span></span>
                                    <button type="button" wire:click="setQty({{ $l['id'] }}, 0)"
                                        class="text-[11px] font-bold text-rose-500 active:text-rose-700 cursor-pointer">حذف</button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="px-5 pt-3 pb-4 border-t border-slate-100 space-y-3 bg-slate-50/60 rounded-b-none">
                        @if ($next)
                            <p
                                class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-xs font-extrabold text-amber-800 leading-relaxed">
                                🎯 زوّد {{ $next['need'] }} {{ $next['need'] > 10 ? 'قطعة' : 'قطع' }} وخد خصم
                                {{ $fmt($next['percent']) }}%
                                @if ($next['extra'] <= 0)
                                    · وهتدفع {{ $fmt(abs($next['extra'])) }} ج.م أقل!
                                @endif
                            </p>
                        @endif
                        <div class="space-y-1 text-sm">
                            <div class="flex justify-between text-slate-500 font-semibold">
                                <span>قبل الخصم</span><span>{{ $fmt($quote['subtotal']) }} ج.م</span>
                            </div>
                            @if ($quote['discount'] > 0)
                                <div class="flex justify-between text-emerald-600 font-extrabold">
                                    <span>خصم {{ $fmt($percent) }}%</span><span>− {{ $fmt($quote['discount']) }} ج.م</span>
                                </div>
                            @endif
                            <div class="flex justify-between items-baseline pt-1.5 border-t border-slate-200">
                                <span class="font-extrabold text-slate-900">الإجمالي التقديري</span>
                                <span class="text-xl font-black text-slate-900">{{ $fmt($quote['total']) }} <span
                                        class="text-xs text-slate-400">ج.م</span></span>
                            </div>
                        </div>
                        <a href="#quote-form" @click="open = false"
                            class="block w-full text-center rounded-2xl bg-gradient-to-l from-indigo-600 to-violet-600 py-3.5 text-white text-sm font-extrabold shadow-lg shadow-indigo-200 active:scale-[.98] transition">
                            اطلب عرض السعر
                        </a>
                    </div>
                </div>
            </div>

            <!-- الشريط السفلي -->
            <div class="fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md border-t border-slate-200 shadow-[0_-8px_24px_rgba(15,23,42,0.08)]"
                style="padding-bottom: max(0.5rem, env(safe-area-inset-bottom));">

                <!-- تقدّم الخصم -->
                <div class="px-4 pt-2.5">
                    <div class="flex items-center justify-between gap-2 text-[11px] font-extrabold">
                        @if ($qtyTotal < $minQty)
                            <span class="text-rose-600">ناقص {{ $minQty - $qtyTotal }} قطعة للحد الأدنى ({{ $minQty }})</span>
                        @elseif ($next)
                            <span class="text-amber-700">زوّد {{ $next['need'] }} {{ $next['need'] > 10 ? 'قطعة' : 'قطع' }} وخد
                                {{ $fmt($next['percent']) }}% خصم</span>
                        @else
                            <span class="text-emerald-600">وصلت لأعلى خصم 🎉</span>
                        @endif
                        <span class="{{ $percent > 0 ? 'text-emerald-600' : 'text-slate-400' }}">خصمك
                            {{ $fmt($percent) }}%</span>
                    </div>
                    <div class="mt-1.5 h-1.5 rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full rounded-full bg-gradient-to-l from-indigo-500 to-emerald-400 transition-all duration-500"
                            style="width: {{ $progress }}%"></div>
                    </div>
                </div>

                <div class="px-4 pt-2.5 pb-1 flex items-center gap-2.5">
                    <!-- مشترياتي -->
                    <button type="button" @click="open = true"
                        class="relative h-12 w-12 shrink-0 rounded-2xl bg-indigo-50 text-indigo-700 flex items-center justify-center active:scale-95 transition cursor-pointer"
                        aria-label="مشترياتي">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z" />
                        </svg>
                        <span
                            class="absolute -top-1.5 -end-1.5 min-w-5 h-5 px-1 rounded-full bg-indigo-600 text-white text-[11px] font-black flex items-center justify-center ring-2 ring-white">{{ $qtyTotal }}</span>
                    </button>

                    <!-- الإجمالي (يفتح المشتريات) -->
                    <button type="button" @click="open = true" class="flex-1 min-w-0 text-start cursor-pointer">
                        <p class="text-[11px] font-bold text-slate-500 truncate">
                            {{ $qtyTotal }} قطعة
                            @if ($quote['discount'] > 0)
                                · <span class="text-emerald-600">وفّرت {{ $fmt($quote['discount']) }} ج.م</span>
                            @endif
                        </p>
                        <p class="text-xl font-black text-slate-900 leading-tight">{{ $fmt($quote['total']) }} <span
                                class="text-xs font-bold text-slate-400">ج.م</span></p>
                    </button>

                    <!-- اطلب العرض -->
                    <a href="#quote-form"
                        class="h-12 px-5 shrink-0 rounded-2xl bg-gradient-to-l from-indigo-600 to-violet-600 text-white text-sm font-extrabold flex items-center justify-center shadow-lg shadow-indigo-200 active:scale-95 transition">
                        اطلب العرض
                    </a>
                </div>
            </div>
        </div>
    @endif
</div>