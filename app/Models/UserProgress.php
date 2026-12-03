<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProgress extends Model
{
    protected $fillable = ['user_id', 'total_xp', 'level', 'skill_rating'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}