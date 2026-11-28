{{-- FILE: resources/views/assignments/show.blade.php --}}
@extends('layouts.app')

@section('title', $announcement->title . ' - Submissions & XP Grading')

@section('content')
@php
    $maxXp = (int) ($announcement->points ?? 100);
    $gradedCount = $announcement->submissions->whereNotNull('score')->count();
@endphp

<div class="max-w-6xl mx-auto">
    <!-- Header Banner -->
    <div class="bg-white border-4 border-[#B8E2F8] rounded-[28px] shadow-[0_8px_0_#D4F1FC] overflow-hidden mb-6">
        <div class="h-1.5 w-full bg-gradient-to-r from-[#0066D6] via-[#1DC4DF] via-[#68CC18] to-[#FF8400]"></div>
        <div class="p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        <span class="px-3 py-1 rounded-full bg-[#EBF5FF] border border-[#93C5FD] text-[#0066D6] text-xs font-black">
                            📚 {{ $announcement->classroom->name ?? 'Class' }}
                        </span>
                        <span class="px-3 py-1 rounded-full bg-[#FFF7ED] border-2 border-[#FDBA74] text-[#C2410C] text-xs font-black">
                            ⭐ Max Reward: {{ $maxXp }} XP
                        </span>
                        @if($announcement->due_at)
                            <span class="px-3 py-1 rounded-full bg-[#F2FAFF] border border-[#B8E2F8] text-slate-600 text-xs font-black">
                                📅 Due: {{ $announcement->due_at->format('M d, Y • h:i A') }}
                            </span>
                        @endif
                    </div>

                    <h1 class="font-display text-2xl sm:text-3xl font-bold text-[#0D2B4E] break-words">
                        {{ $announcement->title }}
                    </h1>

                    @if($announcement->content)
                        <p class="text-sm font-bold text-slate-600 mt-2 whitespace-pre-line">{{ $announcement->content }}</p>
                    @endif

                    @if($announcement->file_path)
                        <div class="mt-3">
                            <a href="{{ route('announcements.download', $announcement->id) }}"
                               class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#F2FAFF] border-2 border-[#B8E2F8] text-[#0066D6] font-black text-xs hover:bg-sky-100">
                                📎 Reference File: {{ $announcement->file_name }}
                            </a>
                        </div>
                    @endif
                </div>

                <a href="{{ route('assignments.index') }}"
                   class="px-4 py-2.5 rounded-2xl bg-white border-2 border-[#B8E2F8] font-black text-xs text-[#0D2B4E] shadow-[0_4px_0_#D4F1FC] hover:border-[#0066D6] shrink-0">
                    &larr; Back to Assignments
                </a>
            </div>

            <!-- Summary Counters -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-4 border-t-2 border-dashed border-[#D4F1FC]">
                <div class="p-3 rounded-2xl bg-[#F2FAFF] border-2 border-[#B8E2F8]">
                    <div class="text-[11px] font-black uppercase text-slate-500">Enrolled Students</div>
                    <div class="font-display text-xl font-bold text-[#0D2B4E]">{{ $enrolledStudents->count() }}</div>
                </div>
                <div class="p-3 rounded-2xl bg-[#EBF5FF] border-2 border-[#93C5FD]">
                    <div class="text-[11px] font-black uppercase text-[#0066D6]">Submitted</div>
                    <div class="font-display text-xl font-bold text-[#0066D6]">{{ $announcement->submissions->count() }}</div>
                </div>
                <div class="p-3 rounded-2xl bg-[#F0FDF4] border-2 border-[#86EFAC]">
                    <div class="text-[11px] font-black uppercase text-[#15803D]">Graded</div>
                    <div class="font-display text-xl font-bold text-[#15803D]">{{ $gradedCount }}</div>
                </div>
                <div class="p-3 rounded-2xl bg-[#FFF7ED] border-2 border-[#FDBA74]">
                    <div class="text-[11px] font-black uppercase text-[#C2410C]">Not Submitted</div>
                    <div class="font-display text-xl font-bold text-[#C2410C]">{{ $missingStudents->count() }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <!-- Left 2 Columns: Who Submitted & What They Submitted -->
        <div class="lg:col-span-2 space-y-5">
            <h2 class="font-display text-xl font-bold text-[#0D2B4E]">
                📥 Student Submissions ({{ $announcement->submissions->count() }})
            </h2>

            @if($announcement->submissions->isEmpty())
                <div class="card-tactile text-center py-10">
                    <div class="text-4xl mb-2">⏳</div>
                    <p class="font-display text-lg font-bold text-[#0D2B4E]">No Submissions Yet</p>
                    <p class="text-xs font-bold text-slate-500 mt-1">
                        Student answers and uploaded files will appear here as soon as they turn them in.
                    </p>
                </div>
            @else
                @foreach($announcement->submissions as $submission)
                    @php
                        $student = $submission->student;
                        $studentName = $student?->full_name ?? $student?->name ?? 'Student';
                        $isGraded = $submission->score !== null;
                        $isLate = $announcement->due_at && $submission->submitted_at && $submission->submitted_at->gt($announcement->due_at);
                        $pct = ($isGraded && $maxXp > 0) ? round(($submission->score / $maxXp) * 100, 1) : null;
                    @endphp

                    <div class="bg-white rounded-[24px] border-3 {{ $isGraded ? 'border-[#86EFAC]' : 'border-[#B8E2F8]' }} shadow-[0_6px_0_#D4F1FC] p-5">
                        <!-- Student Info Row -->
                        <div class="flex flex-wrap items-center justify-between gap-3 pb-3 mb-4 border-b-2 border-dashed border-[#E0F2FE]">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-[#0066D6] to-[#1DC4DF] text-white font-display font-bold flex items-center justify-center shrink-0">
                                    {{ strtoupper(substr($studentName, 0, 1)) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="font-display text-base font-bold text-[#0D2B4E] truncate">{{ $studentName }}</div>
                                    <div class="text-[11px] font-bold text-slate-500">
                                        Submitted {{ $submission->submitted_at?->format('M d, Y • h:i A') }}
                                        @if($isLate)
                                            <span class="ml-1.5 px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-black">Late</span>
                                        @else
                                            <span class="ml-1.5 px-2 py-0.5 rounded-full bg-lime-100 text-lime-800 font-black">On Time</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            @if($isGraded)
                                <span class="px-3.5 py-1.5 rounded-full bg-[#ECFCCB] border-2 border-[#84CC16] text-[#365314] text-xs font-black">
                                    🏆 Graded: {{ $submission->score }} / {{ $maxXp }} XP ({{ $pct }}%)
                                </span>
                            @else
                                <span class="px-3.5 py-1.5 rounded-full bg-[#FFF7ED] border-2 border-[#FB923C] text-[#C2410C] text-xs font-black">
                                    ⏳ Needs Grading
                                </span>
                            @endif
                        </div>

                        <!-- What They Submitted -->
                        <div class="mb-4 space-y-3">
                            <div class="text-[11px] font-black uppercase tracking-wider text-slate-500">📄 Submitted Work</div>

                            @if(!empty($submission->answer_text))
                                <div class="p-4 rounded-2xl bg-[#F2FAFF] border-2 border-[#D4F1FC] text-sm font-bold text-[#0D2B4E] whitespace-pre-line break-words">
                                    {{ $submission->answer_text }}
                                </div>
                            @endif

                            @if($submission->file_path)
                                <div class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-2xl bg-[#EBF5FF] border-2 border-[#93C5FD]">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="text-xl">📎</span>
                                        <div class="min-w-0">
                                            <div class="text-xs font-black text-[#0D2B4E] truncate">{{ $submission->file_name ?? 'Submitted File' }}</div>
                                            <div class="text-[11px] font-bold text-slate-500">Student attachment</div>
                                        </div>
                                    </div>
                                    <a href="{{ route('assignments.submission.download', $submission->id) }}"
                                       class="px-3.5 py-2 rounded-xl bg-white border-2 border-[#0066D6] text-[#0066D6] font-black text-xs hover:bg-[#0066D6] hover:text-white transition shrink-0">
                                        ⬇️ Download File
                                    </a>
                                </div>
                            @endif
                        </div>

                        <!-- XP Points & Grade Form -->
                        <form action="{{ route('assignments.grade', $submission->id) }}"
                              method="POST"
                              class="p-4 rounded-2xl bg-[#FEFCE8] border-2 border-[#FDE047]">
                            @csrf
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <span class="text-xs font-black uppercase tracking-wider text-[#854D0E]">
                                    ⭐ Award XP Points &amp; Grade
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                            onclick="this.closest('form').querySelector('input[name=score]').value = {{ $maxXp }}"
                                            class="px-2.5 py-1 rounded-lg bg-white border border-[#FACC15] text-[11px] font-black text-[#854D0E] cursor-pointer">
                                        Full ({{ $maxXp }} XP)
                                    </button>
                                    <button type="button"
                                            onclick="this.closest('form').querySelector('input[name=score]').value = {{ (int) round($maxXp * 0.75) }}"
                                            class="px-2.5 py-1 rounded-lg bg-white border border-[#FACC15] text-[11px] font-black text-[#854D0E] cursor-pointer">
                                        75% ({{ (int) round($maxXp * 0.75) }} XP)
                                    </button>
                                    <button type="button"
                                            onclick="this.closest('form').querySelector('input[name=score]').value = {{ (int) round($maxXp * 0.5) }}"
                                            class="px-2.5 py-1 rounded-lg bg-white border border-[#FACC15] text-[11px] font-black text-[#854D0E] cursor-pointer">
                                        50% ({{ (int) round($maxXp * 0.5) }} XP)
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                <div class="sm:col-span-4">
                                    <label class="block text-[11px] font-black text-[#854D0E] mb-1">
                                        XP Points (Max {{ $maxXp }}) *
                                    </label>
                                    <input type="number"
                                           name="score"
                                           value="{{ old('score', $submission->score ?? $maxXp) }}"
                                           min="0"
                                           max="{{ $maxXp }}"
                                           required
                                           class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#FACC15] bg-white font-black text-sm text-[#0D2B4E]">
                                </div>

                                <div class="sm:col-span-8">
                                    <label class="block text-[11px] font-black text-[#854D0E] mb-1">
                                        Teacher Feedback
                                    </label>
                                    <input type="text"
                                           name="teacher_feedback"
                                           value="{{ old('teacher_feedback', $submission->teacher_feedback) }}"
                                           placeholder="Great job! Keep up the awesome work..."
                                           class="w-full px-3.5 py-2.5 rounded-xl border-2 border-[#FACC15] bg-white font-bold text-sm text-[#0D2B4E]">
                                </div>
                            </div>

                            <div class="flex justify-end mt-3">
                                <button type="submit"
                                        class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#68CC18] to-[#52B00E] text-white font-display font-bold text-xs sm:text-sm border-2 border-[#46910D] shadow-[0_4px_0_#46910D] hover:-translate-y-0.5 transition cursor-pointer">
                                    {{ $isGraded ? '🔄 Update Grade & XP' : '✅ Grade & Award XP' }}
                                </button>
                            </div>
                        </form>
                    </div>
                @endforeach
            @endif
        </div>

        <!-- Right Column: Missing Submissions -->
        <div class="bg-white rounded-[24px] border-3 border-[#B8E2F8] shadow-[0_6px_0_#D4F1FC] overflow-hidden">
            <div class="px-5 py-4 bg-gradient-to-r from-[#FF8400] to-[#FFA31A] text-white border-b-2 border-[#D96B00]">
                <h3 class="font-display text-lg font-bold">
                    📋 Not Yet Submitted ({{ $missingStudents->count() }})
                </h3>
            </div>
            <div class="p-4 space-y-2.5">
                @if($missingStudents->isEmpty())
                    <div class="p-4 text-center rounded-2xl bg-[#F0FDF4] border border-[#86EFAC] text-xs font-black text-[#15803D]">
                        🎉 All students have submitted this assignment!
                    </div>
                @else
                    @foreach($missingStudents as $student)
                        @php
                            $missingName = $student->full_name ?? $student->name ?? 'Student';
                        @endphp
                        <div class="flex items-center justify-between gap-2 p-3 rounded-2xl bg-[#F2FAFF] border border-[#D4F1FC]">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-xl bg-[#E0F2FE] text-[#0066D6] font-display font-bold text-xs flex items-center justify-center shrink-0">
                                    {{ strtoupper(substr($missingName, 0, 1)) }}
                                </div>
                                <span class="text-xs font-extrabold text-[#0D2B4E] truncate">{{ $missingName }}</span>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full bg-[#FFF7ED] border border-[#FDBA74] text-[#C2410C] text-[10px] font-black shrink-0">
                                Missing
                            </span>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</div>
@endsection