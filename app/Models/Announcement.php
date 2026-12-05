<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = [
        'class_id',
        'subject',
        'teacher_id',
        'type',
        'title',
        'content',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'attachments',
        'video_url',
        'quiz_id',
        'module_id',
        'due_at',
        'points',
        'max_attempts',
        'allowed_extensions',
        'module_section_id',
    ];

    protected $casts = [
        'attachments'  => 'array',
        'due_at'       => 'datetime',
        'points'       => 'integer',
        'max_attempts' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Announcement $announcement) {
            if (empty($announcement->module_section_id) && request()->filled('module_section_id')) {
                $sectionId = (int) request()->input('module_section_id');
                $belongsToClass = ModuleSection::where('id', $sectionId)
                    ->where('class_id', $announcement->class_id)
                    ->exists();

                if ($belongsToClass) {
                    $announcement->module_section_id = $sectionId;
                }
            }
        });

        static::saving(function (Announcement $announcement) {
            if ($announcement->class_id) {
                $classSubject = Classroom::where('id', $announcement->class_id)->value('subject');
                if ($classSubject) {
                    $announcement->subject = $classSubject;
                }
            }
        });
    }

    public function classroom()
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function quiz()
    {
        return $this->belongsTo(Quiz::class, 'quiz_id');
    }

    public function module()
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function moduleSection()
    {
        return $this->belongsTo(ModuleSection::class, 'module_section_id');
    }

    public function submissions()
    {
        return $this->hasMany(AssignmentSubmission::class, 'announcement_id');
    }

    /**
     * Returns all attached files as a normalized array, falling back to legacy single-file columns.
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
                $type = strtolower((string) ($item['type'] ?? pathinfo($name, PATHINFO_EXTENSION) ?: 'file'));

                return [
                    'path'      => (string) $item['path'],
                    'name'      => $name,
                    'type'      => $type,
                    'size'      => (int) ($item['size'] ?? 0),
                    'module_id' => isset($item['module_id']) ? (int) $item['module_id'] : null,
                ];
            }, $items)));
        }

        if (!empty($this->file_path)) {
            $name = (string) ($this->file_name ?? basename($this->file_path));
            $type = strtolower((string) ($this->file_type ?: pathinfo($name, PATHINFO_EXTENSION) ?: 'file'));

            return [[
                'path'      => (string) $this->file_path,
                'name'      => $name,
                'type'      => $type,
                'size'      => (int) ($this->file_size ?? 0),
                'module_id' => $this->module_id ? (int) $this->module_id : null,
            ]];
        }

        return [];
    }

    public function getAllowedExtensionsListAttribute(): array
    {
        if (empty($this->allowed_extensions)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($ext) => ltrim(strtolower(trim($ext)), '.'),
            explode(',', (string) $this->allowed_extensions)
        )));
    }

    public function attemptsUsedBy(int $studentId): int
    {
        return $this->submissions()
            ->where('student_id', $studentId)
            ->count();
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) ($this->file_size ?? 0);
        if ($bytes <= 0) {
            return '';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        return max(1, round($bytes / 1024)) . ' KB';
    }

    public function getEmbedVideoUrlAttribute(): ?string
    {
        $url = trim((string) $this->video_url);
        if ($url === '') {
            return null;
        }

        if (preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/', $url, $m)) {
            return 'https://www.youtube.com/embed/' . $m[1];
        }

        if (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $url, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1];
        }

        return null;
    }

    public function getDueStatusAttribute(): array
    {
        if (!$this->due_at) {
            return [
                'label' => 'No due date',
                'state' => 'none',
            ];
        }

        $now = Carbon::now();
        $due = $this->due_at;

        if ($due->isPast()) {
            $diff = $due->diffForHumans($now, ['parts' => 2, 'short' => false, 'syntax' => Carbon::DIFF_ABSOLUTE]);
            return [
                'label' => 'Overdue by ' . $diff,
                'state' => 'overdue',
            ];
        }

        $diff = $now->diffForHumans($due, ['parts' => 2, 'short' => false, 'syntax' => Carbon::DIFF_ABSOLUTE]);
        $hoursLeft = $now->diffInHours($due, false);

        return [
            'label' => 'Due in ' . $diff,
            'state' => $hoursLeft <= 24 ? 'urgent' : 'upcoming',
        ];
    }
}