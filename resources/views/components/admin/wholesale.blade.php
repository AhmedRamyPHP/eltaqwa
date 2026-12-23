<?php

use App\Actions\Wholesale\ChangeWholesaleStatus;
use App\Models\WholesaleRequest;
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
    public string $adminNote = '';
    public string $finalTotal = '';
    public ?string $flashMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setStatus(string $status): void
    {
        $this->status = in_array($status, WholesaleRequest::STATUSES, true) ? $status : '';
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->status = '';
        $this->search = '';
        $this->resetPage();
    }

    public function openRequest(int $id): void
    {
        $r = WholesaleRequest::findOrFail($id);
        $this->resetValidation();
        $this->viewingId = $id;
        $this->adminNote = (string) $r->admin_note;
        $this->finalTotal = $r->final_total !== null ? (string) (float) $r->final_total : '';
    }

    public function closeRequest(): void
    {
        $this->viewingId = null;
        $this->adminNote = '';
        $this->finalTotal = '';
        $this->resetValidation();
    }

    public function changeStatus(string $to): void
    {
        $r = WholesaleRequest::findOrFail($this->viewingId);

        try {
            app(ChangeWholesaleStatus::class)->handle($r, $to, auth()->id());
        } catch (DomainException $e) {
            $this->addError('status', $e->getMessage());
            return;
        }

        $r->refresh();
        $this->finalTotal = $r->final_total !== null ? (string) (float) $r->final_total : '';
        $this->flashMessage = 'تم تحديث الصفقة ' . $r->reference() . ' إلى «' . WholesaleRequest::meta($to)['label'] . '».';
        unset($this->requests, $this->counts, $this->viewing, $this->summary);
    }

    public function saveFinalTotal(): void
    {
        $r = WholesaleRequest::findOrFail($this->viewingId);

        if ($r->isPriceLocked()) {
            $this->addError('finalTotal', 'مينفعش تعدّل السعر بعد الشحن.');
            return;
        }

        $this->finalTotal = str_replace([',', ' '], '', strtr($this->finalTotal, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']));

        $this->validate(
            ['finalTotal' => ['nullable', 'numeric', 'min:0', 'max:99999999']],
            ['numeric' => 'اكتب رقم صحيح.', 'min' => 'السعر مينفعش يكون سالب.', 'max' => 'الرقم كبير جدًا.'],
            ['finalTotal' => 'السعر'],
        );

        $r->update(['final_total' => $this->finalTotal === '' ? null : (float) $this->finalTotal]);

        $this->flashMessage = 'تم حفظ السعر المتفق عليه.';
        unset($this->requests, $this->viewing, $this->summary);
    }

    public function saveNote(): void
    {
        $this->validate(['adminNote' => ['nullable', 'string', 'max:2000']]);

        WholesaleRequest::whereKey($this->viewingId)->update([
            'admin_note' => filled($this->adminNote) ? trim($this->adminNote) : null,
        ]);

        $this->flashMessage = 'تم حفظ الملاحظة.';
        unset($this->viewing);
    }

    #[Computed]
    public function counts(): array
    {
        $rows = DB::table('wholesale_requests')->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return ['all' => (int) $rows->sum()] + $rows->map(fn ($c) => (int) $c)->all();
    }

    #[Computed]
    public function summary(): array
    {
        $amount = 'COALESCE(final_total, total)';
        $sum = fn (array $st) => (float) DB::table('wholesale_requests')->whereIn('status', $st)->sum(DB::raw($amount));

        return [
            'negotiating' => $sum(WholesaleRequest::NEGOTIATING),
            'confirmed' => $sum(WholesaleRequest::CONFIRMED_OPEN),
            'delivered' => $sum([WholesaleRequest::DELIVERED]),
        ];
    }

    #[Computed]
    public function requests()
    {
        $term = trim($this->search);

        return WholesaleRequest::query()
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('customer_name', 'like', "%{$term}%")
                        ->orWhere('business_name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");

                    $digits = ltrim(strtoupper($term), 'W-');
                    if ($digits !== '' && ctype_digit($digits)) {
                        $sub->orWhere('id', (int) $digits);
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
            ? WholesaleRequest::with('statusHistories.user')->find($this->viewingId)
            : null;
    }
};
?>

@php
    $fmt = function ($n) {
        $s = number_format((float) $n, 2);
        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    };
    $waLink = function ($phone, $text = null) {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $intl = str_starts_with($digits, '0') ? '2' . $digits : $digits;
        return 'https://wa.me/' . $intl . ($text ? '?text=' . rawurlencode($text) : '');
    };
    $M = \App\Models\WholesaleRequest::class;
    $counts = $this->counts;
    $requests = $this->requests;
    $summary = $this->summary;
    $viewing = $this->viewing;
    $hasFilters = $status !== '' || trim($search) !== '';

    $btnTone = [
        'contacted' => 'bg-sky-600 hover:bg-sky-700 text-white',
        'agreed' => 'bg-violet-600 hover:bg-violet-700 text-white',
        'processing' => 'bg-amber-500 hover:bg-amber-600 text-white',
        'shipped' => 'bg-indigo-600 hover:bg-indigo-700 text-white',
        'delivered' => 'bg-emerald-600 hover:bg-emerald-700 text-white',
        'lost' => 'bg-slate-100 hover:bg-slate-600 text-slate-600 hover:text-white',
        'cancelled' => 'bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white',
        'returned' => 'bg-orange-50 hover:bg-orange-600 text-orange-700 hover:text-white',
    ];
    $btnLabel = [
        'contacted' => 'تم التواصل مع التاجر',
        'agreed' => 'تم الاتفاق على السعر',
        'processing' => 'بدء التجهيز / الطباعة',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التسليم واستلام الفلوس',
        'lost' => 'التاجر رفض العرض',
        'cancelled' => 'إلغاء الصفقة',
        'returned' => 'مرتجع',
    ];
    $confirmMsg = [
        'delivered' => 'تأكيد إن التاجر استلم ودفع؟ الصفقة هتتحسب في مبيعات الجملة.',
        'lost' => 'تقفل الصفقة على إنها مرفوضة؟',
        'cancelled' => 'تلغي الصفقة دي؟',
        'returned' => 'الطلب ده رجع؟ مش هيتحسب في مبيعات الجملة.',
    ];
@endphp

<div class="p-3.5 sm:p-6 lg:p-8 2xl:p-10 space-y-5 sm:space-y-6 max-w-[1680px] mx-auto">

    <!-- Hero -->
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white shadow-xl shadow-slate-900/10">
        <div class="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-indigo-500/20 blur-3xl"></div>
        <div class="relative px-5 sm:px-8 py-6 sm:py-8 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] sm:text-xs font-bold text-indigo-200">
                    <span class="h-2 w-2 rounded-full {{ ($counts['new'] ?? 0) > 0 ? 'bg-rose-400 animate-pulse' : 'bg-emerald-400' }}"></span>
                    إدارة طلبات الجملة
                </span>
                @include('components.admin.partials.wholesale-tabs')
            </div>

            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-5">
                <div>
                    <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-snug">
                        {{ ($counts['new'] ?? 0) > 0 ? 'عندك ' . $counts['new'] . ' طلب جديد محتاج رد' : 'تابع صفقات الجملة لحد التسليم' }}
                    </h1>
                    <p class="mt-2 text-xs sm:text-base text-slate-300 max-w-2xl">الصفقة بتتحسب في مبيعات الجملة لما تبقى «تم التسليم» بس، بالسعر المتفق عليه.</p>
                </div>

                <div class="grid grid-cols-3 gap-2 sm:gap-3 w-full lg:w-auto">
                    <div class="rounded-2xl bg-white/10 border border-white/15 px-3 sm:px-4 py-3">
                        <p class="text-[10px] sm:text-[11px] font-bold text-slate-300">قيد التفاوض</p>
                        <p class="text-base sm:text-xl font-black">{{ $fmt($summary['negotiating']) }}</p>
                    </div>
                    <div class="rounded-2xl bg-white/10 border border-white/15 px-3 sm:px-4 py-3">
                        <p class="text-[10px] sm:text-[11px] font-bold text-slate-300">متفق عليها (جاري)</p>
                        <p class="text-base sm:text-xl font-black text-violet-300">{{ $fmt($summary['confirmed']) }}</p>
                    </div>
                    <div class="rounded-2xl bg-white/10 border border-white/15 px-3 sm:px-4 py-3">
                        <p class="text-[10px] sm:text-[11px] font-bold text-slate-300">اتسلّمت</p>
                        <p class="text-base sm:text-xl font-black text-emerald-300">{{ $fmt($summary['delivered']) }}</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if ($flashMessage)
        <div wire:key="flash-{{ md5($flashMessage) }}" x-data x-init="setTimeout(() => $wire.set('flashMessage', null), 4500)"
            class="rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold px-4 py-3 flex items-center justify-between gap-3">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="cursor-pointer">✕</button>
        </div>
    @endif

    <!-- فلاتر -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs p-3.5 sm:p-5 space-y-3">
        <div class="flex flex-col sm:flex-row gap-3">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="ابحث بالاسم أو المحل أو الموبايل أو رقم الطلب (W-00001)"
                class="flex-1 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-base sm:text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400">
            @if ($hasFilters)
                <button type="button" wire:click="resetFilters" class="px-4 py-2.5 rounded-2xl bg-slate-100 text-slate-600 text-sm font-bold hover:bg-slate-200 transition cursor-pointer">مسح الفلاتر</button>
            @endif
        </div>
        <div class="flex gap-2 overflow-x-auto no-scrollbar pb-0.5">
            <button type="button" wire:click="setStatus('')"
                class="shrink-0 px-4 py-2 rounded-full text-xs sm:text-sm font-extrabold transition cursor-pointer {{ $status === '' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                الكل <span class="opacity-70">({{ $counts['all'] ?? 0 }})</span>
            </button>
            @foreach ($M::STATUSES as $s)
                @php $sm = $M::meta($s); @endphp
                <button type="button" wire:click="setStatus('{{ $s }}')" wire:key="st-{{ $s }}"
                    class="shrink-0 inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs sm:text-sm font-extrabold transition cursor-pointer {{ $status === $s ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <span class="h-2 w-2 rounded-full {{ $sm['dot'] }}"></span>{{ $sm['label'] }}
                    <span class="opacity-70">({{ $counts[$s] ?? 0 }})</span>
                </button>
            @endforeach
        </div>
    </div>

    <!-- القائمة -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="hidden lg:grid grid-cols-12 gap-4 px-6 py-3 bg-slate-50 border-b border-slate-100 text-xs font-extrabold text-slate-500">
            <span class="col-span-1">الرقم</span>
            <span class="col-span-3">التاجر</span>
            <span class="col-span-2">الكمية</span>
            <span class="col-span-2">السعر</span>
            <span class="col-span-2">الحالة</span>
            <span class="col-span-2">التاريخ</span>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse ($requests as $r)
                @php $m = $M::meta($r->status); @endphp
                <button type="button" wire:click="openRequest({{ $r->id }})" wire:key="r-{{ $r->id }}"
                    class="w-full text-start px-4 sm:px-6 py-4 hover:bg-slate-50/80 transition cursor-pointer grid grid-cols-2 lg:grid-cols-12 gap-x-4 gap-y-2 items-center {{ $r->status === 'new' ? 'bg-rose-50/40' : '' }}">
                    <span class="hidden lg:block col-span-1 text-xs font-black text-slate-500" dir="ltr">{{ $r->reference() }}</span>
                    <span class="col-span-2 lg:col-span-3 min-w-0">
                        <span class="block text-sm font-extrabold text-slate-900 truncate">{{ $r->business_name ?: $r->customer_name }}</span>
                        <span class="block text-[11px] sm:text-xs text-slate-400 font-semibold truncate">
                            <span class="lg:hidden" dir="ltr">{{ $r->reference() }} ·</span>
                            {{ $r->business_name ? $r->customer_name . ' · ' : '' }}<span dir="ltr">{{ $r->phone }}</span>
                        </span>
                    </span>
                    <span class="lg:col-span-2 text-sm font-bold text-slate-700">{{ $r->total_quantity }} قطعة
                        @if ($r->discount_percent > 0)<span class="text-[11px] text-emerald-600 font-extrabold">· {{ $fmt($r->discount_percent) }}%</span>@endif
                    </span>
                    <span class="lg:col-span-2 text-sm font-black text-slate-900 text-end lg:text-start">
                        {{ $fmt($r->amount()) }} <span class="text-[11px] text-slate-400">ج.م</span>
                        @if ($r->final_total !== null)<span class="block text-[10px] text-violet-600 font-extrabold">سعر متفق عليه</span>@endif
                    </span>
                    <span class="lg:col-span-2">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] sm:text-xs font-extrabold {{ $m['badge'] }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $m['dot'] }}"></span>{{ $m['label'] }}
                        </span>
                    </span>
                    <span class="lg:col-span-2 text-[11px] sm:text-xs text-slate-400 font-semibold text-end lg:text-start">{{ $r->created_at->format('d/m/Y · h:i A') }}</span>
                </button>
            @empty
                <div class="p-12 text-center text-sm font-bold text-slate-400">{{ $hasFilters ? 'مفيش طلبات مطابقة للفلاتر.' : 'لسه مفيش طلبات جملة.' }}</div>
            @endforelse
        </div>

        @if ($requests->hasPages())
            <div class="px-4 sm:px-6 py-4 border-t border-slate-100">{{ $requests->links() }}</div>
        @endif
    </div>

    <!-- التفاصيل -->
    @if ($viewing)
        @php
            $vm = $M::meta($viewing->status);
            $idx = array_search($viewing->status, $M::PATH, true);
            $next = $viewing->nextStatuses();
        @endphp
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center" wire:key="modal-{{ $viewing->id }}">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="closeRequest"></div>

            <div class="relative w-full sm:max-w-3xl max-h-[92vh] overflow-y-auto bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl">
                <div class="sticky top-0 z-10 flex items-center justify-between gap-3 px-5 sm:px-7 py-4 bg-white/95 backdrop-blur border-b border-slate-100">
                    <div>
                        <h2 class="text-base sm:text-lg font-extrabold text-slate-900">صفقة جملة <span dir="ltr" class="text-indigo-600">{{ $viewing->reference() }}</span></h2>
                        <p class="text-xs text-slate-400 font-semibold">{{ $viewing->created_at->format('d/m/Y · h:i A') }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold {{ $vm['badge'] }}"><span class="h-1.5 w-1.5 rounded-full {{ $vm['dot'] }}"></span>{{ $vm['label'] }}</span>
                        <button type="button" wire:click="closeRequest" class="h-9 w-9 rounded-xl bg-slate-100 text-slate-500 hover:bg-slate-200 text-lg font-black cursor-pointer">×</button>
                    </div>
                </div>

                <div class="p-5 sm:p-7 space-y-6">
                    <!-- مراحل الصفقة -->
                    @if ($idx !== false)
                        <div class="flex items-center">
                            @foreach ($M::PATH as $i => $step)
                                @php $done = $i <= $idx; @endphp
                                <div class="flex items-center {{ $loop->last ? '' : 'flex-1' }}">
                                    <div class="flex flex-col items-center gap-1">
                                        <span class="h-6 w-6 rounded-full flex items-center justify-center text-[11px] font-black {{ $done ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-400' }}">{{ $done ? '✓' : $i + 1 }}</span>
                                        <span class="text-[9px] sm:text-[11px] font-bold text-center whitespace-nowrap {{ $i === $idx ? 'text-indigo-700' : 'text-slate-400' }}">{{ $M::meta($step)['label'] }}</span>
                                    </div>
                                    @unless ($loop->last)
                                        <span class="flex-1 h-0.5 mx-1 -mt-4 {{ $i < $idx ? 'bg-indigo-600' : 'bg-slate-200' }}"></span>
                                    @endunless
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- التاجر -->
                    <div class="rounded-2xl bg-slate-50 border border-slate-200/80 p-4 sm:p-5 grid sm:grid-cols-2 gap-4">
                        <div><p class="text-[11px] font-bold text-slate-400">الاسم</p><p class="text-sm font-extrabold text-slate-900">{{ $viewing->customer_name }}</p></div>
                        <div><p class="text-[11px] font-bold text-slate-400">المحل / الشركة</p><p class="text-sm font-extrabold text-slate-900">{{ $viewing->business_name ?: '—' }}</p></div>
                        <div><p class="text-[11px] font-bold text-slate-400">الموبايل</p><p class="text-sm font-extrabold text-slate-900" dir="ltr" style="text-align:right">{{ $viewing->phone }}</p></div>
                        <div><p class="text-[11px] font-bold text-slate-400">المدينة</p><p class="text-sm font-extrabold text-slate-900">{{ $viewing->city ?: '—' }}</p></div>
                        <div class="sm:col-span-2 flex flex-wrap gap-2">
                            <a href="{{ $waLink($viewing->phone, 'أهلًا ' . $viewing->customer_name . '، معاك التقوى ستور بخصوص طلب الجملة ' . $viewing->reference()) }}" target="_blank" rel="noopener"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-500 text-white text-sm font-extrabold hover:bg-emerald-600 transition">كلّمه على واتساب</a>
                            <a href="tel:{{ $viewing->phone }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-extrabold hover:bg-slate-100 transition">اتصال</a>
                        </div>
                    </div>

                    <!-- الأصناف -->
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 mb-3">الأصناف المطلوبة</h3>
                        <div class="rounded-2xl border border-slate-200/80 divide-y divide-slate-100 overflow-hidden">
                            @foreach ($viewing->items as $i)
                                <div class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-800 truncate">{{ $i['name'] }}</p>
                                        <p class="text-[11px] text-slate-400 font-semibold">{{ $i['quantity'] }} × {{ $fmt($i['unit']) }} ج.م <span class="line-through">({{ $fmt($i['price']) }})</span></p>
                                    </div>
                                    <span class="font-extrabold text-slate-900 whitespace-nowrap">{{ $fmt($i['line_total']) }} ج.م</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3 space-y-1.5 text-sm">
                            <div class="flex justify-between text-slate-500 font-semibold"><span>إجمالي القطع</span><span>{{ $viewing->total_quantity }}</span></div>
                            <div class="flex justify-between text-slate-500 font-semibold"><span>قبل الخصم</span><span>{{ $fmt($viewing->subtotal) }} ج.م</span></div>
                            @if ($viewing->discount_percent > 0)
                                <div class="flex justify-between text-emerald-600 font-extrabold"><span>خصم {{ $fmt($viewing->discount_percent) }}%</span><span>− {{ $fmt($viewing->discount_amount) }} ج.م</span></div>
                            @endif
                            <div class="flex justify-between items-baseline pt-1.5 border-t border-slate-100">
                                <span class="font-extrabold text-slate-900">الإجمالي التقديري</span>
                                <span class="text-lg font-black text-slate-900">{{ $fmt($viewing->total) }} ج.م</span>
                            </div>
                        </div>
                    </div>

                    @if ($viewing->needs_printing || filled($viewing->notes))
                        <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm space-y-1.5">
                            @if ($viewing->needs_printing)<p class="font-extrabold text-amber-800">🖨️ محتاج طباعة (لوجو / اسم / تصميم)</p>@endif
                            @if (filled($viewing->notes))<p class="font-semibold text-amber-900 leading-relaxed">{{ $viewing->notes }}</p>@endif
                        </div>
                    @endif

                    <!-- السعر المتفق عليه -->
                    <div class="rounded-2xl border border-violet-200 bg-violet-50/50 p-4 sm:p-5">
                        <h3 class="text-sm font-extrabold text-slate-900">السعر المتفق عليه</h3>
                        <p class="text-xs text-slate-500 font-semibold mt-1">ده الرقم اللي هيتحسب في مبيعات الجملة. لو سبته فاضي هيتحسب الإجمالي التقديري.</p>
                        @if ($viewing->isPriceLocked())
                            <p class="mt-3 text-xl font-black text-slate-900">{{ $fmt($viewing->amount()) }} ج.م <span class="text-xs font-bold text-slate-400">(مقفول بعد الشحن)</span></p>
                        @else
                            <div class="mt-3 flex flex-col sm:flex-row gap-2">
                                <div class="relative flex-1">
                                    <input type="text" inputmode="decimal" wire:model="finalTotal" placeholder="{{ $fmt($viewing->total) }}" dir="ltr"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-base sm:text-sm font-extrabold text-right focus:outline-none focus:ring-2 focus:ring-violet-500/40 focus:border-violet-400">
                                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">ج.م</span>
                                </div>
                                <button type="button" wire:click="saveFinalTotal" class="px-5 py-2.5 rounded-xl bg-violet-600 text-white text-sm font-extrabold hover:bg-violet-700 transition cursor-pointer">حفظ السعر</button>
                            </div>
                            @error('finalTotal')<p class="mt-1.5 text-xs font-bold text-rose-600">{{ $message }}</p>@enderror
                        @endif
                    </div>

                    <!-- الإجراءات -->
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 mb-3">الخطوة الجاية</h3>
                        @error('status')<div class="mb-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-bold px-4 py-2.5">{{ $message }}</div>@enderror
                        @if ($next)
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                @foreach ($next as $to)
                                    <button type="button" wire:click="changeStatus('{{ $to }}')" wire:key="act-{{ $to }}"
                                        @if (isset($confirmMsg[$to])) wire:confirm="{{ $confirmMsg[$to] }}" @endif
                                        class="px-4 py-3 rounded-xl text-sm font-extrabold transition active:scale-[.98] cursor-pointer {{ $btnTone[$to] ?? 'bg-slate-100 text-slate-700' }}">
                                        {{ $btnLabel[$to] ?? $M::meta($to)['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <p class="text-sm font-bold text-slate-400">الصفقة دي مقفولة ({{ $vm['label'] }}).</p>
                        @endif
                    </div>

                    <!-- ملاحظات -->
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 mb-2">ملاحظاتك (محدش غيرك بيشوفها)</h3>
                        <textarea wire:model="adminNote" rows="3" placeholder="مثلًا: يستلم الخميس، دفع عربون 1000..."
                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-base sm:text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400"></textarea>
                        @error('adminNote')<p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p>@enderror
                        <button type="button" wire:click="saveNote" class="mt-2 px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-extrabold hover:bg-indigo-700 transition cursor-pointer">حفظ الملاحظة</button>
                    </div>

                    <!-- السجل -->
                    @if ($viewing->statusHistories->count())
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 mb-3">سجل الصفقة</h3>
                            <ol class="space-y-2.5">
                                @foreach ($viewing->statusHistories as $h)
                                    @php $hm = $M::meta($h->to_status); @endphp
                                    <li class="flex items-start gap-3 text-sm">
                                        <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $hm['dot'] }}"></span>
                                        <div>
                                            <p class="font-bold text-slate-800">{{ $h->from_status ? $M::meta($h->from_status)['label'] . ' ← ' : '' }}{{ $hm['label'] }}</p>
                                            <p class="text-[11px] text-slate-400 font-semibold">{{ $h->created_at->format('d/m/Y · h:i A') }}@if ($h->user) · {{ $h->user->name }}@endif</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
