<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Models\Product;
use DomainException;
use Illuminate\Support\Facades\DB;

class ChangeOrderStatus
{
    /**
     * بيغيّر حالة الطلب، وبيسجّل التغيير في السجل، وبيرجّع المخزون عند الإلغاء أو المرتجع.
     *
     * @throws DomainException لو الانتقال غير مسموح
     */
    public function handle(Order $order, string $to, ?int $userId = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $to, $userId, $note) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $order->status;

            if (! in_array($to, Order::TRANSITIONS[$from] ?? [], true)) {
                throw new DomainException(
                    'مينفعش تغيّر الطلب من «' . Order::meta($from)['label'] . '» إلى «' . Order::meta($to)['label'] . '».'
                );
            }

            if (in_array($to, Order::LOST_STATUSES, true)) {
                $this->restoreStock($order, $to);
            }

            $order->status = $to;

            if ($to === Order::DELIVERED) {
                $order->delivered_at = now();
            }

            $order->save();

            $order->statusHistories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'user_id' => $userId,
                'note' => filled($note) ? $note : null,
            ]);

            return $order;
        });
    }

    /**
     * الإلغاء: بيرجّع كل الكميات للمخزون.
     * المرتجع: بيرجّع بس المنتجات الجاهزة. المنتجات المطبوعة بتخصيص ما بترجعش للمخزون لأنها مش قابلة لإعادة البيع.
     */
    protected function restoreStock(Order $order, string $to): void
    {
        $order->load('items');

        foreach ($order->items as $item) {
            if (! $item->product_id) {
                continue;
            }

            $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();

            if (! $product) {
                continue;
            }

            if ($to === Order::RETURNED && ($product->is_customizable || filled($item->customization))) {
                continue;
            }

            $product->increment('stock_quantity', $item->quantity);
        }
    }
}
