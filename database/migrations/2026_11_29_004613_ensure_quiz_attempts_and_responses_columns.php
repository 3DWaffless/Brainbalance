<?php
// FILE: database/migrations/2026_11_29_000002_ensure_quiz_attempts_and_responses_columns.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quiz_attempts')) {
            Schema::table('quiz_attempts', function (Blueprint $table) {
                if (!Schema::hasColumn('quiz_attempts', 'score')) {
                    $table->integer('score')->default(0);
                }
                if (!Schema::hasColumn('quiz_attempts', 'total_questions')) {
                    $table->integer('total_questions')->default(0);
                }
                if (!Schema::hasColumn('quiz_attempts', 'time_taken_seconds')) {
                    $table->integer('time_taken_seconds')->default(0);
                }
                if (!Schema::hasColumn('quiz_attempts', 'current_streak')) {
                    $table->integer('current_streak')->default(0);
                }
                if (!Schema::hasColumn('quiz_attempts', 'max_streak')) {
                    $table->integer('max_streak')->default(0);
                }
                if (!Schema::hasColumn('quiz_attempts', 'total_xp')) {
                    $table->integer('total_xp')->default(0);
                }
            });
        }

        if (Schema::hasTable('question_responses')) {
            Schema::table('question_responses', function (Blueprint $table) {
                if (!Schema::hasColumn('question_responses', 'selected_index')) {
                    $table->integer('selected_index')->nullable();
                }
                if (!Schema::hasColumn('question_responses', 'typed_answer')) {
                    $table->text('typed_answer')->nullable();
                }
                if (!Schema::hasColumn('question_responses', 'is_correct')) {
                    $table->boolean('is_correct')->default(false);
                }
                if (!Schema::hasColumn('question_responses', 'time_taken_seconds')) {
                    $table->integer('time_taken_seconds')->nullable();
                }
                if (!Schema::hasColumn('question_responses', 'xp_earned')) {
                    $table->integer('xp_earned')->default(0);
                }
                if (!Schema::hasColumn('question_responses', 'multiplier_applied')) {
                    $table->decimal('multiplier_applied', 5, 2)->default(1.00);
                }
            });
        }
    }

    public function down(): void
    {
        // Non-destructive column safeguard
    }
};