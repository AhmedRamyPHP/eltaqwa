<div class="inline-flex rounded-2xl bg-white/10 border border-white/15 p-1 backdrop-blur-sm">
    <a href="{{ route('admin.wholesale') }}"
        class="px-3.5 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-extrabold transition {{ request()->routeIs('admin.wholesale') ? 'bg-white text-indigo-700 shadow' : 'text-slate-200 hover:text-white' }}">طلبات الجملة</a>
    <a href="{{ route('admin.wholesale.sales') }}"
        class="px-3.5 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-extrabold transition {{ request()->routeIs('admin.wholesale.sales') ? 'bg-white text-indigo-700 shadow' : 'text-slate-200 hover:text-white' }}">مبيعات الجملة</a>
</div>
