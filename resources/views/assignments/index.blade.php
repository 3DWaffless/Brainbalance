{{-- FILE: resources/views/assignments/index.blade.php --}}
@extends('layouts.app')

@section('title', (Auth::user()->isTeacher() ? 'Teacher Assignments' : 'My Assignments') . ' - ' . config('app.name', 'BrainBalance'))

@section('content')
@php
    $isTeacher = Auth::user()->isTeacher() || Auth::user()->isAdmin();
@endphp

<div class="max-w-6xl mx-auto">
    <!-- Hero Banner -->
    <div class="p-6 rounded-3xl border-4 border-[#8B5CF6] shadow-[0_8px_0_#DDD6FE] mb-6"
         style="background: linear-gradient(135deg, #F5F3FF 0%, #EBF5FF 55%, #FFF7ED 100%);">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#8B5CF6] text-white font-black text-xs uppercase tracking-wider mb-2">
                    {{ $isTeacher ? '📋 Teacher Assignment Hub' : '📝 Quest Board' }}
                </span>
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-[#0D2B4E]">
                    {{ $isTeacher ? 'Uploaded Assignments' : 'My Assignments' }}
                </h1>
                <p class="text-xs sm:text-sm font-extrabold text-slate-600 mt-1">
                    {{ $isTeacher
                        ? 'Click any assignment to view who submitted, inspect their work, and award XP points.'
                        : 'Complete your assignments before the deadline to earn XP points and level up!' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if($isTeacher)
                    <button type="button"
                            onclick="document.getElementById('createAssignmentModal').classList.remove('hidden')"
                            class="px-4 py-2.5 rounded-2xl bg-gradient-to-r from-[#0066D6] to-[#1DC4DF] text-white font-display font-bold text-xs sm:text-sm border-2 border-[#004FA8] shadow-[0_4px_0_#004FA8] hover:-translate-y-0.5 transition cursor-pointer">
                        ➕ Post New Assignment
                    </button>
                    <a href="{{ route('assignments.index', array_filter(['filter' => 'all', 'class_id' => $selectedClassId])) }}"
                       class="px-3.5 py-2 rounded-2xl border-2 font-black text-xs transition-all {{ $filter === 'all' ? 'bg-[#8B5CF6] text-white border-[#6D28D9]' : 'bg-white text-purple-700 border-purple-200' }}">
                        All ({{ $counts['all'] }})
                    </a>
                    <a href="{{ route('assignments.index', array_filter(['filter' => 'needs_grading', 'class_id' => $selectedClassId])) }}"
                       class="px-3.5 py-2 rounded-2xl border-2 font-black text-xs transition-all {{ $filter === 'needs_grading' ? 'bg-[#FF8400] text-white border-[#D96B00]' : 'bg-white text-[#C2410C] border-orange-200' }}">
                        ⏳ Needs Grading ({{ $counts['needs_grading'] ?? 0 }})
                    </a>
                @else
                    <a href="{{ route('assignments.index', ['filter' => 'todo']) }}"
                       class="px-3.5 py-2 rounded-2xl border-2 font-black text-xs transition-all {{ $filter === 'todo' ? 'bg-[#0066D6] text-white border-[#004FA8] shadow-xs' : 'bg-white text-slate-600 border-[#B8E2F8]' }}">
                        📋 To-Do ({{ $counts['todo'] }})
                    </a>
                    <a href="{{ route('assignments.index', ['filter' => 'overdue']) }}"
                       class="px-3.5 py-2 rounded-2xl border-2 font-black text-xs transition-all {{ $filter === 'overdue' ? 'bg-rose-500 text-white border-rose-700 shadow-xs' : 'bg-white text-rose-600 border-rose-200' }}">
                        ⚠️ Overdue ({{ $counts['overdue'] }})
                    </a>
                    <a href="{{ route('assignments.index', ['filter' => 'completed']) }}"
                       class="px-3.5 py-2 rounded-2xl border-2 font-black text-xs transition-all {{ $filter === 'completed' ? 'bg-[#68CC18] text-white border-[#4FA30D] shadow-xs' : 'bg-white text-[#3E8708] border-lime-300' }}">
                        ✅ Turned In ({{ $counts['completed'] }})
                    </a>
                    <a href="{{ route('assignments.index', ['filter' => 'all']) }}"
                       class="px-3.5 py-2 rounded-2xl border-2 font-black text-xs transition-all {{ $filter === 'all' ? 'bg-[#8B5CF6] text-white border-[#6D28D9] shadow-xs' : 'bg-white text-purple-700 border-purple-200' }}">
                        All ({{ $counts['all'] }})
                    </a>
                @endif
            </div>
        </div>

        @if($isTeacher && isset($classes) && $classes->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 mt-4 pt-4 border-t-2 border-dashed border-purple-200">
                <span class="text-[11px] font-black uppercase text-slate-500 mr-1">Class Filter:</span>
                <a href="{{ route('assignments.index', ['filter' => $filter]) }}"
                   class="px-3 py-1 rounded-xl text-xs font-black border-2 {{ !$selectedClassId ? 'bg-[#0066D6] text-white border-[#004FA8]' : 'bg-white text-slate-600 border-[#B8E2F8]' }}">
                    All Classes
                </a>
                @foreach($classes as $cls)
                    <a href="{{ route('assignments.index', ['filter' => $filter, 'class_id' => $cls->id]) }}"
                       class="px-3 py-1 rounded-xl text-xs font-black border-2 {{ (int) $selectedClassId === (int) $cls->id ? 'bg-[#0066D6] text-white border-[#004FA8]' : 'bg-white text-slate-600 border-[#B8E2F8]' }}">
                        {{ $cls->name }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @if($assignments->isEmpty())
        <div class="card-tactile text-center py-12">
            <div class="text-5xl mb-3">{{ $isTeacher ? '📂' : '🎉' }}</div>
            <h3 class="font-display text-xl font-bold text-[#0D2B4E]">
                @if($isTeacher)
                    No assignments uploaded yet.
                @else
                    {{ $filter === 'todo' ? 'All caught up! No pending assignments.' : 'No assignments in this tab.' }}
                @endif
            </h3>
            <p class="text-xs sm:text-sm font-bold text-slate-500 mt-1">
                {{ $isTeacher
                    ? 'Click "Post New Assignment" above to assign tasks with XP rewards.'
                    : 'Check back later or explore your subjects for new lessons and quiz quests!' }}
            </p>
        </div>
    @else
        @if($isTeacher)
            <!-- TEACHER ASSIGNMENTS GRID -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                @foreach($assignments as $assignment)
                    @php
                        $totalStudents = $assignment->classroom?->students?->count() ?? 0;
                        $submittedCount = $assignment->submissions->pluck('student_id')->unique()->count();
                        $gradedCount = $assignment->submissions->whereNotNull('score')->pluck('student_id')->unique()->count();
                        $ungradedCount = $assignment->submissions->whereNull('score')->count();
                        $progressPct = $totalStudents > 0 ? min(100, round(($submittedCount / $totalStudents) * 100)) : 0;
                        $maxAttempts = max(1, (int) ($assignment->max_attempts ?? 3));
                    @endphp

                    <a href="{{ route('assignments.show', $assignment->id) }}"
                       class="group card-tactile border-3 border-[#B8E2F8] hover:border-[#0066D6] hover:-translate-y-1 transition-all flex flex-col justify-between">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <span class="px-3 py-0.5 rounded-full bg-[#EBF5FF] border border-[#93C5FD] text-[#0066D6] font-black text-[11px] uppercase">
                                    📚 {{ $assignment->classroom->name ?? 'Class' }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full bg-[#FFF7ED] border border-[#FDBA74] text-[#C2410C] font-black text-[11px]">
                                    ⭐ {{ $assignment->points ?? 100 }} XP • {{ $maxAttempts }} {{ \Illuminate\Support\Str::plural('try', $maxAttempts) }}
                                </span>
                            </div>

                            <h2 class="font-display text-lg font-bold text-[#0D2B4E] group-hover:text-[#0066D6] transition-colors">
                                {{ $assignment->title }}
                            </h2>

                            <p class="text-xs font-bold text-slate-500 mt-1.5 line-clamp-2 min-h-[32px]">
                                {{ $assignment->content ?: 'No additional instructions.' }}
                            </p>
                        </div>

                        <div class="mt-4 pt-3 border-t-2 border-dashed border-[#D4F1FC]">
                            <div class="flex items-center justify-between text-xs font-black text-[#0D2B4E] mb-1.5">
                                <span>📥 {{ $submittedCount }} / {{ $totalStudents }} Submitted</span>
                                <span class="text-[#3E8708]">✅ {{ $gradedCount }} Graded</span>
                            </div>
                            <div class="w-full h-2.5 rounded-full bg-[#E0F2FE] overflow-hidden mb-3">
                                <div class="h-full bg-gradient-to-r from-[#0066D6] to-[#68CC18] rounded-full" style="width: {{ $progressPct }}%;"></div>
                            </div>

                            <div class="flex items-center justify-between gap-2 text-[11px] font-black">
                                <span class="text-slate-500">
                                    📅 {{ $assignment->due_at ? $assignment->due_at->format('M d, Y • h:i A') : 'No due date' }}
                                </span>
                                @if($ungradedCount > 0)
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#FFF7ED] border border-[#FF8400] text-[#C2410C]">
                                        {{ $ungradedCount }} to grade &rarr;
                                    </span>
                                @else
                                    <span class="text-[#0066D6]">View Submissions &rarr;</span>
                                @endif
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @else
            <!-- STUDENT ASSIGNMENTS LIST -->
            <div class="flex flex-col gap-5">
                @foreach($assignments as $assignment)
                    @php
                        $dueInfo = $assignment->due_status;
                        $mySubmissions = $assignment->submissions->sortBy('attempt_number')->values();
                        $myAttemptCount = $mySubmissions->count();
                        $maxAttempts = max(1, (int) ($assignment->max_attempts ?? 3));
                        $latestSubmission = $mySubmissions->last();
                        $gradedSubmission = $mySubmissions->first(fn ($s) => $s->score !== null);
                        $maxXp = (int) ($assignment->points ?? 100);
                        $isGraded = (bool) $gradedSubmission;
                        $isPastDue = $assignment->due_at && $assignment->due_at->isPast();
                        $refFiles = $assignment->all_files;

                        $countdownStyle = match(true) {
                            $isGraded                        => 'bg-lime-100 text-lime-800 border-lime-300',
                            $myAttemptCount > 0              => 'bg-sky-100 text-[#0066D6] border-sky-300',
                            $isPastDue                       => 'bg-rose-100 text-rose-800 border-rose-300',
                            $dueInfo['state'] === 'urgent'   => 'bg-amber-100 text-amber-900 border-amber-400',
                            $dueInfo['state'] === 'upcoming' => 'bg-sky-100 text-[#0066D6] border-sky-300',
                            default                          => 'bg-slate-100 text-slate-600 border-slate-200',
                        };
                    @endphp

                    <div class="card-tactile border-3 {{ $isGraded ? 'border-lime-400' : ($myAttemptCount > 0 ? 'border-sky-300' : ($isPastDue ? 'border-rose-300' : 'border-[#B8E2F8]')) }}">
                        <div class="flex flex-col md:flex-row justify-between items-start gap-4">
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2 mb-2">
                                    <a href="{{ route('subjects.show', $assignment->class_id) }}"
                                       class="px-3 py-0.5 rounded-full bg-[#EBF5FF] border border-[#93C5FD] text-[#0066D6] font-black text-[11px] uppercase hover:bg-sky-100">
                                        📚 {{ $assignment->classroom->name ?? 'Class' }}
                                    </a>
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#FFF7ED] border border-[#FDBA74] text-[#C2410C] font-black text-[11px]">
                                        ⭐ {{ $maxXp }} XP
                                    </span>
                                    <span class="px-2.5 py-0.5 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-800 font-black text-[11px]">
                                        🔁 Attempts: {{ $myAttemptCount }} / {{ $maxAttempts }}
                                    </span>
                                    <span class="px-3 py-0.5 rounded-full border text-xs font-black {{ $countdownStyle }}">
                                        @if($isGraded)
                                            🏆 Graded: +{{ $gradedSubmission->score }} / {{ $maxXp }} XP
                                        @elseif($myAttemptCount > 0)
                                            ✅ Turned In • Awaiting Grade
                                        @elseif($isPastDue)
                                            🔒 {{ $dueInfo['label'] }}
                                        @else
                                            ⏳ {{ $dueInfo['label'] }}
                                        @endif
                                    </span>
                                </div>

                                <h2 class="font-display text-xl font-bold text-[#0D2B4E]">
                                    {{ $assignment->title }}
                                </h2>

                                @if($assignment->due_at)
                                    <p class="text-xs font-extrabold {{ $isPastDue ? 'text-rose-700' : 'text-slate-500' }} mt-1">
                                        📅 Due Date: <span class="{{ $isPastDue ? 'text-rose-800' : 'text-[#0D2B4E]' }}">{{ $assignment->due_at->format('l, M d, Y • h:i A') }}</span>
                                    </p>
                                @endif

                                @if($assignment->content)
                                    <p class="font-bold text-slate-700 text-sm leading-relaxed whitespace-pre-line mt-3 bg-[#F4FAFF] p-3.5 rounded-2xl border-2 border-[#D4F1FC]">
                                        {{ $assignment->content }}
                                    </p>
                                @endif

                                @if(!empty($refFiles))
                                    <div class="mt-3 space-y-2">
                                        <div class="text-[10px] font-black uppercase text-slate-400">Reference Files ({{ count($refFiles) }})</div>
                                        <div class="flex flex-wrap gap-2">
                                            @foreach($refFiles as $fileIdx => $rFile)
                                                <a href="{{ route('announcements.download', ['announcement' => $assignment->id, 'file' => $fileIdx]) }}"
                                                   class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border-2 border-[#B8E2F8] text-[#0066D6] font-black text-xs hover:bg-sky-50">
                                                    📎 {{ $rFile['name'] }}
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <!-- Student Turn-In & Grade Result Panel -->
                            <div class="w-full md:w-96 bg-[#F2FAFF] border-2 border-[#B8E2F8] rounded-2xl p-4 shrink-0 space-y-3">
                                @if($myAttemptCount > 0)
                                    <div class="space-y-2.5 pb-2 border-b-2 border-dashed border-sky-200">
                                        <div class="text-xs font-black text-[#3E8708]">
                                            ✅ {{ $myAttemptCount }} {{ \Illuminate\Support\Str::plural('Attempt', $myAttemptCount) }} Submitted
                                        </div>

                                        @if($isGraded)
                                            @php
                                                $pct = $maxXp > 0 ? round(($gradedSubmission->score / $maxXp) * 100, 1) : 100;
                                            @endphp
                                            <div class="p-3 rounded-xl bg-lime-100 border-2 border-lime-400 text-lime-950">
                                                <div class="text-[11px] font-black uppercase text-[#3E8708]">Teacher Grade &amp; XP</div>
                                                <div class="font-display text-lg font-bold mt-0.5">
                                                    ⭐ +{{ $gradedSubmission->score }} / {{ $maxXp }} XP ({{ $pct }}%)
                                                </div>
                                                @if($gradedSubmission->teacher_feedback)
                                                    <div class="mt-2 text-xs font-bold text-slate-700 bg-white p-2.5 rounded-xl border border-lime-300">
                                                        💬 "{{ $gradedSubmission->teacher_feedback }}"
                                                    </div>
                                                @endif
                                            </div>
                                        @endif

                                        @foreach($mySubmissions as $sub)
                                            @php
                                                $subFiles = $sub->all_files;
                                            @endphp
                                            <div class="p-2.5 rounded-xl bg-white border border-[#B8E2F8] space-y-1.5 text-xs">
                                                <div class="flex items-center justify-between">
                                                    <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 font-black text-[10px]">
                                                        Attempt #{{ $sub->attempt_number ?? $loop->iteration }}
                                                    </span>
                                                    <span class="text-[10px] font-bold text-slate-400">
                                                        {{ $sub->submitted_at?->diffForHumans() }}
                                                    </span>
                                                </div>

                                                @if($sub->answer_text)
                                                    <div class="text-xs font-bold text-slate-600 bg-slate-50 p-2 rounded-lg border border-slate-100 whitespace-pre-line">
                                                        {{ $sub->answer_text }}
                                                    </div>
                                                @endif

                                                @foreach($subFiles as $sIdx => $sFile)
                                                    <a href="{{ route('assignments.submission.download', ['submission' => $sub->id, 'file' => $sIdx]) }}"
                                                       class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#F2FAFF] border border-[#93C5FD] text-[11px] font-black text-[#0066D6] hover:bg-sky-100 truncate">
                                                        <span>📎</span>
                                                        <span class="truncate">{{ $sFile['name'] }}</span>
                                                    </a>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                @if(!$isGraded)
                                    @if($isPastDue)
                                        <div class="p-3 rounded-xl bg-rose-50 border-2 border-rose-300 text-xs font-black text-rose-800 flex items-start gap-2">
                                            <span>🔒</span>
                                            <span>Submissions Closed — The deadline passed on {{ $assignment->due_at->format('M d, Y g:i A') }}. Uploads are no longer accepted.</span>
                                        </div>
                                    @elseif($myAttemptCount < $maxAttempts)
                                        <form action="{{ route('assignments.submit', $assignment->id) }}" method="POST" enctype="multipart/form-data"
                                              data-due-ts="{{ $assignment->due_at ? $assignment->due_at->timestamp * 1000 : '' }}"
                                              onsubmit="return checkAssignIndexDeadline(event, this)"
                                              class="space-y-2.5">
                                            @csrf
                                            <div>
                                                <label class="block text-[10px] font-black text-slate-500 uppercase mb-1">Your Answer (Optional if attaching files)</label>
                                                <textarea name="answer_text" rows="3" placeholder="Write your answer here..."
                                                          class="w-full p-2.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-[#0D2B4E] focus:outline-none focus:border-[#0066D6] resize-none">{{ $latestSubmission?->answer_text }}</textarea>
                                            </div>

                                            <div class="p-2.5 rounded-xl bg-white border-2 border-dashed border-[#B8E2F8] space-y-2">
                                                <div id="assign-idx-files-list-{{ $assignment->id }}" class="hidden space-y-1.5"></div>

                                                <input type="file" id="assign-idx-picker-{{ $assignment->id }}" multiple class="hidden"
                                                       onchange="handleAssignIdxFilesSelected({{ $assignment->id }}, this)">
                                                <input type="file" id="assign-idx-hidden-{{ $assignment->id }}" name="files[]" multiple class="hidden">

                                                <div class="flex items-center justify-between gap-2">
                                                    <button type="button" onclick="document.getElementById('assign-idx-picker-{{ $assignment->id }}').click()"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#E0F2FE] hover:bg-[#BAE6FD] border border-[#7DD3FC] text-[#0066D6] font-black text-[11px] cursor-pointer">
                                                        <span>📎</span>
                                                        <span id="assign-idx-add-label-{{ $assignment->id }}">+ Add File</span>
                                                    </button>
                                                    <span class="text-[10px] font-bold text-slate-400">Multiple files allowed</span>
                                                </div>
                                            </div>

                                            <button type="submit" class="btn-tactile-primary w-full text-xs py-2 cursor-pointer">
                                                📤 Submit Attempt #{{ $myAttemptCount + 1 }} of {{ $maxAttempts }}
                                            </button>
                                        </form>
                                    @else
                                        <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-300 text-xs font-black text-amber-900">
                                            Maximum attempts ({{ $maxAttempts }}) reached for this assignment.
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
</div>

@if($isTeacher)
<!-- Post New Assignment Modal -->
<div id="createAssignmentModal"
     onclick="if(event.target===this) this.classList.add('hidden')"
     class="hidden fixed inset-0 z-50 bg-[#0D2B4E]/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="w-full max-w-xl max-h-[92vh] overflow-y-auto bg-white rounded-[28px] border-4 border-[#B8E2F8] shadow-xl">
        <div class="h-1.5 w-full bg-gradient-to-r from-[#0066D6] via-[#1DC4DF] via-[#68CC18] to-[#FF8400]"></div>
        <div class="p-5 sm:p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-display text-xl font-bold text-[#0D2B4E]">➕ Post New Assignment</h2>
                <button type="button"
                        onclick="document.getElementById('createAssignmentModal').classList.add('hidden')"
                        class="w-9 h-9 rounded-xl bg-[#F2FAFF] border-2 border-[#B8E2F8] font-black text-[#0D2B4E] cursor-pointer">
                    ✕
                </button>
            </div>

            <!-- Inline Validation Banner (No Refresh) -->
            <div id="modal-assign-alert" class="hidden mb-4 p-3 rounded-2xl bg-rose-50 border-2 border-rose-300 text-rose-800 font-black text-xs flex items-center justify-between gap-2">
                <span id="modal-assign-alert-text">⚠️ Assignment Title is required.</span>
                <button type="button" onclick="document.getElementById('modal-assign-alert').classList.add('hidden')" class="text-rose-500 hover:text-rose-800 font-black cursor-pointer">✕</button>
            </div>

            <form action="{{ route('assignments.store') }}" method="POST" enctype="multipart/form-data"
                  onsubmit="return validateModalAssignmentForm(event)" novalidate class="space-y-4">
                @csrf
                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Classroom *</label>
                    <select name="class_id" class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}" {{ (int) $selectedClassId === (int) $c->id ? 'selected' : '' }}>
                                {{ $c->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Assignment Title *</label>
                    <input type="text" id="modal-assign-title" name="title" placeholder="e.g. Grade 3 Fractions Worksheet"
                           oninput="this.classList.remove('border-rose-400','bg-rose-50'); document.getElementById('modal-assign-alert').classList.add('hidden');"
                           class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Max XP Points *</label>
                        <input type="number" name="points" value="100" min="5" max="5000" step="5"
                               class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Allowed Attempts *</label>
                        <select name="max_attempts"
                                class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                            @foreach([1, 2, 3, 4, 5, 10] as $attemptOpt)
                                <option value="{{ $attemptOpt }}" @selected($attemptOpt === 3)>
                                    {{ $attemptOpt }} {{ \Illuminate\Support\Str::plural('Attempt', $attemptOpt) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Due Date</label>
                        <input type="datetime-local" name="due_at" value="{{ now()->addDays(3)->format('Y-m-d\TH:i') }}"
                               class="w-full px-3 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-xs text-[#0D2B4E]">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Instructions</label>
                    <textarea name="content" rows="3" placeholder="Explain what students need to submit..."
                              class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-sm text-[#0D2B4E]"></textarea>
                </div>

                <!-- Multi-file Reference Attachments (No native Choose File text) -->
                <div class="p-3.5 rounded-2xl bg-[#F2FAFF] border-2 border-dashed border-[#93C5FD] space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-[11px] font-black uppercase text-[#0066D6]">📎 Reference Files (Multiple Supported)</label>
                        <span id="modal-assign-file-count" class="text-[10px] font-extrabold text-slate-400">0 files attached</span>
                    </div>

                    <div id="modal-assign-files-list" class="hidden space-y-1.5"></div>

                    <input type="file" id="modal-assign-picker" multiple class="hidden" onchange="handleModalAssignFilesSelected(this)">
                    <input type="file" id="modal-assign-hidden" name="files[]" multiple class="hidden">

                    <div class="pt-1 flex items-center justify-between gap-2">
                        <button type="button" onclick="document.getElementById('modal-assign-picker').click()"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#E0F2FE] hover:bg-[#BAE6FD] border-2 border-[#7DD3FC] text-[#0066D6] font-black text-xs cursor-pointer">
                            <span>📎</span>
                            <span id="modal-assign-add-label">+ Add File</span>
                        </button>
                        <span class="text-[10px] font-bold text-slate-400">Optional worksheets or rubrics</span>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button"
                            onclick="document.getElementById('createAssignmentModal').classList.add('hidden')"
                            class="px-4 py-2.5 rounded-2xl bg-[#F2FAFF] border-2 border-[#B8E2F8] font-black text-xs text-slate-600 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-5 py-2.5 rounded-2xl bg-gradient-to-r from-[#68CC18] to-[#52B00E] text-white font-display font-bold text-sm border-2 border-[#46910D] shadow-[0_4px_0_#46910D] cursor-pointer">
                        🚀 Post Assignment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<script>
    function escapeAssignHtml(str) {
        return String(str).replace(/[&<>"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[m]);
    }

    function validateModalAssignmentForm(event) {
        const titleEl = document.getElementById('modal-assign-title');
        const alertBox = document.getElementById('modal-assign-alert');
        const alertText = document.getElementById('modal-assign-alert-text');

        if (titleEl && titleEl.value.trim() === '') {
            event.preventDefault();
            if (alertText) alertText.textContent = '⚠️ Assignment Title is required before posting.';
            if (alertBox) alertBox.classList.remove('hidden');
            titleEl.classList.add('border-rose-400', 'bg-rose-50');
            titleEl.focus();
            return false;
        }
        return true;
    }

    function checkAssignIndexDeadline(event, form) {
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

    // Teacher modal multi-file picker
    const modalAssignFiles = [];

    function handleModalAssignFilesSelected(input) {
        if (!input || !input.files || !input.files.length) return;
        Array.from(input.files).forEach(file => {
            const exists = modalAssignFiles.some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
            if (!exists) modalAssignFiles.push(file);
        });
        input.value = '';
        syncModalAssignFiles();
    }

    function removeModalAssignFile(idx) {
        modalAssignFiles.splice(idx, 1);
        syncModalAssignFiles();
    }

    function syncModalAssignFiles() {
        const hiddenInput = document.getElementById('modal-assign-hidden');
        const listEl = document.getElementById('modal-assign-files-list');
        const addLabel = document.getElementById('modal-assign-add-label');
        const countEl = document.getElementById('modal-assign-file-count');
        if (!hiddenInput || !listEl) return;

        const dt = new DataTransfer();
        modalAssignFiles.forEach(file => dt.items.add(file));
        hiddenInput.files = dt.files;

        if (addLabel) addLabel.textContent = modalAssignFiles.length > 0 ? '+ Add Another File' : '+ Add File';
        if (countEl) countEl.textContent = modalAssignFiles.length === 1 ? '1 file attached' : `${modalAssignFiles.length} files attached`;

        if (modalAssignFiles.length === 0) {
            listEl.innerHTML = '';
            listEl.classList.add('hidden');
            return;
        }

        listEl.classList.remove('hidden');
        listEl.innerHTML = modalAssignFiles.map((file, idx) => {
            const ext = (file.name.split('.').pop() || 'FILE').toUpperCase();
            return `<div class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-xl bg-white border border-[#B8E2F8]">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="px-1.5 py-0.5 rounded bg-sky-100 text-[#0066D6] font-black text-[10px] shrink-0">${escapeAssignHtml(ext)}</span>
                    <span class="text-xs font-extrabold text-[#0D2B4E] truncate">${escapeAssignHtml(file.name)}</span>
                </div>
                <button type="button" onclick="removeModalAssignFile(${idx})" class="w-5 h-5 rounded bg-rose-50 text-rose-600 font-black text-[11px] cursor-pointer shrink-0">✕</button>
            </div>`;
        }).join('');
    }

    // Student multi-file picker
    const assignIdxStudentFiles = {};

    function handleAssignIdxFilesSelected(assignmentId, input) {
        if (!input || !input.files || !input.files.length) return;
        if (!assignIdxStudentFiles[assignmentId]) assignIdxStudentFiles[assignmentId] = [];
        Array.from(input.files).forEach(file => {
            const exists = assignIdxStudentFiles[assignmentId].some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
            if (!exists) assignIdxStudentFiles[assignmentId].push(file);
        });
        input.value = '';
        syncAssignIdxStudentFiles(assignmentId);
    }

    function removeAssignIdxStudentFile(assignmentId, idx) {
        if (!assignIdxStudentFiles[assignmentId]) return;
        assignIdxStudentFiles[assignmentId].splice(idx, 1);
        syncAssignIdxStudentFiles(assignmentId);
    }

    function syncAssignIdxStudentFiles(assignmentId) {
        const files = assignIdxStudentFiles[assignmentId] || [];
        const hiddenInput = document.getElementById('assign-idx-hidden-' + assignmentId);
        const listEl = document.getElementById('assign-idx-files-list-' + assignmentId);
        const addLabel = document.getElementById('assign-idx-add-label-' + assignmentId);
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
                    <span class="px-1.5 py-0.5 rounded bg-sky-100 text-[#0066D6] font-black text-[10px] shrink-0">${escapeAssignHtml(ext)}</span>
                    <span class="text-xs font-extrabold text-[#0D2B4E] truncate">${escapeAssignHtml(file.name)}</span>
                </div>
                <button type="button" onclick="removeAssignIdxStudentFile(${assignmentId}, ${idx})" class="w-5 h-5 rounded bg-rose-50 text-rose-600 font-black text-[11px] cursor-pointer shrink-0">✕</button>
            </div>`;
        }).join('');
    }
</script>
@endsection