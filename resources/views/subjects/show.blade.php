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

    $modules = $classroom->relationLoaded('modules')
        ? $classroom->modules->sortByDesc('created_at')->values()
        : (method_exists($classroom, 'modules') ? $classroom->modules()->latest()->get() : collect());

    $quizzes = $classroom->relationLoaded('quizzes')
        ? $classroom->quizzes
        : $classroom->quizzes()->latest()->get();

    $selectedDays = (array) old('schedule_days', is_array($classroom->schedule_days ?? null) ? $classroom->schedule_days : []);
    $scheduleDateVal = old('schedule_date', !empty($classroom->schedule_date) ? \Illuminate\Support\Carbon::parse($classroom->schedule_date)->format('Y-m-d') : '');

    $storeAnnouncementAction = \Illuminate\Support\Facades\Route::has('announcements.store')
        ? route('announcements.store', $classroom->id)
        : url("/classes/{$classroom->id}/announcements");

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
        <button type="button" onclick="switchWorkspaceTab('stream', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl bg-[#0066D6] text-white font-black text-xs cursor-pointer">
            🧭 Overview &amp; Stream
        </button>
        <button type="button" onclick="switchWorkspaceTab('assessments', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE] font-black text-xs cursor-pointer">
            📝 Quizzes ({{ $quizzes->count() }})
        </button>
        <button type="button" onclick="switchWorkspaceTab('students', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE] font-black text-xs cursor-pointer">
            👥 Students ({{ $approvedStudents->count() }})
        </button>
        <button type="button" onclick="switchWorkspaceTab('info', this)"
                class="ws-tab-btn px-3.5 py-2 rounded-xl bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE] font-black text-xs cursor-pointer">
            🗓️ Info &amp; Schedule
        </button>
    </div>

    @if($isTeacherOrAdmin)
        <button type="button"
                onclick="switchWorkspaceTab('stream', document.querySelector('.ws-tab-btn')); const d = document.getElementById('teacher-composer-drawer'); d.classList.toggle('hidden'); this.innerText = d.classList.contains('hidden') ? '➕ Post to Class' : '✕ Hide Composer';"
                class="btn-tactile-primary text-xs py-2 px-4 cursor-pointer">
            ➕ Post to Class
        </button>
    @endif
</div>

<!-- TAB 1: OVERVIEW & CLASS STREAM -->
<div id="ws-panel-main">
    <!-- COLLAPSIBLE TEACHER POST COMPOSER -->
    @if($isTeacherOrAdmin)
        <div id="teacher-composer-drawer" class="hidden card-tactile bg-white border-3 border-[#B8E2F8] mb-6">
            <div class="flex items-center justify-between pb-3 mb-4 border-b-2 border-dashed border-slate-100">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-[#0066D6]">Class Publisher</span>
                    <h2 class="font-display text-lg font-bold text-brand-text">✨ Post Material, Assignment, Video, or Note</h2>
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
                            <option value="announcement">📢 Announcement</option>
                            <option value="material">📄 Learning Material / File</option>
                            <option value="assignment">📝 Assignment / Activity</option>
                            <option value="video">🎬 Video Lesson</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Title *</label>
                        <input type="text" name="title" required placeholder="e.g. Week 3 Worksheet or Addition Lesson"
                               class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Instructions / Message *</label>
                    <textarea name="content" rows="3" required placeholder="Write clear instructions or announcement details for your learners..."
                              class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Attachment (PDF, DOCX, Image, etc.)</label>
                        <input type="file" name="file"
                               class="w-full px-3 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-xs text-slate-600">
                    </div>

                    <div id="composer-video-box" class="hidden">
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Video URL (YouTube / Link)</label>
                        <input type="url" name="video_url" placeholder="https://www.youtube.com/watch?v=..."
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-brand-text">
                    </div>
                </div>

                <!-- ASSIGNMENT-ONLY OPTIONS (DUE DATE + MAX ATTEMPTS) -->
                <div id="composer-assignment-box" class="hidden p-3.5 rounded-2xl bg-amber-50/70 border-2 border-amber-200 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Due Date (Optional)</label>
                        <input type="datetime-local" name="due_date"
                               class="w-full px-3 py-2 rounded-xl border-2 border-amber-300 bg-white font-extrabold text-xs text-brand-text">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase text-amber-900 mb-1">Max Allowed Attempts</label>
                        <input type="number" name="max_attempts" min="1" max="20" value="3"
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

    <!-- 2-COLUMN STREAM & MODULES LAYOUT -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: CLASS STREAM FEED -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg font-bold text-brand-text">📢 Class Stream &amp; Activities</h2>
                <span class="text-xs font-bold text-slate-400">{{ $announcements->count() }} {{ \Illuminate\Support\Str::plural('post', $announcements->count()) }}</span>
            </div>

            @forelse($announcements as $announcement)
                @php
                    $postType = strtolower((string) ($announcement->type ?? 'announcement'));
                    $typeBadge = match ($postType) {
                        'assignment' => ['label' => '📝 Assignment', 'class' => 'bg-amber-100 text-amber-900 border-amber-300'],
                        'material'   => ['label' => '📄 Material', 'class' => 'bg-sky-100 text-sky-900 border-sky-300'],
                        'video'      => ['label' => '🎬 Video Lesson', 'class' => 'bg-purple-100 text-purple-900 border-purple-300'],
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
                                @if($postType === 'assignment')
                                    <span class="px-2 py-0.5 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-800 text-[10px] font-black">
                                        Max Attempts: {{ $maxAttempts }}
                                    </span>
                                @endif
                            </div>
                            <h3 class="font-display text-lg font-bold text-brand-text">
                                {{ $announcement->title }}
                            </h3>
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

                    <div class="text-xs sm:text-sm font-bold text-slate-600 whitespace-pre-line leading-relaxed">
                        {{ $announcement->content }}
                    </div>

                    @if(!empty($announcement->due_date))
                        <div class="text-xs font-extrabold text-amber-800">
                            ⏰ Due: {{ \Illuminate\Support\Carbon::parse($announcement->due_date)->format('M d, Y g:i A') }}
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
                            <a href="{{ $viewAnnouncementFileUrl }}" target="_blank"
                               class="px-3 py-1.5 rounded-xl bg-[#0066D6] text-white font-black text-[11px] shrink-0">
                                Open / Download
                            </a>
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
                        {{ $isTeacherOrAdmin ? 'Click "➕ Post to Class" above to share announcements, worksheets, or assignments.' : 'Your teacher has not posted any materials or announcements yet.' }}
                    </p>
                </div>
            @endforelse
        </div>

        <!-- RIGHT 4 COLS: CLASS MODULES & QUICK SCHEDULE RAIL -->
        <div class="lg:col-span-4 space-y-5">
            <!-- MODULES / LESSONS CARD -->
            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">📚 Lesson Modules</h3>
                    <span class="px-2 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-[10px] font-black">{{ $modules->count() }}</span>
                </div>

                @if($isTeacherOrAdmin)
                    <form method="POST" action="{{ $storeModuleAction }}" enctype="multipart/form-data" class="mb-4 p-3 rounded-2xl bg-[#F2FAFF] border border-[#B8E2F8] space-y-2">
                        @csrf
                        <input type="hidden" name="class_id" value="{{ $classroom->id }}">

                        <input type="text" name="title" value="{{ old('title') }}" required placeholder="New module title..."
                               class="w-full px-3 py-1.5 rounded-xl border border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text">
                        <input type="file" name="file" required
                               class="w-full text-[11px] font-bold text-slate-500">
                        <button type="submit" class="w-full py-1.5 rounded-xl bg-[#0066D6] hover:bg-[#0052B4] text-white font-black text-xs cursor-pointer">
                            + Add Module
                        </button>
                    </form>
                @endif

                @if($modules->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($modules as $mod)
                            @php
                                $readModuleUrl = \Illuminate\Support\Facades\Route::has('modules.read')
                                    ? route('modules.read', $mod->id)
                                    : url("/modules/{$mod->id}/read");
                                $downloadModuleUrl = \Illuminate\Support\Facades\Route::has('modules.download')
                                    ? route('modules.download', $mod->id)
                                    : asset('storage/' . ltrim($mod->file_path ?? '', '/'));
                                $deleteModuleUrl = \Illuminate\Support\Facades\Route::has('modules.destroy')
                                    ? route('modules.destroy', $mod->id)
                                    : url("/modules/{$mod->id}");
                            @endphp
                            <div class="p-3 rounded-2xl bg-[#F8FCFF] border border-[#D4F1FC] space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ $readModuleUrl }}" class="font-black text-xs text-brand-text hover:text-[#0066D6] leading-snug">
                                        {{ $mod->title }}
                                    </a>
                                    @if($isTeacherOrAdmin)
                                        <form method="POST" action="{{ $deleteModuleUrl }}" onsubmit="return confirm('Delete this module?');" class="shrink-0">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="Delete Module" class="text-[11px] font-black text-rose-500 hover:text-rose-700 cursor-pointer">
                                                ✕
                                            </button>
                                        </form>
                                    @endif
                                </div>

                                @if(!empty($mod->file_path))
                                    <div class="flex items-center justify-between gap-2 pt-0.5">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <x-file-ext-badge :file="$mod->file_path" :name="$mod->file_name ?? ''" />
                                            <span class="text-[10px] font-bold text-slate-400 truncate">
                                                {{ $mod->formatted_size ?? '' }}
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <a href="{{ $readModuleUrl }}" class="text-[11px] font-black text-[#0066D6] hover:underline">
                                                Read
                                            </a>
                                            <span class="text-slate-300">•</span>
                                            <a href="{{ $downloadModuleUrl }}" class="text-[11px] font-black text-lime-700 hover:underline">
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 text-center py-3">
                        No structured modules uploaded yet.
                    </p>
                @endif
            </div>

            <!-- QUICK SCHEDULE & INVITE CARD -->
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

<!-- TAB 2: QUIZZES TABLE -->
<div id="ws-panel-assessments" class="hidden card-tactile bg-white mb-6">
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

<!-- TAB 3: ENROLLED STUDENTS GRID -->
<div id="ws-panel-students" class="hidden card-tactile bg-white mb-6">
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

<!-- TAB 4: CLASS INFO, SCHEDULE & QR INVITE -->
<div id="ws-panel-info" class="hidden card-tactile bg-white mb-6">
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
        const assessPanel = document.getElementById('ws-panel-assessments');
        const studPanel   = document.getElementById('ws-panel-students');
        const infoPanel   = document.getElementById('ws-panel-info');

        [mainPanel, assessPanel, studPanel, infoPanel].forEach(el => el && el.classList.add('hidden'));

        if (tab === 'assessments') {
            assessPanel && assessPanel.classList.remove('hidden');
        } else if (tab === 'students') {
            studPanel && studPanel.classList.remove('hidden');
        } else if (tab === 'info') {
            infoPanel && infoPanel.classList.remove('hidden');
        } else {
            mainPanel && mainPanel.classList.remove('hidden');
        }
    }

    function toggleComposerExtras(type) {
        const videoBox = document.getElementById('composer-video-box');
        const assignBox = document.getElementById('composer-assignment-box');
        if (videoBox) {
            videoBox.classList.toggle('hidden', type !== 'video');
        }
        if (assignBox) {
            assignBox.classList.toggle('hidden', type !== 'assignment');
        }
    }
</script>
@endsection