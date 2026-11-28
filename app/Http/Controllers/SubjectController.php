<?php
// FILE: app/Http/Controllers/SubjectController.php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\Module;
use App\Models\ModuleSection;
use App\Models\Quiz;
use App\Models\User;
use App\Services\GroqService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SubjectController extends Controller
{
    protected GroqService $groqService;

    public function __construct(GroqService $groqService)
    {
        $this->groqService = $groqService;
    }

    /**
     * Resolve a Classroom whether route model binding passed a Classroom instance or an ID.
     */
    protected function resolveClassroom(Classroom|int|string $classroom): Classroom
    {
        if ($classroom instanceof Classroom) {
            return $classroom;
        }

        return Classroom::findOrFail($classroom);
    }

    /**
     * Determine the active upload storage disk.
     */
    protected function primaryDisk(): string
    {
        return config('filesystems.default') === 'supabase' ? 'supabase' : 'public';
    }

    /**
     * Locate which storage disk currently holds a module file.
     */
    protected function resolveModuleDisk(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $primary = $this->primaryDisk();

        try {
            if (Storage::disk($primary)->fileExists($path)) {
                return $primary;
            }
        } catch (\Throwable $e) {
            Log::warning("Storage check failed on [{$primary}] for [{$path}]: " . $e->getMessage());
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

    /**
     * Ensure the authenticated user is allowed to access this classroom.
     */
    protected function authorizeClassroomAccess(Classroom $classroom, bool $teacherOnly = false): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        if ($user->role === 'admin') {
            return;
        }

        if ($user->isTeacher()) {
            abort_unless((int) $classroom->teacher_id === (int) $user->id, 403);
            return;
        }

        abort_if($teacherOnly, 403);
        abort_unless($user->joinedClasses()->where('classes.id', $classroom->id)->exists(), 403);
    }

    /**
     * Display all classes owned by the teacher or joined by the student.
     */
    public function index()
    {
        $user = Auth::user();

        if ($user->role === 'admin') {
            $ownedClasses = Classroom::withCount('students')
                ->with('teacher')
                ->latest()
                ->get();
            $joinedClasses = collect();
        } elseif ($user->isTeacher()) {
            $ownedClasses = $user->ownedClasses()
                ->withCount('students')
                ->with('teacher')
                ->latest()
                ->get();
            $joinedClasses = collect();
        } else {
            $ownedClasses = collect();
            $joinedClasses = $user->joinedClasses()
                ->withCount('students')
                ->with('teacher')
                ->latest()
                ->get();
        }

        return view('subjects.index', compact('ownedClasses', 'joinedClasses'));
    }

    /**
     * Display a specific classroom stream, materials, quizzes, and roster.
     */
    public function show(Classroom|int|string $classroom)
    {
        $classroom = $this->resolveClassroom($classroom);
        $this->authorizeClassroomAccess($classroom, false);

        $user = Auth::user();
        $isTeacherView = $user->isTeacher() || $user->role === 'admin';

        $classroom->load(['teacher', 'students']);

        // Quizzes in this classroom
        $quizzesQuery = Quiz::with('questions')
            ->withCount('questions')
            ->where('class_id', $classroom->id)
            ->latest();

        if (!$isTeacherView) {
            $quizzesQuery->whereNotNull('published_at');
        }

        $quizzes = $quizzesQuery->get();

        if (!$isTeacherView) {
            $quizzes = $quizzes
                ->filter(fn (Quiz $q) => $q->isPublished() && $q->isAssignedToStudent((int) $user->id))
                ->values();
        }

        // Modules / Learning Materials
        $modules = Module::where('class_id', $classroom->id)
            ->latest()
            ->get();

        // Optional Module Sections
        $moduleSections = Schema::hasTable('module_sections')
            ? ModuleSection::where('class_id', $classroom->id)->orderBy('id')->get()
            : collect();

        // Classroom Stream Announcements
        $announcements = collect();
        if (Schema::hasTable('announcements')) {
            $announcementRelations = ['user', 'module', 'quiz'];
            if (Schema::hasTable('assignments') && method_exists(Announcement::class, 'assignment')) {
                $announcementRelations[] = 'assignment';
            }

            $announcements = Announcement::with($announcementRelations)
                ->where('class_id', $classroom->id)
                ->latest()
                ->get();

            // Filter out draft quizzes or special exams not assigned to this student
            if (!$isTeacherView) {
                $announcements = $announcements->filter(function ($item) use ($user) {
                    if ($item->type === 'quiz' && $item->quiz) {
                        return $item->quiz->isPublished() && $item->quiz->isAssignedToStudent((int) $user->id);
                    }
                    return true;
                })->values();
            }
        }

        $students = $classroom->students;

        return view('subjects.show', compact(
            'classroom',
            'announcements',
            'modules',
            'moduleSections',
            'quizzes',
            'students'
        ));
    }

    /**
     * Store a new classroom stream post (text, document file, video, quiz, or assignment).
     */
    public function storeAnnouncement(Request $request, Classroom|int|string $classroom)
    {
        $classroom = $this->resolveClassroom($classroom);
        $this->authorizeClassroomAccess($classroom, true);

        $type = $request->input('type', 'text');

        // Automatically switch post type to 'video' if a video file is uploaded under the 'file' tab
        if ($type === 'file' && $request->hasFile('file')) {
            $uploadedExt  = strtolower($request->file('file')->getClientOriginalExtension());
            $uploadedMime = (string) $request->file('file')->getMimeType();
            if (
                in_array($uploadedExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'], true)
                || str_starts_with($uploadedMime, 'video/')
            ) {
                $type = 'video';
            }
        }

        $rules = [
            'type'              => 'required|in:text,file,video,quiz,assignment',
            'title'             => 'nullable|string|max:255',
            'content'           => 'nullable|string|max:5000',
            'module_section_id' => 'nullable|integer',
        ];

        if ($type === 'text') {
            $rules['content'] = 'required|string|max:5000';
        } elseif ($type === 'file') {
            $rules['title'] = 'required|string|max:255';
            $rules['file']  = 'required|file|mimes:pdf,doc,docx,txt,md,rtf,odt,ods,odp,ppt,pptx,xls,xlsx,csv|max:51200';
        } elseif ($type === 'video') {
            $rules['title']      = 'required|string|max:255';
            $rules['video_file'] = 'nullable|file|mimes:mp4,webm,ogg,mov,avi,mkv|max:51200';
            $rules['file']       = 'nullable|file|mimes:mp4,webm,ogg,mov,avi,mkv|max:51200';
            $rules['video_url']  = 'nullable|url|max:1000';
        } elseif ($type === 'quiz') {
            $rules['quiz_id'] = 'required|exists:quizzes,id';
        } elseif ($type === 'assignment') {
            $rules['title']   = 'required|string|max:255';
            $rules['content'] = 'required|string|max:5000';
            $rules['due_at']  = 'required|date';
            $rules['points']  = 'nullable|integer|min:1|max:5000';
            $rules['file']    = 'nullable|file|max:51200';
        }

        $validated = $request->validate($rules);

        if ($type === 'video' && !$request->hasFile('video_file') && !$request->hasFile('file') && empty(trim((string) $request->video_url))) {
            return back()->withErrors(['video_url' => 'Please upload a video file or paste a video link.'])->withInput();
        }

        $disk = $this->primaryDisk();
        $moduleSectionId = $request->filled('module_section_id') ? (int) $request->input('module_section_id') : null;

        try {
            DB::transaction(function () use ($request, $validated, $classroom, $type, $disk, $moduleSectionId) {
                $data = [
                    'class_id' => $classroom->id,
                    'user_id'  => Auth::id(),
                    'type'     => $type,
                    'title'    => $validated['title'] ?? null,
                    'content'  => $validated['content'] ?? null,
                ];

                if ($moduleSectionId && Schema::hasColumn('announcements', 'module_section_id')) {
                    $data['module_section_id'] = $moduleSectionId;
                }

                // 1. Document / Learning Material Upload
                if ($type === 'file' && $request->hasFile('file')) {
                    $doc = $request->file('file');
                    $path = $doc->store('modules', $disk);
                    if (!$path) {
                        throw new \RuntimeException('Storage returned an empty path.');
                    }
                    $ext = strtolower($doc->getClientOriginalExtension() ?: 'pdf');

                    $moduleAttrs = [
                        'class_id'  => $classroom->id,
                        'title'     => $validated['title'],
                        'file_name' => $doc->getClientOriginalName(),
                        'file_path' => $path,
                        'file_type' => $ext,
                        'file_size' => $doc->getSize(),
                    ];
                    if ($moduleSectionId && Schema::hasColumn('modules', 'module_section_id')) {
                        $moduleAttrs['module_section_id'] = $moduleSectionId;
                    }

                    $module = Module::create($moduleAttrs);

                    $data['file_path'] = $path;
                    $data['file_name'] = $doc->getClientOriginalName();
                    $data['file_type'] = $ext;
                    $data['file_size'] = $doc->getSize();
                    $data['module_id'] = $module->id;
                }

                // 2. Video File Upload or External Video Link
                if ($type === 'video') {
                    $video = $request->file('video_file') ?? $request->file('file');
                    if ($video) {
                        $path = $video->store('modules', $disk);
                        if (!$path) {
                            throw new \RuntimeException('Storage returned an empty path.');
                        }
                        $ext = strtolower($video->getClientOriginalExtension() ?: 'mp4');

                        $moduleAttrs = [
                            'class_id'  => $classroom->id,
                            'title'     => $validated['title'],
                            'file_name' => $video->getClientOriginalName(),
                            'file_path' => $path,
                            'file_type' => $ext,
                            'file_size' => $video->getSize(),
                        ];
                        if ($moduleSectionId && Schema::hasColumn('modules', 'module_section_id')) {
                            $moduleAttrs['module_section_id'] = $moduleSectionId;
                        }

                        $module = Module::create($moduleAttrs);

                        $data['file_path'] = $path;
                        $data['file_name'] = $video->getClientOriginalName();
                        $data['file_type'] = $ext;
                        $data['file_size'] = $video->getSize();
                        $data['module_id'] = $module->id;
                    } else {
                        $data['video_url'] = trim((string) $request->video_url);
                    }
                }

                // 3. Shared Quiz Post
                if ($type === 'quiz') {
                    $quiz = Quiz::where('class_id', $classroom->id)->findOrFail($validated['quiz_id']);
                    $data['quiz_id'] = $quiz->id;
                    $data['title']   = $validated['title'] ?: $quiz->title;
                }

                // 4. Assignment Post
                if ($type === 'assignment') {
                    $attachmentPath = null;
                    $attachmentName = null;

                    if ($request->hasFile('file')) {
                        $att = $request->file('file');
                        $attachmentPath = $att->store('assignments', $disk);
                        $attachmentName = $att->getClientOriginalName();
                        $data['file_path'] = $attachmentPath;
                        $data['file_name'] = $attachmentName;
                    }

                    if (Schema::hasColumn('announcements', 'due_at')) {
                        $data['due_at'] = $validated['due_at'];
                    }
                    if (Schema::hasColumn('announcements', 'points')) {
                        $data['points'] = $validated['points'] ?? 100;
                    }

                    if (class_exists(Assignment::class) && Schema::hasTable('assignments')) {
                        $assignment = Assignment::create([
                            'class_id'        => $classroom->id,
                            'teacher_id'      => Auth::id(),
                            'title'           => $validated['title'],
                            'description'     => $validated['content'],
                            'due_at'          => $validated['due_at'],
                            'points'          => $validated['points'] ?? 100,
                            'attachment_path' => $attachmentPath,
                            'attachment_name' => $attachmentName,
                        ]);

                        if (Schema::hasColumn('announcements', 'assignment_id')) {
                            $data['assignment_id'] = $assignment->id;
                        }
                    }
                }

                // Filter attributes to only columns existing on `announcements`
                $filteredData = [];
                foreach ($data as $column => $value) {
                    if (Schema::hasColumn('announcements', $column)) {
                        $filteredData[$column] = $value;
                    }
                }

                Announcement::create($filteredData);
            });
        } catch (\Throwable $e) {
            Log::error('Failed to publish classroom announcement: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Could not post to stream: ' . $e->getMessage());
        }

        return back()->with('success', 'Posted to classroom stream!');
    }

    /**
     * Delete an announcement from the classroom stream.
     */
    public function destroyAnnouncement(Classroom|int|string $classroom, Announcement $announcement)
    {
        $classroom = $this->resolveClassroom($classroom);
        $this->authorizeClassroomAccess($classroom, true);

        abort_unless((int) $announcement->class_id === (int) $classroom->id, 404);

        if ($announcement->file_path) {
            $disk = $this->resolveModuleDisk($announcement->file_path);
            if ($disk) {
                try {
                    Storage::disk($disk)->delete($announcement->file_path);
                } catch (\Throwable $e) {
                    Log::warning('Could not delete announcement file: ' . $e->getMessage());
                }
            }
        }

        if ($announcement->module_id) {
            Module::where('id', $announcement->module_id)->delete();
        }

        $announcement->delete();

        return back()->with('success', 'Post removed from classroom stream.');
    }

    /**
     * Create a topic/module section in the classroom.
     */
    public function storeModuleSection(Request $request, Classroom|int|string $classroom)
    {
        $classroom = $this->resolveClassroom($classroom);
        $this->authorizeClassroomAccess($classroom, true);

        $request->validate([
            'title' => 'required|string|max:255',
        ]);

        if (Schema::hasTable('module_sections')) {
            ModuleSection::create([
                'class_id' => $classroom->id,
                'title'    => trim($request->title),
            ]);
        }

        return back()->with('success', 'Module section created.');
    }

    /**
     * Download or stream an uploaded module/material file.
     */
    public function downloadModule(Module $module)
    {
        $classroom = Classroom::findOrFail($module->class_id);
        $this->authorizeClassroomAccess($classroom, false);

        $disk = $this->resolveModuleDisk($module->file_path);
        abort_unless($disk !== null, 404, 'File not found on storage.');

        return Storage::disk($disk)->download($module->file_path, $module->file_name ?: basename($module->file_path));
    }

    /**
     * Preview an uploaded module/material inline in the browser.
     */
    public function viewModule(Module $module)
    {
        $classroom = Classroom::findOrFail($module->class_id);
        $this->authorizeClassroomAccess($classroom, false);

        $disk = $this->resolveModuleDisk($module->file_path);
        abort_unless($disk !== null, 404, 'File not found on storage.');

        $mime = Storage::disk($disk)->mimeType($module->file_path) ?: 'application/octet-stream';
        $content = Storage::disk($disk)->get($module->file_path);

        return response($content, 200, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'inline; filename="' . ($module->file_name ?: basename($module->file_path)) . '"',
        ]);
    }

    /**
     * Delete a module/material from the classroom.
     */
    public function destroyModule(Module $module)
    {
        $classroom = Classroom::findOrFail($module->class_id);
        $this->authorizeClassroomAccess($classroom, true);

        $disk = $this->resolveModuleDisk($module->file_path);
        if ($disk) {
            try {
                Storage::disk($disk)->delete($module->file_path);
            } catch (\Throwable $e) {
                Log::warning('Failed deleting module file from storage: ' . $e->getMessage());
            }
        }

        if (Schema::hasTable('announcements') && Schema::hasColumn('announcements', 'module_id')) {
            Announcement::where('module_id', $module->id)->delete();
        }

        $module->delete();

        return back()->with('success', 'Material deleted successfully.');
    }

    /**
     * Student AI Study Buddy: ask Groq AI a question about an uploaded class module.
     */
    public function askModuleAi(Request $request, Module $module)
    {
        $classroom = Classroom::findOrFail($module->class_id);
        $this->authorizeClassroomAccess($classroom, false);

        $request->validate([
            'prompt'  => 'required|string|max:1500',
            'history' => 'nullable|array',
        ]);

        $disk = $this->resolveModuleDisk($module->file_path);
        abort_unless($disk !== null, 404, 'Module file could not be located.');

        $tempFile = null;

        try {
            if ($disk === 'public') {
                $localPath = Storage::disk('public')->path($module->file_path);
            } else {
                $ext = strtolower($module->file_type ?: pathinfo((string) $module->file_name, PATHINFO_EXTENSION) ?: 'pdf');
                $tempBase = tempnam(sys_get_temp_dir(), 'bb_mod_');
                $tempFile = $tempBase . '.' . $ext;
                @unlink($tempBase);
                file_put_contents($tempFile, Storage::disk($disk)->get($module->file_path));
                $localPath = $tempFile;
            }

            $reply = $this->groqService->askQuestionAboutPdf(
                $localPath,
                $module->title,
                $request->input('prompt'),
                (array) $request->input('history', [])
            );

            return response()->json([
                'success' => true,
                'reply'   => $reply,
            ]);
        } catch (\Throwable $e) {
            Log::error('Module AI Tutor Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 422);
        } finally {
            if ($tempFile && file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    /**
     * Allow a student to submit an assignment attached to an announcement.
     */
    public function submitAssignment(Request $request, Classroom|int|string $classroom, Announcement $announcement)
    {
        $classroom = $this->resolveClassroom($classroom);
        $this->authorizeClassroomAccess($classroom, false);

        $request->validate([
            'answer_text' => 'nullable|string|max:5000',
            'file'        => 'nullable|file|max:51200',
        ]);

        if (!$request->filled('answer_text') && !$request->hasFile('file')) {
            return back()->with('error', 'Please enter an answer or attach a file before submitting.');
        }

        if (class_exists(AssignmentSubmission::class) && Schema::hasTable('assignment_submissions')) {
            $disk = $this->primaryDisk();
            $filePath = null;
            $fileName = null;

            if ($request->hasFile('file')) {
                $uploaded = $request->file('file');
                $filePath = $uploaded->store('assignment_submissions', $disk);
                $fileName = $uploaded->getClientOriginalName();
            }

            AssignmentSubmission::updateOrCreate(
                [
                    'announcement_id' => $announcement->id,
                    'student_id'      => Auth::id(),
                ],
                [
                    'assignment_id' => $announcement->assignment_id ?? null,
                    'answer_text'   => $request->input('answer_text'),
                    'file_path'     => $filePath,
                    'file_name'     => $fileName,
                    'submitted_at'  => now(),
                ]
            );
        }

        return back()->with('success', 'Assignment submitted successfully!');
    }

    /**
     * Remove a student from the classroom roster (Teacher/Admin only).
     */
    public function removeStudent(Classroom|int|string $classroom, User $student)
    {
        $classroom = $this->resolveClassroom($classroom);
        $this->authorizeClassroomAccess($classroom, true);

        $classroom->students()->detach($student->id);

        return back()->with('success', "{$student->name} has been removed from {$classroom->name}.");
    }
}