<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\WholesaleRequest;
use App\Support\WholesalePricing;
use Illuminate\Database\Seeder;

/**
 * بيانات تجريبية لصفقات الجملة (علشان تشوف صفحتي الإدارة والمبيعات شغّالين).
 * تشغيل:  php artisan db:seed --class=DemoWholesaleSeeder
 * مسحها:  حذف الصفقات اللي موبايلها بيبدأ بـ 0100000 من جدول wholesale_requests
 */
class DemoWholesaleSeeder extends Seeder
{
    public function run(): void
    {
        $products = Product::where('is_active', true)->limit(6)->get();

        if ($products->isEmpty()) {
            $this->command?->warn('مفيش منتجات نشطة، ضيف منتجات الأول.');
            return;
        }

        $merchants = [
            ['محمد السيد', 'مكتبة النور', '01000000011', 'القاهرة'],
            ['أحمد علي', 'هدايا الأمل', '01000000012', 'الإسكندرية'],
            ['منى حسن', 'شركة الرواد', '01000000013', 'الجيزة'],
            ['خالد إبراهيم', 'محل الفرح', '01000000014', 'المنصورة'],
        ];

        // [تاجر, عدد الأيام من النهارده, حالة, كميات لكل منتج]
        $deals = [
            [0, 25, 'delivered', [20, 10]],
            [1, 18, 'delivered', [60, 30]],
            [0, 12, 'delivered', [15, 15, 10]],
            [2, 9, 'delivered', [120, 80]],
            [3, 6, 'delivered', [30]],
            [1, 4, 'shipped', [50, 20]],
            [2, 3, 'processing', [100]],
            [3, 2, 'agreed', [40, 40]],
            [0, 1, 'contacted', [25]],
            [1, 0, 'new', [12, 14]],
            [2, 14, 'lost', [18]],
            [3, 20, 'returned', [26]],
        ];

        foreach ($deals as [$m, $daysAgo, $status, $qtys]) {
            [$name, $business, $phone, $city] = $merchants[$m];

            $lines = [];
            foreach ($qtys as $i => $q) {
                $p = $products[$i % $products->count()];
                $lines[] = ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price, 'quantity' => $q];
            }

            $quote = WholesalePricing::quote($lines);
            $created = now()->subDays($daysAgo)->setTime(11, 0);

            $request = WholesaleRequest::create([
                'business_name' => $business,
                'customer_name' => $name,
                'phone' => $phone,
                'city' => $city,
                'needs_printing' => $m % 2 === 0,
                'items' => collect($quote['lines'])->map(fn ($l) => [
                    'product_id' => $l['id'], 'name' => $l['name'], 'quantity' => $l['quantity'],
                    'price' => $l['price'], 'unit' => $l['unit'], 'line_total' => $l['line_total'],
                ])->all(),
                'total_quantity' => $quote['quantity'],
                'subtotal' => $quote['subtotal'],
                'discount_percent' => $quote['percent'],
                'discount_amount' => $quote['discount'],
                'total' => $quote['total'],
                'final_total' => in_array($status, ['agreed', 'processing', 'shipped', 'delivered', 'returned', 'cancelled'], true) ? $quote['total'] : null,
                'status' => $status,
                'delivered_at' => $status === 'delivered' ? $created->copy()->addDays(3) : null,
            ]);

            $request->forceFill(['created_at' => $created, 'updated_at' => $created])->save();
            $request->statusHistories()->create(['from_status' => null, 'to_status' => 'new']);
        }

        $this->command?->info('تم إنشاء ' . count($deals) . ' صفقة جملة تجريبية.');
    }
}
