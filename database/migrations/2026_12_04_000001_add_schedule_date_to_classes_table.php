<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('classes') && !Schema::hasColumn('classes', 'schedule_date')) {
            Schema::table('classes', function (Blueprint $table) {
                $table->date('schedule_date')->nullable()->after('section');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('classes') && Schema::hasColumn('classes', 'schedule_date')) {
            Schema::table('classes', function (Blueprint $table) {
                $table->dropColumn('schedule_date');
            });
        }
    }
};