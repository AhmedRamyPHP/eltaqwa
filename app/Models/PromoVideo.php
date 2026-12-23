<?php

namespace App\Models;

use App\Support\VideoLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PromoVideo extends Model
{
    protected $fillable = [
        'title', 'description', 'url', 'provider', 'badge', 'cta_label', 'cta_url',
        'thumbnail_url', 'ends_at', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'ends_at' => 'datetime',
        ];
    }

    /** الفيديوهات اللي تظهر للزوار: مفعّلة ومش منتهية، بالترتيب. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')
            ->orderByDesc('id');
    }

    public function isExpired(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    /** بيانات جاهزة للواجهة، أو null لو الرابط مبقاش صالح. */
    public function payload(): ?array
    {
        $link = VideoLink::parse($this->url);
        if (! $link) {
            return null;
        }

        $cta = (string) $this->cta_url;
        $safeCta = ($cta !== '' && (str_starts_with($cta, '/') && ! str_starts_with($cta, '//') || preg_match('#^https?://#i', $cta)))
            ? $cta
            : '/products';

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'badge' => $this->badge,
            'cta_label' => $this->cta_label ?: 'اطلب الآن',
            'cta_url' => $safeCta,
            'thumbnail' => $this->thumbnail_url ?: $link['thumbnail'],
            'provider' => $link['provider'],
            'label' => $link['label'],
            'embed' => $link['embed'],
            'embed_auto' => $link['embed_auto'],
            'is_file' => $link['is_file'],
            'original' => $this->url,
            'ends_at_ms' => $this->ends_at?->getTimestampMs(),
        ];
    }
}
