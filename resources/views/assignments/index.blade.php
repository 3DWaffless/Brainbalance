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
                        : 'Complete your assignments to earn XP points and level up!' }}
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
                        $submittedCount = $assignment->submissions->count();
                        $gradedCount = $assignment->submissions->whereNotNull('score')->count();
                        $ungradedCount = max(0, $submittedCount - $gradedCount);
                        $progressPct = $totalStudents > 0 ? min(100, round(($submittedCount / $totalStudents) * 100)) : 0;
                    @endphp

                    <a href="{{ route('assignments.show', $assignment->id) }}"
                       class="group card-tactile border-3 border-[#B8E2F8] hover:border-[#0066D6] hover:-translate-y-1 transition-all flex flex-col justify-between">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <span class="px-3 py-0.5 rounded-full bg-[#EBF5FF] border border-[#93C5FD] text-[#0066D6] font-black text-[11px] uppercase">
                                    📚 {{ $assignment->classroom->name ?? 'Class' }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full bg-[#FFF7ED] border border-[#FDBA74] text-[#C2410C] font-black text-[11px]">
                                    ⭐ {{ $assignment->points ?? 100 }} XP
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
                        $submission = $assignment->submissions->first();
                        $maxXp = (int) ($assignment->points ?? 100);
                        $isGraded = $submission && $submission->score !== null;

                        $countdownStyle = match(true) {
                            $isGraded                        => 'bg-lime-100 text-lime-800 border-lime-300',
                            (bool) $submission               => 'bg-sky-100 text-[#0066D6] border-sky-300',
                            $dueInfo['state'] === 'overdue'  => 'bg-rose-100 text-rose-800 border-rose-300',
                            $dueInfo['state'] === 'urgent'   => 'bg-amber-100 text-amber-900 border-amber-400',
                            $dueInfo['state'] === 'upcoming' => 'bg-sky-100 text-[#0066D6] border-sky-300',
                            default                          => 'bg-slate-100 text-slate-600 border-slate-200',
                        };
                    @endphp

                    <div class="card-tactile border-3 {{ $isGraded ? 'border-lime-400' : ($submission ? 'border-sky-300' : ($dueInfo['state'] === 'overdue' ? 'border-rose-300' : 'border-[#B8E2F8]')) }}">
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
                                    <span class="px-3 py-0.5 rounded-full border text-xs font-black {{ $countdownStyle }}">
                                        @if($isGraded)
                                            🏆 Graded: +{{ $submission->score }} / {{ $maxXp }} XP
                                        @elseif($submission)
                                            ✅ Turned In • Awaiting Grade
                                        @else
                                            ⏳ {{ $dueInfo['label'] }}
                                        @endif
                                    </span>
                                </div>

                                <h2 class="font-display text-xl font-bold text-[#0D2B4E]">
                                    {{ $assignment->title }}
                                </h2>

                                @if($assignment->due_at)
                                    <p class="text-xs font-extrabold text-slate-500 mt-1">
                                        📅 Due Date: <span class="text-[#0D2B4E]">{{ $assignment->due_at->format('l, M d, Y • h:i A') }}</span>
                                    </p>
                                @endif

                                @if($assignment->content)
                                    <p class="font-bold text-slate-700 text-sm leading-relaxed whitespace-pre-line mt-3 bg-[#F4FAFF] p-3.5 rounded-2xl border-2 border-[#D4F1FC]">
                                        {{ $assignment->content }}
                                    </p>
                                @endif

                                @if($assignment->file_path)
                                    <div class="mt-3">
                                        <a href="{{ route('announcements.download', $assignment->id) }}"
                                           class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border-2 border-[#B8E2F8] text-[#0066D6] font-black text-xs hover:bg-sky-50">
                                            📎 Download Reference File: {{ $assignment->file_name }}
                                        </a>
                                    </div>
                                @endif
                            </div>

                            <!-- Student Turn-In & Grade Result Panel -->
                            <div class="w-full md:w-80 bg-[#F2FAFF] border-2 border-[#B8E2F8] rounded-2xl p-4 shrink-0">
                                @if($submission)
                                    <div class="{{ $isGraded ? '' : 'mb-3 pb-2 border-b-2 border-dashed border-sky-200' }}">
                                        <div class="text-xs font-black text-[#3E8708]">
                                            ✅ Submitted {{ $submission->submitted_at?->diffForHumans() }}
                                        </div>

                                        @if($isGraded)
                                            @php
                                                $pct = $maxXp > 0 ? round(($submission->score / $maxXp) * 100, 1) : 100;
                                            @endphp
                                            <div class="mt-2 p-3 rounded-xl bg-lime-100 border-2 border-lime-400 text-lime-950">
                                                <div class="text-[11px] font-black uppercase text-[#3E8708]">Teacher Grade &amp; XP</div>
                                                <div class="font-display text-lg font-bold mt-0.5">
                                                    ⭐ +{{ $submission->score }} / {{ $maxXp }} XP ({{ $pct }}%)
                                                </div>
                                                @if($submission->teacher_feedback)
                                                    <div class="mt-2 text-xs font-bold text-slate-700 bg-white p-2.5 rounded-xl border border-lime-300">
                                                        💬 "{{ $submission->teacher_feedback }}"
                                                    </div>
                                                @endif
                                            </div>
                                        @endif

                                        @if($submission->answer_text && $isGraded)
                                            <div class="mt-2.5 text-xs font-bold text-slate-600 bg-white p-2.5 rounded-xl border border-slate-200">
                                                <span class="block text-[10px] font-black uppercase text-slate-400 mb-0.5">Your Answer</span>
                                                {{ $submission->answer_text }}
                                            </div>
                                        @endif

                                        @if($submission->file_path)
                                            <a href="{{ route('assignments.submission.download', $submission->id) }}"
                                               class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-[#93C5FD] text-xs font-black text-[#0066D6]">
                                                📎 {{ $submission->file_name ?? 'Download Your File' }}
                                            </a>
                                        @endif
                                    </div>
                                @endif

                                @if(!$isGraded)
                                    <form action="{{ route('assignments.submit', $assignment->id) }}" method="POST" enctype="multipart/form-data" class="space-y-2.5">
                                        @csrf
                                        <div>
                                            <label class="block text-[10px] font-black text-slate-500 uppercase mb-1">Your Answer</label>
                                            <textarea name="answer_text" rows="3" placeholder="Write your answer here..."
                                                      class="w-full p-2.5 rounded-xl border-2 border-[#B8E2F8] bg-white font-bold text-xs text-[#0D2B4E] focus:outline-none focus:border-[#0066D6] resize-none">{{ $submission?->answer_text }}</textarea>
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-black text-slate-500 uppercase mb-1">
                                                {{ $submission?->file_name ? 'Replace File (' . $submission->file_name . ')' : 'Attach File (Optional)' }}
                                            </label>
                                            <input type="file" name="file"
                                                   class="w-full text-[11px] font-bold text-slate-500 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-black file:bg-sky-100 file:text-[#0066D6] cursor-pointer">
                                        </div>

                                        <button type="submit" class="btn-tactile-primary w-full text-xs py-2">
                                            {{ $submission ? '🔄 Update Submission' : '📤 Turn In Assignment' }}
                                        </button>
                                    </form>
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
    <div class="w-full max-w-xl bg-white rounded-[28px] border-4 border-[#B8E2F8] shadow-xl overflow-hidden">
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

            <form action="{{ route('assignments.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Classroom *</label>
                    <select name="class_id" required class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}" {{ (int) $selectedClassId === (int) $c->id ? 'selected' : '' }}>
                                {{ $c->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Assignment Title *</label>
                    <input type="text" name="title" required placeholder="e.g. Grade 3 Fractions Worksheet"
                           class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Max XP Points Reward *</label>
                        <input type="number" name="points" value="100" min="5" max="5000" step="5" required
                               class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Due Date</label>
                        <input type="datetime-local" name="due_at" value="{{ now()->addDays(3)->format('Y-m-d\TH:i') }}"
                               class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-extrabold text-sm text-[#0D2B4E]">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Instructions</label>
                    <textarea name="content" rows="3" placeholder="Explain what students need to submit..."
                              class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-[#F2FAFF] font-bold text-sm text-[#0D2B4E]"></textarea>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-1">Reference File (Optional)</label>
                    <input type="file" name="attachment"
                           class="w-full px-3 py-2 rounded-2xl border-2 border-dashed border-[#93C5FD] bg-[#F2FAFF] text-xs font-bold text-[#0D2B4E]">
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
@endsection