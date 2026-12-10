<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class AssignmentController extends Controller
{
    protected function activeDisk(): string
    {
        return config('filesystems.default') === 'supabase' ? 'supabase' : 'public';
    }

    protected function resolveDiskForPath(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $primary = $this->activeDisk();

        try {
            if (Storage::disk($primary)->fileExists($path)) {
                return $primary;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning(
                "Storage check failed on [{$primary}] for [{$path}]: " . ($e->getPrevious()?->getMessage() ?? $e->getMessage())
            );
        }

        if ($primary !== 'public') {
            try {
                if (Storage::disk('public')->fileExists($path)) {
                    return 'public';
                }
            } catch (\Throwable $e) {
                // Ignore local fallback check errors
            }
        }

        return null;
    }

    protected function collectUploadedFiles(Request $request, array $keys = ['files', 'file', 'attachments', 'attachment']): array
    {
        $uploaded = [];

        foreach ($keys as $key) {
            if ($request->hasFile($key)) {
                $val = $request->file($key);
                if (is_array($val)) {
                    foreach ($val as $item) {
                        if ($item && $item->isValid()) {
                            $uploaded[] = $item;
                        }
                    }
                } elseif ($val && $val->isValid()) {
                    $uploaded[] = $val;
                }
            }
        }

        return $uploaded;
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        if (!Schema::hasColumn('announcements', 'type')) {
            return view('assignments.index', [
                'assignments'     => collect(),
                'classes'         => collect(),
                'selectedClassId' => null,
                'filter'          => 'todo',
                'counts'          => ['todo' => 0, 'overdue' => 0, 'completed' => 0, 'needs_grading' => 0, 'all' => 0],
            ]);
        }

        $classes = collect();
        $selectedClassId = $request->filled('class_id') ? (int) $request->query('class_id') : null;

        if ($user->isStudent()) {
            $classIds = $user->joinedClasses()->pluck('classes.id');
        } elseif ($user->isTeacher()) {
            $classes = $user->ownedClasses()->withCount('students')->orderBy('name')->get();
            $classIds = $classes->pluck('id');
            if ($selectedClassId && $classIds->contains($selectedClassId)) {
                $classIds = collect([$selectedClassId]);
            } else {
                $selectedClassId = null;
            }
        } else {
            $classes = Classroom::withCount('students')->orderBy('name')->get();
            $classIds = $classes->pluck('id');
        }

        $allAssignments = Announcement::with([
                'classroom.students',
                'teacher',
                'submissions' => function ($q) use ($user) {
                    if ($user->isStudent()) {
                        $q->where('student_id', $user->id);
                    } else {
                        $q->with('student');
                    }
                },
            ])
            ->whereIn('class_id', $classIds)
            ->where('type', 'assignment')
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_at', 'asc')
            ->orderByDesc('created_at')
            ->get();

        $counts = [
            'all'           => $allAssignments->count(),
            'completed'     => 0,
            'overdue'       => 0,
            'todo'          => 0,
            'needs_grading' => 0,
        ];

        if ($user->isStudent()) {
            foreach ($allAssignments as $item) {
                $isDone = $item->submissions->isNotEmpty();
                $isPast = $item->due_at && $item->due_at->isPast();

                if ($isDone) {
                    $counts['completed']++;
                } elseif ($isPast) {
                    $counts['overdue']++;
                } else {
                    $counts['todo']++;
                }
            }
        } else {
            foreach ($allAssignments as $item) {
                $ungraded = $item->submissions->whereNull('score')->count();
                if ($ungraded > 0) {
                    $counts['needs_grading']++;
                }
            }
            $counts['todo'] = $allAssignments->count();
        }

        $filter = $request->query('filter', $user->isStudent() ? 'todo' : 'all');

        $assignments = $allAssignments->filter(function ($item) use ($user, $filter) {
            if ($filter === 'all') {
                return true;
            }

            if ($user->isStudent()) {
                $isDone = $item->submissions->isNotEmpty();
                $isPast = $item->due_at && $item->due_at->isPast();

                return match ($filter) {
                    'completed' => $isDone,
                    'overdue'   => !$isDone && $isPast,
                    default     => !$isDone && !$isPast,
                };
            }

            $ungraded = $item->submissions->whereNull('score')->count();
            return match ($filter) {
                'needs_grading' => $ungraded > 0,
                'completed'     => $item->submissions->isNotEmpty() && $ungraded === 0,
                default         => true,
            };
        })->values();

        return view('assignments.index', compact(
            'assignments',
            'classes',
            'selectedClassId',
            'filter',
            'counts'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->isTeacher() || $user->isAdmin(), 403);

        $validated = $request->validate([
            'class_id'      => 'required|integer|exists:classes,id',
            'title'         => 'required|string|max:255',
            'content'       => 'nullable|string|max:5000',
            'points'        => 'required|integer|min:5|max:5000',
            'max_attempts'  => 'nullable|integer|min:1|max:20',
            'due_at'        => 'nullable|date',
            'attachment'    => 'nullable|file|max:51200',
            'attachments'   => 'nullable|array|max:20',
            'attachments.*' => 'file|max:51200',
            'files'         => 'nullable|array|max:20',
            'files.*'       => 'file|max:51200',
        ]);

        $classroom = Classroom::where('id', $validated['class_id'])
            ->when(!$user->isAdmin(), fn ($q) => $q->where('teacher_id', $user->id))
            ->firstOrFail();

        $uploadedFiles = $this->collectUploadedFiles($request);
        $storedAttachments = [];
        $disk = $this->activeDisk();

        foreach ($uploadedFiles as $file) {
            $path = $file->store('class_announcements', $disk);
            if ($path) {
                $storedAttachments[] = [
                    'path' => $path,
                    'name' => $file->getClientOriginalName(),
                    'type' => strtolower($file->getClientOriginalExtension() ?: 'file'),
                    'size' => (int) $file->getSize(),
                ];
            }
        }

        $first = $storedAttachments[0] ?? null;

        $createData = [
            'class_id'   => $classroom->id,
            'teacher_id' => $user->id,
            'type'       => 'assignment',
            'title'      => trim($validated['title']),
            'content'    => trim((string) ($validated['content'] ?? '')),
            'points'     => (int) $validated['points'],
            'due_at'     => $validated['due_at'] ?? null,
            'file_path'  => $first['path'] ?? null,
            'file_name'  => $first['name'] ?? null,
            'file_type'  => $first['type'] ?? null,
            'file_size'  => $first['size'] ?? null,
        ];

        if (Schema::hasColumn('announcements', 'max_attempts')) {
            $createData['max_attempts'] = max(1, (int) ($validated['max_attempts'] ?? 3));
        }

        if (!empty($storedAttachments) && Schema::hasColumn('announcements', 'attachments')) {
            $createData['attachments'] = $storedAttachments;
        }

        $announcement = Announcement::create($createData);

        return redirect()
            ->route('assignments.show', $announcement->id)
            ->with('success', "Assignment posted! Students can earn up to {$announcement->points} XP.");
    }

    public function show(Announcement $announcement)
    {
        $user = Auth::user();
        abort_unless($announcement->type === 'assignment', 404);
        abort_unless(
            $user->isAdmin() || ($user->isTeacher() && $user->ownedClasses->contains($announcement->class_id)),
            403
        );

        $announcement->load([
            'classroom.students',
            'submissions' => fn ($q) => $q->with('student')->orderByDesc('submitted_at'),
        ]);

        $enrolledStudents = $announcement->classroom?->students ?? collect();
        $submittedIds = $announcement->submissions->pluck('student_id')->map(fn ($id) => (int) $id)->all();

        $missingStudents = $enrolledStudents
            ->filter(fn ($student) => !in_array((int) $student->id, $submittedIds, true))
            ->values();

        return view('assignments.show', compact(
            'announcement',
            'enrolledStudents',
            'missingStudents'
        ));
    }

    public function submit(Request $request, Announcement $announcement)
    {
        $user = Auth::user();
        abort_unless($user->isStudent(), 403);
        abort_unless($announcement->type === 'assignment', 404);
        abort_unless($user->joinedClasses->contains($announcement->class_id), 403);

        // Strict deadline enforcement: block uploads once due_at has passed
        if ($announcement->due_at && $announcement->due_at->isPast()) {
            return back()->with(
                'error',
                '🔒 Submission closed. The deadline (' . $announcement->due_at->format('M d, Y g:i A') . ') has already passed.'
            );
        }

        $request->validate([
            'answer_text' => 'nullable|string|max:5000',
            'file'        => 'nullable|file|max:51200',
            'files'       => 'nullable|array|max:20',
            'files.*'     => 'file|max:51200',
        ]);

        $uploadedFiles = $this->collectUploadedFiles($request, ['files', 'file']);

        if (empty(trim((string) $request->answer_text)) && empty($uploadedFiles)) {
            return back()->with('error', 'Please type your answer or attach at least one file before turning in.');
        }

        $alreadyGraded = AssignmentSubmission::where('announcement_id', $announcement->id)
            ->where('student_id', $user->id)
            ->whereNotNull('score')
            ->exists();

        if ($alreadyGraded) {
            return back()->with('error', 'This assignment has already been graded by your teacher.');
        }

        $maxAttempts = max(1, (int) ($announcement->max_attempts ?? 3));

        $previousAttempts = AssignmentSubmission::where('announcement_id', $announcement->id)
            ->where('student_id', $user->id)
            ->count();

        if ($previousAttempts >= $maxAttempts) {
            return back()->with('error', "You have reached the maximum allowed attempts ({$maxAttempts}) for this assignment.");
        }

        $storedAttachments = [];
        $disk = $this->activeDisk();

        foreach ($uploadedFiles as $file) {
            $storedPath = $file->store('assignment_submissions', $disk);
            if ($storedPath) {
                $storedAttachments[] = [
                    'path' => $storedPath,
                    'name' => $file->getClientOriginalName(),
                    'type' => strtolower($file->getClientOriginalExtension() ?: 'file'),
                    'size' => (int) $file->getSize(),
                ];
            }
        }

        $first = $storedAttachments[0] ?? null;
        $nextAttemptNumber = $previousAttempts + 1;

        $submissionData = [
            'announcement_id' => $announcement->id,
            'student_id'      => $user->id,
            'attempt_number'  => $nextAttemptNumber,
            'answer_text'     => trim((string) $request->answer_text),
            'file_path'       => $first['path'] ?? null,
            'file_name'       => $first['name'] ?? null,
            'file_size'       => $first['size'] ?? null,
            'submitted_at'    => now(),
        ];

        if (!empty($storedAttachments) && Schema::hasColumn('assignment_submissions', 'attachments')) {
            $submissionData['attachments'] = $storedAttachments;
        }

        AssignmentSubmission::create($submissionData);

        return back()->with('success', '🎉 Assignment turned in! Great job!');
    }

    public function grade(Request $request, AssignmentSubmission $submission)
    {
        $user = Auth::user();
        $assignment = $submission->assignment;
        abort_unless(
            $assignment && ($user->isAdmin() || ($user->isTeacher() && $user->ownedClasses->contains($assignment->class_id))),
            403
        );

        $maxPoints = $assignment->points ?? 100;
        $validated = $request->validate([
            'score'            => "required|integer|min:0|max:{$maxPoints}",
            'teacher_feedback' => 'nullable|string|max:2000',
        ], [
            'score.max' => "Awarded XP cannot exceed this assignment's maximum of {$maxPoints} XP.",
        ]);

        DB::transaction(function () use ($submission, $validated) {
            $studentSubmissions = AssignmentSubmission::where('announcement_id', $submission->announcement_id)
                ->where('student_id', $submission->student_id)
                ->lockForUpdate()
                ->get();

            // Award XP per student per assignment (prevents duplicate XP across multiple attempt rows)
            $previousAwardedXp = (int) ($studentSubmissions->whereNotNull('score')->max('score') ?? 0);
            $newXp = (int) $validated['score'];
            $xpDelta = $newXp - $previousAwardedXp;

            $submission->update([
                'score'            => $newXp,
                'teacher_feedback' => filled($validated['teacher_feedback'] ?? null)
                    ? trim((string) $validated['teacher_feedback'])
                    : null,
            ]);

            // Keep any previously graded attempt row for this student aligned with the latest official grade
            foreach ($studentSubmissions as $otherSub) {
                if ((int) $otherSub->id !== (int) $submission->id && $otherSub->score !== null) {
                    $otherSub->update(['score' => $newXp]);
                }
            }

            $student = $submission->student;
            if ($student && $xpDelta !== 0) {
                $progress = $student->progress()->firstOrCreate(
                    ['user_id' => $student->id],
                    ['total_xp' => 0, 'level' => 1, 'skill_rating' => 1000.00]
                );
                $updatedTotalXp = max(0, (int) $progress->total_xp + $xpDelta);
                $progress->total_xp = $updatedTotalXp;
                $progress->level = max(1, (int) floor($updatedTotalXp / 1000) + 1);
                $progress->save();
                $student->setRelation('progress', $progress);
            }
        });

        $studentName = $submission->student?->full_name ?? $submission->student?->name ?? 'Student';

        return back()->with('success', "⭐ Graded {$studentName} ({$validated['score']} / {$maxPoints} XP)!");
    }

    protected function authorizeAndResolveSubmissionFile(Request $request, AssignmentSubmission $submission, $file = null): array
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $assignment = $submission->assignment
            ?? Announcement::find($submission->announcement_id ?? $submission->assignment_id);
        abort_unless($assignment, 404);

        $classroom = $assignment->classroom
            ?? Classroom::find($assignment->class_id ?? $assignment->classroom_id);

        $isStudentOwner = (int) $submission->student_id === (int) $user->id;
        $isClassTeacher = $classroom && (int) $classroom->teacher_id === (int) $user->id;
        $ownsClass      = $user->isTeacher() && $user->ownedClasses->pluck('id')->map(fn ($id) => (int) $id)->contains((int) $assignment->class_id);

        $canAccess = $user->isAdmin() || $isStudentOwner || $isClassTeacher || $ownsClass;
        abort_unless($canAccess, 403, 'You do not have permission to view this submission.');

        $files = $submission->all_files;
        $rawIndex = $file !== null ? $file : $request->query('file', $request->query('index', 0));
        $index = max(0, (int) $rawIndex);
        $target = $files[$index] ?? $files[0] ?? null;

        abort_unless($target && !empty($target['path']), 404, 'Submission file record not found.');

        $disk = $this->resolveDiskForPath($target['path']);
        abort_unless($disk, 404, 'Submission file not found on storage disk.');

        return [$disk, $target];
    }

    protected function detectMimeType(string $disk, string $path, string $filename): string
    {
        $ext = strtolower((string) pathinfo($filename ?: $path, PATHINFO_EXTENSION));

        return match ($ext) {
            'pdf'         => 'application/pdf',
            'txt', 'log'  => 'text/plain; charset=UTF-8',
            'md'          => 'text/markdown; charset=UTF-8',
            'csv'         => 'text/csv; charset=UTF-8',
            'json'        => 'application/json',
            'html', 'htm' => 'text/html; charset=UTF-8',
            'xml'         => 'application/xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            'bmp'         => 'image/bmp',
            'svg'         => 'image/svg+xml',
            'mp4'         => 'video/mp4',
            'webm'        => 'video/webm',
            'mov'         => 'video/quicktime',
            'mp3'         => 'audio/mpeg',
            'wav'         => 'audio/wav',
            'm4a'         => 'audio/mp4',
            'ogg'         => 'audio/ogg',
            'aac'         => 'audio/aac',
            'flac'        => 'audio/flac',
            default       => Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream',
        };
    }

    public function viewSubmission(Request $request, AssignmentSubmission $submission, $file = null)
    {
        [$disk, $target] = $this->authorizeAndResolveSubmissionFile($request, $submission, $file);

        $downloadName = $target['name'] ?? basename($target['path']);
        $mimeType = $this->detectMimeType($disk, $target['path'], $downloadName);

        $stream = Storage::disk($disk)->readStream($target['path']);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'inline; filename="' . addslashes($downloadName) . '"',
            'X-Frame-Options'     => 'SAMEORIGIN',
            'Cache-Control'       => 'private, max-age=300',
        ]);
    }

    public function downloadSubmission(Request $request, AssignmentSubmission $submission, $file = null)
    {
        [$disk, $target] = $this->authorizeAndResolveSubmissionFile($request, $submission, $file);

        return Storage::disk($disk)->download($target['path'], $target['name'] ?? 'submission');
    }

    /**
     * Reusable Assignment XP & Completion summary for the Performance tab.
     */
    public static function buildPerformanceMetrics($user, ?int $classId = null): array
    {
        if (!Schema::hasColumn('announcements', 'type') || !Schema::hasTable('assignment_submissions')) {
            return [
                'total_assignments' => 0,
                'completion_rate'   => 0,
                'average_score'     => 0,
                'total_xp'          => 0,
                'student_rows'      => collect(),
                'graded_items'      => collect(),
            ];
        }

        if ($user->isTeacher() || $user->isAdmin()) {
            $classIds = $user->isAdmin()
                ? Classroom::pluck('id')
                : $user->ownedClasses()->pluck('id');

            if ($classId) {
                $classIds = $classIds->filter(fn ($id) => (int) $id === $classId);
            }

            $assignments = Announcement::with(['classroom.students', 'submissions'])
                ->whereIn('class_id', $classIds)
                ->where('type', 'assignment')
                ->get();

            $expectedCount = 0;
            $submittedCount = 0;
            $earnedXpTotal = 0;
            $possibleXpTotal = 0;
            $studentStats = [];

            foreach ($assignments as $assignment) {
                $students = $assignment->classroom?->students ?? collect();
                $subsByStudent = $assignment->submissions->groupBy('student_id');
                $maxXp = (int) ($assignment->points ?? 100);

                foreach ($students as $student) {
                    $expectedCount++;
                    $sid = $student->id;

                    if (!isset($studentStats[$sid])) {
                        $studentStats[$sid] = [
                            'student'     => $student,
                            'assigned'    => 0,
                            'submitted'   => 0,
                            'earned_xp'   => 0,
                            'possible_xp' => 0,
                        ];
                    }

                    $studentStats[$sid]['assigned']++;
                    $studentSubs = $subsByStudent->get($sid, collect());

                    if ($studentSubs->isNotEmpty()) {
                        $submittedCount++;
                        $studentStats[$sid]['submitted']++;

                        $gradedSub = $studentSubs->first(fn ($s) => $s->score !== null);
                        if ($gradedSub) {
                            $xp = (int) $gradedSub->score;
                            $earnedXpTotal += $xp;
                            $possibleXpTotal += $maxXp;

                            $studentStats[$sid]['earned_xp'] += $xp;
                            $studentStats[$sid]['possible_xp'] += $maxXp;
                        }
                    }
                }
            }

            $studentRows = collect($studentStats)->map(function ($row) {
                $row['completion_rate'] = $row['assigned'] > 0
                    ? round(($row['submitted'] / $row['assigned']) * 100, 1)
                    : 0;
                $row['average_score'] = $row['possible_xp'] > 0
                    ? round(($row['earned_xp'] / $row['possible_xp']) * 100, 1)
                    : null;
                return $row;
            })->sortByDesc('earned_xp')->values();

            return [
                'total_assignments' => $assignments->count(),
                'completion_rate'   => $expectedCount > 0 ? round(($submittedCount / $expectedCount) * 100, 1) : 0,
                'average_score'     => $possibleXpTotal > 0 ? round(($earnedXpTotal / $possibleXpTotal) * 100, 1) : 0,
                'total_xp'          => $earnedXpTotal,
                'student_rows'      => $studentRows,
                'graded_items'      => collect(),
            ];
        }

        $classIds = $user->joinedClasses()->pluck('classes.id');
        if ($classId) {
            $classIds = $classIds->filter(fn ($id) => (int) $id === $classId);
        }

        $assignments = Announcement::with([
                'classroom',
                'submissions' => fn ($q) => $q->where('student_id', $user->id),
            ])
            ->whereIn('class_id', $classIds)
            ->where('type', 'assignment')
            ->orderByDesc('due_at')
            ->get();

        $submittedCount = 0;
        $earnedXp = 0;
        $possibleXp = 0;
        $gradedItems = collect();

        foreach ($assignments as $assignment) {
            $sub = $assignment->submissions->first();
            if ($sub) {
                $submittedCount++;
                $gradedSub = $assignment->submissions->first(fn ($s) => $s->score !== null);
                if ($gradedSub) {
                    $maxXp = max(1, (int) ($assignment->points ?? 100));
                    $xp = (int) $gradedSub->score;
                    $earnedXp += $xp;
                    $possibleXp += $maxXp;

                    $gradedItems->push([
                        'assignment' => $assignment,
                        'submission' => $gradedSub,
                        'earned_xp'  => $xp,
                        'max_xp'     => $maxXp,
                        'percentage' => round(($xp / $maxXp) * 100, 1),
                    ]);
                }
            }
        }

        return [
            'total_assignments' => $assignments->count(),
            'submitted_count'   => $submittedCount,
            'completion_rate'   => $assignments->count() > 0 ? round(($submittedCount / $assignments->count()) * 100, 1) : 0,
            'average_score'     => $possibleXp > 0 ? round(($earnedXp / $possibleXp) * 100, 1) : 0,
            'total_xp'          => $earnedXp,
            'student_rows'      => collect(),
            'graded_items'      => $gradedItems,
        ];
    }
}