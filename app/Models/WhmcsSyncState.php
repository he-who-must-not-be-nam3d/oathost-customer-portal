<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'whmcs_customer_id',
    'resource',
    'status',
    'attempted_at',
    'succeeded_at',
    'consecutive_failures',
    'last_error',
])]
class WhmcsSyncState extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'whmcs_customer_id' => 'integer',
            'consecutive_failures' => 'integer',
            'attempted_at' => 'immutable_datetime',
            'succeeded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
