<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'email',
        'password',
        'role',
        'grade_level',
        'avatar_url',
        'total_xp',
        'xp',
        'level',
        'skill_rating',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'total_xp'          => 'integer',
            'xp'                => 'integer',
            'level'             => 'integer',
            'skill_rating'      => 'integer',
        ];
    }

    public function isStudent(): bool
    {
        return ($this->role ?? 'student') === 'student';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function ownedClasses()
    {
        return $this->hasMany(Classroom::class, 'teacher_id');
    }

    public function joinedClasses()
    {
        return $this->belongsToMany(Classroom::class, 'class_student', 'student_id', 'class_id')
            ->withTimestamps();
    }

    public function quizAttempts()
    {
        return $this->hasMany(QuizAttempt::class, 'student_id');
    }

    public function badges()
    {
        return $this->belongsToMany(Badge::class, 'student_badges', 'student_id', 'badge_id')
            ->withPivot(['id', 'quiz_id', 'class_id', 'earned_at', 'is_read'])
            ->withTimestamps();
    }

    public function studentBadges()
    {
        return $this->hasMany(StudentBadge::class, 'student_id')
            ->with(['badge', 'quiz'])
            ->latest('earned_at');
    }

    public function badgeNotifications()
    {
        return $this->hasMany(BadgeNotification::class, 'student_id');
    }

    /**
     * Single source of truth for the user's cumulative XP.
     */
    public function getCurrentXpAttribute(): int
    {
        if (array_key_exists('total_xp', $this->attributes) && $this->attributes['total_xp'] !== null) {
            return (int) $this->attributes['total_xp'];
        }

        if (array_key_exists('xp', $this->attributes) && $this->attributes['xp'] !== null) {
            return (int) $this->attributes['xp'];
        }

        return (int) $this->quizAttempts()->sum('total_xp');
    }

    /**
     * Current level (Level 1 starts at 0 XP; +1 level every 1,000 XP).
     */
    public function getCurrentLevelAttribute(): int
    {
        return (int) floor($this->current_xp / 1000) + 1;
    }

    /**
     * XP earned within the current level (0 - 999).
     */
    public function getLevelXpAttribute(): int
    {
        return $this->current_xp % 1000;
    }

    /**
     * Percentage fill (12 - 100) for the sidebar & dashboard XP progress bars.
     */
    public function getLevelProgressPercentAttribute(): int
    {
        return (int) min(100, max(12, round(($this->level_xp / 1000) * 100)));
    }

    /**
     * Atomically add XP to the user record and return the fresh XP payload.
     */
    public function addXp(int $earnedXp): array
    {
        $columns = Schema::getColumnListing($this->getTable());
        $hasTotalXp = in_array('total_xp', $columns, true);
        $hasXp = in_array('xp', $columns, true);
        $hasLevel = in_array('level', $columns, true);

        if ($earnedXp > 0) {
            if ($hasTotalXp) {
                $this->increment('total_xp', $earnedXp);
            } elseif ($hasXp) {
                $this->increment('xp', $earnedXp);
            }

            $this->refresh();

            $newTotal = $this->current_xp;
            $updates = [];

            if ($hasTotalXp && $hasXp && (int) $this->xp !== $newTotal) {
                $updates['xp'] = $newTotal;
            }
            if ($hasLevel) {
                $updates['level'] = (int) floor($newTotal / 1000) + 1;
            }

            if (!empty($updates)) {
                $this->forceFill($updates)->save();
                $this->refresh();
            }
        }

        return $this->xpPayload();
    }

    /**
     * Re-sync the user's stored XP and level columns with the sum of all QuizAttempts.
     */
    public function syncXpFromAttempts(): array
    {
        $summed = (int) $this->quizAttempts()->sum('total_xp');
        $columns = Schema::getColumnListing($this->getTable());
        $updates = [];

        if (in_array('total_xp', $columns, true)) {
            $updates['total_xp'] = $summed;
        }
        if (in_array('xp', $columns, true)) {
            $updates['xp'] = $summed;
        }
        if (in_array('level', $columns, true)) {
            $updates['level'] = (int) floor($summed / 1000) + 1;
        }

        if (!empty($updates)) {
            $this->forceFill($updates)->save();
            $this->refresh();
        }

        return $this->xpPayload();
    }

    /**
     * Standardized XP payload returned in JSON responses for live UI updates.
     */
    public function xpPayload(): array
    {
        return [
            'user_total_xp'          => $this->current_xp,
            'user_level'             => $this->current_level,
            'level_xp'               => $this->level_xp,
            'level_next_xp'          => 1000,
            'level_progress_percent' => $this->level_progress_percent,
        ];
    }
}