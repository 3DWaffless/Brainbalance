{{-- FILE: resources/views/quiz/show.blade.php --}}
@extends('layouts.app')

@section('title', $quiz->title . ' - ' . config('app.name', 'BrainBalance'))

@push('styles')
<style>
    .kid-hero-banner {
        background: linear-gradient(135deg, #E0F2FE 0%, #F0F9FF 55%, #FEF9C3 100%);
        border: 3px solid #7DD3FC;
        border-radius: 28px;
        padding: 26px 28px;
        margin-bottom: 22px;
        box-shadow: 0 7px 0 #BAE6FD;
    }

    .kid-hero-grid {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 20px;
    }

    .kid-subject-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #FFFFFF;
        border: 2px solid #7DD3FC;
        color: #0369A1;
        padding: 5px 13px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.04em;
        margin-bottom: 10px;
    }

    .kid-quiz-title {
        font-family: 'Fredoka', 'Nunito', sans-serif;
        font-size: 28px;
        font-weight: 700;
        color: #0D2B4E;
        line-height: 1.2;
        margin: 0 0 14px 0;
    }

    .kid-stat-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }

    .kid-stat-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #FFFFFF;
        border: 2px solid #B8E2F8;
        color: #0D2B4E;
        padding: 7px 14px;
        border-radius: 14px;
        font-size: 12.5px;
        font-weight: 800;
    }

    .btn-kid-play {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        background: linear-gradient(180deg, #4ADE80 0%, #22C55E 100%);
        border: 3px solid #15803D;
        border-radius: 22px;
        color: #FFFFFF;
        font-family: 'Fredoka', 'Nunito', sans-serif;
        font-size: 20px;
        font-weight: 700;
        padding: 15px 32px;
        cursor: pointer;
        box-shadow: 0 6px 0 #15803D;
        transition: transform 0.12s ease, box-shadow 0.12s ease;
    }

    .btn-kid-play:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 0 #15803D;
    }

    .btn-kid-play:active {
        transform: translateY(3px);
        box-shadow: 0 3px 0 #15803D;
    }

    .quiz-detail-card {
        background: #FFFFFF;
        border: 3px solid #B8E2F8;
        border-radius: 24px;
        padding: 24px;
        margin-bottom: 22px;
        box-shadow: 0 6px 0 #D4F1FC;
    }

    .quiz-detail-card.is-draft {
        border-color: #FCD34D;
        box-shadow: 0 6px 0 #FEF3C7;
    }

    .kid-completion-banner {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 14px;
        background: linear-gradient(135deg, #DCFCE7 0%, #FEF9C3 100%);
        border: 2.5px solid #4ADE80;
        border-radius: 20px;
        padding: 16px 20px;
        margin-top: 16px;
    }

    .kid-attempts-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(245px, 1fr));
        gap: 14px;
        margin-top: 18px;
    }

    .kid-attempt-card {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        background: #F8FCFF;
        border: 2.5px solid #BAE6FD;
        border-radius: 20px;
        padding: 16px;
        transition: transform 0.15s ease;
    }

    .kid-attempt-card:hover {
        transform: translateY(-2px);
    }

    .kid-attempt-card.latest-highlight {
        background: #F0FDF4;
        border-color: #22C55E;
        box-shadow: 0 4px 0 #BBF7D0;
    }

    .btn-tactile-primary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        background: #0066D6;
        color: #FFFFFF;
        border: 2px solid #004FA8;
        border-radius: 14px;
        font-weight: 900;
        text-decoration: none;
        box-shadow: 0 3px 0 #004FA8;
        transition: all 0.12s ease;
    }

    .btn-tactile-primary:hover {
        background: #0057B8;
        color: #FFFFFF;
    }

    .btn-tactile-ghost {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        background: #FFFFFF;
        color: #0066D6;
        border: 2px solid #93C5FD;
        border-radius: 12px;
        font-weight: 900;
        text-align: center;
        text-decoration: none;
        transition: all 0.12s ease;
    }

    .btn-tactile-ghost:hover {
        background: #EBF5FF;
    }

    /* Teacher / Admin Badges & Controls */
    .badge-pill {
        display: inline-block;
        background: #E0F2FE;
        color: #0369A1;
        border: 1.5px solid #7DD3FC;
        border-radius: 999px;
        padding: 4px 12px;
        font-size: 11px;
        font-weight: 900;
    }

    .status-pill-published {
        display: inline-block;
        background: #DCFCE7;
        color: #15803D;
        border: 1.5px solid #86EFAC;
        border-radius: 999px;
        padding: 4px 12px;
        font-size: 11px;
        font-weight: 900;
    }

    .status-pill-draft {
        display: inline-block;
        background: #FEF3C7;
        color: #B45309;
        border: 1.5px solid #FCD34D;
        border-radius: 999px;
        padding: 4px 12px;
        font-size: 11px;
        font-weight: 900;
    }

    .btn-teacher-publish {
        background: #22C55E;
        color: #FFFFFF;
        border: 2px solid #15803D;
        border-radius: 14px;
        padding: 8px 16px;
        font-size: 12.5px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 3px 0 #15803D;
    }

    .btn-teacher-unpublish {
        background: #FEF3C7;
        color: #B45309;
        border: 2px solid #F59E0B;
        border-radius: 14px;
        padding: 8px 16px;
        font-size: 12.5px;
        font-weight: 900;
        cursor: pointer;
    }

    .btn-teacher-edit {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #EBF5FF;
        color: #0066D6;
        border: 2px solid #93C5FD;
        border-radius: 14px;
        padding: 8px 16px;
        font-size: 12.5px;
        font-weight: 900;
        text-decoration: none;
    }

    .btn-ai-analyze {
        background: linear-gradient(135deg, #7C3AED 0%, #5B21B6 100%);
        color: #FFFFFF;
        border: 2px solid #4C1D95;
        border-radius: 14px;
        padding: 8px 16px;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 3px 0 #4C1D95;
    }

    .ai-analysis-box {
        display: none;
        background: #F5F3FF;
        border: 2.5px solid #C4B5FD;
        border-radius: 18px;
        padding: 16px 18px;
        margin-bottom: 18px;
    }

    .ai-analysis-box.active {
        display: block;
    }

    .ai-analysis-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-weight: 900;
        font-size: 14px;
        color: #4C1D95;
        margin-bottom: 8px;
    }

    .ai-analysis-content {
        font-size: 13px;
        line-height: 1.6;
        color: #1E1B4B;
        white-space: pre-line;
    }

    .attempts-table {
        width: 100%;
        border-collapse: collapse;
    }

    .attempts-table th {
        text-align: left;
        padding: 11px 12px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        color: #4A688A;
        border-bottom: 2px solid #B8E2F8;
        background: #F8FCFF;
    }

    .attempts-table td {
        padding: 12px;
        font-size: 13px;
        border-bottom: 1.5px solid #E2F1FC;
        vertical-align: middle;
    }

    .question-list-item {
        background: #F8FCFF;
        border: 2px solid #D4F1FC;
        border-radius: 16px;
        padding: 14px 16px;
        margin-bottom: 12px;
    }

    /* Interactive Quiz Arena Modal */
    .quiz-runner-modal {
        position: fixed;
        inset: 0;
        z-index: 9999;
        background: rgba(13, 43, 78, 0.72);
        backdrop-filter: blur(4px);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
        overflow-y: auto;
    }

    .quiz-runner-modal.active {
        display: flex;
    }

    .quiz-runner-card {
        width: 100%;
        max-width: 760px;
        background: #FFFFFF;
        border: 4px solid #38BDF8;
        border-radius: 28px;
        padding: 26px;
        box-shadow: 0 12px 0 #0284C7;
        max-height: 92vh;
        overflow-y: auto;
    }

    .arena-option-btn {
        width: 100%;
        text-align: left;
        background: #F8FCFF;
        border: 2.5px solid #BAE6FD;
        border-radius: 16px;
        padding: 14px 18px;
        font-size: 15px;
        font-weight: 800;
        color: #0D2B4E;
        cursor: pointer;
        transition: all 0.12s ease;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .arena-option-btn:hover {
        background: #E0F2FE;
        border-color: #0284C7;
    }

    .arena-option-btn.selected {
        background: #DBEAFE;
        border-color: #0066D6;
        box-shadow: 0 4px 0 #93C5FD;
    }
</style>
@endpush

@section('content')
@php
    $questionCount = $quiz->questions_count ?? $quiz->questions->count();
    $isPublished = $quiz->isPublished();
    $maxAttempts = $quiz->max_attempts ? (int) $quiz->max_attempts : null;
@endphp

<div class="mb-5 flex items-center justify-between flex-wrap gap-3">
    <a href="{{ route('quiz.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl border-2 border-[#B8E2F8] bg-white text-[#0066D6] font-black text-xs hover:bg-[#F2FAFF] transition-all shadow-2xs">
        &larr; Back to Quizzes
    </a>

    @if(\Illuminate\Support\Facades\Route::has('quiz.history'))
        <a href="{{ route('quiz.history', Auth::user()->isStudent() ? [] : ['quiz_id' => $quiz->id]) }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl border-2 border-[#93C5FD] bg-[#EBF5FF] text-[#0066D6] font-black text-xs hover:bg-[#DBEAFE] transition-all shadow-2xs">
            📜 {{ Auth::user()->isStudent() ? 'My Full Quiz History' : 'All Student Performance Logs' }}
        </a>
    @endif
</div>

@if(Auth::user()->isStudent())
    @php
        $userAttemptsCount = $attempts->count();
        $remainingAttempts = $maxAttempts !== null ? max(0, $maxAttempts - $userAttemptsCount) : null;
        $canAttempt = $maxAttempts === null || $userAttemptsCount < $maxAttempts;
        $bestScore = $attempts->max('score');
        $completedSummary = session('quiz_completed_summary');
    @endphp

    <div class="kid-hero-banner">
        <div class="kid-hero-grid">
            <div style="flex: 1; min-width: 240px;">
                <div class="kid-subject-chip">
                    <span>📚</span> {{ strtoupper($quiz->subject ?? 'Adventure') }}
                </div>
                <h1 class="kid-quiz-title">{{ $quiz->title }}</h1>

                <div class="kid-stat-pills">
                    <div class="kid-stat-pill">
                        <span>❓</span> {{ $questionCount }} {{ Str::plural('Challenge', $questionCount) }}
                    </div>
                    <div class="kid-stat-pill" style="{{ !$canAttempt ? 'background:#FFF1F2; border-color:#FECDD3; color:#BE123C;' : '' }}">
                        <span>🔄</span>
                        @if($maxAttempts !== null)
                            {{ $userAttemptsCount }} / {{ $maxAttempts }} {{ Str::plural('Attempt', $maxAttempts) }} Used
                        @else
                            {{ $userAttemptsCount }} {{ Str::plural('Attempt', $userAttemptsCount) }} (Unlimited)
                        @endif
                    </div>
                    @if($bestScore !== null)
                        <div class="kid-stat-pill" style="background: #FEF9C3; border-color: #FACC15;">
                            <span>🏆</span> Best: {{ $bestScore }}/{{ $questionCount }}
                        </div>
                    @endif
                    @if($quiz->deadline_at)
                        <div class="kid-stat-pill">
                            <span>📅</span> Due {{ \Carbon\Carbon::parse($quiz->deadline_at)->format('M d') }}
                        </div>
                    @endif
                </div>
            </div>

            <div>
                @if($canAttempt)
                    <button type="button" class="btn-kid-play" id="startQuizBtn" onclick="startQuiz({{ $quiz->id }})">
                        <span style="font-size: 24px;">🚀</span> {{ $userAttemptsCount > 0 ? 'Play Again!' : "Let's Play!" }}
                    </button>
                    @if($remainingAttempts !== null)
                        <div style="text-align: center; font-size: 11.5px; font-weight: 800; color: #365314; margin-top: 6px;">
                            {{ $remainingAttempts }} {{ Str::plural('try', $remainingAttempts) }} remaining
                        </div>
                    @endif
                @else
                    <div style="background: #FFF1F2; border: 3px solid #FDA4AF; color: #BE123C; padding: 16px 24px; border-radius: 20px; font-weight: 900; font-size: 14px; text-align: center; box-shadow: 0 5px 0 #FECDD3;">
                        🔒 Max Attempts Reached ({{ $userAttemptsCount }}/{{ $maxAttempts }})
                        <div style="font-size: 11.5px; font-weight: 700; color: #881337; margin-top: 4px;">
                            You can no longer submit new answers for this quiz.
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="quiz-detail-card" id="studentScoreboardCard">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <h3 class="font-display" style="font-size: 20px; font-weight: 700; color: #0D2B4E; margin: 0 0 4px 0;">
                    🌟 Your Scoreboard &amp; Attempt History
                </h3>
                <p style="font-size: 13px; font-weight: 700; color: #5A7696; margin: 0;">
                    Every completed attempt, score, and completion time is saved below.
                </p>
            </div>
        </div>

        @if(is_array($completedSummary))
            @php
                $sumAcc = (int) round($completedSummary['accuracy'] ?? 0);
                $sumTrophy = $sumAcc >= 80 ? '🏆' : ($sumAcc >= 50 ? '🌟' : '🎈');
                $sumTitle = $sumAcc >= 80 ? 'Amazing Job, Superstar!' : 'Great Effort! Quest Complete!';
                $sumTime = (int) ($completedSummary['time_taken_seconds'] ?? 0);
            @endphp
            <div class="kid-completion-banner">
                <div style="display: flex; align-items: center; gap: 14px;">
                    <span style="font-size: 42px;">{{ $sumTrophy }}</span>
                    <div>
                        <div style="font-family: 'Fredoka', 'Nunito', sans-serif; font-size: 19px; font-weight: 700; color: #0D2B4E;">
                            {{ $sumTitle }}
                        </div>
                        <div style="font-size: 13px; font-weight: 800; color: #365314; margin-top: 2px;">
                            Score: <strong>{{ $completedSummary['score'] ?? 0 }} / {{ $completedSummary['total'] ?? $questionCount }}</strong> ({{ $sumAcc }}%)
                            &bull; ⏱️ {{ floor($sumTime / 60) }}m {{ $sumTime % 60 }}s
                            &bull; ⭐ +{{ $completedSummary['total_xp'] ?? 0 }} XP
                            &bull; 🔥 {{ $completedSummary['max_streak'] ?? 0 }} Streak
                        </div>
                    </div>
                </div>
                @if(!empty($completedSummary['attempt_id']) && \Illuminate\Support\Facades\Route::has('quiz.review'))
                    <a href="{{ route('quiz.review', $completedSummary['attempt_id']) }}" class="btn-tactile-primary text-xs py-2.5 px-4">
                        📊 Review Answers
                    </a>
                @endif
            </div>
        @endif

        @if($attempts->isEmpty())
            <div style="text-align: center; padding: 36px 16px; background: #F4FAFF; border: 2.5px dashed #38BDF8; border-radius: 20px; margin-top: 16px;">
                <div style="font-size: 44px; margin-bottom: 8px;">🎒</div>
                <div style="font-size: 16px; font-weight: 900; color: #0D2B4E;">Ready for your first quest?</div>
                <div style="font-size: 13px; font-weight: 700; color: #5A7696; margin-top: 4px;">
                    Tap the big green <strong>Let's Play!</strong> button above to launch!
                </div>
            </div>
        @else
            <div class="kid-attempts-grid">
                @foreach($attempts as $index => $att)
                    @php
                        $pct = round(($att->score / max(1, $att->total_questions)) * 100);
                        $medal = $pct >= 90 ? '🥇' : ($pct >= 70 ? '🥈' : '⭐');
                        $isJustFinished = is_array($completedSummary) && (int) ($completedSummary['attempt_id'] ?? 0) === (int) $att->id;
                        $secs = (int) ($att->time_taken_seconds ?? 0);
                    @endphp
                    <div class="kid-attempt-card {{ $isJustFinished ? 'latest-highlight' : '' }}">
                        <div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                <span style="font-size: 11px; font-weight: 900; color: #0066D6; text-transform: uppercase;">
                                    Attempt #{{ $attempts->count() - $index }}{{ $maxAttempts ? ' of ' . $maxAttempts : '' }}
                                    @if($isJustFinished)
                                        <span style="margin-left: 4px; background: #22C55E; color: #fff; padding: 2px 7px; border-radius: 999px; font-size: 10px;">NEW</span>
                                    @endif
                                </span>
                                <span style="font-size: 22px;">{{ $medal }}</span>
                            </div>
                            <div style="font-size: 22px; font-weight: 900; color: #0D2B4E;">
                                {{ $att->score }} / {{ $att->total_questions }} <span style="font-size: 14px; color: #16A34A;">({{ $pct }}%)</span>
                            </div>
                            <div style="display: flex; flex-wrap: wrap; gap: 10px; font-size: 12px; font-weight: 800; color: #475569; margin-top: 8px;">
                                <span>⏱️ {{ floor($secs / 60) }}m {{ $secs % 60 }}s</span>
                                <span>⭐ +{{ $att->total_xp }} XP</span>
                                <span>🔥 {{ $att->max_streak }} Streak</span>
                            </div>
                            <div style="font-size: 11px; font-weight: 700; color: #94A3B8; margin-top: 6px;">
                                {{ $att->created_at->format('M d, Y • h:i A') }}
                            </div>
                        </div>

                        @if(\Illuminate\Support\Facades\Route::has('quiz.review'))
                            <a href="{{ route('quiz.review', $att->id) }}" class="btn-tactile-ghost text-xs py-1.5 px-3 mt-3 w-full">
                                📊 Review Answers
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="quiz-runner-modal" id="quizRunnerModal">
        <div class="quiz-runner-card" id="quizRunnerCard">
            <div id="quizContainer">
                <div style="text-align: center; padding: 36px;">
                    <div style="font-weight: 900; font-size: 18px; color: #0066D6;">Getting your quiz ready...</div>
                </div>
            </div>
        </div>
    </div>

@else
    {{-- =========================================================
         TEACHER / ADMIN PERFORMANCE & LOGGING VIEW
    ========================================================= --}}
    @php
        $totalAttempts = $attempts->count();
        $avgAccuracy = $totalAttempts > 0
            ? round($attempts->avg(fn ($a) => ($a->score / max(1, $a->total_questions)) * 100), 1)
            : 0;
        $highestScore = $attempts->max('score') ?? 0;
        $avgSeconds = $totalAttempts > 0 ? (int) round($attempts->avg('time_taken_seconds')) : 0;
    @endphp

    <div class="quiz-detail-card {{ !$isPublished ? 'is-draft' : '' }}">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
            <div>
                <div class="flex items-center gap-2 flex-wrap mb-3">
                    <span class="badge-pill">{{ strtoupper($quiz->subject ?? 'General') }}</span>
                    @if($isPublished)
                        <span class="status-pill-published">🟢 Published</span>
                    @else
                        <span class="status-pill-draft">📝 Draft (Hidden from Students)</span>
                    @endif
                </div>
                <h2 style="font-size: 22px; font-weight: 900; color: #0D2B4E; margin-bottom: 6px;">{{ $quiz->title }}</h2>
                <div style="font-size: 13px; font-weight: 700; color: #5A7696; display: flex; gap: 16px; margin-top: 8px; flex-wrap: wrap;">
                    <span>❓ Questions: <strong>{{ $questionCount }}</strong></span>
                    <span>🔄 Max Attempts: <strong>{{ $quiz->max_attempts ?? 'Unlimited' }}</strong></span>
                    @if($quiz->deadline_at)
                        <span>📅 Deadline: <strong>{{ \Carbon\Carbon::parse($quiz->deadline_at)->format('M d, Y h:i A') }}</strong></span>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-2.5 flex-wrap">
                @if($isPublished)
                    <form action="{{ route('quiz.unpublish', $quiz) }}" method="POST" style="margin: 0;">
                        @csrf
                        <button type="submit" class="btn-teacher-unpublish">⏸️ Unpublish</button>
                    </form>
                @else
                    <form action="{{ route('quiz.publish', $quiz) }}" method="POST" style="margin: 0;">
                        @csrf
                        <button type="submit" class="btn-teacher-publish">🚀 Publish Quiz Now</button>
                    </form>
                @endif

                <a href="{{ route('quiz.edit', $quiz) }}"
                   onclick="{{ $isPublished ? "return confirm('Editing a published quiz will automatically unpublish it and open the quiz editor. Continue?');" : '' }}"
                   class="btn-teacher-edit">
                    ✏️ {{ $isPublished ? 'Unpublish & Edit' : 'Edit Draft' }}
                </a>
            </div>
        </div>
    </div>

    <div class="quiz-detail-card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
            <div>
                <h3 style="font-size: 17px; font-weight: 900; color: #0D2B4E; margin: 0;">
                    📊 Student Performance &amp; Attempt Logs
                </h3>
                <p style="font-size: 12.5px; font-weight: 700; color: #5A7696; margin: 4px 0 0 0;">
                    Track every student's score, completion time, attempt count, and question-by-question responses.
                </p>
            </div>
            @if($attempts->isNotEmpty())
                <button type="button" class="btn-ai-analyze" onclick="analyzeStruggles(null)">
                    🤖 Analyze Class Struggles (Groq AI)
                </button>
            @endif
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 12px; margin-bottom: 18px;">
            <div style="background:#F4FAFF; border:2px solid #B8E2F8; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#4A688A; text-transform:uppercase;">Total Submissions</div>
                <div style="font-size:22px; font-weight:900; color:#0D2B4E; margin-top:2px;">{{ $totalAttempts }}</div>
            </div>
            <div style="background:#F0FDF4; border:2px solid #86EFAC; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#166534; text-transform:uppercase;">Class Average</div>
                <div style="font-size:22px; font-weight:900; color:#15803D; margin-top:2px;">{{ $avgAccuracy }}%</div>
            </div>
            <div style="background:#FFFBEB; border:2px solid #FDE68A; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#92400E; text-transform:uppercase;">Highest Score</div>
                <div style="font-size:22px; font-weight:900; color:#B45309; margin-top:2px;">{{ $highestScore }} / {{ $questionCount }}</div>
            </div>
            <div style="background:#EFF6FF; border:2px solid #93C5FD; border-radius:16px; padding:12px 14px;">
                <div style="font-size:11px; font-weight:900; color:#1E40AF; text-transform:uppercase;">Avg. Time Spent</div>
                <div style="font-size:22px; font-weight:900; color:#0066D6; margin-top:2px;">{{ floor($avgSeconds / 60) }}m {{ $avgSeconds % 60 }}s</div>
            </div>
        </div>

        <div class="ai-analysis-box" id="aiAnalysisBox">
            <div class="ai-analysis-header">
                <span>🧠 Groq AI Diagnostic Insight</span>
                <span id="aiAnalysisTarget" style="font-size: 12px; background: #E2D9FF; padding: 2px 8px; border-radius: 6px;"></span>
            </div>
            <div class="ai-analysis-content" id="aiAnalysisContent"></div>
        </div>

        @if($attempts->isEmpty())
            <p style="font-size: 13px; color: #888; font-weight: 700; margin-top: 10px;">No student attempts recorded yet.</p>
        @else
            @php
                $attemptCountsByStudent = $attempts->groupBy('student_id')->map->count();
            @endphp
            <div style="overflow-x: auto;">
                <table class="attempts-table">
                    <thead>
                        <tr>
                            <th>Student Name</th>
                            <th>Attempts Used</th>
                            <th>Score</th>
                            <th>XP Earned</th>
                            <th>Max Streak</th>
                            <th>Time Spent</th>
                            <th>Submitted At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($attempts as $att)
                            @php
                                $studentTotalTries = $attemptCountsByStudent[$att->student_id] ?? 1;
                                $pct = round(($att->score / max(1, $att->total_questions)) * 100);
                            @endphp
                            <tr>
                                <td style="font-weight: 800; color: #0D2B4E;">
                                    {{ trim(($att->student->first_name ?? '') . ' ' . ($att->student->last_name ?? '')) ?: ($att->student->name ?? 'Student #' . $att->student_id) }}
                                </td>
                                <td style="font-weight: 800; color: #475569;">
                                    {{ $studentTotalTries }}{{ $maxAttempts ? ' / ' . $maxAttempts : '' }}
                                </td>
                                <td style="font-weight: 800;">
                                    <span style="color: {{ $pct >= 70 ? '#10B981' : '#EF4444' }};">
                                        {{ $att->score }} / {{ $att->total_questions }}
                                    </span>
                                    ({{ $pct }}%)
                                </td>
                                <td style="font-weight: 800; color: #0066D6;">+{{ $att->total_xp }} XP</td>
                                <td style="font-weight: 800;">🔥 {{ $att->max_streak }}</td>
                                <td style="font-weight: 700;">{{ floor(($att->time_taken_seconds ?? 0) / 60) }}m {{ ($att->time_taken_seconds ?? 0) % 60 }}s</td>
                                <td style="font-size: 12px; color: #64748B;">{{ $att->created_at->format('M d, Y h:i A') }}</td>
                                <td>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        @if(\Illuminate\Support\Facades\Route::has('quiz.review'))
                                            <a href="{{ route('quiz.review', $att->id) }}"
                                               style="background:#EBF5FF; color:#0066D6; border:1.5px solid #93C5FD; padding:4px 10px; border-radius:10px; font-size:11px; font-weight:900; text-decoration:none;">
                                                📋 View Log
                                            </a>
                                        @endif
                                        <button type="button" class="btn-ai-analyze" style="padding: 4px 10px; font-size: 11px;" onclick="analyzeStruggles({{ $att->id }})">
                                            🔍 AI Insight
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="quiz-detail-card">
        <h3 style="font-size: 16px; font-weight: 900; color: #0D2B4E; margin-bottom: 16px;">Questions List ({{ $questionCount }})</h3>

        @forelse($quiz->questions as $idx => $question)
            @php
                $qType = strtolower((string) ($question->question_type ?? $question->type ?? 'multiple_choice'));
                if ($qType === 'identification') $qType = 'short_answer';
                $typeLabels = [
                    'multiple_choice' => '🔘 Multiple Choice',
                    'multiple_select' => '☑️ Multiple Select',
                    'true_false'      => '⚖️ True / False',
                    'matching'        => '🔗 Matching',
                    'fill_blank'      => '✏️ Fill-in-the-Blank',
                    'short_answer'    => '💬 Short Answer',
                    'essay'           => '📝 Essay',
                ];
                $opts = is_array($question->options) ? $question->options : (json_decode($question->options ?? '[]', true) ?: []);
                $decodedAns = json_decode((string) $question->correct_answer, true);
                $sec = (int) ($question->time_limit_seconds ?? 30);
                $formattedTime = $sec % 3600 === 0
                    ? ($sec / 3600) . 'h'
                    : ($sec % 60 === 0 && $sec >= 60 ? ($sec / 60) . 'm' : $sec . 's');
            @endphp
            <div class="question-list-item">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px; margin-bottom: 8px;">
                    <div class="flex items-center gap-2">
                        <span style="font-weight: 900; font-size: 13px; color: #0066D6;">Question {{ $idx + 1 }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-white border border-[#93C5FD] text-[11px] font-black text-[#0066D6]">
                            {{ $typeLabels[$qType] ?? '🔘 Multiple Choice' }}
                        </span>
                    </div>
                    <span style="font-size: 12px; font-weight: 800; color: #64748B;">⏱️ {{ $formattedTime }} | ⭐ {{ $question->points ?? 100 }} XP</span>
                </div>
                <div style="font-weight: 800; font-size: 14px; color: #0D2B4E; margin-bottom: 8px;">
                    {{ $question->question_text }}
                </div>

                @if(in_array($qType, ['multiple_choice', 'multiple_select'], true) && !empty($opts))
                    @php
                        $rightArr = is_array($decodedAns) ? $decodedAns : [(string) $question->correct_answer];
                    @endphp
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px; margin-top: 8px;">
                        @foreach($opts as $opt)
                            @php $isRight = in_array($opt, $rightArr, true); @endphp
                            <div style="font-size: 12px; font-weight: 700; padding: 6px 10px; border-radius: 8px; background: {{ $isRight ? '#DCFCE7' : '#fff' }}; border: 1px solid {{ $isRight ? '#22C55E' : '#B8E2F8' }}; color: {{ $isRight ? '#14532D' : '#475569' }};">
                                {{ $opt }} {{ $isRight ? '✅' : '' }}
                            </div>
                        @endforeach
                    </div>
                @elseif($qType === 'matching')
                    @php
                        $pairs = is_array($question->matching_pairs) && !empty($question->matching_pairs)
                            ? $question->matching_pairs
                            : (is_array($decodedAns) ? $decodedAns : []);
                    @endphp
                    <div class="flex flex-wrap gap-2 mt-2">
                        @foreach($pairs as $p)
                            <span class="px-3 py-1 rounded-xl bg-white border border-[#FDBA74] text-xs font-black text-[#9A3412]">
                                {{ $p['left'] ?? '' }} ↔ {{ $p['right'] ?? '' }}
                            </span>
                        @endforeach
                    </div>
                @elseif($qType === 'fill_blank')
                    @php $blanks = is_array($decodedAns) ? $decodedAns : [(string) $question->correct_answer]; @endphp
                    <div style="font-size: 12px; font-weight: 800; color: #854D0E; margin-top: 4px;">
                        Blanks: <strong>{{ implode(' | ', $blanks) }}</strong>
                    </div>
                @else
                    <div style="font-size: 12px; font-weight: 700; color: #16A34A; margin-top: 4px;">
                        {{ $qType === 'essay' ? 'Rubric / Guide:' : 'Correct Answer:' }}
                        <strong>{{ $question->correct_answer ?: 'Open-ended teacher review' }}</strong>
                    </div>
                @endif
            </div>
        @empty
            <p style="font-size: 13px; color: #888; font-weight: 700;">No questions added to this quiz yet.</p>
        @endforelse
    </div>
@endif
@endsection

@push('scripts')
<script>
    const START_URL = "{{ route('quiz.start') }}";
    const SUBMIT_URL = "{{ \Illuminate\Support\Facades\Route::has('quiz.submit') ? route('quiz.submit') : (\Illuminate\Support\Facades\Route::has('quiz.answer') ? route('quiz.answer') : url('/quiz/submit')) }}";
    const SAVE_EXIT_URL = "{{ \Illuminate\Support\Facades\Route::has('quiz.save_exit') ? route('quiz.save_exit') : (\Illuminate\Support\Facades\Route::has('quiz.exit') ? route('quiz.exit') : url('/quiz/save-exit')) }}";
    const ANALYZE_URL = "{{ \Illuminate\Support\Facades\Route::has('quiz.analyze') ? route('quiz.analyze', $quiz) : url('/quiz/' . $quiz->id . '/analyze') }}";

    let currentQuizId = {{ $quiz->id }};
    let activeQuestion = null;
    let selectedSingleIndex = null;
    let selectedMultiIndices = new Set();
    let questionStartTime = Date.now();
    let timerInterval = null;
    let isSubmittingAnswer = false;

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    async function startQuiz(quizId) {
        currentQuizId = quizId;
        const modal = document.getElementById('quizRunnerModal');
        modal.classList.add('active');

        try {
            const res = await fetch(START_URL, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": csrfToken()
                },
                body: JSON.stringify({ quiz_id: quizId })
            });
            const data = await res.json();
            if (!res.ok) {
                alert(data.error || 'Failed to start quiz.');
                modal.classList.remove('active');
                if (res.status === 403) {
                    window.location.reload();
                }
                return;
            }
            renderQuestion(data);
        } catch (e) {
            alert('An error occurred starting the quiz.');
            modal.classList.remove('active');
        }
    }

    function startQuestionTimer(limitSeconds) {
        if (timerInterval) clearInterval(timerInterval);
        questionStartTime = Date.now();
        let remaining = Math.max(5, parseInt(limitSeconds || 30, 10));

        const timerEl = document.getElementById('arenaTimerValue');
        if (timerEl) timerEl.textContent = remaining + 's';

        timerInterval = setInterval(() => {
            remaining--;
            if (timerEl) {
                timerEl.textContent = Math.max(0, remaining) + 's';
                if (remaining <= 5) {
                    timerEl.style.color = '#DC2626';
                }
            }
            if (remaining <= 0) {
                clearInterval(timerInterval);
                submitCurrentAnswer(true);
            }
        }, 1000);
    }

    function renderQuestion(payload) {
        const q = payload.question;
        if (!q) return;

        activeQuestion = q;
        selectedSingleIndex = null;
        selectedMultiIndices = new Set();
        isSubmittingAnswer = false;

        const qNum = payload.question_number || 1;
        const total = payload.total_questions || 1;
        const pct = Math.min(100, Math.round(((qNum - 1) / Math.max(1, total)) * 100));
        const qType = (q.type || 'multiple_choice').toLowerCase();
        const promptText = q.text || q.prompt || '';

        let answerAreaHtml = '';

        if (qType === 'multiple_choice' || qType === 'true_false') {
            const opts = Array.isArray(q.options) ? q.options : [];
            const letters = ['A', 'B', 'C', 'D', 'E', 'F'];
            answerAreaHtml = `<div style="display:grid; gap:10px; margin-top:16px;">` +
                opts.map((opt, idx) => `
                    <button type="button" class="arena-option-btn" id="optBtn_${idx}" onclick="selectSingleOption(${idx})">
                        <span style="display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:10px; background:#E0F2FE; color:#0066D6; font-weight:900; flex-shrink:0;">
                            ${letters[idx] || (idx + 1)}
                        </span>
                        <span>${escapeHtml(opt)}</span>
                    </button>
                `).join('') +
            `</div>`;
        } else if (qType === 'multiple_select') {
            const opts = Array.isArray(q.options) ? q.options : [];
            answerAreaHtml = `
                <div style="font-size:12px; font-weight:800; color:#0369A1; margin-top:8px;">☑️ Select all answers that apply:</div>
                <div style="display:grid; gap:10px; margin-top:12px;">
                    ${opts.map((opt, idx) => `
                        <button type="button" class="arena-option-btn" id="multiOptBtn_${idx}" onclick="toggleMultiOption(${idx})">
                            <span id="multiCheck_${idx}" style="font-size:18px;">⬜</span>
                            <span>${escapeHtml(opt)}</span>
                        </button>
                    `).join('')}
                </div>
            `;
        } else if (qType === 'matching') {
            const leftItems = Array.isArray(q.left_items) ? q.left_items : [];
            const rightItems = Array.isArray(q.right_items) ? q.right_items : [];
            answerAreaHtml = `
                <div style="font-size:12px; font-weight:800; color:#0369A1; margin-top:8px;">🔗 Match each item on the left with the right answer:</div>
                <div style="display:grid; gap:10px; margin-top:12px;">
                    ${leftItems.map((left, idx) => `
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; background:#F8FCFF; border:2px solid #BAE6FD; border-radius:14px; padding:10px 14px;">
                            <span style="font-weight:800; color:#0D2B4E; font-size:14px;">${escapeHtml(left)}</span>
                            <select id="matchSelect_${idx}" style="border:2px solid #93C5FD; border-radius:10px; padding:7px 12px; font-weight:800; font-size:13px; color:#0D2B4E; background:#fff; min-width:190px;">
                                <option value="">-- Choose match --</option>
                                ${rightItems.map(r => `<option value="${escapeHtml(r)}">${escapeHtml(r)}</option>`).join('')}
                            </select>
                        </div>
                    `).join('')}
                </div>
            `;
        } else if (qType === 'fill_blank') {
            const blankMatches = promptText.match(/_{2,}/g);
            const blankCount = blankMatches ? blankMatches.length : 1;
            let inputsHtml = '';
            for (let i = 0; i < blankCount; i++) {
                inputsHtml += `
                    <div style="margin-top:10px;">
                        <label style="display:block; font-size:12px; font-weight:900; color:#0369A1; margin-bottom:4px;">Blank #${i + 1}</label>
                        <input type="text" id="blankInput_${i}" placeholder="Type missing word..."
                               style="width:100%; border:2.5px solid #93C5FD; border-radius:14px; padding:11px 14px; font-size:15px; font-weight:800; color:#0D2B4E;">
                    </div>
                `;
            }
            answerAreaHtml = inputsHtml;
        } else if (qType === 'essay') {
            answerAreaHtml = `
                <div style="margin-top:14px;">
                    <textarea id="typedAnswerInput" rows="4" placeholder="Write your detailed answer here..."
                              style="width:100%; border:2.5px solid #93C5FD; border-radius:16px; padding:12px 14px; font-size:14px; font-weight:700; color:#0D2B4E;"></textarea>
                </div>
            `;
        } else {
            answerAreaHtml = `
                <div style="margin-top:14px;">
                    <input type="text" id="typedAnswerInput" placeholder="Type your answer here..."
                           onkeydown="if(event.key==='Enter'){ event.preventDefault(); submitCurrentAnswer(false); }"
                           style="width:100%; border:2.5px solid #93C5FD; border-radius:14px; padding:12px 16px; font-size:15px; font-weight:800; color:#0D2B4E;">
                </div>
            `;
        }

        const container = document.getElementById('quizContainer');
        container.innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span style="background:#E0F2FE; color:#0369A1; padding:5px 12px; border-radius:999px; font-size:12px; font-weight:900;">
                        Question ${qNum} of ${total}
                    </span>
                    <span style="background:#FEF9C3; color:#854D0E; padding:5px 12px; border-radius:999px; font-size:12px; font-weight:900;">
                        ⭐ ${payload.total_xp ?? 0} XP
                    </span>
                    <span style="background:#FFEDD5; color:#9A3412; padding:5px 12px; border-radius:999px; font-size:12px; font-weight:900;">
                        🔥 ${payload.current_streak ?? 0} Streak
                    </span>
                </div>

                <div style="display:flex; align-items:center; gap:10px;">
                    <span style="background:#F1F5F9; border:2px solid #CBD5E1; padding:5px 12px; border-radius:12px; font-size:13px; font-weight:900; color:#0D2B4E;">
                        ⏱️ <span id="arenaTimerValue">${q.time_limit || 30}s</span>
                    </span>
                    <button type="button" onclick="saveAndExitQuiz()"
                            style="background:#FFF1F2; color:#BE123C; border:2px solid #FECDD3; border-radius:12px; padding:6px 12px; font-size:12px; font-weight:900; cursor:pointer;">
                        Save &amp; Exit
                    </button>
                </div>
            </div>

            <div style="width:100%; height:10px; background:#E2F1FC; border-radius:999px; overflow:hidden; margin-bottom:18px;">
                <div style="width:${pct}%; height:100%; background:linear-gradient(90deg, #38BDF8, #22C55E); transition:width 0.3s ease;"></div>
            </div>

            <div style="font-family:'Fredoka','Nunito',sans-serif; font-size:21px; font-weight:700; color:#0D2B4E; line-height:1.35;">
                ${escapeHtml(promptText)}
            </div>

            ${answerAreaHtml}

            <div id="arenaFeedbackBanner" style="display:none; margin-top:16px; padding:12px 16px; border-radius:14px; font-weight:900; font-size:14px;"></div>

            <div style="display:flex; justify-content:flex-end; margin-top:20px;">
                <button type="button" id="arenaSubmitBtn" onclick="submitCurrentAnswer(false)" class="btn-kid-play" style="font-size:16px; padding:12px 26px;">
                    Submit Answer &rarr;
                </button>
            </div>
        `;

        startQuestionTimer(q.time_limit || 30);
    }

    function selectSingleOption(idx) {
        selectedSingleIndex = idx;
        document.querySelectorAll('.arena-option-btn').forEach(btn => btn.classList.remove('selected'));
        const chosen = document.getElementById('optBtn_' + idx);
        if (chosen) chosen.classList.add('selected');
    }

    function toggleMultiOption(idx) {
        const btn = document.getElementById('multiOptBtn_' + idx);
        const chk = document.getElementById('multiCheck_' + idx);
        if (selectedMultiIndices.has(idx)) {
            selectedMultiIndices.delete(idx);
            if (btn) btn.classList.remove('selected');
            if (chk) chk.textContent = '⬜';
        } else {
            selectedMultiIndices.add(idx);
            if (btn) btn.classList.add('selected');
            if (chk) chk.textContent = '✅';
        }
    }

    async function submitCurrentAnswer(isTimeout = false) {
        if (!activeQuestion || isSubmittingAnswer) return;

        const qType = (activeQuestion.type || 'multiple_choice').toLowerCase();
        const timeTakenSeconds = Math.max(1, Math.round((Date.now() - questionStartTime) / 1000));

        const payload = {
            question_id: activeQuestion.id,
            time_taken_seconds: timeTakenSeconds,
        };

        if (qType === 'multiple_choice' || qType === 'true_false') {
            if (!isTimeout && selectedSingleIndex === null) {
                alert('Please select an answer first.');
                return;
            }
            payload.selected_index = selectedSingleIndex;
        } else if (qType === 'multiple_select') {
            if (!isTimeout && selectedMultiIndices.size === 0) {
                alert('Please select at least one option.');
                return;
            }
            payload.selected_indices = Array.from(selectedMultiIndices);
        } else if (qType === 'matching') {
            const leftCount = (activeQuestion.left_items || []).length;
            const matchedPairs = [];
            for (let i = 0; i < leftCount; i++) {
                const val = document.getElementById('matchSelect_' + i)?.value || '';
                if (!isTimeout && !val) {
                    alert('Please match all items before submitting.');
                    return;
                }
                matchedPairs.push(val);
            }
            payload.matched_pairs = matchedPairs;
        } else if (qType === 'fill_blank') {
            const promptText = activeQuestion.text || activeQuestion.prompt || '';
            const blankCount = (promptText.match(/_{2,}/g) || ['__']).length;
            const blankAnswers = [];
            for (let i = 0; i < blankCount; i++) {
                const val = document.getElementById('blankInput_' + i)?.value?.trim() || '';
                if (!isTimeout && !val) {
                    alert('Please fill in all blanks before submitting.');
                    return;
                }
                blankAnswers.push(val);
            }
            payload.blank_answers = blankAnswers;
        } else {
            const typed = document.getElementById('typedAnswerInput')?.value?.trim() || '';
            if (!isTimeout && !typed) {
                alert('Please enter your answer before submitting.');
                return;
            }
            payload.typed_answer = typed;
        }

        isSubmittingAnswer = true;
        if (timerInterval) clearInterval(timerInterval);

        const submitBtn = document.getElementById('arenaSubmitBtn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Checking...';
        }

        try {
            const res = await fetch(SUBMIT_URL, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": csrfToken()
                },
                body: JSON.stringify(payload)
            });

            const data = await res.json();
            if (!res.ok) {
                alert(data.error || 'Failed to submit answer.');
                isSubmittingAnswer = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit Answer →';
                }
                if (res.status === 403) {
                    window.location.reload();
                }
                return;
            }

            const banner = document.getElementById('arenaFeedbackBanner');
            if (banner) {
                banner.style.display = 'block';
                if (data.was_correct) {
                    banner.style.background = '#DCFCE7';
                    banner.style.border = '2px solid #22C55E';
                    banner.style.color = '#14532D';
                    banner.textContent = `🎉 Correct! +${data.earned_xp || 0} XP`;
                } else {
                    banner.style.background = '#FEE2E2';
                    banner.style.border = '2px solid #EF4444';
                    banner.style.color = '#7F1D1D';
                    banner.textContent = isTimeout ? "⏰ Time's up! Moving on..." : '💡 Not quite — keep going!';
                }
            }

            setTimeout(() => {
                if (data.finished) {
                    window.location.href = data.redirect_url || window.location.href;
                } else {
                    renderQuestion(data);
                }
            }, 850);
        } catch (e) {
            alert('Network error while saving your answer.');
            isSubmittingAnswer = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit Answer →';
            }
        }
    }

    async function saveAndExitQuiz() {
        if (timerInterval) clearInterval(timerInterval);
        try {
            const res = await fetch(SAVE_EXIT_URL, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": csrfToken()
                },
                body: JSON.stringify({ quiz_id: currentQuizId })
            });
            const data = await res.json();
            window.location.href = data.redirect || window.location.href;
        } catch (e) {
            document.getElementById('quizRunnerModal')?.classList.remove('active');
        }
    }

    async function analyzeStruggles(attemptId = null) {
        const box = document.getElementById('aiAnalysisBox');
        const targetEl = document.getElementById('aiAnalysisTarget');
        const contentEl = document.getElementById('aiAnalysisContent');
        if (!box || !contentEl) return;

        box.classList.add('active');
        targetEl.textContent = attemptId ? `Attempt #${attemptId}` : 'Entire Class';
        contentEl.textContent = 'Analyzing missed questions with Groq AI...';

        try {
            const res = await fetch(ANALYZE_URL, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": csrfToken()
                },
                body: JSON.stringify({ attempt_id: attemptId })
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                contentEl.textContent = data.error || 'Could not generate AI insight right now.';
                return;
            }
            if (data.student) {
                targetEl.textContent = data.student;
            }
            contentEl.textContent = data.analysis || 'No struggles detected.';
        } catch (e) {
            contentEl.textContent = 'Network error while requesting Groq AI analysis.';
        }
    }
</script>
@endpush