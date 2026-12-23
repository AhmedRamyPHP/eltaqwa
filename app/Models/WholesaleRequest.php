<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WholesaleRequest extends Model
{
    protected $fillable = [
        'business_name', 'customer_name', 'phone', 'city', 'needs_printing', 'notes', 'admin_note', 'final_total', 'delivered_at',
        'items', 'total_quantity', 'subtotal', 'discount_percent', 'discount_amount', 'total', 'status',
    ];

    // ── مراحل صفقة الجملة ─────────────────────────────
    public const NEW = 'new';              // طلب عرض سعر وصل
    public const CONTACTED = 'contacted';  // اتكلمنا مع التاجر
    public const AGREED = 'agreed';        // اتفقنا على السعر
    public const PROCESSING = 'processing';// قيد التجهيز / الطباعة
    public const SHIPPED = 'shipped';      // اتشحن
    public const DELIVERED = 'delivered';  // اتسلّم واتدفع  ← الوحيدة اللي بتتحسب في مبيعات الجملة
    public const CANCELLED = 'cancelled';  // اتلغت بعد الاتفاق
    public const RETURNED = 'returned';    // رجعت
    public const LOST = 'lost';            // التاجر رفض العرض

    public const STATUSES = [
        self::NEW, self::CONTACTED, self::AGREED, self::PROCESSING,
        self::SHIPPED, self::DELIVERED, self::CANCELLED, self::RETURNED, self::LOST,
    ];

    /** مرحلة التفاوض: لسه مفيش اتفاق. */
    public const NEGOTIATING = [self::NEW, self::CONTACTED];

    /** اتفقنا وشغّالين: مبيعات "متوقعة" مش محققة. */
    public const CONFIRMED_OPEN = [self::AGREED, self::PROCESSING, self::SHIPPED];

    /** صفقات ضاعت. */
    public const LOST_STATUSES = [self::LOST, self::CANCELLED, self::RETURNED];

    /** المسار الطبيعي للصفقة (للشريط التقدمي). */
    public const PATH = [self::NEW, self::CONTACTED, self::AGREED, self::PROCESSING, self::SHIPPED, self::DELIVERED];

    public const TRANSITIONS = [
        self::NEW => [self::CONTACTED, self::AGREED, self::LOST],
        self::CONTACTED => [self::AGREED, self::LOST],
        self::AGREED => [self::PROCESSING, self::CANCELLED],
        self::PROCESSING => [self::SHIPPED, self::CANCELLED],
        self::SHIPPED => [self::DELIVERED, self::RETURNED],
        self::DELIVERED => [self::RETURNED],
        self::CANCELLED => [],
        self::RETURNED => [],
        self::LOST => [],
    ];

    public const META = [
        self::NEW => ['label' => 'جديد', 'badge' => 'bg-rose-50 text-rose-700', 'dot' => 'bg-rose-500', 'hex' => '#f43f5e'],
        self::CONTACTED => ['label' => 'تم التواصل', 'badge' => 'bg-sky-50 text-sky-700', 'dot' => 'bg-sky-500', 'hex' => '#0ea5e9'],
        self::AGREED => ['label' => 'تم الاتفاق', 'badge' => 'bg-violet-50 text-violet-700', 'dot' => 'bg-violet-500', 'hex' => '#8b5cf6'],
        self::PROCESSING => ['label' => 'قيد التجهيز', 'badge' => 'bg-amber-50 text-amber-700', 'dot' => 'bg-amber-500', 'hex' => '#f59e0b'],
        self::SHIPPED => ['label' => 'تم الشحن', 'badge' => 'bg-indigo-50 text-indigo-700', 'dot' => 'bg-indigo-500', 'hex' => '#6366f1'],
        self::DELIVERED => ['label' => 'تم التسليم', 'badge' => 'bg-emerald-50 text-emerald-700', 'dot' => 'bg-emerald-500', 'hex' => '#10b981'],
        self::CANCELLED => ['label' => 'ملغي', 'badge' => 'bg-slate-100 text-slate-600', 'dot' => 'bg-slate-400', 'hex' => '#94a3b8'],
        self::RETURNED => ['label' => 'مرتجع', 'badge' => 'bg-orange-50 text-orange-700', 'dot' => 'bg-orange-500', 'hex' => '#f97316'],
        self::LOST => ['label' => 'مرفوض', 'badge' => 'bg-slate-100 text-slate-500', 'dot' => 'bg-slate-300', 'hex' => '#cbd5e1'],
    ];

    public static function meta(?string $status): array
    {
        return self::META[$status] ?? ['label' => (string) $status, 'badge' => 'bg-slate-100 text-slate-700', 'dot' => 'bg-slate-400', 'hex' => '#94a3b8'];
    }

    public function nextStatuses(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    /** السعر المعتمد: السعر المتفق عليه لو اتحدد، وإلا التقديري. */
    public function amount(): float
    {
        return (float) ($this->final_total ?? $this->total);
    }

    /** السعر ما بيتعدلش بعد الشحن. */
    public function isPriceLocked(): bool
    {
        return in_array($this->status, [self::SHIPPED, self::DELIVERED, self::CANCELLED, self::RETURNED, self::LOST], true);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(WholesaleStatusHistory::class)->latest('id');
    }

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'needs_printing' => 'boolean',
            'subtotal' => 'float',
            'final_total' => 'float',
            'delivered_at' => 'datetime',
            'discount_percent' => 'float',
            'discount_amount' => 'float',
            'total' => 'float',
        ];
    }

    public function reference(): string
    {
        return 'W-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function whatsappMessage(): string
    {
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');

        $lines = collect($this->items)->map(
            fn ($i) => "• {$i['name']} × {$i['quantity']} = {$n($i['line_total'])} ج.م"
        )->implode("\n");

        $msg = "🏷️ طلب عرض سعر جملة {$this->reference()}\n\n";
        $msg .= "👤 الاسم: {$this->customer_name}\n";
        if (filled($this->business_name)) {
            $msg .= "🏢 النشاط: {$this->business_name}\n";
        }
        $msg .= "📞 الموبايل: {$this->phone}\n";
        if (filled($this->city)) {
            $msg .= "📍 المدينة: {$this->city}\n";
        }
        $msg .= "\n{$lines}\n\n";
        $msg .= "📦 إجمالي القطع: {$this->total_quantity}\n";
        $msg .= "💰 قبل الخصم: {$n($this->subtotal)} ج.م\n";
        if ($this->discount_percent > 0) {
            $msg .= "🎁 خصم {$n($this->discount_percent)}%: -{$n($this->discount_amount)} ج.م\n";
        }
        $msg .= "✅ الإجمالي التقديري: {$n($this->total)} ج.م\n";
        if ($this->needs_printing) {
            $msg .= "🖨️ محتاج طباعة (لوجو/اسم)\n";
        }
        if (filled($this->notes)) {
            $msg .= "\n📝 ملاحظات: {$this->notes}\n";
        }

        return $msg;
    }

    public function whatsappUrl(): string
    {
        $number = preg_replace('/\D+/', '', (string) config('shop.whatsapp_number'));

        return "https://wa.me/{$number}?text=" . rawurlencode($this->whatsappMessage());
    }
}
