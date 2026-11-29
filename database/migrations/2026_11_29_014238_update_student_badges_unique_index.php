<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run DDL statements outside a single PostgreSQL transaction block
     * so index/constraint checks cannot trigger SQLSTATE[25P02].
     */
    public $withinTransaction = false;

    public function up(): void
    {
        if (!Schema::hasTable('student_badges') || !Schema::hasColumn('student_badges', 'quiz_id')) {
            return;
        }

        $driver = DB::getDriverName();
        $indexes = Schema::getIndexes('student_badges');
        $hasCompositeUnique = false;

        foreach ($indexes as $index) {
            if (empty($index['unique']) || !empty($index['primary'])) {
                continue;
            }

            $cols = $index['columns'] ?? [];
            sort($cols);

            if ($cols === ['badge_id', 'quiz_id', 'student_id']) {
                $hasCompositeUnique = true;
                continue;
            }

            // Drop any legacy 2-column unique constraint/index on (student_id, badge_id)
            if ($cols === ['badge_id', 'student_id']) {
                $indexName = $index['name'];

                if ($driver === 'pgsql') {
                    $escaped = str_replace('"', '""', $indexName);
                    $isConstraint = DB::table('pg_constraint as c')
                        ->join('pg_class as t', 'c.conrelid', '=', 't.oid')
                        ->join('pg_namespace as n', 't.relnamespace', '=', 'n.oid')
                        ->where('t.relname', 'student_badges')
                        ->where('c.conname', $indexName)
                        ->whereRaw('n.nspname = current_schema()')
                        ->exists();

                    if ($isConstraint) {
                        DB::statement("ALTER TABLE \"student_badges\" DROP CONSTRAINT IF EXISTS \"{$escaped}\"");
                    } else {
                        DB::statement("DROP INDEX IF EXISTS \"{$escaped}\"");
                    }
                } else {
                    Schema::table('student_badges', function (Blueprint $table) use ($indexName) {
                        $table->dropUnique($indexName);
                    });
                }
            }
        }

        if (!$hasCompositeUnique) {
            Schema::table('student_badges', function (Blueprint $table) {
                $table->unique(
                    ['student_id', 'badge_id', 'quiz_id'],
                    'student_badges_student_badge_quiz_unique'
                );
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('student_badges')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE "student_badges" DROP CONSTRAINT IF EXISTS "student_badges_student_badge_quiz_unique"');
            DB::statement('DROP INDEX IF EXISTS "student_badges_student_badge_quiz_unique"');
            return;
        }

        foreach (Schema::getIndexes('student_badges') as $index) {
            if (($index['name'] ?? '') === 'student_badges_student_badge_quiz_unique') {
                Schema::table('student_badges', function (Blueprint $table) {
                    $table->dropUnique('student_badges_student_badge_quiz_unique');
                });
                break;
            }
        }
    }
};