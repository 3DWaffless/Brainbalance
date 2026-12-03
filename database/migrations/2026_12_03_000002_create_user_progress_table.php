<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_progress')) {
            Schema::create('user_progress', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->unsignedInteger('total_xp')->default(0);
                $table->unsignedInteger('level')->default(1);
                $table->decimal('skill_rating', 8, 2)->default(1000.00);
                $table->timestamps();
            });
        }

        $hasTotalXp = Schema::hasColumn('users', 'total_xp');
        $hasXp = Schema::hasColumn('users', 'xp');
        $hasLevel = Schema::hasColumn('users', 'level');
        $hasRating = Schema::hasColumn('users', 'skill_rating');

        if ($hasTotalXp || $hasXp || $hasLevel || $hasRating) {
            $users = DB::table('users')->get();

            foreach ($users as $user) {
                $xpValue = $hasTotalXp && $user->total_xp !== null
                    ? $user->total_xp
                    : ($hasXp && $user->xp !== null ? $user->xp : 0);

                DB::table('user_progress')->updateOrInsert(
                    ['user_id' => $user->id],
                    [
                        'total_xp'     => $xpValue,
                        'level'        => $hasLevel ? ($user->level ?? 1) : 1,
                        'skill_rating' => $hasRating ? ($user->skill_rating ?? 1000.00) : 1000.00,
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ]
                );
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $columnsToDrop = array_filter(
                ['total_xp', 'xp', 'level', 'skill_rating'],
                fn ($col) => Schema::hasColumn('users', $col)
            );

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'total_xp')) {
                $table->unsignedInteger('total_xp')->default(0);
            }
            if (!Schema::hasColumn('users', 'xp')) {
                $table->unsignedInteger('xp')->default(0);
            }
            if (!Schema::hasColumn('users', 'level')) {
                $table->unsignedInteger('level')->default(1);
            }
            if (!Schema::hasColumn('users', 'skill_rating')) {
                $table->decimal('skill_rating', 8, 2)->default(1000.00);
            }
        });

        Schema::dropIfExists('user_progress');
    }
};