<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\BadgeNotification;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\StudentBadge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class BadgeService
{
    protected function ensureDefaultBadgesExist(): void
    {
        $defaults = [
            ['criteria_type' => 'quiz_rank',    'criteria_value' => '1', 'name' => '1st Place Medal', 'description' => 'Achieved the highest score on this quiz!',          'icon' => '1stplace.png'],
            ['criteria_type' => 'quiz_rank',    'criteria_value' => '2', 'name' => '2nd Place Medal', 'description' => 'Achieved the 2nd highest score on this quiz!',      'icon' => '2ndplace.png'],
            ['criteria_type' => 'quiz_rank',    'criteria_value' => '3', 'name' => '3rd Place Medal', 'description' => 'Achieved the 3rd highest score on this quiz!',      'icon' => '3rdplace.png'],
            ['criteria_type' => 'fastest_time', 'criteria_value' => '1', 'name' => "You're Fast!",    'description' => 'Completed this quiz with the fastest valid time!', 'icon' => 'fastestbadge.png'],
        ];

        foreach ($defaults as $row) {
            Badge::firstOrCreate(
                [
                    'criteria_type'  => $row['criteria_type'],
                    'criteria_value' => $row['criteria_value'],
                ],
                [
                    'name'        => $row['name'],
                    'description' => $row['description'],
                    'icon'        => $row['icon'],
                ]
            );
        }
    }

    public function evaluateQuizBadges(Quiz $quiz, int $currentStudentId): array
    {
        $attempts = QuizAttempt::where('quiz_id', $quiz->id)->get();
        if ($attempts->isEmpty()) {
            return [];
        }

        $allBadges = Cache::get('all_badges_collection');
        if (!$allBadges || $allBadges->count() < 4) {
            $this->ensureDefaultBadgesExist();
            $allBadges = Badge::all();
            if ($allBadges->isNotEmpty()) {
                Cache::put('all_badges_collection', $allBadges, now()->addHours(12));
            }
        }

        $badgesByKey = $allBadges->keyBy(fn ($b) => "{$b->criteria_type}:{$b->criteria_value}");
        $badgesById  = $allBadges->keyBy('id');

        $bestByStudent = $attempts
            ->groupBy('student_id')
            ->map(fn ($group) => $group->sortBy([
                ['score', 'desc'],
                ['time_taken_seconds', 'asc'],
            ])->first())
            ->values();

        $validAttempts = $bestByStudent->filter(fn ($a) => $a->score > 0)->values();
        if ($validAttempts->isEmpty()) {
            return [];
        }

        $eligibleByBadgeId = [];

        // 1. Podium Ranks (1st, 2nd, 3rd Place)
        $distinctScores = $validAttempts->pluck('score')->unique()->sortDesc()->values();

        foreach ([1, 2, 3] as $rank) {
            $badge = $badgesByKey->get("quiz_rank:{$rank}");
            if (!$badge) {
                continue;
            }

            $scoreIndex = $rank - 1;
            if (isset($distinctScores[$scoreIndex])) {
                $targetScore = $distinctScores[$scoreIndex];
                $eligibleByBadgeId[$badge->id] = $validAttempts
                    ->where('score', $targetScore)
                    ->pluck('student_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            } else {
                $eligibleByBadgeId[$badge->id] = [];
            }
        }

        // 2. Fastest Answerer per quiz
        $fastestBadge = $badgesByKey->get('fastest_time:1');
        if ($fastestBadge) {
            $timedAttempts = $validAttempts->map(function ($a) {
                $a->effective_seconds = max(1, (int) ($a->time_taken_seconds ?? 1));
                return $a;
            });

            if ($timedAttempts->isNotEmpty()) {
                $fastestTime = $timedAttempts->min('effective_seconds');
                $eligibleByBadgeId[$fastestBadge->id] = $timedAttempts
                    ->where('effective_seconds', $fastestTime)
                    ->pluck('student_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            } else {
                $eligibleByBadgeId[$fastestBadge->id] = [];
            }
        }

        $alertsForCurrentStudent = [];
        $hasNotifTable = Schema::hasTable('badge_notifications');

        foreach ($eligibleByBadgeId as $badgeId => $winnerIds) {
            $badgeModel = $badgesById->get($badgeId);
            if (!$badgeModel) {
                continue;
            }

            $overtakenRecords = StudentBadge::where('quiz_id', $quiz->id)
                ->where('badge_id', $badgeId)
                ->whereNotIn('student_id', $winnerIds)
                ->get();

            foreach ($overtakenRecords as $lostRecord) {
                $message = "Oh no! Your \"{$badgeModel->name}\" badge for \"{$quiz->title}\" was taken away!";

                $notifId = null;
                if ($hasNotifTable) {
                    $notif = BadgeNotification::create([
                        'student_id' => $lostRecord->student_id,
                        'badge_id'   => $badgeId,
                        'quiz_id'    => $quiz->id,
                        'type'       => 'revoked',
                        'message'    => $message,
                        'is_read'    => ($lostRecord->student_id === $currentStudentId),
                    ]);
                    $notifId = $notif->id;
                }

                if ($lostRecord->student_id === $currentStudentId) {
                    $alertsForCurrentStudent[] = [
                        'id'          => $notifId,
                        'type'        => 'revoked',
                        'name'        => $badgeModel->name,
                        'message'     => $message,
                        'description' => $badgeModel->description,
                        'image'       => $badgeModel->image_url,
                        'quiz'        => $quiz->title,
                    ];
                }

                $lostRecord->delete();
            }

            foreach ($winnerIds as $winnerId) {
                $award = StudentBadge::firstOrCreate(
                    [
                        'student_id' => $winnerId,
                        'badge_id'   => $badgeId,
                        'quiz_id'    => $quiz->id,
                    ],
                    [
                        'class_id'  => $quiz->class_id,
                        'earned_at' => now(),
                        'is_read'   => false,
                    ]
                );

                if ($award->wasRecentlyCreated) {
                    $message = "You earned the \"{$badgeModel->name}\" badge on \"{$quiz->title}\"!";

                    $notifId = null;
                    if ($hasNotifTable) {
                        $notif = BadgeNotification::create([
                            'student_id' => $winnerId,
                            'badge_id'   => $badgeId,
                            'quiz_id'    => $quiz->id,
                            'type'       => 'earned',
                            'message'    => $message,
                            'is_read'    => ($winnerId === $currentStudentId),
                        ]);
                        $notifId = $notif->id;
                    }

                    if ($winnerId === $currentStudentId) {
                        $alertsForCurrentStudent[] = [
                            'id'          => $notifId,
                            'type'        => 'earned',
                            'name'        => $badgeModel->name,
                            'message'     => $message,
                            'description' => $badgeModel->description,
                            'image'       => $badgeModel->image_url,
                            'quiz'        => $quiz->title,
                        ];
                    }
                }
            }
        }

        return $alertsForCurrentStudent;
    }
}