{{-- FILE: resources/views/quiz/history.blade.php --}}
@extends('layouts.app')

@section('title', (Auth::user()->isStudent() ? 'My Quiz History' : 'Student Quiz Logs') . ' - ' . config('app.name', 'BrainBalance'))

@section('content')
@php
    $isStudent = Auth::user()->isStudent();
    $pageAttempts = $attempts->getCollection();
    $pageAvgPct = $pageAttempts->isNotEmpty()
        ? round($pageAttempts->avg(fn ($a) => ($a->score / max(1, $a->total_questions)) * 100), 1)
        : 0;
    $pageTotalXp = $pageAttempts->sum('total_xp');
    $pageAvgTime = $pageAttempts->isNotEmpty()
        ? (int) round($pageAttempts->avg('time_taken_seconds'))
        : 0;
@endphp

<div class="mb-5 flex items-center justify-between flex-wrap gap-3">
    <a href="{{ route('quiz.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-white text-[#0066D6] font-black text-xs hover:bg-[#F2FAFF] transition-all">
        &larr; Back to Quizzes
    </a>
</div>

<div style="background:#fff; border:3px solid #B8E2F8; border-radius:24px; padding:24px; box-shadow:0 6px 0 #D4F1FC;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
        <div>
            <h1 style="font-family:'Fredoka','Nunito',sans-serif; font-size:24px; font-weight:700; color:#0D2B4E; margin:0;">
                {{ $isStudent ? '📜 My Quiz History & Scoreboard' : '📊 Student Quiz Performance Logs' }}
            </h1>
            <p style="font-size:13px; font-weight:700; color:#5A7696; margin:4px 0 0 0;">
                {{ $isStudent
                    ? 'Review your past quiz scores, completion times, XP earned, and detailed answers.'
                    : 'Complete audit log of student quiz attempts, scores, completion times, and answer breakdowns.' }}
            </p>
        </div>

        @if(request()->filled('quiz_id'))
            <a href="{{ route('quiz.history') }}"
               style="background:#FFF7ED; color:#C2410C; border:2px solid #FDBA74; padding:7px 14px; border-radius:14px; font-size:12px; font-weight:900; text-decoration:none;">
                ✕ Show All Quizzes
            </a>
        @endif
    </div>

    @if($attempts->isNotEmpty())
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(165px, 1fr)); gap:12px; margin-bottom:20px;">
            <div style="background:#F4FAFF; border:2px solid #B8E2F8; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#4A688A; text-transform:uppercase;">Logged Attempts</div>
                <div style="font-size:22px; font-weight:900; color:#0D2B4E; margin-top:2px;">{{ $attempts->total() }}</div>
            </div>
            <div style="background:#F0FDF4; border:2px solid #86EFAC; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#166534; text-transform:uppercase;">Average Accuracy</div>
                <div style="font-size:22px; font-weight:900; color:#15803D; margin-top:2px;">{{ $pageAvgPct }}%</div>
            </div>
            <div style="background:#EFF6FF; border:2px solid #93C5FD; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#1E40AF; text-transform:uppercase;">Avg. Time Spent</div>
                <div style="font-size:22px; font-weight:900; color:#0066D6; margin-top:2px;">{{ floor($pageAvgTime / 60) }}m {{ $pageAvgTime % 60 }}s</div>
            </div>
            <div style="background:#FFFBEB; border:2px solid #FDE68A; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#92400E; text-transform:uppercase;">XP Earned (Page)</div>
                <div style="font-size:22px; font-weight:900; color:#B45309; margin-top:2px;">+{{ $pageTotalXp }} XP</div>
            </div>
        </div>
    @endif

    @if($attempts->isEmpty())
        <div style="text-align:center; padding:42px 16px; background:#F4FAFF; border:2.5px dashed #38BDF8; border-radius:20px;">
            <div style="font-size:42px; margin-bottom:8px;">📭</div>
            <div style="font-size:16px; font-weight:900; color:#0D2B4E;">No quiz attempts found yet.</div>
            <div style="font-size:13px; font-weight:700; color:#5A7696; margin-top:4px;">
                {{ $isStudent ? 'Complete a quiz to see your scores and times logged here!' : 'Attempts will appear here as soon as students complete a quiz.' }}
            </div>
        </div>
    @else
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="border-bottom:2px solid #B8E2F8; background:#F8FCFF; text-align:left; font-size:11px; font-weight:900; color:#4A688A; text-transform:uppercase;">
                        @if(!$isStudent)
                            <th style="padding:12px 14px;">Student</th>
                        @endif
                        <th style="padding:12px 14px;">Quiz</th>
                        <th style="padding:12px 14px;">Class</th>
                        <th style="padding:12px 14px;">Score</th>
                        <th style="padding:12px 14px;">Time Taken</th>
                        <th style="padding:12px 14px;">XP / Streak</th>
                        <th style="padding:12px 14px;">Date</th>
                        <th style="padding:12px 14px;">Log</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($attempts as $att)
                        @php
                            $pct = round(($att->score / max(1, $att->total_questions)) * 100);
                            $secs = (int) ($att->time_taken_seconds ?? 0);
                        @endphp
                        <tr style="border-bottom:1.5px solid #E2F1FC; font-size:13px;">
                            @if(!$isStudent)
                                <td style="padding:12px 14px; font-weight:800; color:#0D2B4E;">
                                    {{ trim(($att->student->first_name ?? '') . ' ' . ($att->student->last_name ?? '')) ?: ($att->student->name ?? 'Student #' . $att->student_id) }}
                                </td>
                            @endif
                            <td style="padding:12px 14px; font-weight:800;">
                                @if($att->quiz)
                                    <a href="{{ route('quiz.show', $att->quiz->id) }}" style="color:#0066D6; text-decoration:none;">
                                        {{ $att->quiz->title }}
                                    </a>
                                @else
                                    <span style="color:#94A3B8;">Deleted Quiz</span>
                                @endif
                            </td>
                            <td style="padding:12px 14px; font-weight:700; color:#5A7696;">
                                {{ $att->quiz?->classroom?->name ?? '—' }}
                            </td>
                            <td style="padding:12px 14px; font-weight:900;">
                                <span style="color:{{ $pct >= 70 ? '#16A34A' : '#DC2626' }};">
                                    {{ $att->score }} / {{ $att->total_questions }}
                                </span>
                                ({{ $pct }}%)
                            </td>
                            <td style="padding:12px 14px; font-weight:800; color:#0D2B4E;">
                                ⏱️ {{ floor($secs / 60) }}m {{ $secs % 60 }}s
                            </td>
                            <td style="padding:12px 14px; font-weight:800; color:#0066D6;">
                                ⭐ +{{ $att->total_xp }} XP &bull; 🔥 {{ $att->max_streak }}
                            </td>
                            <td style="padding:12px 14px; font-size:12px; color:#64748B;">
                                {{ $att->created_at->format('M d, Y h:i A') }}
                            </td>
                            <td style="padding:12px 14px;">
                                @if(\Illuminate\Support\Facades\Route::has('quiz.review'))
                                    <a href="{{ route('quiz.review', $att->id) }}"
                                       style="display:inline-block; background:#EBF5FF; color:#0066D6; border:1.5px solid #93C5FD; padding:5px 11px; border-radius:10px; font-size:11.5px; font-weight:900; text-decoration:none;">
                                        {{ $isStudent ? '📊 Review' : '📋 View Log' }}
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $attempts->links() }}
        </div>
    @endif
</div>
@endsection