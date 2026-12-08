<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalCalendarNote extends Model
{
    protected $fillable = [
        'user_id',
        'sale_id',
        'note_date',
        'title',
        'body',
        'priority',
        'is_completed',
    ];

    protected $casts = [
        'note_date' => 'date:Y-m-d',
        'is_completed' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
