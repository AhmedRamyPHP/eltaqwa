<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WholesaleStatusHistory extends Model
{
    protected $fillable = ['wholesale_request_id', 'from_status', 'to_status', 'user_id', 'note'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(WholesaleRequest::class, 'wholesale_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
