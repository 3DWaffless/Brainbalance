<?php
// FILE: app/Http/Controllers/StudentLogController.php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\StudentActivityLog;
use App\Models\User;
use App\Services\GroqService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

class StudentLogController extends Controller
{
    protected GroqService $groqService;

    public function __construct(GroqService $groqService)
    {
        $this->groqService = $groqService;
    }

    protected function authorizeTeacher(): void
    {
        $user = auth()->user();

        if (!$user || !in_array($user->role, ['teacher', 'admin'], true)) {
            abort(403, 'Only teachers can access student activity logs.');
        }
    }

    protected function getTeacherScope(): array
    {
        $user = auth()->user();

        if (!Schema::hasTable('classes')) {
            return [collect(), [], collect(), []];
        }

        $classQuery = Classroom::orderBy('name');
        if ($user->role !== 'admin') {
            $classQuery->where('teacher_id', $user->id);
        }

        $classrooms    = $classQuery->get();
        $ownedClassIds = $classrooms->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (empty($ownedClassIds) || !Schema::hasTable('class_student')) {
            return [$classrooms, $ownedClassIds, collect(), []];
        }

        $studentFk = Schema::hasColumn('class_student', 'user_id') ? 'user_id' : 'student_id';
        $classFk   = Schema::hasColumn('class_student', 'class_id') ? 'class_id' : 'classroom_id';

        $enrolledStudentIds = DB::table('class_student')
            ->whereIn($classFk, $ownedClassIds)
            ->pluck($studentFk)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $students = empty($enrolledStudentIds)
            ? collect()
            : User::where('role', 'student')
                ->whereIn('id', $enrolledStudentIds)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get();

        return [$classrooms, $ownedClassIds, $students, $enrolledStudentIds];
    }

    public function index(Request $request)
    {
        $this->authorizeTeacher();

        [$classrooms, $ownedClassIds, $students] = $this->getTeacherScope();
        $allLogs = $this->buildUnifiedStudentLogs($classrooms, $ownedClassIds, $students, $request);

        $perPage = 20;
        $page    = max(1, (int) $request->input('page', 1));
        $items   = $allLogs->forPage($page, $perPage)->values();

        $logs = new LengthAwarePaginator(
            $items,
            $allLogs->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $stats = [
            'total_students'    => $students->count(),
            'active_today'      => $allLogs->filter(fn ($row) => $row['timestamp'] && $row['timestamp']->isToday())->pluck('student_id')->unique()->count(),
            'total_quizzes'     => $allLogs->where('category', 'quiz')->where('action', 'Completed Quiz')->count(),
            'total_assignments' => $allLogs->where('category', 'assignment')->count(),
            'total_files'       => $allLogs->where('category', 'file')->count(),
            'total_logs'        => $allLogs->count(),
        ];

        return view('teacher.student-logs', compact('logs', 'students', 'classrooms', 'stats'));
    }

    public function diagnose(Request $request)
    {
        $this->authorizeTeacher();

        $request->validate([
            'attempt_id'   => 'nullable|integer',
            'student_id'   => 'nullable|integer',
            'classroom_id' => 'nullable|integer',
            'scope'        => 'nullable|string|in:attempt,student,class',
        ]);

        $scopeMode = $request->input('scope');
        if (!$scopeMode) {
            if ($request->filled('attempt_id')) {
                $scopeMode = 'attempt';
            } elseif ($request->filled('student_id')) {
                $scopeMode = 'student';
            } else {
                $scopeMode = 'class';
            }
        }

        if ($scopeMode === 'attempt' && !$request->filled('attempt_id')) {
            return response()->json([
                'success' => false,
                'error'   => 'Missing quiz attempt ID for diagnosis.',
            ], 422);
        }

        if ($scopeMode === 'student' && !$request->filled('student_id')) {
            return response()->json([
                'success' => false,
                'error'   => 'Please select a student first.',
            ], 422);
        }

        [$classrooms, $ownedClassIds, $students] = $this->getTeacherScope();

        if (empty($ownedClassIds) || !Schema::hasTable('quiz_attempts') || !Schema::hasTable('quizzes')) {
            return response()->json([
                'success' => false,
                'error'   => 'No classroom quiz records are available for diagnosis.',
            ], 422);
        }

        $targetClassIds = $ownedClassIds;
        $scopeParts = [];

        if ($request->filled('classroom_id')) {
            $requestedClassId = (int) $request->input('classroom_id');
            if (!in_array($requestedClassId, $ownedClassIds, true)) {
                return response()->json(['success' => false, 'error' => 'Unauthorized classroom filter.'], 403);
            }
            $targetClassIds = [$requestedClassId];
            $cls = $classrooms->firstWhere('id', $requestedClassId);
            if ($cls) {
                $scopeParts[] = $cls->name;
            }
        } elseif ($scopeMode === 'class') {
            $scopeParts[] = 'All My Classrooms';
        }

        $attemptUserCol = Schema::hasColumn('quiz_attempts', 'user_id') ? 'user_id' : 'student_id';

        $attemptQuery = QuizAttempt::with(['quiz', 'student', 'responses.question'])
            ->whereHas('quiz', fn ($q) => $q->whereIn('class_id', $targetClassIds));

        $targetStudent = null;
        $isWholeClass = ($scopeMode === 'class');

        if ($scopeMode === 'attempt') {
            $attemptQuery->where('id', (int) $request->input('attempt_id'));
        } elseif ($scopeMode === 'student') {
            $studentId = (int) $request->input('student_id');
            $targetStudent = $students->firstWhere('id', $studentId);
            if (!$targetStudent) {
                return response()->json([
                    'success' => false,
                    'error'   => 'That student is not enrolled in your classrooms.',
                ], 403);
            }
            $attemptQuery->where($attemptUserCol, $studentId)->latest()->limit(15);
        } else {
            $enrolledIds = $students->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (empty($enrolledIds)) {
                return response()->json([
                    'success'     => true,
                    'student'     => 'Whole Class',
                    'scope'       => implode(' • ', $scopeParts),
                    'wrong_count' => 0,
                    'analysis'    => 'No enrolled students or quiz attempts were found in the selected class scope.',
                ]);
            }
            $attemptQuery->whereIn($attemptUserCol, $enrolledIds)->latest()->limit(40);
        }

        $attempts = $attemptQuery->get();

        if ($attempts->isEmpty()) {
            $subjectLabel = $isWholeClass
                ? 'Whole Class'
                : ($targetStudent ? $this->displayName($targetStudent) : 'This student');

            return response()->json([
                'success'     => true,
                'student'     => $subjectLabel,
                'scope'       => !empty($scopeParts) ? implode(' • ', $scopeParts) : 'Quiz Attempts',
                'wrong_count' => 0,
                'analysis'    => "{$subjectLabel} has no completed quiz attempts in the selected scope yet.",
            ]);
        }

        if (!$isWholeClass && !$targetStudent) {
            $firstAttempt = $attempts->first();
            $targetStudent = $firstAttempt->student ?? $students->firstWhere('id', (int) $firstAttempt->{$attemptUserCol});
        }

        $studentMap = $students->keyBy('id');
        $badgeTitle = $isWholeClass
            ? 'Whole Class'
            : ($targetStudent ? $this->displayName($targetStudent) : 'Student');

        if ($scopeMode === 'attempt' && $attempts->first()->quiz) {
            $quizTitle   = $attempts->first()->quiz->title;
            $quizSubject = $attempts->first()->quiz->subject;
            $scopeParts[] = $quizSubject ? "{$quizTitle} ({$quizSubject})" : $quizTitle;
        } else {
            $scopeParts[] = $attempts->count() . ' quiz ' . ($attempts->count() === 1 ? 'attempt' : 'attempts');
        }

        $wrongQuestions = [];
        $totalResponsesChecked = 0;

        foreach ($attempts as $attempt) {
            $quizTitle = $attempt->quiz->title ?? 'Quiz';
            $subject   = $attempt->quiz->subject ?? 'General';
            $respStudent = $attempt->student ?? $studentMap->get((int) $attempt->{$attemptUserCol});
            $respStudentName = $respStudent ? $this->displayName($respStudent) : 'Student';

            foreach ($attempt->responses as $resp) {
                $totalResponsesChecked++;
                if ($resp->is_correct || !$resp->question) {
                    continue;
                }

                $question     = $resp->question;
                $studentGiven = $this->formatStudentSubmittedAnswer($question, $resp);
                $expectedAns  = $this->formatExpectedAnswer($question);

                $entry = [
                    'quiz'           => $quizTitle,
                    'subject'        => $subject,
                    'question'       => $question->prompt_text,
                    'question_type'  => $question->resolved_type,
                    'difficulty'     => $question->difficulty_level ?? 'easy',
                    'student_answer' => $studentGiven,
                    'correct_answer' => $expectedAns,
                ];

                if ($isWholeClass) {
                    $entry = ['student_name' => $respStudentName] + $entry;
                }

                $wrongQuestions[] = $entry;
            }
        }

        if ($totalResponsesChecked === 0) {
            return response()->json([
                'success'     => true,
                'student'     => $badgeTitle,
                'scope'       => implode(' • ', $scopeParts),
                'wrong_count' => 0,
                'analysis'    => "Per-question answer details were not recorded for the selected quiz attempt(s), so a question-level diagnosis cannot be generated.",
            ]);
        }

        $maxItems = $isWholeClass ? 35 : 25;
        $wrongQuestions = array_slice($wrongQuestions, 0, $maxItems);
        $scopeLabel = implode(' • ', $scopeParts);

        try {
            $analysis = $this->groqService->analyzeStudentStruggles(
                $wrongQuestions,
                $isWholeClass ? null : $badgeTitle,
                $scopeLabel,
                $isWholeClass
            );

            return response()->json([
                'success'     => true,
                'student'     => $badgeTitle,
                'scope'       => $scopeLabel,
                'wrong_count' => count($wrongQuestions),
                'analysis'    => $analysis,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 422);
        }
    }

    protected function formatStudentSubmittedAnswer(Question $question, $resp): string
    {
        $options = $question->resolved_options;

        if ($resp->selected_index !== null && $resp->selected_index !== '' && isset($options[(int) $resp->selected_index])) {
            return (string) $options[(int) $resp->selected_index];
        }

        if ($resp->typed_answer !== null && trim((string) $resp->typed_answer) !== '') {
            $decoded = json_decode((string) $resp->typed_answer, true);
            if (is_array($decoded)) {
                return implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), $decoded));
            }
            return trim((string) $resp->typed_answer);
        }

        return 'No answer / timed out';
    }

    protected function formatExpectedAnswer(Question $question): string
    {
        $resolved = $question->resolved_correct_answers;
        if (!empty($resolved)) {
            $parts = [];
            foreach ($resolved as $item) {
                if (is_array($item) && isset($item['left'], $item['right'])) {
                    $parts[] = "{$item['left']} -> {$item['right']}";
                } elseif (is_scalar($item)) {
                    $parts[] = (string) $item;
                }
            }
            if (!empty($parts)) {
                return implode(', ', $parts);
            }
        }

        $raw = (string) ($question->correct_answer ?? '');
        return $raw !== '' ? $raw : 'See rubric';
    }

    public function export(Request $request)
    {
        $this->authorizeTeacher();

        [$classrooms, $ownedClassIds, $students] = $this->getTeacherScope();
        $allLogs = $this->buildUnifiedStudentLogs($classrooms, $ownedClassIds, $students, $request);

        $filename = 'brainbalance_class_student_logs_' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($allLogs) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Timestamp', 'Classroom', 'Student Name', 'Student Email', 'Category', 'Action', 'Description', 'Details']);

            foreach ($allLogs as $log) {
                fputcsv($handle, [
                    $log['timestamp'] ? $log['timestamp']->format('Y-m-d H:i:s') : '',
                    $log['classroom_name'] ?? '',
                    $log['student_name'],
                    $log['student_email'],
                    strtoupper($log['category']),
                    $log['action'],
                    $log['description'],
                    $log['detail_badge'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    protected function buildUnifiedStudentLogs(Collection $classrooms, array $ownedClassIds, Collection $students, Request $request): Collection
    {
        if (empty($ownedClassIds) || $students->isEmpty() || !Schema::hasTable('class_student')) {
            return collect();
        }

        $classMap       = $classrooms->keyBy('id');
        $targetClassIds = $ownedClassIds;

        if ($request->filled('classroom_id')) {
            $requestedClassId = (int) $request->input('classroom_id');
            $targetClassIds   = in_array($requestedClassId, $ownedClassIds, true) ? [$requestedClassId] : [];
        }

        if (empty($targetClassIds)) {
            return collect();
        }

        $studentFk = Schema::hasColumn('class_student', 'user_id') ? 'user_id' : 'student_id';
        $classFk   = Schema::hasColumn('class_student', 'class_id') ? 'class_id' : 'classroom_id';

        $enrollments = DB::table('class_student')
            ->whereIn($classFk, $targetClassIds)
            ->get([$studentFk, $classFk]);

        $enrolledClassIdsByStudent = [];
        foreach ($enrollments as $row) {
            $sid = (int) $row->{$studentFk};
            $cid = (int) $row->{$classFk};
            $enrolledClassIdsByStudent[$sid][] = $cid;
        }

        $filteredStudents = $students->filter(fn ($s) => isset($enrolledClassIdsByStudent[(int) $s->id]));
        $studentMap       = $filteredStudents->keyBy('id');
        $studentIds       = $filteredStudents->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (empty($studentIds)) {
            return collect();
        }

        $entries              = collect();
        $loggedSubmissionKeys = [];

        if (Schema::hasTable('student_activity_logs')) {
            $hasClassCol = Schema::hasColumn('student_activity_logs', 'class_id');

            $logQuery = StudentActivityLog::whereIn('user_id', $studentIds)
                ->whereIn('category', ['file', 'assignment', 'quiz'])
                ->latest()
                ->limit(600);

            if ($hasClassCol) {
                $logQuery->whereIn('class_id', $targetClassIds);
            }

            foreach ($logQuery->get() as $log) {
                $sid     = (int) $log->user_id;
                $student = $studentMap->get($sid);
                if (!$student) {
                    continue;
                }

                $meta    = is_array($log->metadata) ? $log->metadata : [];
                $classId = (int) ($log->class_id ?? ($meta['class_id'] ?? 0));

                if (!$classId || !in_array($classId, $targetClassIds, true)) {
                    continue;
                }
                if (!in_array($classId, $enrolledClassIdsByStudent[$sid] ?? [], true)) {
                    continue;
                }

                if ($log->category === 'assignment' && !empty($meta['announcement_id'])) {
                    $loggedSubmissionKeys[$sid . '_' . (int) $meta['announcement_id']] = true;
                }

                $classroom = $classMap->get($classId);

                $entries->push([
                    'id'             => 'log_' . $log->id,
                    'attempt_id'     => null,
                    'student_id'     => $student->id,
                    'student_name'   => $this->displayName($student),
                    'student_email'  => $student->email,
                    'avatar'         => $student->avatar_url ?? $student->avatar ?? null,
                    'classroom_id'   => $classId,
                    'classroom_name' => $classroom?->name ?? ($meta['class_name'] ?? 'Classroom'),
                    'category'       => strtolower($log->category),
                    'action'         => $log->action,
                    'description'    => $log->description,
                    'detail_badge'   => $meta['file_name'] ?? ($classroom?->name ?? null),
                    'review_url'     => null,
                    'timestamp'      => $log->created_at ? Carbon::parse($log->created_at) : null,
                ]);
            }
        }

        if (Schema::hasTable('quiz_attempts') && Schema::hasTable('quizzes') && class_exists(QuizAttempt::class)) {
            $attemptUserCol = Schema::hasColumn('quiz_attempts', 'user_id') ? 'user_id' : 'student_id';

            $attempts = QuizAttempt::with('quiz')
                ->whereIn($attemptUserCol, $studentIds)
                ->whereHas('quiz', function ($q) use ($targetClassIds) {
                    $q->whereIn('class_id', $targetClassIds);
                })
                ->latest()
                ->limit(500)
                ->get();

            foreach ($attempts as $attempt) {
                $sid     = (int) $attempt->{$attemptUserCol};
                $student = $studentMap->get($sid);
                $quiz    = $attempt->quiz;
                $classId = (int) ($quiz?->class_id ?? 0);

                if (!$student || !$quiz || !in_array($classId, $targetClassIds, true)) {
                    continue;
                }
                if (!in_array($classId, $enrolledClassIdsByStudent[$sid] ?? [], true)) {
                    continue;
                }

                $classroom = $classMap->get($classId);
                $className = $classroom?->name ?? 'Classroom';
                $score     = $attempt->score ?? 0;
                $total     = $attempt->total_questions ?? $attempt->max_score ?? null;
                $scoreText = $total ? "{$score}/{$total}" : "{$score} pts";
                $xpEarned  = $attempt->total_xp ?? $attempt->xp_earned ?? null;

                $entries->push([
                    'id'             => 'attempt_' . $attempt->id,
                    'attempt_id'     => $attempt->id,
                    'student_id'     => $student->id,
                    'student_name'   => $this->displayName($student),
                    'student_email'  => $student->email,
                    'avatar'         => $student->avatar_url ?? $student->avatar ?? null,
                    'classroom_id'   => $classId,
                    'classroom_name' => $className,
                    'category'       => 'quiz',
                    'action'         => 'Completed Quiz',
                    'description'    => "Completed \"{$quiz->title}\" in {$className} with a score of {$scoreText}",
                    'detail_badge'   => $xpEarned ? "+{$xpEarned} XP • {$scoreText}" : $scoreText,
                    'review_url'     => Route::has('quiz.review') ? route('quiz.review', $attempt->id) : null,
                    'timestamp'      => $attempt->completed_at
                        ? Carbon::parse($attempt->completed_at)
                        : ($attempt->created_at ? Carbon::parse($attempt->created_at) : null),
                ]);
            }
        }

        if (Schema::hasTable('assignment_submissions') && Schema::hasTable('announcements')) {
            $subStudentCol = Schema::hasColumn('assignment_submissions', 'student_id') ? 'student_id' : 'user_id';

            $submissions = DB::table('assignment_submissions')
                ->join('announcements', 'assignment_submissions.announcement_id', '=', 'announcements.id')
                ->whereIn("assignment_submissions.{$subStudentCol}", $studentIds)
                ->whereIn('announcements.class_id', $targetClassIds)
                ->orderByDesc('assignment_submissions.created_at')
                ->limit(500)
                ->get([
                    'assignment_submissions.id',
                    "assignment_submissions.{$subStudentCol} as student_ref_id",
                    'assignment_submissions.announcement_id',
                    'assignment_submissions.score',
                    'assignment_submissions.file_name',
                    'assignment_submissions.submitted_at',
                    'assignment_submissions.created_at',
                    'announcements.class_id',
                    'announcements.title as assignment_title',
                    'announcements.points as max_points',
                ]);

            foreach ($submissions as $sub) {
                $sid     = (int) $sub->student_ref_id;
                $classId = (int) $sub->class_id;
                $student = $studentMap->get($sid);

                if (!$student || !in_array($classId, $enrolledClassIdsByStudent[$sid] ?? [], true)) {
                    continue;
                }

                $dedupKey = $sid . '_' . (int) $sub->announcement_id;
                if (isset($loggedSubmissionKeys[$dedupKey])) {
                    continue;
                }

                $classroom = $classMap->get($classId);
                $className = $classroom?->name ?? 'Classroom';
                $title     = $sub->assignment_title ?: 'Class Assignment';
                $badge     = $sub->score !== null
                    ? "⭐ Graded: {$sub->score}/" . ($sub->max_points ?? 100) . " XP"
                    : ($sub->file_name ? "📎 {$sub->file_name}" : 'Turned In');

                $entries->push([
                    'id'             => 'submission_' . $sub->id,
                    'attempt_id'     => null,
                    'student_id'     => $student->id,
                    'student_name'   => $this->displayName($student),
                    'student_email'  => $student->email,
                    'avatar'         => $student->avatar_url ?? $student->avatar ?? null,
                    'classroom_id'   => $classId,
                    'classroom_name' => $className,
                    'category'       => 'assignment',
                    'action'         => 'Submitted Assignment',
                    'description'    => "Submitted assignment \"{$title}\" in {$className}",
                    'detail_badge'   => $badge,
                    'review_url'     => Route::has('assignments.show') ? route('assignments.show', $sub->announcement_id) : null,
                    'timestamp'      => $sub->submitted_at
                        ? Carbon::parse($sub->submitted_at)
                        : ($sub->created_at ? Carbon::parse($sub->created_at) : null),
                ]);
            }
        }

        if ($request->filled('student_id')) {
            $targetId = (int) $request->input('student_id');
            $entries  = $entries->filter(fn ($row) => (int) $row['student_id'] === $targetId);
        }

        if ($request->filled('category') && $request->input('category') !== 'all') {
            $cat     = strtolower((string) $request->input('category'));
            $entries = $entries->filter(fn ($row) => strtolower($row['category']) === $cat);
        }

        if ($request->filled('date')) {
            $date    = (string) $request->input('date');
            $entries = $entries->filter(fn ($row) => $row['timestamp'] && $row['timestamp']->toDateString() === $date);
        }

        if ($request->filled('search')) {
            $q       = mb_strtolower(trim((string) $request->input('search')));
            $entries = $entries->filter(function ($row) use ($q) {
                return str_contains(mb_strtolower($row['student_name']), $q)
                    || str_contains(mb_strtolower($row['student_email']), $q)
                    || str_contains(mb_strtolower($row['classroom_name'] ?? ''), $q)
                    || str_contains(mb_strtolower($row['action']), $q)
                    || str_contains(mb_strtolower($row['description']), $q);
            });
        }

        return $entries
            ->sortByDesc(fn ($row) => $row['timestamp'] ? $row['timestamp']->timestamp : 0)
            ->values();
    }

    protected function displayName(User $user): string
    {
        $full = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
        return $full !== '' ? $full : ($user->name ?? 'Student #' . $user->id);
    }
}