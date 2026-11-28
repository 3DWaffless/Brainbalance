<?php

use App\Models\Badge;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            if (!Schema::hasColumn('quizzes', 'grade_level')) {
                $table->string('grade_level', 30)->nullable()->after('subject');
            }
            if (!Schema::hasColumn('quizzes', 'target_student_ids')) {
                $table->json('target_student_ids')->nullable()->after('max_attempts');
            }
        });

        Schema::table('student_badges', function (Blueprint $table) {
            if (!Schema::hasColumn('student_badges', 'class_id')) {
                $table->foreignId('class_id')->nullable()->after('badge_id')->constrained('classes')->nullOnDelete();
            }
            if (!Schema::hasColumn('student_badges', 'quiz_id')) {
                $table->foreignId('quiz_id')->nullable()->after('class_id')->constrained('quizzes')->cascadeOnDelete();
            }
            if (!Schema::hasColumn('student_badges', 'is_read')) {
                $table->boolean('is_read')->default(false)->after('earned_at');
            }
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            $constraints = DB::select("
                SELECT conname
                FROM pg_constraint
                WHERE conrelid = 'student_badges'::regclass
                  AND contype = 'u'
                  AND conname NOT LIKE '%quiz%'
            ");
            foreach ($constraints as $c) {
                DB::statement('ALTER TABLE "student_badges" DROP CONSTRAINT IF EXISTS "' . $c->conname . '"');
            }

            DB::statement('DROP INDEX IF EXISTS "student_badges_student_id_badge_id_unique"');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS "student_badges_student_badge_quiz_unique" ON "student_badges" ("student_id", "badge_id", "quiz_id")');
        } else {
            $indexes = collect(Schema::getIndexes('student_badges'))->pluck('name')->all();

            if (in_array('student_badges_student_id_badge_id_unique', $indexes, true)) {
                Schema::table('student_badges', function (Blueprint $table) {
                    $table->dropUnique('student_badges_student_id_badge_id_unique');
                });
            }

            if (!in_array('student_badges_student_badge_quiz_unique', $indexes, true)) {
                Schema::table('student_badges', function (Blueprint $table) {
                    $table->unique(['student_id', 'badge_id', 'quiz_id'], 'student_badges_student_badge_quiz_unique');
                });
            }
        }

        $defaultBadges = [
            [
                'criteria_type'  => 'quiz_rank',
                'criteria_value' => '1',
                'name'           => '1st Place Medal',
                'description'    => 'Achieved the highest score on this quiz!',
                'icon'           => '1stplace.png',
            ],
            [
                'criteria_type'  => 'quiz_rank',
                'criteria_value' => '2',
                'name'           => '2nd Place Medal',
                'description'    => 'Achieved the 2nd highest score on this quiz!',
                'icon'           => '2ndplace.png',
            ],
            [
                'criteria_type'  => 'quiz_rank',
                'criteria_value' => '3',
                'name'           => '3rd Place Medal',
                'description'    => 'Achieved the 3rd highest score on this quiz!',
                'icon'           => '3rdplace.png',
            ],
            [
                'criteria_type'  => 'fastest_time',
                'criteria_value' => '1',
                'name'           => "You're Fast!",
                'description'    => 'Completed this quiz with the fastest valid time!',
                'icon'           => 'fastestbadge.png',
            ],
        ];

        foreach ($defaultBadges as $badge) {
            Badge::updateOrCreate(
                [
                    'criteria_type'  => $badge['criteria_type'],
                    'criteria_value' => $badge['criteria_value'],
                ],
                [
                    'name'        => $badge['name'],
                    'description' => $badge['description'],
                    'icon'        => $badge['icon'],
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            foreach (['grade_level', 'target_student_ids'] as $col) {
                if (Schema::hasColumn('quizzes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};