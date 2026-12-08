<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\Module;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SubjectController extends Controller
{
    protected function activeDisk(): string
    {
        if (config('filesystems.default') === 'supabase' || filled(config('filesystems.disks.supabase.key'))) {
            return 'supabase';
        }

        if (app()->environment('production')) {
            throw new \RuntimeException('SUPABASE_S3_KEY is not configured in Render Environment Variables.');
        }

        return 'public';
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

    protected function supabasePublicUrl(string $path): ?string
    {
        $endpoint = rtrim((string) config('filesystems.disks.supabase.endpoint'), '/');
        $bucket   = trim((string) config('filesystems.disks.supabase.bucket'), '/');

        if ($endpoint === '' || $bucket === '') {
            return null;
        }

        $publicBase = preg_replace('#/storage/v1/s3$#', '/storage/v1/object/public', $endpoint);
        return $publicBase . '/' . $bucket . '/' . ltrim($path, '/');
    }

    protected function detectMimeType(string $ext): string
    {
        return match (strtolower($ext)) {
            'pdf'                  => 'application/pdf',
            'doc'                  => 'application/msword',
            'docx'                 => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'ppt'                  => 'application/vnd.ms-powerpoint',
            'pptx'                 => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'xls'                  => 'application/vnd.ms-excel',
            'xlsx'                 => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'rtf'                  => 'application/rtf',
            'odt'                  => 'application/vnd.oasis.opendocument.text',
            'ods'                  => 'application/vnd.oasis.opendocument.spreadsheet',
            'odp'                  => 'application/vnd.oasis.opendocument.presentation',
            'txt', 'md', 'log'     => 'text/plain; charset=UTF-8',
            'html', 'htm'          => 'text/plain; charset=UTF-8',
            'csv'                  => 'text/csv; charset=UTF-8',
            'json'                 => 'application/json; charset=UTF-8',
            'xml'                  => 'application/xml; charset=UTF-8',
            'png'                  => 'image/png',
            'jpg', 'jpeg'          => 'image/jpeg',
            'gif'                  => 'image/gif',
            'webp'                 => 'image/webp',
            'svg'                  => 'image/svg+xml',
            'bmp'                  => 'image/bmp',
            'avif'                 => 'image/avif',
            'heic', 'heif'         => 'image/heic',
            'ico'                  => 'image/x-icon',
            'tif', 'tiff'          => 'image/tiff',
            'mp3'                  => 'audio/mpeg',
            'wav'                  => 'audio/wav',
            'm4a'                  => 'audio/mp4',
            'ogg', 'oga'           => 'audio/ogg',
            'aac'                  => 'audio/aac',
            'flac'                 => 'audio/flac',
            'opus'                 => 'audio/opus',
            'wma'                  => 'audio/x-ms-wma',
            '3gp'                  => 'audio/3gpp',
            'mp4'                  => 'video/mp4',
            'webm'                 => 'video/webm',
            'mov'                  => 'video/quicktime',
            'avi'                  => 'video/x-msvideo',
            'mkv'                  => 'video/x-matroska',
            'm4v'                  => 'video/x-m4v',
            'wmv'                  => 'video/x-ms-wmv',
            'mpeg', 'mpg'          => 'video/mpeg',
            'zip'                  => 'application/zip',
            'rar'                  => 'application/vnd.rar',
            '7z'                   => 'application/x-7z-compressed',
            default                => 'application/octet-stream',
        };
    }

    protected function collectUploadedFiles(Request $request): array
    {
        $uploaded = [];

        if ($request->hasFile('files')) {
            foreach ((array) $request->file('files') as $file) {
                if ($file && $file->isValid()) {
                    $uploaded[] = $file;
                }
            }
        }

        if ($request->hasFile('file')) {
            $single = $request->file('file');
            if ($single && $single->isValid()) {
                $uploaded[] = $single;
            }
        }

        return $uploaded;
    }

    public function index()
    {
        $user = Auth::user();
        $hasPivotStatus = Schema::hasTable('class_student') && Schema::hasColumn('class_student', 'status');

        if ($user->role === 'admin') {
            $query = Classroom::latest();
            $hasPivotStatus
                ? $query->withCount(['approvedStudents as students_count', 'pendingStudents as pending_students_count'])
                : $query->withCount('students');
            $classes = $query->get();
        } elseif ($user->isTeacher()) {
            $query = Classroom::where('teacher_id', $user->id)->latest();
            $hasPivotStatus
                ? $query->withCount(['approvedStudents as students_count', 'pendingStudents as pending_students_count'])
                : $query->withCount('students');
            $classes = $query->get();
        } else {
            $query = $user->joinedClasses()->latest();
            $hasPivotStatus
                ? $query->withCount(['approvedStudents as students_count'])
                : $query->withCount('students');
            $classes = $query->get();
        }

        return view('subjects.index', compact('classes'));
    }

    public function show(Classroom $classroom)
    {
        $user = Auth::user();

        if ($user->isTeacher() && $classroom->teacher_id !== $user->id) {
            abort(403);
        }

        if ($user->isStudent()) {
            $membership = $user->joinedClasses()->where('classes.id', $classroom->id)->first();
            if (!$membership) {
                abort(403);
            }
            if (($membership->pivot->status ?? 'approved') === 'pending') {
                return redirect()->route('dashboard')
                    ->with('error', "Your enrollment in {$classroom->name} is pending teacher section approval.");
            }
        }

        $relations = [
            'teacher',
            'students',
            'modules',
            'announcements.teacher',
        ];

        if (Schema::hasColumn('announcements', 'quiz_id')) {
            $relations[] = 'announcements.quiz.questions';
        }
        if (Schema::hasColumn('announcements', 'module_id')) {
            $relations[] = 'announcements.module';
        }
        if (Schema::hasTable('assignment_submissions')) {
            $relations[] = 'announcements.submissions.student';
        }

        if ($user->isStudent()) {
            $relations['quizzes'] = fn ($q) => $q->whereNotNull('published_at')->with('questions')->latest();
            $classroom->load($relations);

            $visibleQuizzes = $classroom->quizzes->filter(function ($q) use ($user) {
                if (!$q->isPublished()) {
                    return false;
                }
                $config = is_array($q->config) ? $q->config : [];
                $rawTargets = $config['target_student_ids'] ?? null;

                if (is_string($rawTargets)) {
                    $rawTargets = json_decode($rawTargets, true);
                }

                if (is_array($rawTargets) && !empty($rawTargets)) {
                    $targets = array_values(array_unique(array_filter(
                        array_map('intval', $rawTargets),
                        fn ($id) => $id > 0
                    )));

                    if (!empty($targets)) {
                        return in_array((int) $user->id, $targets, true);
                    }
                }

                return true;
            })->values();

            $classroom->setRelation('quizzes', $visibleQuizzes);

            $visibleAnnouncements = $classroom->announcements->filter(function ($ann) use ($user) {
                if (($ann->type ?? '') === 'quiz' && $ann->quiz) {
                    $config = is_array($ann->quiz->config) ? $ann->quiz->config : [];
                    $rawTargets = $config['target_student_ids'] ?? null;

                    if (is_string($rawTargets)) {
                        $rawTargets = json_decode($rawTargets, true);
                    }

                    if (is_array($rawTargets) && !empty($rawTargets)) {
                        $targets = array_values(array_unique(array_filter(
                            array_map('intval', $rawTargets),
                            fn ($id) => $id > 0
                        )));

                        if (!empty($targets)) {
                            return in_array((int) $user->id, $targets, true);
                        }
                    }
                }

                return true;
            })->values();

            $classroom->setRelation('announcements', $visibleAnnouncements);
        } else {
            $relations[] = 'quizzes.questions';
            $classroom->load($relations);
        }

        $assignmentMetrics = class_exists(AssignmentController::class)
            && method_exists(AssignmentController::class, 'buildPerformanceMetrics')
            ? AssignmentController::buildPerformanceMetrics($user, $classroom->id)
            : [];

        return view('subjects.show', compact('classroom', 'assignmentMetrics'));
    }

    public function storeAnnouncement(Request $request, Classroom $classroom)
    {
        $user = Auth::user();
        abort_unless(($user->isTeacher() && $classroom->teacher_id === $user->id) || $user->role === 'admin', 403);

        $type = $request->input('type', 'text');

        $rules = [
            'type'              => 'required|in:text,file,video,quiz,assignment',
            'title'             => 'nullable|string|max:255',
            'content'           => 'nullable|string|max:5000',
            'module_section_id' => 'nullable|integer',
            'file'              => 'nullable|file|max:51200',
            'files'             => 'nullable|array|max:20',
            'files.*'           => 'file|max:51200',
        ];

        if ($type === 'text') {
            $rules['content'] = 'required|string|max:5000';
        } elseif ($type === 'file') {
            $rules['title']   = 'required|string|max:255';
            $rules['files.*'] = 'file|mimes:pdf,doc,docx,txt,md,rtf,odt,ods,odp,ppt,pptx,xls,xlsx,csv,jpg,jpeg,png,webp,gif,bmp,svg,avif,mp3,wav,m4a,ogg|max:51200';
            $rules['file']    = 'nullable|file|mimes:pdf,doc,docx,txt,md,rtf,odt,ods,odp,ppt,pptx,xls,xlsx,csv,jpg,jpeg,png,webp,gif,bmp,svg,avif,mp3,wav,m4a,ogg|max:51200';
        } elseif ($type === 'video') {
            $rules['title']      = 'required|string|max:255';
            $rules['video_file'] = 'nullable|file|mimes:mp4,webm,ogg,mov,avi,mkv,m4v|max:51200';
            $rules['video_url']  = 'nullable|url|max:1000';
        } elseif ($type === 'quiz') {
            $rules['quiz_id'] = 'required|exists:quizzes,id';
        } elseif ($type === 'assignment') {
            $rules['title']        = 'required|string|max:255';
            $rules['content']      = 'required|string|max:5000';
            $rules['due_at']       = 'required|date';
            $rules['points']       = 'nullable|integer|min:1|max:5000';
            $rules['max_attempts'] = 'nullable|integer|min:1|max:20';
        }

        $validated = $request->validate($rules);

        $uploadedFiles = $this->collectUploadedFiles($request);

        if ($type === 'file' && empty($uploadedFiles)) {
            return back()->withErrors(['files' => 'Please add at least one file for this learning material.'])->withInput();
        }

        if ($type === 'video' && !$request->hasFile('video_file') && empty(trim((string) $request->video_url))) {
            return back()->withErrors(['video_url' => 'Please upload a video file or paste a video link.'])->withInput();
        }

        $disk = $this->activeDisk();
        $moduleSectionId = $request->filled('module_section_id') ? (int) $request->input('module_section_id') : null;

        $data = [
            'class_id'   => $classroom->id,
            'teacher_id' => $user->id,
            'type'       => $type,
            'title'      => $validated['title'] ?? null,
            'content'    => trim((string) ($validated['content'] ?? '')),
        ];

        if ($moduleSectionId && Schema::hasColumn('announcements', 'module_section_id')) {
            $data['module_section_id'] = $moduleSectionId;
        }

        $storedAttachments = [];

        try {
            if (in_array($type, ['text', 'file', 'assignment'], true) && !empty($uploadedFiles)) {
                $folder = $type === 'assignment' ? 'assignments' : 'modules';
                $totalFiles = count($uploadedFiles);

                foreach ($uploadedFiles as $idx => $file) {
                    $path = $file->store($folder, $disk);
                    if (!$path) {
                        throw new \RuntimeException('Storage returned an empty path.');
                    }

                    $ext = strtolower($file->getClientOriginalExtension() ?: 'file');
                    $origName = $file->getClientOriginalName();
                    $size = (int) $file->getSize();
                    $moduleId = null;

                    if ($type === 'file') {
                        $modTitle = $totalFiles > 1
                            ? trim((string) $validated['title']) . ' — ' . pathinfo($origName, PATHINFO_FILENAME)
                            : trim((string) $validated['title']);

                        $moduleAttrs = [
                            'class_id'  => $classroom->id,
                            'title'     => $modTitle,
                            'file_name' => $origName,
                            'file_path' => $path,
                            'file_type' => $ext,
                            'file_size' => $size,
                        ];
                        if ($moduleSectionId && Schema::hasColumn('modules', 'module_section_id')) {
                            $moduleAttrs['module_section_id'] = $moduleSectionId;
                        }

                        $module = Module::create($moduleAttrs);
                        $moduleId = $module->id;
                    }

                    $storedAttachments[] = [
                        'path'      => $path,
                        'name'      => $origName,
                        'type'      => $ext,
                        'size'      => $size,
                        'module_id' => $moduleId,
                    ];
                }

                $first = $storedAttachments[0];
                $data['file_path'] = $first['path'];
                $data['file_name'] = $first['name'];
                $data['file_type'] = $first['type'];
                $data['file_size'] = $first['size'];
                if (!empty($first['module_id'])) {
                    $data['module_id'] = $first['module_id'];
                }
            }

            if ($type === 'video') {
                if ($request->hasFile('video_file')) {
                    $video = $request->file('video_file');
                    $path  = $video->store('modules', $disk);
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

            if ($type === 'quiz') {
                $quiz = Quiz::where('class_id', $classroom->id)->findOrFail($validated['quiz_id']);
                if (!$quiz->isPublished()) {
                    $quiz->update(['published_at' => now()]);
                }
                $data['quiz_id'] = $quiz->id;
                if (empty($data['title'])) {
                    $data['title'] = $quiz->title;
                }
            }

            if ($type === 'assignment') {
                $data['due_at'] = $validated['due_at'];
                $data['points'] = $validated['points'] ?? 100;
                if (Schema::hasColumn('announcements', 'max_attempts')) {
                    $data['max_attempts'] = max(1, (int) ($validated['max_attempts'] ?? 3));
                }
            }

            if (!empty($storedAttachments) && Schema::hasColumn('announcements', 'attachments')) {
                $data['attachments'] = $storedAttachments;
            }
        } catch (\Throwable $e) {
            $reason = $e->getPrevious()?->getMessage() ?? $e->getMessage();
            Log::error("Announcement upload failed on [{$disk}]: " . $reason, ['exception' => $e]);

            return back()
                ->withErrors(['files' => 'Upload failed (' . $disk . '): ' . $reason])
                ->withInput();
        }

        Announcement::create($data);

        $fileCount = count($storedAttachments);
        $messages = [
            'text'       => $fileCount > 1 ? "Announcement with {$fileCount} files posted to class!" : 'Announcement posted to class!',
            'file'       => $fileCount > 1 ? "{$fileCount} learning materials posted to class!" : 'Document material posted to class!',
            'video'      => 'Video lesson posted to class!',
            'quiz'       => 'Quiz quest posted to class!',
            'assignment' => 'Assignment posted and added to student Assignment tabs!',
        ];

        return back()->with('success', $messages[$type] ?? 'Posted to class!');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement)
    {
        $user = Auth::user();
        abort_unless(
            $user && (($user->isTeacher() && ($announcement->teacher_id === $user->id || $user->ownedClasses->contains($announcement->class_id))) || $user->role === 'admin'),
            403
        );

        $type = strtolower((string) ($announcement->type ?? 'text'));

        $rules = [
            'title'                => in_array($type, ['file', 'assignment', 'video'], true) ? 'required|string|max:255' : 'nullable|string|max:255',
            'content'              => 'required|string|max:5000',
            'remove_attachments'   => 'nullable|array',
            'remove_attachments.*' => 'string',
            'file'                 => 'nullable|file|max:51200',
            'files'                => 'nullable|array|max:20',
            'files.*'              => 'file|max:51200',
        ];

        if ($type === 'file') {
            $rules['files.*'] = 'file|mimes:pdf,doc,docx,txt,md,rtf,odt,ods,odp,ppt,pptx,xls,xlsx,csv,jpg,jpeg,png,webp,gif,bmp,svg,avif,mp3,wav,m4a,ogg|max:51200';
            $rules['file']    = 'nullable|file|mimes:pdf,doc,docx,txt,md,rtf,odt,ods,odp,ppt,pptx,xls,xlsx,csv,jpg,jpeg,png,webp,gif,bmp,svg,avif,mp3,wav,m4a,ogg|max:51200';
        } elseif ($type === 'video') {
            $rules['video_url']  = 'nullable|url|max:1000';
            $rules['video_file'] = 'nullable|file|mimes:mp4,webm,ogg,mov,avi,mkv,m4v|max:51200';
        } elseif ($type === 'assignment') {
            $rules['due_at']       = 'required|date';
            $rules['points']       = 'nullable|integer|min:1|max:5000';
            $rules['max_attempts'] = 'nullable|integer|min:1|max:20';
        }

        $validated = $request->validate($rules);

        $removePaths = array_map('strval', (array) ($validated['remove_attachments'] ?? []));
        $existingFiles = $announcement->all_files;
        $keptFiles = [];

        foreach ($existingFiles as $item) {
            $itemPath = (string) ($item['path'] ?? '');
            if ($itemPath !== '' && in_array($itemPath, $removePaths, true)) {
                if (!empty($item['module_id'])) {
                    $module = Module::find($item['module_id']);
                    if ($module) {
                        $modDisk = $this->resolveDiskForPath($module->file_path);
                        if ($modDisk) {
                            try {
                                Storage::disk($modDisk)->delete($module->file_path);
                            } catch (\Throwable $e) {
                                Log::warning("Failed deleting removed module file [{$module->file_path}]: " . $e->getMessage());
                            }
                        }
                        $module->delete();
                        continue;
                    }
                }

                $attDisk = $this->resolveDiskForPath($itemPath);
                if ($attDisk) {
                    try {
                        Storage::disk($attDisk)->delete($itemPath);
                    } catch (\Throwable $e) {
                        Log::warning("Failed deleting removed attachment [{$itemPath}]: " . $e->getMessage());
                    }
                }
                continue;
            }

            $keptFiles[] = $item;
        }

        $disk = $this->activeDisk();
        $newUploaded = $this->collectUploadedFiles($request);

        try {
            if (!empty($newUploaded)) {
                $folder = $type === 'assignment' ? 'assignments' : 'modules';

                foreach ($newUploaded as $file) {
                    $path = $file->store($folder, $disk);
                    if (!$path) {
                        throw new \RuntimeException('Storage returned an empty path.');
                    }

                    $ext = strtolower($file->getClientOriginalExtension() ?: 'file');
                    $origName = $file->getClientOriginalName();
                    $size = (int) $file->getSize();
                    $moduleId = null;

                    if ($type === 'file') {
                        $modTitle = filled($validated['title'] ?? null)
                            ? trim((string) $validated['title']) . ' — ' . pathinfo($origName, PATHINFO_FILENAME)
                            : pathinfo($origName, PATHINFO_FILENAME);

                        $moduleAttrs = [
                            'class_id'  => $announcement->class_id,
                            'title'     => $modTitle,
                            'file_name' => $origName,
                            'file_path' => $path,
                            'file_type' => $ext,
                            'file_size' => $size,
                        ];
                        if (!empty($announcement->module_section_id) && Schema::hasColumn('modules', 'module_section_id')) {
                            $moduleAttrs['module_section_id'] = $announcement->module_section_id;
                        }

                        $module = Module::create($moduleAttrs);
                        $moduleId = $module->id;
                    }

                    $keptFiles[] = [
                        'path'      => $path,
                        'name'      => $origName,
                        'type'      => $ext,
                        'size'      => $size,
                        'module_id' => $moduleId,
                    ];
                }
            }

            if ($type === 'video' && $request->hasFile('video_file') && $request->file('video_file')->isValid()) {
                $video = $request->file('video_file');
                $vPath = $video->store('modules', $disk);
                if (!$vPath) {
                    throw new \RuntimeException('Storage returned an empty path.');
                }
                $vExt = strtolower($video->getClientOriginalExtension() ?: 'mp4');

                foreach ($keptFiles as $oldItem) {
                    if (!empty($oldItem['module_id']) && ($oldMod = Module::find($oldItem['module_id']))) {
                        $oldDisk = $this->resolveDiskForPath($oldMod->file_path);
                        if ($oldDisk) {
                            Storage::disk($oldDisk)->delete($oldMod->file_path);
                        }
                        $oldMod->delete();
                    } elseif (!empty($oldItem['path']) && ($oldDisk = $this->resolveDiskForPath($oldItem['path']))) {
                        Storage::disk($oldDisk)->delete($oldItem['path']);
                    }
                }

                $moduleAttrs = [
                    'class_id'  => $announcement->class_id,
                    'title'     => trim((string) ($validated['title'] ?? $announcement->title)),
                    'file_name' => $video->getClientOriginalName(),
                    'file_path' => $vPath,
                    'file_type' => $vExt,
                    'file_size' => $video->getSize(),
                ];
                if (!empty($announcement->module_section_id) && Schema::hasColumn('modules', 'module_section_id')) {
                    $moduleAttrs['module_section_id'] = $announcement->module_section_id;
                }
                $module = Module::create($moduleAttrs);

                $keptFiles = [[
                    'path'      => $vPath,
                    'name'      => $video->getClientOriginalName(),
                    'type'      => $vExt,
                    'size'      => (int) $video->getSize(),
                    'module_id' => $module->id,
                ]];
            }
        } catch (\Throwable $e) {
            $reason = $e->getPrevious()?->getMessage() ?? $e->getMessage();
            Log::error("Announcement update failed on [{$disk}]: " . $reason, ['exception' => $e]);

            return back()
                ->withErrors(['files' => 'Update failed (' . $disk . '): ' . $reason])
                ->withInput();
        }

        if ($type === 'file' && count($keptFiles) === 1 && !empty($keptFiles[0]['module_id']) && filled($validated['title'] ?? null)) {
            $linkedModule = Module::find($keptFiles[0]['module_id']);
            if ($linkedModule) {
                $linkedModule->update(['title' => trim((string) $validated['title'])]);
            }
        }

        $first = $keptFiles[0] ?? null;

        $updateData = [
            'title'     => filled($validated['title'] ?? null) ? trim((string) $validated['title']) : null,
            'content'   => trim((string) $validated['content']),
            'file_path' => $first['path'] ?? null,
            'file_name' => $first['name'] ?? null,
            'file_type' => $first['type'] ?? null,
            'file_size' => $first['size'] ?? null,
        ];

        if (Schema::hasColumn('announcements', 'module_id')) {
            $updateData['module_id'] = $first['module_id'] ?? null;
        }

        if ($type === 'video') {
            $updateData['video_url'] = filled($validated['video_url'] ?? null)
                ? trim((string) $validated['video_url'])
                : null;
        }

        if ($type === 'assignment') {
            $updateData['due_at'] = $validated['due_at'];
            $updateData['points'] = $validated['points'] ?? ($announcement->points ?? 100);
            if (Schema::hasColumn('announcements', 'max_attempts')) {
                $updateData['max_attempts'] = max(1, (int) ($validated['max_attempts'] ?? $announcement->max_attempts ?? 3));
            }
        }

        if (Schema::hasColumn('announcements', 'attachments')) {
            $updateData['attachments'] = $keptFiles;
        }

        $announcement->update($updateData);

        return redirect()
            ->route('subjects.show', ['classroom' => $announcement->class_id, 'tab' => 'stream'])
            ->with('success', '✅ Post updated successfully!');
    }

    public function viewAttachment(Request $request, Announcement $announcement)
    {
        $this->authorizeAnnouncementAccess($announcement);

        $files = $announcement->all_files;
        $index = max(0, (int) $request->query('file', 0));
        $target = $files[$index] ?? $files[0] ?? null;

        abort_unless($target && !empty($target['path']), 404);

        return $this->streamFileInline($target['path'], $target['name'] ?? 'attachment', $target['type'] ?? null);
    }

    public function downloadAttachment(Request $request, Announcement $announcement)
    {
        $this->authorizeAnnouncementAccess($announcement);

        $files = $announcement->all_files;
        $index = max(0, (int) $request->query('file', 0));
        $target = $files[$index] ?? $files[0] ?? null;

        abort_unless($target && !empty($target['path']), 404);

        $disk = $this->resolveDiskForPath($target['path']);
        abort_unless($disk, 404);

        return Storage::disk($disk)->download($target['path'], $target['name'] ?? 'attachment');
    }

    /**
     * View a student assignment submission file inline in the browser without downloading.
     */
    public function viewSubmission(Request $request, AssignmentSubmission $submission)
    {
        $this->authorizeSubmissionAccess($submission);

        $files = $this->normalizeSubmissionFiles($submission);
        $index = max(0, (int) $request->query('file', 0));
        $target = $files[$index] ?? $files[0] ?? null;

        abort_unless($target && !empty($target['path']), 404);

        return $this->streamFileInline($target['path'], $target['name'] ?? 'submission', $target['type'] ?? null);
    }

    /**
     * Download a student assignment submission file.
     */
    public function downloadSubmission(Request $request, AssignmentSubmission $submission)
    {
        $this->authorizeSubmissionAccess($submission);

        $files = $this->normalizeSubmissionFiles($submission);
        $index = max(0, (int) $request->query('file', 0));
        $target = $files[$index] ?? $files[0] ?? null;

        abort_unless($target && !empty($target['path']), 404);

        $disk = $this->resolveDiskForPath($target['path']);
        abort_unless($disk, 404);

        return Storage::disk($disk)->download($target['path'], $target['name'] ?? 'submission');
    }

    protected function streamFileInline(string $path, string $fileName, ?string $rawType = null)
    {
        $disk = $this->resolveDiskForPath($path);
        abort_unless($disk, 404);

        $ext = strtolower($rawType ?: pathinfo($fileName, PATHINFO_EXTENSION));
        $isVideo = in_array($ext, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', 'm4v', 'wmv', 'mpeg', 'mpg'], true);
        $isAudio = in_array($ext, ['mp3', 'wav', 'm4a', 'oga', 'aac', 'flac', 'opus', 'wma', '3gp'], true);
        $isOffice = in_array($ext, ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'rtf', 'odt', 'ods', 'odp'], true);

        if ($disk === 'supabase' && ($publicUrl = $this->supabasePublicUrl($path))) {
            // Redirect audio & video to direct public storage URL so browsers can stream via HTTP Range requests
            if ($isVideo || $isAudio) {
                return redirect()->away($publicUrl);
            }
            if ($isOffice) {
                return redirect()->away('https://docs.google.com/gview?url=' . urlencode($publicUrl) . '&embedded=true');
            }
        }

        // On local public disk, use BinaryFileResponse for audio/video to support HTTP Range scrubbing without high RAM usage
        if ($disk === 'public' && ($isVideo || $isAudio)) {
            $localFullPath = Storage::disk('public')->path($path);
            if (is_file($localFullPath)) {
                return response()->file($localFullPath, [
                    'Content-Type'           => $this->detectMimeType($ext),
                    'Content-Disposition'    => 'inline; filename="' . addslashes($fileName) . '"',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        $contents = Storage::disk($disk)->get($path);

        return response($contents, 200, [
            'Content-Type'           => $this->detectMimeType($ext),
            'Content-Length'         => strlen($contents),
            'Content-Disposition'    => 'inline; filename="' . addslashes($fileName) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function normalizeSubmissionFiles(AssignmentSubmission $submission): array
    {
        if (method_exists($submission, 'getAllFilesAttribute') || !empty($submission->all_files)) {
            $files = (array) $submission->all_files;
            if (!empty($files)) {
                return array_values($files);
            }
        }

        $rawAttachments = $submission->attachments ?? null;
        if (is_string($rawAttachments) && $rawAttachments !== '') {
            $decoded = json_decode($rawAttachments, true);
            if (is_array($decoded) && !empty($decoded)) {
                return array_values(array_filter($decoded, fn ($item) => is_array($item) && !empty($item['path'])));
            }
        } elseif (is_array($rawAttachments) && !empty($rawAttachments)) {
            return array_values(array_filter($rawAttachments, fn ($item) => is_array($item) && !empty($item['path'])));
        }

        if (!empty($submission->file_path)) {
            $name = (string) ($submission->file_name ?? basename($submission->file_path));
            return [[
                'path' => (string) $submission->file_path,
                'name' => $name,
                'type' => strtolower((string) ($submission->file_type ?: pathinfo($name, PATHINFO_EXTENSION) ?: 'file')),
                'size' => (int) ($submission->file_size ?? 0),
            ]];
        }

        return [];
    }

    protected function authorizeSubmissionAccess(AssignmentSubmission $submission): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        if ($user->role === 'admin') {
            return;
        }

        if ($user->isStudent() && (int) $submission->student_id === (int) $user->id) {
            return;
        }

        $announcement = $submission->announcement;
        if ($announcement && $user->isTeacher()) {
            if ((int) $announcement->teacher_id === (int) $user->id || $user->ownedClasses->contains($announcement->class_id)) {
                return;
            }
        }

        abort(403);
    }

    public function destroyAnnouncement(Announcement $announcement)
    {
        $user = Auth::user();
        abort_unless(($user->isTeacher() && $announcement->teacher_id === $user->id) || $user->role === 'admin', 403);

        $deletedModuleIds = [];

        foreach ($announcement->all_files as $fileItem) {
            if (!empty($fileItem['module_id'])) {
                $module = Module::find($fileItem['module_id']);
                if ($module) {
                    $deletedModuleIds[] = $module->id;
                    $modDisk = $this->resolveDiskForPath($module->file_path);
                    if ($modDisk) {
                        Storage::disk($modDisk)->delete($module->file_path);
                    }
                    $module->delete();
                    continue;
                }
            }

            if (!empty($fileItem['path'])) {
                $attDisk = $this->resolveDiskForPath($fileItem['path']);
                if ($attDisk) {
                    Storage::disk($attDisk)->delete($fileItem['path']);
                }
            }
        }

        if ($announcement->module_id && !in_array((int) $announcement->module_id, $deletedModuleIds, true)) {
            $module = Module::find($announcement->module_id);
            if ($module) {
                $modDisk = $this->resolveDiskForPath($module->file_path);
                if ($modDisk) {
                    Storage::disk($modDisk)->delete($module->file_path);
                }
                $module->delete();
            }
        }

        $announcement->delete();
        return back()->with('success', 'Post deleted from class stream.');
    }

    protected function authorizeAnnouncementAccess(Announcement $announcement): void
    {
        $user = Auth::user();
        if ($user->role === 'admin') {
            return;
        }
        if ($user->isTeacher() && $user->ownedClasses->contains($announcement->class_id)) {
            return;
        }
        if ($user->isStudent() && $user->joinedClasses->contains($announcement->class_id)) {
            return;
        }
        abort(403);
    }
}