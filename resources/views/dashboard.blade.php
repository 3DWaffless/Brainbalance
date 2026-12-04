{{-- FILE: resources/views/dashboard.blade.php --}}
@extends('layouts.app')

@section('title', 'Dashboard - ' . config('app.name', 'BrainBalance'))

@section('content')
@if(Auth::user()->isTeacher())
    @php
        $totalPendingApprovals = $ownedClasses->sum(fn ($c) => (int) ($c->pending_students_count ?? 0));
        $openCreateModal = $errors->hasAny(['name', 'subject', 'class_code', 'section', 'schedule_date', 'schedule_days', 'start_time', 'end_time']);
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

    <!-- CREATE CLASSROOM MODAL -->
    <div id="create-class-modal"
         class="{{ $openCreateModal ? '' : 'hidden' }} fixed inset-0 z-50 flex items-center justify-center bg-[#0D2B4E]/55 backdrop-blur-xs p-4">
        <div class="relative w-full max-w-lg max-h-[90vh] overflow-y-auto bg-white border-4 border-[#B3E5FC] rounded-[30px] p-6 sm:p-7 shadow-2xl">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-black uppercase bg-[#E0F7FC] text-[#0066D6] border border-[#B3E5FC]">
                        New Classroom
                    </span>
                    <h2 class="text-xl font-black text-[#0D2B4E] mt-1">Create a Classroom</h2>
                </div>
                <button type="button"
                        onclick="document.getElementById('create-class-modal')?.classList.add('hidden')"
                        class="w-9 h-9 rounded-full bg-[#F2FAFF] hover:bg-[#E0F2FE] text-[#3E5A7A] font-black text-lg flex items-center justify-center border-2 border-[#B8E2F8] cursor-pointer">
                    ✕
                </button>
            </div>

            @if($errors->any())
                <div class="mb-4 p-3 rounded-2xl bg-rose-50 border-2 border-rose-200 text-xs font-extrabold text-rose-800">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('classes.store') }}" class="space-y-3.5">
                @csrf

                <div>
                    <label class="block text-[11px] font-black text-gray-500 uppercase mb-1">Classroom Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Grade 1 - Diamond Math"
                           class="w-full px-3.5 py-2.5 rounded-xl border-3 border-brand-border bg-brand-bg font-extrabold text-xs sm:text-sm focus:outline-none focus:border-brand-coral">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-black text-gray-500 uppercase mb-1">Subject *</label>
                        <select name="subject" required
                                class="w-full px-3.5 py-2.5 rounded-xl border-3 border-brand-border bg-brand-bg font-extrabold text-xs sm:text-sm focus:outline-none focus:border-brand-coral">
                            <option value="Math" @selected(old('subject') === 'Math')>Mathematics</option>
                            <option value="English" @selected(old('subject') === 'English')>English</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-black text-gray-500 uppercase mb-1">Section (Optional)</label>
                        <input type="text" name="section" value="{{ old('section') }}" placeholder="e.g. Grade 1 - Diamond"
                               class="w-full px-3.5 py-2.5 rounded-xl border-3 border-brand-border bg-brand-bg font-extrabold text-xs sm:text-sm focus:outline-none focus:border-brand-coral">
                    </div>
                </div>

                <div class="p-3 rounded-2xl bg-[#F2FAFF] border-2 border-[#B8E2F8] space-y-2.5">
                    <label class="block text-[11px] font-black text-[#0066D6] uppercase">🗓️ Class Date &amp; Time</label>

                    <div>
                        <label class="block text-[10px] font-black text-slate-500 uppercase mb-0.5">Class Date</label>
                        <input type="date" name="schedule_date" value="{{ old('schedule_date') }}"
                               class="w-full px-2.5 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                    </div>

                    <div>
                        <label class="block text-[10px] font-black text-slate-500 uppercase mb-1">Weekly Days (Optional)</label>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $day)
                                <label class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border-2 border-[#B8E2F8] text-xs font-black text-brand-text cursor-pointer select-none">
                                    <input type="checkbox" name="schedule_days[]" value="{{ $day }}" @checked(in_array($day, (array) old('schedule_days', []))) class="accent-[#0066D6]">
                                    <span>{{ $day }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-black text-slate-500 uppercase mb-0.5">Start Time</label>
                            <input type="time" name="start_time" value="{{ old('start_time') }}"
                                   class="w-full px-2.5 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-slate-500 uppercase mb-0.5">End Time</label>
                            <input type="time" name="end_time" value="{{ old('end_time') }}"
                                   class="w-full px-2.5 py-1.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-extrabold text-xs text-brand-text focus:outline-none focus:border-[#0066D6]">
                        </div>
                    </div>
                </div>

                <div>
                    <label for="create-class-code-input" class="block text-[11px] font-black text-gray-500 uppercase mb-1">Class Code</label>
                    <div class="flex items-center gap-2">
                        <input id="create-class-code-input" type="text" name="class_code" value="{{ old('class_code') }}" maxlength="12" placeholder="Auto-generated if blank"
                               class="flex-1 px-3.5 py-2.5 rounded-xl border-3 border-brand-border bg-brand-bg font-black uppercase tracking-widest text-xs sm:text-sm focus:outline-none focus:border-brand-coral">
                        <button type="button"
                                onclick="document.getElementById('create-class-code-input').value = Math.random().toString(36).substring(2, 8).toUpperCase();"
                                class="px-3 py-2.5 rounded-xl bg-[#F2FAFF] hover:bg-[#E0F2FE] border-2 border-[#B8E2F8] text-[#0066D6] font-black text-xs cursor-pointer">
                            🎲 Randomize
                        </button>
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button"
                            onclick="document.getElementById('create-class-modal')?.classList.add('hidden')"
                            class="px-4 py-2.5 rounded-2xl bg-[#F2FAFF] text-[#3E5A7A] font-extrabold text-xs border-2 border-[#B8E2F8] cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-5 cursor-pointer">
                        ✨ Create Classroom
                    </button>
                </div>
            </form>
        </div>
    </div>
@else
    <!-- STUDENT ADVENTURE HUB -->
    <div class="card-tactile mb-6 relative overflow-hidden"
         style="background: linear-gradient(135deg, #EBF5FF 0%, #FFFFFF 55%, #ECFCCB 100%) !important;">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border-2 border-sky-200 text-brand-coral font-black text-[11px] uppercase tracking-wider mb-2 shadow-2xs">
                    <span>🚀 Adventure Hub</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-brand-text">
                    Hi, {{ Auth::user()->first_name }}! Ready to learn? 🌟
                </h1>
                <p class="text-xs sm:text-sm font-extrabold text-slate-500 mt-1">
                    Enter your teacher&rsquo;s class code to unlock a subject world or jump into your active lessons below!
                </p>
            </div>

            <!-- JOIN CLASS CODE BOX -->
            <form method="POST" action="{{ route('classes.join') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 shrink-0">
                @csrf
                <input type="text" name="class_code" value="{{ old('class_code') }}" required maxlength="12"
                       placeholder="ENTER CLASS CODE"
                       class="px-4 py-2.5 rounded-2xl border-3 border-sky-300 bg-white font-black uppercase tracking-widest text-xs sm:text-sm text-brand-text focus:outline-none focus:border-[#0066D6]">
                <button type="submit" class="btn-tactile-primary text-xs sm:text-sm py-2.5 px-5 cursor-pointer">
                    🔑 Join Class
                </button>
            </form>
        </div>

        @if($errors->has('class_code'))
            <p class="mt-2 text-xs font-black text-rose-600">{{ $errors->first('class_code') }}</p>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- LEFT 8 COLS: MY CLASSROOMS -->
        <div class="lg:col-span-8 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-display text-lg sm:text-xl font-bold text-brand-text">🎒 My Classrooms</h2>
                <a href="{{ route('subjects.index') }}" class="text-xs font-black text-[#0066D6] hover:underline">
                    All Subjects &rarr;
                </a>
            </div>

            @if(isset($joinedClasses) && $joinedClasses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($joinedClasses as $class)
                        @php
                            $isPendingEnrollment = ($class->pivot->status ?? 'approved') === 'pending';
                        @endphp
                        <div class="rounded-3xl border-3 border-brand-border bg-white p-5 flex flex-col justify-between shadow-2xs">
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-sky-800 border border-sky-200 text-[10px] font-black uppercase">
                                        {{ ucfirst($class->subject ?? 'General') }}
                                    </span>
                                    @if($class->class_code || $class->code)
                                        <span class="text-[11px] font-black tracking-widest text-brand-purple">
                                            {{ $class->class_code ?? $class->code }}
                                        </span>
                                    @endif
                                </div>

                                <h4 class="font-black text-sm sm:text-base text-brand-text leading-snug">
                                    {{ $class->name }}
                                </h4>
                                <p class="text-xs font-bold text-slate-500 mt-1">
                                    {{ ucfirst($class->subject ?? 'General') }}@if($class->section) &bull; Sec. {{ $class->section }}@endif
                                </p>
                                <p class="text-[11px] font-extrabold text-[#0066D6] mt-1.5 flex items-center gap-1">
                                    <span>🗓️</span>
                                    <span class="truncate">{{ $class->formatted_schedule }}</span>
                                </p>
                            </div>

                            <div class="pt-3 border-t-2 border-dashed border-brand-border flex justify-between items-center mt-4">
                                <span class="text-[11px] font-extrabold text-slate-500">
                                    👥 {{ $class->students_count ?? 0 }} Learners
                                </span>
                                @if($isPendingEnrollment)
                                    <span class="px-2.5 py-1 rounded-xl bg-amber-100 border-2 border-amber-300 text-amber-900 font-black text-[10px]">
                                        ⏳ Pending Approval
                                    </span>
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
                <div class="card-tactile bg-white text-center py-12 px-6">
                    <div class="text-4xl mb-2">🎒</div>
                    <h3 class="font-display text-lg font-bold text-brand-text">No Classrooms Joined Yet</h3>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto mt-1">
                        Ask your teacher for a 6-character Class Code or scan their QR invite link to join your first class!
                    </p>
                </div>
            @endif
        </div>

        <!-- RIGHT 4 COLS: UPCOMING / PUBLISHED QUIZZES -->
        <div class="lg:col-span-4">
            <div class="card-tactile bg-white">
                <div class="flex items-center justify-between pb-2.5 mb-3 border-b-2 border-dashed border-slate-100">
                    <h3 class="font-display text-base font-bold text-brand-text">🧩 Available Quizzes</h3>
                </div>

                @if(isset($recentQuizzes) && $recentQuizzes->count() > 0)
                    <div class="space-y-2.5">
                        @foreach($recentQuizzes as $quiz)
                            <a href="{{ route('quizzes.show', $quiz->id) }}"
                               class="block p-3 rounded-2xl bg-[#F8FCFF] hover:bg-[#EBF6FF] border border-[#D4F1FC] transition-colors">
                                <div class="font-black text-xs text-brand-text">{{ $quiz->title }}</div>
                                <div class="text-[11px] font-bold text-slate-500 mt-0.5">
                                    🏫 {{ $quiz->classroom->name ?? 'Class Quiz' }}
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs font-bold text-slate-400 py-4 text-center">
                        No published quizzes right now.
                    </p>
                @endif
            </div>
        </div>
    </div>
@endif
@endsection
