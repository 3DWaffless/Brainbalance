<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('announcements') && !Schema::hasColumn('announcements', 'max_attempts')) {
            Schema::table('announcements', function (Blueprint $table) {
                $table->unsignedInteger('max_attempts')->default(3)->nullable();
            });
        }

        if (Schema::hasTable('assignment_submissions') && !Schema::hasColumn('assignment_submissions', 'attempt_number')) {
            Schema::table('assignment_submissions', function (Blueprint $table) {
                $table->unsignedInteger('attempt_number')->default(1);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assignment_submissions') && Schema::hasColumn('assignment_submissions', 'attempt_number')) {
            Schema::table('assignment_submissions', function (Blueprint $table) {
                $table->dropColumn('attempt_number');
            });
        }

        if (Schema::hasTable('announcements') && Schema::hasColumn('announcements', 'max_attempts')) {
            Schema::table('announcements', function (Blueprint $table) {
                $table->dropColumn('max_attempts');
            });
        }
    }
};