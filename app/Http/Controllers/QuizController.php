<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use App\Models\Question;
use App\Models\Classroom;
use App\Models\QuizAttempt;
use App\Models\QuestionResponse;
use App\Models\Module;
use App\Services\GroqService;
use App\Services\BadgeService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use Exception;

class QuizController extends Controller
{
    protected GroqService $groqService;

    public const QUESTION_TYPES = [
        'multiple_choice',
        'multiple_select',
        'true_false',
        'matching',
        'fill_blank',
        'short_answer',
        'essay',
        'identification',
    ];

    public function __construct(GroqService $groqService)
    {
        $this->groqService = $groqService;
    }

    protected function canManageQuizzes($user): bool
    {
        return $user && ($user->isTeacher() || $user->role === 'admin');
    }

    protected function isStudentTargetedForQuiz(Quiz $quiz, int $studentId): bool
    {
        $config = is_array($quiz->config) ? $quiz->config : [];
        $targets = $config['target_student_ids'] ?? null;

        if (is_string($targets)) {
            $targets = json_decode($targets, true);
        }

        if (empty($targets) || !is_array($targets)) {
            return true;
        }

        $normalizedTargets = array_values(array_unique(array_filter(array_map('intval', $targets), fn ($id) => $id > 0)));
        if (empty($normalizedTargets)) {
            return true;
        }

        return in_array($studentId, $normalizedTargets, true);
    }

    protected function hasExceededMaxAttempts(Quiz $quiz, int $studentId): bool
    {
        if ($quiz->max_attempts === null || (int) $quiz->max_attempts <= 0) {
            return false;
        }

        $usedAttempts = QuizAttempt::where('quiz_id', $quiz->id)
            ->where('student_id', $studentId)
            ->count();

        return $usedAttempts >= (int) $quiz->max_attempts;
    }

    protected function sanitizeTargetStudentIds(Request $request, ?int $classId): array
    {
        $rawTargets = $request->input('target_student_ids', []);
        if (!is_array($rawTargets) || empty($rawTargets)) {
            return [];
        }

        $requestedIds = array_values(array_unique(array_filter(array_map('intval', $rawTargets), fn ($id) => $id > 0)));
        if (empty($requestedIds) || !$classId) {
            return [];
        }

        $classroom = Classroom::with('students:id')->find($classId);
        if (!$classroom) {
            return [];
        }

        $enrolledIds = $classroom->students->pluck('id')->map(fn ($id) => (int) $id)->all();
        return array_values(array_intersect($requestedIds, $enrolledIds));
    }

    protected function buildClassStudentsMap($classes): array
    {
        $classes->loadMissing('students');

        $map = [];
        foreach ($classes as $cls) {
            $map[$cls->id] = $cls->students
                ->map(function ($s) {
                    $fullName = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
                    if ($fullName === '') {
                        $fullName = $s->name ?? $s->email ?? "Student #{$s->id}";
                    }
                    return [
                        'id'    => (int) $s->id,
                        'name'  => $fullName,
                        'email' => (string) ($s->email ?? ''),
                    ];
                })
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        }

        return $map;
    }

    protected function resolveModuleDisk(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $primary = config('filesystems.default') === 'supabase' ? 'supabase' : 'public';

        try {
            if (Storage::disk($primary)->fileExists($path)) {
                return $primary;
            }
        } catch (\Throwable $e) {
            Log::warning(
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

    protected function hasQuestionsQuizIdColumn(): bool
    {
        return Cache::rememberForever('schema_questions_has_quiz_id', fn () => Schema::hasColumn('questions', 'quiz_id'));
    }

    protected function hasQuestionsTypeColumn(): bool
    {
        return Cache::rememberForever('schema_questions_has_type', fn () => Schema::hasColumn('questions', 'type'));
    }

    protected function hasQuestionsMatchingPairsColumn(): bool
    {
        return Cache::rememberForever('schema_questions_has_matching_pairs', fn () => Schema::hasColumn('questions', 'matching_pairs'));
    }

    protected function hasQuestionsCorrectAnswersColumn(): bool
    {
        return Cache::rememberForever('schema_questions_has_correct_answers', fn () => Schema::hasColumn('questions', 'correct_answers'));
    }

    protected function hasQuestionsExplanationColumn(): bool
    {
        return Cache::rememberForever('schema_questions_has_explanation', fn () => Schema::hasColumn('questions', 'explanation'));
    }

    protected function hasQuizQuestionsPivotTable(): bool
    {
        return Cache::rememberForever('schema_has_quiz_questions', fn () => Schema::hasTable('quiz_questions'));
    }

    protected function hasQuizzesIsPublishedColumn(): bool
    {
        return Cache::rememberForever('schema_quizzes_has_is_published', fn () => Schema::hasColumn('quizzes', 'is_published'));
    }

    protected function hasQuizzesStatusColumn(): bool
    {
        return Cache::rememberForever('schema_quizzes_has_status', fn () => Schema::hasColumn('quizzes', 'status'));
    }

    protected function normalizeQuestionType(?string $rawType): string
    {
        $t = strtolower(trim((string) $rawType));
        if ($t === 'identification') {
            return 'short_answer';
        }
        return in_array($t, self::QUESTION_TYPES, true) ? $t : 'multiple_choice';
    }

    protected function resolveQuestionSeconds(array $qData): int
    {
        if (isset($qData['time_value']) && isset($qData['time_unit'])) {
            $val = max(1, (int) $qData['time_value']);
            $multiplier = match (strtolower((string) $qData['time_unit'])) {
                'hours', 'hour'     => 3600,
                'minutes', 'minute' => 60,
                default             => 1,
            };
            return max(5, $val * $multiplier);
        }

        return max(5, (int) ($qData['time_limit'] ?? 30));
    }

    protected function serializeQuestionForBankOrArena(Question $q): array
    {
        $type = $this->normalizeQuestionType($q->question_type ?? $q->type ?? 'multiple_choice');
        $options = is_array($q->options) ? $q->options : (json_decode($q->options ?? '[]', true) ?: []);

        if ($type === 'true_false' && empty($options)) {
            $options = ['True', 'False'];
        }

        $matchingPairs = [];
        if ($type === 'matching') {
            if (!empty($q->matching_pairs) && is_array($q->matching_pairs)) {
                $matchingPairs = $q->matching_pairs;
            } else {
                $decoded = json_decode((string) $q->correct_answer, true);
                if (is_array($decoded)) {
                    $matchingPairs = $decoded;
                }
            }
        }

        $correctAnswers = [];
        if (!empty($q->correct_answers) && is_array($q->correct_answers)) {
            $correctAnswers = $q->correct_answers;
        } elseif ($type === 'multiple_select' || $type === 'fill_blank') {
            $decoded = json_decode((string) $q->correct_answer, true);
            $correctAnswers = is_array($decoded) ? $decoded : (trim((string) $q->correct_answer) !== '' ? [trim((string) $q->correct_answer)] : []);
        } elseif ($type === 'matching') {
            $correctAnswers = $matchingPairs;
        } else {
            $correctAnswers = trim((string) $q->correct_answer) !== '' ? [trim((string) $q->correct_answer)] : [];
        }

        return [
            'id'              => $q->id,
            'type'            => $type,
            'prompt'          => $q->question_text,
            'options'         => array_values($options),
            'correct_answer'  => (string) ($q->correct_answer ?? ''),
            'correct_answers' => array_values($correctAnswers),
            'matching_pairs'  => array_values($matchingPairs),
            'difficulty'      => strtolower($q->difficulty_level ?? 'easy'),
            'time_limit'      => (int) ($q->time_limit_seconds ?? 30),
            'points'          => (int) ($q->points ?? 100),
            'explanation'     => (string) ($q->explanation ?? ''),
        ];
    }

    protected function buildClassModulesList($classes): array
    {
        $classIds = $classes->pluck('id');
        if ($classIds->isEmpty()) {
            return [];
        }

        return Module::whereIn('class_id', $classIds)
            ->latest()
            ->get()
            ->map(function (Module $m) use ($classes) {
                $cls = $classes->firstWhere('id', $m->class_id);
                return [
                    'id'         => $m->id,
                    'title'      => $m->title,
                    'file_name'  => $m->file_name ?? basename((string) ($m->file_path ?? '')),
                    'class_id'   => $m->class_id,
                    'class_name' => $cls->name ?? 'Class',
                ];
            })
            ->values()
            ->all();
    }

    protected function buildQuestionBank($user, $classes): array
    {
        $classIds = $classes->pluck('id');

        $publishedQuizzes = Quiz::with(['classroom', 'questions'])
            ->whereIn('class_id', $classIds)
            ->whereNotNull('published_at')
            ->latest('published_at')
            ->get()
            ->filter(fn ($quiz) => $quiz->isPublished() && $quiz->questions->isNotEmpty())
            ->values();

        return $publishedQuizzes->map(function ($quiz) {
            return [
                'id'           => $quiz->id,
                'title'        => $quiz->title,
                'subject'      => ucfirst((string) ($quiz->subject ?? 'General')),
                'class_name'   => $quiz->classroom->name ?? 'Class',
                'published_at' => $quiz->published_at ? Carbon::parse($quiz->published_at)->format('M d, Y') : '',
                'questions'    => $quiz->questions->map(fn ($q) => $this->serializeQuestionForBankOrArena($q))->values()->all(),
            ];
        })->values()->all();
    }

    public function index()
    {
        $user = Auth::user();
        $hasClasses = true;

        if ($user->role === 'admin') {
            $quizzes = Quiz::with(['classroom', 'questions'])->withCount(['questions', 'attempts'])->latest()->get();
            $hasClasses = Classroom::exists();
        } elseif ($user->isTeacher()) {
            $classIds = $user->ownedClasses()->pluck('id');
            $hasClasses = $classIds->isNotEmpty();
            $quizzes = Quiz::with(['classroom', 'questions'])->withCount(['questions', 'attempts'])->whereIn('class_id', $classIds)->latest()->get();
        } else {
            $classIds = $user->joinedClasses()->pluck('classes.id');
            $quizzes = Quiz::with(['classroom', 'questions'])
                ->withCount('questions')
                ->whereIn('class_id', $classIds)
                ->whereNotNull('published_at')
                ->latest()
                ->get()
                ->filter(fn ($quiz) => $quiz->isPublished() && $this->isStudentTargetedForQuiz($quiz, (int) $user->id))
                ->values();
        }

        return view('quiz.index', compact('quizzes', 'hasClasses'));
    }

    public function results(Request $request)
    {
        $attemptId = $request->query('attempt') ?? $request->query('attempt_id');

        if ($attemptId && Route::has('quiz.review')) {
            return redirect()->route('quiz.review', ['attempt' => $attemptId]);
        }

        if (Route::has('quiz.history')) {
            return redirect()->route('quiz.history');
        }

        return redirect()->route('quiz.index');
    }

    public function history(Request $request)
    {
        $user = Auth::user();

        $query = QuizAttempt::with(['quiz.classroom', 'student'])
            ->latest()
            ->orderByDesc('id');

        if ($user->role === 'admin') {
            // Admins see all attempts
        } elseif ($this->canManageQuizzes($user)) {
            $classIds = $user->ownedClasses()->pluck('id');

            $query->whereHas('quiz', function ($quizQuery) use ($classIds) {
                $quizQuery->whereIn('class_id', $classIds);
            });
        } else {
            $query->where('student_id', $user->id);
        }

        if ($request->filled('quiz_id')) {
            $query->where('quiz_id', (int) $request->input('quiz_id'));
        }

        $attempts = $query->paginate(15)->withQueryString();

        return view('quiz.history', compact('attempts'));
    }

    public function review(QuizAttempt $attempt)
    {
        $user = Auth::user();
        $attempt->load(['quiz.classroom', 'quiz.questions', 'student', 'responses.question']);

        $isStudentOwner = (int) $attempt->student_id === (int) $user->id;
        $isClassTeacher = $this->canManageQuizzes($user)
            && ($user->role === 'admin' || $user->ownedClasses()->where('id', $attempt->quiz?->class_id)->exists());

        abort_unless($isStudentOwner || $isClassTeacher, 403);

        $quiz = $attempt->quiz;
        $responses = $attempt->responses;
        $reviewItems = $this->buildReviewItems($attempt);

        return view('quiz.review', compact('attempt', 'quiz', 'responses', 'reviewItems'));
    }

    protected function buildReviewItems(QuizAttempt $attempt): array
    {
        $responses = $attempt->responses;

        if ($responses->isEmpty() && $attempt->quiz) {
            return $attempt->quiz->questions->values()->map(function (Question $q, int $idx) {
                $serialized = $this->serializeQuestionForBankOrArena($q);
                return [
                    'number'            => $idx + 1,
                    'question_text'     => $serialized['prompt'],
                    'type'              => $serialized['type'],
                    'type_label'        => ucwords(str_replace('_', ' ', $serialized['type'])),
                    'difficulty'        => $serialized['difficulty'],
                    'is_correct'        => null,
                    'xp_earned'         => 0,
                    'time_taken'        => null,
                    'options'           => $serialized['options'],
                    'selected_indices'  => [],
                    'correct_options'   => $serialized['correct_answers'],
                    'student_answer'    => 'Not recorded',
                    'correct_answer'    => implode(', ', $serialized['correct_answers']),
                    'matching_rows'     => [],
                    'explanation'       => $serialized['explanation'],
                ];
            })->all();
        }

        return $responses->values()->map(function (QuestionResponse $resp, int $idx) {
            $q = $resp->question;

            if (!$q) {
                return [
                    'number'            => $idx + 1,
                    'question_text'     => 'Question is no longer available.',
                    'type'              => 'multiple_choice',
                    'type_label'        => 'Question',
                    'difficulty'        => 'easy',
                    'is_correct'        => (bool) $resp->is_correct,
                    'xp_earned'         => (int) ($resp->xp_earned ?? 0),
                    'time_taken'        => $resp->time_taken_seconds,
                    'options'           => [],
                    'selected_indices'  => [],
                    'correct_options'   => [],
                    'student_answer'    => $resp->typed_answer ?: 'Recorded',
                    'correct_answer'    => '—',
                    'matching_rows'     => [],
                    'explanation'       => '',
                ];
            }

            $serialized = $this->serializeQuestionForBankOrArena($q);
            $type = $serialized['type'];
            $options = $serialized['options'];
            $correctAnswers = $serialized['correct_answers'];

            $selectedIndices = [];
            $studentAnswerText = 'No answer submitted';
            $correctAnswerText = implode(', ', $correctAnswers);
            $matchingRows = [];

            if ($type === 'multiple_choice' || $type === 'true_false') {
                if ($resp->selected_index !== null && $resp->selected_index !== '') {
                    $selIdx = (int) $resp->selected_index;
                    $selectedIndices = [$selIdx];
                    $studentAnswerText = $options[$selIdx] ?? "Option #" . ($selIdx + 1);
                } elseif (!empty($resp->typed_answer)) {
                    $studentAnswerText = (string) $resp->typed_answer;
                }
                $correctAnswerText = $serialized['correct_answer'] !== ''
                    ? $serialized['correct_answer']
                    : ($correctAnswers[0] ?? '—');
            } elseif ($type === 'multiple_select') {
                $decoded = is_array($resp->typed_answer)
                    ? $resp->typed_answer
                    : (json_decode((string) $resp->typed_answer, true) ?: []);
                $chosenValues = array_values(array_filter(array_map('strval', $decoded), fn ($v) => $v !== ''));

                foreach ($options as $optIdx => $optLabel) {
                    if (in_array(mb_strtolower(trim($optLabel)), array_map(fn ($v) => mb_strtolower(trim($v)), $chosenValues), true)) {
                        $selectedIndices[] = $optIdx;
                    }
                }

                $studentAnswerText = !empty($chosenValues) ? implode(', ', $chosenValues) : 'No options selected';
                $correctAnswerText = !empty($correctAnswers) ? implode(', ', $correctAnswers) : '—';
            } elseif ($type === 'matching') {
                $pairs = $serialized['matching_pairs'];
                $submittedRight = is_array($resp->typed_answer)
                    ? $resp->typed_answer
                    : (json_decode((string) $resp->typed_answer, true) ?: []);

                $studentPairLabels = [];
                $correctPairLabels = [];

                foreach ($pairs as $pIdx => $pair) {
                    $left = (string) ($pair['left'] ?? '');
                    $expectedRight = (string) ($pair['right'] ?? '');
                    $givenRight = (string) ($submittedRight[$pIdx] ?? '—');

                    $isPairMatch = $expectedRight !== ''
                        && mb_strtolower(trim($givenRight)) === mb_strtolower(trim($expectedRight));

                    $matchingRows[] = [
                        'left'          => $left,
                        'student_right' => $givenRight,
                        'correct_right' => $expectedRight,
                        'is_match'      => $isPairMatch,
                    ];

                    $studentPairLabels[] = "{$left} → {$givenRight}";
                    $correctPairLabels[] = "{$left} → {$expectedRight}";
                }

                $studentAnswerText = !empty($studentPairLabels) ? implode(' | ', $studentPairLabels) : 'No matches submitted';
                $correctAnswerText = !empty($correctPairLabels) ? implode(' | ', $correctPairLabels) : '—';
            } elseif ($type === 'fill_blank') {
                $submittedBlanks = is_array($resp->typed_answer)
                    ? $resp->typed_answer
                    : (json_decode((string) $resp->typed_answer, true) ?: ($resp->typed_answer !== null ? [(string) $resp->typed_answer] : []));

                $formattedBlanks = [];
                foreach ($submittedBlanks as $bIdx => $val) {
                    $formattedBlanks[] = 'Blank ' . ($bIdx + 1) . ': ' . (trim((string) $val) !== '' ? $val : '(empty)');
                }

                $formattedExpected = [];
                foreach ($correctAnswers as $bIdx => $acceptedRaw) {
                    $primaryVariant = explode('|', (string) $acceptedRaw)[0];
                    $formattedExpected[] = 'Blank ' . ($bIdx + 1) . ': ' . trim($primaryVariant);
                }

                $studentAnswerText = !empty($formattedBlanks) ? implode(' • ', $formattedBlanks) : 'No answer typed';
                $correctAnswerText = !empty($formattedExpected) ? implode(' • ', $formattedExpected) : '—';
            } else {
                $studentAnswerText = trim((string) ($resp->typed_answer ?? '')) !== ''
                    ? (string) $resp->typed_answer
                    : 'No answer typed';
                $correctAnswerText = !empty($correctAnswers)
                    ? implode(' / ', $correctAnswers)
                    : ($serialized['correct_answer'] ?: 'Open-ended response');
            }

            return [
                'number'            => $idx + 1,
                'question_text'     => $serialized['prompt'],
                'type'              => $type,
                'type_label'        => ucwords(str_replace('_', ' ', $type)),
                'difficulty'        => $serialized['difficulty'],
                'is_correct'        => (bool) $resp->is_correct,
                'xp_earned'         => (int) ($resp->xp_earned ?? 0),
                'time_taken'        => $resp->time_taken_seconds,
                'options'           => $options,
                'selected_indices'  => $selectedIndices,
                'correct_options'   => $correctAnswers,
                'student_answer'    => $studentAnswerText,
                'correct_answer'    => $correctAnswerText,
                'matching_rows'     => $matchingRows,
                'explanation'       => $serialized['explanation'],
            ];
        })->all();
    }

    public function create(Request $request)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        $classes = $user->role === 'admin' ? Classroom::with('students')->get() : $user->ownedClasses()->with('students')->get();

        if ($user->isTeacher() && $classes->isEmpty()) {
            return redirect()
                ->route('quiz.index')
                ->with('error', 'You need to create at least one classroom before creating a quiz.');
        }

        $selectedClass = null;
        $preselectedModule = null;

        if ($request->filled('module_id')) {
            $candidate = Module::find($request->module_id);
            if ($candidate && $classes->contains('id', $candidate->class_id)) {
                $preselectedModule = $candidate;
                $selectedClass = $classes->firstWhere('id', $candidate->class_id);
            }
        }

        if (!$selectedClass && $request->has('class_id')) {
            $selectedClass = $classes->firstWhere('id', $request->class_id);
        }

        if (!$selectedClass && $classes->isNotEmpty()) {
            $selectedClass = $classes->first();
        }

        $questionBank = $this->buildQuestionBank($user, $classes);
        $classModules = $this->buildClassModulesList($classes);
        $classStudentsMap = $this->buildClassStudentsMap($classes);

        return view('quiz.create', compact(
            'classes',
            'selectedClass',
            'preselectedModule',
            'questionBank',
            'classModules',
            'classStudentsMap'
        ));
    }

    /* =========================================================================
       MULTI-FORMAT LESSON READER HELPERS (GROQ VISION, WHISPER & OFFICE XML)
       ========================================================================= */

    protected function resolveGroqApiKey(): ?string
    {
        $key = config('services.groq.key') ?: env('GROQ_API_KEY');
        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    protected function createTempTextFile(string $content, array &$cleanupPaths): string
    {
        $base = tempnam(sys_get_temp_dir(), 'bb_ai_notes_');
        $txtPath = $base . '.txt';
        @unlink($base);
        file_put_contents($txtPath, $content);
        $cleanupPaths[] = $txtPath;
        return $txtPath;
    }

    protected function buildSubjectFocusInstruction(string $rawSubject, string $focusSubject, string $aiInstructions): string
    {
        $subject = trim($rawSubject) !== '' ? trim($rawSubject) : 'General';
        $parts = [$subject];

        if ($focusSubject === 'math') {
            $parts[] = 'Subject Focus: Mathematics (emphasize equations, arithmetic/algebraic accuracy, fractions/decimals, geometry, and step-by-step word problem solving)';
        } elseif ($focusSubject === 'english') {
            $parts[] = 'Subject Focus: English Language Arts (emphasize reading comprehension, grammar, vocabulary in context, sentence structure, and literary elements)';
        }

        if (trim($aiInstructions) !== '') {
            $parts[] = 'Teacher Instructions: ' . trim($aiInstructions);
        }

        return implode(' | ', $parts);
    }

    protected function extractTextFromImageViaGroqVision(string $imagePath, string $mimeType, string $focusSubject = 'auto'): string
    {
        $apiKey = $this->resolveGroqApiKey();
        if (!$apiKey || !is_file($imagePath)) {
            return '';
        }

        $binary = @file_get_contents($imagePath);
        if ($binary === false || $binary === '') {
            return '';
        }

        $safeMime = str_starts_with($mimeType, 'image/') ? $mimeType : 'image/jpeg';
        $dataUri = 'data:' . $safeMime . ';base64,' . base64_encode($binary);

        $subjectHint = match ($focusSubject) {
            'math'    => 'Pay special attention to all numbers, fractions, exponents, algebraic symbols, equations, geometric labels, and word problems.',
            'english' => 'Pay special attention to reading passages, grammar examples, vocabulary definitions, and comprehension questions.',
            default   => 'Accurately transcribe all text, math formulas, numbers, tables, and diagram labels.',
        };

        $prompt = "Extract and transcribe ALL educational text, math equations, problems, passages, and notes visible in this image verbatim. {$subjectHint} Output only the extracted lesson content clearly formatted in plain text without commentary.";

        $models = [
            'meta-llama/llama-4-scout-17b-16e-instruct',
            'llama-3.2-90b-vision-preview',
        ];

        foreach ($models as $model) {
            try {
                $response = Http::withToken($apiKey)
                    ->timeout(60)
                    ->post('https://api.groq.com/openai/v1/chat/completions', [
                        'model'       => $model,
                        'temperature' => 0.1,
                        'max_tokens'  => 2500,
                        'messages'    => [
                            [
                                'role'    => 'user',
                                'content' => [
                                    ['type' => 'text', 'text' => $prompt],
                                    ['type' => 'image_url', 'image_url' => ['url' => $dataUri]],
                                ],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
                    if ($text !== '') {
                        return $text;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Groq Vision OCR attempt failed on [{$model}]: " . $e->getMessage());
            }
        }

        return '';
    }

    protected function transcribeMediaViaGroqWhisper(string $mediaPath, string $originalName): string
    {
        $apiKey = $this->resolveGroqApiKey();
        if (!$apiKey || !is_file($mediaPath)) {
            return '';
        }

        $stream = @fopen($mediaPath, 'r');
        if (!$stream) {
            return '';
        }

        try {
            $response = Http::withToken($apiKey)
                ->timeout(120)
                ->attach('file', $stream, $originalName ?: basename($mediaPath))
                ->post('https://api.groq.com/openai/v1/audio/transcriptions', [
                    'model'           => 'whisper-large-v3-turbo',
                    'response_format' => 'json',
                ]);

            if ($response->successful()) {
                return trim((string) data_get($response->json(), 'text', ''));
            }

            Log::warning('Groq Whisper transcription HTTP ' . $response->status() . ': ' . $response->body());
        } catch (\Throwable $e) {
            Log::warning('Groq Whisper transcription error: ' . $e->getMessage());
        } finally {
            if (is_resource($stream)) {
                @fclose($stream);
            }
        }

        return '';
    }

    protected function extractTextFromOfficeOrRtfFile(string $filePath, string $ext): string
    {
        $ext = strtolower($ext);

        if ($ext === 'rtf') {
            $raw = (string) @file_get_contents($filePath);
            $plain = preg_replace('/\{\\\\[^{}]+\}|\\\\[a-z]+\d*\s?|[{}]/i', ' ', $raw);
            return trim((string) preg_replace('/\s+/', ' ', (string) $plain));
        }

        if (!class_exists(\ZipArchive::class)) {
            return '';
        }

        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            return '';
        }

        $chunks = [];

        try {
            if ($ext === 'docx') {
                $xml = $zip->getFromName('word/document.xml');
                if ($xml !== false) {
                    $xml = str_replace(['</w:p>', '</w:tr>', '</w:tc>'], ["\n", "\n", "\t"], $xml);
                    $chunks[] = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
            } elseif ($ext === 'pptx') {
                $slideEntries = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $m)) {
                        $slideEntries[(int) $m[1]] = $name;
                    }
                }
                ksort($slideEntries);
                foreach ($slideEntries as $num => $entryName) {
                    $xml = $zip->getFromName($entryName);
                    if ($xml !== false) {
                        $xml = str_replace(['</a:p>', '</a:tr>'], ["\n", "\n"], $xml);
                        $slideText = trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
                        if ($slideText !== '') {
                            $chunks[] = "--- Slide {$num} ---\n" . $slideText;
                        }
                    }
                }
            } elseif ($ext === 'xlsx') {
                $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
                if ($sharedXml !== false) {
                    $sharedXml = str_replace('</si>', "\n", $sharedXml);
                    $chunks[] = html_entity_decode(strip_tags($sharedXml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                        $sheetXml = $zip->getFromName($name);
                        if ($sheetXml !== false) {
                            $sheetXml = str_replace(['</row>', '</c>'], ["\n", ' '], $sheetXml);
                            $chunks[] = html_entity_decode(strip_tags($sheetXml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                        }
                    }
                }
            } elseif (in_array($ext, ['odt', 'odp', 'ods'], true)) {
                $xml = $zip->getFromName('content.xml');
                if ($xml !== false) {
                    $xml = str_replace(['</text:p>', '</table:table-row>'], ["\n", "\n"], $xml);
                    $chunks[] = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
            }
        } finally {
            $zip->close();
        }

        $combined = trim(implode("\n\n", $chunks));
        return (string) preg_replace("/\n{3,}/", "\n\n", $combined);
    }

    /**
     * Resolves any uploaded file, class module, scanned PDF snapshots, Office document,
     * image, audio/video lesson, or pasted notes into a clean source file + subject focus
     * ready for GroqService::generateQuizFromFile().
     */
    protected function prepareMultiFormatSourceForGroq(
        Request $request,
        $classes,
        ?Module &$preselectedModule,
        array &$cleanupPaths
    ): array {
        $pastedNotes    = trim((string) $request->input('pasted_notes', ''));
        $focusSubject   = strtolower(trim((string) $request->input('focus_subject', 'auto')));
        $aiInstructions = trim((string) $request->input('ai_instructions', ''));
        $scannedPages   = $request->file('scanned_pages', []);

        $rawFilePath  = null;
        $originalName = 'lesson_notes.txt';

        if ($request->hasFile('module_pdf')) {
            $uploaded = $request->file('module_pdf');
            $rawFilePath = $uploaded->getRealPath();
            $originalName = $uploaded->getClientOriginalName();
        } elseif ($request->filled('module_id')) {
            $preselectedModule = Module::findOrFail($request->module_id);
            abort_unless($classes->contains('id', $preselectedModule->class_id), 403);

            $disk = $this->resolveModuleDisk($preselectedModule->file_path);
            if (!$disk) {
                throw new Exception('The selected class file could not be found on the server.');
            }

            $originalName = $preselectedModule->file_name ?: basename((string) $preselectedModule->file_path);
            $ext = strtolower($preselectedModule->file_type ?: pathinfo($originalName, PATHINFO_EXTENSION) ?: 'pdf');

            if ($disk === 'public') {
                $rawFilePath = Storage::disk('public')->path($preselectedModule->file_path);
            } else {
                $tempBase = tempnam(sys_get_temp_dir(), 'bb_quiz_mod_');
                $tempModPath = $tempBase . '.' . $ext;
                @unlink($tempBase);
                file_put_contents($tempModPath, Storage::disk($disk)->get($preselectedModule->file_path));
                $cleanupPaths[] = $tempModPath;
                $rawFilePath = $tempModPath;
            }
        }

        $effectiveSubject = $this->buildSubjectFocusInstruction(
            (string) $request->input('subject', 'General'),
            $focusSubject,
            $aiInstructions
        );

        $extractedSections = [];

        // 1. If client-side PDF.js detected a scanned/image-only PDF and attached page snapshots, OCR them via Groq Vision
        if (is_array($scannedPages) && !empty($scannedPages)) {
            $pageTexts = [];
            foreach (array_slice($scannedPages, 0, 5) as $idx => $pageFile) {
                if ($pageFile instanceof UploadedFile && $pageFile->isValid()) {
                    $ocr = $this->extractTextFromImageViaGroqVision(
                        $pageFile->getRealPath(),
                        $pageFile->getMimeType() ?: 'image/jpeg',
                        $focusSubject
                    );
                    if ($ocr !== '') {
                        $pageTexts[] = "--- Scanned PDF Page " . ($idx + 1) . " ---\n" . $ocr;
                    }
                }
            }
            if (!empty($pageTexts)) {
                $extractedSections[] = "EXTRACTED SCANNED PDF CONTENT:\n" . implode("\n\n", $pageTexts);
            }
        }

        // 2. Inspect uploaded/selected file format
        if ($rawFilePath && is_file($rawFilePath)) {
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $imageExts  = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp', 'tif', 'tiff'];
            $officeExts = ['docx', 'pptx', 'xlsx', 'odt', 'odp', 'ods', 'rtf'];
            $mediaExts  = ['mp3', 'wav', 'm4a', 'ogg', 'oga', 'aac', 'flac', 'opus', 'wma', 'mp4', 'webm', 'mov', 'avi', 'mkv', 'm4v'];

            if (in_array($ext, $imageExts, true)) {
                $mime = @mime_content_type($rawFilePath) ?: 'image/jpeg';
                $visionText = $this->extractTextFromImageViaGroqVision($rawFilePath, $mime, $focusSubject);
                if ($visionText === '') {
                    throw new Exception('Could not read text or math equations from the uploaded image. Please upload a clearer photo or paste the notes directly.');
                }
                $extractedSections[] = "EXTRACTED IMAGE / WORKSHEET CONTENT ({$originalName}):\n" . $visionText;
            } elseif (in_array($ext, $officeExts, true)) {
                $officeText = $this->extractTextFromOfficeOrRtfFile($rawFilePath, $ext);
                if ($officeText === '') {
                    throw new Exception("Could not extract readable text from '{$originalName}'. Try saving it as PDF or pasting the notes directly.");
                }
                $extractedSections[] = "EXTRACTED DOCUMENT CONTENT ({$originalName}):\n" . $officeText;
            } elseif (in_array($ext, $mediaExts, true)) {
                $transcript = $this->transcribeMediaViaGroqWhisper($rawFilePath, $originalName);
                if ($transcript === '') {
                    throw new Exception("Could not transcribe audio from '{$originalName}'. Please ensure the file has clear spoken audio and is within the upload size limit.");
                }
                $extractedSections[] = "TRANSCRIBED LESSON AUDIO/VIDEO ({$originalName}):\n" . $transcript;
            } elseif ($ext === 'pdf' && empty($extractedSections) && $pastedNotes === '' && $aiInstructions === '' && $focusSubject === 'auto') {
                // Standard text-based PDF with no extra notes or OCR overrides: pass straight to GroqService
                return [
                    'file_path'     => $rawFilePath,
                    'original_name' => $originalName,
                    'subject'       => $effectiveSubject,
                ];
            } elseif ($ext !== 'pdf' && empty($extractedSections)) {
                // Plain text / markdown / CSV / code notes file
                $plainContent = trim((string) @file_get_contents($rawFilePath));
                if ($plainContent !== '') {
                    $extractedSections[] = "LESSON FILE CONTENT ({$originalName}):\n" . $plainContent;
                }
            }
        }

        // 3. Append any pasted or supplementary teacher notes
        if ($pastedNotes !== '') {
            $extractedSections[] = "TEACHER LESSON NOTES / PASSAGE:\n" . $pastedNotes;
        }

        // 4. If we have extracted sections (from OCR, Whisper, Office docs, or pasted notes), bundle into a clean UTF-8 .txt file
        if (!empty($extractedSections)) {
            $headerLines = [
                'SUBJECT: ' . $effectiveSubject,
            ];
            if ($aiInstructions !== '') {
                $headerLines[] = 'SPECIFIC QUESTION GENERATION INSTRUCTIONS: ' . $aiInstructions;
            }

            $bundle = implode("\n", $headerLines) . "\n\n" . implode("\n\n========================================\n\n", $extractedSections);
            $bundlePath = $this->createTempTextFile($bundle, $cleanupPaths);
            $bundleName = pathinfo($originalName, PATHINFO_FILENAME) . '_notes.txt';

            return [
                'file_path'     => $bundlePath,
                'original_name' => $bundleName,
                'subject'       => $effectiveSubject,
            ];
        }

        // 5. Fallback for text PDF when focus_subject / ai_instructions were specified
        if ($rawFilePath && is_file($rawFilePath)) {
            return [
                'file_path'     => $rawFilePath,
                'original_name' => $originalName,
                'subject'       => $effectiveSubject,
            ];
        }

        throw new Exception('Please upload a lesson file, select a published class file, or paste at least 15 characters of lesson notes.');
    }

    public function generate(Request $request)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        $classes = $user->role === 'admin' ? Classroom::with('students')->get() : $user->ownedClasses()->with('students')->get();
        if ($user->isTeacher() && $classes->isEmpty()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You need to create at least one classroom before generating a quiz.',
                ], 403);
            }

            return redirect()
                ->route('quiz.index')
                ->with('error', 'You need to create at least one classroom before generating a quiz.');
        }

        $request->validate([
            'class_id'        => 'required|exists:classes,id',
            'topic_id'        => 'nullable|integer',
            'quiz_title'      => 'nullable|string|max:255',
            'subject'         => 'required|string|max:255',
            'source_mode'     => 'nullable|string|in:computer,class,notes',
            'focus_subject'   => 'nullable|string|in:auto,math,english',
            'ai_instructions' => 'nullable|string|max:2000',
            'pasted_notes'    => 'nullable|string|max:60000',
            'difficulty'      => 'nullable|string|in:mixed,easy,medium,hard',
            'question_type'   => 'nullable|string|in:multiple_choice,identification,short_answer,true_false',
            'question_count'  => 'required|integer|min:1|max:60',
            'type_counts'     => 'nullable|array',
            'max_attempts'    => 'nullable|integer|min:1',
            'module_id'       => 'nullable|exists:modules,id',
            'module_pdf'      => 'nullable|file|max:102400',
            'scanned_pages'   => 'nullable|array|max:5',
            'scanned_pages.*' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:15360',
            'published_at'    => 'nullable|date',
            'deadline_at'     => 'nullable|date',
        ]);

        $hasFile = $request->hasFile('module_pdf');
        $hasModule = $request->filled('module_id');
        $hasNotes = mb_strlen(trim((string) $request->input('pasted_notes', ''))) >= 15;

        if (!$hasFile && !$hasModule && !$hasNotes) {
            $msg = 'Please upload a lesson file, choose a published class file, or paste at least 15 characters of Math or English notes.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                ], 422);
            }

            return back()->withInput()->withErrors(['module_pdf' => $msg]);
        }

        $selectedClass = $classes->firstWhere('id', $request->class_id) ?? $classes->first();
        $preselectedModule = null;
        $cleanupPaths = [];

        try {
            $prepared = $this->prepareMultiFormatSourceForGroq(
                $request,
                $classes,
                $preselectedModule,
                $cleanupPaths
            );

            $typeCounts = (array) $request->input('type_counts', []);
            $legacyType = $request->input('question_type', 'multiple_choice');
            $groqType = in_array($legacyType, ['identification', 'short_answer'], true)
                ? 'identification'
                : 'multiple_choice';

            $gradeLevel = !empty($selectedClass->grade_level) ? (string) $selectedClass->grade_level : 'Grade 3';

            $aiQuestions = $this->groqService->generateQuizFromFile(
                $prepared['file_path'],
                $prepared['original_name'],
                $prepared['subject'],
                $gradeLevel,
                (int) $request->question_count,
                $groqType,
                $typeCounts,
                (string) $request->input('difficulty', 'mixed')
            );

            $generatedQuestions = [];
            foreach ($aiQuestions as $q) {
                $qType = $this->normalizeQuestionType($q['type'] ?? $legacyType);
                $ans = (string) ($q['correct_answer'] ?? $q['answer'] ?? '');
                $correctAnswers = is_array($q['correct_answers'] ?? null)
                    ? array_values($q['correct_answers'])
                    : ($ans !== '' ? [$ans] : []);
                $matchingPairs = is_array($q['matching_pairs'] ?? null)
                    ? array_values($q['matching_pairs'])
                    : [];

                $options = is_array($q['options'] ?? null) ? array_values($q['options']) : [];
                if ($qType === 'true_false' && empty($options)) {
                    $options = ['True', 'False'];
                }

                $generatedQuestions[] = [
                    'prompt'          => $q['question_text'] ?? $q['question'] ?? '',
                    'type'            => $qType,
                    'options'         => $options,
                    'correct_answer'  => $ans,
                    'correct_answers' => $correctAnswers,
                    'matching_pairs'  => $matchingPairs,
                    'difficulty'      => strtolower($q['difficulty_level'] ?? $q['difficulty'] ?? 'easy'),
                    'time_limit'      => 30,
                    'points'          => 100,
                ];
            }

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success'   => true,
                    'questions' => $generatedQuestions,
                ]);
            }

            $questionBank = $this->buildQuestionBank($user, $classes);
            $classModules = $this->buildClassModulesList($classes);
            $classStudentsMap = $this->buildClassStudentsMap($classes);

            return view('quiz.create', [
                'classes'            => $classes,
                'selectedClass'      => $selectedClass,
                'preselectedModule'  => $preselectedModule,
                'questionBank'       => $questionBank,
                'classModules'       => $classModules,
                'classStudentsMap'   => $classStudentsMap,
                'generatedQuestions' => $generatedQuestions,
                'quiz_title'         => $request->quiz_title,
                'subject'            => $request->subject,
                'topic_id'           => $request->topic_id,
                'question_type'      => $legacyType,
                'max_attempts'       => $request->max_attempts ?? 1,
                'published_at'       => $request->published_at,
                'deadline_at'        => $request->deadline_at,
            ]);
        } catch (Exception $e) {
            Log::error('Quiz Generation Error: ' . $e->getMessage());

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withInput()->withErrors(['module_pdf' => 'Failed to generate quiz: ' . $e->getMessage()]);
        } finally {
            foreach ($cleanupPaths as $tmpPath) {
                if (is_string($tmpPath) && $tmpPath !== '' && file_exists($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
        }
    }

    public function generateFromPdf(Request $request)
    {
        abort_unless($this->canManageQuizzes(Auth::user()), 403);

        $request->validate([
            'pdf_file'        => 'required_without:pasted_notes|nullable|file|max:102400',
            'pasted_notes'    => 'nullable|string|max:60000',
            'focus_subject'   => 'nullable|string|in:auto,math,english',
            'ai_instructions' => 'nullable|string|max:2000',
            'scanned_pages'   => 'nullable|array|max:5',
            'scanned_pages.*' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:15360',
            'subject'         => 'required|string',
            'grade_level'     => 'required|string',
            'item_count'      => 'required|integer|min:1|max:50',
            'question_type'   => 'nullable|string|in:multiple_choice,identification,short_answer',
        ]);

        $cleanupPaths = [];

        try {
            if ($request->hasFile('pdf_file')) {
                $request->files->set('module_pdf', $request->file('pdf_file'));
            }

            $dummyModule = null;
            $prepared = $this->prepareMultiFormatSourceForGroq(
                $request,
                collect(),
                $dummyModule,
                $cleanupPaths
            );

            $questions = $this->groqService->generateQuizFromFile(
                $prepared['file_path'],
                $prepared['original_name'],
                $prepared['subject'],
                $request->grade_level,
                (int) $request->item_count,
                $request->input('question_type', 'multiple_choice')
            );

            return response()->json([
                'success'   => true,
                'questions' => $questions
            ]);
        } catch (Exception $e) {
            Log::error('Quiz File Generation Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage()
            ], 422);
        } finally {
            foreach ($cleanupPaths as $tmpPath) {
                if (is_string($tmpPath) && $tmpPath !== '' && file_exists($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
        }
    }

    protected function buildQuestionAttributes(array $qData, ?int $topicId = null): array
    {
        $type = $this->normalizeQuestionType($qData['type'] ?? 'multiple_choice');
        $prompt = trim((string) ($qData['text'] ?? $qData['prompt'] ?? ''));

        $options = [];
        $correctAnswers = [];
        $matchingPairs = [];
        $correctAnswerString = '';

        if ($type === 'multiple_choice') {
            $options = array_values(array_filter(
                array_map(fn ($v) => trim((string) $v), (array) ($qData['options'] ?? [])),
                fn ($v) => $v !== ''
            ));
            $correctIdx = $qData['correct_index'] ?? null;
            if ($correctIdx !== null && isset($options[(int) $correctIdx])) {
                $correctAnswerString = $options[(int) $correctIdx];
            } else {
                $correctAnswerString = trim((string) ($qData['answer'] ?? ($options[0] ?? '')));
            }
            $correctAnswers = $correctAnswerString !== '' ? [$correctAnswerString] : [];
        } elseif ($type === 'multiple_select') {
            $options = array_values(array_filter(
                array_map(fn ($v) => trim((string) $v), (array) ($qData['options'] ?? [])),
                fn ($v) => $v !== ''
            ));
            $checkedIndices = array_map('intval', (array) ($qData['correct_indices'] ?? []));
            $selectedTexts = [];
            foreach ($checkedIndices as $idx) {
                if (isset($options[$idx])) {
                    $selectedTexts[] = $options[$idx];
                }
            }
            if (empty($selectedTexts) && !empty($qData['answer'])) {
                $decoded = json_decode((string) $qData['answer'], true);
                $selectedTexts = is_array($decoded) ? $decoded : array_map('trim', explode(',', (string) $qData['answer']));
            }
            $correctAnswers = array_values(array_unique(array_filter($selectedTexts, fn ($v) => $v !== '')));
            $correctAnswerString = json_encode($correctAnswers);
        } elseif ($type === 'true_false') {
            $options = ['True', 'False'];
            $rawTf = trim((string) ($qData['answer'] ?? 'True'));
            $correctAnswerString = strcasecmp($rawTf, 'False') === 0 ? 'False' : 'True';
            $correctAnswers = [$correctAnswerString];
        } elseif ($type === 'matching') {
            foreach ((array) ($qData['pairs'] ?? []) as $pair) {
                $left  = trim((string) ($pair['left'] ?? ''));
                $right = trim((string) ($pair['right'] ?? ''));
                if ($left !== '' && $right !== '') {
                    $matchingPairs[] = ['left' => $left, 'right' => $right];
                }
            }
            if (empty($matchingPairs) && !empty($qData['answer'])) {
                $decoded = json_decode((string) $qData['answer'], true);
                if (is_array($decoded)) {
                    $matchingPairs = $decoded;
                }
            }
            $correctAnswers = $matchingPairs;
            $correctAnswerString = json_encode($matchingPairs);
        } elseif ($type === 'fill_blank') {
            $blanks = array_values(array_filter(
                array_map(fn ($v) => trim((string) $v), (array) ($qData['blanks'] ?? [])),
                fn ($v) => $v !== ''
            ));
            if (empty($blanks) && !empty($qData['answer'])) {
                $decoded = json_decode((string) $qData['answer'], true);
                $blanks = is_array($decoded) ? $decoded : [trim((string) $qData['answer'])];
            }
            $correctAnswers = $blanks;
            $correctAnswerString = json_encode($blanks);
        } elseif ($type === 'short_answer') {
            $rawShort = trim((string) ($qData['answer'] ?? ''));
            $correctAnswerString = $rawShort;
            $correctAnswers = $rawShort !== ''
                ? array_values(array_filter(array_map('trim', explode(',', $rawShort)), fn ($v) => $v !== ''))
                : [];
        } elseif ($type === 'essay') {
            $rubric = trim((string) ($qData['answer'] ?? ''));
            $correctAnswerString = $rubric;
            $correctAnswers = $rubric !== '' ? [$rubric] : [];
        }

        $attributes = [
            'topic_id'           => $topicId,
            'question_text'      => $prompt,
            'question_type'      => $type,
            'options'            => $options,
            'correct_answer'     => $correctAnswerString,
            'difficulty_level'   => strtolower($qData['difficulty'] ?? 'easy'),
            'time_limit_seconds' => $this->resolveQuestionSeconds($qData),
            'points'             => max(1, (int) ($qData['points'] ?? 100)),
        ];

        if ($this->hasQuestionsTypeColumn()) {
            $attributes['type'] = $type;
        }
        if ($this->hasQuestionsMatchingPairsColumn()) {
            $attributes['matching_pairs'] = $matchingPairs;
        }
        if ($this->hasQuestionsCorrectAnswersColumn()) {
            $attributes['correct_answers'] = $correctAnswers;
        }
        if ($this->hasQuestionsExplanationColumn()) {
            $attributes['explanation'] = trim((string) ($qData['explanation'] ?? '')) ?: null;
        }

        return $attributes;
    }

    protected function generateUntitledQuizTitle($user): string
    {
        $allowedClassIds = $user->role === 'admin'
            ? Classroom::pluck('id')
            : $user->ownedClasses()->pluck('id');

        $existingTitles = Quiz::whereIn('class_id', $allowedClassIds)
            ->pluck('title');

        $maxNumber = 0;
        foreach ($existingTitles as $title) {
            if (preg_match('/^Untitled Quiz\s+(\d+)$/i', trim((string) $title), $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        return 'Untitled Quiz ' . ($maxNumber + 1);
    }

    protected function findExistingDraftForUser($user, Request $request): ?Quiz
    {
        $allowedClassIds = $user->role === 'admin'
            ? Classroom::pluck('id')
            : $user->ownedClasses()->pluck('id');

        if ($request->filled('quiz_id')) {
            $byId = Quiz::where('id', (int) $request->input('quiz_id'))
                ->whereIn('class_id', $allowedClassIds)
                ->first();
            if ($byId) {
                return $byId;
            }
        }

        $draftToken = trim((string) $request->input('draft_token', ''));
        if ($draftToken !== '') {
            $candidates = Quiz::whereIn('class_id', $allowedClassIds)
                ->latest('id')
                ->limit(25)
                ->get();

            foreach ($candidates as $candidate) {
                $cfg = is_array($candidate->config) ? $candidate->config : [];
                if (($cfg['draft_token'] ?? '') === $draftToken) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        $isAutoSave  = $request->boolean('auto_save') || $request->expectsJson() || $request->ajax();
        $saveAction  = $request->input('save_action', 'publish');
        $isDraftSave = $isAutoSave || $saveAction === 'draft';
        $isPublish   = !$isDraftSave;

        if ($user->isTeacher() && $user->ownedClasses()->count() === 0) {
            if ($isAutoSave) {
                return response()->json([
                    'success' => false,
                    'message' => 'You need to create at least one classroom before creating a quiz.',
                ], 403);
            }

            return redirect()
                ->route('quiz.index')
                ->with('error', 'You need to create at least one classroom before creating a quiz.');
        }

        $existingQuiz = $this->findExistingDraftForUser($user, $request);
        if ($existingQuiz) {
            return $this->update($request, $existingQuiz);
        }

        if ($isDraftSave) {
            $request->validate([
                'class_id'               => 'required|exists:classes,id',
                'topic_id'               => 'nullable|integer',
                'quiz_id'                => 'nullable|integer',
                'draft_token'            => 'nullable|string|max:120',
                'quiz_title'             => 'nullable|string|max:255',
                'subject'                => 'nullable|string|max:255',
                'max_attempts'           => 'nullable|integer|min:1',
                'published_at'           => 'nullable|date',
                'deadline_at'            => 'nullable|date',
                'save_action'            => 'nullable|string|in:draft,publish',
                'target_student_ids'     => 'nullable|array',
                'target_student_ids.*'   => 'integer',
                'questions'              => 'nullable|array',
                'questions.*.id'         => 'nullable|integer',
                'questions.*.text'       => 'nullable|string',
                'questions.*.type'       => 'nullable|string|in:' . implode(',', self::QUESTION_TYPES),
                'questions.*.options'    => 'nullable|array',
                'questions.*.answer'     => 'nullable|string',
                'questions.*.difficulty' => 'nullable|string|in:easy,medium,hard',
                'questions.*.points'     => 'nullable|integer|min:1|max:5000',
                'questions.*.time_value' => 'nullable|integer|min:1',
                'questions.*.time_unit'  => 'nullable|string|in:seconds,minutes,hours',
            ]);

            if ($isAutoSave && !$request->boolean('force_save')) {
                $rawTitle = trim((string) $request->input('quiz_title', ''));
                $rawQuestions = (array) $request->input('questions', []);

                if ($rawTitle === '' && empty($rawQuestions)) {
                    return response()->json([
                        'success' => true,
                        'skipped' => true,
                    ]);
                }
            }
        } else {
            $request->validate([
                'class_id'               => 'required|exists:classes,id',
                'topic_id'               => 'nullable|integer',
                'quiz_id'                => 'nullable|integer',
                'draft_token'            => 'nullable|string|max:120',
                'quiz_title'             => 'required|string|max:255',
                'subject'                => 'required|string|max:255',
                'max_attempts'           => 'nullable|integer|min:1',
                'published_at'           => 'nullable|date',
                'deadline_at'            => 'nullable|date',
                'save_action'            => 'nullable|string|in:draft,publish',
                'target_student_ids'     => 'nullable|array',
                'target_student_ids.*'   => 'integer',
                'questions'              => 'required|array|min:1',
                'questions.*.text'       => 'required|string',
                'questions.*.type'       => 'nullable|string|in:' . implode(',', self::QUESTION_TYPES),
                'questions.*.options'    => 'nullable|array',
                'questions.*.answer'     => 'nullable|string',
                'questions.*.difficulty' => 'nullable|string|in:easy,medium,hard',
                'questions.*.points'     => 'nullable|integer|min:1|max:5000',
                'questions.*.time_value' => 'nullable|integer|min:1',
                'questions.*.time_unit'  => 'nullable|string|in:seconds,minutes,hours',
            ]);
        }

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses()->where('id', $request->class_id)->exists(), 403);
        }

        $hasQuizId = $this->hasQuestionsQuizIdColumn();
        $hasPivot  = $this->hasQuizQuestionsPivotTable();
        $draftToken = trim((string) $request->input('draft_token', ''));
        $targetStudentIds = $this->sanitizeTargetStudentIds($request, (int) $request->class_id);

        $result = DB::transaction(function () use ($request, $user, $hasQuizId, $hasPivot, $isPublish, $draftToken, $targetStudentIds) {
            $rawTitle = trim((string) $request->input('quiz_title', ''));
            $title = $rawTitle !== '' ? $rawTitle : $this->generateUntitledQuizTitle($user);
            $subject = trim((string) $request->input('subject', '')) ?: 'General';

            $config = [
                'is_draft'             => !$isPublish,
                'scheduled_publish_at' => $request->published_at,
                'target_student_ids'   => $targetStudentIds,
            ];
            if ($draftToken !== '') {
                $config['draft_token'] = $draftToken;
            }

            $quizAttributes = [
                'class_id'     => $request->class_id,
                'topic_id'     => $request->topic_id ?? null,
                'title'        => $title,
                'subject'      => $subject,
                'type'         => $request->quiz_mode ?? 'standard',
                'config'       => $config,
                'published_at' => $isPublish ? ($request->published_at ?? now()) : null,
                'deadline_at'  => $request->deadline_at ?? now()->addDays(7),
                'max_attempts' => $request->filled('max_attempts') ? (int) $request->max_attempts : null,
            ];

            if ($this->hasQuizzesIsPublishedColumn()) {
                $quizAttributes['is_published'] = $isPublish;
            }
            if ($this->hasQuizzesStatusColumn()) {
                $quizAttributes['status'] = $isPublish ? 'published' : 'draft';
            }

            $quiz = Quiz::create($quizAttributes);

            $questionIds = [];
            foreach ((array) $request->input('questions', []) as $qData) {
                $questionData = $this->buildQuestionAttributes($qData, $request->topic_id ?? null);

                if ($hasQuizId) {
                    $questionData['quiz_id'] = $quiz->id;
                }

                $question = Question::create($questionData);
                $questionIds[] = $question->id;
            }

            if ($hasPivot && !empty($questionIds)) {
                $quiz->questions()->syncWithoutDetaching($questionIds);
            }

            return [
                'quiz'         => $quiz,
                'question_ids' => $questionIds,
            ];
        });

        $createdQuiz = $result['quiz'];

        if ($isAutoSave) {
            return response()->json([
                'success'      => true,
                'quiz_id'      => $createdQuiz->id,
                'quiz_title'   => $createdQuiz->title,
                'update_url'   => route('quiz.update', $createdQuiz),
                'question_ids' => $result['question_ids'],
                'status'       => 'draft',
                'saved_at'     => now()->format('h:i:s A'),
            ]);
        }

        $redirectRoute = $user->role === 'admin' ? 'admin.quizzes.index' : 'quiz.index';
        $specialLabel = !empty($targetStudentIds)
            ? ' (Special Exam assigned to ' . count($targetStudentIds) . ' student' . (count($targetStudentIds) === 1 ? '' : 's') . ')'
            : '';
        $message = $isPublish
            ? "Quiz published & added to your Question Bank!{$specialLabel}"
            : "Quiz saved as Draft (\"{$createdQuiz->title}\")! You can edit or publish it anytime.{$specialLabel}";

        return redirect()->route($redirectRoute)->with('success', $message);
    }

    public function edit(Quiz $quiz)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($quiz->class_id), 403);
        }

        if ($quiz->isPublished()) {
            $config = is_array($quiz->config) ? $quiz->config : [];
            $config['is_draft'] = true;
            $config['scheduled_publish_at'] = $quiz->published_at?->toDateTimeString();

            $unpublishData = [
                'published_at' => null,
                'config'       => $config,
            ];
            if ($this->hasQuizzesIsPublishedColumn()) {
                $unpublishData['is_published'] = false;
            }
            if ($this->hasQuizzesStatusColumn()) {
                $unpublishData['status'] = 'draft';
            }

            $quiz->update($unpublishData);
            session()->flash('info', 'This published quiz was automatically unpublished so you can edit it safely. Click "Publish Quiz Now" when finished.');
        }

        $quiz->load('questions');
        $classes = $user->role === 'admin' ? Classroom::with('students')->get() : $user->ownedClasses()->with('students')->get();
        $selectedClass = $classes->firstWhere('id', $quiz->class_id) ?? $classes->first();
        $questionBank = $this->buildQuestionBank($user, $classes);
        $classModules = $this->buildClassModulesList($classes);
        $classStudentsMap = $this->buildClassStudentsMap($classes);

        $generatedQuestions = $quiz->questions
            ->map(fn ($q) => $this->serializeQuestionForBankOrArena($q))
            ->values()
            ->all();

        $scheduledPublish = $quiz->published_at
            ?? ($quiz->config['scheduled_publish_at'] ?? null);

        $targetStudentIds = array_values(array_map('intval', (array) ($quiz->config['target_student_ids'] ?? [])));

        return view('quiz.create', [
            'classes'            => $classes,
            'selectedClass'      => $selectedClass,
            'preselectedModule'  => null,
            'questionBank'       => $questionBank,
            'classModules'       => $classModules,
            'classStudentsMap'   => $classStudentsMap,
            'editingQuiz'        => $quiz,
            'generatedQuestions' => $generatedQuestions,
            'quiz_title'         => $quiz->title,
            'subject'            => $quiz->subject,
            'max_attempts'       => $quiz->max_attempts,
            'published_at'       => $scheduledPublish,
            'deadline_at'        => $quiz->deadline_at,
            'targetStudentIds'   => $targetStudentIds,
        ]);
    }

    public function update(Request $request, Quiz $quiz)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($quiz->class_id), 403);
        }

        $isAutoSave  = $request->boolean('auto_save') || $request->expectsJson() || $request->ajax();
        $saveAction  = $request->input('save_action', 'publish');
        $isDraftSave = $isAutoSave || $saveAction === 'draft';
        $isPublish   = !$isDraftSave;

        $request->validate([
            'title'                  => 'nullable|string|max:255',
            'quiz_title'             => 'nullable|string|max:255',
            'quiz_id'                => 'nullable|integer',
            'draft_token'            => 'nullable|string|max:120',
            'class_id'               => 'nullable|exists:classes,id',
            'subject'                => 'nullable|string|max:255',
            'max_attempts'           => 'nullable|integer|min:1',
            'published_at'           => 'nullable|date',
            'deadline_at'            => 'nullable|date',
            'save_action'            => 'nullable|string|in:draft,publish',
            'target_student_ids'     => 'nullable|array',
            'target_student_ids.*'   => 'integer',
            'questions'              => $isPublish ? 'required|array|min:1' : 'nullable|array',
            'questions.*.id'         => 'nullable|integer',
            'questions.*.text'       => $isPublish ? 'required|string' : 'nullable|string',
            'questions.*.type'       => 'nullable|string|in:' . implode(',', self::QUESTION_TYPES),
            'questions.*.options'    => 'nullable|array',
            'questions.*.answer'     => 'nullable|string',
            'questions.*.difficulty' => 'nullable|string|in:easy,medium,hard',
            'questions.*.points'     => 'nullable|integer|min:1|max:5000',
            'questions.*.time_value' => 'nullable|integer|min:1',
            'questions.*.time_unit'  => 'nullable|string|in:seconds,minutes,hours',
        ]);

        $hasQuizId = $this->hasQuestionsQuizIdColumn();
        $hasPivot  = $this->hasQuizQuestionsPivotTable();
        $draftToken = trim((string) $request->input('draft_token', ''));
        $resolvedClassId = (int) ($request->filled('class_id') ? $request->class_id : $quiz->class_id);
        $targetStudentIds = $this->sanitizeTargetStudentIds($request, $resolvedClassId);

        $keptIds = DB::transaction(function () use ($request, $quiz, $user, $hasQuizId, $hasPivot, $isAutoSave, $isPublish, $draftToken, $targetStudentIds) {
            $incomingTitle = trim((string) $request->input('quiz_title', $request->input('title', '')));
            if ($incomingTitle !== '') {
                $quiz->title = $incomingTitle;
            } elseif (
                trim((string) $quiz->title) === ''
                || (!$isAutoSave && ($request->has('quiz_title') || $request->has('title')) && !preg_match('/^Untitled Quiz\s+\d+$/i', (string) $quiz->title))
            ) {
                $quiz->title = $this->generateUntitledQuizTitle($user);
            }

            if ($request->filled('class_id')) {
                $quiz->class_id = $request->class_id;
            }
            if ($request->filled('subject')) {
                $quiz->subject = $request->subject;
            }
            if ($request->has('max_attempts')) {
                $quiz->max_attempts = $request->filled('max_attempts') ? (int) $request->max_attempts : null;
            }
            if ($request->filled('deadline_at')) {
                $quiz->deadline_at = $request->deadline_at;
            }

            $config = is_array($quiz->config) ? $quiz->config : [];
            $config['is_draft'] = !$isPublish;
            $config['target_student_ids'] = $targetStudentIds;
            if ($draftToken !== '') {
                $config['draft_token'] = $draftToken;
            }
            if ($request->filled('published_at')) {
                $config['scheduled_publish_at'] = $request->published_at;
            }
            $quiz->config = $config;

            if ($isPublish) {
                $quiz->published_at = $request->published_at ?? ($config['scheduled_publish_at'] ?? now());
            } else {
                $quiz->published_at = null;
            }

            if ($this->hasQuizzesIsPublishedColumn()) {
                $quiz->is_published = $isPublish;
            }
            if ($this->hasQuizzesStatusColumn()) {
                $quiz->status = $isPublish ? 'published' : 'draft';
            }

            $quiz->save();

            $savedQuestionIds = [];
            if ($request->has('questions')) {
                $incomingIds = collect($request->questions)->pluck('id')->filter()->map(fn ($v) => (int) $v);
                $existingQuestions = Question::whereIn('id', $incomingIds)->get()->keyBy('id');

                foreach ((array) $request->questions as $qData) {
                    $attributes = $this->buildQuestionAttributes($qData, $quiz->topic_id);
                    $qId = !empty($qData['id']) ? (int) $qData['id'] : null;

                    if ($qId && $existingQuestions->has($qId)) {
                        $question = $existingQuestions->get($qId);
                        $question->update($attributes);
                    } else {
                        if ($hasQuizId) {
                            $attributes['quiz_id'] = $quiz->id;
                        }
                        $question = Question::create($attributes);
                    }

                    $savedQuestionIds[] = $question->id;
                }

                if ($hasPivot) {
                    $quiz->questions()->sync($savedQuestionIds);
                } elseif ($hasQuizId) {
                    Question::where('quiz_id', $quiz->id)->whereNotIn('id', $savedQuestionIds)->delete();
                }
            }

            return $savedQuestionIds;
        });

        if ($isAutoSave) {
            return response()->json([
                'success'      => true,
                'quiz_id'      => $quiz->id,
                'quiz_title'   => $quiz->title,
                'update_url'   => route('quiz.update', $quiz),
                'status'       => $isPublish ? 'published' : 'draft',
                'question_ids' => $keptIds,
                'saved_at'     => now()->format('h:i:s A'),
            ]);
        }

        $redirectRoute = $user->role === 'admin' ? 'admin.quizzes.index' : 'quiz.index';
        $specialLabel = !empty($targetStudentIds)
            ? ' (Special Exam assigned to ' . count($targetStudentIds) . ' student' . (count($targetStudentIds) === 1 ? '' : 's') . ')'
            : '';
        $message = $isPublish
            ? "Quiz updated and published!{$specialLabel}"
            : "Draft changes saved (\"{$quiz->title}\")!{$specialLabel}";

        return redirect()->route($redirectRoute)->with('success', $message);
    }

    public function publish(Quiz $quiz)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($quiz->class_id), 403);
        }

        $config = is_array($quiz->config) ? $quiz->config : [];
        $config['is_draft'] = false;

        $updateData = [
            'published_at' => $quiz->published_at ?? ($config['scheduled_publish_at'] ?? now()),
            'config'       => $config,
        ];
        if ($this->hasQuizzesIsPublishedColumn()) {
            $updateData['is_published'] = true;
        }
        if ($this->hasQuizzesStatusColumn()) {
            $updateData['status'] = 'published';
        }

        $quiz->update($updateData);

        return redirect()->route('quiz.index')->with('success', "'{$quiz->title}' is now published to students!");
    }

    public function unpublish(Quiz $quiz)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($quiz->class_id), 403);
        }

        $config = is_array($quiz->config) ? $quiz->config : [];
        $config['is_draft'] = true;
        $config['scheduled_publish_at'] = $quiz->published_at?->toDateTimeString();

        $updateData = [
            'published_at' => null,
            'config'       => $config,
        ];
        if ($this->hasQuizzesIsPublishedColumn()) {
            $updateData['is_published'] = false;
        }
        if ($this->hasQuizzesStatusColumn()) {
            $updateData['status'] = 'draft';
        }

        $quiz->update($updateData);

        return redirect()->route('quiz.index')->with('info', "'{$quiz->title}' was unpublished and moved back to Drafts.");
    }

    public function show(Quiz $quiz)
    {
        $user = Auth::user();

        if ($user->isStudent()) {
            abort_unless(
                $user->joinedClasses->contains($quiz->class_id)
                && $quiz->isPublished()
                && $this->isStudentTargetedForQuiz($quiz, (int) $user->id),
                403
            );
        } elseif ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($quiz->class_id), 403);
        }

        if ($this->canManageQuizzes($user)) {
            $quiz->load('questions');
            $attempts = QuizAttempt::with(['student', 'responses'])
                ->where('quiz_id', $quiz->id)
                ->latest()
                ->orderByDesc('id')
                ->get();
        } else {
            $quiz->loadCount('questions');
            $attempts = QuizAttempt::where('quiz_id', $quiz->id)
                ->where('student_id', $user->id)
                ->latest()
                ->orderByDesc('id')
                ->get();
        }

        return view('quiz.show', compact('quiz', 'attempts'));
    }

    public function analyzeStruggles(Request $request, Quiz $quiz)
    {
        abort_unless($this->canManageQuizzes(Auth::user()), 403);

        $attemptId = $request->input('attempt_id');
        $studentName = null;

        if ($attemptId) {
            $attempts = QuizAttempt::with(['student', 'responses.question'])
                ->where('quiz_id', $quiz->id)
                ->where('id', $attemptId)
                ->get();

            if ($attempts->isNotEmpty() && $attempts->first()->student) {
                $studentName = $attempts->first()->student->first_name . ' ' . $attempts->first()->student->last_name;
            }
        } else {
            $attempts = QuizAttempt::with(['responses.question'])
                ->where('quiz_id', $quiz->id)
                ->get();
        }

        $wrongQuestions = [];
        foreach ($attempts as $attempt) {
            foreach ($attempt->responses as $resp) {
                if (!$resp->is_correct && $resp->question) {
                    $decodedAns = json_decode((string) $resp->question->correct_answer, true);
                    $readableAns = is_array($decodedAns)
                        ? json_encode($decodedAns, JSON_UNESCAPED_UNICODE)
                        : (string) $resp->question->correct_answer;

                    $wrongQuestions[] = [
                        'question'       => $resp->question->question_text,
                        'correct_answer' => $readableAns,
                        'difficulty'     => $resp->question->difficulty_level ?? 'easy',
                        'question_type'  => $resp->question->question_type ?? 'multiple_choice',
                    ];
                }
            }
        }

        try {
            $analysis = $this->groqService->analyzeStudentStruggles($wrongQuestions, $studentName);

            return response()->json([
                'success'     => true,
                'analysis'    => $analysis,
                'wrong_count' => count($wrongQuestions),
                'student'     => $studentName,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage()
            ], 422);
        }
    }

    protected function prepareClientQuestion(array $q): array
    {
        $clientQuestion = $q;
        unset($clientQuestion['correct_answer'], $clientQuestion['correct_index'], $clientQuestion['correct_answers']);

        if (($q['type'] ?? '') === 'matching') {
            $pairs = $q['matching_pairs'] ?? [];
            $leftItems = array_map(fn ($p) => (string) ($p['left'] ?? ''), $pairs);
            $rightItems = array_map(fn ($p) => (string) ($p['right'] ?? ''), $pairs);
            shuffle($rightItems);

            $clientQuestion['left_items'] = $leftItems;
            $clientQuestion['right_items'] = $rightItems;
            unset($clientQuestion['matching_pairs']);
        }

        return $clientQuestion;
    }

    public function start(Request $request)
    {
        $request->validate(['quiz_id' => 'required|exists:quizzes,id']);
        $quiz = Quiz::with('questions')->findOrFail($request->quiz_id);
        $user = Auth::user();

        abort_unless(
            $user->isStudent()
            && $user->joinedClasses->contains($quiz->class_id)
            && $quiz->isPublished()
            && $this->isStudentTargetedForQuiz($quiz, (int) $user->id),
            403
        );

        if ($this->hasExceededMaxAttempts($quiz, (int) $user->id)) {
            return response()->json([
                'error' => "This quiz is locked. You have already used all {$quiz->max_attempts} allowed attempt(s)."
            ], 403);
        }

        $userRating = $user->skill_rating ?? 1200;
        $startingLevel = 'easy';
        if ($userRating >= 1400) {
            $startingLevel = 'hard';
        } elseif ($userRating >= 1100) {
            $startingLevel = 'medium';
        }

        $questionsPool = [];
        foreach ($quiz->questions as $q) {
            $serialized = $this->serializeQuestionForBankOrArena($q);
            $correctIndex = array_search($serialized['correct_answer'], $serialized['options'], true);

            $questionsPool[$q->id] = [
                'id'              => $q->id,
                'text'            => $serialized['prompt'],
                'type'            => $serialized['type'],
                'options'         => $serialized['options'],
                'correct_answer'  => $serialized['correct_answer'],
                'correct_answers' => $serialized['correct_answers'],
                'matching_pairs'  => $serialized['matching_pairs'],
                'correct_index'   => $correctIndex !== false ? $correctIndex : 0,
                'difficulty'      => $serialized['difficulty'],
                'time_limit'      => $serialized['time_limit'],
                'points'          => $serialized['points'],
            ];
        }

        $progress = [
            'quiz_id'        => $quiz->id,
            'subject'        => $quiz->subject,
            'level'          => $startingLevel,
            'index'          => 0,
            'total'          => count($questionsPool),
            'score'          => 0,
            'current_streak' => 0,
            'max_streak'     => 0,
            'total_xp'       => 0,
            'log'            => [],
            'asked_ids'      => [],
            'questions_pool' => $questionsPool,
            'started_at'     => now()->toDateTimeString(),
            'started_at_ts'  => now()->timestamp,
        ];

        $question = $this->pickNextQuestion($progress);

        if (!empty($question['id'])) {
            $progress['asked_ids'][] = $question['id'];
        }

        Session::put('quiz_progress', $progress);

        return response()->json([
            'question'        => $this->prepareClientQuestion($question),
            'question_number' => 1,
            'total_questions' => $progress['total'],
            'level'           => $progress['level'],
            'current_streak'  => 0,
            'total_xp'        => 0,
        ]);
    }

    public function saveAndExit(Request $request)
    {
        $progress = Session::get('quiz_progress');

        if (!$progress) {
            return response()->json([
                'success' => true,
                'message' => 'No active quiz session found.'
            ]);
        }

        $answeredCount = count($progress['log'] ?? []);
        $quiz = Quiz::find($progress['quiz_id'] ?? 0);

        if ($answeredCount > 0 && $quiz && !$this->hasExceededMaxAttempts($quiz, (int) Auth::id())) {
            try {
                $this->persistAttempt($progress, false);
            } catch (\Throwable $e) {
                Log::error("Quiz Save & Exit DB Error: " . $e->getMessage());
            }
        }

        Session::forget('quiz_progress');

        return response()->json([
            'success'  => true,
            'message'  => 'Quiz exited and progress saved.',
            'redirect' => route('quiz.show', $progress['quiz_id'])
        ]);
    }

    protected function evaluateStudentAnswer(array $questionData, Request $request): array
    {
        $type = $this->normalizeQuestionType($questionData['type'] ?? 'multiple_choice');
        $options = $questionData['options'] ?? [];
        $correctAnswers = $questionData['correct_answers'] ?? [];
        $isCorrect = false;
        $recordedTyped = $request->input('typed_answer');
        $recordedIndex = $request->input('selected_index');

        if ($type === 'multiple_choice' || $type === 'true_false') {
            if ($recordedIndex !== null && isset($options[$recordedIndex])) {
                $userChoice = trim((string) $options[$recordedIndex]);
                $correctChoice = trim((string) ($questionData['correct_answer'] ?? ($correctAnswers[0] ?? '')));
                $isCorrect = ($correctChoice !== '' && mb_strtolower($userChoice) === mb_strtolower($correctChoice));
            }
        } elseif ($type === 'multiple_select') {
            $selectedIndices = array_map('intval', (array) $request->input('selected_indices', []));
            $chosenTexts = [];
            foreach ($selectedIndices as $idx) {
                if (isset($options[$idx])) {
                    $chosenTexts[] = mb_strtolower(trim((string) $options[$idx]));
                }
            }
            $expectedTexts = array_map(fn ($v) => mb_strtolower(trim((string) $v)), $correctAnswers);
            sort($chosenTexts);
            sort($expectedTexts);
            $chosenTexts = array_values(array_unique($chosenTexts));
            $expectedTexts = array_values(array_unique($expectedTexts));

            $isCorrect = !empty($expectedTexts) && $chosenTexts === $expectedTexts;
            $recordedTyped = json_encode(array_map(fn ($i) => $options[$i] ?? $i, $selectedIndices));
        } elseif ($type === 'matching') {
            $pairs = $questionData['matching_pairs'] ?? [];
            $submittedPairs = (array) $request->input('matched_pairs', []);
            if (!empty($pairs) && count($submittedPairs) >= count($pairs)) {
                $allMatched = true;
                foreach ($pairs as $idx => $pair) {
                    $expectedRight = mb_strtolower(trim((string) ($pair['right'] ?? '')));
                    $givenRight = mb_strtolower(trim((string) ($submittedPairs[$idx] ?? '')));
                    if ($expectedRight === '' || $expectedRight !== $givenRight) {
                        $allMatched = false;
                        break;
                    }
                }
                $isCorrect = $allMatched;
            }
            $recordedTyped = json_encode($submittedPairs);
        } elseif ($type === 'fill_blank') {
            $submittedBlanks = array_values((array) $request->input('blank_answers', []));
            if (!empty($correctAnswers)) {
                $allBlanksOk = true;
                foreach ($correctAnswers as $idx => $acceptedRaw) {
                    $studentVal = mb_strtolower(trim((string) ($submittedBlanks[$idx] ?? '')));
                    $variants = array_map(fn ($v) => mb_strtolower(trim($v)), explode('|', (string) $acceptedRaw));
                    if ($studentVal === '' || !in_array($studentVal, $variants, true)) {
                        $allBlanksOk = false;
                        break;
                    }
                }
                $isCorrect = $allBlanksOk;
            }
            $recordedTyped = json_encode($submittedBlanks);
        } elseif ($type === 'short_answer') {
            $userAns = mb_strtolower(trim((string) $recordedTyped));
            if (empty($correctAnswers)) {
                $isCorrect = ($userAns !== '');
            } else {
                $acceptedList = array_map(fn ($v) => mb_strtolower(trim((string) $v)), $correctAnswers);
                $isCorrect = ($userAns !== '' && in_array($userAns, $acceptedList, true));
            }
        } elseif ($type === 'essay') {
            $essayText = trim((string) $recordedTyped);
            $isCorrect = ($essayText !== '');
        }

        return [
            'is_correct'     => $isCorrect,
            'selected_index' => $recordedIndex,
            'typed_answer'   => $recordedTyped,
        ];
    }

    public function submitAnswer(Request $request)
    {
        $request->validate([
            'question_id'        => 'required|integer',
            'selected_index'     => 'nullable|integer',
            'selected_indices'   => 'nullable|array',
            'matched_pairs'      => 'nullable|array',
            'blank_answers'      => 'nullable|array',
            'typed_answer'       => 'nullable|string',
            'time_taken_seconds' => 'nullable|integer|min:0',
        ]);

        $progress = Session::get('quiz_progress');

        if (!$progress) {
            return response()->json(['error' => 'No active quiz session. Please restart the quiz.'], 422);
        }

        $quiz = Quiz::find($progress['quiz_id']);
        if (!$quiz || $this->hasExceededMaxAttempts($quiz, (int) Auth::id())) {
            Session::forget('quiz_progress');
            return response()->json([
                'error' => 'Maximum allowed attempts reached. No additional answers can be submitted.'
            ], 403);
        }

        $questionData = $progress['questions_pool'][$request->question_id] ?? null;
        if (!$questionData) {
            return response()->json(['error' => 'Invalid question ID.'], 422);
        }

        $eval = $this->evaluateStudentAnswer($questionData, $request);
        $isCorrect = $eval['is_correct'];

        $timeTaken = max(0, (int) $request->input('time_taken_seconds', 0));
        $baseXp = $questionData['points'] ?? 100;
        $questionTimeLimit = $questionData['time_limit'] ?? 30;
        $earnedXp = 0;
        $streakMultiplier = 1.0;

        $difficultyMultiplier = match (strtolower($questionData['difficulty'] ?? 'easy')) {
            'hard'   => 2.0,
            'medium' => 1.5,
            default  => 1.0,
        };

        if ($isCorrect) {
            $progress['score']++;
            $progress['current_streak']++;

            if ($progress['current_streak'] > $progress['max_streak']) {
                $progress['max_streak'] = $progress['current_streak'];
            }
            if ($progress['current_streak'] >= 5) {
                $streakMultiplier = 2.0;
            } elseif ($progress['current_streak'] >= 3) {
                $streakMultiplier = 1.5;
            }

            if ($progress['current_streak'] >= 4 && $progress['level'] === 'medium') {
                $progress['level'] = 'hard';
            } elseif ($progress['current_streak'] >= 2 && $progress['level'] === 'easy') {
                $progress['level'] = 'medium';
            }

            $timeBonus = max(0, ($questionTimeLimit - $timeTaken) * 2);
            $earnedXp = (int) round(($baseXp + $timeBonus) * $streakMultiplier * $difficultyMultiplier);
            $progress['total_xp'] += $earnedXp;
        } else {
            $progress['current_streak'] = 0;

            if ($progress['level'] === 'hard') {
                $progress['level'] = 'medium';
            } elseif ($progress['level'] === 'medium') {
                $progress['level'] = 'easy';
            }
        }

        $progress['log'][] = [
            'question_id'        => $request->question_id,
            'selected'           => $eval['selected_index'],
            'typed'              => $eval['typed_answer'],
            'correct'            => $isCorrect,
            'time_taken_seconds' => $timeTaken,
            'xp_earned'          => $earnedXp,
            'multiplier_applied' => $streakMultiplier * $difficultyMultiplier,
        ];

        $progress['index']++;
        $finished = $progress['index'] >= $progress['total'];

        if ($finished) {
            try {
                $persisted = $this->persistAttempt($progress, true);
            } catch (\Throwable $e) {
                Log::error("Quiz Completion DB Save Error: " . $e->getMessage(), [
                    'quiz_id'    => $progress['quiz_id'] ?? null,
                    'student_id' => Auth::id(),
                    'trace'      => $e->getTraceAsString(),
                ]);

                return response()->json([
                    'error' => 'Could not save your quiz attempt to the database: ' . $e->getMessage()
                ], 500);
            }

            $attempt   = $persisted['attempt'];
            $newBadges = $persisted['new_badges'] ?? [];
            $xpData    = $persisted['xp_payload'] ?? (Auth::user() ? Auth::user()->xpPayload() : []);

            $summary = [
                'score'              => $progress['score'],
                'total'              => $progress['total'],
                'time_taken_seconds' => $attempt->time_taken_seconds,
                'accuracy'           => $progress['total'] > 0 ? round(($progress['score'] / $progress['total']) * 100, 1) : 0,
                'level'              => $progress['level'],
                'max_streak'         => $progress['max_streak'],
                'total_xp'           => $progress['total_xp'],
                'attempt_id'         => $attempt->id,
                'new_badges'         => $newBadges,
            ];

            Session::forget('quiz_progress');
            Session::flash('quiz_completed_summary', $summary);

            return response()->json(array_merge([
                'finished'     => true,
                'was_correct'  => $isCorrect,
                'earned_xp'    => $earnedXp,
                'multiplier'   => $streakMultiplier * $difficultyMultiplier,
                'new_badges'   => $newBadges,
                'attempt_id'   => $attempt->id,
                'review_url'   => route('quiz.review', $attempt->id),
                'redirect_url' => route('quiz.show', $progress['quiz_id']),
                'summary'      => $summary,
            ], $xpData));
        }

        $question = $this->pickNextQuestion($progress);

        if (!empty($question['id'])) {
            $progress['asked_ids'][] = $question['id'];
        }

        Session::put('quiz_progress', $progress);

        $xpData = Auth::user() ? Auth::user()->xpPayload() : [];

        return response()->json(array_merge([
            'finished'        => false,
            'was_correct'     => $isCorrect,
            'question'        => $this->prepareClientQuestion($question),
            'question_number' => $progress['index'] + 1,
            'total_questions' => $progress['total'],
            'current_streak'  => $progress['current_streak'],
            'max_streak'      => $progress['max_streak'],
            'earned_xp'       => $earnedXp,
            'multiplier'      => $streakMultiplier * $difficultyMultiplier,
            'total_xp'        => $progress['total_xp'],
        ], $xpData));
    }

    protected function persistAttempt(array $progress, bool $isCompleted): array
    {
        $loggedSeconds = collect($progress['log'] ?? [])->sum(fn ($entry) => (int) ($entry['time_taken_seconds'] ?? 0));
        if (isset($progress['started_at_ts'])) {
            $totalTimeTaken = max(1, now()->timestamp - (int) $progress['started_at_ts']);
        } elseif (isset($progress['started_at'])) {
            $totalTimeTaken = max(1, (int) round(abs(Carbon::parse($progress['started_at'])->diffInSeconds(now()))));
        } else {
            $totalTimeTaken = max(1, $loggedSeconds);
        }

        // 1. Commit the core QuizAttempt & QuestionResponse rows first so gamification/badge errors never roll back scores/times
        $attempt = DB::transaction(function () use ($progress, $totalTimeTaken) {
            $attemptColumns = Schema::getColumnListing('quiz_attempts');

            $candidateData = [
                'student_id'         => Auth::id(),
                'quiz_id'            => (int) $progress['quiz_id'],
                'score'              => (int) $progress['score'],
                'total_questions'    => (int) $progress['total'],
                'time_taken_seconds' => (int) $totalTimeTaken,
                'current_streak'     => (int) ($progress['current_streak'] ?? 0),
                'max_streak'         => (int) ($progress['max_streak'] ?? 0),
                'total_xp'           => (int) ($progress['total_xp'] ?? 0),
            ];

            $filteredAttemptData = array_intersect_key($candidateData, array_flip($attemptColumns));

            $attempt = new QuizAttempt();
            $attempt->forceFill($filteredAttemptData);
            $attempt->save();

            if (Schema::hasTable('question_responses') && !empty($progress['log'])) {
                $responseColumns = array_flip(Schema::getColumnListing('question_responses'));
                $now = now()->toDateTimeString();
                $rows = [];

                foreach ($progress['log'] as $entry) {
                    $row = [
                        'quiz_attempt_id'    => $attempt->id,
                        'question_id'        => (int) $entry['question_id'],
                        'selected_index'     => $entry['selected'] ?? null,
                        'typed_answer'       => is_string($entry['typed'] ?? null) ? $entry['typed'] : null,
                        'is_correct'         => (bool) ($entry['correct'] ?? false),
                        'time_taken_seconds' => isset($entry['time_taken_seconds']) ? (int) $entry['time_taken_seconds'] : null,
                        'xp_earned'          => (int) ($entry['xp_earned'] ?? 0),
                        'multiplier_applied' => (float) ($entry['multiplier_applied'] ?? 1.0),
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ];

                    $rows[] = array_intersect_key($row, $responseColumns);
                }

                if (!empty($rows)) {
                    QuestionResponse::insert($rows);
                }
            }

            return $attempt;
        });

        // 2. Atomically update student XP, level, and Elo skill rating via User::addXp()
        $xpPayload = [];
        try {
            $user = Auth::user();
            if ($user) {
                $xpPayload = $user->addXp((int) ($progress['total_xp'] ?? 0));

                if ($isCompleted && $user->progress) {
                    $accuracy = $progress['total'] > 0 ? ($progress['score'] / $progress['total']) : 0;
                    $currentRating = (float) ($user->progress->skill_rating ?? 1000.00);
                    if ($accuracy >= 0.8) {
                        $newRating = $currentRating + 30;
                    } elseif ($accuracy >= 0.5) {
                        $newRating = $currentRating + 10;
                    } else {
                        $newRating = max(800, $currentRating - 20);
                    }
                    $user->progress->forceFill(['skill_rating' => $newRating])->save();
                    $user->refresh();
                }
            }
        } catch (\Throwable $e) {
            Log::warning("User XP/Rating update warning after QuizAttempt #{$attempt->id}: " . $e->getMessage());
        }

        // 3. Evaluate badges without risking the saved QuizAttempt
        $newBadges = [];
        if ($isCompleted) {
            try {
                $quiz = Quiz::find($progress['quiz_id']);
                if ($quiz) {
                    $newBadges = app(BadgeService::class)->evaluateQuizBadges($quiz, (int) Auth::id());
                }
            } catch (\Throwable $e) {
                Log::warning("Badge evaluation warning after QuizAttempt #{$attempt->id}: " . $e->getMessage());
            }
        }

        return [
            'attempt'    => $attempt,
            'new_badges' => $newBadges,
            'xp_payload' => $xpPayload,
        ];
    }

    protected function pickNextQuestion(array $progress): array
    {
        $pool = $progress['questions_pool'] ?? [];
        if (empty($pool)) {
            return [];
        }

        $askedLookup = array_flip($progress['asked_ids'] ?? []);
        $remaining = array_filter($pool, fn ($q) => !isset($askedLookup[$q['id']]));

        if (empty($remaining)) {
            return [];
        }

        $currentLevel = strtolower($progress['level'] ?? 'easy');
        $matchingLevel = array_filter($remaining, fn ($q) => ($q['difficulty'] ?? 'easy') === $currentLevel);

        $candidates = !empty($matchingLevel) ? array_values($matchingLevel) : array_values($remaining);
        return $candidates[array_rand($candidates)];
    }

    public function destroy(Quiz $quiz)
    {
        $user = Auth::user();
        abort_unless($this->canManageQuizzes($user), 403);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($quiz->class_id), 403);
        }

        $quiz->delete();
        $redirectRoute = $user->role === 'admin' ? 'admin.quizzes.index' : 'quiz.index';
        return redirect()->route($redirectRoute)->with('success', 'Quiz deleted successfully!');
    }
}