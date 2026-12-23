<?php

use App\Models\PromoVideo;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
    #[Layout('components.layouts.shop')]
    #[Title('العروض والفيديوهات')]
    class extends Component {
    /** فيديوهات العروض: روابط بس، والتشغيل من المصدر الأصلي. */
    #[Computed]
    public function items(): array
    {
        return PromoVideo::live()->get()->map->payload()->filter()->values()->all();
    }
};
?>

@php
    $items = $this->items;
    $total = count($items);
    $providerIcon = [
        'youtube' => 'M10 15l5.19-3L10 9v6zm11.56-7.83c.13.47.22 1.1.28 1.9.07.8.1 1.49.1 2.09L22 12c0 2.19-.16 3.8-.44 4.83-.25.9-.83 1.48-1.73 1.73-.47.13-1.33.22-2.65.28-1.3.07-2.49.1-3.59.1L12 19c-4.19 0-6.8-.16-7.83-.44-.9-.25-1.48-.83-1.73-1.73-.13-.47-.22-1.1-.28-1.9-.07-.8-.1-1.49-.1-2.09L2 12c0-2.19.16-3.8.44-4.83.25-.9.83-1.48 1.73-1.73.47-.13 1.33-.22 2.65-.28 1.3-.07 2.49-.1 3.59-.1L12 5c4.19 0 6.8.16 7.83.44.9.25 1.48.83 1.73 1.73z',
    ];
@endphp

<div class="bg-slate-950 text-white">
    @if ($total === 0)
        <div class="min-h-[calc(100svh-4rem)] flex items-center justify-center px-6">
            <div class="text-center max-w-sm">
                <div class="mx-auto h-20 w-20 rounded-full bg-white/10 flex items-center justify-center text-4xl">🎬</div>
                <h1 class="mt-5 text-xl font-extrabold">مفيش عروض دلوقتي</h1>
                <p class="mt-2 text-sm text-slate-400 font-semibold leading-relaxed">ارجع تاني قريب، هنحط هنا أحدث الفيديوهات والعروض والخصومات.</p>
                <a href="/products" class="mt-6 inline-flex px-6 py-3 rounded-2xl bg-white text-indigo-700 font-extrabold hover:bg-indigo-50 transition">تصفّح المنتجات</a>
            </div>
        </div>
    @else
        <div wire:ignore class="relative"
            x-data="{
                items: @js($items),
                active: 0,
                tapped: {},
                now: Date.now(),
                init() {
                    const root = this.$refs.feed;
                    const io = new IntersectionObserver((entries) => {
                        entries.forEach((e) => {
                            if (e.isIntersecting) {
                                const i = Number(e.target.dataset.i);
                                if (i !== this.active) { this.active = i; this.tapped = {}; }
                            }
                        });
                    }, { root: root, threshold: 0.6 });
                    this.$nextTick(() => root.querySelectorAll('[data-i]').forEach((el) => io.observe(el)));
                    setInterval(() => { this.now = Date.now(); }, 1000);
                    window.addEventListener('keydown', (e) => {
                        if (e.key === 'ArrowDown') { e.preventDefault(); this.go(1); }
                        if (e.key === 'ArrowUp') { e.preventDefault(); this.go(-1); }
                    });
                },
                go(d) {
                    const t = Math.min(this.items.length - 1, Math.max(0, this.active + d));
                    const el = this.$refs.feed.querySelector('[data-i=\'' + t + '\']');
                    if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                },
                play(i) { this.tapped = Object.assign({}, this.tapped, { [i]: true }); },
                playing(i) {
                    const it = this.items[i];
                    return this.active === i && (!!this.tapped[i] || !!it.embed_auto || it.is_file);
                },
                src(i) {
                    const it = this.items[i];
                    return this.tapped[i] ? it.embed : (it.embed_auto || it.embed);
                },
                left(i) {
                    const end = this.items[i].ends_at_ms;
                    if (!end) { return ''; }
                    let s = Math.floor((end - this.now) / 1000);
                    if (s <= 0) { return 'انتهى العرض'; }
                    const d = Math.floor(s / 86400); s %= 86400;
                    const h = String(Math.floor(s / 3600)).padStart(2, '0'); s %= 3600;
                    const m = String(Math.floor(s / 60)).padStart(2, '0');
                    const sec = String(s % 60).padStart(2, '0');
                    return 'ينتهي خلال ' + (d > 0 ? d + ' يوم ' : '') + h + ':' + m + ':' + sec;
                },
                share(i) {
                    const it = this.items[i];
                    const data = { title: it.title, url: it.original };
                    if (navigator.share) { navigator.share(data).catch(() => {}); }
                    else if (navigator.clipboard) { navigator.clipboard.writeText(it.original); }
                }
            }">

            <!-- الفيد -->
            <div x-ref="feed"
                class="h-[calc(100svh-4rem)] overflow-y-auto snap-y snap-mandatory overscroll-contain scroll-smooth [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                @foreach ($items as $i => $it)
                    <section data-i="{{ $i }}" class="snap-start snap-always h-full w-full flex items-center justify-center md:py-4">
                        <article
                            class="relative h-full w-full md:w-auto md:aspect-[9/16] md:max-h-[820px] md:rounded-3xl overflow-hidden bg-black md:shadow-2xl md:ring-1 md:ring-white/10">

                            <!-- الغلاف -->
                            <div class="absolute inset-0 bg-gradient-to-br from-indigo-900 via-slate-900 to-violet-900">
                                @if (!empty($it['thumbnail']))
                                    <img src="{{ $it['thumbnail'] }}" alt="{{ $it['title'] }}" loading="{{ $i === 0 ? 'eager' : 'lazy' }}"
                                        referrerpolicy="no-referrer" onerror="this.style.display='none'"
                                        class="h-full w-full object-cover">
                                @else
                                    <div class="h-full w-full flex items-center justify-center text-7xl opacity-30">🎬</div>
                                @endif
                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/10 to-black/50"></div>
                            </div>

                            <!-- المشغّل (iframe واحد بس في نفس الوقت) -->
                            <template x-if="playing({{ $i }})">
                                <div class="absolute inset-0 bg-black">
                                    @if ($it['is_file'])
                                        <video src="{{ $it['embed'] }}" autoplay muted loop playsinline controls
                                            class="h-full w-full object-contain"></video>
                                    @else
                                        <iframe :src="src({{ $i }})" title="{{ $it['title'] }}"
                                            allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                                            allowfullscreen referrerpolicy="strict-origin-when-cross-origin"
                                            class="h-full w-full border-0"></iframe>
                                    @endif
                                </div>
                            </template>

                            <!-- زر التشغيل -->
                            <button type="button" x-show="!playing({{ $i }})" @click="play({{ $i }})"
                                class="absolute inset-0 flex items-center justify-center cursor-pointer group" aria-label="تشغيل">
                                <span class="h-20 w-20 rounded-full bg-white/20 backdrop-blur-md border border-white/40 flex items-center justify-center group-hover:scale-110 group-active:scale-95 transition">
                                    <svg class="w-9 h-9 text-white ms-1" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5.14v13.72a1 1 0 001.5.86l11-6.86a1 1 0 000-1.72l-11-6.86A1 1 0 008 5.14z" /></svg>
                                </span>
                            </button>

                            <!-- شريط علوي -->
                            <div class="pointer-events-none absolute top-0 inset-x-0 p-3 sm:p-4 flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-black/45 backdrop-blur px-3 py-1 text-[11px] font-extrabold">{{ $it['label'] }}</span>
                                <span class="rounded-full bg-black/45 backdrop-blur px-3 py-1 text-[11px] font-extrabold" dir="ltr">{{ $i + 1 }} / {{ $total }}</span>
                            </div>

                            <!-- أزرار جانبية -->
                            <div class="absolute end-3 bottom-44 flex flex-col gap-3">
                                <a href="{{ $it['original'] }}" target="_blank" rel="noopener noreferrer" title="افتح الفيديو الأصلي"
                                    class="h-11 w-11 rounded-full bg-black/45 backdrop-blur border border-white/20 flex items-center justify-center hover:bg-white/25 active:scale-95 transition">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                                </a>
                                <button type="button" @click="share({{ $i }})" title="مشاركة"
                                    class="h-11 w-11 rounded-full bg-black/45 backdrop-blur border border-white/20 flex items-center justify-center hover:bg-white/25 active:scale-95 transition cursor-pointer">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 100 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186l9.566-5.314m-9.566 7.5l9.566 5.314m0 0a2.25 2.25 0 103.935 2.186 2.25 2.25 0 00-3.935-2.186zm0-12.814a2.25 2.25 0 103.933-2.185 2.25 2.25 0 00-3.933 2.185z" /></svg>
                                </button>
                            </div>

                            <!-- المعلومات + زر الطلب -->
                            <div class="pointer-events-none absolute bottom-0 inset-x-0 p-4 sm:p-5 pt-16 bg-gradient-to-t from-black/80 to-transparent">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if (!empty($it['badge']))
                                        <span class="rounded-full bg-gradient-to-l from-amber-400 to-rose-500 px-3 py-1 text-xs font-black text-white shadow-lg">{{ $it['badge'] }}</span>
                                    @endif
                                    @if ($it['ends_at_ms'])
                                        <span class="rounded-full bg-black/50 backdrop-blur px-2.5 py-1 text-[11px] font-extrabold text-amber-300" x-text="left({{ $i }})"></span>
                                    @endif
                                </div>
                                <h2 class="mt-2 text-lg sm:text-xl font-extrabold leading-snug drop-shadow">{{ $it['title'] }}</h2>
                                @if (!empty($it['description']))
                                    <p x-show="!playing({{ $i }})" class="mt-1 text-xs sm:text-sm text-slate-200 font-semibold leading-relaxed line-clamp-2">{{ $it['description'] }}</p>
                                @endif
                                <a href="{{ $it['cta_url'] }}"
                                    class="pointer-events-auto mt-3 flex items-center justify-center gap-2 w-full rounded-2xl bg-white py-3 text-sm sm:text-base font-extrabold text-indigo-700 shadow-xl hover:bg-indigo-50 active:scale-[.98] transition">
                                    {{ $it['cta_label'] }}
                                    <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" /></svg>
                                </a>
                            </div>
                        </article>
                    </section>
                @endforeach
            </div>

            <!-- أسهم التنقل (ديسكتوب) -->
            @if ($total > 1)
                <div class="hidden md:flex flex-col gap-3 absolute top-1/2 -translate-y-1/2" style="left: calc(50% + 260px);">
                    <button type="button" @click="go(-1)" :disabled="active === 0" aria-label="السابق"
                        class="h-12 w-12 rounded-full bg-white/10 hover:bg-white/20 disabled:opacity-30 border border-white/15 flex items-center justify-center transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                    </button>
                    <button type="button" @click="go(1)" :disabled="active === items.length - 1" aria-label="التالي"
                        class="h-12 w-12 rounded-full bg-white/10 hover:bg-white/20 disabled:opacity-30 border border-white/15 flex items-center justify-center transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                    </button>
                </div>
            @endif
        </div>
    @endif
</div>
