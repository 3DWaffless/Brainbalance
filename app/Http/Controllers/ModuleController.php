<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\Module;
use App\Models\ModuleSection;
use App\Models\StudentActivityLog;
use App\Services\GroqService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ModuleController extends Controller
{
    protected ?GroqService $ai = null;

    public function __construct()
    {
        try {
            $this->ai = app(GroqService::class);
        } catch (\Throwable $e) {
            $this->ai = null;
        }
    }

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
            'pdf'              => 'application/pdf',
            'txt', 'md', 'log' => 'text/plain; charset=utf-8',
            'csv'              => 'text/csv; charset=utf-8',
            'json'             => 'application/json; charset=utf-8',
            'png'              => 'image/png',
            'jpg', 'jpeg'      => 'image/jpeg',
            'gif'              => 'image/gif',
            'webp'             => 'image/webp',
            'svg'              => 'image/svg+xml',
            'bmp'              => 'image/bmp',
            'mp3'              => 'audio/mpeg',
            'wav'              => 'audio/wav',
            'm4a'              => 'audio/mp4',
            'ogg'              => 'audio/ogg',
            'aac'              => 'audio/aac',
            'flac'             => 'audio/flac',
            'mp4'              => 'video/mp4',
            'webm'             => 'video/webm',
            'mov'              => 'video/quicktime',
            'avi'              => 'video/x-msvideo',
            'mkv'              => 'video/x-matroska',
            default            => 'application/octet-stream',
        };
    }

    protected function authorizeClassroomOwner(Classroom $classroom): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->isTeacher() || $user->role === 'admin'), 403);

        if ($user->role !== 'admin') {
            abort_unless((int) $classroom->teacher_id === (int) $user->id, 403);
        }
    }

    protected function recordStudentModuleAccess(Module $module, string $action): void
    {
        $user = Auth::user();
        if (!$user || !$user->isStudent() || !$module->class_id) {
            return;
        }

        $classId = (int) $module->class_id;

        $alreadyLoggedRecently = Schema::hasTable('student_activity_logs') && StudentActivityLog::where('user_id', $user->id)
            ->when(Schema::hasColumn('student_activity_logs', 'class_id'), fn ($q) => $q->where('class_id', $classId))
            ->where('action', $action)
            ->where('description', 'like', '%' . $module->title . '%')
            ->where('created_at', '>=', now()->subMinutes(5))
            ->exists();

        if ($alreadyLoggedRecently) {
            return;
        }

        $className = $module->classroom?->name ?? 'Classroom';

        StudentActivityLog::record(
            $user->id,
            $action,
            'file',
            "{$action}: \"{$module->title}\" in {$className}",
            [
                'class_id'   => $classId,
                'class_name' => $className,
                'module_id'  => (int) $module->id,
                'file_name'  => $module->file_name,
            ],
            $classId
        );
    }

    public function index()
    {
        $user = Auth::user();

        if ($user->role === 'admin') {
            $modules = Module::latest()->get();
        } elseif ($user->isTeacher()) {
            $classIds = $user->ownedClasses->pluck('id');
            $modules = Module::whereIn('class_id', $classIds)->latest()->get();
        } else {
            $classIds = $user->joinedClasses->pluck('id');
            $modules = Module::whereIn('class_id', $classIds)->latest()->get();
        }

        return view('modules.index', compact('modules'));
    }

    public function storeSection(Request $request, Classroom $classroom)
    {
        $this->authorizeClassroomOwner($classroom);

        $validated = $request->validate([
            'title'    => 'required|string|max:255',
            'position' => 'nullable|integer|min:0|max:999',
            'notes'    => 'nullable|string|max:10000',
        ]);

        $existingCount = ModuleSection::where('class_id', $classroom->id)->count();
        $nextPos = $request->filled('position')
            ? (int) $validated['position']
            : ($existingCount === 0 ? 0 : ((int) ModuleSection::where('class_id', $classroom->id)->max('position') + 1));

        ModuleSection::create([
            'class_id'   => $classroom->id,
            'teacher_id' => Auth::id(),
            'title'      => trim($validated['title']),
            'notes'      => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
            'position'   => $nextPos,
        ]);

        return redirect()
            ->route('subjects.show', ['classroom' => $classroom->id, 'tab' => 'modules'])
            ->with('success', 'Module group created! You can now add files, videos, audio, or pictures inside it.');
    }

    public function updateSection(Request $request, ModuleSection $section)
    {
        $classroom = Classroom::findOrFail($section->class_id);
        $this->authorizeClassroomOwner($classroom);

        $validated = $request->validate([
            'title'    => 'required|string|max:255',
            'position' => 'nullable|integer|min:0|max:999',
            'notes'    => 'nullable|string|max:10000',
        ]);

        $updateData = [
            'title' => trim($validated['title']),
            'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
        ];

        if ($request->filled('position')) {
            $updateData['position'] = (int) $validated['position'];
        }

        $section->update($updateData);

        return redirect()
            ->route('subjects.show', ['classroom' => $classroom->id, 'tab' => 'modules'])
            ->with('success', 'Module number and name updated!');
    }

    public function destroySection(ModuleSection $section)
    {
        $classroom = Classroom::findOrFail($section->class_id);
        $this->authorizeClassroomOwner($classroom);

        $section->delete();

        return redirect()
            ->route('subjects.show', ['classroom' => $classroom->id, 'tab' => 'modules'])
            ->with('success', 'Module group removed. Any files inside were moved to General.');
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->isTeacher() || $user->role === 'admin', 403);

        $request->validate([
            'class_id'          => 'required|exists:classes,id',
            'module_section_id' => 'nullable|exists:module_sections,id',
            'title'             => 'required|string|max:255',
            'description'       => 'nullable|string|max:5000',
            'file'              => 'required|file|max:51200',
        ]);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($request->class_id), 403);
        }

        $sectionId = null;
        if ($request->filled('module_section_id')) {
            $section = ModuleSection::where('id', (int) $request->module_section_id)
                ->where('class_id', (int) $request->class_id)
                ->first();
            $sectionId = $section?->id;
        }

        $file = $request->file('file');
        $disk = $this->activeDisk();

        try {
            $filePath = $file->store('modules', $disk);
            if (!$filePath) {
                throw new \RuntimeException('Storage returned an empty path.');
            }
        } catch (\Throwable $e) {
            $reason = $e->getPrevious()?->getMessage() ?? $e->getMessage();
            return back()->withErrors(['file' => 'Upload failed (' . $disk . '): ' . $reason])->withInput();
        }

        $attributes = [
            'class_id'  => $request->class_id,
            'title'     => trim($request->title),
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
            'file_type' => strtolower($file->getClientOriginalExtension() ?: 'file'),
            'file_size' => $file->getSize(),
        ];

        if (Schema::hasColumn('modules', 'module_section_id')) {
            $attributes['module_section_id'] = $sectionId;
        }
        if (Schema::hasColumn('modules', 'description') && $request->filled('description')) {
            $attributes['description'] = trim($request->description);
        }

        Module::create($attributes);

        return redirect()
            ->route('subjects.show', ['classroom' => $request->class_id, 'tab' => 'modules'])
            ->with('success', 'Content uploaded to module successfully!');
    }

    public function update(Request $request, Module $module)
    {
        $user = Auth::user();
        abort_unless($user && ($user->isTeacher() || $user->role === 'admin'), 403);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($module->class_id), 403);
        }

        $validated = $request->validate([
            'title'             => 'required|string|max:255',
            'description'       => 'nullable|string|max:5000',
            'module_section_id' => 'nullable|exists:module_sections,id',
            'file'              => 'nullable|file|max:51200',
        ]);

        $updateData = [
            'title' => trim($validated['title']),
        ];

        if (Schema::hasColumn('modules', 'description')) {
            $updateData['description'] = filled($validated['description'] ?? null)
                ? trim((string) $validated['description'])
                : null;
        }

        if (Schema::hasColumn('modules', 'module_section_id')) {
            $sectionId = null;
            if ($request->filled('module_section_id')) {
                $section = ModuleSection::where('id', (int) $validated['module_section_id'])
                    ->where('class_id', $module->class_id)
                    ->first();
                $sectionId = $section?->id;
            }
            $updateData['module_section_id'] = $sectionId;
        }

        if ($request->hasFile('file') && $request->file('file')->isValid()) {
            $newFile = $request->file('file');
            $disk = $this->activeDisk();

            try {
                $newPath = $newFile->store('modules', $disk);
                if (!$newPath) {
                    throw new \RuntimeException('Storage returned an empty path.');
                }
            } catch (\Throwable $e) {
                $reason = $e->getPrevious()?->getMessage() ?? $e->getMessage();
                return back()->withErrors(['file' => 'Upload failed (' . $disk . '): ' . $reason])->withInput();
            }

            $oldPath = (string) ($module->file_path ?? '');
            if ($oldPath !== '') {
                $sharedWithAnnouncement = Schema::hasTable('announcements')
                    && Announcement::where('file_path', $oldPath)->exists();

                if (!$sharedWithAnnouncement) {
                    $oldDisk = $this->resolveDiskForPath($oldPath);
                    if ($oldDisk) {
                        try {
                            Storage::disk($oldDisk)->delete($oldPath);
                        } catch (\Throwable $e) {
                            Log::warning("Failed deleting replaced module file [{$oldPath}]: " . $e->getMessage());
                        }
                    }
                }
            }

            $updateData['file_path'] = $newPath;
            $updateData['file_name'] = $newFile->getClientOriginalName();
            $updateData['file_type'] = strtolower($newFile->getClientOriginalExtension() ?: 'file');
            $updateData['file_size'] = $newFile->getSize();
        }

        $module->update($updateData);

        return redirect()
            ->route('subjects.show', ['classroom' => $module->class_id, 'tab' => 'modules'])
            ->with('success', 'Module item updated successfully!');
    }

    public function read(Module $module)
    {
        $this->authorizeModuleAccess($module);
        $this->recordStudentModuleAccess($module, 'Opened Module Lesson');

        $section = null;
        if (!empty($module->module_section_id) && Schema::hasTable('module_sections')) {
            $section = ModuleSection::find($module->module_section_id);
        }

        $siblingModules = Module::where('class_id', $module->class_id)
            ->when(
                Schema::hasColumn('modules', 'module_section_id'),
                fn ($q) => $section
                    ? $q->where('module_section_id', $section->id)
                    : $q->whereNull('module_section_id')
            )
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('modules.read', compact('module', 'section', 'siblingModules'));
    }

    protected function authorizeModuleAccess(Module $module): void
    {
        $user = Auth::user();

        if ($user->role === 'admin') {
            return;
        }

        if ($user->isStudent() && !$user->joinedClasses->contains($module->class_id)) {
            abort(403, 'You are not enrolled in this class.');
        }

        if ($user->isTeacher() && !$user->ownedClasses->contains($module->class_id)) {
            abort(403, 'Unauthorized access to this module.');
        }
    }

    public function view(Module $module)
    {
        $this->authorizeModuleAccess($module);
        $this->recordStudentModuleAccess($module, 'Opened Class File');

        $disk = $this->resolveDiskForPath($module->file_path);
        if (!$disk) {
            abort(404, 'Module file not found on server.');
        }

        $ext = strtolower($module->file_type ?: pathinfo((string) $module->file_name, PATHINFO_EXTENSION));
        $isVideo = in_array($ext, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'], true);

        if ($disk === 'supabase' && $isVideo && ($publicUrl = $this->supabasePublicUrl($module->file_path))) {
            return redirect()->away($publicUrl);
        }

        $contents = Storage::disk($disk)->get($module->file_path);

        return response($contents, 200, [
            'Content-Type'        => $this->detectMimeType($ext),
            'Content-Length'      => strlen($contents),
            'Content-Disposition' => 'inline; filename="' . addslashes($module->file_name) . '"',
        ]);
    }

    public function download(Module $module)
    {
        $this->authorizeModuleAccess($module);
        $this->recordStudentModuleAccess($module, 'Downloaded Class File');

        $disk = $this->resolveDiskForPath($module->file_path);
        if (!$disk) {
            abort(404, 'Module file not found on server.');
        }

        return Storage::disk($disk)->download($module->file_path, $module->file_name);
    }

    public function destroy(Module $module)
    {
        $user = Auth::user();
        abort_unless($user->isTeacher() || $user->role === 'admin', 403);

        if ($user->role !== 'admin') {
            abort_unless($user->ownedClasses->contains($module->class_id), 403);
        }

        $classId = $module->class_id;
        $disk = $this->resolveDiskForPath($module->file_path);
        if ($disk) {
            $sharedWithAnnouncement = Schema::hasTable('announcements')
                && Announcement::where('file_path', $module->file_path)->exists();

            if (!$sharedWithAnnouncement) {
                try {
                    Storage::disk($disk)->delete($module->file_path);
                } catch (\Throwable $e) {
                    Log::warning("Failed deleting module file [{$module->file_path}]: " . $e->getMessage());
                }
            }
        }

        $module->delete();

        return redirect()
            ->route('subjects.show', ['classroom' => $classId, 'tab' => 'modules'])
            ->with('success', 'Module item deleted successfully!');
    }

    public function aiChat(Request $request, Module $module)
    {
        $tempFile = null;

        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json(['error' => 'Unauthenticated.'], 401);
            }

            if ($user->role !== 'admin') {
                if ($user->isStudent() && !$user->joinedClasses->contains($module->class_id)) {
                    return response()->json(['error' => 'You are not enrolled in this class.'], 403);
                }

                if ($user->isTeacher() && !$user->ownedClasses->contains($module->class_id)) {
                    return response()->json(['error' => 'Unauthorized access to this module.'], 403);
                }
            }

            $userPrompt = $request->input('prompt') ?? $request->input('message');
            if (empty($userPrompt)) {
                return response()->json(['error' => 'A message prompt is required.'], 422);
            }

            if (!$this->ai) {
                $this->ai = app(GroqService::class);
            }

            $disk = $this->resolveDiskForPath($module->file_path);
            if (!$disk) {
                return response()->json(['reply' => '⚠️ File not found on storage server.'], 200);
            }

            $ext = strtolower($module->file_type ?: pathinfo((string) $module->file_name, PATHINFO_EXTENSION) ?: 'pdf');
            $originalFilename = $module->file_name ?: ($module->title . '.' . $ext);

            if ($disk === 'public') {
                $fullPath = Storage::disk('public')->path($module->file_path);
            } else {
                $tempBase = tempnam(sys_get_temp_dir(), 'bb_mod_');
                $tempFile = $tempBase . '.' . $ext;
                @unlink($tempBase);
                file_put_contents($tempFile, Storage::disk($disk)->get($module->file_path));
                $fullPath = $tempFile;
            }

            $history = collect($request->input('history', []))
                ->filter(fn ($m) => is_array($m)
                    && in_array($m['role'] ?? null, ['user', 'assistant'], true)
                    && is_string($m['content'] ?? null))
                ->map(fn ($m) => [
                    'role'    => $m['role'],
                    'content' => mb_substr($m['content'], 0, 1500),
                ])
                ->take(-6)
                ->values()
                ->all();

            $reply = $this->ai->askQuestionAboutFile(
                $fullPath,
                $originalFilename,
                $module->title,
                $userPrompt,
                $history,
                (string) ($module->description ?? '')
            );

            return response()->json(['reply' => $reply]);
        } catch (\Throwable $e) {
            Log::error("Groq AI Chat Error: " . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'reply' => "⚠️ AI Error: " . $e->getMessage()
            ], 200);
        } finally {
            if ($tempFile && file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }
    }
}