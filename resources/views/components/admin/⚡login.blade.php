<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.admin-auth')]
class extends Component {
    public string $email = '';
    public string $password = '';
    public bool $remember = false;

    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email) . '|' . request()->ip());
    }

    public function login(): void
    {
        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'اكتب البريد الإلكتروني.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'password.required' => 'اكتب كلمة المرور.',
        ]);

        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'email' => "محاولات كتيرة. جرّب تاني بعد {$seconds} ثانية.",
            ]);
        }

        $ok = Auth::attempt([
            'email' => $this->email,
            'password' => $this->password,
            'is_admin' => true,
        ], $this->remember);

        if (!$ok) {
            RateLimiter::hit($key, 60);
            $this->reset('password');
            throw ValidationException::withMessages([
                'email' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
            ]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        $this->redirectIntended(route('admin.sales'));
    }
};
?>

<div class="mx-auto w-full max-w-md lg:max-w-5xl rounded-3xl overflow-hidden border border-white/10 bg-white shadow-2xl shadow-black/40 flex flex-col lg:flex-row">
    <!-- العمود التعريفي (يظهر على اللابتوب والديسكتوب فقط) -->
    <aside class="hidden lg:flex lg:w-[42%] shrink-0 flex-col justify-between p-9 bg-gradient-to-br from-indigo-950 via-slate-900 to-violet-950 text-white">
        <div>
            <div class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-white/15 px-3.5 py-1.5 text-xs font-bold text-indigo-200">
                <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                <span>بوابة الإدارة الآمنة</span>
            </div>

<div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white p-1.5 shadow-lg shadow-indigo-950/50">
    <img src="{{ asset('images/logo-eltaqwa.png') }}"
         alt="شعار التقوى ستور"
         class="h-full w-full object-contain">
</div>

            <p class="mt-6 text-sm leading-relaxed text-slate-300">
                تحكم كامل في كتالوج المنتجات، التصنيفات، المخزون، وحالة التخصيص من مكان واحد بسرعة وسلاسة.
            </p>
        </div>

        <div class="space-y-3 pt-8 border-t border-white/10 text-xs text-slate-300">
            <div class="flex items-center gap-2.5">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-300 font-bold">✓</span>
                <span>حماية ضد المحاولات المتكررة (Rate Limiting)</span>
            </div>
            <div class="flex items-center gap-2.5">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-indigo-500/15 text-indigo-300 font-bold">✓</span>
                <span>صلاحيات مخصصة لحسابات الإدارة فقط</span>
            </div>
        </div>
    </aside>

    <!-- نموذج تسجيل الدخول -->
    <section class="flex-1 min-w-0 bg-white p-6 sm:p-10 flex flex-col justify-center">
        <!-- هيدر الموبايل والتابلت -->
<!-- هيدر الموبايل والتابلت (معدّل) -->
<div class="lg:hidden flex flex-col items-center text-center mb-6">
    <div class="mb-3 flex h-16 w-16 items-center justify-center rounded-2xl bg-indigo-50 ring-1 ring-indigo-200/80 p-2 shadow-sm">
        <img src="{{ asset('images/logo-eltaqwa.png') }}"
             alt="شعار التقوى ستور"
             class="h-full w-full object-contain">
    </div>
    <h1 class="text-xl sm:text-2xl font-black text-slate-900">التقوى ستور</h1>
    <p class="mt-1 text-xs sm:text-sm text-slate-500">تسجيل دخول لوحة الإدارة</p>
</div>

        <div class="hidden lg:block mb-7">
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">مرحبًا بعودتك</h1>
            <p class="mt-1.5 text-sm text-slate-500">سجّل دخولك بحساب الأدمن للوصول إلى لوحة التحكم.</p>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs sm:text-sm font-bold text-rose-700 flex items-center gap-2.5">
                <svg class="w-4 h-4 shrink-0 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form wire:submit="login" class="space-y-5" x-data="{ show: false }">
            <div>
                <label for="email" class="block text-xs font-extrabold text-slate-700 mb-1.5">
                    البريد الإلكتروني
                </label>
                <div class="relative">
                    <input id="email"
                           type="email"
                           wire:model="email"
                           autocomplete="username"
                           autofocus
                           placeholder="admin@example.com"
                           dir="ltr"
                           class="w-full rounded-xl border bg-slate-50/80 focus:bg-white pl-4 pr-11 py-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 transition @error('email') border-rose-400 focus:ring-rose-500/20 focus:border-rose-500 @else border-slate-200 focus:ring-indigo-500/25 focus:border-indigo-500 @enderror">
                    <svg class="w-4 h-4 text-slate-400 absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                    </svg>
                </div>
                @error('email')
                    <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-xs font-extrabold text-slate-700 mb-1.5">
                    كلمة المرور
                </label>
                <div class="relative">
                    <input id="password"
                           :type="show ? 'text' : 'password'"
                           wire:model="password"
                           autocomplete="current-password"
                           placeholder="••••••••"
                           dir="ltr"
                           class="w-full rounded-xl border bg-slate-50/80 focus:bg-white pl-20 pr-11 py-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 transition @error('password') border-rose-400 focus:ring-rose-500/20 focus:border-rose-500 @else border-slate-200 focus:ring-indigo-500/25 focus:border-indigo-500 @enderror">
                    <svg class="w-4 h-4 text-slate-400 absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                    </svg>
                    <button type="button"
                            @click="show = !show"
                            tabindex="-1"
                            class="absolute left-3 top-1/2 -translate-y-1/2 rounded-lg px-2 py-1 text-xs font-bold text-slate-500 hover:bg-slate-100 hover:text-indigo-600 transition cursor-pointer"
                            x-text="show ? 'إخفاء' : 'إظهار'"></button>
                </div>
                @error('password')
                    <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="pt-0.5">
                <label class="inline-flex items-center gap-2.5 text-xs sm:text-sm font-bold text-slate-600 cursor-pointer select-none">
                    <input type="checkbox"
                           wire:model="remember"
                           class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>تذكّرني على الجهاز ده</span>
                </label>
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="login"
                    class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-700 active:scale-[0.99] px-5 py-3.5 text-sm font-extrabold text-white shadow-lg shadow-indigo-600/25 transition cursor-pointer disabled:opacity-60 flex items-center justify-center gap-2">
                <svg wire:loading wire:target="login" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span wire:loading.remove wire:target="login">تسجيل الدخول</span>
                <span wire:loading wire:target="login">جاري التحقق...</span>
            </button>
        </form>

        <div class="mt-7 pt-5 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-slate-500">
            <a href="/products" class="inline-flex items-center gap-1.5 hover:text-indigo-600 transition">
                <span>→</span>
                <span>الرجوع للمتجر</span>
            </a>
            <span class="text-slate-400 font-semibold">إدارة التقوى ستور</span>
        </div>
    </section>
</div>