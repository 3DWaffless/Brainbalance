<?php

/**
 * BrainBalance Audit Script for Updated Quiz & Subject Files
 * Run from project root: php check_updated_files.php
 */

$basePath = __DIR__;
$errors   = [];
$warnings = [];
$passed   = [];

function recordPass(string $label, string $detail = ''): void
{
    global $passed;
    $passed[] = [$label, $detail];
    echo "[PASS] {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
}

function recordWarn(string $label, string $detail = ''): void
{
    global $warnings;
    $warnings[] = [$label, $detail];
    echo "[WARN] {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
}

function recordFail(string $label, string $detail = ''): void
{
    global $errors;
    $errors[] = [$label, $detail];
    echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
}

function lintPhpFile(string $filePath): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($filePath) . ' 2>&1';
    $output = [];
    $exitCode = 0;
    exec($cmd, $output, $exitCode);
    return [$exitCode === 0, trim(implode(' ', $output))];
}

echo "============================================================" . PHP_EOL;
echo " BrainBalance Updated Files Verification" . PHP_EOL;
echo "============================================================" . PHP_EOL . PHP_EOL;

$targetFiles = [
    'resources/views/quiz/create.blade.php',
    'app/Http/Controllers/SubjectController.php',
    'app/Http/Controllers/QuizController.php',
];

// 1. File existence & non-empty check
foreach ($targetFiles as $relPath) {
    $fullPath = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if (!is_file($fullPath)) {
        recordFail("File Exists: {$relPath}", 'File not found');
    } elseif (filesize($fullPath) < 100) {
        recordFail("File Size: {$relPath}", 'File looks empty or truncated');
    } else {
        recordPass("File Exists: {$relPath}", number_format(filesize($fullPath)) . ' bytes');
    }
}

echo PHP_EOL;

// 2. PHP CLI Syntax Lint (`php -l`) on Controllers
foreach (['app/Http/Controllers/SubjectController.php', 'app/Http/Controllers/QuizController.php'] as $relPhp) {
    $fullPath = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPhp);
    if (!is_file($fullPath)) {
        continue;
    }
    [$ok, $msg] = lintPhpFile($fullPath);
    if ($ok) {
        recordPass("PHP Syntax: {$relPhp}", $msg);
    } else {
        recordFail("PHP Syntax: {$relPhp}", $msg);
    }
}

echo PHP_EOL;

// 3. Bootstrap Laravel Application
$autoload = $basePath . '/vendor/autoload.php';
$bootstrap = $basePath . '/bootstrap/app.php';

if (!is_file($autoload) || !is_file($bootstrap)) {
    recordFail('Laravel Bootstrap', 'vendor/autoload.php or bootstrap/app.php missing');
    exit(1);
}

require $autoload;
$app = require $bootstrap;
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
recordPass('Laravel Application Bootstrapped', 'Environment: ' . $app->environment());

echo PHP_EOL;

// 4. Blade Compilation & Compiled PHP Syntax Check for `quiz/create.blade.php`
$bladePath = $basePath . '/resources/views/quiz/create.blade.php';
if (is_file($bladePath)) {
    $bladeSource = file_get_contents($bladePath);
    try {
        /** @var \Illuminate\View\Compilers\BladeCompiler $compiler */
        $compiler = app('blade.compiler');
        $compiledPhp = $compiler->compileString($bladeSource);

        $tmpCompiled = tempnam(sys_get_temp_dir(), 'bb_blade_lint_') . '.php';
        file_put_contents($tmpCompiled, $compiledPhp);
        try {
            [$bladeLintOk, $bladeLintMsg] = lintPhpFile($tmpCompiled);
        } finally {
            @unlink($tmpCompiled);
        }

        if ($bladeLintOk) {
            recordPass('Blade Compilation & PHP Lint: quiz/create.blade.php', 'Compiled cleanly with zero syntax errors');
        } else {
            recordFail('Blade Compiled PHP Lint: quiz/create.blade.php', $bladeLintMsg);
        }
    } catch (\Throwable $e) {
        recordFail('Blade Compilation: quiz/create.blade.php', $e->getMessage());
    }

    // Check expected UI & JS hooks in create.blade.php
    $expectedViewMarkers = [
        'addMultipleQuestionsOfType'       => 'Per-question-type bulk add handler',
        'addAllSpecifiedQuestionTypes'     => 'Add all specified counts button handler',
        'aiSourceNotesPane'                => 'Direct paste notes/text tab in AI drawer',
        'aiFocusSubjectPills'              => 'Math & English subject focus selector',
        'extractScannedPdfPageSnapshots'   => 'Client-side scanned PDF snapshot helper',
        'handleExitToQuizzes'              => 'Auto-save draft on exit handler',
    ];

    foreach ($expectedViewMarkers as $marker => $desc) {
        if (str_contains($bladeSource, $marker)) {
            recordPass("Blade Feature Hook: {$marker}", $desc);
        } else {
            recordFail("Blade Feature Hook: {$marker}", "Missing expected block ({$desc})");
        }
    }
}

echo PHP_EOL;

// 5. Inspect SubjectController Methods & MIME Detection
if (class_exists(\App\Http\Controllers\SubjectController::class)) {
    $refSubject = new ReflectionClass(\App\Http\Controllers\SubjectController::class);
    $requiredSubjectMethods = [
        'show',
        'storeAnnouncement',
        'updateAnnouncement',
        'viewAttachment',
        'downloadAttachment',
        'viewSubmission',
        'downloadSubmission',
        'streamFileInline',
        'detectMimeType',
        'normalizeSubmissionFiles',
    ];

    foreach ($requiredSubjectMethods as $method) {
        if ($refSubject->hasMethod($method)) {
            recordPass("SubjectController::{$method}()", 'Method exists');
        } else {
            recordFail("SubjectController::{$method}()", 'Method missing');
        }
    }

    if ($refSubject->hasMethod('detectMimeType')) {
        $controller = $app->make(\App\Http\Controllers\SubjectController::class);
        $mimeMethod = $refSubject->getMethod('detectMimeType');
        $mimeMethod->setAccessible(true);

        $sampleExts = [
            'pdf'  => 'application/pdf',
            'flac' => 'audio/flac',
            'mkv'  => 'video/x-matroska',
            'heic' => 'image/heic',
            'odt'  => 'application/vnd.oasis.opendocument.text',
        ];

        $allMimeOk = true;
        foreach ($sampleExts as $ext => $expectedMime) {
            $actual = $mimeMethod->invoke($controller, $ext);
            if ($actual !== $expectedMime) {
                $allMimeOk = false;
                recordFail("SubjectController MIME ({$ext})", "Expected {$expectedMime}, got {$actual}");
            }
        }
        if ($allMimeOk) {
            recordPass('SubjectController MIME Detection', 'Verified PDF, audio, video, image, and ODT MIME types');
        }
    }
} else {
    recordFail('SubjectController Class', 'Could not autoload App\Http\Controllers\SubjectController');
}

echo PHP_EOL;

// 6. Inspect QuizController Methods & Extensions
if (class_exists(\App\Http\Controllers\QuizController::class)) {
    $refQuiz = new ReflectionClass(\App\Http\Controllers\QuizController::class);
    $requiredQuizMethods = [
        'create',
        'generate',
        'generateFromPdf',
        'prepareMultiFormatSourceForGroq',
        'extractTextFromImageViaGroqVision',
        'transcribeMediaViaGroqWhisper',
        'extractTextFromOfficeOrRtfFile',
        'buildSubjectFocusInstruction',
        'store',
        'edit',
        'update',
    ];

    foreach ($requiredQuizMethods as $method) {
        if ($refQuiz->hasMethod($method)) {
            recordPass("QuizController::{$method}()", 'Method exists');
        } else {
            recordFail("QuizController::{$method}()", 'Method missing');
        }
    }

    if (class_exists(\ZipArchive::class)) {
        recordPass('PHP ZipArchive Extension', 'Enabled (DOCX/PPTX/XLSX/ODT parsing ready)');
    } else {
        recordWarn('PHP ZipArchive Extension', 'Not enabled in php.ini — enable extension=zip to parse DOCX/PPTX/XLSX files');
    }

    $groqKey = config('services.groq.key') ?: env('GROQ_API_KEY');
    if (is_string($groqKey) && trim($groqKey) !== '') {
        recordPass('GROQ_API_KEY Configuration', 'API key detected');
    } else {
        recordWarn('GROQ_API_KEY Configuration', 'GROQ_API_KEY is empty in .env — AI generation will fail until set');
    }
} else {
    recordFail('QuizController Class', 'Could not autoload App\Http\Controllers\QuizController');
}

echo PHP_EOL;

// 7. Route Resolution Check
$routes = app('router')->getRoutes();
$expectedRoutes = [
    'quiz.create'   => 'QuizController@create',
    'quiz.generate' => 'QuizController@generate',
    'quiz.store'    => 'QuizController@store',
];

foreach ($expectedRoutes as $routeName => $expectedAction) {
    $route = $routes->getByName($routeName);
    if (!$route) {
        recordWarn("Route [{$routeName}]", 'Named route not found');
        continue;
    }
    $action = $route->getActionName();
    if (str_contains($action, $expectedAction)) {
        recordPass("Route [{$routeName}]", $action);
    } else {
        recordFail("Route [{$routeName}]", "Expected {$expectedAction}, got {$action}");
    }
}

// 8. Final Summary
echo PHP_EOL . "============================================================" . PHP_EOL;
echo sprintf(" RESULT: %d passed | %d warning(s) | %d failed", count($passed), count($warnings), count($errors)) . PHP_EOL;
echo "============================================================" . PHP_EOL;

exit(count($errors) > 0 ? 1 : 0);