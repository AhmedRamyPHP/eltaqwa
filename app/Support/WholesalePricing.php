<?php

namespace App\Support;

/**
 * حسبة خصومات الجملة.
 * الخصم بيتحدد حسب إجمالي عدد القطع في العرض كله (حتى لو من منتجات مختلفة)،
 * والشرائح بتتعدل من config/shop.php بدون ما تلمس الكود.
 */
class WholesalePricing
{
    /** @return array<int, array{min:int, percent:float}> الشرائح مرتبة من الأصغر للأكبر */
    public static function tiers(): array
    {
        $raw = (array) config('shop.wholesale.tiers', []);
        ksort($raw);

        $out = [];
        foreach ($raw as $min => $percent) {
            $out[] = ['min' => (int) $min, 'percent' => (float) $percent];
        }

        return $out;
    }

    public static function minimumQuantity(): int
    {
        return (int) config('shop.wholesale.min_quantity', 12);
    }

    public static function maximumQuantity(): int
    {
        return (int) config('shop.wholesale.max_quantity', 5000);
    }

    public static function percentFor(int $quantity): float
    {
        return self::tierFor($quantity)['percent'] ?? 0.0;
    }

    /** @return array{min:int, percent:float}|null */
    public static function tierFor(int $quantity): ?array
    {
        $current = null;
        foreach (self::tiers() as $tier) {
            if ($quantity >= $tier['min']) {
                $current = $tier;
            }
        }

        return $current;
    }

    /** @return array{min:int, percent:float}|null أول شريحة أعلى من الكمية الحالية */
    public static function nextTier(int $quantity): ?array
    {
        foreach (self::tiers() as $tier) {
            if ($tier['min'] > $quantity) {
                return $tier;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{price: float|int|string, quantity: int|string}>  $lines
     * @return array<string, mixed>
     */
    public static function quote(array $lines): array
    {
        $quantity = 0;
        $subtotal = 0.0;

        foreach ($lines as $line) {
            $q = max(0, (int) $line['quantity']);
            $quantity += $q;
            $subtotal += $q * (float) $line['price'];
        }

        $tier = self::tierFor($quantity);
        $percent = $tier['percent'] ?? 0.0;

        $outLines = [];
        $total = 0.0;
        foreach ($lines as $line) {
            $q = max(0, (int) $line['quantity']);
            $price = (float) $line['price'];
            $unit = round($price * (1 - $percent / 100), 2);
            $lineTotal = round($q * $price * (1 - $percent / 100), 2);
            $total += $lineTotal;
            $outLines[] = $line + [
                'unit' => $unit,
                'line_total' => $lineTotal,
                'line_before' => round($q * $price, 2),
            ];
        }

        $total = round($total, 2);
        $subtotal = round($subtotal, 2);

        // الشريحة الجاية: كام قطعة ناقصة، وهتفرق في السعر قد إيه
        $next = null;
        $upcoming = self::nextTier($quantity);
        if ($upcoming && $quantity > 0) {
            $need = $upcoming['min'] - $quantity;
            $avg = $subtotal / $quantity;
            $newTotal = round(($subtotal + $need * $avg) * (1 - $upcoming['percent'] / 100), 2);

            $next = [
                'min' => $upcoming['min'],
                'percent' => $upcoming['percent'],
                'need' => $need,
                'extra' => round($newTotal - $total, 2),            // سالب = هيدفع أقل رغم زيادة القطع
                'new_unit' => round($newTotal / ($quantity + $need), 2),
            ];
        }

        return [
            'lines' => $outLines,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'percent' => $percent,
            'discount' => round($subtotal - $total, 2),
            'total' => $total,
            'unit_avg' => $quantity > 0 ? round($total / $quantity, 2) : 0.0,
            'tier' => $tier,
            'next' => $next,
        ];
    }
}
