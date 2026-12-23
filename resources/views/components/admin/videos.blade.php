<?php

use App\Models\PromoVideo;
use App\Support\VideoLink;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
    #[Layout('components.layouts.admin')]
    class extends Component {
    public bool $showForm = false;
    public ?int $editingId = null;

    public string $url = '';
    public string $title = '';
    public string $description = '';
    public string $badge = '';
    public string $cta_label = '';
    public string $cta_url = '';
    public string $thumbnail_url = '';
    public string $ends_at = '';
    public bool $is_active = true;

    public ?string $flashMessage = null;

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $v = PromoVideo::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $v->id;
        $this->url = $v->url;
        $this->title = $v->title;
        $this->description = (string) $v->description;
        $this->badge = (string) $v->badge;
        $this->cta_label = (string) $v->cta_label;
        $this->cta_url = (string) $v->cta_url;
        $this->thumbnail_url = (string) $v->thumbnail_url;
        $this->ends_at = $v->ends_at?->format('Y-m-d') ?? '';
        $this->is_active = $v->is_active;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset(['editingId', 'url', 'title', 'description', 'badge', 'cta_label', 'cta_url', 'thumbnail_url', 'ends_at']);
        $this->is_active = true;
        $this->resetValidation();
    }

    /** بيعرض نوع الرابط وقت الكتابة */
    #[Computed]
    public function detected(): ?array
    {
        return filled($this->url) ? VideoLink::parse($this->url) : null;
    }

    public function save(): void
    {
        $safeLink = function (string $attr, mixed $value, \Closure $fail) {
            if (blank($value)) {
                return;
            }
            $ok = (str_starts_with($value, '/') && ! str_starts_with($value, '//')) || preg_match('#^https?://#i', $value);
            if (! $ok) {
                $fail('اكتب رابط يبدأ بـ / (صفحة في موقعك) أو بـ https://');
            }
        };

        $data = $this->validate([
            'url' => ['required', 'string', 'max:2000', function ($a, $v, $fail) {
                if (! VideoLink::parse($v)) {
                    $fail('الرابط ده مش مدعوم. استخدم رابط فيديو من يوتيوب أو فيسبوك أو إنستجرام أو تيك توك (الرابط الكامل مش المختصر)، أو رابط ملف mp4 مباشر.');
                }
            }],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'badge' => ['nullable', 'string', 'max:30'],
            'cta_label' => ['nullable', 'string', 'max:30'],
            'cta_url' => ['nullable', 'string', 'max:500', $safeLink],
            'thumbnail_url' => ['nullable', 'url', 'max:1000', 'starts_with:http://,https://'],
            'ends_at' => ['nullable', 'date'],
        ], [
            'required' => 'الحقل ده مطلوب.',
            'max' => 'النص طويل جدًا.',
            'url' => 'اكتب رابط صحيح.',
            'date' => 'اكتب تاريخ صحيح.',
            'starts_with' => 'الرابط لازم يبدأ بـ https://',
        ], [
            'url' => 'رابط الفيديو',
            'title' => 'العنوان',
        ]);

        $link = VideoLink::parse($data['url']);

        $payload = [
            'title' => trim($data['title']),
            'description' => filled($data['description']) ? trim($data['description']) : null,
            'url' => trim($data['url']),
            'provider' => $link['provider'],
            'badge' => filled($data['badge']) ? trim($data['badge']) : null,
            'cta_label' => filled($data['cta_label']) ? trim($data['cta_label']) : null,
            'cta_url' => filled($data['cta_url']) ? trim($data['cta_url']) : null,
            'thumbnail_url' => filled($data['thumbnail_url']) ? trim($data['thumbnail_url']) : null,
            'ends_at' => filled($data['ends_at']) ? Carbon::parse($data['ends_at'])->endOfDay() : null,
            'is_active' => $this->is_active,
        ];

        if ($this->editingId) {
            PromoVideo::findOrFail($this->editingId)->update($payload);
            $this->flashMessage = 'تم تحديث الفيديو.';
        } else {
            PromoVideo::create($payload + ['sort_order' => (int) PromoVideo::max('sort_order') + 1]);
            $this->flashMessage = 'تمت إضافة الفيديو.';
        }

        $this->closeForm();
        unset($this->videos);
    }

    public function toggle(int $id): void
    {
        $v = PromoVideo::findOrFail($id);
        $v->update(['is_active' => ! $v->is_active]);
        unset($this->videos);
    }

    public function move(int $id, string $dir): void
    {
        $ids = PromoVideo::orderBy('sort_order')->orderByDesc('id')->pluck('id')->all();
        $i = array_search($id, $ids, true);
        $j = $dir === 'up' ? $i - 1 : $i + 1;

        if ($i === false || ! isset($ids[$j])) {
            return;
        }

        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $order => $vid) {
            PromoVideo::whereKey($vid)->update(['sort_order' => $order]);
        }
        unset($this->videos);
    }

    public function delete(int $id): void
    {
        PromoVideo::whereKey($id)->delete();
        $this->flashMessage = 'تم حذف الفيديو.';
        unset($this->videos);
    }

    #[Computed]
    public function videos()
    {
        return PromoVideo::orderBy('sort_order')->orderByDesc('id')->get();
    }
};
?>

@php
    $videos = $this->videos;
    $detected = $this->detected;
    $liveCount = $videos->filter(fn ($v) => $v->is_active && ! $v->isExpired())->count();
    $provColor = [
        'youtube' => 'bg-red-50 text-red-700',
        'facebook' => 'bg-blue-50 text-blue-700',
        'instagram' => 'bg-pink-50 text-pink-700',
        'tiktok' => 'bg-slate-900 text-white',
        'file' => 'bg-slate-100 text-slate-700',
    ];
    $input = 'w-full rounded-2xl border border-slate-200 px-4 py-3 text-base sm:text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400';
@endphp

<div class="p-3.5 sm:p-6 lg:p-8 2xl:p-10 space-y-5 sm:space-y-6 max-w-[1680px] mx-auto">

    <!-- Hero -->
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white shadow-xl shadow-slate-900/10">
        <div class="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-indigo-500/20 blur-3xl"></div>
        <div class="relative px-5 sm:px-8 py-6 sm:py-9 flex flex-col lg:flex-row lg:items-end lg:justify-between gap-5">
            <div class="max-w-2xl">
                <span class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] sm:text-xs font-bold text-indigo-200 mb-3">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    فيديوهات العروض
                </span>
                <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-snug">إعلانات وخصومات بشكل <span class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-300 via-violet-300 to-fuchsia-300">الريلز</span></h1>
                <p class="mt-2 text-xs sm:text-base text-slate-300 leading-relaxed">الصق رابط الفيديو من فيسبوك أو إنستجرام أو تيك توك أو يوتيوب. الفيديو بيتشغّل من مكانه الأصلي ومفيش حاجة بتتخزّن على السيرفر.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="/offers" target="_blank" class="px-5 py-3 rounded-2xl bg-white/10 border border-white/15 text-sm font-extrabold hover:bg-white/20 transition">معاينة الصفحة</a>
                <button type="button" wire:click="openCreate" class="px-5 py-3 rounded-2xl bg-white text-indigo-700 text-sm font-extrabold hover:bg-indigo-50 active:scale-95 transition cursor-pointer">+ إضافة فيديو</button>
            </div>
        </div>
    </section>

    @if ($flashMessage)
        <div wire:key="flash-{{ md5($flashMessage) }}" x-data x-init="setTimeout(() => $wire.set('flashMessage', null), 4000)"
            class="rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold px-4 py-3">{{ $flashMessage }}</div>
    @endif

    <!-- القائمة -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="flex items-center justify-between px-4 sm:px-5 py-3.5 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">الفيديوهات</h2>
                <span class="bg-slate-100 text-slate-600 text-xs font-bold px-2.5 py-1 rounded-full">{{ $videos->count() }}</span>
            </div>
            <span class="text-xs font-bold text-emerald-600">{{ $liveCount }} ظاهر للزوار دلوقتي</span>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse ($videos as $v)
                @php
                    $link = \App\Support\VideoLink::parse($v->url);
                    $thumb = $v->thumbnail_url ?: ($link['thumbnail'] ?? null);
                    $expired = $v->isExpired();
                @endphp
                <div wire:key="v-{{ $v->id }}" class="p-4 sm:px-5 flex items-center gap-3 sm:gap-4 {{ (! $v->is_active || $expired) ? 'bg-slate-50/70' : '' }}">
                    <!-- ترتيب -->
                    <div class="flex flex-col gap-1 shrink-0">
                        <button type="button" wire:click="move({{ $v->id }}, 'up')" @disabled($loop->first)
                            class="h-7 w-7 rounded-lg bg-slate-100 text-slate-600 hover:bg-indigo-600 hover:text-white disabled:opacity-30 disabled:hover:bg-slate-100 disabled:hover:text-slate-600 flex items-center justify-center cursor-pointer transition" aria-label="فوق">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                        </button>
                        <button type="button" wire:click="move({{ $v->id }}, 'down')" @disabled($loop->last)
                            class="h-7 w-7 rounded-lg bg-slate-100 text-slate-600 hover:bg-indigo-600 hover:text-white disabled:opacity-30 disabled:hover:bg-slate-100 disabled:hover:text-slate-600 flex items-center justify-center cursor-pointer transition" aria-label="تحت">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                        </button>
                    </div>

                    <!-- غلاف 9:16 -->
                    <div class="relative h-20 w-[45px] sm:h-24 sm:w-[54px] shrink-0 overflow-hidden rounded-xl bg-gradient-to-br from-indigo-900 to-violet-900 border border-slate-200">
                        @if ($thumb)
                            <img src="{{ $thumb }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.display='none'" class="h-full w-full object-cover">
                        @endif
                        <span class="absolute inset-0 flex items-center justify-center text-white/80 text-lg">▶</span>
                    </div>

                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $provColor[$v->provider] ?? 'bg-slate-100 text-slate-700' }}">{{ \App\Support\VideoLink::LABELS[$v->provider] ?? $v->provider }}</span>
                            @if ($v->badge)<span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[10px] font-extrabold">{{ $v->badge }}</span>@endif
                            @if ($expired)<span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 text-[10px] font-extrabold">منتهي</span>@endif
                            @unless ($v->is_active)<span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-extrabold">مخفي</span>@endunless
                        </div>
                        <p class="mt-1 text-sm font-extrabold text-slate-900 truncate">{{ $v->title }}</p>
                        <p class="text-[11px] text-slate-400 font-semibold truncate" dir="ltr" style="text-align:right">{{ $v->url }}</p>
                        @if ($v->ends_at && ! $expired)
                            <p class="text-[11px] text-slate-500 font-semibold">ينتهي {{ $v->ends_at->format('d/m/Y') }}</p>
                        @endif
                    </div>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-1.5 shrink-0">
                        <button type="button" wire:click="toggle({{ $v->id }})"
                            class="px-3 py-1.5 rounded-xl text-xs font-extrabold transition cursor-pointer {{ $v->is_active ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">{{ $v->is_active ? 'ظاهر' : 'مخفي' }}</button>
                        <button type="button" wire:click="openEdit({{ $v->id }})" class="px-3 py-1.5 rounded-xl text-xs font-extrabold bg-slate-100 text-slate-700 hover:bg-indigo-600 hover:text-white transition cursor-pointer">تعديل</button>
                        <button type="button" wire:click="delete({{ $v->id }})" wire:confirm="تحذف الفيديو ده؟"
                            class="px-3 py-1.5 rounded-xl text-xs font-extrabold bg-rose-50 text-rose-700 hover:bg-rose-600 hover:text-white transition cursor-pointer">حذف</button>
                    </div>
                </div>
            @empty
                <div class="p-12 text-center">
                    <p class="text-sm font-bold text-slate-400">لسه مفيش فيديوهات. اضغط «إضافة فيديو» وحط أول رابط.</p>
                </div>
            @endforelse
        </div>
    </div>

    <!-- نموذج الإضافة / التعديل -->
    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center" wire:key="video-form">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="closeForm"></div>

            <form wire:submit="save" class="relative w-full sm:max-w-2xl max-h-[92vh] overflow-y-auto bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl">
                <div class="sticky top-0 z-10 flex items-center justify-between px-5 sm:px-7 py-4 bg-white/95 backdrop-blur border-b border-slate-100">
                    <h2 class="text-base sm:text-lg font-extrabold text-slate-900">{{ $editingId ? 'تعديل فيديو' : 'إضافة فيديو' }}</h2>
                    <button type="button" wire:click="closeForm" class="h-9 w-9 rounded-xl bg-slate-100 text-slate-500 hover:bg-slate-200 text-lg font-black cursor-pointer">×</button>
                </div>

                <div class="p-5 sm:p-7 space-y-5">
                    <div>
                        <label class="block text-xs font-extrabold text-slate-600 mb-1.5">رابط الفيديو *</label>
                        <input type="url" wire:model.live.debounce.400ms="url" dir="ltr" placeholder="https://www.facebook.com/reel/..." class="{{ $input }} text-left">
                        @error('url') <p class="mt-1.5 text-xs font-bold text-rose-600 leading-relaxed">{{ $message }}</p> @enderror
                        @if ($detected && ! $errors->has('url'))
                            <p class="mt-1.5 text-xs font-extrabold text-emerald-600">✓ تم التعرّف عليه: {{ $detected['label'] }}</p>
                        @elseif (filled($url) && ! $errors->has('url'))
                            <p class="mt-1.5 text-xs font-bold text-amber-600">الرابط ده مش مدعوم لسه.</p>
                        @endif
                        <p class="mt-1.5 text-[11px] text-slate-400 font-semibold leading-relaxed">أنسب رابط: افتح الفيديو وانسخ الرابط الكامل من شريط العنوان. فيديو فيسبوك أو إنستجرام لازم يكون عام (Public).</p>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">العنوان *</label>
                            <input type="text" wire:model="title" class="{{ $input }}" placeholder="مثلًا: خصم 30% على الأكواب المطبوعة">
                            @error('title') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">وصف قصير</label>
                            <textarea wire:model="description" rows="2" class="{{ $input }}"></textarea>
                            @error('description') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">شارة (اختياري)</label>
                            <input type="text" wire:model="badge" class="{{ $input }}" placeholder="خصم 30%">
                            @error('badge') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">ينتهي العرض يوم (اختياري)</label>
                            <input type="date" wire:model="ends_at" class="{{ $input }}">
                            @error('ends_at') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">نص زرار الطلب</label>
                            <input type="text" wire:model="cta_label" class="{{ $input }}" placeholder="اطلب الآن">
                            @error('cta_label') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">الزرار يودّي فين؟</label>
                            <input type="text" wire:model="cta_url" dir="ltr" class="{{ $input }} text-left" placeholder="/products أو /wholesale">
                            @error('cta_url') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-extrabold text-slate-600 mb-1.5">رابط صورة الغلاف (اختياري)</label>
                            <input type="url" wire:model="thumbnail_url" dir="ltr" class="{{ $input }} text-left" placeholder="https://...">
                            <p class="mt-1 text-[11px] text-slate-400 font-semibold">يوتيوب بيجيب الغلاف لوحده. باقي المنصات لو سبته فاضي هيظهر غلاف ملوّن لحد ما الزائر يضغط تشغيل.</p>
                            @error('thumbnail_url') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <label class="flex items-center gap-3 rounded-2xl bg-slate-50 border border-slate-200 p-4 cursor-pointer">
                        <input type="checkbox" wire:model="is_active" class="h-5 w-5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-sm font-extrabold text-slate-800">ظاهر للزوار</span>
                    </label>
                </div>

                <div class="sticky bottom-0 px-5 sm:px-7 py-4 bg-white/95 backdrop-blur border-t border-slate-100 flex gap-3">
                    <button type="submit" wire:loading.attr="disabled" wire:target="save"
                        class="flex-1 rounded-2xl bg-gradient-to-l from-indigo-600 to-violet-600 py-3 text-white font-extrabold hover:brightness-110 disabled:opacity-60 transition cursor-pointer">حفظ</button>
                    <button type="button" wire:click="closeForm" class="px-6 rounded-2xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200 transition cursor-pointer">إلغاء</button>
                </div>
            </form>
        </div>
    @endif
</div>
