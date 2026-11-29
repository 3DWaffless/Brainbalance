<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\BadgeNotification;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\StudentBadge;
use Illuminate\Support\Facades\Cache;

class BadgeService
{
    public function evaluateQuizBadges(Quiz $quiz, int $currentStudentId): array
    {
        $attempts = QuizAttempt::where('quiz_id', $quiz->id)->get();
        if ($attempts->isEmpty()) {
            return [];
        }

        $allBadges = Cache::get('all_badges_collection');
        if (!$allBadges || $allBadges->isEmpty()) {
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

        $alertsForCurrentStudent = [];

        // =========================================================================
        // 1. Podium Place Badges (1st, 2nd, 3rd Place) — Hierarchical Rank Shifting
        // =========================================================================
        $podiumBadgesByRank = [];
        $rankByBadgeId = [];

        foreach ([1, 2, 3] as $rank) {
            $badge = $badgesByKey->get("quiz_rank:{$rank}");
            if ($badge) {
                $podiumBadgesByRank[$rank] = $badge;
                $rankByBadgeId[$badge->id] = $rank;
            }
        }

        if (!empty($podiumBadgesByRank)) {
            $distinctScores = $validAttempts->pluck('score')->unique()->sortDesc()->values();
            $newRankByStudent = [];

            foreach ($podiumBadgesByRank as $rank => $badge) {
                $scoreIndex = $rank - 1;
                if (!isset($distinctScores[$scoreIndex])) {
                    continue;
                }

                $targetScore = $distinctScores[$scoreIndex];
                $rankStudentIds = $validAttempts
                    ->where('score', $targetScore)
                    ->pluck('student_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($rankStudentIds as $studentId) {
                    $newRankByStudent[$studentId] = $rank;
                }
            }

            $existingPodiumRecords = StudentBadge::where('quiz_id', $quiz->id)
                ->whereIn('badge_id', array_keys($rankByBadgeId))
                ->get()
                ->groupBy('student_id');

            $oldRankByStudent = [];
            foreach ($existingPodiumRecords as $studentId => $records) {
                $oldRankByStudent[(int) $studentId] = $records
                    ->map(fn ($r) => $rankByBadgeId[$r->badge_id])
                    ->min();
            }

            $allPodiumStudentIds = array_unique(array_merge(
                array_keys($oldRankByStudent),
                array_keys($newRankByStudent)
            ));

            foreach ($allPodiumStudentIds as $studentId) {
                $studentId = (int) $studentId;
                $oldRank   = $oldRankByStudent[$studentId] ?? null;
                $newRank   = $newRankByStudent[$studentId] ?? null;
                $newBadge  = $newRank !== null ? ($podiumBadgesByRank[$newRank] ?? null) : null;
                $oldBadge  = $oldRank !== null ? ($podiumBadgesByRank[$oldRank] ?? null) : null;

                // Remove any podium badge on this quiz that does not match the student's current rank
                $deleteQuery = StudentBadge::where('quiz_id', $quiz->id)
                    ->where('student_id', $studentId)
                    ->whereIn('badge_id', array_keys($rankByBadgeId));

                if ($newBadge) {
                    $deleteQuery->where('badge_id', '!=', $newBadge->id);
                }
                $deleteQuery->delete();

                // Rank unchanged — nothing to award or notify
                if ($oldRank === $newRank) {
                    continue;
                }

                // Student holds a podium rank (newly entered, shifted down to next place, or moved up)
                if ($newBadge) {
                    $award = StudentBadge::firstOrCreate(
                        [
                            'student_id' => $studentId,
                            'badge_id'   => $newBadge->id,
                            'quiz_id'    => $quiz->id,
                        ],
                        [
                            'class_id'  => $quiz->class_id,
                            'earned_at' => now(),
                            'is_read'   => false,
                        ]
                    );

                    if ($award->wasRecentlyCreated) {
                        if ($oldBadge && $newRank > $oldRank) {
                            $message = "You moved from \"{$oldBadge->name}\" to \"{$newBadge->name}\" on \"{$quiz->title}\"!";
                        } elseif ($oldBadge && $newRank < $oldRank) {
                            $message = "You moved up to the \"{$newBadge->name}\" badge on \"{$quiz->title}\"!";
                        } else {
                            $message = "You earned the \"{$newBadge->name}\" badge on \"{$quiz->title}\"!";
                        }

                        $notif = BadgeNotification::create([
                            'student_id' => $studentId,
                            'badge_id'   => $newBadge->id,
                            'quiz_id'    => $quiz->id,
                            'type'       => 'earned',
                            'message'    => $message,
                            'is_read'    => ($studentId === $currentStudentId),
                        ]);

                        if ($studentId === $currentStudentId) {
                            $alertsForCurrentStudent[] = [
                                'id'          => $notif->id,
                                'type'        => 'earned',
                                'name'        => $newBadge->name,
                                'message'     => $message,
                                'description' => $newBadge->description,
                                'image'       => $newBadge->image_url,
                                'quiz'        => $quiz->title,
                            ];
                        }
                    }
                } elseif ($oldBadge) {
                    // Pushed out of top 3 completely (4th place or lower) -> taken away
                    $message = "Oh no! Your \"{$oldBadge->name}\" badge for \"{$quiz->title}\" was taken away!";

                    $notif = BadgeNotification::create([
                        'student_id' => $studentId,
                        'badge_id'   => $oldBadge->id,
                        'quiz_id'    => $quiz->id,
                        'type'       => 'revoked',
                        'message'    => $message,
                        'is_read'    => ($studentId === $currentStudentId),
                    ]);

                    if ($studentId === $currentStudentId) {
                        $alertsForCurrentStudent[] = [
                            'id'          => $notif->id,
                            'type'        => 'revoked',
                            'name'        => $oldBadge->name,
                            'message'     => $message,
                            'description' => $oldBadge->description,
                            'image'       => $oldBadge->image_url,
                            'quiz'        => $quiz->title,
                        ];
                    }
                }
            }
        }

        // =========================================================================
        // 2. Fastest Answerer Badge — Standalone (Simply Taken Away When Beaten)
        // =========================================================================
        $fastestBadge = $badgesByKey->get('fastest_time:1');
        if ($fastestBadge) {
            $timedAttempts = $validAttempts->filter(fn ($a) => ($a->time_taken_seconds ?? 0) > 0);
            $fastestWinnerIds = [];

            if ($timedAttempts->isNotEmpty()) {
                $fastestTime = $timedAttempts->min('time_taken_seconds');
                $fastestWinnerIds = $timedAttempts
                    ->where('time_taken_seconds', $fastestTime)
                    ->pluck('student_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }

            $overtakenRecords = StudentBadge::where('quiz_id', $quiz->id)
                ->where('badge_id', $fastestBadge->id)
                ->whereNotIn('student_id', $fastestWinnerIds)
                ->get();

            foreach ($overtakenRecords as $lostRecord) {
                $message = "Oh no! Your \"{$fastestBadge->name}\" badge for \"{$quiz->title}\" was taken away!";

                $notif = BadgeNotification::create([
                    'student_id' => $lostRecord->student_id,
                    'badge_id'   => $fastestBadge->id,
                    'quiz_id'    => $quiz->id,
                    'type'       => 'revoked',
                    'message'    => $message,
                    'is_read'    => ($lostRecord->student_id === $currentStudentId),
                ]);

                if ($lostRecord->student_id === $currentStudentId) {
                    $alertsForCurrentStudent[] = [
                        'id'          => $notif->id,
                        'type'        => 'revoked',
                        'name'        => $fastestBadge->name,
                        'message'     => $message,
                        'description' => $fastestBadge->description,
                        'image'       => $fastestBadge->image_url,
                        'quiz'        => $quiz->title,
                    ];
                }

                $lostRecord->delete();
            }

            foreach ($fastestWinnerIds as $winnerId) {
                $award = StudentBadge::firstOrCreate(
                    [
                        'student_id' => $winnerId,
                        'badge_id'   => $fastestBadge->id,
                        'quiz_id'    => $quiz->id,
                    ],
                    [
                        'class_id'  => $quiz->class_id,
                        'earned_at' => now(),
                        'is_read'   => false,
                    ]
                );

                if ($award->wasRecentlyCreated) {
                    $message = "You earned the \"{$fastestBadge->name}\" badge on \"{$quiz->title}\"!";

                    $notif = BadgeNotification::create([
                        'student_id' => $winnerId,
                        'badge_id'   => $fastestBadge->id,
                        'quiz_id'    => $quiz->id,
                        'type'       => 'earned',
                        'message'    => $message,
                        'is_read'    => ($winnerId === $currentStudentId),
                    ]);

                    if ($winnerId === $currentStudentId) {
                        $alertsForCurrentStudent[] = [
                            'id'          => $notif->id,
                            'type'        => 'earned',
                            'name'        => $fastestBadge->name,
                            'message'     => $message,
                            'description' => $fastestBadge->description,
                            'image'       => $fastestBadge->image_url,
                            'quiz'        => $quiz->title,
                        ];
                    }
                }
            }
        }

        return $alertsForCurrentStudent;
    }
}