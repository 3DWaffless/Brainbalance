<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Classroom extends Model
{
    use HasFactory;

    protected $table = 'classes';

    protected $fillable = [
        'teacher_id',
        'name',
        'description',
        'subject',
        'section',
        'schedule_days',
        'start_time',
        'end_time',
        'class_code',
        'code',
        'qr_token',
    ];

    protected function casts(): array
    {
        return [
            'schedule_days' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Classroom $classroom) {
            if (empty($classroom->code)) {
                $classroom->code = 'BB-' . strtoupper(Str::random(4));
            }
            if (empty($classroom->qr_token)) {
                $classroom->qr_token = Str::random(24);
            }
        });
    }

    /**
     * URL encoded into the class Join QR Code.
     */
    public function getJoinUrlAttribute(): string
    {
        $token = $this->qr_token ?: $this->code;
        return url("/classes/join/{$token}");
    }

    /**
     * Human-readable schedule summary (e.g. "Mon, Wed, Fri • 08:00 AM - 09:00 AM").
     */
    public function getFormattedScheduleAttribute(): string
    {
        $days = is_array($this->schedule_days) ? implode(', ', $this->schedule_days) : '';
        $time = '';

        if ($this->start_time && $this->end_time) {
            $start = date('g:i A', strtotime($this->start_time));
            $end = date('g:i A', strtotime($this->end_time));
            $time = "{$start} - {$end}";
        }

        return trim(implode(' • ', array_filter([$days, $time]))) ?: 'No schedule set';
    }

    /**
     * Validate whether a student belongs to this class's assigned section.
     */
    public function matchesStudentSection(User $student): bool
    {
        if (empty($this->section)) {
            return true;
        }

        return mb_strtolower(trim((string) $student->section)) === mb_strtolower(trim((string) $this->section));
    }

    public function announcements()
    {
        return $this->hasMany(Announcement::class, 'class_id')->latest();
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function students()
    {
        return $this->belongsToMany(User::class, 'class_student', 'class_id', 'student_id')
            ->withPivot(['status', 'joined_at', 'validated_by', 'validated_at'])
            ->withTimestamps();
    }

    public function approvedStudents()
    {
        return $this->students()->wherePivot('status', 'approved');
    }

    public function pendingStudents()
    {
        return $this->students()->wherePivot('status', 'pending');
    }

    public function quizzes()
    {
        return $this->hasMany(Quiz::class, 'class_id');
    }

    public function modules()
    {
        return $this->hasMany(Module::class, 'class_id');
    }
}