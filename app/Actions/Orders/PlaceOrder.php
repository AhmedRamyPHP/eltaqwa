<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Models\Product;
use DomainException;
use Illuminate\Support\Facades\DB;

class PlaceOrder
{
    /**
     * بينشئ طلب لمنتج واحد، وبيخصم الكمية من المخزون في نفس الـ transaction.
     * السعر بيتاخد من قاعدة البيانات مش من المتصفح.
     *
     * @param  array{name: string, phone: string, address: string, notes?: ?string}  $customer
     *
     * @throws DomainException لو المنتج مش متاح أو الكمية أكبر من المخزون
     */
    public function handle(int $productId, int $quantity, array $customer, ?string $customization = null): Order
    {
        return DB::transaction(function () use ($productId, $quantity, $customer, $customization) {
            $product = Product::query()
                ->whereKey($productId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $product) {
                throw new DomainException('المنتج ده مش متاح دلوقتي.');
            }

            $stock = (int) $product->stock_quantity;

            if ($stock < 1) {
                throw new DomainException('للأسف المنتج ده نفذ.');
            }

            if ($quantity > $stock) {
                throw new DomainException("المتاح من المنتج ده {$stock} قطعة بس.");
            }

            $order = Order::create([
                'customer_name' => $customer['name'],
                'customer_phone' => $customer['phone'],
                'address' => $customer['address'],
                'notes' => $customer['notes'] ?? null,
                'status' => Order::PENDING,
                'total' => $product->price * $quantity,
            ]);

            $order->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'price' => $product->price,
                'customization' => filled($customization) ? $customization : null,
            ]);

            $order->statusHistories()->create([
                'from_status' => null,
                'to_status' => Order::PENDING,
                'note' => 'تم إنشاء الطلب من المتجر',
            ]);

            $product->decrement('stock_quantity', $quantity);

            return $order->load('items');
        });
    }

    /**
     * بيحوّل أي صيغة لرقم موبايل مصري مبدوء بـ 01 (بيدعم الأرقام العربي و +20).
     */
    public static function normalizePhone(string $raw): string
    {
        $raw = strtr($raw, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (str_starts_with($digits, '0020')) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '20') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        }

        return $digits;
    }

    public static function isValidPhone(string $normalized): bool
    {
        return (bool) preg_match('/^01[0125][0-9]{8}$/', $normalized);
    }
}
