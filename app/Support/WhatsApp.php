<?php

namespace App\Support;

use App\Models\Order;

class WhatsApp
{
    /** رقم الأدمن بالصيغة الدولية (أرقام بس) أو null لو مش متظبط. */
    public static function number(): ?string
    {
        $number = preg_replace('/\D+/', '', (string) config('shop.whatsapp_number'));

        return $number !== '' ? $number : null;
    }

    /** لينك واتساب برسالة جاهزة بتفاصيل الطلب، أو null لو الرقم مش متظبط. */
    public static function orderUrl(Order $order): ?string
    {
        $number = self::number();

        if (! $number) {
            return null;
        }

        return "https://wa.me/{$number}?text=" . rawurlencode(self::orderMessage($order));
    }

    public static function orderMessage(Order $order): string
    {
        $order->loadMissing('items');

        $lines = [
            '🛍️ *طلب جديد #' . $order->id . '* — ' . config('shop.name'),
            '',
        ];

        foreach ($order->items as $item) {
            $lines[] = '📦 *المنتج:* ' . $item->product_name;
            $lines[] = '🔢 *الكمية:* ' . $item->quantity;
            $lines[] = '💰 *سعر القطعة:* ' . number_format($item->price) . ' ج.م';

            if (filled($item->customization)) {
                $lines[] = '✏️ *التخصيص:* ' . $item->customization;
            }
        }

        $lines[] = '';
        $lines[] = '💵 *الإجمالي:* ' . number_format($order->total) . ' ج.م';
        $lines[] = '';
        $lines[] = '👤 *الاسم:* ' . $order->customer_name;
        $lines[] = '📞 *الموبايل:* ' . $order->customer_phone;
        $lines[] = '📍 *العنوان:* ' . $order->address;

        if (filled($order->notes)) {
            $lines[] = '📝 *ملاحظات:* ' . $order->notes;
        }

        return implode("\n", $lines);
    }
}
