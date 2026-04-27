<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreatorTodo extends Model
{
    protected $fillable = [
        'creator_id', 'schedule_id', 'todo_date', 'title', 'description',
        'is_done', 'done_at',
    ];

    protected $casts = [
        'todo_date' => 'date',
        'is_done'   => 'boolean',
        'done_at'   => 'datetime',
    ];

    public function schedule()
    {
        return $this->belongsTo(ContentSchedule::class, 'schedule_id');
    }
}
