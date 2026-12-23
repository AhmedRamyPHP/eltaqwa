<?php

use App\Actions\Orders\ChangeOrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.admin')]
    class extends Component {
    use WithPagination;

    public string $status = '';
    public string $search = '';

    public ?int $viewingId = null;
    public string $note = '';
    public ?string $flashMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setStatus(string $status): void
    {
        $this->status = in_array($status, Order::STATUSES, true) ? $status : '';
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->status = '';
        $this->search = '';
        $this->resetPage();
    }

    public function openOrder(int $id): void
    {
        $this->resetValidation();
        $this->note = '';
        $this->viewingId = $id;
    }

    public function closeOrder(): void
    {
        $this->viewingId = null;
        $this->note = '';
        $this->resetValidation();
    }

    public function changeStatus(string $to): void
    {
        $order = Order::findOrFail($this->viewingId);

        try {
            app(ChangeOrderStatus::class)->handle($order, $to, auth()->id(), trim($this->note));
        } catch (DomainException $e) {
            $this->addError('status', $e->getMessage());
            return;
        }

        $this->flashMessage = 'تم تحديث حالة الطلب #' . $order->id . ' إلى «' . Order::meta($to)['label'] . '».';
        $this->note = '';
        unset($this->orders, $this->counts, $this->viewing);
    }

    #[Computed]
    public function counts(): array
    {
        $rows = DB::table('orders')->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return ['all' => (int) $rows->sum()] + $rows->map(fn($c) => (int) $c)->all();
    }

    #[Computed]
    public function orders()
    {
        $term = trim($this->search);

        return Order::query()
            ->withCount('items')
            ->when($this->status !== '', fn($q) => $q->where('status', $this->status))
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('customer_name', 'like', "%{$term}%")
                        ->orWhere('customer_phone', 'like', "%{$term}%");

                    if (ctype_digit(ltrim($term, '#'))) {
                        $sub->orWhere('id', (int) ltrim($term, '#'));
                    }
                });
            })
            ->latest('id')
            ->paginate(12);
    }

    #[Computed]
    public function viewing()
    {
        return $this->viewingId
            ? Order::with(['items', 'statusHistories.user'])->find($this->viewingId)
            : null;
    }
};
?>

@php
    $fmt = fn($n) => number_format((float) $n);
    $waLink = function ($phone, $text = null) {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $intl = str_starts_with($digits, '0') ? '2' . $digits : $digits;
        return 'https://wa.me/' . $intl . ($text ? '?text=' . rawurlencode($text) : '');
    };
    $hasFilters = $status !== '' || trim($search) !== '';
    $counts = $this->counts;
    $orders = $this->orders;
    $btnTone = [
        'processing' => 'bg-sky-600 hover:bg-sky-700 text-white',
        'shipped' => 'bg-indigo-600 hover:bg-indigo-700 text-white',
        'delivered' => 'bg-emerald-600 hover:bg-emerald-700 text-white',
        'cancelled' => 'bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white',
        'returned' => 'bg-orange-50 hover:bg-orange-600 text-orange-700 hover:text-white',
    ];
    $btnLabel = [
        'processing' => 'تأكيد الطلب',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التسليم واستلام الفلوس',
        'cancelled' => 'إلغاء الطلب',
        'returned' => 'مرتجع / فشل التسليم',
    ];
    $confirmMsg = [
        'cancelled' => 'متأكد إنك عاوز تلغي الطلب ده؟ هيرجع المخزون.',
        'returned' => 'متأكد إن الطلب ده رجع ولم يتم استلامه؟ مش هيتحسب في المبيعات.',
        'delivered' => 'تأكيد إن العميل استلم الطلب ودفع؟ هيتحسب في المبيعات.',
    ];
@endphp

<div class="p-3.5 sm:p-6 lg:p-8 2xl:p-10 space-y-5 sm:space-y-6 max-w-[1680px] mx-auto">

    <!-- Hero -->
    <section
        class="relative overflow-hidden rounded-3xl bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white shadow-xl shadow-slate-900/10">
        <div class="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-indigo-500/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-64 w-64 rounded-full bg-violet-500/20 blur-3xl"></div>
        <div class="relative px-5 sm:px-8 py-6 sm:py-9">
            <div
                class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] sm:text-xs font-bold text-indigo-200 backdrop-blur-sm mb-3">
                <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                إدارة الطلبات
            </div>
            <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-snug">
                تابع طلباتك من <span
                    class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-300 via-violet-300 to-fuchsia-300">أول
                    لحظة لحد التسليم</span>
            </h1>
            <p class="mt-2 text-xs sm:text-base text-slate-300 leading-relaxed max-w-2xl">
                الطلب بيتحسب في المبيعات لما حالته تبقى «تم التسليم» بس، يعني لما العميل يستلم ويدفع.
            </p>
        </div>
    </section>

    @if ($flashMessage)
        <div wire:key="flash-{{ md5($flashMessage) }}" x-data x-init="setTimeout(() => $wire.set('flashMessage', null), 4500)"
            class="px-4 py-3 rounded-2xl bg-emerald-50 border border-emerald-200/80 text-emerald-900 text-xs sm:text-sm font-bold flex items-center justify-between gap-3 shadow-xs">
            <div class="flex items-center gap-2.5">
                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-500 text-white">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                    </svg>
                </span>
                <span>{{ $flashMessage }}</span>
            </div>
            <button type="button" wire:click="$set('flashMessage', null)"
                class="text-emerald-700 hover:text-emerald-950 font-bold cursor-pointer">✕</button>
        </div>
    @endif

    <!-- أدوات: بحث + فلتر الحالة -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs">
        <div class="p-3.5 sm:p-4 space-y-3.5">
            <div class="relative">
                <input type="text" wire:model.live.debounce.300ms="search"
                    placeholder="ابحث باسم العميل أو رقم الموبايل أو رقم الطلب..."
                    class="w-full rounded-2xl border border-slate-200 bg-slate-50/70 focus:bg-white pr-10 pl-9 py-3 text-base sm:text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                <svg class="w-4 h-4 text-slate-400 absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" />
                </svg>
                @if ($search !== '')
                    <button type="button" wire:click="$set('search', '')"
                        class="absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
                @endif
            </div>

            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5">
                <button type="button" wire:click="setStatus('')"
                    class="px-4 py-2 rounded-full text-xs sm:text-sm font-bold whitespace-nowrap transition cursor-pointer {{ $status === '' ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/25' : 'bg-white text-slate-700 border border-slate-200 hover:border-indigo-300 hover:text-indigo-600' }}">
                    الكل <span class="opacity-70 font-semibold">({{ $counts['all'] ?? 0 }})</span>
                </button>
                @foreach (\App\Models\Order::STATUSES as $s)
                    <button type="button" wire:key="st-{{ $s }}" wire:click="setStatus('{{ $s }}')"
                        class="px-4 py-2 rounded-full text-xs sm:text-sm font-semibold whitespace-nowrap transition cursor-pointer {{ $status === $s ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/25' : 'bg-white text-slate-700 border border-slate-200 hover:border-indigo-300 hover:text-indigo-600' }}">
                        {{ \App\Models\Order::meta($s)['label'] }}
                        <span class="opacity-70">({{ $counts[$s] ?? 0 }})</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <!-- القايمة -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 overflow-hidden shadow-xs">
        <div class="flex items-center justify-between px-4 sm:px-5 py-3.5 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">الطلبات</h2>
                <span class="bg-slate-100 text-slate-600 text-xs font-bold px-2.5 py-1 rounded-full">{{ $orders->total() }}</span>
            </div>
            @if ($hasFilters)
                <button type="button" wire:click="resetFilters"
                    class="text-xs font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer">إعادة ضبط الفلاتر</button>
            @endif
        </div>

        <!-- جدول (ديسكتوب) -->
        <div class="hidden lg:block">
            <table class="w-full text-right text-sm">
                <thead class="bg-slate-50/90 border-b border-slate-200/80 text-xs font-extrabold text-slate-500">
                    <tr>
                        <th class="py-3.5 px-5">الطلب</th>
                        <th class="py-3.5 px-4">العميل</th>
                        <th class="py-3.5 px-4">الإجمالي</th>
                        <th class="py-3.5 px-4">الحالة</th>
                        <th class="py-3.5 px-4">التاريخ</th>
                        <th class="py-3.5 px-5 text-left">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($orders as $o)
                        @php $m = \App\Models\Order::meta($o->status); @endphp
                        <tr wire:key="order-{{ $o->id }}" class="hover:bg-slate-50/70 transition">
                            <td class="py-3.5 px-5">
                                <span class="font-extrabold text-slate-900">#{{ $o->id }}</span>
                                <span class="block text-xs text-slate-400 font-semibold">{{ $o->items_count }} منتج</span>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="font-bold text-slate-800">{{ $o->customer_name }}</span>
                                <span dir="ltr" class="block text-xs text-slate-400 font-semibold text-right">{{ $o->customer_phone }}</span>
                            </td>
                            <td class="py-3.5 px-4 font-black text-slate-900 whitespace-nowrap">{{ $fmt($o->total) }}
                                <span class="text-xs font-bold text-slate-400">ج.م</span></td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-extrabold {{ $m['badge'] }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $m['dot'] }}"></span>{{ $m['label'] }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-xs font-semibold text-slate-500 whitespace-nowrap">
                                {{ $o->created_at->format('d/m/Y · h:i A') }}</td>
                            <td class="py-3.5 px-5 text-left whitespace-nowrap">
                                <button type="button" wire:click="openOrder({{ $o->id }})"
                                    class="inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-700 hover:bg-indigo-600 hover:text-white active:scale-95 transition cursor-pointer">
                                    التفاصيل والإجراءات
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-14 text-center text-sm font-bold text-slate-400">لا توجد طلبات مطابقة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- كروت (موبايل) -->
        <div class="lg:hidden divide-y divide-slate-100">
            @forelse ($orders as $o)
                @php $m = \App\Models\Order::meta($o->status); @endphp
                <button type="button" wire:key="order-m-{{ $o->id }}" wire:click="openOrder({{ $o->id }})"
                    class="w-full text-right p-4 flex items-center justify-between gap-3 hover:bg-slate-50/70 transition cursor-pointer">
                    <div class="min-w-0">
                        <p class="text-sm font-extrabold text-slate-900 truncate">#{{ $o->id }} · {{ $o->customer_name }}</p>
                        <p class="mt-0.5 text-[11px] text-slate-400 font-semibold">{{ $o->created_at->format('d/m/Y · h:i A') }}</p>
                        <span class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold {{ $m['badge'] }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $m['dot'] }}"></span>{{ $m['label'] }}
                        </span>
                    </div>
                    <div class="text-left shrink-0">
                        <p class="text-base font-black text-slate-900">{{ $fmt($o->total) }}</p>
                        <p class="text-[11px] font-bold text-slate-400">ج.م</p>
                    </div>
                </button>
            @empty
                <div class="p-10 text-center text-sm font-bold text-slate-400">لا توجد طلبات مطابقة.</div>
            @endforelse
        </div>

        @if ($orders->hasPages())
            <div class="p-4 border-t border-slate-100">{{ $orders->links() }}</div>
        @endif
    </div>

    <!-- تفاصيل الطلب -->
    @if ($this->viewing)
        @php
            $v = $this->viewing;
            $vm = \App\Models\Order::meta($v->status);
            $next = $v->nextStatuses();
        @endphp
        <div wire:key="order-modal-{{ $v->id }}"
            class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4"
            x-data="{ init() { document.body.classList.add('overflow-hidden') }, destroy() { document.body.classList.remove('overflow-hidden') } }"
            x-on:keydown.escape.window="$wire.closeOrder()" wire:click.self="closeOrder">
            <div class="bg-white rounded-t-3xl sm:rounded-3xl w-full max-w-2xl max-h-[94vh] flex flex-col overflow-hidden shadow-2xl pb-[env(safe-area-inset-bottom)]">

                <div class="relative overflow-hidden bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white px-5 sm:px-6 py-4 flex items-center justify-between gap-3">
                    <div class="pointer-events-none absolute -top-10 -left-10 h-28 w-28 rounded-full bg-indigo-500/25 blur-2xl"></div>
                    <div class="relative">
                        <h2 class="text-base sm:text-lg font-extrabold">طلب #{{ $v->id }}</h2>
                        <p class="text-[11px] text-slate-300 mt-0.5">{{ $v->created_at->format('d/m/Y · h:i A') }}</p>
                    </div>
                    <div class="relative flex items-center gap-2.5">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold {{ $vm['badge'] }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $vm['dot'] }}"></span>{{ $vm['label'] }}
                        </span>
                        <button type="button" wire:click="closeOrder"
                            class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 flex items-center justify-center cursor-pointer transition">✕</button>
                    </div>
                </div>

                <div class="overflow-y-auto flex-1 p-5 sm:p-6 space-y-5">
                    @error('status')
                        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm font-bold text-rose-700">{{ $message }}</div>
                    @enderror

                    <!-- العميل -->
                    <div class="rounded-2xl border border-slate-200/80 p-4 space-y-2.5">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold text-slate-400">العميل</p>
                                <p class="text-base font-extrabold text-slate-900 truncate">{{ $v->customer_name }}</p>
                            </div>
                            <a href="{{ $waLink($v->customer_phone, 'أهلاً ' . $v->customer_name . '، بخصوص طلبك رقم #' . $v->id . ' من ' . config('shop.name')) }}"
                                target="_blank" rel="noopener"
                                class="inline-flex items-center gap-1.5 shrink-0 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-2 text-xs font-extrabold text-white transition">
                                واتساب العميل
                            </a>
                        </div>
                        <p dir="ltr" class="text-sm font-bold text-slate-700 text-right">{{ $v->customer_phone }}</p>
                        <p class="text-sm text-slate-600 leading-relaxed">📍 {{ $v->address }}</p>
                        @if (filled($v->notes))
                            <p class="text-sm text-slate-600 leading-relaxed">📝 {{ $v->notes }}</p>
                        @endif
                    </div>

                    <!-- المنتجات -->
                    <div class="rounded-2xl border border-slate-200/80 overflow-hidden">
                        <div class="divide-y divide-slate-100">
                            @foreach ($v->items as $item)
                                <div class="px-4 py-3 flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-extrabold text-slate-900">{{ $item->product_name }}</p>
                                        <p class="text-xs text-slate-400 font-semibold mt-0.5">{{ $item->quantity }} × {{ $fmt($item->price) }} ج.م</p>
                                        @if (filled($item->customization))
                                            <p class="mt-1.5 text-xs font-bold text-violet-700 bg-violet-50 rounded-lg px-2.5 py-1.5 leading-relaxed">✏️ {{ $item->customization }}</p>
                                        @endif
                                    </div>
                                    <p class="text-sm font-black text-slate-900 whitespace-nowrap">{{ $fmt($item->quantity * $item->price) }} ج.م</p>
                                </div>
                            @endforeach
                        </div>
                        <div class="bg-slate-50 px-4 py-3 flex items-center justify-between">
                            <span class="text-sm font-extrabold text-slate-600">الإجمالي (دفع عند الاستلام)</span>
                            <span class="text-lg font-black text-slate-900">{{ $fmt($v->total) }} ج.م</span>
                        </div>
                    </div>

                    <!-- تغيير الحالة -->
                    @if (count($next))
                        <div class="space-y-3">
                            <p class="text-xs font-extrabold text-slate-400">تغيير الحالة</p>
                            <input type="text" wire:model="note" placeholder="ملاحظة على التغيير (اختياري، مثال: سبب الإلغاء)"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white px-3.5 py-2.5 text-base sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                            <div class="flex flex-wrap gap-2">
                                @foreach ($next as $to)
                                    <button type="button" wire:click="changeStatus('{{ $to }}')"
                                        @if (isset($confirmMsg[$to])) wire:confirm="{{ $confirmMsg[$to] }}" @endif
                                        wire:loading.attr="disabled" wire:target="changeStatus"
                                        class="inline-flex items-center justify-center rounded-xl px-4 py-2.5 text-xs sm:text-sm font-extrabold active:scale-95 transition cursor-pointer disabled:opacity-60 {{ $btnTone[$to] ?? 'bg-slate-100 text-slate-700' }}">
                                        {{ $btnLabel[$to] ?? \App\Models\Order::meta($to)['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <p class="text-xs font-bold text-slate-400 bg-slate-50 rounded-xl px-4 py-3">
                            الطلب ده في حالة نهائية ({{ $vm['label'] }}) ومينفعش تتغير.
                        </p>
                    @endif

                    <!-- سجل الحالات -->
                    <div>
                        <p class="text-xs font-extrabold text-slate-400 mb-3">سجل الحالات</p>
                        <ol class="relative border-r-2 border-slate-100 pr-4 space-y-4">
                            @foreach ($v->statusHistories as $h)
                                @php $hm = \App\Models\Order::meta($h->to_status); @endphp
                                <li class="relative">
                                    <span class="absolute -right-[22px] top-1 h-3 w-3 rounded-full ring-4 ring-white {{ $hm['dot'] }}"></span>
                                    <p class="text-sm font-extrabold text-slate-800">{{ $hm['label'] }}</p>
                                    <p class="text-[11px] text-slate-400 font-semibold">
                                        {{ $h->created_at->format('d/m/Y · h:i A') }}
                                        @if ($h->user) · بواسطة {{ $h->user->name }} @endif
                                    </p>
                                    @if (filled($h->note))
                                        <p class="mt-1 text-xs text-slate-500">{{ $h->note }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
