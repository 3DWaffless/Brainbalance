<?php

/**
 * BrainBalance Context Bundler
 *
 * Usage:
 *   php bundle_context.php          -> Bundles only the target files for the current patch
 *   php bundle_context.php --all    -> Bundles the entire Laravel codebase (app, routes, views, migrations)
 */

$rootDir = __DIR__;
$outputFile = $rootDir . DIRECTORY_SEPARATOR . 'brainbalance_context.txt';
$bundleAll = in_array('--all', $argv ?? [], true);

// 1. Specific files needed for the current Assignment Mini-Viewer + Groq Multi-Format + Bulk Quiz update
$targetFiles = [
    'routes/web.php',
    'app/Http/Controllers/AssignmentController.php',
    'app/Http/Controllers/QuizController.php',
    'app/Services/GroqService.php',
    'resources/views/assignments/index.blade.php',
    'resources/views/assignments/show.blade.php',
    'resources/views/subjects/show.blade.php',
    'resources/views/quiz/create.blade.php',
    'resources/views/partials/submission-viewer-modal.blade.php',
];

// 2. Directories & rules when running with --all
$scanDirs = [
    'routes',
    'app',
    'resources/views',
    'database/migrations',
];

$excludedDirs = [
    'vendor',
    'node_modules',
    'storage',
    '.git',
    'public',
    'bootstrap/cache',
];

$allowedExtensions = ['php', 'blade.php', 'js', 'css', 'json'];

function normalizePath(string $path): string
{
    return str_replace('\\', '/', $path);
}

function collectAllFiles(string $rootDir, array $scanDirs, array $excludedDirs, array $allowedExtensions): array
{
    $collected = [];

    foreach ($scanDirs as $dir) {
        $fullDir = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir);
        if (!is_dir($fullDir)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($fullDir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }

            $fullPath = $fileInfo->getPathname();
            $relPath = normalizePath(substr($fullPath, strlen($rootDir) + 1));

            // Skip excluded directories
            $skip = false;
            foreach ($excludedDirs as $ex) {
                if (str_starts_with($relPath, $ex . '/')) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            // Check extension
            $matchesExt = false;
            foreach ($allowedExtensions as $ext) {
                if (str_ends_with(strtolower($relPath), '.' . $ext)) {
                    $matchesExt = true;
                    break;
                }
            }
            if (!$matchesExt) {
                continue;
            }

            $collected[] = $relPath;
        }
    }

    sort($collected);
    return $collected;
}

$filesToBundle = $bundleAll
    ? collectAllFiles($rootDir, $scanDirs, $excludedDirs, $allowedExtensions)
    : $targetFiles;

$included = [];
$missing = [];
$totalLines = 0;
$bodyBuffer = '';

foreach ($filesToBundle as $relPath) {
    $fullPath = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);

    if (!is_file($fullPath)) {
        $missing[] = $relPath;
        continue;
    }

    $content = file_get_contents($fullPath);
    if ($content === false) {
        $missing[] = $relPath;
        continue;
    }

    $lineCount = substr_count($content, "\n") + 1;
    $totalLines += $lineCount;
    $included[] = "{$relPath} ({$lineCount} lines)";

    $bodyBuffer .= "================================================================================\n";
    $bodyBuffer .= "FILE: {$relPath}\n";
    $bodyBuffer .= "================================================================================\n";
    $bodyBuffer .= rtrim($content) . "\n";
    $bodyBuffer .= "=== END FILE: {$relPath} ===\n\n";
}

$header = "# BRAINBALANCE CODEBASE CONTEXT BUNDLE\n";
$header .= "Generated: " . date('Y-m-d H:i:s') . "\n";
$header .= "Mode: " . ($bundleAll ? 'FULL CODEBASE (--all)' : 'TARGETED PATCH FILES') . "\n";
$header .= "Total Files: " . count($included) . " | Total Lines: {$totalLines}\n\n";
$header .= "## TABLE OF CONTENTS\n";

foreach ($included as $idx => $entry) {
    $header .= ($idx + 1) . ". {$entry}\n";
}

if (!empty($missing)) {
    $header .= "\n## SKIPPED / NOT FOUND\n";
    foreach ($missing as $m) {
        $header .= "- {$m}\n";
    }
}

$header .= "\n";

file_put_contents($outputFile, $header . $bodyBuffer);

$sizeKb = round(filesize($outputFile) / 1024, 2);
echo "Done! Created: brainbalance_context.txt ({$sizeKb} KB, " . count($included) . " files, {$totalLines} lines)\n";
if (!empty($missing)) {
    echo "Skipped (not yet created): " . implode(', ', $missing) . "\n";
}