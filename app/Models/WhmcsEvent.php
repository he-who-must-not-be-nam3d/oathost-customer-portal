<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'event_id',
    'event',
    'client_id',
    'resource_type',
    'resource_id',
    'event_ref',
    'occurred_at',
    'status',
    'attempts',
    'queued_at',
    'processed_at',
    'last_error',
])]
class WhmcsEvent extends Model
{
    protected $primaryKey = 'event_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'attempts' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'queued_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
