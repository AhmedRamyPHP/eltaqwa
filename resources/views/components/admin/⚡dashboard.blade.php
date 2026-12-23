<?php

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.admin')]
    class extends Component {
    use WithPagination;
    use WithFileUploads;

    public string $search = '';
    public ?int $filterCategoryId = null;

    // إضافة تصنيف جديد من بورد التصنيفات
    public bool $showBoardNewCategoryBox = false;
    public string $boardNewCategoryName = '';

    // بيانات مودال المنتج
    public bool $showProductModal = false;
    public ?int $editingProductId = null;
    public ?int $category_id = null;
    public bool $showModalNewCategoryBox = false;
    public string $modalNewCategoryName = '';
    public string $name = '';
    public string $price = '';
    public string $stock_quantity = '10';
    public string $description = '';
    public bool $is_customizable = true;
    public bool $is_active = true;
    public $photo;
    public ?string $existingImage = null;

    public ?string $flashMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterCategoryId($value): void
    {
        $this->filterCategoryId = $value !== '' && $value !== null ? (int) $value : null;
        $this->resetPage();
    }

    public function selectFilterCategory(?int $categoryId): void
    {
        $this->filterCategoryId = $categoryId;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->filterCategoryId = null;
        $this->search = '';
        $this->resetPage();
    }

    public function toggleBoardNewCategoryBox(): void
    {
        $this->showBoardNewCategoryBox = !$this->showBoardNewCategoryBox;
        $this->boardNewCategoryName = '';
        $this->resetValidation('boardNewCategoryName');
    }

    public function saveBoardNewCategory(): void
    {
        $validated = $this->validate([
            'boardNewCategoryName' => ['required', 'string', 'max:255'],
        ], [
            'boardNewCategoryName.required' => 'اكتب اسم التصنيف الجديد الأول.',
        ]);

        $catName = trim($validated['boardNewCategoryName']);
        $existing = Category::where('name', $catName)->first();

        if ($existing) {
            $this->filterCategoryId = $existing->id;
            $this->flashMessage = "التصنيف «{$existing->name}» موجود بالفعل وتم اختياره.";
        } else {
            $newCategory = Category::create([
                'name' => $catName,
                'slug' => $this->generateUniqueSlug(Category::class, $catName),
                'sort_order' => ((int) Category::max('sort_order')) + 1,
                'is_active' => true,
            ]);

            $this->filterCategoryId = $newCategory->id;
            $this->flashMessage = "تم إضافة التصنيف «{$newCategory->name}» بنجاح.";
        }

        $this->boardNewCategoryName = '';
        $this->showBoardNewCategoryBox = false;
        $this->resetPage();
        unset($this->categories, $this->stats);
    }

    protected function generateUniqueSlug(string $modelClass, string $sourceText, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($sourceText, '-', 'ar');
        if ($baseSlug === '') {
            $baseSlug = Str::slug(Str::random(8));
        }

        $slug = $baseSlug;
        $counter = 2;

        while (
            $modelClass::where('slug', $slug)
                ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    // ================= المنتجات =================

    public function toggleModalNewCategoryBox(): void
    {
        $this->showModalNewCategoryBox = !$this->showModalNewCategoryBox;

        if ($this->showModalNewCategoryBox) {
            $this->category_id = null;
        } else {
            $this->modalNewCategoryName = '';
            $this->category_id = Category::orderBy('sort_order')->value('id');
        }

        $this->resetValidation(['category_id', 'modalNewCategoryName']);
    }

    public function updatedCategoryId($value): void
    {
        if ($value !== '' && $value !== null) {
            $this->category_id = (int) $value;
            $this->showModalNewCategoryBox = false;
            $this->modalNewCategoryName = '';
            $this->resetValidation(['category_id', 'modalNewCategoryName']);
        }
    }

    public function openCreateProductModal(): void
    {
        $this->resetValidation();
        $this->resetProductForm();
        $firstCategoryId = $this->filterCategoryId ?? Category::orderBy('sort_order')->value('id');

        if ($firstCategoryId) {
            $this->category_id = $firstCategoryId;
        } else {
            $this->showModalNewCategoryBox = true;
        }

        $this->showProductModal = true;
    }

    public function openEditProductModal(int $productId): void
    {
        $this->resetValidation();
        $this->resetProductForm();

        $product = Product::findOrFail($productId);

        $this->editingProductId = $product->id;
        $this->category_id = $product->category_id;
        $this->name = $product->name;
        $this->price = (string) $product->price;
        $this->stock_quantity = (string) ($product->stock_quantity ?? 0);
        $this->description = (string) $product->description;
        $this->is_customizable = (bool) $product->is_customizable;
        $this->is_active = (bool) $product->is_active;
        $this->existingImage = $product->image;
        $this->showProductModal = true;
    }

    public function closeProductModal(): void
    {
        $this->showProductModal = false;
        $this->resetProductForm();
    }

    protected function resetProductForm(): void
    {
        $this->editingProductId = null;
        $this->category_id = null;
        $this->showModalNewCategoryBox = false;
        $this->modalNewCategoryName = '';
        $this->name = '';
        $this->price = '';
        $this->stock_quantity = '10';
        $this->description = '';
        $this->is_customizable = true;
        $this->is_active = true;
        $this->photo = null;
        $this->existingImage = null;
    }

    public function saveProduct(): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_customizable' => ['boolean'],
            'is_active' => ['boolean'],
            'photo' => ['nullable', 'image', 'max:2048'],
        ];

        if ($this->showModalNewCategoryBox) {
            $rules['modalNewCategoryName'] = ['required', 'string', 'max:255'];
        } else {
            $rules['category_id'] = ['required', 'exists:categories,id'];
        }

        $validated = $this->validate($rules, [
            'category_id.required' => 'اختر تصنيفًا من القائمة أو أضف تصنيفًا جديدًا.',
            'modalNewCategoryName.required' => 'اكتب اسم التصنيف الجديد.',
            'name.required' => 'اسم المنتج مطلوب.',
            'price.required' => 'السعر مطلوب.',
            'price.numeric' => 'السعر يجب أن يكون رقمًا صحيحًا.',
            'stock_quantity.required' => 'الكمية مطلوبة.',
            'stock_quantity.integer' => 'الكمية يجب أن تكون رقمًا صحيحًا.',
            'stock_quantity.min' => 'الكمية لا يمكن أن تكون أقل من صفر.',
            'photo.image' => 'الملف المرفوع يجب أن يكون صورة.',
            'photo.max' => 'حجم الصورة يجب ألا يتجاوز 2 ميجابايت.',
        ]);

        if ($this->showModalNewCategoryBox) {
            $catName = trim($validated['modalNewCategoryName']);
            $existingCategory = Category::where('name', $catName)->first();

            if ($existingCategory) {
                $categoryId = $existingCategory->id;
            } else {
                $newCategory = Category::create([
                    'name' => $catName,
                    'slug' => $this->generateUniqueSlug(Category::class, $catName),
                    'sort_order' => ((int) Category::max('sort_order')) + 1,
                    'is_active' => true,
                ]);
                $categoryId = $newCategory->id;
            }
        } else {
            $categoryId = (int) $validated['category_id'];
        }

        $slug = $this->generateUniqueSlug(Product::class, $validated['name'], $this->editingProductId);

        $imagePath = $this->existingImage;

        if ($this->photo) {
            $filename = $slug . '-' . time() . '.' . $this->photo->getClientOriginalExtension();
            $this->photo->storeAs('products', $filename, 'public');
            $imagePath = 'storage/products/' . $filename;
        }

        $data = [
            'category_id' => $categoryId,
            'name' => $validated['name'],
            'slug' => $slug,
            'price' => $validated['price'],
            'stock_quantity' => (int) $validated['stock_quantity'],
            'description' => $validated['description'] ?? '',
            'is_customizable' => $validated['is_customizable'],
            'is_active' => $validated['is_active'],
            'image' => $imagePath,
        ];

        if ($this->editingProductId) {
            Product::findOrFail($this->editingProductId)->update($data);
            $this->flashMessage = 'تم تحديث بيانات المنتج بنجاح.';
        } else {
            Product::create($data);
            $this->flashMessage = $this->showModalNewCategoryBox
                ? 'تم إنشاء التصنيف الجديد وإضافة المنتج بنجاح.'
                : 'تم إضافة المنتج الجديد بنجاح.';
        }

        $this->closeProductModal();
        unset($this->stats, $this->categories);
    }

    public function toggleProductActive(int $productId): void
    {
        $product = Product::findOrFail($productId);
        $product->update(['is_active' => !$product->is_active]);
        $this->flashMessage = 'تم تحديث حالة ظهور المنتج.';
        unset($this->stats);
    }

    public function deleteProduct(int $productId): void
    {
        Product::findOrFail($productId)->delete();
        $this->flashMessage = 'تم حذف المنتج.';
        unset($this->stats, $this->categories);
    }

    // ================= البيانات المحسوبة =================

    #[Computed]
    public function categories()
    {
        return Category::withCount('products')
            ->orderBy('sort_order')
            ->get();
    }

    #[Computed]
    public function stats(): array
    {
        return [
            'total' => Product::count(),
            'active' => Product::where('is_active', true)->count(),
            'customizable' => Product::where('is_customizable', true)->count(),
            'categories' => Category::count(),
        ];
    }

    #[Computed]
    public function products()
    {
        return Product::with('category')
            ->when($this->filterCategoryId, fn($q) => $q->where('category_id', $this->filterCategoryId))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            })
            ->latest('id')
            ->paginate(10);
    }
};
?>

@php
    $resolveImage = function ($path) {
        if (!filled($path)) {
            return null;
        }
        return \Illuminate\Support\Str::startsWith($path, ['http://', 'https://']) ? $path : asset($path);
    };

    $inputClass = 'w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white px-3.5 py-2.5 text-base sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition';
    $hasFilters = !is_null($filterCategoryId) || trim($search) !== '';
@endphp

<div class="p-3.5 sm:p-6 lg:p-8 2xl:p-10 space-y-5 sm:space-y-6 2xl:space-y-8 max-w-[1680px] mx-auto">

    <!-- Hero الداشبورد (نفس لغة تصميم المتجر) -->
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
                        لوحة الإدارة
                    </div>
                    <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-snug">
                        إدارة <span
                            class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-300 via-violet-300 to-fuchsia-300">المنتجات
                            والتصنيفات</span>
                    </h1>
                    <p class="mt-2 text-xs sm:text-base text-slate-300 leading-relaxed max-w-xl">
                        تحكم في المنتجات والأسعار والكميات وظهورها في المتجر من مكان واحد، بسهولة وسرعة.
                    </p>
                </div>

                <button type="button" wire:click="openCreateProductModal"
                    class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl text-sm font-extrabold bg-white text-indigo-700 hover:bg-indigo-50 active:scale-95 shadow-lg shadow-black/10 transition cursor-pointer self-start lg:self-auto">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    <span>منتج جديد</span>
                </button>
            </div>
        </div>
    </section>

    <!-- رسالة تأكيد (تختفي تلقائيًا) -->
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

    <!-- كروت الإحصائيات -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-5 2xl:gap-7">
        <div
            class="group bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs hover:shadow-lg hover:shadow-slate-200/70 hover:-translate-y-0.5 transition-all duration-300">
            <div class="flex items-center justify-between">
                <span class="text-[11px] sm:text-xs font-bold text-slate-500">إجمالي المنتجات</span>
                <span
                    class="flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-700 group-hover:bg-slate-900 group-hover:text-white transition">
                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-black text-slate-900">{{ $this->stats['total'] }}</p>
        </div>

        <div
            class="group bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs hover:shadow-lg hover:shadow-slate-200/70 hover:-translate-y-0.5 transition-all duration-300">
            <div class="flex items-center justify-between">
                <span class="text-[11px] sm:text-xs font-bold text-slate-500">المنتجات النشطة</span>
                <span
                    class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 group-hover:bg-emerald-600 group-hover:text-white transition">
                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-black text-emerald-600">{{ $this->stats['active'] }}</p>
        </div>

        <div
            class="group bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs hover:shadow-lg hover:shadow-slate-200/70 hover:-translate-y-0.5 transition-all duration-300">
            <div class="flex items-center justify-between">
                <span class="text-[11px] sm:text-xs font-bold text-slate-500">قابلة للتخصيص</span>
                <span
                    class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 group-hover:bg-indigo-600 group-hover:text-white transition">
                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-black text-indigo-600">{{ $this->stats['customizable'] }}</p>
        </div>

        <div
            class="group bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-4 sm:p-5 shadow-xs hover:shadow-lg hover:shadow-slate-200/70 hover:-translate-y-0.5 transition-all duration-300">
            <div class="flex items-center justify-between">
                <span class="text-[11px] sm:text-xs font-bold text-slate-500">التصنيفات</span>
                <span
                    class="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-600 group-hover:bg-violet-600 group-hover:text-white transition">
                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-black text-violet-600">{{ $this->stats['categories'] }}</p>
        </div>
    </div>

    <!-- شريط الأدوات: بحث + تصنيفات -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs">
        <div class="p-3.5 sm:p-4 space-y-3.5">
            <div class="flex flex-col md:flex-row md:items-center gap-3">
                <div class="relative flex-1">
                    <input type="text" wire:model.live.debounce.300ms="search"
                        placeholder="ابحث باسم المنتج أو الوصف..."
                        class="w-full rounded-2xl border border-slate-200 bg-slate-50/70 focus:bg-white pr-10 pl-9 py-3 text-base sm:text-sm 2xl:py-3.5 font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                    <svg class="w-4 h-4 text-slate-400 absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                        fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" />
                    </svg>
                    @if ($search !== '')
                        <button type="button" wire:click="$set('search', '')"
                            class="absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400 hover:text-slate-700 cursor-pointer"
                            title="مسح البحث">✕</button>
                    @endif
                </div>

                <button type="button" wire:click="toggleBoardNewCategoryBox"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-3 rounded-2xl text-xs sm:text-sm font-extrabold border border-dashed transition cursor-pointer shrink-0 {{ $showBoardNewCategoryBox ? 'bg-indigo-50 text-indigo-700 border-indigo-400' : 'bg-white text-indigo-600 border-indigo-300 hover:bg-indigo-50/70' }}">
                    <span>{{ $showBoardNewCategoryBox ? '✕ إغلاق' : '+ تصنيف جديد' }}</span>
                </button>
            </div>

            <!-- Pills التصنيفات (نفس شكل المتجر) -->
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5">
                <button type="button" wire:click="selectFilterCategory(null)"
                    class="px-4 py-2 rounded-full text-xs sm:text-sm font-bold whitespace-nowrap transition cursor-pointer {{ is_null($filterCategoryId) ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/25' : 'bg-white text-slate-700 border border-slate-200 hover:border-indigo-300 hover:text-indigo-600' }}">
                    الكل
                    <span class="opacity-70 font-semibold">({{ $this->stats['total'] }})</span>
                </button>

                @foreach ($this->categories as $category)
                    <button type="button" wire:key="filter-cat-{{ $category->id }}"
                        wire:click="selectFilterCategory({{ $category->id }})"
                        class="px-4 py-2 rounded-full text-xs sm:text-sm font-semibold whitespace-nowrap transition cursor-pointer {{ $filterCategoryId === $category->id ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/25' : 'bg-white text-slate-700 border border-slate-200 hover:border-indigo-300 hover:text-indigo-600' }}">
                        {{ $category->name }}
                        <span class="opacity-70">({{ $category->products_count }})</span>
                    </button>
                @endforeach
            </div>

            @if ($showBoardNewCategoryBox)
                <div class="pt-3.5 border-t border-slate-100">
                    <form wire:submit="saveBoardNewCategory"
                        class="flex flex-col sm:flex-row sm:items-start gap-2.5">
                        <div class="flex-1">
                            <input type="text" wire:model="boardNewCategoryName"
                                placeholder="اسم التصنيف الجديد... (مثال: ساعات حائط، بوكسات هدايا)"
                                class="w-full rounded-xl border border-indigo-300 bg-indigo-50/30 focus:bg-white px-4 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                            @error('boardNewCategoryName')
                                <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button type="submit"
                                class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-indigo-600 text-white hover:bg-indigo-700 active:scale-95 transition cursor-pointer">
                                حفظ التصنيف
                            </button>
                            <button type="button" wire:click="toggleBoardNewCategoryBox"
                                class="px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                                إلغاء
                            </button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>

    <!-- المنتجات -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 overflow-hidden shadow-xs">
        <div class="flex items-center justify-between px-4 sm:px-5 py-3.5 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <h2 class="text-sm sm:text-base font-extrabold text-slate-900">قائمة المنتجات</h2>
                <span class="bg-slate-100 text-slate-600 text-xs font-bold px-2.5 py-1 rounded-full">
                    {{ $this->products->total() }}
                </span>
            </div>
            @if ($hasFilters)
                <button type="button" wire:click="resetFilters"
                    class="text-xs font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer">
                    إعادة ضبط الفلاتر
                </button>
            @endif
        </div>

        <div>

            <!-- جدول (ديسكتوب / تابلت) -->
            <div class="hidden lg:block">
                <table class="w-full text-right text-sm table-auto">
                    <thead class="bg-slate-50/90 border-b border-slate-200/80 text-xs font-extrabold text-slate-500">
                        <tr>
                            <th class="py-3.5 px-5">المنتج</th>
                            <th class="py-3.5 px-4">التصنيف</th>
                            <th class="py-3.5 px-4">السعر</th>
                            <th class="py-3.5 px-4">المخزون</th>
                            <th class="py-3.5 px-4 hidden 2xl:table-cell">النوع</th>
                            <th class="py-3.5 px-4">الظهور</th>
                            <th class="py-3.5 px-5 text-left">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($this->products as $product)
                            @php
                                $qty = (int) ($product->stock_quantity ?? 0);
                                $img = $resolveImage($product->image);
                            @endphp
                            <tr wire:key="admin-product-{{ $product->id }}" class="hover:bg-slate-50/70 transition">
                                <td class="py-3 px-5">
                                    <div class="flex items-center gap-3.5">
                                        <div
                                            class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-slate-100 border border-slate-200/80 flex items-center justify-center">
                                            @if ($img)
                                                <img src="{{ $img }}" alt="{{ $product->name }}" loading="lazy"
                                                    onerror="this.style.display='none'"
                                                    class="h-full w-full object-cover">
                                            @else
                                                <svg class="w-6 h-6 text-slate-300" fill="none" viewBox="0 0 24 24"
                                                    stroke="currentColor" stroke-width="1.6">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91M3.75 21h16.5A1.5 1.5 0 0021.75 19.5V4.5A1.5 1.5 0 0020.25 3H3.75A1.5 1.5 0 002.25 4.5v15A1.5 1.5 0 003.75 21z" />
                                                </svg>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-extrabold text-slate-900 line-clamp-1">{{ $product->name }}</div>
                                            <div class="text-xs text-slate-400 line-clamp-1 max-w-xs mt-0.5">
                                                {{ $product->description ?: 'بدون وصف' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <span
                                        class="inline-flex px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700">
                                        {{ $product->category?->name ?? '-' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-black text-slate-900 whitespace-nowrap">
                                    {{ number_format($product->price) }}
                                    <span class="text-xs font-bold text-slate-400">ج.م</span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    @if ($qty === 0)
                                        <span
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-extrabold bg-rose-50 text-rose-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span> نفذت
                                        </span>
                                    @elseif ($qty <= 5)
                                        <span
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-extrabold bg-amber-50 text-amber-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> {{ $qty }} قطع (قليل)
                                        </span>
                                    @else
                                        <span
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-extrabold bg-emerald-50 text-emerald-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> {{ $qty }} قطعة
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap hidden 2xl:table-cell">
                                    @if ($product->is_customizable)
                                        <span
                                            class="inline-flex px-2.5 py-1 rounded-lg text-xs font-bold bg-white text-indigo-700 border border-indigo-100">تخصيص</span>
                                    @else
                                        <span
                                            class="inline-flex px-2.5 py-1 rounded-lg text-xs font-medium bg-slate-900/75 text-white">جاهز</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <button type="button" wire:click="toggleProductActive({{ $product->id }})"
                                        title="اضغط لتغيير حالة الظهور" role="switch"
                                        aria-checked="{{ $product->is_active ? 'true' : 'false' }}"
                                        class="relative inline-flex h-6 w-11 items-center rounded-full transition cursor-pointer {{ $product->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}">
                                        <span
                                            class="inline-block h-4.5 w-4.5 h-[18px] w-[18px] transform rounded-full bg-white shadow transition {{ $product->is_active ? '-translate-x-[22px]' : '-translate-x-[3px]' }}"></span>
                                    </button>
                                    <span
                                        class="ms-2 text-xs font-bold {{ $product->is_active ? 'text-emerald-700' : 'text-slate-400' }}">{{ $product->is_active ? 'ظاهر' : 'مخفي' }}</span>
                                </td>
                                <td class="py-3 px-5 text-left whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" wire:click="openEditProductModal({{ $product->id }})"
                                            title="تعديل"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-700 hover:bg-indigo-600 hover:text-white active:scale-95 transition cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24"
                                                stroke="currentColor" stroke-width="2.2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                            </svg>
                                            تعديل
                                        </button>
                                        <button type="button" wire:click="deleteProduct({{ $product->id }})"
                                            wire:confirm="متأكد إنك عاوز تحذف المنتج ده؟" title="حذف"
                                            class="inline-flex items-center justify-center h-8 w-8 rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white active:scale-95 transition cursor-pointer">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24"
                                                stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-14 px-4">
                                    <div class="text-center">
                                        <p class="text-sm sm:text-base font-extrabold text-slate-800">لا توجد منتجات
                                            مطابقة.</p>
                                        <p class="mt-1 text-xs sm:text-sm text-slate-500">جرّب تغيير التصنيف أو امسح كلمة
                                            البحث.</p>
                                        @if ($hasFilters)
                                            <button type="button" wire:click="resetFilters"
                                                class="mt-4 inline-flex items-center px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 transition cursor-pointer">
                                                عرض كل المنتجات
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- كروت (موبايل) -->
            <div class="lg:hidden divide-y divide-slate-100">
                @forelse ($this->products as $product)
                    @php
                        $qty = (int) ($product->stock_quantity ?? 0);
                        $img = $resolveImage($product->image);
                    @endphp
                    <div wire:key="admin-product-m-{{ $product->id }}" class="p-4 space-y-3">
                        <div class="flex items-start gap-3">
                            <div
                                class="h-16 w-16 shrink-0 overflow-hidden rounded-xl bg-slate-100 border border-slate-200/80 flex items-center justify-center">
                                @if ($img)
                                    <img src="{{ $img }}" alt="{{ $product->name }}" loading="lazy"
                                        onerror="this.style.display='none'" class="h-full w-full object-cover">
                                @else
                                    <svg class="w-6 h-6 text-slate-300" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor" stroke-width="1.6">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91M3.75 21h16.5A1.5 1.5 0 0021.75 19.5V4.5A1.5 1.5 0 0020.25 3H3.75A1.5 1.5 0 002.25 4.5v15A1.5 1.5 0 003.75 21z" />
                                    </svg>
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <span
                                            class="text-[10px] font-bold text-indigo-600">{{ $product->category?->name ?? 'عام' }}</span>
                                        <h3 class="text-sm font-extrabold text-slate-900 line-clamp-1">
                                            {{ $product->name }}</h3>
                                    </div>
                                    <button type="button" wire:click="toggleProductActive({{ $product->id }})"
                                        role="switch" aria-checked="{{ $product->is_active ? 'true' : 'false' }}"
                                        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition cursor-pointer {{ $product->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}">
                                        <span
                                            class="inline-block h-[18px] w-[18px] transform rounded-full bg-white shadow transition {{ $product->is_active ? '-translate-x-[22px]' : '-translate-x-[3px]' }}"></span>
                                    </button>
                                </div>
                                <p class="mt-0.5 text-[11px] text-slate-500 line-clamp-1">
                                    {{ $product->description ?: 'بدون وصف' }}</p>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-black text-slate-900">{{ number_format($product->price) }}
                                        <span class="text-[10px] font-bold text-slate-400">ج.م</span></span>
                                    @if ($qty === 0)
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 text-rose-700">نفذت</span>
                                    @elseif ($qty <= 5)
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-700">{{ $qty }}
                                            قطع (قليل)</span>
                                    @else
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700">{{ $qty }}
                                            قطعة</span>
                                    @endif
                                    @if ($product->is_customizable)
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700">تخصيص</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="openEditProductModal({{ $product->id }})"
                                class="flex-1 inline-flex items-center justify-center gap-1 px-3 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-700 hover:bg-indigo-600 hover:text-white active:scale-95 transition cursor-pointer">
                                تعديل
                            </button>
                            <button type="button" wire:click="deleteProduct({{ $product->id }})"
                                wire:confirm="متأكد إنك عاوز تحذف المنتج ده؟"
                                class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-50 text-rose-700 hover:bg-rose-600 hover:text-white active:scale-95 transition cursor-pointer">
                                حذف
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center">
                        <p class="text-sm font-extrabold text-slate-800">لا توجد منتجات مطابقة.</p>
                        <p class="mt-1 text-xs text-slate-500">جرّب تغيير التصنيف أو امسح كلمة البحث.</p>
                        @if ($hasFilters)
                            <button type="button" wire:click="resetFilters"
                                class="mt-4 inline-flex items-center px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 transition cursor-pointer">
                                عرض كل المنتجات
                            </button>
                        @endif
                    </div>
                @endforelse
            </div>
        </div>

        @if ($this->products->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $this->products->links() }}
            </div>
        @endif
    </div>

    <!-- مودال إضافة / تعديل منتج -->
    @if ($showProductModal)
        <div class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4"
            x-data x-on:keydown.escape.window="$wire.closeProductModal()">
            <div
                class="bg-white rounded-t-3xl sm:rounded-3xl border border-slate-200 w-full max-w-lg lg:max-w-2xl shadow-2xl max-h-[92vh] flex flex-col overflow-hidden pb-[env(safe-area-inset-bottom)]">

                <!-- هيدر المودال بنفس ألوان المتجر -->
                <div
                    class="relative overflow-hidden bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white px-6 py-4 flex items-center justify-between">
                    <div
                        class="pointer-events-none absolute -top-10 -left-10 h-28 w-28 rounded-full bg-indigo-500/25 blur-2xl">
                    </div>
                    <div class="relative">
                        <h2 class="text-base sm:text-lg font-extrabold">
                            {{ $editingProductId ? 'تعديل منتج' : 'إضافة منتج جديد' }}
                        </h2>
                        <p class="text-[11px] text-slate-300 mt-0.5">
                            {{ $editingProductId ? 'عدّل بيانات المنتج ثم احفظ.' : 'املأ بيانات المنتج ليظهر في المتجر.' }}
                        </p>
                    </div>
                    <button type="button" wire:click="closeProductModal"
                        class="relative w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer transition">✕</button>
                </div>

                <form wire:submit="saveProduct" class="flex-1 overflow-y-auto">
                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-xs font-extrabold text-slate-700 mb-1.5">اسم المنتج</label>
                            <input type="text" wire:model="name" placeholder="مثال: مج حراري أسود"
                                class="{{ $inputClass }}">
                            @error('name')
                                <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-extrabold text-slate-700 mb-1.5">السعر (ج.م)</label>
                                <input type="number" step="0.01" wire:model="price" placeholder="150"
                                    class="{{ $inputClass }}">
                                @error('price')
                                    <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-extrabold text-slate-700 mb-1.5">الكمية
                                    المتاحة</label>
                                <input type="number" min="0" step="1" wire:model="stock_quantity" placeholder="10"
                                    class="{{ $inputClass }}">
                                @error('stock_quantity')
                                    <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <!-- التصنيف -->
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between">
                                <label for="modal-category-dropdown"
                                    class="block text-xs font-extrabold text-slate-700">التصنيف</label>
                                <button type="button" wire:click="toggleModalNewCategoryBox"
                                    class="text-xs font-extrabold text-indigo-600 hover:text-indigo-800 cursor-pointer">
                                    {{ $showModalNewCategoryBox ? '✕ اختيار من القائمة' : '+ تصنيف جديد' }}
                                </button>
                            </div>

                            <select id="modal-category-dropdown" wire:model.live="category_id"
                                @disabled($showModalNewCategoryBox)
                                class="{{ $inputClass }} font-semibold disabled:opacity-50 cursor-pointer">
                                <option value="">اختر تصنيفًا...</option>
                                @foreach ($this->categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('category_id')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror

                            @if ($showModalNewCategoryBox)
                                <div>
                                    <input type="text" wire:model="modalNewCategoryName"
                                        placeholder="اكتب اسم التصنيف الجديد للمنتج ده..."
                                        class="w-full rounded-xl border border-indigo-300 bg-indigo-50/40 focus:bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                                    @error('modalNewCategoryName')
                                        <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endif
                        </div>

                        <div>
                            <label class="block text-xs font-extrabold text-slate-700 mb-1.5">الوصف</label>
                            <textarea rows="3" wire:model="description"
                                placeholder="وصف مختصر يوضح خامة المنتج ومواصفاته..."
                                class="{{ $inputClass }}"></textarea>
                            @error('description')
                                <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- الصورة -->
                        <div>
                            <label class="block text-xs font-extrabold text-slate-700 mb-1.5">صورة المنتج
                                (اختياري)</label>
                            <div class="flex items-center gap-4 rounded-2xl border border-dashed border-slate-300 bg-slate-50/60 p-3.5">
                                <div
                                    class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-white border border-slate-200 flex items-center justify-center">
                                    @if ($photo)
                                        <img src="{{ $photo->temporaryUrl() }}" class="h-full w-full object-cover">
                                    @elseif ($existingImage && $resolveImage($existingImage))
                                        <img src="{{ $resolveImage($existingImage) }}"
                                            class="h-full w-full object-cover">
                                    @else
                                        <svg class="w-7 h-7 text-slate-300" fill="none" viewBox="0 0 24 24"
                                            stroke="currentColor" stroke-width="1.6">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91M3.75 21h16.5A1.5 1.5 0 0021.75 19.5V4.5A1.5 1.5 0 0020.25 3H3.75A1.5 1.5 0 002.25 4.5v15A1.5 1.5 0 003.75 21z" />
                                        </svg>
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0">
                                    <input type="file" wire:model="photo" accept="image/*"
                                        class="w-full text-xs text-slate-600 file:mr-0 file:ml-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 file:cursor-pointer">
                                    <p class="mt-1.5 text-[11px] text-slate-400">PNG أو JPG بحد أقصى 2 ميجابايت.</p>
                                    <div wire:loading wire:target="photo" class="text-[11px] font-bold text-indigo-600 mt-1">
                                        جاري رفع الصورة...</div>
                                </div>
                            </div>
                            @error('photo')
                                <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label
                                class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50/60 px-3.5 py-3 text-xs sm:text-sm font-bold text-slate-700 cursor-pointer hover:border-indigo-300 transition">
                                <input type="checkbox" wire:model="is_customizable"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span>قابل للتخصيص</span>
                            </label>

                            <label
                                class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50/60 px-3.5 py-3 text-xs sm:text-sm font-bold text-slate-700 cursor-pointer hover:border-indigo-300 transition">
                                <input type="checkbox" wire:model="is_active"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span>نشط في المتجر</span>
                            </label>
                        </div>
                    </div>

                    <div
                        class="sticky bottom-0 flex items-center justify-end gap-2.5 px-6 py-4 bg-white/95 backdrop-blur-md border-t border-slate-100">
                        <button type="button" wire:click="closeProductModal"
                            class="px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                            إلغاء
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="saveProduct,photo"
                            class="px-6 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-indigo-600 text-white hover:bg-indigo-700 active:scale-95 shadow-sm shadow-indigo-600/25 transition cursor-pointer disabled:opacity-60">
                            <span wire:loading.remove wire:target="saveProduct">حفظ المنتج</span>
                            <span wire:loading wire:target="saveProduct">جاري الحفظ...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>