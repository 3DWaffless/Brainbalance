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

            // Teacher filters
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
            'class_id'   => 'required|integer|exists:classes,id',
            'title'      => 'required|string|max:255',
            'content'    => 'nullable|string|max:5000',
            'points'     => 'required|integer|min:5|max:5000',
            'due_at'     => 'nullable|date',
            'attachment' => 'nullable|file|max:51200',
        ]);

        $classroom = Classroom::where('id', $validated['class_id'])
            ->when(!$user->isAdmin(), fn ($q) => $q->where('teacher_id', $user->id))
            ->firstOrFail();

        $filePath = null;
        $fileName = null;
        $fileType = null;
        $fileSize = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $filePath = $file->store('class_announcements', $this->activeDisk());
            $fileName = $file->getClientOriginalName();
            $fileType = $file->getClientMimeType();
            $fileSize = $file->getSize();
        }

        $announcement = Announcement::create([
            'class_id'   => $classroom->id,
            'teacher_id' => $user->id,
            'type'       => 'assignment',
            'title'      => trim($validated['title']),
            'content'    => trim((string) ($validated['content'] ?? '')),
            'points'     => (int) $validated['points'],
            'due_at'     => $validated['due_at'] ?? null,
            'file_path'  => $filePath,
            'file_name'  => $fileName,
            'file_type'  => $fileType,
            'file_size'  => $fileSize,
        ]);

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

        $request->validate([
            'answer_text' => 'nullable|string|max:5000',
            'file'        => 'nullable|file|max:51200',
        ]);

        if (empty(trim((string) $request->answer_text)) && !$request->hasFile('file')) {
            return back()->with('error', 'Please type your answer or attach a file before turning in.');
        }

        $existing = AssignmentSubmission::where('announcement_id', $announcement->id)
            ->where('student_id', $user->id)
            ->first();

        if ($existing && $existing->score !== null) {
            return back()->with('error', 'This assignment has already been graded by your teacher.');
        }

        $filePath = $existing?->file_path;
        $fileName = $existing?->file_name;

        if ($request->hasFile('file')) {
            $oldDisk = $this->resolveDiskForPath($filePath);
            if ($oldDisk) {
                Storage::disk($oldDisk)->delete($filePath);
            }
            $file = $request->file('file');
            $filePath = $file->store('assignment_submissions', $this->activeDisk());
            $fileName = $file->getClientOriginalName();
        }
        $maxAttempts = (int) ($announcement->max_attempts ?? 3);
        if ($maxAttempts < 1) {
            $maxAttempts = 1;
        }

        $previousAttempts = AssignmentSubmission::where('announcement_id', $announcement->id)
            ->where('student_id', Auth::id())
            ->count();

        if ($previousAttempts >= $maxAttempts) {
            return back()->with('error', "You have reached the maximum allowed attempts ({$maxAttempts}) for this assignment.");
        }

        $nextAttemptNumber = $previousAttempts + 1;


        AssignmentSubmission::create([


            'announcement_id' => $announcement->id,


            'student_id'      => Auth::id(),


            'attempt_number'  => $nextAttemptNumber,
                'answer_text'  => trim((string) $request->answer_text),
                'file_path'    => $filePath,
                'file_name'    => $fileName,
                'submitted_at' => now(),
            ]
        );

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
            $previousXp = (int) ($submission->score ?? 0);
            $newXp = (int) $validated['score'];
            $xpDelta = $newXp - $previousXp;

            $submission->update([
                'score'            => $newXp,
                'teacher_feedback' => filled($validated['teacher_feedback'] ?? null)
                    ? trim((string) $validated['teacher_feedback'])
                    : null,
            ]);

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

    public function downloadSubmission(AssignmentSubmission $submission)
    {
        $user = Auth::user();
        $assignment = $submission->assignment;
        abort_unless($assignment && $submission->file_path, 404);

        $canAccess = $user->isAdmin()
            || ($user->isStudent() && $submission->student_id === $user->id)
            || ($user->isTeacher() && $user->ownedClasses->contains($assignment->class_id));

        abort_unless($canAccess, 403);

        $disk = $this->resolveDiskForPath($submission->file_path);
        abort_unless($disk, 404);

        return Storage::disk($disk)->download($submission->file_path, $submission->file_name ?? 'submission');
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
                $subsByStudent = $assignment->submissions->keyBy('student_id');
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
                    $sub = $subsByStudent->get($sid);

                    if ($sub) {
                        $submittedCount++;
                        $studentStats[$sid]['submitted']++;

                        if ($sub->score !== null) {
                            $xp = (int) $sub->score;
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

        // Student metrics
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
                if ($sub->score !== null) {
                    $maxXp = max(1, (int) ($assignment->points ?? 100));
                    $xp = (int) $sub->score;
                    $earnedXp += $xp;
                    $possibleXp += $maxXp;

                    $gradedItems->push([
                        'assignment' => $assignment,
                        'submission' => $sub,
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