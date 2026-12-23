<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const CANCELLED = 'cancelled';
    public const RETURNED = 'returned';

    public const STATUSES = [
        self::PENDING, self::PROCESSING, self::SHIPPED,
        self::DELIVERED, self::CANCELLED, self::RETURNED,
    ];

    /** طلبات لسه في الطريق: مبيعات "متوقعة" مش محققة. */
    public const OPEN_STATUSES = [self::PENDING, self::PROCESSING, self::SHIPPED];

    /** طلبات ضاعت: ملغي أو مرتجع. */
    public const LOST_STATUSES = [self::CANCELLED, self::RETURNED];

    /** الإيراد بيتحسب من الطلبات المسلّمة بس (الدفع عند الاستلام). */
    public const REVENUE_STATUS = self::DELIVERED;

    /** الانتقالات المسموحة بين الحالات. */
    public const TRANSITIONS = [
        self::PENDING => [self::PROCESSING, self::CANCELLED],
        self::PROCESSING => [self::SHIPPED, self::CANCELLED],
        self::SHIPPED => [self::DELIVERED, self::RETURNED],
        self::DELIVERED => [self::RETURNED],
        self::CANCELLED => [],
        self::RETURNED => [],
    ];

    /** label + كلاس الشارة + لون النقطة + لون hex (للرسوم). */
    public const META = [
        self::PENDING => ['label' => 'جديد', 'badge' => 'bg-amber-50 text-amber-700', 'dot' => 'bg-amber-500', 'hex' => '#f59e0b'],
        self::PROCESSING => ['label' => 'مؤكد / قيد التنفيذ', 'badge' => 'bg-sky-50 text-sky-700', 'dot' => 'bg-sky-500', 'hex' => '#0ea5e9'],
        self::SHIPPED => ['label' => 'تم الشحن', 'badge' => 'bg-indigo-50 text-indigo-700', 'dot' => 'bg-indigo-500', 'hex' => '#6366f1'],
        self::DELIVERED => ['label' => 'تم التسليم', 'badge' => 'bg-emerald-50 text-emerald-700', 'dot' => 'bg-emerald-500', 'hex' => '#10b981'],
        self::CANCELLED => ['label' => 'ملغي', 'badge' => 'bg-rose-50 text-rose-700', 'dot' => 'bg-rose-500', 'hex' => '#f43f5e'],
        self::RETURNED => ['label' => 'مرتجع / فشل التسليم', 'badge' => 'bg-orange-50 text-orange-700', 'dot' => 'bg-orange-500', 'hex' => '#f97316'],
    ];

    protected $fillable = [
        'customer_name', 'customer_phone', 'address', 'status', 'total', 'notes', 'delivered_at',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'delivered_at' => 'datetime',
    ];

    public static function meta(?string $status): array
    {
        return self::META[$status] ?? ['label' => (string) $status, 'badge' => 'bg-slate-100 text-slate-700', 'dot' => 'bg-slate-400', 'hex' => '#94a3b8'];
    }

    public function nextStatuses(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('id');
    }
}
