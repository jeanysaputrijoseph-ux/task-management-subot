<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskStatus extends Model
{
    protected $fillable = ['slug', 'name', 'progress', 'color', 'is_default', 'sort_order'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignee::class, 'task_status_id');
    }
}
