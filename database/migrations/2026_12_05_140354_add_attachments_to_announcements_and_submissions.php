<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('announcements')) {
            Schema::table('announcements', function (Blueprint $table) {
                if (!Schema::hasColumn('announcements', 'attachments')) {
                    $table->json('attachments')->nullable()->after('file_size');
                }
                if (!Schema::hasColumn('announcements', 'max_attempts')) {
                    $table->unsignedTinyInteger('max_attempts')->default(3)->nullable()->after('points');
                }
            });
        }

        if (Schema::hasTable('assignment_submissions')) {
            Schema::table('assignment_submissions', function (Blueprint $table) {
                if (!Schema::hasColumn('assignment_submissions', 'attachments')) {
                    $table->json('attachments')->nullable()->after('file_size');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('announcements') && Schema::hasColumn('announcements', 'attachments')) {
            Schema::table('announcements', function (Blueprint $table) {
                $table->dropColumn('attachments');
            });
        }

        if (Schema::hasTable('assignment_submissions') && Schema::hasColumn('assignment_submissions', 'attachments')) {
            Schema::table('assignment_submissions', function (Blueprint $table) {
                $table->dropColumn('attachments');
            });
        }
    }
};