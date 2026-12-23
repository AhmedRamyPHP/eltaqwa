<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'category_id',
        'name',
        'image',
        'slug',
        'description',
        'price',
        'stock_quantity',
        'is_customizable',
        'is_active',
    ];


    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
