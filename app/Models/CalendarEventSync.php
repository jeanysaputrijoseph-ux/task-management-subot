<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarEventSync extends Model
{
    protected $fillable = [
        'calendar_event_id',
        'user_id',
        'google_event_id',
        'google_event_key',
        'etag',
        'local_hash',
        'generation',
        'sync_status',
        'google_updated_at',
        'last_synced_at',
        'last_sync_error',
    ];

    protected function casts(): array
    {
        return [
            'generation' => 'integer',
            'google_updated_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
