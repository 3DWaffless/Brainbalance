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
        : (\Illuminate\Support\Facades\Route::has('quizzes.create')
            ? route('quizzes.create', ['class_id' => $classroom->id])
            : null);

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
        <div id="teacher-composer-drawer" class="hidden card-tactile bg-white border-3 border-[#B8E2F8] mb-6">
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

            <form method="POST" action="{{ $storeAnnouncementAction }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <input type="hidden" name="class_id" value="{{ $classroom->id }}">

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Post Type *</label>
                        <select id="composer-post-type" name="type" onchange="toggleComposerExtras(this.value)"
                                class="w-full px-3 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                            <option value="text">📢 Announcement</option>
                            <option value="file">📄 Learning Material / File</option>
                            <option value="assignment">📝 Assignment / Activity</option>
                            <option value="video">🎬 Video Lesson</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Title</label>
                        <input type="text" name="title" placeholder="e.g. Week 3 Worksheet or Class Reminder"
                               class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Instructions / Message *</label>
                    <textarea name="content" rows="3" required placeholder="Write clear instructions or announcement details for your learners..."
                              class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]"></textarea>
                </div>

                <div id="composer-file-box" class="hidden">
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Attachment (PDF, DOCX, PPTX, XLSX, TXT)</label>
                    <input type="file" name="file"
                           class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-xs text-slate-600">
                </div>

                <div id="composer-video-box" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Upload Video File (MP4, WEBM, MOV)</label>
                        <input type="file" name="video_file" accept="video/*"
                               class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-xs text-slate-600">
                    </div>
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Or Video Link (YouTube / URL)</label>
                        <input type="url" name="video_url" placeholder="https://www.youtube.com/watch?v=..."
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text">
                    </div>
                </div>

                <!-- ASSIGNMENT-ONLY OPTIONS -->
                <div id="composer-assignment-box" class="hidden p-3.5 rounded-2xl bg-amber-50/70 border-2 border-amber-200 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Due Date &amp; Time *</label>
                        <input type="datetime-local" name="due_at"
                               class="w-full px-3 py-2 rounded-xl border-2 border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Points</label>
                        <input type="number" name="points" min="1" max="5000" value="100"
                               class="w-full px-3 py-2 rounded-xl border-2 border-amber-300 bg-white font-extrabold text-xs text-brand-text">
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

                    $deletePostUrl = \Illuminate\Support\Facades\Route::has('announcements.destroy')
                        ? route('announcements.destroy', $announcement->id)
                        : url("/announcements/{$announcement->id}");

                    $submitAssignmentUrl = \Illuminate\Support\Facades\Route::has('assignments.submit')
                        ? route('assignments.submit', $announcement->id)
                        : url("/assignments/{$announcement->id}/submit");

                    $viewAnnouncementFileUrl = \Illuminate\Support\Facades\Route::has('announcements.view')
                        ? route('announcements.view', $announcement->id)
                        : asset('storage/' . ltrim($announcement->file_path ?? '', '/'));

                    $dueDateRaw = $announcement->due_at ?? $announcement->due_date ?? null;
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
                                        {{ $announcement->points }} pts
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
                            <form method="POST" action="{{ $deletePostUrl }}" onsubmit="return confirm('Delete this post?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 font-black text-[11px] cursor-pointer">
                                    🗑️ Delete
                                </button>
                            </form>
                        @endif
                    </div>

                    @if(!empty($announcement->content))
                        <div class="text-xs sm:text-sm font-bold text-slate-600 whitespace-pre-line leading-relaxed">
                            {{ $announcement->content }}
                        </div>
                    @endif

                    @if(!empty($dueDateRaw))
                        <div class="text-xs font-extrabold text-amber-800">
                            ⏰ Due: {{ \Illuminate\Support\Carbon::parse($dueDateRaw)->format('M d, Y g:i A') }}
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

                    @if(!empty($announcement->file_path))
                        <div class="p-3 rounded-2xl bg-[#F2FAFF] border-2 border-[#B8E2F8] flex items-center justify-between gap-2">
                            <div class="flex items-center min-w-0">
                                <x-file-ext-badge :file="$announcement->file_path" :name="$announcement->file_name ?? ''" class="mr-2" />
                                <span class="text-xs font-extrabold text-brand-text truncate">
                                    {{ $announcement->file_name ?? basename($announcement->file_path) }}
                                </span>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                @if(!empty($announcement->module_id) && \Illuminate\Support\Facades\Route::has('modules.read'))
                                    <a href="{{ route('modules.read', $announcement->module_id) }}"
                                       class="px-3 py-1.5 rounded-xl bg-lime-500 text-white font-black text-[11px]">
                                        🤖 Open &amp; Ask AI
                                    </a>
                                @endif
                                <a href="{{ $viewAnnouncementFileUrl }}" target="_blank"
                                   class="px-3 py-1.5 rounded-xl bg-[#0066D6] text-white font-black text-[11px]">
                                    Open / Download
                                </a>
                            </div>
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
                                                $subFileUrl = \Illuminate\Support\Facades\Route::has('assignments.submission.download')
                                                    ? route('assignments.submission.download', $sub->id)
                                                    : asset('storage/' . ltrim($sub->file_path ?? '', '/'));
                                            @endphp
                                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                                                <div class="flex items-center gap-1.5 min-w-0">
                                                    <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 font-black text-[10px]">
                                                        Attempt #{{ $sub->attempt_number ?? $loop->iteration }}
                                                    </span>
                                                    @if(!empty($sub->file_path))
                                                        <x-file-ext-badge :file="$sub->file_path" :name="$sub->file_name ?? ''" />
                                                        <a href="{{ $subFileUrl }}" target="_blank" class="font-extrabold text-[#0066D6] hover:underline truncate">
                                                            {{ $sub->file_name ?? basename($sub->file_path) }}
                                                        </a>
                                                    @endif
                                                </div>
                                                <div class="font-black text-[11px] {{ $sub->score !== null ? 'text-lime-700' : 'text-slate-400' }}">
                                                    {{ $sub->score !== null ? "Score: {$sub->score}" : 'Submitted • Pending Grade' }}
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                @if($myAttemptCount < $maxAttempts)
                                    <form method="POST" action="{{ $submitAssignmentUrl }}" enctype="multipart/form-data"
                                          class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                                        @csrf
                                        <input type="file" name="file" required
                                               class="flex-1 px-3 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] text-xs font-bold text-slate-600">
                                        <button type="submit" class="btn-tactile-primary text-xs py-2 px-4 cursor-pointer shrink-0">
                                            📤 Submit Attempt #{{ $myAttemptCount + 1 }}
                                        </button>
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
                                </div>

                                @if($submissions->count() > 0)
                                    <div class="space-y-2">
                                        @foreach($submissions as $sub)
                                            @php
                                                $gradeUrl = \Illuminate\Support\Facades\Route::has('assignments.grade')
                                                    ? route('assignments.grade', $sub->id)
                                                    : url("/assignments/submissions/{$sub->id}/grade");
                                                $subFileUrl = \Illuminate\Support\Facades\Route::has('assignments.submission.download')
                                                    ? route('assignments.submission.download', $sub->id)
                                                    : asset('storage/' . ltrim($sub->file_path ?? '', '/'));
                                            @endphp
                                            <div class="p-3 rounded-2xl bg-[#F8FCFF] border border-[#D4F1FC] flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                                <div class="space-y-1 min-w-0">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <span class="font-black text-xs text-brand-text">
                                                            {{ $sub->student->first_name ?? 'Student' }} {{ $sub->student->last_name ?? '' }}
                                                        </span>
                                                        <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 font-black text-[10px]">
                                                            Attempt #{{ $sub->attempt_number ?? 1 }}
                                                        </span>
                                                    </div>
                                                    @if(!empty($sub->file_path))
                                                        <div class="flex items-center gap-1.5">
                                                            <x-file-ext-badge :file="$sub->file_path" :name="$sub->file_name ?? ''" />
                                                            <a href="{{ $subFileUrl }}" target="_blank"
                                                               class="text-xs font-extrabold text-[#0066D6] hover:underline truncate">
                                                                {{ $sub->file_name ?? basename($sub->file_path) }}
                                                            </a>
                                                        </div>
                                                    @endif
                                                </div>

                                                <form method="POST" action="{{ $gradeUrl }}" class="flex items-center gap-1.5 shrink-0">
                                                    @csrf
                                                    <input type="number" name="score" value="{{ $sub->score }}" min="0" max="100" placeholder="Score"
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
                            <a href="{{ route('modules.read', $mod->id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF5FF] border border-[#D4F1FC] transition">
                                <div class="font-black text-xs text-brand-text truncate">{{ $mod->title }}</div>
                                <div class="text-[10px] font-bold text-slate-400 mt-0.5">{{ strtoupper($mod->file_type ?? 'FILE') }} • Open &amp; Ask AI &rarr;</div>
                            </a>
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

<!-- TAB 2: MOODLE / CANVAS ACCORDION MODULES WORKSPACE -->
<div id="ws-panel-modules" class="{{ $activeTab === 'modules' ? '' : 'hidden' }} max-w-4xl mx-auto space-y-4 mb-8">

    <!-- Top "General" Collapsible Card (Matches Screenshot Header Bar) -->
    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <button type="button" onclick="toggleModuleSection('general')"
                    class="flex items-center gap-3 text-left cursor-pointer group">
                <span id="chevron-general"
                      class="w-8 h-8 rounded-full border border-slate-200 bg-slate-50 group-hover:bg-sky-50 group-hover:border-sky-200 text-slate-600 group-hover:text-[#0066D6] flex items-center justify-center transition-transform duration-200 {{ $uncategorizedModules->count() > 0 ? 'rotate-90' : '' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </span>
                <span class="font-display text-base sm:text-lg font-bold text-slate-900">General</span>
                @if($uncategorizedModules->count() > 0)
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold">
                        {{ $uncategorizedModules->count() }}
                    </span>
                @endif
            </button>

            <div class="flex items-center gap-3">
                @if($isTeacherOrAdmin && $hasModuleSectionsTable)
                    <button type="button"
                            onclick="document.getElementById('new-module-group-form')?.classList.toggle('hidden')"
                            class="px-3.5 py-1.5 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-bold text-xs cursor-pointer shadow-2xs">
                        + New Module
                    </button>
                @endif

                <button type="button" id="toggle-all-modules-btn" onclick="toggleAllModuleSections()"
                        class="text-xs sm:text-sm font-bold text-[#0066D6] hover:underline cursor-pointer">
                    Collapse all
                </button>
            </div>
        </div>

        <!-- Collapsible Create Module Form (Teacher Only) -->
        @if($isTeacherOrAdmin && $hasModuleSectionsTable)
            <form id="new-module-group-form" method="POST" action="{{ $storeModuleSectionAction }}"
                  class="{{ $moduleSections->count() === 0 ? '' : 'hidden' }} px-5 py-4 bg-slate-50/80 border-t border-slate-200 space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Module Number *</label>
                        <input type="number" name="position" min="0" max="999" value="{{ $nextSectionPosition }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold text-xs text-slate-800 focus:outline-none focus:border-[#0066D6]">
                    </div>
                    <div class="sm:col-span-9">
                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Module Name * (e.g., COURSE INTRODUCTION, Prelim, Midterm)</label>
                        <input type="text" name="title" required placeholder="e.g. Prelim"
                               class="w-full px-3.5 py-2 rounded-xl border border-slate-300 bg-white font-bold text-xs text-slate-800 focus:outline-none focus:border-[#0066D6]">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Module Subtitle / Overview (Optional)</label>
                    <input type="text" name="notes" placeholder="Optional short overview shown under the module header..."
                           class="w-full px-3.5 py-2 rounded-xl border border-slate-300 bg-white font-medium text-xs text-slate-700 focus:outline-none focus:border-[#0066D6]">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button"
                            onclick="document.getElementById('new-module-group-form')?.classList.add('hidden')"
                            class="px-3.5 py-1.5 rounded-xl bg-white border border-slate-300 text-slate-600 font-bold text-xs cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-1.5 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-bold text-xs cursor-pointer">
                        Create Module
                    </button>
                </div>
            </form>
        @endif

        <!-- General Section Items Body -->
        <div id="section-body-general" class="module-section-body {{ $uncategorizedModules->count() > 0 ? '' : 'hidden' }} border-t border-slate-100 divide-y divide-slate-100">
            @foreach($uncategorizedModules as $mod)
                @php
                    $itemExt = strtolower((string) ($mod->file_type ?: pathinfo((string) $mod->file_name, PATHINFO_EXTENSION)));
                    $iconStyle = match (true) {
                        in_array($itemExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'], true) => ['bg' => 'bg-sky-50 border-sky-200 text-[#0066D6]', 'type' => 'video'],
                        in_array($itemExt, ['mp3', 'wav', 'm4a', 'flac', 'aac', 'wma', 'opus'], true) => ['bg' => 'bg-amber-50 border-amber-200 text-amber-600', 'type' => 'audio'],
                        in_array($itemExt, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'], true) => ['bg' => 'bg-emerald-50 border-emerald-200 text-emerald-600', 'type' => 'image'],
                        default => ['bg' => 'bg-cyan-50 border-cyan-200 text-cyan-700', 'type' => 'doc'],
                    };
                    $readUrl = route('modules.read', $mod->id);
                    $downloadUrl = route('modules.download', $mod->id);
                    $deleteModUrl = route('modules.destroy', $mod->id);
                @endphp
                <div class="px-5 sm:px-7 py-3.5 hover:bg-slate-50/80 flex items-center justify-between gap-4 transition">
                    <div class="flex items-start gap-3.5 min-w-0">
                        <div class="w-8 h-8 rounded-lg border {{ $iconStyle['bg'] }} flex items-center justify-center shrink-0 mt-0.5">
                            @if($iconStyle['type'] === 'video')
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9l5 3-5 3V9z" fill="currentColor"/></svg>
                            @elseif($iconStyle['type'] === 'audio')
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 5L6 9H2v6h4l5 4V5z"/><path d="M15.54 8.46a5 5 0 010 7.07"/></svg>
                            @elseif($iconStyle['type'] === 'image')
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                            @else
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                            @endif
                        </div>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-baseline gap-x-2">
                                <a href="{{ $readUrl }}" class="font-semibold text-sm text-[#0066D6] hover:underline">
                                    {{ $mod->title }}
                                </a>
                                <span class="text-[11px] font-bold uppercase text-slate-500 tracking-wide">
                                    {{ $itemExt ?: 'FILE' }}
                                </span>
                            </div>
                            @if(!empty($mod->description))
                                <p class="text-xs text-slate-500 mt-0.5">{{ $mod->description }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ $readUrl }}" class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-[#0066D6] font-bold text-xs">
                            🤖 Ask AI
                        </a>
                        <a href="{{ $downloadUrl }}" title="Download" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-xs">
                            ⬇️
                        </a>
                        @if($isTeacherOrAdmin)
                            <form method="POST" action="{{ $deleteModUrl }}" onsubmit="return confirm('Delete this item?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="Delete" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 text-xs cursor-pointer">
                                    ✕
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Individual Module Cards (e.g., Module 0: COURSE INTRODUCTION, Module 1: Prelim) -->
    @foreach($moduleSections as $section)
        @php
            $updateSectionUrl = \Illuminate\Support\Facades\Route::has('module-sections.update')
                ? route('module-sections.update', $section->id)
                : url("/module-sections/{$section->id}");
            $destroySectionUrl = \Illuminate\Support\Facades\Route::has('module-sections.destroy')
                ? route('module-sections.destroy', $section->id)
                : url("/module-sections/{$section->id}");
        @endphp

        <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <!-- Accordion Header Row -->
            <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                <button type="button" onclick="toggleModuleSection('{{ $section->id }}')"
                        class="flex items-center gap-3.5 text-left cursor-pointer group min-w-0 flex-1">
                    <span id="chevron-{{ $section->id }}"
                          class="w-8 h-8 rounded-full border border-sky-200 bg-sky-50/80 group-hover:bg-sky-100 text-[#0066D6] flex items-center justify-center shrink-0 transition-transform duration-200 rotate-90">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </span>
                    <h3 class="font-display text-base sm:text-lg font-bold text-slate-900 truncate">
                        Module {{ $section->position }}: {{ $section->title }}
                    </h3>
                </button>

                @if($isTeacherOrAdmin)
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button"
                                onclick="document.getElementById('add-item-box-{{ $section->id }}')?.classList.toggle('hidden')"
                                class="px-3 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 border border-sky-200 text-[#0066D6] font-bold text-xs cursor-pointer">
                            + Add Content
                        </button>
                        <button type="button"
                                onclick="document.getElementById('rename-section-box-{{ $section->id }}')?.classList.toggle('hidden')"
                                class="px-2.5 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-700 font-bold text-xs cursor-pointer">
                            Rename
                        </button>
                        <form method="POST" action="{{ $destroySectionUrl }}" onsubmit="return confirm('Delete this module group? Files inside will move to General.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Delete Module" class="px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 font-bold text-xs cursor-pointer">
                                🗑️
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            <!-- Inline Rename Module Number & Module Name Form (Teacher Only) -->
            @if($isTeacherOrAdmin)
                <div id="rename-section-box-{{ $section->id }}" class="hidden px-5 py-3.5 bg-amber-50/70 border-t border-amber-200">
                    <form method="POST" action="{{ $updateSectionUrl }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                        @csrf
                        @method('PUT')
                        <div class="sm:col-span-2">
                            <label class="block text-[10px] font-bold uppercase text-amber-900 mb-1">Module #</label>
                            <input type="number" name="position" min="0" max="999" value="{{ $section->position }}" required
                                   class="w-full px-3 py-1.5 rounded-lg border border-amber-300 bg-white font-bold text-xs text-slate-800">
                        </div>
                        <div class="sm:col-span-5">
                            <label class="block text-[10px] font-bold uppercase text-amber-900 mb-1">Module Name</label>
                            <input type="text" name="title" value="{{ $section->title }}" required
                                   class="w-full px-3 py-1.5 rounded-lg border border-amber-300 bg-white font-bold text-xs text-slate-800">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-[10px] font-bold uppercase text-amber-900 mb-1">Subtitle / Notes</label>
                            <input type="text" name="notes" value="{{ $section->notes }}"
                                   class="w-full px-3 py-1.5 rounded-lg border border-amber-300 bg-white font-medium text-xs text-slate-700">
                        </div>
                        <div class="sm:col-span-2 flex gap-1.5">
                            <button type="submit" class="flex-1 py-1.5 px-3 rounded-lg bg-[#0066D6] hover:bg-[#0052B4] text-white font-bold text-xs cursor-pointer">
                                Save
                            </button>
                            <button type="button"
                                    onclick="document.getElementById('rename-section-box-{{ $section->id }}')?.classList.add('hidden')"
                                    class="py-1.5 px-2.5 rounded-lg bg-white border border-slate-300 text-slate-600 font-bold text-xs cursor-pointer">
                                ✕
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Inline Add Content (PDF, TXT, Video, Audio, Picture) Form -->
                <div id="add-item-box-{{ $section->id }}" class="hidden px-5 py-4 bg-slate-50 border-t border-slate-200">
                    <form method="POST" action="{{ $storeModuleAction }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <input type="hidden" name="class_id" value="{{ $classroom->id }}">
                        <input type="hidden" name="module_section_id" value="{{ $section->id }}">

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                            <div class="sm:col-span-5">
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Item Title *</label>
                                <input type="text" name="title" required placeholder="e.g. Video: Lesson 1 or Slides: Overview"
                                       class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-bold text-xs text-slate-800">
                            </div>
                            <div class="sm:col-span-4">
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">File (PDF, TXT, Video, Audio, Picture) *</label>
                                <input type="file" name="file" required
                                       accept=".pdf,.txt,.md,.csv,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.mp4,.webm,.mov,.avi,.mkv,.mp3,.wav,.m4a,.ogg,.aac,.flac,.jpg,.jpeg,.png,.webp,.gif,.bmp"
                                       class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white font-medium text-xs text-slate-600">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Details / Due Note (Optional)</label>
                                <input type="text" name="description" placeholder="e.g. Read before quiz"
                                       class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium text-xs text-slate-700">
                            </div>
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button"
                                    onclick="document.getElementById('add-item-box-{{ $section->id }}')?.classList.add('hidden')"
                                    class="px-3.5 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-600 font-bold text-xs cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-[#0066D6] hover:bg-[#0052B4] text-white font-bold text-xs cursor-pointer">
                                Upload to Module {{ $section->position }}
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            <!-- Collapsible Module Body -->
            <div id="section-body-{{ $section->id }}" class="module-section-body">
                @if(!empty($section->notes))
                    <div class="px-6 sm:px-8 py-2.5 bg-slate-50/50 border-t border-slate-100 text-xs font-medium text-slate-600">
                        {{ $section->notes }}
                    </div>
                @endif

                <div class="border-t border-slate-100 divide-y divide-slate-100">
                    @forelse($section->modules as $mod)
                        @php
                            $itemExt = strtolower((string) ($mod->file_type ?: pathinfo((string) $mod->file_name, PATHINFO_EXTENSION)));
                            $iconStyle = match (true) {
                                in_array($itemExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'], true) => ['bg' => 'bg-sky-50 border-sky-200 text-[#0066D6]', 'type' => 'video'],
                                in_array($itemExt, ['mp3', 'wav', 'm4a', 'flac', 'aac', 'wma', 'opus'], true) => ['bg' => 'bg-amber-50 border-amber-200 text-amber-600', 'type' => 'audio'],
                                in_array($itemExt, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'], true) => ['bg' => 'bg-emerald-50 border-emerald-200 text-emerald-600', 'type' => 'image'],
                                default => ['bg' => 'bg-cyan-50 border-cyan-200 text-cyan-700', 'type' => 'doc'],
                            };
                            $readUrl = \Illuminate\Support\Facades\Route::has('modules.read')
                                ? route('modules.read', $mod->id)
                                : url("/modules/{$mod->id}/read");
                            $downloadUrl = \Illuminate\Support\Facades\Route::has('modules.download')
                                ? route('modules.download', $mod->id)
                                : url("/modules/{$mod->id}/download");
                            $deleteModUrl = \Illuminate\Support\Facades\Route::has('modules.destroy')
                                ? route('modules.destroy', $mod->id)
                                : url("/modules/{$mod->id}");
                        @endphp

                        <div class="px-6 sm:px-9 py-3.5 hover:bg-slate-50/80 flex items-center justify-between gap-4 transition">
                            <div class="flex items-start gap-3.5 min-w-0">
                                <!-- Clean LMS Content-Type Icon Box -->
                                <div class="w-8 h-8 rounded-lg border {{ $iconStyle['bg'] }} flex items-center justify-center shrink-0 mt-0.5">
                                    @if($iconStyle['type'] === 'video')
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9l5 3-5 3V9z" fill="currentColor"/></svg>
                                    @elseif($iconStyle['type'] === 'audio')
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 5L6 9H2v6h4l5 4V5z"/><path d="M15.54 8.46a5 5 0 010 7.07"/></svg>
                                    @elseif($iconStyle['type'] === 'image')
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                                    @else
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                                    @endif
                                </div>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-baseline gap-x-2">
                                        <a href="{{ $readUrl }}" class="font-semibold text-sm text-[#0066D6] hover:underline">
                                            {{ $mod->title }}
                                        </a>
                                        <span class="text-[11px] font-bold uppercase text-slate-500 tracking-wide">
                                            {{ $itemExt ?: 'FILE' }}
                                        </span>
                                    </div>
                                    @if(!empty($mod->description))
                                        <p class="text-xs text-slate-500 mt-0.5">{{ $mod->description }}</p>
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <a href="{{ $readUrl }}"
                                   class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-[#0066D6] font-bold text-xs">
                                    🤖 Ask AI
                                </a>
                                <a href="{{ $downloadUrl }}" title="Download {{ $mod->file_name }}"
                                   class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-xs">
                                    ⬇️
                                </a>
                                @if($isTeacherOrAdmin)
                                    <form method="POST" action="{{ $deleteModUrl }}" onsubmit="return confirm('Delete this item from the module?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="Delete" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 text-xs cursor-pointer">
                                            ✕
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-6 text-center text-xs text-slate-400">
                            No content posted in <strong>Module {{ $section->position }}: {{ $section->title }}</strong> yet.
                            @if($isTeacherOrAdmin)
                                Click <strong>+ Add Content</strong> above to upload PDFs, TXT, videos, audio, or pictures.
                            @endif
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    @endforeach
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
                                : (\Illuminate\Support\Facades\Route::has('quizzes.show')
                                    ? route('quizzes.show', $qz->id)
                                    : url("/quiz/{$qz->id}"));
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

<script>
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
        const fileBox   = document.getElementById('composer-file-box');
        const videoBox  = document.getElementById('composer-video-box');
        const assignBox = document.getElementById('composer-assignment-box');

        if (fileBox) {
            fileBox.classList.toggle('hidden', type !== 'file' && type !== 'assignment');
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