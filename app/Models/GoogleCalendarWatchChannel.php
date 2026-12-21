<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleCalendarWatchChannel extends Model
{
    protected $fillable = [
        'calendar_connection_id',
        'channel_id',
        'channel_token_hash',
        'resource_id',
        'status',
        'last_message_number',
        'expires_at',
    ];

    protected $hidden = [
        'channel_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_message_number' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(CalendarConnection::class, 'calendar_connection_id');
    }
}
