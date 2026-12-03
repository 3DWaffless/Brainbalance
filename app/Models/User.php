<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'first_name',
        'last_name',
        'role',
        'grade_level',
        'section',
        'avatar',
        'avatar_url',
        'google_id',
    ];

    protected $with = [
        'credential',
        'progress',
    ];

    /*
    |--------------------------------------------------------------------------
    | Normalized 1-to-1 Relationships
    |--------------------------------------------------------------------------
    */

    public function credential(): HasOne
    {
        return $this->hasOne(UserCredential::class);
    }

    public function progress(): HasOne
    {
        return $this->hasOne(UserProgress::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Authenticatable Overrides (Delegates to user_credentials)
    |--------------------------------------------------------------------------
    */

    public function getAuthPassword(): ?string
    {
        return $this->credential?->password;
    }

    public function getRememberToken(): ?string
    {
        return $this->credential?->remember_token;
    }

    public function setRememberToken($value): void
    {
        if ($this->credential) {
            $this->credential->forceFill(['remember_token' => $value])->save();
        }
    }

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) ($this->credential?->email ?? '');
    }

    /*
    |--------------------------------------------------------------------------
    | Compatibility Accessors (Keeps existing Blade views working)
    |--------------------------------------------------------------------------
    */

    public function getNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getEmailAttribute(): ?string
    {
        return $this->credential?->email;
    }

    public function getTotalXpAttribute(): int
    {
        return (int) ($this->progress?->total_xp ?? 0);
    }

    public function getXpAttribute(): int
    {
        return $this->total_xp;
    }

    public function getLevelAttribute(): int
    {
        return (int) ($this->progress?->level ?? 1);
    }

    public function getSkillRatingAttribute(): float
    {
        return (float) ($this->progress?->skill_rating ?? 1000.00);
    }

    /*
    |--------------------------------------------------------------------------
    | Role Helpers & Domain Relationships
    |--------------------------------------------------------------------------
    */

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
            ->withPivot(['status', 'joined_at', 'validated_by', 'validated_at'])
            ->withTimestamps();
    }

    public function approvedClasses()
    {
        return $this->joinedClasses()->wherePivot('status', 'approved');
    }

    public function pendingClasses()
    {
        return $this->joinedClasses()->wherePivot('status', 'pending');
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

    /*
    |--------------------------------------------------------------------------
    | Gamification & XP Methods (Reads/Writes user_progress)
    |--------------------------------------------------------------------------
    */

    /**
     * Single source of truth for the user's cumulative XP.
     */
    public function getCurrentXpAttribute(): int
    {
        if ($this->progress) {
            return (int) $this->progress->total_xp;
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
     * Atomically add XP to the user_progress record and return the fresh XP payload.
     */
    public function addXp(int $earnedXp): array
    {
        $progress = $this->progress()->firstOrCreate(
            ['user_id' => $this->id],
            ['total_xp' => 0, 'level' => 1, 'skill_rating' => 1000.00]
        );

        if ($earnedXp > 0) {
            $progress->increment('total_xp', $earnedXp);
            $progress->refresh();

            $newLevel = (int) floor($progress->total_xp / 1000) + 1;
            if ((int) $progress->level !== $newLevel) {
                $progress->forceFill(['level' => $newLevel])->save();
            }

            $this->setRelation('progress', $progress->fresh());
        }

        return $this->xpPayload();
    }

    /**
     * Re-sync the user's stored XP and level in user_progress with the sum of all QuizAttempts.
     */
    public function syncXpFromAttempts(): array
    {
        $summed = (int) $this->quizAttempts()->sum('total_xp');
        $newLevel = (int) floor($summed / 1000) + 1;

        $progress = $this->progress()->updateOrCreate(
            ['user_id' => $this->id],
            [
                'total_xp' => $summed,
                'level'    => $newLevel,
            ]
        );

        $this->setRelation('progress', $progress->fresh());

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