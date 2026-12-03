<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentSubmission extends Model
{
    protected $fillable = [
        'announcement_id',
        'student_id',
        'attempt_number',
        'answer_text',
        'file_path',
        'file_name',
        'file_extension',
        'file_size',
        'score',
        'teacher_feedback',
        'submitted_at',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'file_size'      => 'integer',
        'submitted_at'   => 'datetime',
        'score'          => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (AssignmentSubmission $submission) {
            if (!empty($submission->file_name) && empty($submission->file_extension)) {
                $submission->file_extension = strtolower(pathinfo($submission->file_name, PATHINFO_EXTENSION));
            }
        });
    }

    /**
     * Uppercase extension label for UI badges (e.g. "PDF", "DOCX", "PNG").
     */
    public function getExtensionLabelAttribute(): string
    {
        $ext = $this->file_extension ?: pathinfo((string) $this->file_name, PATHINFO_EXTENSION);
        return $ext !== '' ? strtoupper($ext) : 'TEXT';
    }

    public function assignment()
    {
        return $this->belongsTo(Announcement::class, 'announcement_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}