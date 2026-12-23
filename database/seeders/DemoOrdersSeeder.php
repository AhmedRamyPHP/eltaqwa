<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Seeder;

// بيانات تجريبية بس عشان تشوف الداشبورد شغالة. شغّله: php artisan db:seed --class=DemoOrdersSeeder
class DemoOrdersSeeder extends Seeder
{
    public function run(): void
    {
        $products = Product::where('is_active', true)->get();
        if ($products->isEmpty()) {
            $this->command?->warn('أضف منتجات الأول.');
            return;
        }

        $names = ['أحمد', 'محمد', 'سارة', 'منى', 'يوسف', 'نور', 'كريم', 'هدى'];
        $statuses = ['pending', 'processing', 'shipped', 'delivered', 'delivered', 'delivered', 'delivered', 'cancelled', 'returned'];

        for ($i = 0; $i < 70; $i++) {
            $date = now()->subDays(random_int(0, 89))->setTime(random_int(9, 22), random_int(0, 59));

            $status = $statuses[array_rand($statuses)];

            $order = Order::create([
                'customer_name' => $names[array_rand($names)],
                'customer_phone' => '010' . random_int(10000000, 99999999),
                'address' => 'القاهرة',
                'status' => $status,
                'total' => 0,
                'delivered_at' => $status === 'delivered' ? $date->copy()->addDays(random_int(1, 4))->min(now()) : null,
                'created_at' => $date,
                'updated_at' => $date,
            ]);

            $order->statusHistories()->create([
                'from_status' => null,
                'to_status' => 'pending',
                'note' => 'بيانات تجريبية',
                'created_at' => $date,
                'updated_at' => $date,
            ]);

            $total = 0;
            foreach ($products->random(min(random_int(1, 3), $products->count())) as $product) {
                $qty = random_int(1, 4);
                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $qty,
                    'price' => $product->price,
                    'created_at' => $date,
                    'updated_at' => $date,
                ]);
                $total += $qty * $product->price;
            }

            $order->update(['total' => $total]);
        }
    }
}