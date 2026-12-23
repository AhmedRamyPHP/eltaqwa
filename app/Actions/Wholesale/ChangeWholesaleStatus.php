<?php

namespace App\Actions\Wholesale;

use App\Models\WholesaleRequest;
use DomainException;
use Illuminate\Support\Facades\DB;

class ChangeWholesaleStatus
{
    /**
     * بيغيّر مرحلة صفقة الجملة ويسجّل التغيير.
     * الجملة بتتصنع حسب الطلب، فمفيش خصم ولا إرجاع للمخزون هنا.
     *
     * @throws DomainException لو الانتقال غير مسموح
     */
    public function handle(WholesaleRequest $request, string $to, ?int $userId = null, ?string $note = null): WholesaleRequest
    {
        return DB::transaction(function () use ($request, $to, $userId, $note) {
            $request = WholesaleRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $from = $request->status;

            if (! in_array($to, WholesaleRequest::TRANSITIONS[$from] ?? [], true)) {
                throw new DomainException(
                    'مينفعش تنقل الصفقة من «' . WholesaleRequest::meta($from)['label'] . '» إلى «' . WholesaleRequest::meta($to)['label'] . '».'
                );
            }

            // أول ما الاتفاق يحصل نثبّت السعر المتفق عليه (التقديري كبداية)
            if ($to === WholesaleRequest::AGREED && $request->final_total === null) {
                $request->final_total = $request->total;
            }

            if ($to === WholesaleRequest::DELIVERED) {
                $request->delivered_at = now();
            }

            $request->status = $to;
            $request->save();

            $request->statusHistories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'user_id' => $userId,
                'note' => filled($note) ? $note : null,
            ]);

            return $request;
        });
    }
}
