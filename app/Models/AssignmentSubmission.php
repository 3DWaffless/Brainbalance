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
        'attachments',
        'score',
        'teacher_feedback',
        'submitted_at',
    ];

    protected $casts = [
        'attachments'    => 'array',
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
     * Returns all submitted files as a normalized array, falling back to legacy single-file columns.
     */
    public function getAllFilesAttribute(): array
    {
        $items = is_array($this->attachments) ? $this->attachments : [];

        if (!empty($items)) {
            return array_values(array_filter(array_map(function ($item) {
                if (!is_array($item) || empty($item['path'])) {
                    return null;
                }
                $name = (string) ($item['name'] ?? basename($item['path']));
                $ext = strtolower((string) ($item['type'] ?? pathinfo($name, PATHINFO_EXTENSION) ?: 'file'));

                return [
                    'path' => (string) $item['path'],
                    'name' => $name,
                    'type' => $ext,
                    'size' => (int) ($item['size'] ?? 0),
                ];
            }, $items)));
        }

        if (!empty($this->file_path)) {
            $name = (string) ($this->file_name ?? basename($this->file_path));
            $ext = strtolower((string) ($this->file_extension ?: pathinfo($name, PATHINFO_EXTENSION) ?: 'file'));

            return [[
                'path' => (string) $this->file_path,
                'name' => $name,
                'type' => $ext,
                'size' => (int) ($this->file_size ?? 0),
            ]];
        }

        return [];
    }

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