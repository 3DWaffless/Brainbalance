{{-- FILE: resources/views/dashboard.blade.php --}}
@extends('layouts.app')

@section('title', 'Dashboard - BrainBalance')

@section('content')
<div class="flex flex-col gap-6 sm:gap-8 w-full">

    @if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
    @endphp

    <!-- TEACHER COMPACT HEADER BANNER -->
    <div class="card-tactile mb-6 bg-white border-4 border-[#B8E2F8]">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#E0F7FC] border border-[#38BDF8] text-[#0066D6] font-black text-[11px] uppercase tracking-wider mb-1.5">
                    <span>🧑‍🏫 Teacher Workspace</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                    Welcome back, {{ Auth::user()->first_name }}!
                </h1>
                <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                    Manage your classes, review pending section requests, and monitor quizzes from one orderly hub.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                        class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-4 cursor-pointer">
                    ➕ Create Class
                </button>
                <a href="{{ route('subjects.index') }}" class="btn-tactile-ghost text-xs sm:text-sm py-2.5 px-4">
                    📚 All Classes
                </a>
            </div>
        </div>
    </div>

    <!-- 3-CARD KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-sky-100 border-2 border-sky-300 flex items-center justify-center text-2xl shrink-0">🏫</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Active Classes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $activeClassesCount ?? $ownedClasses->count() }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-lime-100 border-2 border-lime-300 flex items-center justify-center text-2xl shrink-0">👥</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Enrolled Learners</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $totalStudentsCount ?? 0 }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 border-2 border-amber-300 flex items-center justify-center text-2xl shrink-0">🧩</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Published Quizzes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $publishedQuizzesCount ?? 0 }}</div>
            </div>
        </div>
    </div>

    <!-- MAIN 2-ZONE WORKSPACE (CLASSES GRID + RIGHT CONTEXT RAIL) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSES -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                    <span>🏫 My Classes</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-xs font-black">{{ $ownedClasses->count() }}</span>
                </h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    View Directory &rarr;
                </a>
            </div>

            @if($ownedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ownedClasses as $class)
                        @php
                            $subj = strtolower((string) ($class->subject ?? ''));
                            $isMath = str_contains($subj, 'math');
                            $isEng  = str_contains($subj, 'eng');
                            $accent = $isMath
                                ? ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'icon' => '🔢']
                                : ($isEng
                                    ? ['bar' => 'bg-lime-500', 'pill' => 'bg-lime-100 text-lime-800 border-lime-200', 'icon' => '📖']
                                    : ['bar' => 'bg-amber-500', 'pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => '🎓']);
                            $pendingReqCount = (int) ($class->pending_students_count ?? 0);
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white overflow-hidden flex flex-col shadow-2xs hover:border-[#38BDF8] transition-all">
                            <div class="h-2 {{ $accent['bar'] }}"></div>
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $accent['pill'] }}">
                                        {{ $accent['icon'] }} {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="px-2.5 py-0.5 rounded-lg bg-purple-50 border border-purple-200 text-brand-purple font-black text-xs tracking-widest">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="font-display text-lg font-bold text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h3>

                                <div class="mt-2 space-y-1 text-xs font-bold text-slate-500">
                                    <div>🏷️ Section: <span class="text-brand-text font-extrabold">{{ $class->section ?? 'All Sections' }}</span></div>
                                    <div class="text-[#0066D6] font-extrabold truncate">🗓️ {{ $class->formatted_schedule }}</div>
                                </div>

                                @if($pendingReqCount > 0)
                                    <div class="mt-3">
                                        <a href="{{ route('subjects.show', $class->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-100 border border-amber-300 text-amber-900 font-black text-[11px]">
                                            ⏳ {{ $pendingReqCount }} Pending {{ \Illuminate\Support\Str::plural('Approval', $pendingReqCount) }} &rarr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-4 pt-3 border-t-2 border-dashed border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-extrabold text-slate-500">
                                        👥 {{ $class->students_count ?? 0 }} Learners
                                    </span>
                                    <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3.5">
                                        Open Class &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🏫</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Created Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1 mb-4">
                        Create your first classroom with a schedule and section to invite students via class code or QR link.
                    </p>
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        ➕ Create First Classroom
                    </button>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: CONTEXTUAL RAIL (PENDING REQUESTS + RECENT QUIZZES) -->
        <div class="lg:col-span-4 space-y-5">
            @if($totalPendingApprovals > 0)
                <div class="card-tactile bg-amber-50/80 border-amber-400">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-display text-base font-bold text-amber-950">⏳ Action Required</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-xs">{{ $totalPendingApprovals }}</span>
                    </div>
                    <p class="text-xs font-bold text-amber-900 mb-3">
                        Students with mismatched sections are waiting for your approval:
                    </p>
                    <div class="space-y-2">
                        @foreach($ownedClasses->filter(fn ($c) => ($c->pending_students_count ?? 0) > 0) as $pClass)
                            <a href="{{ route('subjects.show', $pClass->id) }}"
                               class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 transition-colors">
                                <span class="font-black text-xs text-brand-text truncate">{{ $pClass->name }}</span>
                                <span class="text-[11px] font-black text-amber-800 shrink-0">{{ $pClass->pending_students_count }} pending &rarr;</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Recent Quizzes</h3>
                    <span class="text-[11px] font-black text-slate-400">Latest 5</span>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $rq)
                            <a href="{{ route('subjects.show', $rq->class_id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-black text-xs text-brand-text truncate">{{ $rq->title }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $rq->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $rq->published_at ? 'Published' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-bold text-slate-500 mt-1 truncate">
                                    🏫 {{ $rq->classroom->name ?? 'Classroom' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No quizzes created yet. Open a class to build one!
                    </p>
                @endif
            </div>
        </div>
    </div>
@else
                    <button type="button"
                            disabled
                            title="Create at least one classroom first before creating a quiz."
                            class="text-xs py-2.5 px-4 rounded-xl font-black bg-slate-200 text-slate-400 border-2 border-slate-300 cursor-not-allowed select-none">
                        Create Quiz
                    </button>
                @endif
                <button type="button" onclick="openCreateClassModal()" class="btn-tactile-primary text-xs py-2.5 px-4 cursor-pointer">
                    Create Class
                </button>
            </div>
        </div>
    @else
        <!-- STUDENT GAMIFIED ADVENTURE HERO BANNER -->
        @php
            $xp = Auth::user()->total_xp ?? 0;
            $lvl = Auth::user()->level ?? 1;
            $xpProgress = min(100, max(10, round((($xp % 500) / 500) * 100)));
            $xpToNext = 500 - ($xp % 500);
        @endphp
        <div class="card-tactile relative overflow-hidden w-full" style="background: linear-gradient(135deg, #EBF5FF 0%, #FFFFFF 52%, #ECFCCB 100%) !important;">
            <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-5 relative z-10">
                <div class="flex-1">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white border-2 border-sky-200 text-brand-coral font-black text-xs mb-2 shadow-2xs">
                        <span>🚀</span>
                        <span>EXPLORER RANK • LEVEL {{ $lvl }}</span>
                    </div>
                    <h1 class="font-display text-2xl sm:text-3xl md:text-4xl font-bold text-brand-text leading-tight">
                        Welcome back, <span class="text-brand-coral">{{ Auth::user()->first_name ?? 'Explorer' }}</span>! 👋
                    </h1>
                    <p class="text-xs sm:text-sm font-extrabold text-slate-500 mt-1">
                        Complete Math &amp; English quizzes to earn XP and unlock fastest-time medals in your chest!
                    </p>

                    <!-- XP Progress Track -->
                    <div class="mt-4 max-w-md bg-white/90 border-2 border-sky-200 rounded-2xl p-3">
                        <div class="flex justify-between items-center text-xs font-black mb-1.5">
                            <span class="text-brand-coral">⚡ {{ number_format($xp) }} Total XP</span>
                            <span class="text-slate-400">{{ $xpToNext }} XP to Level {{ $lvl + 1 }}</span>
                        </div>
                        <div class="w-full h-3 bg-sky-100 rounded-full overflow-hidden border border-sky-200">
                            <div class="h-full bb-xp-fill rounded-full transition-all duration-500" style="width: {{ $xpProgress }}%;"></div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full lg:w-auto">
                    <a href="{{ route('quiz.index') }}" class="btn-tactile-orange text-xs sm:text-sm py-3 px-5">
                        Take a Quiz
                    </a>
                    <button type="button" onclick="document.getElementById('join-class-modal')?.classList.remove('hidden')" class="btn-tactile-primary text-xs sm:text-sm py-3 px-5 cursor-pointer">
                        Join New Class
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Stat Counter Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6 w-full">
        @if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
    @endphp

    <!-- TEACHER COMPACT HEADER BANNER -->
    <div class="card-tactile mb-6 bg-white border-4 border-[#B8E2F8]">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#E0F7FC] border border-[#38BDF8] text-[#0066D6] font-black text-[11px] uppercase tracking-wider mb-1.5">
                    <span>🧑‍🏫 Teacher Workspace</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                    Welcome back, {{ Auth::user()->first_name }}!
                </h1>
                <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                    Manage your classes, review pending section requests, and monitor quizzes from one orderly hub.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                        class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-4 cursor-pointer">
                    ➕ Create Class
                </button>
                <a href="{{ route('subjects.index') }}" class="btn-tactile-ghost text-xs sm:text-sm py-2.5 px-4">
                    📚 All Classes
                </a>
            </div>
        </div>
    </div>

    <!-- 3-CARD KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-sky-100 border-2 border-sky-300 flex items-center justify-center text-2xl shrink-0">🏫</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Active Classes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $activeClassesCount ?? $ownedClasses->count() }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-lime-100 border-2 border-lime-300 flex items-center justify-center text-2xl shrink-0">👥</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Enrolled Learners</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $totalStudentsCount ?? 0 }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 border-2 border-amber-300 flex items-center justify-center text-2xl shrink-0">🧩</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Published Quizzes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $publishedQuizzesCount ?? 0 }}</div>
            </div>
        </div>
    </div>

    <!-- MAIN 2-ZONE WORKSPACE (CLASSES GRID + RIGHT CONTEXT RAIL) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSES -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                    <span>🏫 My Classes</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-xs font-black">{{ $ownedClasses->count() }}</span>
                </h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    View Directory &rarr;
                </a>
            </div>

            @if($ownedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ownedClasses as $class)
                        @php
                            $subj = strtolower((string) ($class->subject ?? ''));
                            $isMath = str_contains($subj, 'math');
                            $isEng  = str_contains($subj, 'eng');
                            $accent = $isMath
                                ? ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'icon' => '🔢']
                                : ($isEng
                                    ? ['bar' => 'bg-lime-500', 'pill' => 'bg-lime-100 text-lime-800 border-lime-200', 'icon' => '📖']
                                    : ['bar' => 'bg-amber-500', 'pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => '🎓']);
                            $pendingReqCount = (int) ($class->pending_students_count ?? 0);
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white overflow-hidden flex flex-col shadow-2xs hover:border-[#38BDF8] transition-all">
                            <div class="h-2 {{ $accent['bar'] }}"></div>
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $accent['pill'] }}">
                                        {{ $accent['icon'] }} {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="px-2.5 py-0.5 rounded-lg bg-purple-50 border border-purple-200 text-brand-purple font-black text-xs tracking-widest">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="font-display text-lg font-bold text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h3>

                                <div class="mt-2 space-y-1 text-xs font-bold text-slate-500">
                                    <div>🏷️ Section: <span class="text-brand-text font-extrabold">{{ $class->section ?? 'All Sections' }}</span></div>
                                    <div class="text-[#0066D6] font-extrabold truncate">🗓️ {{ $class->formatted_schedule }}</div>
                                </div>

                                @if($pendingReqCount > 0)
                                    <div class="mt-3">
                                        <a href="{{ route('subjects.show', $class->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-100 border border-amber-300 text-amber-900 font-black text-[11px]">
                                            ⏳ {{ $pendingReqCount }} Pending {{ \Illuminate\Support\Str::plural('Approval', $pendingReqCount) }} &rarr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-4 pt-3 border-t-2 border-dashed border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-extrabold text-slate-500">
                                        👥 {{ $class->students_count ?? 0 }} Learners
                                    </span>
                                    <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3.5">
                                        Open Class &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🏫</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Created Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1 mb-4">
                        Create your first classroom with a schedule and section to invite students via class code or QR link.
                    </p>
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        ➕ Create First Classroom
                    </button>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: CONTEXTUAL RAIL (PENDING REQUESTS + RECENT QUIZZES) -->
        <div class="lg:col-span-4 space-y-5">
            @if($totalPendingApprovals > 0)
                <div class="card-tactile bg-amber-50/80 border-amber-400">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-display text-base font-bold text-amber-950">⏳ Action Required</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-xs">{{ $totalPendingApprovals }}</span>
                    </div>
                    <p class="text-xs font-bold text-amber-900 mb-3">
                        Students with mismatched sections are waiting for your approval:
                    </p>
                    <div class="space-y-2">
                        @foreach($ownedClasses->filter(fn ($c) => ($c->pending_students_count ?? 0) > 0) as $pClass)
                            <a href="{{ route('subjects.show', $pClass->id) }}"
                               class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 transition-colors">
                                <span class="font-black text-xs text-brand-text truncate">{{ $pClass->name }}</span>
                                <span class="text-[11px] font-black text-amber-800 shrink-0">{{ $pClass->pending_students_count }} pending &rarr;</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Recent Quizzes</h3>
                    <span class="text-[11px] font-black text-slate-400">Latest 5</span>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $rq)
                            <a href="{{ route('subjects.show', $rq->class_id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-black text-xs text-brand-text truncate">{{ $rq->title }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $rq->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $rq->published_at ? 'Published' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-bold text-slate-500 mt-1 truncate">
                                    🏫 {{ $rq->classroom->name ?? 'Classroom' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No quizzes created yet. Open a class to build one!
                    </p>
                @endif
            </div>
        </div>
    </div>
@else
            <div class="card-tactile flex items-center gap-4 py-4 px-5 bg-gradient-to-br from-lime-50 to-emerald-50 border-lime-300">
                <div class="w-14 h-14 rounded-2xl bg-white border-3 border-lime-300 flex items-center justify-center text-3xl shrink-0 shadow-2xs">
                    ⭐
                </div>
                <div>
                    <span class="text-[11px] font-black text-lime-700 uppercase tracking-wider block">Current Rank</span>
                    <span class="font-display text-2xl sm:text-3xl font-bold text-brand-text">Level {{ Auth::user()->level ?? 1 }}</span>
                </div>
            </div>

            <div class="card-tactile flex items-center gap-4 py-4 px-5 bg-gradient-to-br from-sky-50 to-cyan-50 border-sky-300">
                <div class="w-14 h-14 rounded-2xl bg-white border-3 border-sky-300 flex items-center justify-center text-3xl shrink-0 shadow-2xs">
                    ⚡
                </div>
                <div>
                    <span class="text-[11px] font-black text-sky-700 uppercase tracking-wider block">Brainpower XP</span>
                    <span class="font-display text-2xl sm:text-3xl font-bold text-brand-coral">{{ number_format(Auth::user()->total_xp ?? 0) }} XP</span>
                </div>
            </div>

            <div class="card-tactile flex items-center gap-4 py-4 px-5 bg-gradient-to-br from-amber-50 to-orange-50 border-amber-300 sm:col-span-2 lg:col-span-1">
                <div class="w-14 h-14 rounded-2xl bg-white border-3 border-amber-300 flex items-center justify-center text-3xl shrink-0 shadow-2xs">
                    🏫
                </div>
                <div>
                    <span class="text-[11px] font-black text-amber-700 uppercase tracking-wider block">Enrolled Classes</span>
                    <span class="font-display text-2xl sm:text-3xl font-bold text-amber-600">{{ isset($joinedClasses) ? $joinedClasses->count() : 0 }} {{ \Illuminate\Support\Str::plural('Class', isset($joinedClasses) ? $joinedClasses->count() : 0) }}</span>
                </div>
            </div>
        @endif
    </div>

    <!-- Main Dynamic Widescreen Grid (7-5 Split on Desktop for balanced layout) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8 w-full">

        <!-- Left Main Column (Managed / Enrolled Classes Showcase) -->
        <div class="lg:col-span-7 xl:col-span-8 flex flex-col gap-6">
            <div class="card-tactile h-full">
                <div class="flex justify-between items-center mb-4 sm:mb-6 pb-3 border-b-4 border-dashed border-brand-border">
                    <h3 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                        🏫 @if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
    @endphp

    <!-- TEACHER COMPACT HEADER BANNER -->
    <div class="card-tactile mb-6 bg-white border-4 border-[#B8E2F8]">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#E0F7FC] border border-[#38BDF8] text-[#0066D6] font-black text-[11px] uppercase tracking-wider mb-1.5">
                    <span>🧑‍🏫 Teacher Workspace</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                    Welcome back, {{ Auth::user()->first_name }}!
                </h1>
                <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                    Manage your classes, review pending section requests, and monitor quizzes from one orderly hub.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                        class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-4 cursor-pointer">
                    ➕ Create Class
                </button>
                <a href="{{ route('subjects.index') }}" class="btn-tactile-ghost text-xs sm:text-sm py-2.5 px-4">
                    📚 All Classes
                </a>
            </div>
        </div>
    </div>

    <!-- 3-CARD KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-sky-100 border-2 border-sky-300 flex items-center justify-center text-2xl shrink-0">🏫</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Active Classes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $activeClassesCount ?? $ownedClasses->count() }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-lime-100 border-2 border-lime-300 flex items-center justify-center text-2xl shrink-0">👥</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Enrolled Learners</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $totalStudentsCount ?? 0 }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 border-2 border-amber-300 flex items-center justify-center text-2xl shrink-0">🧩</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Published Quizzes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $publishedQuizzesCount ?? 0 }}</div>
            </div>
        </div>
    </div>

    <!-- MAIN 2-ZONE WORKSPACE (CLASSES GRID + RIGHT CONTEXT RAIL) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSES -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                    <span>🏫 My Classes</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-xs font-black">{{ $ownedClasses->count() }}</span>
                </h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    View Directory &rarr;
                </a>
            </div>

            @if($ownedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ownedClasses as $class)
                        @php
                            $subj = strtolower((string) ($class->subject ?? ''));
                            $isMath = str_contains($subj, 'math');
                            $isEng  = str_contains($subj, 'eng');
                            $accent = $isMath
                                ? ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'icon' => '🔢']
                                : ($isEng
                                    ? ['bar' => 'bg-lime-500', 'pill' => 'bg-lime-100 text-lime-800 border-lime-200', 'icon' => '📖']
                                    : ['bar' => 'bg-amber-500', 'pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => '🎓']);
                            $pendingReqCount = (int) ($class->pending_students_count ?? 0);
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white overflow-hidden flex flex-col shadow-2xs hover:border-[#38BDF8] transition-all">
                            <div class="h-2 {{ $accent['bar'] }}"></div>
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $accent['pill'] }}">
                                        {{ $accent['icon'] }} {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="px-2.5 py-0.5 rounded-lg bg-purple-50 border border-purple-200 text-brand-purple font-black text-xs tracking-widest">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="font-display text-lg font-bold text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h3>

                                <div class="mt-2 space-y-1 text-xs font-bold text-slate-500">
                                    <div>🏷️ Section: <span class="text-brand-text font-extrabold">{{ $class->section ?? 'All Sections' }}</span></div>
                                    <div class="text-[#0066D6] font-extrabold truncate">🗓️ {{ $class->formatted_schedule }}</div>
                                </div>

                                @if($pendingReqCount > 0)
                                    <div class="mt-3">
                                        <a href="{{ route('subjects.show', $class->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-100 border border-amber-300 text-amber-900 font-black text-[11px]">
                                            ⏳ {{ $pendingReqCount }} Pending {{ \Illuminate\Support\Str::plural('Approval', $pendingReqCount) }} &rarr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-4 pt-3 border-t-2 border-dashed border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-extrabold text-slate-500">
                                        👥 {{ $class->students_count ?? 0 }} Learners
                                    </span>
                                    <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3.5">
                                        Open Class &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🏫</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Created Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1 mb-4">
                        Create your first classroom with a schedule and section to invite students via class code or QR link.
                    </p>
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        ➕ Create First Classroom
                    </button>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: CONTEXTUAL RAIL (PENDING REQUESTS + RECENT QUIZZES) -->
        <div class="lg:col-span-4 space-y-5">
            @if($totalPendingApprovals > 0)
                <div class="card-tactile bg-amber-50/80 border-amber-400">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-display text-base font-bold text-amber-950">⏳ Action Required</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-xs">{{ $totalPendingApprovals }}</span>
                    </div>
                    <p class="text-xs font-bold text-amber-900 mb-3">
                        Students with mismatched sections are waiting for your approval:
                    </p>
                    <div class="space-y-2">
                        @foreach($ownedClasses->filter(fn ($c) => ($c->pending_students_count ?? 0) > 0) as $pClass)
                            <a href="{{ route('subjects.show', $pClass->id) }}"
                               class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 transition-colors">
                                <span class="font-black text-xs text-brand-text truncate">{{ $pClass->name }}</span>
                                <span class="text-[11px] font-black text-amber-800 shrink-0">{{ $pClass->pending_students_count }} pending &rarr;</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Recent Quizzes</h3>
                    <span class="text-[11px] font-black text-slate-400">Latest 5</span>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $rq)
                            <a href="{{ route('subjects.show', $rq->class_id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-black text-xs text-brand-text truncate">{{ $rq->title }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $rq->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $rq->published_at ? 'Published' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-bold text-slate-500 mt-1 truncate">
                                    🏫 {{ $rq->classroom->name ?? 'Classroom' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No quizzes created yet. Open a class to build one!
                    </p>
                @endif
            </div>
        </div>
    </div>
@else
                                        <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3">
                                            Enter &rarr;
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-10 bg-brand-bg/60 rounded-2xl border-2 border-dashed border-brand-border">
                        <p class="text-xs sm:text-sm font-extrabold text-slate-500 mb-3">
                            @if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
    @endphp

    <!-- TEACHER COMPACT HEADER BANNER -->
    <div class="card-tactile mb-6 bg-white border-4 border-[#B8E2F8]">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#E0F7FC] border border-[#38BDF8] text-[#0066D6] font-black text-[11px] uppercase tracking-wider mb-1.5">
                    <span>🧑‍🏫 Teacher Workspace</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                    Welcome back, {{ Auth::user()->first_name }}!
                </h1>
                <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                    Manage your classes, review pending section requests, and monitor quizzes from one orderly hub.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                        class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-4 cursor-pointer">
                    ➕ Create Class
                </button>
                <a href="{{ route('subjects.index') }}" class="btn-tactile-ghost text-xs sm:text-sm py-2.5 px-4">
                    📚 All Classes
                </a>
            </div>
        </div>
    </div>

    <!-- 3-CARD KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-sky-100 border-2 border-sky-300 flex items-center justify-center text-2xl shrink-0">🏫</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Active Classes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $activeClassesCount ?? $ownedClasses->count() }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-lime-100 border-2 border-lime-300 flex items-center justify-center text-2xl shrink-0">👥</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Enrolled Learners</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $totalStudentsCount ?? 0 }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 border-2 border-amber-300 flex items-center justify-center text-2xl shrink-0">🧩</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Published Quizzes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $publishedQuizzesCount ?? 0 }}</div>
            </div>
        </div>
    </div>

    <!-- MAIN 2-ZONE WORKSPACE (CLASSES GRID + RIGHT CONTEXT RAIL) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSES -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                    <span>🏫 My Classes</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-xs font-black">{{ $ownedClasses->count() }}</span>
                </h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    View Directory &rarr;
                </a>
            </div>

            @if($ownedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ownedClasses as $class)
                        @php
                            $subj = strtolower((string) ($class->subject ?? ''));
                            $isMath = str_contains($subj, 'math');
                            $isEng  = str_contains($subj, 'eng');
                            $accent = $isMath
                                ? ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'icon' => '🔢']
                                : ($isEng
                                    ? ['bar' => 'bg-lime-500', 'pill' => 'bg-lime-100 text-lime-800 border-lime-200', 'icon' => '📖']
                                    : ['bar' => 'bg-amber-500', 'pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => '🎓']);
                            $pendingReqCount = (int) ($class->pending_students_count ?? 0);
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white overflow-hidden flex flex-col shadow-2xs hover:border-[#38BDF8] transition-all">
                            <div class="h-2 {{ $accent['bar'] }}"></div>
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $accent['pill'] }}">
                                        {{ $accent['icon'] }} {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="px-2.5 py-0.5 rounded-lg bg-purple-50 border border-purple-200 text-brand-purple font-black text-xs tracking-widest">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="font-display text-lg font-bold text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h3>

                                <div class="mt-2 space-y-1 text-xs font-bold text-slate-500">
                                    <div>🏷️ Section: <span class="text-brand-text font-extrabold">{{ $class->section ?? 'All Sections' }}</span></div>
                                    <div class="text-[#0066D6] font-extrabold truncate">🗓️ {{ $class->formatted_schedule }}</div>
                                </div>

                                @if($pendingReqCount > 0)
                                    <div class="mt-3">
                                        <a href="{{ route('subjects.show', $class->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-100 border border-amber-300 text-amber-900 font-black text-[11px]">
                                            ⏳ {{ $pendingReqCount }} Pending {{ \Illuminate\Support\Str::plural('Approval', $pendingReqCount) }} &rarr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-4 pt-3 border-t-2 border-dashed border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-extrabold text-slate-500">
                                        👥 {{ $class->students_count ?? 0 }} Learners
                                    </span>
                                    <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3.5">
                                        Open Class &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🏫</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Created Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1 mb-4">
                        Create your first classroom with a schedule and section to invite students via class code or QR link.
                    </p>
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        ➕ Create First Classroom
                    </button>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: CONTEXTUAL RAIL (PENDING REQUESTS + RECENT QUIZZES) -->
        <div class="lg:col-span-4 space-y-5">
            @if($totalPendingApprovals > 0)
                <div class="card-tactile bg-amber-50/80 border-amber-400">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-display text-base font-bold text-amber-950">⏳ Action Required</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-xs">{{ $totalPendingApprovals }}</span>
                    </div>
                    <p class="text-xs font-bold text-amber-900 mb-3">
                        Students with mismatched sections are waiting for your approval:
                    </p>
                    <div class="space-y-2">
                        @foreach($ownedClasses->filter(fn ($c) => ($c->pending_students_count ?? 0) > 0) as $pClass)
                            <a href="{{ route('subjects.show', $pClass->id) }}"
                               class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 transition-colors">
                                <span class="font-black text-xs text-brand-text truncate">{{ $pClass->name }}</span>
                                <span class="text-[11px] font-black text-amber-800 shrink-0">{{ $pClass->pending_students_count }} pending &rarr;</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Recent Quizzes</h3>
                    <span class="text-[11px] font-black text-slate-400">Latest 5</span>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $rq)
                            <a href="{{ route('subjects.show', $rq->class_id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-black text-xs text-brand-text truncate">{{ $rq->title }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $rq->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $rq->published_at ? 'Published' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-bold text-slate-500 mt-1 truncate">
                                    🏫 {{ $rq->classroom->name ?? 'Classroom' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No quizzes created yet. Open a class to build one!
                    </p>
                @endif
            </div>
        </div>
    </div>
@else
                                You haven't joined any subject worlds yet!
                            @endif
                        </p>
                        @if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
    @endphp

    <!-- TEACHER COMPACT HEADER BANNER -->
    <div class="card-tactile mb-6 bg-white border-4 border-[#B8E2F8]">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#E0F7FC] border border-[#38BDF8] text-[#0066D6] font-black text-[11px] uppercase tracking-wider mb-1.5">
                    <span>🧑‍🏫 Teacher Workspace</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                    Welcome back, {{ Auth::user()->first_name }}!
                </h1>
                <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                    Manage your classes, review pending section requests, and monitor quizzes from one orderly hub.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                        class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-4 cursor-pointer">
                    ➕ Create Class
                </button>
                <a href="{{ route('subjects.index') }}" class="btn-tactile-ghost text-xs sm:text-sm py-2.5 px-4">
                    📚 All Classes
                </a>
            </div>
        </div>
    </div>

    <!-- 3-CARD KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-sky-100 border-2 border-sky-300 flex items-center justify-center text-2xl shrink-0">🏫</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Active Classes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $activeClassesCount ?? $ownedClasses->count() }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-lime-100 border-2 border-lime-300 flex items-center justify-center text-2xl shrink-0">👥</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Enrolled Learners</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $totalStudentsCount ?? 0 }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 border-2 border-amber-300 flex items-center justify-center text-2xl shrink-0">🧩</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Published Quizzes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $publishedQuizzesCount ?? 0 }}</div>
            </div>
        </div>
    </div>

    <!-- MAIN 2-ZONE WORKSPACE (CLASSES GRID + RIGHT CONTEXT RAIL) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSES -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                    <span>🏫 My Classes</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-xs font-black">{{ $ownedClasses->count() }}</span>
                </h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    View Directory &rarr;
                </a>
            </div>

            @if($ownedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ownedClasses as $class)
                        @php
                            $subj = strtolower((string) ($class->subject ?? ''));
                            $isMath = str_contains($subj, 'math');
                            $isEng  = str_contains($subj, 'eng');
                            $accent = $isMath
                                ? ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'icon' => '🔢']
                                : ($isEng
                                    ? ['bar' => 'bg-lime-500', 'pill' => 'bg-lime-100 text-lime-800 border-lime-200', 'icon' => '📖']
                                    : ['bar' => 'bg-amber-500', 'pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => '🎓']);
                            $pendingReqCount = (int) ($class->pending_students_count ?? 0);
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white overflow-hidden flex flex-col shadow-2xs hover:border-[#38BDF8] transition-all">
                            <div class="h-2 {{ $accent['bar'] }}"></div>
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $accent['pill'] }}">
                                        {{ $accent['icon'] }} {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="px-2.5 py-0.5 rounded-lg bg-purple-50 border border-purple-200 text-brand-purple font-black text-xs tracking-widest">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="font-display text-lg font-bold text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h3>

                                <div class="mt-2 space-y-1 text-xs font-bold text-slate-500">
                                    <div>🏷️ Section: <span class="text-brand-text font-extrabold">{{ $class->section ?? 'All Sections' }}</span></div>
                                    <div class="text-[#0066D6] font-extrabold truncate">🗓️ {{ $class->formatted_schedule }}</div>
                                </div>

                                @if($pendingReqCount > 0)
                                    <div class="mt-3">
                                        <a href="{{ route('subjects.show', $class->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-100 border border-amber-300 text-amber-900 font-black text-[11px]">
                                            ⏳ {{ $pendingReqCount }} Pending {{ \Illuminate\Support\Str::plural('Approval', $pendingReqCount) }} &rarr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-4 pt-3 border-t-2 border-dashed border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-extrabold text-slate-500">
                                        👥 {{ $class->students_count ?? 0 }} Learners
                                    </span>
                                    <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3.5">
                                        Open Class &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🏫</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Created Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1 mb-4">
                        Create your first classroom with a schedule and section to invite students via class code or QR link.
                    </p>
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        ➕ Create First Classroom
                    </button>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: CONTEXTUAL RAIL (PENDING REQUESTS + RECENT QUIZZES) -->
        <div class="lg:col-span-4 space-y-5">
            @if($totalPendingApprovals > 0)
                <div class="card-tactile bg-amber-50/80 border-amber-400">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-display text-base font-bold text-amber-950">⏳ Action Required</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-xs">{{ $totalPendingApprovals }}</span>
                    </div>
                    <p class="text-xs font-bold text-amber-900 mb-3">
                        Students with mismatched sections are waiting for your approval:
                    </p>
                    <div class="space-y-2">
                        @foreach($ownedClasses->filter(fn ($c) => ($c->pending_students_count ?? 0) > 0) as $pClass)
                            <a href="{{ route('subjects.show', $pClass->id) }}"
                               class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 transition-colors">
                                <span class="font-black text-xs text-brand-text truncate">{{ $pClass->name }}</span>
                                <span class="text-[11px] font-black text-amber-800 shrink-0">{{ $pClass->pending_students_count }} pending &rarr;</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Recent Quizzes</h3>
                    <span class="text-[11px] font-black text-slate-400">Latest 5</span>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $rq)
                            <a href="{{ route('subjects.show', $rq->class_id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-black text-xs text-brand-text truncate">{{ $rq->title }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $rq->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $rq->published_at ? 'Published' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-bold text-slate-500 mt-1 truncate">
                                    🏫 {{ $rq->classroom->name ?? 'Classroom' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No quizzes created yet. Open a class to build one!
                    </p>
                @endif
            </div>
        </div>
    </div>
@else
                            <button type="button" onclick="document.getElementById('join-class-modal')?.classList.remove('hidden')" class="btn-tactile-primary text-xs py-2 px-4 cursor-pointer">
                                🔑 Enter Class Code
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <!-- Right Side Column (Medal Treasure Box for Students + Recent Quizzes Feed) -->
        <div class="lg:col-span-5 xl:col-span-4 flex flex-col gap-6">

            @include('partials.medal-box')

            @php
                $visibleDashboardQuizzes = collect($recentQuizzes ?? []);
                if (!Auth::user()->isTeacher() && Auth::user()->role !== 'admin') {
                    $currentStudentId = (int) Auth::id();
                    $visibleDashboardQuizzes = $visibleDashboardQuizzes->filter(function ($quiz) use ($currentStudentId) {
                        if (method_exists($quiz, 'isPublished') && !$quiz->isPublished()) {
                            return false;
                        }

                        $config = is_array($quiz->config) ? $quiz->config : [];
                        $rawTargets = $config['target_student_ids'] ?? null;

                        if (is_string($rawTargets)) {
                            $rawTargets = json_decode($rawTargets, true);
                        }

                        if (!is_array($rawTargets) || empty($rawTargets)) {
                            return true;
                        }

                        $targets = array_values(array_unique(array_filter(
                            array_map('intval', $rawTargets),
                            fn ($id) => $id > 0
                        )));

                        if (empty($targets)) {
                            return true;
                        }

                        return in_array($currentStudentId, $targets, true);
                    })->values();
                }
            @endphp

            <div class="card-tactile flex-1">
                <div class="flex justify-between items-center mb-4 sm:mb-6 pb-3 border-b-4 border-dashed border-brand-border">
                    <h3 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                        @if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
    @endphp

    <!-- TEACHER COMPACT HEADER BANNER -->
    <div class="card-tactile mb-6 bg-white border-4 border-[#B8E2F8]">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#E0F7FC] border border-[#38BDF8] text-[#0066D6] font-black text-[11px] uppercase tracking-wider mb-1.5">
                    <span>🧑‍🏫 Teacher Workspace</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                    Welcome back, {{ Auth::user()->first_name }}!
                </h1>
                <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                    Manage your classes, review pending section requests, and monitor quizzes from one orderly hub.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                        class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-4 cursor-pointer">
                    ➕ Create Class
                </button>
                <a href="{{ route('subjects.index') }}" class="btn-tactile-ghost text-xs sm:text-sm py-2.5 px-4">
                    📚 All Classes
                </a>
            </div>
        </div>
    </div>

    <!-- 3-CARD KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-sky-100 border-2 border-sky-300 flex items-center justify-center text-2xl shrink-0">🏫</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Active Classes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $activeClassesCount ?? $ownedClasses->count() }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-lime-100 border-2 border-lime-300 flex items-center justify-center text-2xl shrink-0">👥</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Enrolled Learners</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $totalStudentsCount ?? 0 }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 border-2 border-amber-300 flex items-center justify-center text-2xl shrink-0">🧩</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Published Quizzes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $publishedQuizzesCount ?? 0 }}</div>
            </div>
        </div>
    </div>

    <!-- MAIN 2-ZONE WORKSPACE (CLASSES GRID + RIGHT CONTEXT RAIL) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSES -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                    <span>🏫 My Classes</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-xs font-black">{{ $ownedClasses->count() }}</span>
                </h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    View Directory &rarr;
                </a>
            </div>

            @if($ownedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ownedClasses as $class)
                        @php
                            $subj = strtolower((string) ($class->subject ?? ''));
                            $isMath = str_contains($subj, 'math');
                            $isEng  = str_contains($subj, 'eng');
                            $accent = $isMath
                                ? ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'icon' => '🔢']
                                : ($isEng
                                    ? ['bar' => 'bg-lime-500', 'pill' => 'bg-lime-100 text-lime-800 border-lime-200', 'icon' => '📖']
                                    : ['bar' => 'bg-amber-500', 'pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => '🎓']);
                            $pendingReqCount = (int) ($class->pending_students_count ?? 0);
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white overflow-hidden flex flex-col shadow-2xs hover:border-[#38BDF8] transition-all">
                            <div class="h-2 {{ $accent['bar'] }}"></div>
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $accent['pill'] }}">
                                        {{ $accent['icon'] }} {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="px-2.5 py-0.5 rounded-lg bg-purple-50 border border-purple-200 text-brand-purple font-black text-xs tracking-widest">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="font-display text-lg font-bold text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h3>

                                <div class="mt-2 space-y-1 text-xs font-bold text-slate-500">
                                    <div>🏷️ Section: <span class="text-brand-text font-extrabold">{{ $class->section ?? 'All Sections' }}</span></div>
                                    <div class="text-[#0066D6] font-extrabold truncate">🗓️ {{ $class->formatted_schedule }}</div>
                                </div>

                                @if($pendingReqCount > 0)
                                    <div class="mt-3">
                                        <a href="{{ route('subjects.show', $class->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-100 border border-amber-300 text-amber-900 font-black text-[11px]">
                                            ⏳ {{ $pendingReqCount }} Pending {{ \Illuminate\Support\Str::plural('Approval', $pendingReqCount) }} &rarr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-4 pt-3 border-t-2 border-dashed border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-extrabold text-slate-500">
                                        👥 {{ $class->students_count ?? 0 }} Learners
                                    </span>
                                    <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3.5">
                                        Open Class &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🏫</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Created Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1 mb-4">
                        Create your first classroom with a schedule and section to invite students via class code or QR link.
                    </p>
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        ➕ Create First Classroom
                    </button>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: CONTEXTUAL RAIL (PENDING REQUESTS + RECENT QUIZZES) -->
        <div class="lg:col-span-4 space-y-5">
            @if($totalPendingApprovals > 0)
                <div class="card-tactile bg-amber-50/80 border-amber-400">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-display text-base font-bold text-amber-950">⏳ Action Required</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-xs">{{ $totalPendingApprovals }}</span>
                    </div>
                    <p class="text-xs font-bold text-amber-900 mb-3">
                        Students with mismatched sections are waiting for your approval:
                    </p>
                    <div class="space-y-2">
                        @foreach($ownedClasses->filter(fn ($c) => ($c->pending_students_count ?? 0) > 0) as $pClass)
                            <a href="{{ route('subjects.show', $pClass->id) }}"
                               class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 transition-colors">
                                <span class="font-black text-xs text-brand-text truncate">{{ $pClass->name }}</span>
                                <span class="text-[11px] font-black text-amber-800 shrink-0">{{ $pClass->pending_students_count }} pending &rarr;</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Recent Quizzes</h3>
                    <span class="text-[11px] font-black text-slate-400">Latest 5</span>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $rq)
                            <a href="{{ route('subjects.show', $rq->class_id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-black text-xs text-brand-text truncate">{{ $rq->title }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $rq->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $rq->published_at ? 'Published' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-bold text-slate-500 mt-1 truncate">
                                    🏫 {{ $rq->classroom->name ?? 'Classroom' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No quizzes created yet. Open a class to build one!
                    </p>
                @endif
            </div>
        </div>
    </div>
@else
                                        <a href="{{ route('quiz.show', $quiz->id) }}" class="btn-tactile-teal text-xs py-2 px-3.5 w-full sm:w-auto">
                                            Take Quiz
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-8 bg-brand-bg/60 rounded-2xl border-2 border-dashed border-brand-border">
                        <p class="text-xs font-bold text-slate-400">No quizzes available right now.</p>
                    </div>
                @endif
            </div>
        </div>

    </div>
</div>

@if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
    @endphp

    <!-- TEACHER COMPACT HEADER BANNER -->
    <div class="card-tactile mb-6 bg-white border-4 border-[#B8E2F8]">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-[#E0F7FC] border border-[#38BDF8] text-[#0066D6] font-black text-[11px] uppercase tracking-wider mb-1.5">
                    <span>🧑‍🏫 Teacher Workspace</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text leading-tight">
                    Welcome back, {{ Auth::user()->first_name }}!
                </h1>
                <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                    Manage your classes, review pending section requests, and monitor quizzes from one orderly hub.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                        class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-4 cursor-pointer">
                    ➕ Create Class
                </button>
                <a href="{{ route('subjects.index') }}" class="btn-tactile-ghost text-xs sm:text-sm py-2.5 px-4">
                    📚 All Classes
                </a>
            </div>
        </div>
    </div>

    <!-- 3-CARD KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-sky-100 border-2 border-sky-300 flex items-center justify-center text-2xl shrink-0">🏫</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Active Classes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $activeClassesCount ?? $ownedClasses->count() }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-lime-100 border-2 border-lime-300 flex items-center justify-center text-2xl shrink-0">👥</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Enrolled Learners</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $totalStudentsCount ?? 0 }}</div>
            </div>
        </div>

        <div class="card-tactile bg-white flex items-center gap-3.5 py-4 px-5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 border-2 border-amber-300 flex items-center justify-center text-2xl shrink-0">🧩</div>
            <div>
                <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Published Quizzes</div>
                <div class="font-display text-2xl font-bold text-brand-text">{{ $publishedQuizzesCount ?? 0 }}</div>
            </div>
        </div>
    </div>

    <!-- MAIN 2-ZONE WORKSPACE (CLASSES GRID + RIGHT CONTEXT RAIL) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSES -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text flex items-center gap-2">
                    <span>🏫 My Classes</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0066D6] text-xs font-black">{{ $ownedClasses->count() }}</span>
                </h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    View Directory &rarr;
                </a>
            </div>

            @if($ownedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ownedClasses as $class)
                        @php
                            $subj = strtolower((string) ($class->subject ?? ''));
                            $isMath = str_contains($subj, 'math');
                            $isEng  = str_contains($subj, 'eng');
                            $accent = $isMath
                                ? ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'icon' => '🔢']
                                : ($isEng
                                    ? ['bar' => 'bg-lime-500', 'pill' => 'bg-lime-100 text-lime-800 border-lime-200', 'icon' => '📖']
                                    : ['bar' => 'bg-amber-500', 'pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => '🎓']);
                            $pendingReqCount = (int) ($class->pending_students_count ?? 0);
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white overflow-hidden flex flex-col shadow-2xs hover:border-[#38BDF8] transition-all">
                            <div class="h-2 {{ $accent['bar'] }}"></div>
                            <div class="p-5 flex-1 flex flex-col">
                                <div class="flex items-center justify-between gap-2 mb-2.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $accent['pill'] }}">
                                        {{ $accent['icon'] }} {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="px-2.5 py-0.5 rounded-lg bg-purple-50 border border-purple-200 text-brand-purple font-black text-xs tracking-widest">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="font-display text-lg font-bold text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h3>

                                <div class="mt-2 space-y-1 text-xs font-bold text-slate-500">
                                    <div>🏷️ Section: <span class="text-brand-text font-extrabold">{{ $class->section ?? 'All Sections' }}</span></div>
                                    <div class="text-[#0066D6] font-extrabold truncate">🗓️ {{ $class->formatted_schedule }}</div>
                                </div>

                                @if($pendingReqCount > 0)
                                    <div class="mt-3">
                                        <a href="{{ route('subjects.show', $class->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-100 border border-amber-300 text-amber-900 font-black text-[11px]">
                                            ⏳ {{ $pendingReqCount }} Pending {{ \Illuminate\Support\Str::plural('Approval', $pendingReqCount) }} &rarr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-4 pt-3 border-t-2 border-dashed border-slate-100 flex items-center justify-between">
                                    <span class="text-xs font-extrabold text-slate-500">
                                        👥 {{ $class->students_count ?? 0 }} Learners
                                    </span>
                                    <a href="{{ route('subjects.show', $class->id) }}" class="btn-tactile-primary text-xs py-1.5 px-3.5">
                                        Open Class &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🏫</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Created Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1 mb-4">
                        Create your first classroom with a schedule and section to invite students via class code or QR link.
                    </p>
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.remove('hidden')"
                            class="btn-tactile-primary text-xs py-2.5 px-5 cursor-pointer">
                        ➕ Create First Classroom
                    </button>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: CONTEXTUAL RAIL (PENDING REQUESTS + RECENT QUIZZES) -->
        <div class="lg:col-span-4 space-y-5">
            @if($totalPendingApprovals > 0)
                <div class="card-tactile bg-amber-50/80 border-amber-400">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-display text-base font-bold text-amber-950">⏳ Action Required</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-xs">{{ $totalPendingApprovals }}</span>
                    </div>
                    <p class="text-xs font-bold text-amber-900 mb-3">
                        Students with mismatched sections are waiting for your approval:
                    </p>
                    <div class="space-y-2">
                        @foreach($ownedClasses->filter(fn ($c) => ($c->pending_students_count ?? 0) > 0) as $pClass)
                            <a href="{{ route('subjects.show', $pClass->id) }}"
                               class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 transition-colors">
                                <span class="font-black text-xs text-brand-text truncate">{{ $pClass->name }}</span>
                                <span class="text-[11px] font-black text-amber-800 shrink-0">{{ $pClass->pending_students_count }} pending &rarr;</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Recent Quizzes</h3>
                    <span class="text-[11px] font-black text-slate-400">Latest 5</span>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $rq)
                            <a href="{{ route('subjects.show', $rq->class_id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-black text-xs text-brand-text truncate">{{ $rq->title }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $rq->published_at ? 'bg-lime-100 text-lime-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $rq->published_at ? 'Published' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-bold text-slate-500 mt-1 truncate">
                                    🏫 {{ $rq->classroom->name ?? 'Classroom' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No quizzes created yet. Open a class to build one!
                    </p>
                @endif
            </div>
        </div>
    </div>
@else
    <!-- 🔑 JOIN CLASS MODAL -->
    <div id="join-class-modal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 hidden flex items-center justify-center p-3 sm:p-4">
        <div class="card-tactile max-w-md w-full bg-white border-4 border-brand-teal shadow-2xl p-5 sm:p-6 relative max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4 pb-3 border-b-4 border-dashed border-brand-border">
                <h3 class="font-display font-bold text-base sm:text-lg text-brand-text">🔑 Join a Subject World</h3>
                <button type="button" onclick="document.getElementById('join-class-modal')?.classList.add('hidden')" class="w-8 h-8 rounded-full bg-brand-coral text-white font-black flex items-center justify-center hover:scale-105 active:scale-95 transition-transform cursor-pointer">✕</button>
            </div>

            <form action="{{ route('classes.join') }}" method="POST" class="flex flex-col gap-3.5">
                @csrf
                <div>
                    <label class="block text-[11px] font-black text-gray-500 uppercase mb-1">Enter Teacher's Class Code</label>
                    <input type="text" name="class_code" placeholder="e.g. ABC123" class="w-full px-3.5 py-2.5 sm:py-3 rounded-xl border-3 border-brand-border bg-brand-bg font-extrabold text-sm sm:text-base tracking-widest text-center uppercase focus:outline-none focus:border-brand-teal" required>
                </div>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="submit" class="btn-tactile-teal text-xs py-2.5 px-5 w-full cursor-pointer">Unlock Classroom</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection