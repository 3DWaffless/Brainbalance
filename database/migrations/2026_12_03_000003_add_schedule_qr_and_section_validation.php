<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Classes: schedule days/times, subject/section, and QR join token
        Schema::table('classes', function (Blueprint $table) {
            if (!Schema::hasColumn('classes', 'subject')) {
                $table->string('subject', 50)->nullable()->after('name');
            }
            if (!Schema::hasColumn('classes', 'section')) {
                $table->string('section', 100)->nullable()->after('subject');
            }
            if (!Schema::hasColumn('classes', 'schedule_days')) {
                $table->json('schedule_days')->nullable();
            }
            if (!Schema::hasColumn('classes', 'start_time')) {
                $table->time('start_time')->nullable();
            }
            if (!Schema::hasColumn('classes', 'end_time')) {
                $table->time('end_time')->nullable();
            }
            if (!Schema::hasColumn('classes', 'qr_token')) {
                $table->string('qr_token', 32)->unique()->nullable();
            }
        });

        // Backfill qr_token for existing classes
        DB::table('classes')->whereNull('qr_token')->orderBy('id')->chunkById(100, function ($classes) {
            foreach ($classes as $class) {
                DB::table('classes')
                    ->where('id', $class->id)
                    ->update(['qr_token' => Str::random(24)]);
            }
        });

        // 2. Users: grade_level and section for section-matching validation
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'grade_level')) {
                $table->string('grade_level', 50)->nullable()->after('role');
            }
            if (!Schema::hasColumn('users', 'section')) {
                $table->string('section', 100)->nullable()->after('grade_level');
            }
        });

        // 3. class_student: enrollment approval status & validator tracking
        Schema::table('class_student', function (Blueprint $table) {
            if (!Schema::hasColumn('class_student', 'status')) {
                $table->string('status', 20)->default('approved')->after('student_id');
            }
            if (!Schema::hasColumn('class_student', 'validated_by')) {
                $table->foreignId('validated_by')->nullable()->after('joined_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('class_student', 'validated_at')) {
                $table->timestamp('validated_at')->nullable()->after('validated_by');
            }
        });

        // Mark existing enrollments as validated
        DB::table('class_student')
            ->whereNull('validated_at')
            ->update([
                'status' => 'approved',
                'validated_at' => now(),
            ]);
    }

    public function down(): void
    {
        Schema::table('class_student', function (Blueprint $table) {
            if (Schema::hasColumn('class_student', 'validated_by')) {
                $table->dropConstrainedForeignId('validated_by');
            }
            $cols = array_filter(['status', 'validated_at'], fn ($c) => Schema::hasColumn('class_student', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $cols = array_filter(['grade_level', 'section'], fn ($c) => Schema::hasColumn('users', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('classes', function (Blueprint $table) {
            $cols = array_filter(['schedule_days', 'start_time', 'end_time', 'qr_token'], fn ($c) => Schema::hasColumn('classes', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};