<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'whmcs_customer_id',
    'email',
    'token_hash',
    'expires_at',
    'sent_at',
    'otp_hash',
    'otp_expires_at',
    'otp_sent_at',
    'otp_attempts',
    'claimed_at',
])]
#[Hidden(['token_hash', 'otp_hash'])]
class WhmcsPortalInvitation extends Model
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'otp_expires_at' => 'immutable_datetime',
            'otp_sent_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
            'otp_attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
