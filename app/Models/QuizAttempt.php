<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuizAttempt extends Model
{
    use HasFactory;

    protected $table = 'quiz_attempts';

    protected $fillable = [
        'student_id',
        'quiz_id',
        'class_id',
        'subject',
        'weakest_topic_id',
        'score',
        'total_questions',
        'time_taken_seconds',
        'current_streak',
        'max_streak',
        'total_xp',
    ];

    protected $casts = [
        'score'              => 'integer',
        'total_questions'    => 'integer',
        'time_taken_seconds' => 'integer',
        'current_streak'     => 'integer',
        'max_streak'         => 'integer',
        'total_xp'           => 'integer',
    ];

    protected static function booted(): void
    {
        // Always derive class_id and subject from the parent Quiz/Classroom, never session state
        static::creating(function (QuizAttempt $attempt) {
            if ($attempt->quiz_id) {
                $quiz = Quiz::with(['classroom', 'topic'])->find($attempt->quiz_id);
                if ($quiz) {
                    $attempt->class_id = $quiz->class_id ?? $attempt->class_id;
                    $attempt->subject = $quiz->classroom?->subject
                        ?? $quiz->subject
                        ?? $quiz->topic?->subject
                        ?? $attempt->subject;
                }
            }
        });
    }

    public function quiz()
    {
        return $this->belongsTo(Quiz::class, 'quiz_id');
    }

    public function classroom()
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function responses()
    {
        return $this->hasMany(QuestionResponse::class, 'quiz_attempt_id');
    }

    public function getAccuracyPercentageAttribute(): int
    {
        $total = max(1, (int) $this->total_questions);
        return (int) round(((int) $this->score / $total) * 100);
    }

    public function getFormattedDurationAttribute(): string
    {
        $seconds = max(0, (int) ($this->time_taken_seconds ?? 0));
        $mins = intdiv($seconds, 60);
        $secs = $seconds % 60;

        return $mins > 0 ? "{$mins}m {$secs}s" : "{$secs}s";
    }
}