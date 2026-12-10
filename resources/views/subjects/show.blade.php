{{-- FILE: resources/views/subjects/show.blade.php --}}
@extends('layouts.app')

@section('title', ($classroom->name ?? 'Classroom') . ' - ' . config('app.name', 'BrainBalance'))

@section('content')
@php
    $user = Auth::user();
    $isTeacherOrAdmin = $user && (
        (method_exists($user, 'isTeacher') && $user->isTeacher()) ||
        in_array(strtolower((string) ($user->role ?? '')), ['teacher', 'admin'], true) ||
        (int) ($classroom->teacher_id ?? 0) === (int) ($user->id ?? 0)
    );

    $joinCode = $classroom->class_code ?? $classroom->code ?? 'N/A';
    $joinUrl = $classroom->join_url ?? url('/classes/join/' . ($classroom->qr_token ?: $joinCode));
    $formattedSchedule = $classroom->formatted_schedule ?? 'No schedule set';

    $approvedStudents = $classroom->relationLoaded('students')
        ? $classroom->students->filter(fn ($s) => ($s->pivot->status ?? 'approved') === 'approved')
        : $classroom->students()->wherePivot('status', 'approved')->get();

    $pendingStudents = isset($pendingStudents)
        ? $pendingStudents
        : ($classroom->relationLoaded('students')
            ? $classroom->students->filter(fn ($s) => ($s->pivot->status ?? 'approved') === 'pending')
            : $classroom->students()->wherePivot('status', 'pending')->get());

    $announcements = $classroom->relationLoaded('announcements')
        ? $classroom->announcements
        : $classroom->announcements()->with(['user', 'submissions.student'])->latest()->get();

    $allModules = $classroom->relationLoaded('modules')
        ? $classroom->modules->sortBy('created_at')->values()
        : (method_exists($classroom, 'modules') ? $classroom->modules()->orderBy('created_at')->get() : collect());

    $hasModuleSectionsTable = \Illuminate\Support\Facades\Schema::hasTable('module_sections');
    $hasModuleSectionFk = \Illuminate\Support\Facades\Schema::hasColumn('modules', 'module_section_id');

    $moduleSections = $hasModuleSectionsTable
        ? \App\Models\ModuleSection::with(['modules' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])
            ->where('class_id', $classroom->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
        : collect();

    $uncategorizedModules = $hasModuleSectionFk
        ? $allModules->filter(fn ($m) => empty($m->module_section_id))->values()
        : $allModules;

    $quizzes = $classroom->relationLoaded('quizzes')
        ? $classroom->quizzes
        : $classroom->quizzes()->latest()->get();

    $selectedDays = (array) old('schedule_days', is_array($classroom->schedule_days ?? null) ? $classroom->schedule_days : []);
    $scheduleDateVal = old('schedule_date', !empty($classroom->schedule_date) ? \Illuminate\Support\Carbon::parse($classroom->schedule_date)->format('Y-m-d') : '');

    $storeAnnouncementAction = \Illuminate\Support\Facades\Route::has('announcements.store')
        ? route('announcements.store', $classroom->id)
        : url("/classes/{$classroom->id}/announcements");

    $storeModuleSectionAction = \Illuminate\Support\Facades\Route::has('module-sections.store')
        ? route('module-sections.store', $classroom->id)
        : url("/classes/{$classroom->id}/module-sections");

    $storeModuleAction = \Illuminate\Support\Facades\Route::has('modules.store')
        ? route('modules.store')
        : url('/modules');

    $updateClassAction = \Illuminate\Support\Facades\Route::has('classes.update')
        ? route('classes.update', $classroom->id)
        : url("/classes/{$classroom->id}");

    $destroyClassAction = \Illuminate\Support\Facades\Route::has('classes.destroy')
        ? route('classes.destroy', $classroom->id)
        : url("/classes/{$classroom->id}");

    $createQuizUrl = \Illuminate\Support\Facades\Route::has('quiz.create')
        ? route('quiz.create', ['class_id' => $classroom->id])
        : null;

    $activeTab = request('tab', 'stream');
    if (!in_array($activeTab, ['stream', 'modules', 'assessments', 'students', 'info'], true)) {
        $activeTab = 'stream';
    }
    $nextSectionPosition = $moduleSections->count() === 0 ? 0 : (((int) $moduleSections->max('position')) + 1);
@endphp

<!-- FLASH MESSAGES & VALIDATION ERRORS -->
@if(session('success'))
    <div class="mb-4 p-3.5 rounded-2xl bg-lime-50 border-2 border-lime-400 text-lime-900 font-black text-xs flex items-center justify-between">
        <span>✅ {{ session('success') }}</span>
    </div>
@endif

@if(session('error'))
    <div class="mb-4 p-3.5 rounded-2xl bg-rose-50 border-2 border-rose-300 text-rose-800 font-black text-xs flex items-center justify-between">
        <span>⚠️ {{ session('error') }}</span>
    </div>
@endif

@if($errors->any())
    <div class="mb-4 p-3.5 rounded-2xl bg-rose-50 border-2 border-rose-300 text-rose-800 font-black text-xs space-y-1">
        @foreach($errors->all() as $error)
            <div>⚠️ {{ $error }}</div>
        @endforeach
    </div>
@endif

<!-- TOP BREADCRUMB -->
<div class="mb-4 flex items-center justify-between">
    <a href="{{ route('subjects.index') }}" class="inline-flex items-center gap-1.5 text-xs font-black text-[#0066D6] hover:underline">
        <span>&larr; Back to All Classes</span>
    </a>
    <span class="text-[11px] font-extrabold text-slate-400">
        Instructor: <strong class="text-brand-text">{{ $classroom->teacher->first_name ?? '' }} {{ $classroom->teacher->last_name ?? '' }}</strong>
    </span>
</div>

<!-- CLASSROOM HEADER BANNER -->
<div class="card-tactile mb-5 bg-white border-4 border-[#B8E2F8]">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="space-y-2">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-3 py-0.5 rounded-full bg-sky-100 border border-sky-300 text-[#0066D6] font-black text-[11px] uppercase tracking-wider">
                    📘 {{ ucfirst($classroom->subject ?? 'General') }}
                </span>
                @if(!empty($classroom->section))
                    <span class="px-3 py-0.5 rounded-full bg-lime-100 border border-lime-300 text-lime-900 font-black text-[11px]">
                        🏷️ {{ $classroom->section }}
                    </span>
                @endif
                <span class="px-3 py-0.5 rounded-full bg-purple-50 border border-purple-200 text-brand-purple font-black text-[11px] tracking-widest">
                    🔑 {{ $joinCode }}
                </span>
            </div>

            <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                {{ $classroom->name }}
            </h1>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs font-extrabold text-[#0066D6]">
                <span>🗓️ {{ $formattedSchedule }}</span>
                <span class="text-slate-500">👥 {{ $approvedStudents->count() }} Enrolled {{ \Illuminate\Support\Str::plural('Learner', $approvedStudents->count()) }}</span>
            </div>
        </div>

        <!-- ACTION BUTTONS -->
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button"
                    onclick="document.getElementById('qr-join-modal')?.classList.remove('hidden')"
                    class="px-3.5 py-2.5 rounded-2xl bg-[#F2FAFF] hover:bg-[#E0F2FE] border-2 border-[#B8E2F8] text-[#0066D6] font-black text-xs cursor-pointer">
                📱 QR Join
            </button>

            @if($isTeacherOrAdmin)
                <button type="button"
                        onclick="document.getElementById('edit-classroom-modal')?.classList.remove('hidden')"
                        class="px-3.5 py-2.5 rounded-2xl bg-[#F2FAFF] hover:bg-[#E0F2FE] border-2 border-[#B8E2F8] text-[#0D2B4E] font-black text-xs cursor-pointer">
                    ⚙️ Edit Class
                </button>

                @if($createQuizUrl)
                    <a href="{{ $createQuizUrl }}"
                       class="btn-tactile-primary text-xs py-2.5 px-4">
                        🧩 + Build Quiz
                    </a>
                @endif
            @endif
        </div>
    </div>
</div>

<!-- PENDING SECTION APPROVALS BANNER (TEACHER ONLY) -->
@if($isTeacherOrAdmin && $pendingStudents->count() > 0)
    <div class="card-tactile mb-5 bg-amber-50 border-3 border-amber-400">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="text-lg">⏳</span>
                <h2 class="font-display text-base font-bold text-amber-950">
                    Pending Section Approvals ({{ $pendingStudents->count() }})
                </h2>
            </div>
            <span class="text-[11px] font-black text-amber-800">
                Class Section: {{ $classroom->section ?? 'Any' }}
            </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            @foreach($pendingStudents as $pending)
                @php
                    $approveUrl = \Illuminate\Support\Facades\Route::has('classes.students.approve')
                        ? route('classes.students.approve', [$classroom->id, $pending->id])
                        : url("/classes/{$classroom->id}/students/{$pending->id}/approve");
                    $rejectUrl = \Illuminate\Support\Facades\Route::has('classes.students.reject')
                        ? route('classes.students.reject', [$classroom->id, $pending->id])
                        : url("/classes/{$classroom->id}/students/{$pending->id}/reject");
                @endphp
                <div class="p-3.5 rounded-2xl bg-white border-2 border-amber-300 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-black text-xs text-brand-text truncate">
                            {{ $pending->first_name }} {{ $pending->last_name }}
                        </div>
                        <div class="text-[11px] font-bold text-slate-500 truncate">
                            Student Section: <span class="text-amber-800 font-black">{{ $pending->section ?: 'Not Set' }}</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <form method="POST" action="{{ $approveUrl }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-lime-500 hover:bg-lime-600 text-white font-black text-[11px] cursor-pointer">
                                ✓ Approve
                            </button>
                        </form>
                        <form method="POST" action="{{ $rejectUrl }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-rose-100 hover:bg-rose-200 text-rose-800 font-black text-[11px] cursor-pointer">
                                ✕
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

<!-- ORDERLY WORKSPACE NAVIGATION TABS -->
<div id="bb-workspace-tabs" class="card-tactile bg-white mb-5 p-2.5 flex flex-wrap items-center justify-between gap-2">
    <div class="flex flex-wrap items-center gap-1.5">
        <button type="button" data-tab="stream" onclick="switchWorkspaceTab('stream', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl {{ $activeTab === 'stream' ? 'bg-[#0066D6] text-white' : 'bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE]' }} font-black text-xs cursor-pointer">
            🧭 Overview &amp; Stream
        </button>
        <button type="button" data-tab="modules" onclick="switchWorkspaceTab('modules', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl {{ $activeTab === 'modules' ? 'bg-[#0066D6] text-white' : 'bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE]' }} font-black text-xs cursor-pointer">
            📚 Modules ({{ $moduleSections->count() > 0 ? $moduleSections->count() : $allModules->count() }})
        </button>
        <button type="button" data-tab="assessments" onclick="switchWorkspaceTab('assessments', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl {{ $activeTab === 'assessments' ? 'bg-[#0066D6] text-white' : 'bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE]' }} font-black text-xs cursor-pointer">
            📝 Quizzes ({{ $quizzes->count() }})
        </button>
        <button type="button" data-tab="students" onclick="switchWorkspaceTab('students', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl {{ $activeTab === 'students' ? 'bg-[#0066D6] text-white' : 'bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE]' }} font-black text-xs cursor-pointer">
            👥 Students ({{ $approvedStudents->count() }})
        </button>
        <button type="button" data-tab="info" onclick="switchWorkspaceTab('info', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl {{ $activeTab === 'info' ? 'bg-[#0066D6] text-white' : 'bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE]' }} font-black text-xs cursor-pointer">
            🗓️ Info &amp; Schedule
        </button>
    </div>

    @if($isTeacherOrAdmin)
        <button type="button"
                onclick="switchWorkspaceTab('stream', document.querySelector('.ws-tab-btn[data-tab=\'stream\']')); const d = document.getElementById('teacher-composer-drawer'); d.classList.toggle('hidden'); this.innerText = d.classList.contains('hidden') ? '➕ Post to Class' : '✕ Hide Composer';"
                class="btn-tactile-primary text-xs py-2 px-4 cursor-pointer">
            ➕ Post to Class
        </button>
    @endif
</div>

<!-- TAB 1: OVERVIEW & CLASS STREAM -->
<div id="ws-panel-main" class="{{ $activeTab === 'stream' ? '' : 'hidden' }}">
    <!-- COLLAPSIBLE TEACHER POST COMPOSER -->
    @if($isTeacherOrAdmin)
        <div id="teacher-composer-drawer" class="{{ $errors->any() ? '' : 'hidden' }} card-tactile bg-white border-3 border-[#B8E2F8] mb-6">
            <div class="flex items-center justify-between pb-3 mb-4 border-b-2 border-dashed border-slate-100">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-[#0066D6]">Class Publisher</span>
                    <h2 class="font-display text-lg font-bold text-brand-text">✨ Post Announcement, Material, Assignment, or Video</h2>
                </div>
                <button type="button"
                        onclick="document.getElementById('teacher-composer-drawer').classList.add('hidden')"
                        class="text-xs font-black text-slate-400 hover:text-slate-600 cursor-pointer">
                    ✕ Close
                </button>
            </div>

            <!-- INLINE CLIENT-SIDE VALIDATION NOTICE (NO PAGE REFRESH) -->
            <div id="composer-inline-alert" class="hidden mb-4 p-3 rounded-2xl bg-rose-50 border-2 border-rose-300 text-rose-800 font-black text-xs flex items-center justify-between gap-2">
                <span id="composer-inline-alert-text">⚠️ Title is required.</span>
                <button type="button" onclick="hideComposerAlert()" class="text-rose-500 hover:text-rose-800 font-black cursor-pointer">✕</button>
            </div>

            <form id="teacher-composer-form" method="POST" action="{{ $storeAnnouncementAction }}" enctype="multipart/form-data"
                  onsubmit="return validateComposerForm(event)" novalidate class="space-y-4">
                @csrf
                <input type="hidden" name="class_id" value="{{ $classroom->id }}">

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Post Type *</label>
                        <select id="composer-post-type" name="type" onchange="toggleComposerExtras(this.value)"
                                class="w-full px-3 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                            <option value="text" @selected(old('type', 'text') === 'text')>📢 Announcement</option>
                            <option value="file" @selected(old('type') === 'file')>📄 Learning Material / File</option>
                            <option value="assignment" @selected(old('type') === 'assignment')>📝 Assignment / Activity</option>
                            <option value="video" @selected(old('type') === 'video')>🎬 Video Lesson</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label id="composer-title-label" class="block text-[11px] font-black uppercase text-slate-500 mb-1">
                            Title {{ in_array(old('type', 'text'), ['file', 'assignment', 'video'], true) ? '*' : '(Optional)' }}
                        </label>
                        <input type="text" id="composer-title-input" name="title" value="{{ old('title') }}"
                               oninput="clearComposerFieldError(this)"
                               placeholder="e.g. Week 3 Worksheet or Class Reminder"
                               class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Instructions / Message *</label>
                    <textarea id="composer-content-input" name="content" rows="3"
                              oninput="clearComposerFieldError(this)"
                              placeholder="Write clear instructions or announcement details for your learners..."
                              class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">{{ old('content') }}</textarea>
                </div>

                <!-- MULTI-FILE ATTACHMENT BOX -->
                <div id="composer-file-box" class="{{ old('type') === 'video' ? 'hidden' : '' }} p-3.5 rounded-2xl bg-[#F8FCFF] border-2 border-dashed border-[#B8E2F8] space-y-2.5">
                    <div class="flex items-center justify-between">
                        <label class="text-[11px] font-black uppercase text-[#0066D6]">📎 Attachments (Multiple Files Supported)</label>
                        <span id="composer-file-count" class="text-[10px] font-extrabold text-slate-400">0 files attached</span>
                    </div>

                    <div id="composer-selected-files" class="hidden space-y-2"></div>

                    <input type="file" id="composer-file-picker" multiple class="hidden" onchange="handleComposerFilesSelected(this)">
                    <input type="file" id="composer-files-hidden" name="files[]" multiple class="hidden">

                    <div class="pt-1 flex items-center justify-between gap-2">
                        <button type="button" onclick="openComposerFilePicker()"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#E0F2FE] hover:bg-[#BAE6FD] border-2 border-[#7DD3FC] text-[#0066D6] font-black text-xs cursor-pointer transition">
                            <span>📎</span>
                            <span id="composer-add-file-label">+ Add File</span>
                        </button>
                        <span class="text-[10px] font-bold text-slate-400">PDF, DOCX, PPTX, XLSX, TXT, Images (up to 50 MB each)</span>
                    </div>
                </div>

                <div id="composer-video-box" class="{{ old('type') === 'video' ? '' : 'hidden' }} grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Video File (MP4, WEBM, MOV)</label>
                        <input type="file" id="composer-video-picker" name="video_file" accept="video/*" class="hidden"
                               onchange="document.getElementById('composer-video-name').textContent = this.files[0] ? ('🎬 ' + this.files[0].name) : 'No video selected'">
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="document.getElementById('composer-video-picker').click()"
                                    class="px-3.5 py-2 rounded-xl bg-[#E0F2FE] hover:bg-[#BAE6FD] border-2 border-[#7DD3FC] text-[#0066D6] font-black text-xs cursor-pointer shrink-0">
                                🎬 + Add Video
                            </button>
                            <span id="composer-video-name" class="text-xs font-bold text-slate-500 truncate">No video selected</span>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Or Video Link (YouTube / URL)</label>
                        <input type="url" id="composer-video-url" name="video_url" value="{{ old('video_url') }}" placeholder="https://www.youtube.com/watch?v=..."
                               class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text">
                    </div>
                </div>

                <!-- ASSIGNMENT-ONLY OPTIONS (DUE DATE, POINTS, MAX ATTEMPTS) -->
                <div id="composer-assignment-box" class="{{ old('type') === 'assignment' ? '' : 'hidden' }} p-3.5 rounded-2xl bg-amber-50/70 border-2 border-amber-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Due Date &amp; Time *</label>
                        <input type="datetime-local" id="composer-due-input" name="due_at" value="{{ old('due_at') }}"
                               oninput="clearComposerFieldError(this)"
                               class="w-full px-3 py-2 rounded-xl border-2 border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Points</label>
                        <input type="number" name="points" min="1" max="5000" value="{{ old('points', 100) }}"
                               class="w-full px-3 py-2 rounded-xl border-2 border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Allowed Attempts *</label>
                        <select name="max_attempts"
                                class="w-full px-3 py-2 rounded-xl border-2 border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                            @foreach([1, 2, 3, 4, 5, 10] as $attemptOpt)
                                <option value="{{ $attemptOpt }}" @selected((int) old('max_attempts', 3) === $attemptOpt)>
                                    {{ $attemptOpt }} {{ \Illuminate\Support\Str::plural('Attempt', $attemptOpt) }}{{ $attemptOpt === 3 ? ' (Default)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        🚀 Publish to Class
                    </button>
                </div>
            </form>
        </div>
    @endif

    <!-- 2-COLUMN STREAM & MODULES SUMMARY LAYOUT -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: CLASS STREAM FEED -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg font-bold text-brand-text">📢 Class Stream &amp; Activities</h2>
                <span class="text-xs font-bold text-slate-400">{{ $announcements->count() }} {{ \Illuminate\Support\Str::plural('post', $announcements->count()) }}</span>
            </div>

            @forelse($announcements as $announcement)
                @php
                    $postType = strtolower((string) ($announcement->type ?? 'text'));
                    $typeBadge = match ($postType) {
                        'assignment' => ['label' => '📝 Assignment', 'class' => 'bg-amber-100 text-amber-900 border-amber-300'],
                        'file', 'material' => ['label' => '📄 Material', 'class' => 'bg-sky-100 text-sky-900 border-sky-300'],
                        'video'      => ['label' => '🎬 Video Lesson', 'class' => 'bg-purple-100 text-purple-900 border-purple-300'],
                        'quiz'       => ['label' => '🧩 Quiz', 'class' => 'bg-indigo-100 text-indigo-900 border-indigo-300'],
                        default      => ['label' => '📢 Announcement', 'class' => 'bg-lime-100 text-lime-900 border-lime-300'],
                    };
                    $maxAttempts = max(1, (int) ($announcement->max_attempts ?? 3));
                    $submissions = $announcement->relationLoaded('submissions') ? $announcement->submissions : collect();
                    $mySubmissions = $submissions->where('student_id', $user->id ?? 0)->sortBy('attempt_number');
                    $myAttemptCount = $mySubmissions->count();

                    $updatePostUrl = \Illuminate\Support\Facades\Route::has('announcements.update')
                        ? route('announcements.update', $announcement->id)
                        : url("/announcements/{$announcement->id}");

                    $deletePostUrl = \Illuminate\Support\Facades\Route::has('announcements.destroy')
                        ? route('announcements.destroy', $announcement->id)
                        : url("/announcements/{$announcement->id}");

                    $submitAssignmentUrl = \Illuminate\Support\Facades\Route::has('assignments.submit')
                        ? route('assignments.submit', $announcement->id)
                        : url("/assignments/{$announcement->id}/submit");

                    $postFiles = $announcement->all_files;
                    $dueDateRaw = $announcement->due_at ?? $announcement->due_date ?? null;
                    $dueCarbon = !empty($dueDateRaw) ? \Illuminate\Support\Carbon::parse($dueDateRaw) : null;
                    $isPastDue = $dueCarbon ? $dueCarbon->isPast() : false;
                @endphp

                <div class="card-tactile bg-white space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase {{ $typeBadge['class'] }}">
                                    {{ $typeBadge['label'] }}
                                </span>
                                <span class="text-[11px] font-bold text-slate-400">
                                    {{ optional($announcement->created_at)->diffForHumans() }}
                                </span>
                                @if($postType === 'assignment' && !empty($announcement->points))
                                    <span class="px-2 py-0.5 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-800 text-[10px] font-black">
                                        {{ $announcement->points }} pts • {{ $maxAttempts }} {{ \Illuminate\Support\Str::plural('attempt', $maxAttempts) }}
                                    </span>
                                @endif
                            </div>
                            @if(!empty($announcement->title))
                                <h3 class="font-display text-lg font-bold text-brand-text">
                                    {{ $announcement->title }}
                                </h3>
                            @endif
                        </div>

                        @if($isTeacherOrAdmin)
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button type="button"
                                        onclick="document.getElementById('edit-post-box-{{ $announcement->id }}')?.classList.toggle('hidden')"
                                        class="px-2.5 py-1 rounded-xl bg-sky-50 hover:bg-sky-100 border border-sky-200 text-[#0066D6] font-black text-[11px] cursor-pointer">
                                    ✏️ Edit
                                </button>
                                <form method="POST" action="{{ $deletePostUrl }}" onsubmit="return confirm('Delete this post?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 font-black text-[11px] cursor-pointer">
                                        🗑️ Delete
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>

                    <!-- INLINE EDIT POST FORM (TEACHER ONLY) -->
                    @if($isTeacherOrAdmin)
                        <div id="edit-post-box-{{ $announcement->id }}" class="hidden p-4 rounded-2xl bg-[#F2FAFF] border-2 border-[#7DD3FC] space-y-3">
                            <div class="flex items-center justify-between pb-2 border-b border-dashed border-sky-200">
                                <span class="text-xs font-black uppercase text-[#0066D6]">✏️ Edit {{ ucfirst($postType) }} Post</span>
                                <button type="button"
                                        onclick="document.getElementById('edit-post-box-{{ $announcement->id }}')?.classList.add('hidden')"
                                        class="text-xs font-black text-slate-400 hover:text-slate-600 cursor-pointer">
                                    ✕ Cancel
                                </button>
                            </div>

                            <div id="edit-post-alert-{{ $announcement->id }}" class="hidden p-2.5 rounded-xl bg-rose-50 border border-rose-300 text-rose-800 font-black text-xs"></div>

                            <form method="POST" action="{{ $updatePostUrl }}" enctype="multipart/form-data"
                                  data-post-type="{{ $postType }}"
                                  onsubmit="return validateEditPostForm(event, {{ $announcement->id }}, this)" novalidate class="space-y-3">
                                @csrf
                                @method('PUT')

                                <div>
                                    <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">
                                        Title {{ in_array($postType, ['file', 'assignment', 'video'], true) ? '*' : '(Optional)' }}
                                    </label>
                                    <input type="text" id="edit-post-title-{{ $announcement->id }}" name="title" value="{{ $announcement->title }}"
                                           oninput="this.classList.remove('border-rose-400','bg-rose-50'); document.getElementById('edit-post-alert-{{ $announcement->id }}')?.classList.add('hidden');"
                                           class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                                </div>

                                <div>
                                    <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Instructions / Message *</label>
                                    <textarea id="edit-post-content-{{ $announcement->id }}" name="content" rows="3"
                                              oninput="this.classList.remove('border-rose-400','bg-rose-50'); document.getElementById('edit-post-alert-{{ $announcement->id }}')?.classList.add('hidden');"
                                              class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">{{ $announcement->content }}</textarea>
                                </div>

                                @if($postType === 'video')
                                    <div>
                                        <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Video Link (YouTube / URL)</label>
                                        <input type="url" name="video_url" value="{{ $announcement->video_url }}"
                                               class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                                    </div>
                                @endif

                                @if($postType === 'assignment')
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 p-3 rounded-xl bg-amber-50 border border-amber-200">
                                        <div>
                                            <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Due Date &amp; Time *</label>
                                            <input type="datetime-local" id="edit-post-due-{{ $announcement->id }}" name="due_at"
                                                   value="{{ $dueCarbon ? $dueCarbon->format('Y-m-d\TH:i') : '' }}"
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Points</label>
                                            <input type="number" name="points" min="1" max="5000" value="{{ $announcement->points ?? 100 }}"
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Allowed Attempts</label>
                                            <select name="max_attempts"
                                                    class="w-full px-2.5 py-1.5 rounded-lg border border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                                                @foreach([1, 2, 3, 4, 5, 10] as $attemptOpt)
                                                    <option value="{{ $attemptOpt }}" @selected($maxAttempts === $attemptOpt)>
                                                        {{ $attemptOpt }} {{ \Illuminate\Support\Str::plural('Attempt', $attemptOpt) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                @endif

                                @if(!empty($postFiles))
                                    <div class="space-y-1.5">
                                        <label class="block text-[10px] font-black uppercase text-slate-500">Current Attachments (Check any to remove)</label>
                                        @foreach($postFiles as $fItem)
                                            <label class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-xl bg-white border border-[#B8E2F8] text-xs cursor-pointer">
                                                <span class="font-extrabold text-brand-text truncate">📎 {{ $fItem['name'] }}</span>
                                                <span class="inline-flex items-center gap-1 text-[11px] font-black text-rose-600 shrink-0">
                                                    <input type="checkbox" name="remove_attachments[]" value="{{ $fItem['path'] }}" class="accent-rose-600">
                                                    Remove
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif

                                <!-- Add More Files in Edit Form -->
                                <div class="p-2.5 rounded-xl bg-white border-2 border-dashed border-[#B8E2F8] space-y-2">
                                    <div id="edit-post-files-list-{{ $announcement->id }}" class="hidden space-y-1.5"></div>

                                    <input type="file" id="edit-post-picker-{{ $announcement->id }}" multiple class="hidden"
                                           onchange="handleEditPostFilesSelected({{ $announcement->id }}, this)">
                                    <input type="file" id="edit-post-hidden-{{ $announcement->id }}" name="files[]" multiple class="hidden">

                                    <div class="flex items-center justify-between gap-2">
                                        <button type="button" onclick="document.getElementById('edit-post-picker-{{ $announcement->id }}').click()"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#E0F2FE] hover:bg-[#BAE6FD] border border-[#7DD3FC] text-[#0066D6] font-black text-[11px] cursor-pointer">
                                            <span>📎</span>
                                            <span id="edit-post-add-label-{{ $announcement->id }}">+ Add File</span>
                                        </button>
                                        <span class="text-[10px] font-bold text-slate-400">Attach additional files</span>
                                    </div>
                                </div>

                                <div class="flex justify-end gap-2">
                                    <button type="button"
                                            onclick="document.getElementById('edit-post-box-{{ $announcement->id }}')?.classList.add('hidden')"
                                            class="px-3.5 py-1.5 rounded-xl bg-white border border-slate-300 text-slate-600 font-black text-xs cursor-pointer">
                                        Cancel
                                    </button>
                                    <button type="submit" class="btn-tactile-primary text-xs py-1.5 px-4 cursor-pointer">
                                        💾 Save Post Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    @endif

                    @if(!empty($announcement->content))
                        <div class="text-xs sm:text-sm font-bold text-slate-600 whitespace-pre-line leading-relaxed">
                            {{ $announcement->content }}
                        </div>
                    @endif

                    @if($dueCarbon)
                        <div class="flex flex-wrap items-center gap-2 text-xs font-extrabold {{ $isPastDue ? 'text-rose-700' : 'text-amber-800' }}">
                            <span>⏰ Due: {{ $dueCarbon->format('M d, Y g:i A') }}</span>
                            @if($isPastDue)
                                <span class="px-2 py-0.5 rounded-full bg-rose-100 border border-rose-300 text-rose-800 text-[10px] font-black uppercase">
                                    🔒 Deadline Passed
                                </span>
                            @endif
                        </div>
                    @endif

                    @if(!empty($announcement->video_url))
                        <div class="p-3 rounded-2xl bg-purple-50 border border-purple-200 flex items-center justify-between gap-2">
                            <span class="text-xs font-extrabold text-purple-900 truncate">🎬 {{ $announcement->video_url }}</span>
                            <a href="{{ $announcement->video_url }}" target="_blank" rel="noopener"
                               class="px-3 py-1 rounded-xl bg-purple-600 text-white font-black text-[11px] shrink-0">
                                Watch Video &rarr;
                            </a>
                        </div>
                    @endif

                    @if(!empty($postFiles))
                        <div class="space-y-2">
                            @foreach($postFiles as $fileIdx => $fItem)
                                @php
                                    $fileViewUrl = route('announcements.view', ['announcement' => $announcement->id, 'file' => $fileIdx]);
                                    $fileDownloadUrl = route('announcements.download', ['announcement' => $announcement->id, 'file' => $fileIdx]);
                                    $fExt = strtolower((string) pathinfo((string) ($fItem['name'] ?: $fItem['path']), PATHINFO_EXTENSION));
                                    $fModuleId = !empty($fItem['module_id']) ? (int) $fItem['module_id'] : null;
                                    $fReadUrl = ($fModuleId && \Illuminate\Support\Facades\Route::has('modules.read'))
                                        ? route('modules.read', $fModuleId)
                                        : '';
                                @endphp
                                <div class="p-3 rounded-2xl bg-[#F2FAFF] border-2 border-[#B8E2F8] flex items-center justify-between gap-2">
                                    <div class="flex items-center min-w-0">
                                        <x-file-ext-badge :file="$fItem['path']" :name="$fItem['name']" class="mr-2" />
                                        <button type="button"
                                                data-view-url="{{ $fileViewUrl }}"
                                                data-download-url="{{ $fileDownloadUrl }}"
                                                data-read-url="{{ $fReadUrl }}"
                                                data-title="{{ $fItem['name'] }}"
                                                data-ext="{{ $fExt }}"
                                                data-module-id="{{ $fModuleId ?? '' }}"
                                                onclick="openClassroomViewer(this)"
                                                class="text-xs font-extrabold text-[#0066D6] hover:underline truncate text-left cursor-pointer">
                                            {{ $fItem['name'] }}
                                        </button>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if($fReadUrl)
                                            <a href="{{ $fReadUrl }}"
                                               class="px-3 py-1.5 rounded-xl bg-lime-500 hover:bg-lime-600 text-white font-black text-[11px]">
                                                🤖 Full Reader
                                            </a>
                                        @endif
                                        <button type="button"
                                                data-view-url="{{ $fileViewUrl }}"
                                                data-download-url="{{ $fileDownloadUrl }}"
                                                data-read-url="{{ $fReadUrl }}"
                                                data-title="{{ $fItem['name'] }}"
                                                data-ext="{{ $fExt }}"
                                                data-module-id="{{ $fModuleId ?? '' }}"
                                                onclick="openClassroomViewer(this)"
                                                class="px-3 py-1.5 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-[11px] cursor-pointer">
                                            👁️ View
                                        </button>
                                        <a href="{{ $fileDownloadUrl }}" title="Download {{ $fItem['name'] }}"
                                           class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-[#E0F2FE] border border-[#B8E2F8] text-[#0066D6] font-black text-[11px]">
                                            ⬇️
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- ASSIGNMENT SUBMISSION SECTION -->
                    @if($postType === 'assignment')
                        <div class="pt-3 border-t-2 border-dashed border-slate-100 space-y-3">
                            @if(!$isTeacherOrAdmin)
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-black text-brand-text">📤 Your Work</span>
                                    <span class="text-[11px] font-extrabold text-slate-500">
                                        Attempts Used: {{ $myAttemptCount }} / {{ $maxAttempts }}
                                    </span>
                                </div>

                                @if($mySubmissions->count() > 0)
                                    <div class="space-y-2">
                                        @foreach($mySubmissions as $sub)
                                            @php
                                                $subFiles = $sub->all_files;
                                            @endphp
                                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5 text-xs">
                                                <div class="flex items-center justify-between">
                                                    <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 font-black text-[10px]">
                                                        Attempt #{{ $sub->attempt_number ?? $loop->iteration }}
                                                    </span>
                                                    <span class="font-black text-[11px] {{ $sub->score !== null ? 'text-lime-700' : 'text-slate-400' }}">
                                                        {{ $sub->score !== null ? "Score: {$sub->score}" : 'Submitted • Pending Grade' }}
                                                    </span>
                                                </div>

                                                @foreach($subFiles as $sIdx => $sFile)
                                                    @php
                                                        $subViewUrl = route('assignments.submission.view', ['submission' => $sub->id, 'file' => $sIdx]);
                                                        $subDownloadUrl = route('assignments.submission.download', ['submission' => $sub->id, 'file' => $sIdx]);
                                                        $sExt = strtolower((string) pathinfo((string) ($sFile['name'] ?: $sFile['path']), PATHINFO_EXTENSION));
                                                    @endphp
                                                    <div class="flex items-center justify-between gap-2 min-w-0">
                                                        <div class="flex items-center gap-1.5 min-w-0">
                                                            <x-file-ext-badge :file="$sFile['path']" :name="$sFile['name']" />
                                                            <button type="button"
                                                                    data-view-url="{{ $subViewUrl }}"
                                                                    data-download-url="{{ $subDownloadUrl }}"
                                                                    data-read-url=""
                                                                    data-title="{{ $sFile['name'] }}"
                                                                    data-ext="{{ $sExt }}"
                                                                    data-module-id=""
                                                                    onclick="openClassroomViewer(this)"
                                                                    class="font-extrabold text-[#0066D6] hover:underline truncate text-left cursor-pointer">
                                                                {{ $sFile['name'] }}
                                                            </button>
                                                        </div>
                                                        <div class="flex items-center gap-1 shrink-0">
                                                            <button type="button"
                                                                    data-view-url="{{ $subViewUrl }}"
                                                                    data-download-url="{{ $subDownloadUrl }}"
                                                                    data-read-url=""
                                                                    data-title="{{ $sFile['name'] }}"
                                                                    data-ext="{{ $sExt }}"
                                                                    data-module-id=""
                                                                    onclick="openClassroomViewer(this)"
                                                                    class="px-2 py-0.5 rounded-lg bg-[#E0F2FE] hover:bg-[#BAE6FD] text-[#0066D6] font-black text-[10px] cursor-pointer">
                                                                👁️ View
                                                            </button>
                                                            <a href="{{ $subDownloadUrl }}" title="Download {{ $sFile['name'] }}"
                                                               class="px-2 py-0.5 rounded-lg bg-white hover:bg-slate-100 border border-slate-200 text-slate-600 font-black text-[10px]">
                                                                ⬇️
                                                            </a>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                @if($isPastDue)
                                    <div class="p-3 rounded-2xl bg-rose-50 border-2 border-rose-300 text-xs font-black text-rose-800 flex items-center gap-2">
                                        <span>🔒</span>
                                        <span>Submissions Closed — The deadline passed on {{ $dueCarbon->format('M d, Y g:i A') }}. Uploads are no longer accepted.</span>
                                    </div>
                                @elseif($myAttemptCount < $maxAttempts)
                                    <form method="POST" action="{{ $submitAssignmentUrl }}" enctype="multipart/form-data"
                                          data-due-ts="{{ $dueCarbon ? $dueCarbon->timestamp * 1000 : '' }}"
                                          onsubmit="return checkStudentSubmissionDeadline(event, this)"
                                          class="p-3 rounded-2xl bg-[#F8FCFF] border-2 border-dashed border-[#B8E2F8] space-y-2">
                                        @csrf
                                        <div id="student-files-list-{{ $announcement->id }}" class="hidden space-y-1.5"></div>

                                        <input type="file" id="student-picker-{{ $announcement->id }}" multiple class="hidden"
                                               onchange="handleStudentFilesSelected({{ $announcement->id }}, this)">
                                        <input type="file" id="student-hidden-{{ $announcement->id }}" name="files[]" multiple class="hidden">

                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <button type="button" onclick="document.getElementById('student-picker-{{ $announcement->id }}').click()"
                                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#E0F2FE] hover:bg-[#BAE6FD] border-2 border-[#7DD3FC] text-[#0066D6] font-black text-xs cursor-pointer">
                                                <span>📎</span>
                                                <span id="student-add-label-{{ $announcement->id }}">+ Add File</span>
                                            </button>

                                            <button type="submit" class="btn-tactile-primary text-xs py-2 px-4 cursor-pointer shrink-0">
                                                📤 Submit Attempt #{{ $myAttemptCount + 1 }}
                                            </button>
                                        </div>
                                    </form>
                                @else
                                    <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] font-black text-amber-900">
                                        Maximum attempts ({{ $maxAttempts }}) reached for this assignment.
                                    </div>
                                @endif
                            @else
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-black text-brand-text">
                                        📥 Student Submissions ({{ $submissions->count() }})
                                    </span>
                                    @if(\Illuminate\Support\Facades\Route::has('assignments.show'))
                                        <a href="{{ route('assignments.show', $announcement->id) }}"
                                           class="text-[11px] font-black text-[#0066D6] hover:underline">
                                            Full Grading Page &rarr;
                                        </a>
                                    @endif
                                </div>

                                @if($submissions->count() > 0)
                                    <div class="space-y-2">
                                        @foreach($submissions as $sub)
                                            @php
                                                $gradeUrl = \Illuminate\Support\Facades\Route::has('assignments.grade')
                                                    ? route('assignments.grade', $sub->id)
                                                    : url("/assignments/submissions/{$sub->id}/grade");
                                                $subFiles = $sub->all_files;
                                                $subStudentName = trim(($sub->student->first_name ?? 'Student') . ' ' . ($sub->student->last_name ?? ''));
                                                $subMaxXp = (int) ($announcement->points ?? 100);
                                                $subIsLate = $dueCarbon && $sub->submitted_at && $sub->submitted_at->gt($dueCarbon);

                                                $subViewerFiles = collect($subFiles)->values()->map(function ($sFile, $sIdx) use ($sub) {
                                                    return [
                                                        'name'         => $sFile['name'],
                                                        'view_url'     => route('assignments.submission.view', ['submission' => $sub->id, 'file' => $sIdx]),
                                                        'download_url' => route('assignments.submission.download', ['submission' => $sub->id, 'file' => $sIdx]),
                                                    ];
                                                })->all();

                                                $subViewerPayload = [
                                                    'submission_id'    => $sub->id,
                                                    'student_name'     => $subStudentName,
                                                    'attempt_number'   => $sub->attempt_number ?? 1,
                                                    'assignment_title' => $announcement->title ?? 'Assignment',
                                                    'submitted_at'     => $sub->submitted_at?->format('M d, Y • h:i A'),
                                                    'is_late'          => $subIsLate,
                                                    'answer_text'      => (string) ($sub->answer_text ?? ''),
                                                    'score'            => $sub->score,
                                                    'max_xp'           => $subMaxXp,
                                                    'teacher_feedback' => (string) ($sub->teacher_feedback ?? ''),
                                                    'grade_url'        => $gradeUrl,
                                                    'files'            => $subViewerFiles,
                                                ];
                                            @endphp
                                            <div class="p-3 rounded-2xl bg-[#F8FCFF] border border-[#D4F1FC] flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                                <div class="space-y-1.5 min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <span class="font-black text-xs text-brand-text">
                                                            {{ $subStudentName }}
                                                        </span>
                                                        <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 font-black text-[10px]">
                                                            Attempt #{{ $sub->attempt_number ?? 1 }}
                                                        </span>
                                                        <button type="button"
                                                                onclick='openSubmissionViewer(@json($subViewerPayload), 0)'
                                                                class="px-2.5 py-0.5 rounded-full bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-[10px] cursor-pointer">
                                                            👁️ Read &amp; Grade
                                                        </button>
                                                    </div>

                                                    @if(!empty($sub->answer_text))
                                                        <p class="text-[11px] font-bold text-slate-600 line-clamp-2 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200">
                                                            {{ $sub->answer_text }}
                                                        </p>
                                                    @endif

                                                    @foreach($subFiles as $sIdx => $sFile)
                                                        @php
                                                            $subDownloadUrl = route('assignments.submission.download', ['submission' => $sub->id, 'file' => $sIdx]);
                                                        @endphp
                                                        <div class="flex flex-wrap items-center justify-between gap-2 p-2 rounded-xl bg-white border border-[#B8E2F8]">
                                                            <div class="flex items-center gap-1.5 min-w-0">
                                                                <x-file-ext-badge :file="$sFile['path']" :name="$sFile['name']" />
                                                                <button type="button"
                                                                        onclick='openSubmissionViewer(@json($subViewerPayload), {{ $sIdx }})'
                                                                        class="text-xs font-extrabold text-[#0066D6] hover:underline truncate text-left cursor-pointer">
                                                                    {{ $sFile['name'] }}
                                                                </button>
                                                            </div>
                                                            <div class="flex items-center gap-1.5 shrink-0">
                                                                <button type="button"
                                                                        onclick='openSubmissionViewer(@json($subViewerPayload), {{ $sIdx }})'
                                                                        class="px-2.5 py-1 rounded-lg bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-[11px] cursor-pointer">
                                                                    👁️ View
                                                                </button>
                                                                <a href="{{ $subDownloadUrl }}" title="Download {{ $sFile['name'] }}"
                                                                   class="px-2.5 py-1 rounded-lg bg-[#F2FAFF] hover:bg-[#E0F2FE] border border-[#B8E2F8] text-[#0066D6] font-black text-[11px]">
                                                                    ⬇️ Download
                                                                </a>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>

                                                <form method="POST" action="{{ $gradeUrl }}" class="flex items-center gap-1.5 shrink-0">
                                                    @csrf
                                                    <input type="number" name="score" value="{{ $sub->score }}" min="0" max="{{ $announcement->points ?? 100 }}" placeholder="XP"
                                                           class="w-20 px-2.5 py-1 rounded-xl border-2 border-[#B8E2F8] bg-white font-black text-xs text-brand-text">
                                                    <button type="submit" class="px-3 py-1 rounded-xl bg-lime-500 hover:bg-lime-600 text-white font-black text-[11px] cursor-pointer">
                                                        Save
                                                    </button>
                                                </form>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-[11px] font-bold text-slate-400">No student submissions yet.</p>
                                @endif
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">📭</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Posts in Stream Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1">
                        {{ $isTeacherOrAdmin ? 'Click "➕ Post to Class" above to share announcements, worksheets, or assignments.' : 'Your teacher has not posted any announcements yet.' }}
                    </p>
                </div>
            @endforelse
        </div>

        <!-- RIGHT 4 COLS: COURSE MODULES QUICK OVERVIEW & SCHEDULE RAIL -->
        <div class="lg:col-span-4 space-y-5">
            <div class="card-tactile bg-white space-y-3">
                <div class="flex items-center justify-between pb-2.5 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">📚 Course Modules</h3>
                    <button type="button"
                            onclick="switchWorkspaceTab('modules', document.querySelector('.ws-tab-btn[data-tab=\'modules\']'))"
                            class="text-[11px] font-black text-[#0066D6] hover:underline cursor-pointer">
                        Open All &rarr;
                    </button>
                </div>

                @if($moduleSections->count() > 0)
                    <div class="space-y-2">
                        @foreach($moduleSections as $sec)
                            <div onclick="switchWorkspaceTab('modules', document.querySelector('.ws-tab-btn[data-tab=\'modules\']'))"
                                 class="p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF5FF] border border-[#D4F1FC] flex items-center justify-between gap-2 cursor-pointer transition">
                                <div class="min-w-0 font-black text-xs text-brand-text truncate">
                                    Module {{ $sec->position }}: {{ $sec->title }}
                                </div>
                                <span class="px-2 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-[10px] font-black shrink-0">
                                    {{ $sec->modules->count() }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @elseif($allModules->count() > 0)
                    <div class="space-y-2">
                        @foreach($allModules->take(4) as $mod)
                            @php
                                $qExt = strtolower((string) ($mod->file_type ?: pathinfo((string) $mod->file_name, PATHINFO_EXTENSION)));
                            @endphp
                            <button type="button"
                                    data-view-url="{{ route('modules.view', $mod->id) }}"
                                    data-download-url="{{ route('modules.download', $mod->id) }}"
                                    data-read-url="{{ route('modules.read', $mod->id) }}"
                                    data-title="{{ $mod->title }}"
                                    data-ext="{{ $qExt }}"
                                    data-module-id="{{ $mod->id }}"
                                    onclick="openClassroomViewer(this)"
                                    class="w-full text-left block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF5FF] border border-[#D4F1FC] transition cursor-pointer">
                                <div class="font-black text-xs text-brand-text truncate">{{ $mod->title }}</div>
                                <div class="text-[10px] font-bold text-slate-400 mt-0.5">{{ strtoupper($mod->file_type ?? 'FILE') }} • Open Mini Viewer &amp; AI &rarr;</div>
                            </button>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 text-center py-2">
                        No course modules created yet.
                    </p>
                @endif

                <button type="button"
                        onclick="switchWorkspaceTab('modules', document.querySelector('.ws-tab-btn[data-tab=\'modules\']'))"
                        class="w-full py-2 rounded-xl bg-[#F2FAFF] hover:bg-[#E0F2FE] border border-[#B8E2F8] text-[#0066D6] font-black text-xs cursor-pointer">
                    {{ $isTeacherOrAdmin ? '⚙️ Manage Modules & Files' : '📖 View Course Modules' }}
                </button>
            </div>

            <div class="card-tactile bg-white space-y-2.5">
                <h3 class="font-display text-base font-bold text-brand-text">🗓️ Class Schedule</h3>
                <div class="p-3 rounded-2xl bg-[#F2FAFF] border border-[#B8E2F8] text-xs font-extrabold text-[#0066D6]">
                    {{ $formattedSchedule }}
                </div>
                <div class="flex items-center justify-between text-xs font-bold text-slate-500 pt-1">
                    <span>Class Code:</span>
                    <span class="font-black tracking-widest text-brand-purple">{{ $joinCode }}</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- TAB 2: MODULES WORKSPACE -->
<div id="ws-panel-modules" class="{{ $activeTab === 'modules' ? '' : 'hidden' }} max-w-5xl mx-auto space-y-5 mb-8">

    <!-- Tactile Modules Hero Header -->
    <div class="p-5 sm:p-6 rounded-3xl border-4 border-[#8B5CF6] shadow-[0_8px_0_#DDD6FE]"
         style="background: linear-gradient(135deg, #F5F3FF 0%, #EBF5FF 55%, #F0FDF4 100%);">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <span class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#8B5CF6] text-white font-black text-[10px] uppercase tracking-wider mb-1.5">
                    📚 Course Learning Library
                </span>
                <h2 class="font-display text-xl sm:text-2xl font-bold text-brand-text">
                    Modules &amp; Study Materials
                </h2>
                <p class="text-xs font-extrabold text-slate-600 mt-0.5">
                    {{ $isTeacherOrAdmin
                        ? 'Organize lesson modules, upload handouts or videos, and edit existing items anytime.'
                        : 'Open any lesson file in the Mini Viewer or Full Reader to ask the AI Study Buddy questions!' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if($isTeacherOrAdmin && $hasModuleSectionsTable)
                    <button type="button"
                            onclick="document.getElementById('new-module-group-form')?.classList.toggle('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-4 cursor-pointer">
                        ➕ New Module
                    </button>
                @endif

                <button type="button" id="toggle-all-modules-btn" onclick="toggleAllModuleSections()"
                        class="px-3.5 py-2.5 rounded-2xl bg-white hover:bg-[#F2FAFF] border-2 border-[#B8E2F8] text-[#0066D6] font-black text-xs cursor-pointer">
                    Collapse all
                </button>
            </div>
        </div>

        <!-- Collapsible Create Module Form (Teacher Only) -->
        @if($isTeacherOrAdmin && $hasModuleSectionsTable)
            <form id="new-module-group-form" method="POST" action="{{ $storeModuleSectionAction }}"
                  class="{{ $moduleSections->count() === 0 ? '' : 'hidden' }} mt-4 pt-4 border-t-2 border-dashed border-purple-200 space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-black uppercase text-purple-900 mb-1">Module Number *</label>
                        <input type="number" name="position" min="0" max="999" value="{{ $nextSectionPosition }}" required
                               class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-black text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                    </div>
                    <div class="sm:col-span-9">
                        <label class="block text-[10px] font-black uppercase text-purple-900 mb-1">Module Title * (e.g. Prelim, Midterm, Week 1)</label>
                        <input type="text" name="title" required placeholder="e.g. Prelim — Fractions & Decimals"
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                    </div>
                </div>
                <div>
                    <label class="block text-[10px] font-black uppercase text-purple-900 mb-1">Module Overview / Notes (Optional)</label>
                    <input type="text" name="notes" placeholder="Short description shown inside the module card..."
                           class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button"
                            onclick="document.getElementById('new-module-group-form')?.classList.add('hidden')"
                            class="px-3.5 py-2 rounded-xl bg-white border-2 border-[#B8E2F8] text-slate-600 font-black text-xs cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="btn-tactile-primary text-xs py-2 px-4 cursor-pointer">
                        ✨ Create Module
                    </button>
                </div>
            </form>
        @endif
    </div>

    <!-- General / Uncategorized Resources Card -->
    <div class="card-tactile bg-white border-3 border-[#B8E2F8] p-0 overflow-hidden">
        <div class="px-5 py-4 bg-[#F2FAFF] flex flex-wrap items-center justify-between gap-3">
            <button type="button" onclick="toggleModuleSection('general')"
                    class="flex items-center gap-3 text-left cursor-pointer group">
                <span id="chevron-general"
                      class="w-8 h-8 rounded-xl border-2 border-[#B8E2F8] bg-white group-hover:bg-sky-100 text-[#0066D6] flex items-center justify-center transition-transform duration-200 {{ $uncategorizedModules->count() > 0 ? 'rotate-90' : '' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </span>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="font-display text-base sm:text-lg font-bold text-brand-text">📌 General Resources</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-sky-100 border border-sky-300 text-[#0066D6] text-[10px] font-black">
                            {{ $uncategorizedModules->count() }} {{ \Illuminate\Support\Str::plural('item', $uncategorizedModules->count()) }}
                        </span>
                    </div>
                </div>
            </button>

            @if($isTeacherOrAdmin)
                <button type="button"
                        onclick="document.getElementById('add-general-item-box')?.classList.toggle('hidden'); document.getElementById('section-body-general')?.classList.remove('hidden');"
                        class="px-3.5 py-1.5 rounded-xl bg-white hover:bg-[#E0F2FE] border-2 border-[#7DD3FC] text-[#0066D6] font-black text-xs cursor-pointer">
                    + Add File to General
                </button>
            @endif
        </div>

        @if($isTeacherOrAdmin)
            <div id="add-general-item-box" class="hidden px-5 py-4 bg-[#F8FCFF] border-t-2 border-dashed border-[#B8E2F8]">
                <form method="POST" action="{{ $storeModuleAction }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="hidden" name="class_id" value="{{ $classroom->id }}">

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-6">
                            <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Item Title *</label>
                            <input type="text" name="title" required placeholder="e.g. Course Syllabus or Study Guide"
                                   class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                        </div>
                        <div class="sm:col-span-6">
                            <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Details / Note (Optional)</label>
                            <input type="text" name="description" placeholder="e.g. Reference handout for the whole term"
                                   class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-brand-text">
                        </div>
                    </div>

                    <div>
                        <input type="file" id="mod-picker-general" name="file" required
                               accept=".pdf,.txt,.md,.csv,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.mp4,.webm,.mov,.avi,.mkv,.mp3,.wav,.m4a,.ogg,.aac,.flac,.jpg,.jpeg,.png,.webp,.gif,.bmp"
                               class="hidden"
                               onchange="document.getElementById('mod-file-label-general').textContent = this.files[0] ? ('📄 ' + this.files[0].name) : 'No file selected'">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button type="button" onclick="document.getElementById('mod-picker-general').click()"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#E0F2FE] hover:bg-[#BAE6FD] border-2 border-[#7DD3FC] text-[#0066D6] font-black text-xs cursor-pointer">
                                <span>📎</span>
                                <span>+ Choose File</span>
                            </button>
                            <span id="mod-file-label-general" class="text-xs font-bold text-slate-500 truncate">No file selected</span>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button"
                                onclick="document.getElementById('add-general-item-box')?.classList.add('hidden')"
                                class="px-3.5 py-1.5 rounded-xl bg-white border-2 border-[#B8E2F8] text-slate-600 font-black text-xs cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" class="btn-tactile-primary text-xs py-1.5 px-4 cursor-pointer">
                            📤 Upload Resource
                        </button>
                    </div>
                </form>
            </div>
        @endif

        <div id="section-body-general" class="module-section-body {{ $uncategorizedModules->count() > 0 ? '' : 'hidden' }} divide-y-2 divide-dashed divide-slate-100">
            @forelse($uncategorizedModules as $mod)
                @php
                    $readUrl = route('modules.read', $mod->id);
                    $viewUrl = route('modules.view', $mod->id);
                    $downloadUrl = route('modules.download', $mod->id);
                    $modExt = strtolower((string) ($mod->file_type ?: pathinfo((string) $mod->file_name, PATHINFO_EXTENSION)));
                    $updateModUrl = \Illuminate\Support\Facades\Route::has('modules.update')
                        ? route('modules.update', $mod->id)
                        : url("/modules/{$mod->id}");
                    $deleteModUrl = route('modules.destroy', $mod->id);
                @endphp
                <div class="px-5 py-3.5 hover:bg-[#F8FCFF] transition space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <x-file-ext-badge :file="$mod->file_path" :name="$mod->file_name" class="mt-0.5 shrink-0" />
                            <div class="min-w-0">
                                <button type="button"
                                        data-view-url="{{ $viewUrl }}"
                                        data-download-url="{{ $downloadUrl }}"
                                        data-read-url="{{ $readUrl }}"
                                        data-title="{{ $mod->title }}"
                                        data-ext="{{ $modExt }}"
                                        data-module-id="{{ $mod->id }}"
                                        onclick="openClassroomViewer(this)"
                                        class="font-display font-bold text-sm text-[#0066D6] hover:underline block truncate text-left cursor-pointer">
                                    {{ $mod->title }}
                                </button>
                                @if(!empty($mod->description))
                                    <p class="text-xs font-bold text-slate-500 mt-0.5">{{ $mod->description }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            <button type="button"
                                    data-view-url="{{ $viewUrl }}"
                                    data-download-url="{{ $downloadUrl }}"
                                    data-read-url="{{ $readUrl }}"
                                    data-title="{{ $mod->title }}"
                                    data-ext="{{ $modExt }}"
                                    data-module-id="{{ $mod->id }}"
                                    onclick="openClassroomViewer(this)"
                                    class="px-3 py-1.5 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-[11px] cursor-pointer">
                                👁️ Mini Viewer
                            </button>
                            <a href="{{ $readUrl }}" class="px-3 py-1.5 rounded-xl bg-lime-500 hover:bg-lime-600 text-white font-black text-[11px]">
                                🤖 Full Reader
                            </a>
                            <a href="{{ $downloadUrl }}" title="Download {{ $mod->file_name }}"
                               class="px-2.5 py-1.5 rounded-xl bg-[#F2FAFF] hover:bg-[#E0F2FE] border border-[#B8E2F8] text-[#0066D6] font-black text-[11px]">
                                ⬇️
                            </a>
                            @if($isTeacherOrAdmin)
                                <button type="button"
                                        onclick="document.getElementById('edit-mod-box-{{ $mod->id }}')?.classList.toggle('hidden')"
                                        class="px-2.5 py-1.5 rounded-xl bg-sky-50 hover:bg-sky-100 border border-sky-200 text-[#0066D6] font-black text-[11px] cursor-pointer">
                                    ✏️ Edit
                                </button>
                                <form method="POST" action="{{ $deleteModUrl }}" onsubmit="return confirm('Delete this item?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Delete" class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 font-black text-[11px] cursor-pointer">
                                        🗑️
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    @if($isTeacherOrAdmin)
                        <div id="edit-mod-box-{{ $mod->id }}" class="hidden p-3.5 rounded-2xl bg-[#F2FAFF] border-2 border-[#7DD3FC]">
                            <form method="POST" action="{{ $updateModUrl }}" enctype="multipart/form-data" class="space-y-3">
                                @csrf
                                @method('PUT')

                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                    <div class="sm:col-span-6">
                                        <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Item Title *</label>
                                        <input type="text" name="title" value="{{ $mod->title }}" required
                                               class="w-full px-3 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                                    </div>
                                    @if($hasModuleSectionsTable && $hasModuleSectionFk)
                                        <div class="sm:col-span-6">
                                            <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Module Folder</label>
                                            <select name="module_section_id"
                                                    class="w-full px-3 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                                                <option value="">📌 General Resources</option>
                                                @foreach($moduleSections as $secOpt)
                                                    <option value="{{ $secOpt->id }}" @selected((int) $mod->module_section_id === (int) $secOpt->id)>
                                                        Module {{ $secOpt->position }}: {{ $secOpt->title }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>

                                <div>
                                    <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Details / Note</label>
                                    <input type="text" name="description" value="{{ $mod->description }}"
                                           class="w-full px-3 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-brand-text">
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <input type="file" id="edit-mod-file-{{ $mod->id }}" name="file" class="hidden"
                                               onchange="document.getElementById('edit-mod-file-name-{{ $mod->id }}').textContent = this.files[0] ? ('🔄 ' + this.files[0].name) : 'Keep current: {{ addslashes((string) $mod->file_name) }}'">
                                        <button type="button" onclick="document.getElementById('edit-mod-file-{{ $mod->id }}').click()"
                                                class="px-3 py-1.5 rounded-xl bg-white hover:bg-sky-100 border border-[#7DD3FC] text-[#0066D6] font-black text-[11px] cursor-pointer shrink-0">
                                            📎 Replace File
                                        </button>
                                        <span id="edit-mod-file-name-{{ $mod->id }}" class="text-[11px] font-bold text-slate-500 truncate">
                                            Keep current: {{ $mod->file_name }}
                                        </span>
                                    </div>

                                    <div class="flex items-center gap-1.5">
                                        <button type="button"
                                                onclick="document.getElementById('edit-mod-box-{{ $mod->id }}')?.classList.add('hidden')"
                                                class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 text-slate-600 font-black text-[11px] cursor-pointer">
                                            Cancel
                                        </button>
                                        <button type="submit" class="btn-tactile-primary text-[11px] py-1.5 px-3.5 cursor-pointer">
                                            💾 Save
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    @endif
                </div>
            @empty
                <div class="px-5 py-6 text-center text-xs font-bold text-slate-400">
                    No uncategorized files in General Resources.
                </div>
            @endforelse
        </div>
    </div>

    <!-- Numbered Module Section Cards -->
    @forelse($moduleSections as $section)
        @php
            $updateSectionUrl = \Illuminate\Support\Facades\Route::has('module-sections.update')
                ? route('module-sections.update', $section->id)
                : url("/module-sections/{$section->id}");
            $destroySectionUrl = \Illuminate\Support\Facades\Route::has('module-sections.destroy')
                ? route('module-sections.destroy', $section->id)
                : url("/module-sections/{$section->id}");
        @endphp

        <div class="card-tactile bg-white border-3 border-[#B8E2F8] hover:border-[#0066D6] transition-colors p-0 overflow-hidden">
            <div class="px-5 py-4 bg-gradient-to-r from-[#EBF5FF] via-[#F2FAFF] to-white flex flex-wrap items-center justify-between gap-3">
                <button type="button" onclick="toggleModuleSection('{{ $section->id }}')"
                        class="flex items-center gap-3 text-left cursor-pointer group min-w-0 flex-1">
                    <span id="chevron-{{ $section->id }}"
                          class="w-8 h-8 rounded-xl border-2 border-[#7DD3FC] bg-white group-hover:bg-sky-100 text-[#0066D6] flex items-center justify-center shrink-0 transition-transform duration-200 rotate-90">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-[#0066D6] text-white font-black text-[10px] uppercase">
                                Module {{ $section->position }}
                            </span>
                            <h3 class="font-display text-base sm:text-lg font-bold text-brand-text truncate">
                                {{ $section->title }}
                            </h3>
                            <span class="px-2 py-0.5 rounded-full bg-white border border-[#B8E2F8] text-[#0066D6] text-[10px] font-black">
                                {{ $section->modules->count() }} {{ \Illuminate\Support\Str::plural('file', $section->modules->count()) }}
                            </span>
                        </div>
                    </div>
                </button>

                @if($isTeacherOrAdmin)
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <button type="button"
                                onclick="document.getElementById('add-item-box-{{ $section->id }}')?.classList.toggle('hidden')"
                                class="px-3 py-1.5 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-xs cursor-pointer">
                            + Add Content
                        </button>
                        <button type="button"
                                onclick="document.getElementById('rename-section-box-{{ $section->id }}')?.classList.toggle('hidden')"
                                class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-amber-50 border-2 border-[#B8E2F8] text-brand-text font-black text-xs cursor-pointer">
                            ✏️ Edit Module
                        </button>
                        <form method="POST" action="{{ $destroySectionUrl }}" onsubmit="return confirm('Delete this module group? Files inside will move to General.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Delete Module" class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 font-black text-xs cursor-pointer">
                                🗑️
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            @if($isTeacherOrAdmin)
                <div id="rename-section-box-{{ $section->id }}" class="hidden px-5 py-4 bg-amber-50 border-t-2 border-dashed border-amber-300">
                    <form method="POST" action="{{ $updateSectionUrl }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                        @csrf
                        @method('PUT')
                        <div class="sm:col-span-2">
                            <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Module #</label>
                            <input type="number" name="position" min="0" max="999" value="{{ $section->position }}" required
                                   class="w-full px-3 py-1.5 rounded-xl border-2 border-amber-300 bg-white font-black text-xs text-brand-text">
                        </div>
                        <div class="sm:col-span-5">
                            <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Module Title</label>
                            <input type="text" name="title" value="{{ $section->title }}" required
                                   class="w-full px-3 py-1.5 rounded-xl border-2 border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Subtitle / Notes</label>
                            <input type="text" name="notes" value="{{ $section->notes }}"
                                   class="w-full px-3 py-1.5 rounded-xl border-2 border-amber-300 bg-white font-bold text-xs text-brand-text">
                        </div>
                        <div class="sm:col-span-2 flex gap-1.5">
                            <button type="submit" class="flex-1 py-1.5 px-3 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-xs cursor-pointer">
                                Save
                            </button>
                            <button type="button"
                                    onclick="document.getElementById('rename-section-box-{{ $section->id }}')?.classList.add('hidden')"
                                    class="py-1.5 px-2.5 rounded-xl bg-white border border-amber-300 text-amber-900 font-black text-xs cursor-pointer">
                                ✕
                            </button>
                        </div>
                    </form>
                </div>

                <div id="add-item-box-{{ $section->id }}" class="hidden px-5 py-4 bg-[#F8FCFF] border-t-2 border-dashed border-[#B8E2F8]">
                    <form method="POST" action="{{ $storeModuleAction }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <input type="hidden" name="class_id" value="{{ $classroom->id }}">
                        <input type="hidden" name="module_section_id" value="{{ $section->id }}">

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                            <div class="sm:col-span-6">
                                <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Item Title *</label>
                                <input type="text" name="title" required placeholder="e.g. Video: Lesson 1 or Slides: Overview"
                                       class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                            </div>
                            <div class="sm:col-span-6">
                                <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Details / Due Note (Optional)</label>
                                <input type="text" name="description" placeholder="e.g. Read before Friday's quiz"
                                       class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-brand-text">
                            </div>
                        </div>

                        <div>
                            <input type="file" id="mod-picker-{{ $section->id }}" name="file" required
                                   accept=".pdf,.txt,.md,.csv,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.mp4,.webm,.mov,.avi,.mkv,.mp3,.wav,.m4a,.ogg,.aac,.flac,.jpg,.jpeg,.png,.webp,.gif,.bmp"
                                   class="hidden"
                                   onchange="document.getElementById('mod-file-label-{{ $section->id }}').textContent = this.files[0] ? ('📄 ' + this.files[0].name) : 'No file selected'">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <button type="button" onclick="document.getElementById('mod-picker-{{ $section->id }}').click()"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#E0F2FE] hover:bg-[#BAE6FD] border-2 border-[#7DD3FC] text-[#0066D6] font-black text-xs cursor-pointer">
                                    <span>📎</span>
                                    <span>+ Choose File</span>
                                </button>
                                <span id="mod-file-label-{{ $section->id }}" class="text-xs font-bold text-slate-500 truncate">No file selected</span>
                            </div>
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button"
                                    onclick="document.getElementById('add-item-box-{{ $section->id }}')?.classList.add('hidden')"
                                    class="px-3.5 py-1.5 rounded-xl bg-white border-2 border-[#B8E2F8] text-slate-600 font-black text-xs cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit" class="btn-tactile-primary text-xs py-1.5 px-4 cursor-pointer">
                                📤 Upload to Module {{ $section->position }}
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            <div id="section-body-{{ $section->id }}" class="module-section-body">
                @if(!empty($section->notes))
                    <div class="px-5 py-2.5 bg-[#F8FCFF] border-t border-[#D4F1FC] text-xs font-bold text-slate-600">
                        💡 {{ $section->notes }}
                    </div>
                @endif

                <div class="border-t-2 border-dashed border-slate-100 divide-y-2 divide-dashed divide-slate-100">
                    @forelse($section->modules as $mod)
                        @php
                            $readUrl = route('modules.read', $mod->id);
                            $viewUrl = route('modules.view', $mod->id);
                            $downloadUrl = route('modules.download', $mod->id);
                            $modExt = strtolower((string) ($mod->file_type ?: pathinfo((string) $mod->file_name, PATHINFO_EXTENSION)));
                            $updateModUrl = \Illuminate\Support\Facades\Route::has('modules.update')
                                ? route('modules.update', $mod->id)
                                : url("/modules/{$mod->id}");
                            $deleteModUrl = \Illuminate\Support\Facades\Route::has('modules.destroy')
                                ? route('modules.destroy', $mod->id)
                                : url("/modules/{$mod->id}");
                        @endphp

                        <div class="px-5 py-3.5 hover:bg-[#F8FCFF] transition space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="flex items-start gap-3 min-w-0">
                                    <x-file-ext-badge :file="$mod->file_path" :name="$mod->file_name" class="mt-0.5 shrink-0" />
                                    <div class="min-w-0">
                                        <button type="button"
                                                data-view-url="{{ $viewUrl }}"
                                                data-download-url="{{ $downloadUrl }}"
                                                data-read-url="{{ $readUrl }}"
                                                data-title="{{ $mod->title }}"
                                                data-ext="{{ $modExt }}"
                                                data-module-id="{{ $mod->id }}"
                                                onclick="openClassroomViewer(this)"
                                                class="font-display font-bold text-sm text-[#0066D6] hover:underline block truncate text-left cursor-pointer">
                                            {{ $mod->title }}
                                        </button>
                                        @if(!empty($mod->description))
                                            <p class="text-xs font-bold text-slate-500 mt-0.5">{{ $mod->description }}</p>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                                    <button type="button"
                                            data-view-url="{{ $viewUrl }}"
                                            data-download-url="{{ $downloadUrl }}"
                                            data-read-url="{{ $readUrl }}"
                                            data-title="{{ $mod->title }}"
                                            data-ext="{{ $modExt }}"
                                            data-module-id="{{ $mod->id }}"
                                            onclick="openClassroomViewer(this)"
                                            class="px-3 py-1.5 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-[11px] cursor-pointer">
                                        👁️ Mini Viewer
                                    </button>
                                    <a href="{{ $readUrl }}"
                                       class="px-3 py-1.5 rounded-xl bg-lime-500 hover:bg-lime-600 text-white font-black text-[11px]">
                                        🤖 Full Reader
                                    </a>
                                    <a href="{{ $downloadUrl }}" title="Download {{ $mod->file_name }}"
                                       class="px-2.5 py-1.5 rounded-xl bg-[#F2FAFF] hover:bg-[#E0F2FE] border border-[#B8E2F8] text-[#0066D6] font-black text-[11px]">
                                        ⬇️
                                    </a>
                                    @if($isTeacherOrAdmin)
                                        <button type="button"
                                                onclick="document.getElementById('edit-mod-box-{{ $mod->id }}')?.classList.toggle('hidden')"
                                                class="px-2.5 py-1.5 rounded-xl bg-sky-50 hover:bg-sky-100 border border-sky-200 text-[#0066D6] font-black text-[11px] cursor-pointer">
                                            ✏️ Edit
                                        </button>
                                        <form method="POST" action="{{ $deleteModUrl }}" onsubmit="return confirm('Delete this item from the module?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="Delete" class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 font-black text-[11px] cursor-pointer">
                                                🗑️
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>

                            <!-- INLINE EDIT MODULE ITEM FORM (TEACHER ONLY) -->
                            @if($isTeacherOrAdmin)
                                <div id="edit-mod-box-{{ $mod->id }}" class="hidden p-3.5 rounded-2xl bg-[#F2FAFF] border-2 border-[#7DD3FC]">
                                    <form method="POST" action="{{ $updateModUrl }}" enctype="multipart/form-data" class="space-y-3">
                                        @csrf
                                        @method('PUT')

                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                            <div class="sm:col-span-6">
                                                <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Item Title *</label>
                                                <input type="text" name="title" value="{{ $mod->title }}" required
                                                       class="w-full px-3 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                                            </div>
                                            @if($hasModuleSectionsTable && $hasModuleSectionFk)
                                                <div class="sm:col-span-6">
                                                    <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Module Folder</label>
                                                    <select name="module_section_id"
                                                            class="w-full px-3 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                                                        <option value="">📌 General Resources</option>
                                                        @foreach($moduleSections as $secOpt)
                                                            <option value="{{ $secOpt->id }}" @selected((int) $mod->module_section_id === (int) $secOpt->id)>
                                                                Module {{ $secOpt->position }}: {{ $secOpt->title }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            @endif
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Details / Note</label>
                                            <input type="text" name="description" value="{{ $mod->description }}"
                                                   class="w-full px-3 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-brand-text">
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <input type="file" id="edit-mod-file-{{ $mod->id }}" name="file" class="hidden"
                                                       onchange="document.getElementById('edit-mod-file-name-{{ $mod->id }}').textContent = this.files[0] ? ('🔄 ' + this.files[0].name) : 'Keep current: {{ addslashes((string) $mod->file_name) }}'">
                                                <button type="button" onclick="document.getElementById('edit-mod-file-{{ $mod->id }}').click()"
                                                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-sky-100 border border-[#7DD3FC] text-[#0066D6] font-black text-[11px] cursor-pointer shrink-0">
                                                    📎 Replace File
                                                </button>
                                                <span id="edit-mod-file-name-{{ $mod->id }}" class="text-[11px] font-bold text-slate-500 truncate">
                                                    Keep current: {{ $mod->file_name }}
                                                </span>
                                            </div>

                                            <div class="flex items-center gap-1.5">
                                                <button type="button"
                                                        onclick="document.getElementById('edit-mod-box-{{ $mod->id }}')?.classList.add('hidden')"
                                                        class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 text-slate-600 font-black text-[11px] cursor-pointer">
                                                    Cancel
                                                </button>
                                                <button type="submit" class="btn-tactile-primary text-[11px] py-1.5 px-3.5 cursor-pointer">
                                                    💾 Save
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="px-6 py-8 text-center">
                            <div class="text-3xl mb-1.5">📂</div>
                            <p class="text-xs font-bold text-slate-500">
                                No content posted in <strong>Module {{ $section->position }}: {{ $section->title }}</strong> yet.
                            </p>
                            @if($isTeacherOrAdmin)
                                <p class="text-[11px] font-bold text-slate-400 mt-1">
                                    Click <strong>+ Add Content</strong> above to upload PDFs, TXT, videos, audio, or pictures.
                                </p>
                            @endif
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    @empty
        @if($uncategorizedModules->isEmpty())
            <div class="card-tactile bg-white text-center py-12 px-6">
                <div class="text-5xl mb-3">📚</div>
                <h3 class="font-display text-xl font-bold text-brand-text">No Course Modules Yet</h3>
                <p class="text-xs sm:text-sm font-bold text-slate-500 max-w-md mx-auto mt-1">
                    {{ $isTeacherOrAdmin
                        ? 'Click "➕ New Module" above to create your first lesson module (such as Prelim or Week 1).'
                        : 'Your teacher has not uploaded any course modules yet.' }}
                </p>
            </div>
        @endif
    @endforelse
</div>

<!-- TAB 3: QUIZZES TABLE -->
<div id="ws-panel-assessments" class="{{ $activeTab === 'assessments' ? '' : 'hidden' }} card-tactile bg-white mb-6">
    <div class="flex items-center justify-between pb-3 mb-4 border-b-2 border-dashed border-slate-100">
        <div>
            <h2 class="font-display text-lg font-bold text-brand-text">📝 Class Quizzes &amp; Assessments</h2>
            <p class="text-xs font-bold text-slate-500">All quizzes assigned to {{ $classroom->name }}.</p>
        </div>
        @if($isTeacherOrAdmin && $createQuizUrl)
            <a href="{{ $createQuizUrl }}" class="btn-tactile-primary text-xs py-2 px-4">
                ➕ New Quiz
            </a>
        @endif
    </div>

    @if($quizzes->count() > 0)
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b-2 border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-400">
                        <th class="py-2.5 px-3">Quiz Title</th>
                        <th class="py-2.5 px-3">Status</th>
                        <th class="py-2.5 px-3">Created</th>
                        <th class="py-2.5 px-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs font-bold">
                    @foreach($quizzes as $qz)
                        @php
                            $showQuizUrl = \Illuminate\Support\Facades\Route::has('quiz.show')
                                ? route('quiz.show', $qz->id)
                                : url("/quiz/{$qz->id}");
                        @endphp
                        <tr class="hover:bg-[#F8FCFF]">
                            <td class="py-3 px-3 font-black text-brand-text">🧩 {{ $qz->title }}</td>
                            <td class="py-3 px-3">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black {{ $qz->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $qz->published_at ? 'Published' : 'Draft' }}
                                </span>
                            </td>
                            <td class="py-3 px-3 text-slate-500">{{ optional($qz->created_at)->format('M d, Y') }}</td>
                            <td class="py-3 px-3 text-right">
                                <a href="{{ $showQuizUrl }}" class="text-[#0066D6] font-black hover:underline">
                                    {{ $isTeacherOrAdmin ? 'Manage / Results' : 'Take Quiz' }} &rarr;
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-xs font-bold text-slate-400 text-center py-8">No quizzes posted in this class yet.</p>
    @endif
</div>

<!-- TAB 4: ENROLLED STUDENTS GRID -->
<div id="ws-panel-students" class="{{ $activeTab === 'students' ? '' : 'hidden' }} card-tactile bg-white mb-6">
    <div class="flex items-center justify-between pb-3 mb-4 border-b-2 border-dashed border-slate-100">
        <div>
            <h2 class="font-display text-lg font-bold text-brand-text">👥 Enrolled Students ({{ $approvedStudents->count() }})</h2>
            <p class="text-xs font-bold text-slate-500">Approved learner roster for {{ $classroom->name }}.</p>
        </div>
    </div>

    @if($approvedStudents->count() > 0)
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3.5">
            @foreach($approvedStudents as $st)
                <div class="p-4 rounded-2xl border-2 border-[#D4F1FC] bg-[#F8FCFF] flex flex-col items-center text-center">
                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-[#0066D6] to-[#1DC4DF] text-white font-black text-base flex items-center justify-center mb-2 shadow-2xs">
                        {{ strtoupper(substr((string) $st->first_name, 0, 1) . substr((string) $st->last_name, 0, 1)) }}
                    </div>
                    <div class="font-black text-xs text-brand-text">{{ $st->first_name }} {{ $st->last_name }}</div>
                    <div class="text-[11px] font-bold text-slate-500 mt-0.5">{{ $st->section ?: 'No section' }}</div>
                </div>
            @endforeach
        </div>
    @else
        <p class="text-xs font-bold text-slate-400 text-center py-8">No approved students enrolled yet.</p>
    @endif
</div>

<!-- TAB 5: CLASS INFO, SCHEDULE & QR INVITE -->
<div id="ws-panel-info" class="{{ $activeTab === 'info' ? '' : 'hidden' }} card-tactile bg-white mb-6">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
        <div class="space-y-3">
            <span class="inline-block px-3 py-0.5 rounded-full bg-[#E0F7FC] text-[#0066D6] font-black text-[10px] uppercase tracking-wider">
                Classroom Details
            </span>
            <h2 class="font-display text-xl font-bold text-brand-text">{{ $classroom->name }}</h2>
            <p class="text-xs font-bold text-slate-600">{{ $classroom->description ?: 'No class description added.' }}</p>

            <div class="p-4 rounded-2xl bg-[#F2FAFF] border-2 border-[#B8E2F8] space-y-2 text-xs font-extrabold text-brand-text">
                <div>📘 Subject: <span class="text-[#0066D6]">{{ ucfirst($classroom->subject ?? 'General') }}</span></div>
                <div>🏷️ Section: <span>{{ $classroom->section ?? 'All Sections' }}</span></div>
                <div>🗓️ Schedule: <span class="text-[#0066D6]">{{ $formattedSchedule }}</span></div>
                <div>🔑 Join Code: <span class="tracking-widest text-brand-purple">{{ $joinCode }}</span></div>
            </div>
        </div>

        <div class="p-5 rounded-3xl bg-[#F2FAFF] border-3 border-[#B8E2F8] text-center">
            <div class="text-xs font-black text-[#0066D6] uppercase mb-2">📱 Scannable Student QR Invite</div>
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data={{ urlencode($joinUrl) }}"
                 alt="Classroom QR"
                 class="w-44 h-44 mx-auto rounded-2xl bg-white p-2 border border-sky-200 mb-2">
            <div class="text-[11px] font-bold text-slate-500 break-all select-all">{{ $joinUrl }}</div>
        </div>
    </div>
</div>

<!-- UNIVERSAL MINI DOCUMENT / PDF VIEWER + AI STUDY BUDDY MODAL (STUDENTS & TEACHERS) -->
<div id="bb-classroom-viewer-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#0D2B4E]/65 backdrop-blur-xs p-3 sm:p-5">
    <div class="w-full max-w-6xl h-[88vh] bg-white border-4 border-[#B8E2F8] rounded-[28px] shadow-2xl flex flex-col overflow-hidden">
        <!-- Modal Header -->
        <div class="px-4 sm:px-6 py-3 bg-[#F2FAFF] border-b-3 border-[#B8E2F8] flex items-center justify-between gap-3 shrink-0">
            <div class="flex items-center gap-2 min-w-0">
                <span id="bb-cv-badge" class="px-2.5 py-1 rounded-full bg-sky-100 border border-sky-300 text-[#0066D6] font-black text-[10px] uppercase shrink-0">
                    📄 Mini Viewer
                </span>
                <h3 id="bb-cv-title" class="font-display text-base sm:text-lg font-bold text-brand-text truncate">
                    Document Preview
                </h3>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <a id="bb-cv-full-reader-btn" href="#"
                   class="hidden px-3 py-1.5 rounded-xl bg-lime-500 hover:bg-lime-600 text-white font-black text-xs">
                    📖 Full Page
                </a>
                <a id="bb-cv-download-btn" href="#"
                   class="px-3 py-1.5 rounded-xl bg-white hover:bg-[#E0F2FE] border-2 border-[#B8E2F8] text-[#0066D6] font-black text-xs">
                    ⬇️ Download
                </a>
                <button type="button" onclick="closeClassroomViewer()"
                        class="w-9 h-9 rounded-xl bg-white hover:bg-rose-50 border-2 border-[#B8E2F8] text-slate-600 hover:text-rose-600 font-black cursor-pointer">
                    ✕
                </button>
            </div>
        </div>

        <!-- Split Body: Left Mini Viewer + Right AI Study Buddy -->
        <div class="flex-1 grid grid-cols-1 lg:grid-cols-12 min-h-0">
            <!-- Left 7 Cols: Adaptive Preview Pane -->
            <div id="bb-cv-media-pane" class="lg:col-span-7 bg-slate-100 border-b-3 lg:border-b-0 lg:border-r-3 border-[#B8E2F8] flex flex-col min-h-[38vh] lg:min-h-0 overflow-hidden">
                <!-- Populated dynamically via openClassroomViewer() -->
            </div>

            <!-- Right 5 Cols: AI Study Buddy -->
            <div class="lg:col-span-5 flex flex-col bg-white min-h-0">
                <div class="px-4 py-2.5 bg-gradient-to-r from-[#EBF5FF] to-[#ECFCCB] border-b-2 border-dashed border-[#B8E2F8] flex items-center justify-between shrink-0">
                    <span class="font-display font-bold text-xs sm:text-sm text-[#0066D6]">🤖 AI Study Buddy</span>
                    <span class="px-2 py-0.5 rounded-full bg-white border border-sky-200 text-[10px] font-black text-brand-coral">
                        Ask About This Lesson
                    </span>
                </div>

                <div id="bb-cv-chat-box" class="flex-1 overflow-y-auto p-3.5 bg-[#F3F9FF] space-y-2.5 min-h-0">
                    <!-- Chat bubbles -->
                </div>

                <div id="bb-cv-suggestions" class="px-3 pt-2 pb-1 bg-white flex flex-wrap gap-1.5 shrink-0">
                    <button type="button" onclick="useClassroomViewerSuggestion('Summarize this lesson clearly')"
                            class="px-2.5 py-1 rounded-full bg-[#F2FAFF] hover:bg-[#DBEAFE] border border-[#B8E2F8] text-[#0066D6] font-black text-[10px] cursor-pointer">
                        ✨ Summarize
                    </button>
                    <button type="button" onclick="useClassroomViewerSuggestion('What are the key terms and definitions?')"
                            class="px-2.5 py-1 rounded-full bg-[#F2FAFF] hover:bg-[#DBEAFE] border border-[#B8E2F8] text-[#0066D6] font-black text-[10px] cursor-pointer">
                        🔤 Key Terms
                    </button>
                    <button type="button" onclick="useClassroomViewerSuggestion('Quiz me with 3 practice questions')"
                            class="px-2.5 py-1 rounded-full bg-[#F2FAFF] hover:bg-[#DBEAFE] border border-[#B8E2F8] text-[#0066D6] font-black text-[10px] cursor-pointer">
                        🎯 Quiz Me (3)
                    </button>
                </div>

                <form id="bb-cv-chat-form" onsubmit="sendClassroomViewerAi(event)"
                      class="p-3 bg-white border-t-2 border-dashed border-[#B8E2F8] flex items-center gap-2 shrink-0">
                    <input type="text" id="bb-cv-chat-input"
                           placeholder="Ask a question about this lesson..."
                           autocomplete="off"
                           class="flex-1 px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F3F9FF] focus:bg-white focus:border-[#0066D6] font-bold text-xs text-brand-text outline-none">
                    <button type="submit" id="bb-cv-chat-send"
                            class="btn-tactile-primary text-xs py-2 px-4 shrink-0 cursor-pointer">
                        Send 🚀
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- QR JOIN MODAL -->
<div id="qr-join-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#0D2B4E]/55 backdrop-blur-xs p-4">
    <div class="relative w-full max-w-sm bg-white border-4 border-[#B3E5FC] rounded-[30px] p-6 text-center shadow-2xl">
        <button type="button"
                onclick="document.getElementById('qr-join-modal')?.classList.add('hidden')"
                class="absolute top-4 right-4 w-8 h-8 rounded-full bg-[#F2FAFF] text-[#3E5A7A] font-black cursor-pointer">
            ✕
        </button>
        <span class="inline-block px-3 py-0.5 rounded-full bg-[#E0F7FC] text-[#0066D6] font-black text-[10px] uppercase mb-2">
            Instant Class Invite
        </span>
        <h3 class="font-display text-lg font-bold text-brand-text mb-1">{{ $classroom->name }}</h3>
        <p class="text-xs font-bold text-slate-500 mb-4">Scan with a phone camera or share the link below.</p>

        <img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data={{ urlencode($joinUrl) }}"
             alt="QR Code"
             class="w-48 h-48 mx-auto rounded-2xl border-2 border-[#B8E2F8] p-2 bg-white mb-3">

        <div class="p-2.5 rounded-xl bg-[#F2FAFF] border border-[#B8E2F8] text-[11px] font-extrabold text-[#0066D6] break-all select-all mb-2">
            {{ $joinUrl }}
        </div>
        <div class="text-xs font-black text-slate-500">
            Code: <span class="text-brand-purple tracking-widest">{{ $joinCode }}</span>
        </div>
    </div>
</div>

<!-- EDIT CLASSROOM MODAL (TEACHER ONLY) -->
@if($isTeacherOrAdmin)
    <div id="edit-classroom-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#0D2B4E]/55 backdrop-blur-xs p-4">
        <div class="relative w-full max-w-lg max-h-[90vh] overflow-y-auto bg-white border-4 border-[#B3E5FC] rounded-[30px] p-6 shadow-2xl">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-display text-xl font-bold text-brand-text">⚙️ Edit Classroom</h2>
                <button type="button"
                        onclick="document.getElementById('edit-classroom-modal')?.classList.add('hidden')"
                        class="w-8 h-8 rounded-full bg-[#F2FAFF] text-[#3E5A7A] font-black cursor-pointer">
                    ✕
                </button>
            </div>

            <form method="POST" action="{{ $updateClassAction }}" class="space-y-3.5">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Classroom Name *</label>
                    <input type="text" name="name" value="{{ old('name', $classroom->name) }}" required
                           class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Subject *</label>
                        <select name="subject" required
                                class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text">
                            <option value="Math" @selected(strcasecmp(old('subject', $classroom->subject), 'Math') === 0)>Mathematics</option>
                            <option value="English" @selected(strcasecmp(old('subject', $classroom->subject), 'English') === 0)>English</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Section</label>
                        <input type="text" name="section" value="{{ old('section', $classroom->section) }}"
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text">
                    </div>
                </div>

                <div class="p-3 rounded-2xl bg-[#F2FAFF] border-2 border-[#B8E2F8] space-y-2.5">
                    <label class="block text-[11px] font-black uppercase text-[#0066D6]">🗓️ Class Date &amp; Time</label>
                    <div>
                        <label class="block text-[10px] font-black uppercase text-slate-500 mb-0.5">Class Date</label>
                        <input type="date" name="schedule_date" value="{{ $scheduleDateVal }}"
                               class="w-full px-2.5 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $day)
                            <label class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border-2 border-[#B8E2F8] text-xs font-black text-brand-text cursor-pointer select-none">
                                <input type="checkbox" name="schedule_days[]" value="{{ $day }}" @checked(in_array($day, $selectedDays, true)) class="accent-[#0066D6]">
                                <span>{{ $day }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-black uppercase text-slate-500 mb-0.5">Start Time</label>
                            <input type="time" name="start_time" value="{{ old('start_time', $classroom->start_time ? substr($classroom->start_time, 0, 5) : '') }}"
                                   class="w-full px-2.5 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                        </div>
                        <div>
                            <label class="block text-[10px] font-black uppercase text-slate-500 mb-0.5">End Time</label>
                            <input type="time" name="end_time" value="{{ old('end_time', $classroom->end_time ? substr($classroom->end_time, 0, 5) : '') }}"
                                   class="w-full px-2.5 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Description</label>
                    <textarea name="description" rows="2"
                              class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-xs text-brand-text">{{ old('description', $classroom->description) }}</textarea>
                </div>

                <div class="pt-2 flex items-center justify-between gap-2">
                    <button type="submit" class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        💾 Save Changes
                    </button>
                    <button type="button"
                            onclick="document.getElementById('edit-classroom-modal')?.classList.add('hidden')"
                            class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-black text-xs cursor-pointer">
                        Cancel
                    </button>
                </div>
            </form>

            <form method="POST" action="{{ $destroyClassAction }}" onsubmit="return confirm('Permanently delete this classroom?');"
                  class="mt-4 pt-3 border-t-2 border-dashed border-rose-100 text-right">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-xs font-black text-rose-600 hover:underline cursor-pointer">
                    🗑️ Delete Classroom
                </button>
            </form>
        </div>
    </div>
@endif

@if($isTeacherOrAdmin)
    @include('partials.submission-viewer-modal')
@endif

<script>
    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[m]);
    }

    function formatFileSize(bytes) {
        if (bytes >= 1048576) {
            return (bytes / 1048576).toFixed(1) + ' MB';
        }
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    // =========================================================================
    // UNIVERSAL MINI DOCUMENT / PDF VIEWER + AI STUDY BUDDY MODAL
    // =========================================================================
    let activeViewerModuleId = null;
    let activeViewerHistory = [];

    function openClassroomViewer(btn) {
        const modal       = document.getElementById('bb-classroom-viewer-modal');
        const mediaPane   = document.getElementById('bb-cv-media-pane');
        const titleEl     = document.getElementById('bb-cv-title');
        const badgeEl     = document.getElementById('bb-cv-badge');
        const downloadBtn = document.getElementById('bb-cv-download-btn');
        const fullBtn     = document.getElementById('bb-cv-full-reader-btn');
        const chatBox     = document.getElementById('bb-cv-chat-box');
        const chatInput   = document.getElementById('bb-cv-chat-input');
        const chatSend    = document.getElementById('bb-cv-chat-send');
        const suggestions = document.getElementById('bb-cv-suggestions');

        if (!modal || !mediaPane) return;

        const viewUrl     = btn.getAttribute('data-view-url') || '';
        const downloadUrl = btn.getAttribute('data-download-url') || viewUrl;
        const readUrl     = btn.getAttribute('data-read-url') || '';
        const title       = btn.getAttribute('data-title') || 'Document Preview';
        const ext         = (btn.getAttribute('data-ext') || '').toLowerCase();
        const modIdRaw    = btn.getAttribute('data-module-id') || '';

        activeViewerModuleId = modIdRaw ? Number(modIdRaw) : null;
        activeViewerHistory  = [];

        titleEl.textContent = title;
        downloadBtn.href = downloadUrl;

        if (readUrl) {
            fullBtn.href = readUrl;
            fullBtn.classList.remove('hidden');
        } else {
            fullBtn.classList.add('hidden');
        }

        const isVideo = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'].includes(ext);
        const isAudio = ['mp3', 'wav', 'm4a', 'flac', 'aac', 'wma', 'opus'].includes(ext);
        const isImage = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'].includes(ext);
        const isInlineDoc = ['pdf', 'txt', 'md', 'csv', 'json', 'log'].includes(ext);

        if (isVideo) {
            badgeEl.textContent = '🎬 Video Player';
            mediaPane.innerHTML = `
                <div class="flex-1 bg-slate-950 flex items-center justify-center p-2 min-h-0">
                    <video controls playsinline preload="metadata" class="w-full h-full max-h-full rounded-xl">
                        <source src="${escapeHtml(viewUrl)}">
                        Your browser does not support video playback.
                    </video>
                </div>`;
        } else if (isAudio) {
            badgeEl.textContent = '🎧 Audio Player';
            mediaPane.innerHTML = `
                <div class="flex-1 bg-gradient-to-b from-[#F2FAFF] to-white flex flex-col items-center justify-center p-6 text-center gap-4">
                    <div class="w-20 h-20 rounded-3xl bg-sky-100 border-3 border-[#B8E2F8] flex items-center justify-center text-4xl">🎧</div>
                    <div class="font-display text-base font-bold text-brand-text">${escapeHtml(title)}</div>
                    <audio controls preload="metadata" class="w-full max-w-md">
                        <source src="${escapeHtml(viewUrl)}">
                    </audio>
                </div>`;
        } else if (isImage) {
            badgeEl.textContent = '🖼️ Image Viewer';
            mediaPane.innerHTML = `
                <div class="flex-1 bg-slate-100 overflow-auto flex items-center justify-center p-4 min-h-0">
                    <img src="${escapeHtml(viewUrl)}" alt="${escapeHtml(title)}" class="max-w-full max-h-full object-contain rounded-xl shadow-sm bg-white">
                </div>`;
        } else if (isInlineDoc) {
            badgeEl.textContent = ext === 'pdf' ? '📕 Mini PDF Viewer' : '📝 Text Reader';
            mediaPane.innerHTML = `
                <iframe src="${escapeHtml(viewUrl)}#toolbar=1&navpanes=0" title="${escapeHtml(title)}" class="w-full h-full flex-1 border-0 bg-white"></iframe>`;
        } else {
            badgeEl.textContent = `📘 ${ext ? ext.toUpperCase() : 'Document'}`;
            mediaPane.innerHTML = `
                <div class="flex-1 bg-gradient-to-b from-[#F2FAFF] to-white flex flex-col items-center justify-center p-6 text-center gap-4">
                    <div class="w-20 h-20 rounded-3xl bg-sky-100 border-3 border-[#B8E2F8] flex items-center justify-center text-4xl">📘</div>
                    <div class="font-display text-base font-bold text-brand-text">${escapeHtml(title)}</div>
                    <p class="text-xs font-bold text-slate-600 max-w-sm">
                        Browsers cannot render <strong>.${escapeHtml(ext || 'office')}</strong> files directly inside an iframe. Download the file to view it on your device, or ask the AI Study Buddy on the right!
                    </p>
                    <a href="${escapeHtml(downloadUrl)}" class="btn-tactile-primary text-xs py-2.5 px-5">
                        ⬇️ Download ${escapeHtml(ext ? ext.toUpperCase() : 'File')}
                    </a>
                </div>`;
        }

        // Configure AI Study Buddy Pane
        chatBox.innerHTML = '';
        if (activeViewerModuleId) {
            chatInput.disabled = false;
            chatSend.disabled = false;
            chatInput.placeholder = 'Ask a question about this lesson...';
            suggestions.classList.remove('hidden');
            appendViewerAiBubble(`👋 Hi! Read <strong>${escapeHtml(title)}</strong> on the left and ask me anything about it!`, 'bot');
        } else {
            chatInput.disabled = true;
            chatSend.disabled = true;
            chatInput.placeholder = 'AI chat is enabled for Course Module files';
            suggestions.classList.add('hidden');
            appendViewerAiBubble(`📄 Viewing <strong>${escapeHtml(title)}</strong>. Interactive AI Q&A is available on Course Module files in the Modules tab!`, 'bot');
        }

        modal.classList.remove('hidden');
    }

    function closeClassroomViewer() {
        const modal = document.getElementById('bb-classroom-viewer-modal');
        const mediaPane = document.getElementById('bb-cv-media-pane');
        if (modal) modal.classList.add('hidden');
        if (mediaPane) mediaPane.innerHTML = '';
        activeViewerModuleId = null;
        activeViewerHistory = [];
    }

    function speakViewerText(text) {
        if (!('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();
        const utterance = new SpeechSynthesisUtterance(text.replace(/\*\*/g, ''));
        utterance.rate = 0.94;
        utterance.pitch = 1.05;
        window.speechSynthesis.speak(utterance);
    }

    function appendViewerAiBubble(text, role) {
        const chatBox = document.getElementById('bb-cv-chat-box');
        if (!chatBox) return null;

        const bubble = document.createElement('div');
        if (role === 'user') {
            bubble.className = 'ml-auto max-w-[88%] px-3.5 py-2.5 rounded-2xl bg-[#0066D6] text-white font-bold text-xs leading-relaxed shadow-xs whitespace-pre-wrap break-words';
            bubble.textContent = text;
        } else if (role === 'warn') {
            bubble.className = 'mr-auto max-w-[90%] px-3.5 py-2.5 rounded-2xl bg-amber-100 border-2 border-amber-300 text-amber-900 font-bold text-xs leading-relaxed whitespace-pre-wrap break-words';
            bubble.textContent = text;
        } else {
            bubble.className = 'mr-auto max-w-[90%] px-3.5 py-2.5 rounded-2xl bg-white border-2 border-[#B8E2F8] text-brand-text font-bold text-xs leading-relaxed shadow-2xs whitespace-pre-wrap break-words';
            const body = document.createElement('div');
            body.innerHTML = text.startsWith('👋') || text.startsWith('📄')
                ? text
                : escapeHtml(text).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            bubble.appendChild(body);

            if (text !== 'Thinking... 🤔' && !text.startsWith('📄')) {
                const plainText = body.textContent || text;
                const listenBtn = document.createElement('button');
                listenBtn.type = 'button';
                listenBtn.textContent = '🔊 Listen';
                listenBtn.className = 'mt-2 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-[#EBF5FF] border border-[#BAE6FD] text-[#0284C7] text-[10px] font-black cursor-pointer';
                listenBtn.onclick = () => speakViewerText(plainText);
                bubble.appendChild(listenBtn);
            }
        }

        chatBox.appendChild(bubble);
        chatBox.scrollTop = chatBox.scrollHeight;
        return bubble;
    }

    function useClassroomViewerSuggestion(promptText) {
        const chatInput = document.getElementById('bb-cv-chat-input');
        const form = document.getElementById('bb-cv-chat-form');
        if (!chatInput || !form || !activeViewerModuleId) return;
        chatInput.value = promptText;
        form.requestSubmit();
    }

    async function sendClassroomViewerAi(e) {
        e.preventDefault();
        const chatInput = document.getElementById('bb-cv-chat-input');
        const chatSend  = document.getElementById('bb-cv-chat-send');
        const message   = chatInput ? chatInput.value.trim() : '';

        if (!message || !activeViewerModuleId) return;

        appendViewerAiBubble(message, 'user');
        chatInput.value = '';
        chatInput.disabled = true;
        chatSend.disabled = true;

        const typingBubble = appendViewerAiBubble('Thinking... 🤔', 'bot');

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const res = await fetch(`/modules/${activeViewerModuleId}/ai-chat`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    message: message,
                    prompt: message,
                    history: activeViewerHistory.slice(-6)
                })
            });

            const data = await res.json();
            typingBubble?.remove();

            if (data.reply) {
                appendViewerAiBubble(data.reply, 'bot');
                activeViewerHistory.push({ role: 'user', content: message });
                activeViewerHistory.push({ role: 'assistant', content: data.reply });
            } else {
                appendViewerAiBubble(data.error || 'Unable to generate an answer. Please try again.', 'warn');
            }
        } catch (err) {
            typingBubble?.remove();
            appendViewerAiBubble('⚠️ Connection error while contacting the AI Study Buddy.', 'warn');
        } finally {
            chatInput.disabled = false;
            chatSend.disabled = false;
            chatInput.focus();
        }
    }

    // =========================================================================
    // INLINE COMPOSER & POST VALIDATION
    // =========================================================================
    function showComposerAlert(message, focusEl) {
        const box = document.getElementById('composer-inline-alert');
        const text = document.getElementById('composer-inline-alert-text');
        if (text) text.textContent = '⚠️ ' + message;
        if (box) {
            box.classList.remove('hidden');
            box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        if (focusEl) {
            focusEl.classList.add('border-rose-400', 'bg-rose-50');
            focusEl.focus();
        }
    }

    function hideComposerAlert() {
        const box = document.getElementById('composer-inline-alert');
        if (box) box.classList.add('hidden');
    }

    function clearComposerFieldError(el) {
        if (el) {
            el.classList.remove('border-rose-400', 'bg-rose-50');
        }
        hideComposerAlert();
    }

    function validateComposerForm(event) {
        const typeEl    = document.getElementById('composer-post-type');
        const titleEl   = document.getElementById('composer-title-input');
        const contentEl = document.getElementById('composer-content-input');
        const dueEl     = document.getElementById('composer-due-input');

        const type = typeEl ? typeEl.value : 'text';
        const titleVal = titleEl ? titleEl.value.trim() : '';
        const contentVal = contentEl ? contentEl.value.trim() : '';

        if (['assignment', 'file', 'video'].includes(type) && titleVal === '') {
            event.preventDefault();
            const typeLabel = type === 'assignment'
                ? 'Assignment / Activity'
                : (type === 'file' ? 'Learning Material / File' : 'Video Lesson');
            showComposerAlert(`Title is required before posting an ${typeLabel}.`, titleEl);
            return false;
        }

        if (contentVal === '') {
            event.preventDefault();
            showComposerAlert('Instructions / Message is required.', contentEl);
            return false;
        }

        if (type === 'assignment' && dueEl && dueEl.value.trim() === '') {
            event.preventDefault();
            showComposerAlert('Due Date & Time is required for an Assignment / Activity.', dueEl);
            return false;
        }

        if (type === 'file' && composerFiles.length === 0) {
            event.preventDefault();
            showComposerAlert('Please attach at least one file for this Learning Material.', null);
            return false;
        }

        hideComposerAlert();
        return true;
    }

    function validateEditPostForm(event, postId, form) {
        const type = form ? form.getAttribute('data-post-type') : 'text';
        const titleEl = document.getElementById('edit-post-title-' + postId);
        const contentEl = document.getElementById('edit-post-content-' + postId);
        const dueEl = document.getElementById('edit-post-due-' + postId);
        const alertBox = document.getElementById('edit-post-alert-' + postId);

        const showErr = (msg, el) => {
            event.preventDefault();
            if (alertBox) {
                alertBox.textContent = '⚠️ ' + msg;
                alertBox.classList.remove('hidden');
            }
            if (el) {
                el.classList.add('border-rose-400', 'bg-rose-50');
                el.focus();
            }
            return false;
        };

        if (['assignment', 'file', 'video'].includes(type) && titleEl && titleEl.value.trim() === '') {
            return showErr('Title is required for this post.', titleEl);
        }
        if (contentEl && contentEl.value.trim() === '') {
            return showErr('Instructions / Message cannot be empty.', contentEl);
        }
        if (type === 'assignment' && dueEl && dueEl.value.trim() === '') {
            return showErr('Due Date & Time is required for an assignment.', dueEl);
        }

        return true;
    }

    const editPostFilesMap = {};

    function handleEditPostFilesSelected(postId, input) {
        if (!input || !input.files || !input.files.length) return;
        if (!editPostFilesMap[postId]) editPostFilesMap[postId] = [];
        Array.from(input.files).forEach(file => {
            const exists = editPostFilesMap[postId].some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
            if (!exists) editPostFilesMap[postId].push(file);
        });
        input.value = '';
        syncEditPostFiles(postId);
    }

    function removeEditPostFile(postId, idx) {
        if (!editPostFilesMap[postId]) return;
        editPostFilesMap[postId].splice(idx, 1);
        syncEditPostFiles(postId);
    }

    function syncEditPostFiles(postId) {
        const files = editPostFilesMap[postId] || [];
        const hiddenInput = document.getElementById('edit-post-hidden-' + postId);
        const listEl = document.getElementById('edit-post-files-list-' + postId);
        const addLabel = document.getElementById('edit-post-add-label-' + postId);
        if (!hiddenInput || !listEl) return;

        const dt = new DataTransfer();
        files.forEach(file => dt.items.add(file));
        hiddenInput.files = dt.files;

        if (addLabel) addLabel.textContent = files.length > 0 ? '+ Add Another File' : '+ Add File';

        if (files.length === 0) {
            listEl.innerHTML = '';
            listEl.classList.add('hidden');
            return;
        }

        listEl.classList.remove('hidden');
        listEl.innerHTML = files.map((file, idx) => {
            const ext = (file.name.split('.').pop() || 'FILE').toUpperCase();
            return `<div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-[#F2FAFF] border border-[#B8E2F8]">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="px-1.5 py-0.5 rounded bg-sky-100 text-[#0066D6] font-black text-[10px] shrink-0">${escapeHtml(ext)}</span>
                    <span class="text-xs font-extrabold text-brand-text truncate">${escapeHtml(file.name)}</span>
                </div>
                <button type="button" onclick="removeEditPostFile(${postId}, ${idx})" class="w-5 h-5 rounded bg-rose-50 text-rose-600 font-black text-[11px] cursor-pointer shrink-0">✕</button>
            </div>`;
        }).join('');
    }

    function checkStudentSubmissionDeadline(event, form) {
        const dueTsRaw = form ? form.getAttribute('data-due-ts') : '';
        if (dueTsRaw) {
            const dueTs = Number(dueTsRaw);
            if (!Number.isNaN(dueTs) && Date.now() > dueTs) {
                event.preventDefault();
                alert('🔒 Submissions Closed — The deadline for this assignment has already passed.');
                window.location.reload();
                return false;
            }
        }
        return true;
    }

    const composerFiles = [];

    function openComposerFilePicker() {
        const picker = document.getElementById('composer-file-picker');
        if (picker) picker.click();
    }

    function handleComposerFilesSelected(input) {
        if (!input || !input.files || !input.files.length) return;
        Array.from(input.files).forEach(file => {
            const exists = composerFiles.some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
            if (!exists) {
                composerFiles.push(file);
            }
        });
        input.value = '';
        hideComposerAlert();
        syncComposerFilesInput();
    }

    function removeComposerFile(index) {
        composerFiles.splice(index, 1);
        syncComposerFilesInput();
    }

    function syncComposerFilesInput() {
        const hiddenInput = document.getElementById('composer-files-hidden');
        const listEl = document.getElementById('composer-selected-files');
        const btnLabel = document.getElementById('composer-add-file-label');
        const countEl = document.getElementById('composer-file-count');
        if (!hiddenInput || !listEl) return;

        const dt = new DataTransfer();
        composerFiles.forEach(file => dt.items.add(file));
        hiddenInput.files = dt.files;

        if (btnLabel) {
            btnLabel.textContent = composerFiles.length > 0 ? '+ Add Another File' : '+ Add File';
        }
        if (countEl) {
            countEl.textContent = composerFiles.length === 1 ? '1 file attached' : `${composerFiles.length} files attached`;
        }

        if (composerFiles.length === 0) {
            listEl.innerHTML = '';
            listEl.classList.add('hidden');
            return;
        }

        listEl.classList.remove('hidden');
        listEl.innerHTML = composerFiles.map((file, idx) => {
            const ext = (file.name.split('.').pop() || 'FILE').toUpperCase();
            return `<div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-white border-2 border-[#B8E2F8]">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="px-2 py-0.5 rounded-md bg-sky-100 text-[#0066D6] font-black text-[10px] shrink-0">${escapeHtml(ext)}</span>
                    <span class="text-xs font-extrabold text-brand-text truncate">${escapeHtml(file.name)}</span>
                    <span class="text-[10px] font-bold text-slate-400 shrink-0">(${formatFileSize(file.size)})</span>
                </div>
                <button type="button" onclick="removeComposerFile(${idx})" class="w-6 h-6 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 font-black text-xs cursor-pointer shrink-0" title="Remove file">✕</button>
            </div>`;
        }).join('');
    }

    const studentFilesMap = {};

    function handleStudentFilesSelected(announcementId, input) {
        if (!input || !input.files || !input.files.length) return;
        if (!studentFilesMap[announcementId]) {
            studentFilesMap[announcementId] = [];
        }
        Array.from(input.files).forEach(file => {
            const exists = studentFilesMap[announcementId].some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
            if (!exists) {
                studentFilesMap[announcementId].push(file);
            }
        });
        input.value = '';
        syncStudentFilesInput(announcementId);
    }

    function removeStudentFile(announcementId, index) {
        if (!studentFilesMap[announcementId]) return;
        studentFilesMap[announcementId].splice(index, 1);
        syncStudentFilesInput(announcementId);
    }

    function syncStudentFilesInput(announcementId) {
        const files = studentFilesMap[announcementId] || [];
        const hiddenInput = document.getElementById('student-hidden-' + announcementId);
        const listEl = document.getElementById('student-files-list-' + announcementId);
        const btnLabel = document.getElementById('student-add-label-' + announcementId);
        if (!hiddenInput || !listEl) return;

        const dt = new DataTransfer();
        files.forEach(file => dt.items.add(file));
        hiddenInput.files = dt.files;

        if (btnLabel) {
            btnLabel.textContent = files.length > 0 ? '+ Add Another File' : '+ Add File';
        }

        if (files.length === 0) {
            listEl.innerHTML = '';
            listEl.classList.add('hidden');
            return;
        }

        listEl.classList.remove('hidden');
        listEl.innerHTML = files.map((file, idx) => {
            const ext = (file.name.split('.').pop() || 'FILE').toUpperCase();
            return `<div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-xl bg-white border border-[#B8E2F8]">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="px-1.5 py-0.5 rounded bg-sky-100 text-[#0066D6] font-black text-[10px] shrink-0">${escapeHtml(ext)}</span>
                    <span class="text-xs font-extrabold text-brand-text truncate">${escapeHtml(file.name)}</span>
                </div>
                <button type="button" onclick="removeStudentFile(${announcementId}, ${idx})" class="w-5 h-5 rounded bg-rose-50 text-rose-600 font-black text-[11px] cursor-pointer shrink-0">✕</button>
            </div>`;
        }).join('');
    }

    function switchWorkspaceTab(tab, btn) {
        document.querySelectorAll('.ws-tab-btn').forEach(b => {
            b.className = 'ws-tab-btn px-3.5 py-2 rounded-xl bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE] font-black text-xs cursor-pointer';
        });
        if (btn) {
            btn.className = 'ws-tab-btn px-3.5 py-2 rounded-xl bg-[#0066D6] text-white font-black text-xs cursor-pointer';
        }

        const mainPanel   = document.getElementById('ws-panel-main');
        const modPanel    = document.getElementById('ws-panel-modules');
        const assessPanel = document.getElementById('ws-panel-assessments');
        const studPanel   = document.getElementById('ws-panel-students');
        const infoPanel   = document.getElementById('ws-panel-info');

        [mainPanel, modPanel, assessPanel, studPanel, infoPanel].forEach(el => el && el.classList.add('hidden'));

        if (tab === 'modules') {
            modPanel && modPanel.classList.remove('hidden');
        } else if (tab === 'assessments') {
            assessPanel && assessPanel.classList.remove('hidden');
        } else if (tab === 'students') {
            studPanel && studPanel.classList.remove('hidden');
        } else if (tab === 'info') {
            infoPanel && infoPanel.classList.remove('hidden');
        } else {
            mainPanel && mainPanel.classList.remove('hidden');
        }
    }

    function toggleModuleSection(id) {
        const body = document.getElementById('section-body-' + id);
        const chevron = document.getElementById('chevron-' + id);
        if (!body) return;

        const isHidden = body.classList.toggle('hidden');
        if (chevron) {
            chevron.classList.toggle('rotate-90', !isHidden);
        }
    }

    function toggleAllModuleSections() {
        const bodies = Array.from(document.querySelectorAll('.module-section-body'));
        const btn = document.getElementById('toggle-all-modules-btn');
        if (!bodies.length) return;

        const anyVisible = bodies.some(b => !b.classList.contains('hidden'));
        bodies.forEach(body => {
            const id = body.id.replace('section-body-', '');
            const chevron = document.getElementById('chevron-' + id);
            if (anyVisible) {
                body.classList.add('hidden');
                chevron && chevron.classList.remove('rotate-90');
            } else {
                body.classList.remove('hidden');
                chevron && chevron.classList.add('rotate-90');
            }
        });

        if (btn) {
            btn.textContent = anyVisible ? 'Expand all' : 'Collapse all';
        }
    }

    function toggleComposerExtras(type) {
        const fileBox    = document.getElementById('composer-file-box');
        const videoBox   = document.getElementById('composer-video-box');
        const assignBox  = document.getElementById('composer-assignment-box');
        const titleLabel = document.getElementById('composer-title-label');
        const titleInput = document.getElementById('composer-title-input');

        if (titleLabel) {
            titleLabel.textContent = ['file', 'assignment', 'video'].includes(type) ? 'Title *' : 'Title (Optional)';
        }
        if (titleInput) {
            titleInput.classList.remove('border-rose-400', 'bg-rose-50');
        }
        hideComposerAlert();

        if (fileBox) {
            fileBox.classList.toggle('hidden', type === 'video');
        }
        if (videoBox) {
            videoBox.classList.toggle('hidden', type !== 'video');
        }
        if (assignBox) {
            assignBox.classList.toggle('hidden', type !== 'assignment');
        }
    }
</script>
@endsection