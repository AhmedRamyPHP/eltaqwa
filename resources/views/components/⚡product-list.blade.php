<?php

use App\Actions\Orders\PlaceOrder;
use App\Models\Category;
use App\Models\Product;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
    #[Layout('components.layouts.shop')]
    class extends Component {
    public ?int $selectedCategoryId = null;

    public string $search = '';

    // ===== الطلب =====
    public ?int $productId = null;
    public int $quantity = 1;
    public string $customization = '';
    public string $customer_name = '';
    public string $customer_phone = '';
    public string $address = '';
    public string $notes = '';
    public string $website = ''; // honeypot ضد البوتات
    public ?int $placedOrderId = null;
    public ?string $whatsappUrl = null;

    public function selectCategory(?int $categoryId): void
    {
        $this->selectedCategoryId = $categoryId;
    }

    public function resetFilters(): void
    {
        $this->selectedCategoryId = null;
        $this->search = '';
    }

    public function openProduct(int $id): void
    {
        $this->resetValidation();
        $this->productId = $id;
        $this->quantity = 1;
        $this->customization = '';
        $this->notes = '';
        $this->placedOrderId = null;
        $this->whatsappUrl = null;
    }

    public function closeProduct(): void
    {
        $this->productId = null;
        $this->placedOrderId = null;
        $this->whatsappUrl = null;
        $this->resetValidation();
    }

    protected function maxQuantity(): int
    {
        $stock = (int) ($this->selectedProduct?->stock_quantity ?? 1);

        return max(1, min($stock, (int) config('shop.max_quantity', 50)));
    }

    public function incrementQuantity(): void
    {
        $this->quantity = min($this->quantity + 1, $this->maxQuantity());
    }

    public function decrementQuantity(): void
    {
        $this->quantity = max($this->quantity - 1, 1);
    }

    public function updatedQuantity(): void
    {
        $this->quantity = max(1, min((int) $this->quantity, $this->maxQuantity()));
    }

    public function placeOrder(): void
    {
        // البوتات بتملا الخانة المخفية: نتجاهل الطلب بهدوء
        if ($this->website !== '') {
            $this->closeProduct();
            return;
        }

        $product = $this->selectedProduct;

        if (! $product) {
            $this->closeProduct();
            return;
        }

        $this->customer_phone = PlaceOrder::normalizePhone($this->customer_phone);

        $this->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:' . config('shop.max_quantity', 50)],
            'customization' => ['nullable', 'string', 'max:500'],
            'customer_name' => ['required', 'string', 'min:2', 'max:100'],
            'customer_phone' => ['required', function ($attribute, $value, $fail) {
                if (! PlaceOrder::isValidPhone($value)) {
                    $fail('اكتب رقم موبايل مصري صحيح، مثال: 01012345678');
                }
            }],
            'address' => ['required', 'string', 'min:8', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'customer_name.required' => 'اكتب اسمك.',
            'customer_name.min' => 'الاسم قصير أوي.',
            'customer_phone.required' => 'اكتب رقم الموبايل.',
            'address.required' => 'اكتب عنوان التوصيل.',
            'address.min' => 'اكتب العنوان بالتفصيل (المحافظة، المنطقة، الشارع).',
            'quantity.min' => 'الكمية لازم تكون 1 على الأقل.',
            'quantity.max' => 'الكمية أكبر من المسموح في الطلب الواحد.',
        ]);

        $limitKey = 'shop-order:' . request()->ip();

        if (RateLimiter::tooManyAttempts($limitKey, (int) config('shop.order_limit', 5))) {
            throw ValidationException::withMessages([
                'form' => 'بعتّ طلبات كتير في وقت قصير. جرّب تاني بعد شوية.',
            ]);
        }

        try {
            $order = app(PlaceOrder::class)->handle(
                $product->id,
                $this->quantity,
                [
                    'name' => trim($this->customer_name),
                    'phone' => $this->customer_phone,
                    'address' => trim($this->address),
                    'notes' => trim($this->notes),
                ],
                trim($this->customization),
            );
        } catch (\DomainException $e) {
            unset($this->products, $this->selectedProduct);
            $this->updatedQuantity();

            throw ValidationException::withMessages(['form' => $e->getMessage()]);
        }

        RateLimiter::hit($limitKey, (int) config('shop.order_limit_minutes', 10) * 60);

        unset($this->products, $this->selectedProduct);

        $this->placedOrderId = $order->id;
        $this->whatsappUrl = WhatsApp::orderUrl($order);
        $this->quantity = 1;
        $this->customization = '';
        $this->notes = '';

        // محاولة فتح واتساب تلقائيًا. لو المتصفح منعها، الزرار موجود في شاشة التأكيد.
        if ($this->whatsappUrl) {
            $this->js('window.open(' . Js::from($this->whatsappUrl) . ", '_blank', 'noopener')");
        }
    }

    #[Computed]
    public function selectedProduct()
    {
        return $this->productId
            ? Product::with('category')->where('is_active', true)->find($this->productId)
            : null;
    }

    #[Computed]
    public function categories()
    {
        return Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    #[Computed]
    public function products()
    {
        return Product::with('category')
            ->where('is_active', true)
            ->when($this->selectedCategoryId, function ($query) {
                $query->where('category_id', $this->selectedCategoryId);
            })
            ->when(trim($this->search) !== '', function ($query) {
                $term = '%' . trim($this->search) . '%';
                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            })
            ->latest()
            ->get();
    }
};
?>

@php
    $fallbackImage = 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=800&q=80';
@endphp

<div class="pb-24 sm:pb-16">
    <!-- Hero مدمج وأنيق للموبايل والديسكتوب -->
    <section class="relative overflow-hidden bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white">
        <div class="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-indigo-500/20 blur-3xl">
        </div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-64 w-64 rounded-full bg-violet-500/20 blur-3xl">
        </div>

        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-12">
            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-5">
                <div class="max-w-2xl">
                    <div
                        class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] sm:text-xs font-bold text-indigo-200 backdrop-blur-sm mb-3">
                        <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>طباعة حسب الطلب ✨</span>
                        <span class="text-white/40">•</span>
                        <span>2027</span>
                    </div>
                    <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-snug">
                        صمّم هديتك أو منتجك <span
                            class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-300 via-violet-300 to-fuchsia-300">بلمستك
                            الخاصة</span>
                    </h1>
                    <p class="mt-2 text-xs sm:text-base text-slate-300 leading-relaxed max-w-xl">
                        مجات، تيشيرتات، هوديز، وميداليات بخامات ممتازة وتنفيذ دقيق يناسب ذوقك.
                    </p>
                </div>

                <!-- مربع البحث -->
                <div id="mobile-search-box" class="w-full lg:w-88 scroll-mt-24">
                    <label for="product-search" class="sr-only">ابحث عن منتج</label>
                    <div class="relative">
                        <input id="product-search" type="text" wire:model.live.debounce.300ms="search"
                            placeholder="ابحث عن مج، تيشيرت، هودي..."
                            class="w-full rounded-2xl border border-white/15 bg-white/10 focus:bg-white text-white focus:text-slate-900 placeholder:text-slate-300 focus:placeholder:text-slate-400 pr-10 pl-9 py-3 text-sm font-medium backdrop-blur-md focus:outline-none focus:ring-2 focus:ring-indigo-400 transition">
                        <svg class="w-4 h-4 text-indigo-200 absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                            fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" />
                        </svg>

                        @if ($search !== '')
                            <button type="button" wire:click="$set('search', '')"
                                class="absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-300 hover:text-white cursor-pointer"
                                title="مسح البحث">
                                ✕
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- شريط التصنيفات الثابت (Sticky) -->
    <div id="categories-bar"
        class="sticky top-16 sm:top-20 z-30 bg-slate-50/95 backdrop-blur-md border-b border-slate-200/80 scroll-mt-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5">
                <button type="button" wire:click="selectCategory(null)"
                    class="px-4 py-2 rounded-full text-xs sm:text-sm font-bold whitespace-nowrap transition cursor-pointer {{ is_null($selectedCategoryId) ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/25' : 'bg-white text-slate-700 border border-slate-200 hover:border-indigo-300 hover:text-indigo-600' }}">
                    الكل
                </button>

                @foreach ($this->categories as $category)
                    <button type="button" wire:key="category-{{ $category->id }}"
                        wire:click="selectCategory({{ $category->id }})"
                        class="px-4 py-2 rounded-full text-xs sm:text-sm font-semibold whitespace-nowrap transition cursor-pointer {{ $selectedCategoryId === $category->id ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/25' : 'bg-white text-slate-700 border border-slate-200 hover:border-indigo-300 hover:text-indigo-600' }}">
                        {{ $category->name }}
                    </button>
                @endforeach
            </div>

            <div class="hidden md:flex items-center gap-2 text-xs font-bold text-slate-500 whitespace-nowrap">
                <span class="bg-white border border-slate-200 px-3 py-1.5 rounded-full">
                    {{ $this->products->count() }} منتج
                </span>
            </div>
        </div>
    </div>

    <!-- شبكة المنتجات -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-5 sm:mt-8">
        <!-- عداد النتائج على الموبايل -->
        <div class="flex md:hidden items-center justify-between mb-3.5 text-xs text-slate-500">
            <span>النتائج المعروضة: <strong class="text-slate-800">{{ $this->products->count() }}</strong></span>
            @if (!is_null($selectedCategoryId) || $search !== '')
                <button type="button" wire:click="resetFilters" class="text-indigo-600 font-bold cursor-pointer">
                    إعادة ضبط
                </button>
            @endif
        </div>

        <div wire:loading.class.delay="opacity-60"
            class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3.5 sm:gap-6 transition-opacity">
            @forelse ($this->products as $product)
                @php
                    $imageUrl = filled($product->image)
                        ? (Str::startsWith($product->image, ['http://', 'https://']) ? $product->image : asset($product->image))
                        : $fallbackImage;
                @endphp

                <article wire:key="product-{{ $product->id }}"
                    class="group bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 overflow-hidden shadow-xs hover:shadow-xl hover:shadow-slate-200/70 hover:-translate-y-1 transition-all duration-300 flex flex-col">

                    <!-- منطقة الصورة -->
                    <div wire:click="openProduct({{ $product->id }})"
                        class="relative aspect-[4/3] sm:aspect-square bg-slate-100 overflow-hidden cursor-pointer">
                        @if ((int) $product->stock_quantity < 1)
                            <span
                                class="absolute bottom-2 left-2 sm:bottom-3 sm:left-3 z-10 bg-rose-600 text-white text-[10px] sm:text-xs font-bold px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-lg">
                                نفذت
                            </span>
                        @endif

                        @if ($product->is_customizable)
                            <span
                                class="absolute top-2 right-2 sm:top-3 sm:right-3 z-10 inline-flex items-center gap-1 bg-white/95 text-indigo-700 text-[10px] sm:text-xs font-bold px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-lg shadow-xs border border-indigo-100">
                                <svg class="w-3 h-3 text-indigo-600 shrink-0" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                <span>تخصيص</span>
                            </span>
                        @else
                            <span
                                class="absolute top-2 right-2 sm:top-3 sm:right-3 z-10 bg-slate-900/75 text-white text-[10px] sm:text-xs font-medium px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-lg">
                                جاهز
                            </span>
                        @endif

                        <img src="{{ $imageUrl }}" alt="{{ $product->name }}" loading="lazy"
                            onerror="this.onerror=null;this.src='{{ $fallbackImage }}';"
                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                    </div>

                    <!-- تفاصيل المنتج -->
                    <div class="p-3 sm:p-5 flex-1 flex flex-col justify-between">
                        <div>
                            <span class="text-[10px] sm:text-xs font-bold text-indigo-600">
                                {{ $product->category?->name ?? 'عام' }}
                            </span>

                            <h3
                                class="mt-0.5 text-xs sm:text-base font-extrabold text-slate-900 group-hover:text-indigo-600 transition-colors line-clamp-1">
                                {{ $product->name }}
                            </h3>

                            <p class="mt-1 text-[11px] sm:text-xs text-slate-500 leading-relaxed line-clamp-2">
                                {{ $product->description }}
                            </p>
                        </div>

                        <div
                            class="mt-3 sm:mt-5 pt-2.5 sm:pt-4 border-t border-slate-100 flex items-center justify-between gap-1.5">
                            <div class="leading-none">
                                <span
                                    class="text-sm sm:text-lg font-black text-slate-900">{{ number_format($product->price) }}</span>
                                <span class="text-[10px] sm:text-xs font-bold text-slate-500">ج.م</span>
                            </div>

                            <button type="button" wire:click="openProduct({{ $product->id }})"
                                class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold bg-slate-900 text-white hover:bg-indigo-600 active:scale-95 transition-all cursor-pointer shrink-0">
                                <span>التفاصيل</span>
                                <svg class="w-3 h-3 rotate-180 hidden sm:inline" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                </svg>
                            </button>
                        </div>
                    </div>

                </article>
            @empty
                <div
                    class="col-span-full bg-white rounded-3xl border border-dashed border-slate-300 p-10 sm:p-14 text-center">
                    <p class="text-sm sm:text-base font-extrabold text-slate-800">مفيش منتجات مطابقة للبحث أو التصنيف ده.
                    </p>
                    <p class="mt-1 text-xs sm:text-sm text-slate-500">جرّب تغيّر التصنيف أو امسح كلمة البحث.</p>
                    <button type="button" wire:click="resetFilters"
                        class="mt-4 inline-flex items-center px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 transition cursor-pointer">
                        عرض كل المنتجات
                    </button>
                </div>
            @endforelse
        </div>
    </div>

    <!-- مودال تفاصيل المنتج + الطلب -->
    @if ($this->selectedProduct)
        @php
            $p = $this->selectedProduct;
            $pImage = filled($p->image)
                ? (Str::startsWith($p->image, ['http://', 'https://']) ? $p->image : asset($p->image))
                : $fallbackImage;
            $stock = (int) $p->stock_quantity;
            $maxQty = max(1, min($stock, (int) config('shop.max_quantity', 50)));
            $total = $p->price * $quantity;
            $field = 'w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white px-3.5 py-3 text-base sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition';
        @endphp

        <div wire:key="product-modal"
            class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4"
            x-data="{ init() { document.body.classList.add('overflow-hidden') }, destroy() { document.body.classList.remove('overflow-hidden') } }"
            x-on:keydown.escape.window="$wire.closeProduct()" wire:click.self="closeProduct">

            <div
                class="relative bg-white rounded-t-3xl sm:rounded-3xl w-full max-w-4xl max-h-[94vh] flex flex-col overflow-hidden shadow-2xl pb-[env(safe-area-inset-bottom)]">

                <button type="button" wire:click="closeProduct" aria-label="إغلاق"
                    class="absolute top-3 left-3 z-20 h-9 w-9 flex items-center justify-center rounded-xl bg-white/90 hover:bg-white text-slate-700 shadow-sm border border-slate-200 cursor-pointer transition">✕</button>

                @if ($placedOrderId)
                    <!-- شاشة التأكيد -->
                    <div class="overflow-y-auto p-6 sm:p-10 text-center">
                        <span
                            class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 ring-8 ring-emerald-50/60">
                            <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2.6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                            </svg>
                        </span>
                        <h2 class="mt-5 text-xl sm:text-2xl font-extrabold text-slate-900">تم تسجيل طلبك بنجاح 🎉</h2>
                        <p class="mt-1.5 text-sm text-slate-500">رقم طلبك
                            <strong class="text-slate-900">#{{ $placedOrderId }}</strong>
                        </p>

                        @if ($whatsappUrl)
                            <p class="mt-5 text-sm text-slate-600 leading-relaxed max-w-md mx-auto">
                                آخر خطوة: ابعت تفاصيل الطلب على واتساب عشان نأكده معاك. الرسالة جاهزة، هتدوس إرسال بس.
                            </p>
                            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener"
                                class="mt-5 inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-2xl bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] px-8 py-3.5 text-sm sm:text-base font-extrabold text-white shadow-lg shadow-emerald-600/25 transition">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 01-.825-.242m9.345-8.334a2.126 2.126 0 00-.476-.095 48.64 48.64 0 00-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0011.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155" />
                                </svg>
                                إرسال الطلب على واتساب
                            </a>
                        @else
                            <p class="mt-5 text-sm text-slate-600 leading-relaxed max-w-md mx-auto">
                                استلمنا طلبك وهنتواصل معاك على رقم الموبايل اللي كتبته لتأكيده.
                            </p>
                        @endif

                        <div class="mt-4">
                            <button type="button" wire:click="closeProduct"
                                class="text-sm font-bold text-slate-500 hover:text-indigo-600 cursor-pointer transition">
                                متابعة التسوق
                            </button>
                        </div>
                    </div>
                @else
                    <form wire:submit="placeOrder" class="flex flex-col min-h-0 flex-1">
                        <div class="overflow-y-auto flex-1">
                            <div class="grid md:grid-cols-5">

                                <!-- بيانات المنتج -->
                                <div class="md:col-span-2 bg-slate-50/70 md:border-l border-slate-100">
                                    <div class="aspect-[4/3] md:aspect-square bg-slate-100 overflow-hidden">
                                        <img src="{{ $pImage }}" alt="{{ $p->name }}"
                                            onerror="this.onerror=null;this.src='{{ $fallbackImage }}';"
                                            class="w-full h-full object-cover">
                                    </div>
                                    <div class="p-4 sm:p-5">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span
                                                class="text-[11px] font-bold text-indigo-600 bg-indigo-50 px-2.5 py-1 rounded-lg">{{ $p->category?->name ?? 'عام' }}</span>
                                            @if ($p->is_customizable)
                                                <span
                                                    class="text-[11px] font-bold text-violet-700 bg-violet-50 px-2.5 py-1 rounded-lg">قابل للتخصيص</span>
                                            @endif
                                        </div>
                                        <h2 class="mt-2.5 text-lg sm:text-xl font-extrabold text-slate-900 leading-snug">
                                            {{ $p->name }}</h2>
                                        @if (filled($p->description))
                                            <p class="mt-1.5 text-sm text-slate-500 leading-relaxed">{{ $p->description }}</p>
                                        @endif
                                        <div class="mt-3.5 flex items-center justify-between">
                                            <div class="leading-none">
                                                <span
                                                    class="text-2xl font-black text-slate-900">{{ number_format($p->price) }}</span>
                                                <span class="text-xs font-bold text-slate-500">ج.م</span>
                                            </div>
                                            @if ($stock < 1)
                                                <span
                                                    class="text-xs font-extrabold text-rose-700 bg-rose-50 px-2.5 py-1 rounded-full">نفذت</span>
                                            @elseif ($stock <= 5)
                                                <span
                                                    class="text-xs font-extrabold text-amber-700 bg-amber-50 px-2.5 py-1 rounded-full">باقي {{ $stock }} بس</span>
                                            @else
                                                <span
                                                    class="text-xs font-extrabold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">متوفر</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- الطلب -->
                                <div class="md:col-span-3 p-4 sm:p-6 space-y-4">
                                    <h3 class="text-base font-extrabold text-slate-900">اطلب المنتج ده</h3>

                                    @error('form')
                                        <div
                                            class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm font-bold text-rose-700">
                                            {{ $message }}</div>
                                    @enderror

                                    @if ($stock < 1)
                                        <div
                                            class="rounded-2xl bg-slate-50 border border-dashed border-slate-300 p-6 text-center text-sm font-bold text-slate-500">
                                            المنتج ده نفذ حاليًا. تقدر تتصفح باقي المنتجات.
                                        </div>
                                    @else
                                        <!-- الكمية -->
                                        <div>
                                            <label class="block text-xs font-extrabold text-slate-700 mb-1.5">الكمية</label>
                                            <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50/70">
                                                <button type="button" wire:click="decrementQuantity"
                                                    @disabled($quantity <= 1) aria-label="تقليل"
                                                    class="h-11 w-11 text-xl font-bold text-slate-700 hover:text-indigo-600 disabled:opacity-30 cursor-pointer transition">−</button>
                                                <span
                                                    class="min-w-12 text-center text-base font-black text-slate-900">{{ $quantity }}</span>
                                                <button type="button" wire:click="incrementQuantity"
                                                    @disabled($quantity >= $maxQty) aria-label="زيادة"
                                                    class="h-11 w-11 text-xl font-bold text-slate-700 hover:text-indigo-600 disabled:opacity-30 cursor-pointer transition">+</button>
                                            </div>
                                            @error('quantity')
                                                <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        @if ($p->is_customizable)
                                            <div>
                                                <label class="block text-xs font-extrabold text-slate-700 mb-1.5">تفاصيل التخصيص
                                                    <span class="font-semibold text-slate-400">(اختياري)</span></label>
                                                <textarea rows="2" wire:model="customization"
                                                    placeholder="مثال: اسم «أحمد» بخط عريض، لون أسود، أو ابعت الصورة على واتساب بعد التأكيد"
                                                    class="{{ $field }}"></textarea>
                                                @error('customization')
                                                    <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        @endif

                                        <div class="border-t border-slate-100 pt-4 space-y-4">
                                            <p class="text-xs font-extrabold text-slate-400">بيانات التوصيل</p>

                                            <div class="grid sm:grid-cols-2 gap-4">
                                                <div>
                                                    <label for="o-name"
                                                        class="block text-xs font-extrabold text-slate-700 mb-1.5">الاسم</label>
                                                    <input id="o-name" type="text" wire:model="customer_name"
                                                        autocomplete="name" placeholder="اسمك بالكامل" class="{{ $field }}">
                                                    @error('customer_name')
                                                        <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                                    @enderror
                                                </div>
                                                <div>
                                                    <label for="o-phone"
                                                        class="block text-xs font-extrabold text-slate-700 mb-1.5">رقم الموبايل</label>
                                                    <input id="o-phone" type="tel" wire:model="customer_phone"
                                                        autocomplete="tel" inputmode="tel" dir="ltr"
                                                        placeholder="01012345678" class="{{ $field }}">
                                                    @error('customer_phone')
                                                        <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                                    @enderror
                                                </div>
                                            </div>

                                            <div>
                                                <label for="o-address"
                                                    class="block text-xs font-extrabold text-slate-700 mb-1.5">عنوان التوصيل</label>
                                                <input id="o-address" type="text" wire:model="address"
                                                    autocomplete="street-address"
                                                    placeholder="المحافظة، المنطقة، الشارع، رقم العمارة"
                                                    class="{{ $field }}">
                                                @error('address')
                                                    <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div>
                                                <label for="o-notes"
                                                    class="block text-xs font-extrabold text-slate-700 mb-1.5">ملاحظات إضافية
                                                    <span class="font-semibold text-slate-400">(اختياري)</span></label>
                                                <textarea id="o-notes" rows="2" wire:model="notes"
                                                    placeholder="أي تعليمات إضافية للتوصيل أو المواعيد"
                                                    class="{{ $field }}"></textarea>
                                                @error('notes')
                                                    <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            {{-- Honeypot ضد البوتات --}}
                                            <div class="hidden" aria-hidden="true">
                                                <label for="o-website">Website</label>
                                                <input id="o-website" type="text" wire:model="website" tabindex="-1"
                                                    autocomplete="off">
                                            </div>
                                        </div>
                                    @endif
                                </div>

                            </div>
                        </div>

                        {{-- شريط سفلي ثابت داخل المودال للإجمالي وزر الإرسال --}}
                        @if ($stock >= 1)
                            <div
                                class="shrink-0 border-t border-slate-100 bg-white px-4 sm:px-6 py-3.5 flex items-center justify-between gap-4">
                                <div class="leading-tight">
                                    <span class="block text-[11px] font-bold text-slate-400">الإجمالي</span>
                                    <span class="text-lg sm:text-xl font-black text-slate-900">{{ number_format($total) }}</span>
                                    <span class="text-xs font-bold text-slate-500">ج.م</span>
                                </div>

                                <button type="submit" wire:loading.attr="disabled" wire:target="placeOrder"
                                    class="inline-flex items-center justify-center gap-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 active:scale-[0.99] px-6 sm:px-8 py-3 text-sm font-extrabold text-white shadow-lg shadow-indigo-600/25 transition cursor-pointer disabled:opacity-60">
                                    <svg wire:loading wire:target="placeOrder" class="w-4 h-4 animate-spin" fill="none"
                                        viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                            stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor"
                                            d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                    <span wire:loading.remove wire:target="placeOrder">تأكيد الطلب</span>
                                    <span wire:loading wire:target="placeOrder">جاري التسجيل...</span>
                                </button>
                            </div>
                        @endif
                    </form>
                @endif

            </div>
        </div>
    @endif
</div>