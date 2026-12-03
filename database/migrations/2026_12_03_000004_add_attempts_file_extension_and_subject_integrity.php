<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // 1. Announcements (Classwork/Assignments): subject lock, max_attempts, allowed_extensions
        if (Schema::hasTable('announcements')) {
            Schema::table('announcements', function (Blueprint $table) {
                if (!Schema::hasColumn('announcements', 'subject')) {
                    $table->string('subject', 50)->nullable()->after('class_id');
                }
                if (!Schema::hasColumn('announcements', 'max_attempts')) {
                    $table->unsignedInteger('max_attempts')->default(1)->nullable()->after('points');
                }
                if (!Schema::hasColumn('announcements', 'allowed_extensions')) {
                    $table->string('allowed_extensions')->nullable()->after('max_attempts');
                }
            });

            // Backfill announcements.subject from parent classes.subject
            $announcements = DB::table('announcements')
                ->join('classes', 'announcements.class_id', '=', 'classes.id')
                ->whereNull('announcements.subject')
                ->whereNotNull('classes.subject')
                ->select('announcements.id', 'classes.subject')
                ->get();

            foreach ($announcements as $row) {
                DB::table('announcements')
                    ->where('id', $row->id)
                    ->update(['subject' => $row->subject]);
            }
        }

        // 2. Assignment Submissions: attempt_number, file_extension, file_size & multi-attempt unique index
        if (Schema::hasTable('assignment_submissions')) {
            Schema::table('assignment_submissions', function (Blueprint $table) {
                if (!Schema::hasColumn('assignment_submissions', 'attempt_number')) {
                    $table->unsignedInteger('attempt_number')->default(1)->after('student_id');
                }
                if (!Schema::hasColumn('assignment_submissions', 'file_extension')) {
                    $table->string('file_extension', 20)->nullable()->after('file_name');
                }
                if (!Schema::hasColumn('assignment_submissions', 'file_size')) {
                    $table->unsignedBigInteger('file_size')->nullable()->after('file_extension');
                }
            });

            // Backfill file_extension from file_name on existing submissions
            DB::table('assignment_submissions')
                ->whereNotNull('file_name')
                ->whereNull('file_extension')
                ->orderBy('id')
                ->chunkById(100, function ($subs) {
                    foreach ($subs as $sub) {
                        $ext = strtolower(pathinfo((string) $sub->file_name, PATHINFO_EXTENSION));
                        if ($ext !== '') {
                            DB::table('assignment_submissions')
                                ->where('id', $sub->id)
                                ->update(['file_extension' => $ext]);
                        }
                    }
                });

            // Replace 2-column unique(announcement_id, student_id) with 3-column unique including attempt_number
            $driver = DB::getDriverName();
            $indexes = Schema::getIndexes('assignment_submissions');
            $hasAttemptUnique = false;

            foreach ($indexes as $index) {
                if (empty($index['unique']) || !empty($index['primary'])) {
                    continue;
                }

                $cols = $index['columns'] ?? [];
                sort($cols);

                if ($cols === ['announcement_id', 'attempt_number', 'student_id']) {
                    $hasAttemptUnique = true;
                    continue;
                }

                if ($cols === ['announcement_id', 'student_id']) {
                    $indexName = $index['name'];
                    if ($driver === 'pgsql') {
                        $escaped = str_replace('"', '""', $indexName);
                        DB::statement("ALTER TABLE \"assignment_submissions\" DROP CONSTRAINT IF EXISTS \"{$escaped}\"");
                        DB::statement("DROP INDEX IF EXISTS \"{$escaped}\"");
                    } else {
                        Schema::table('assignment_submissions', function (Blueprint $table) use ($indexName) {
                            $table->dropUnique($indexName);
                        });
                    }
                }
            }

            if (!$hasAttemptUnique) {
                Schema::table('assignment_submissions', function (Blueprint $table) {
                    $table->unique(
                        ['announcement_id', 'student_id', 'attempt_number'],
                        'assignment_submissions_announcement_student_attempt_unique'
                    );
                });
            }
        }

        // 3. Quizzes & Quiz Attempts: lock class_id and subject so attempts never cross subjects
        if (Schema::hasTable('quizzes')) {
            $quizzes = DB::table('quizzes')->whereNull('subject')->get();
            foreach ($quizzes as $quiz) {
                $subject = null;
                if ($quiz->class_id) {
                    $subject = DB::table('classes')->where('id', $quiz->class_id)->value('subject');
                }
                if (!$subject && $quiz->topic_id) {
                    $subject = DB::table('topics')->where('id', $quiz->topic_id)->value('subject');
                }
                if ($subject) {
                    DB::table('quizzes')->where('id', $quiz->id)->update(['subject' => $subject]);
                }
            }
        }

        if (Schema::hasTable('quiz_attempts')) {
            Schema::table('quiz_attempts', function (Blueprint $table) {
                if (!Schema::hasColumn('quiz_attempts', 'class_id')) {
                    $table->foreignId('class_id')->nullable()->after('quiz_id')->constrained('classes')->nullOnDelete();
                }
                if (!Schema::hasColumn('quiz_attempts', 'subject')) {
                    $table->string('subject', 50)->nullable()->after('class_id');
                }
            });

            // Backfill class_id and subject on existing quiz_attempts from parent quizzes
            $attempts = DB::table('quiz_attempts')
                ->join('quizzes', 'quiz_attempts.quiz_id', '=', 'quizzes.id')
                ->select('quiz_attempts.id', 'quizzes.class_id', 'quizzes.subject')
                ->get();

            foreach ($attempts as $attempt) {
                DB::table('quiz_attempts')
                    ->where('id', $attempt->id)
                    ->update([
                        'class_id' => $attempt->class_id,
                        'subject'  => $attempt->subject,
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('quiz_attempts')) {
            Schema::table('quiz_attempts', function (Blueprint $table) {
                if (Schema::hasColumn('quiz_attempts', 'class_id')) {
                    $table->dropConstrainedForeignId('class_id');
                }
                if (Schema::hasColumn('quiz_attempts', 'subject')) {
                    $table->dropColumn('subject');
                }
            });
        }

        if (Schema::hasTable('assignment_submissions')) {
            Schema::table('assignment_submissions', function (Blueprint $table) {
                $cols = array_filter(['attempt_number', 'file_extension', 'file_size'], fn ($c) => Schema::hasColumn('assignment_submissions', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('announcements')) {
            Schema::table('announcements', function (Blueprint $table) {
                $cols = array_filter(['subject', 'max_attempts', 'allowed_extensions'], fn ($c) => Schema::hasColumn('announcements', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};