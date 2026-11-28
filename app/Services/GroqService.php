<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser;
use ZipArchive;
use Exception;

class GroqService
{
    protected string $apiKey;
    protected string $model;
    protected string $apiUrl = 'https://api.groq.com/openai/v1/chat/completions';

    public function __construct()
    {
        $this->apiKey = config('services.groq.key') ?? env('GROQ_API_KEY', '');
        $this->model  = config('services.groq.model') ?? env('GROQ_MODEL', 'llama-3.3-70b-versatile');
    }

    protected function client()
    {
        $client = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type'  => 'application/json',
        ]);

        if (app()->environment('local')) {
            $client->withoutVerifying();
        }

        return $client;
    }

    public function getAvailableModels(bool $forceRefresh = false): array
    {
        if (empty($this->apiKey)) {
            return [];
        }

        $cacheKey = 'groq_available_models_' . md5($this->apiKey);
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addHours(6), function () {
            try {
                $response = $this->client()->timeout(10)->get('https://api.groq.com/openai/v1/models');
                if ($response->successful()) {
                    $data = $response->json('data') ?? [];
                    return array_column($data, 'id');
                }
            } catch (\Throwable $e) {
                Log::warning("Could not query Groq models endpoint: " . $e->getMessage());
            }

            return [];
        });
    }

    protected function resolveModel(bool $forceRefresh = false): string
    {
        $available = $this->getAvailableModels($forceRefresh);

        if (!empty($available) && in_array($this->model, $available, true)) {
            return $this->model;
        }

        $preferredList = [
            'llama-3.3-70b-versatile',
            'llama-3.1-8b-instant',
            'meta-llama/llama-4-scout-17b-16e-instruct',
            'gemma2-9b-it',
        ];

        foreach ($preferredList as $pref) {
            if (in_array($pref, $available, true)) {
                return $pref;
            }
        }

        if (!empty($available)) {
            foreach ($available as $modId) {
                if (!preg_match('/(whisper|guard|canopylabs|orpheus|tts|audio)/i', $modId)) {
                    return $modId;
                }
            }
        }

        return 'llama-3.3-70b-versatile';
    }

    protected function getCandidateVisionModels(bool $forceRefresh = false): array
    {
        $available = $this->getAvailableModels($forceRefresh);

        $preferredVision = [
            'meta-llama/llama-4-scout-17b-16e-instruct',
            'meta-llama/llama-4-maverick-17b-128e-instruct',
        ];

        $candidates = [];

        foreach ($preferredVision as $pref) {
            if (empty($available) || in_array($pref, $available, true)) {
                $candidates[] = $pref;
            }
        }

        foreach ($available as $modId) {
            if (preg_match('/(llama-4|vision|multimodal)/i', $modId) && !in_array($modId, $candidates, true)) {
                $candidates[] = $modId;
            }
        }

        return !empty($candidates) ? $candidates : $preferredVision;
    }

    protected function resolveWhisperModel(): string
    {
        $available = $this->getAvailableModels();

        $preferredWhisper = [
            'whisper-large-v3-turbo',
            'whisper-large-v3',
            'distil-whisper-large-v3-en',
        ];

        foreach ($preferredWhisper as $pref) {
            if (in_array($pref, $available, true)) {
                return $pref;
            }
        }

        return 'whisper-large-v3-turbo';
    }

    public function askQuestion(string $prompt): string
    {
        if (empty($this->apiKey)) {
            throw new Exception("GROQ_API_KEY is missing in your .env file.");
        }

        $activeModel = $this->resolveModel();

        $response = $this->client()->timeout(20)->post($this->apiUrl, [
            'model' => $activeModel,
            'messages' => [
                [
                    'role'    => 'system',
                    'content' => 'You are BrainBalance AI, a friendly elementary school tutor. Provide simple, clear, encouraging answers suitable for young learners.'
                ],
                [
                    'role'    => 'user',
                    'content' => $prompt
                ]
            ],
            'temperature' => 0.5,
        ]);

        if ($response->failed()) {
            $errorMsg = $response->json()['error']['message'] ?? $response->body();
            Log::error("Groq API Chat Error ({$response->status()}) [Model: {$activeModel}]: {$errorMsg}");
            throw new Exception("Groq API Error ({$response->status()}): {$errorMsg}");
        }

        return $response->json('choices.0.message.content') ?? "I reviewed your question, but couldn't generate a response.";
    }

    public function extractTextFromPdf(string $pdfFilePath): string
    {
        $text = '';

        try {
            $parser = new Parser();
            $pdf = $parser->parseFile($pdfFilePath);
            $text = $pdf->getText();
        } catch (\Throwable $e) {
            Log::warning('Smalot PdfParser exception: ' . $e->getMessage());
        }

        if (mb_strlen(trim($text)) < 20 && file_exists($pdfFilePath)) {
            $rawContent = @file_get_contents($pdfFilePath);

            if ($rawContent !== false) {
                if (preg_match_all('/(?:\((.*?)\)\s*Tj|\[(.*?)\]\s*TJ)/s', $rawContent, $matches)) {
                    $rawExtracted = implode(' ', array_filter(array_merge($matches[1], $matches[2])));
                    $rawExtracted = preg_replace('/\\\([0-7]{1,3})/', ' ', $rawExtracted);
                    $rawExtracted = preg_replace('/\\\[\(\)]/', '', $rawExtracted);
                    if (mb_strlen(trim($rawExtracted)) > 20) {
                        $text .= " " . $rawExtracted;
                    }
                }

                if (mb_strlen(trim($text)) < 20 && preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $rawContent, $streams)) {
                    foreach ($streams[1] as $stream) {
                        $decompressed = @gzuncompress($stream);
                        $target = ($decompressed !== false) ? $decompressed : $stream;

                        if (preg_match_all('/[a-zA-Z0-9\x80-\xFF\s.,?!\'"\/\-]{4,}/', $target, $strMatches)) {
                            $text .= " " . implode(' ', $strMatches[0]);
                        }
                    }
                }
            }
        }

        return $this->normalizeToUtf8($text);
    }

    public function extractTextFromDocx(string $filePath): string
    {
        if (!class_exists(ZipArchive::class)) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $xmlContent = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xmlContent === false) {
            return '';
        }

        $xmlContent = str_replace(['</w:p>', '</w:tr>', '<w:br/>'], ["\n", "\n", ' '], $xmlContent);
        return $this->normalizeToUtf8(strip_tags($xmlContent));
    }

    public function extractTextFromPptx(string $filePath): string
    {
        if (!class_exists(ZipArchive::class)) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $slidesText = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide\d+\.xml$#', $entryName)) {
                $xml = $zip->getFromIndex($i);
                if ($xml !== false) {
                    $xml = str_replace(['</a:p>', '<a:br/>'], ["\n", ' '], $xml);
                    $slidesText[] = strip_tags($xml);
                }
            }
        }
        $zip->close();

        return $this->normalizeToUtf8(implode("\n", $slidesText));
    }

    public function extractTextFromXlsx(string $filePath): string
    {
        if (!class_exists(ZipArchive::class)) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $chunks = [];
        $shared = $zip->getFromName('xl/sharedStrings.xml');
        if ($shared !== false) {
            $chunks[] = strip_tags(str_replace('</si>', ' ', $shared));
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $entryName)) {
                $xml = $zip->getFromIndex($i);
                if ($xml !== false) {
                    $chunks[] = strip_tags(str_replace('</row>', "\n", $xml));
                }
            }
        }
        $zip->close();

        return $this->normalizeToUtf8(implode("\n", $chunks));
    }

    public function extractTextFromOpenDocument(string $filePath): string
    {
        if (!class_exists(ZipArchive::class)) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return $this->extractReadableStringsFromBinary($filePath);
        }

        $xml = $zip->getFromName('content.xml');
        $zip->close();

        if ($xml === false) {
            return '';
        }

        $xml = str_replace(['</text:p>', '</text:h>', '</table:table-row>'], ["\n", "\n", "\n"], $xml);
        return $this->normalizeToUtf8(strip_tags($xml));
    }

    public function extractTextFromRtf(string $filePath): string
    {
        $raw = (string) @file_get_contents($filePath);
        $text = preg_replace('/\{\\\\*\\\\[^{}]+\}|\\\\[a-z]+\d* ?|[{}]/i', ' ', $raw);
        return $this->normalizeToUtf8((string) $text);
    }

    protected function extractReadableStringsFromBinary(string $filePath): string
    {
        $raw = @file_get_contents($filePath);
        if ($raw === false || $raw === '') {
            return '';
        }

        // First try UTF-16LE (common in legacy .doc/.xls)
        $utf16 = @mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
        if ($utf16 && preg_match_all('/[\p{L}\p{N}\s.,?!;:\'"()\-]{8,}/u', $utf16, $uMatches)) {
            $joined = implode(' ', $uMatches[0]);
            if (mb_strlen(trim($joined)) >= 40) {
                return $this->normalizeToUtf8($joined);
            }
        }

        if (preg_match_all('/[\x20-\x7E]{6,}/', $raw, $matches)) {
            return $this->normalizeToUtf8(implode(' ', $matches[0]));
        }

        return '';
    }

    public function transcribeAudioOrVideo(string $filePath, string $originalFilename): string
    {
        if (empty($this->apiKey)) {
            throw new Exception("GROQ_API_KEY is missing in your .env file.");
        }

        $whisperModel = $this->resolveWhisperModel();

        $whisperClient = Http::withToken($this->apiKey)->timeout(90);
        if (app()->environment('local')) {
            $whisperClient->withoutVerifying();
        }

        $response = $whisperClient->attach(
            'file',
            file_get_contents($filePath),
            $originalFilename
        )->post('https://api.groq.com/openai/v1/audio/transcriptions', [
            'model'           => $whisperModel,
            'response_format' => 'text',
        ]);

        if ($response->failed()) {
            if ($response->status() === 413) {
                throw new Exception("The audio/video file exceeds Groq's 25MB transcription upload limit. Please upload a smaller or compressed file.");
            }
            $errorMsg = $response->json()['error']['message'] ?? $response->body();
            Log::error("Groq Whisper Transcription Error ({$response->status()}) [Model: {$whisperModel}]: {$errorMsg}");
            throw new Exception("Audio/Video Transcription Error ({$response->status()}): {$errorMsg}");
        }

        return $this->normalizeToUtf8($response->body());
    }

    protected function normalizeToUtf8(string $text): string
    {
        if (empty($text)) {
            return '';
        }

        $detected = mb_detect_encoding($text, ['UTF-8', 'UTF-16', 'UTF-16BE', 'UTF-16LE', 'ASCII', 'ISO-8859-1', 'Windows-1252', 'SJIS', 'EUC-JP'], true);

        if ($detected && $detected !== 'UTF-8') {
            $converted = @mb_convert_encoding($text, 'UTF-8', $detected);
            if ($converted !== false && !empty($converted)) {
                $text = $converted;
            }
        }

        if (function_exists('mb_scrub')) {
            $text = mb_scrub($text, 'UTF-8');
        } else {
            $text = @iconv('UTF-8', 'UTF-8//IGNORE', $text) ?: $text;
        }

        $text = html_entity_decode($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text);

        if ($cleaned !== null) {
            $text = $cleaned;
        }

        $text = preg_replace('/\$([^\$]+)\$/', '$1', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    protected function extractAnyFileText(string $filePath, string $ext): string
    {
        $text = match ($ext) {
            'pdf'                     => $this->extractTextFromPdf($filePath),
            'docx'                    => $this->extractTextFromDocx($filePath),
            'pptx'                    => $this->extractTextFromPptx($filePath),
            'xlsx'                    => $this->extractTextFromXlsx($filePath),
            'odt', 'odp', 'ods'       => $this->extractTextFromOpenDocument($filePath),
            'rtf'                     => $this->extractTextFromRtf($filePath),
            'html', 'htm', 'xml'      => $this->normalizeToUtf8(strip_tags((string) @file_get_contents($filePath))),
            'doc', 'xls', 'ppt'       => $this->extractReadableStringsFromBinary($filePath),
            default                   => $this->normalizeToUtf8((string) @file_get_contents($filePath)),
        };

        if (mb_strlen(trim($text)) < 15) {
            $fallback = $this->extractReadableStringsFromBinary($filePath);
            if (mb_strlen($fallback) > mb_strlen($text)) {
                $text = $fallback;
            }
        }

        return $text;
    }

    protected function cachedFileText(string $filePath, string $originalFilename = ''): string
    {
        if (empty($filePath) || !file_exists($filePath)) {
            return '';
        }

        $ext = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION) ?: pathinfo($filePath, PATHINFO_EXTENSION));
        $key = 'file_text_' . md5($filePath . '|' . $ext . '|' . filemtime($filePath));

        return Cache::remember($key, now()->addHours(6), function () use ($filePath, $ext) {
            return $this->extractAnyFileText($filePath, $ext);
        });
    }

    public function askQuestionAboutPdf(
        string $pdfFilePath,
        string $moduleTitle,
        string $userPrompt,
        array $history = []
    ): string {
        if (empty($this->apiKey)) {
            throw new Exception("GROQ_API_KEY is missing in your .env file.");
        }

        $documentText = mb_substr($this->cachedFileText($pdfFilePath, $moduleTitle), 0, 8000);

        $system = "You are BrainBalance AI, a friendly elementary school tutor.\n" .
                  "The student is reading a study module titled '{$moduleTitle}'.\n" .
                  "Answer using the module content below whenever it is relevant, and say so if the answer is not in the module. " .
                  "Keep explanations simple, clear and encouraging for young learners.";

        if ($documentText !== '') {
            $system .= "\n\n--- MODULE CONTENT START ---\n{$documentText}\n--- MODULE CONTENT END ---";
        } else {
            $system .= "\n\n(No readable text could be extracted from this file, so answer from general knowledge and tell the student you could not read the document.)";
        }

        $messages = [['role' => 'system', 'content' => $system]];
        foreach ($history as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => $turn['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $userPrompt];

        $activeModel = $this->resolveModel();

        $response = $this->client()->timeout(25)->post($this->apiUrl, [
            'model'       => $activeModel,
            'messages'    => $messages,
            'temperature' => 0.4,
        ]);

        if ($response->failed()) {
            $errorMsg = $response->json()['error']['message'] ?? $response->body();
            Log::error("Groq API Module Chat Error ({$response->status()}) [Model: {$activeModel}]: {$errorMsg}");
            throw new Exception("Groq API Error ({$response->status()}): {$errorMsg}");
        }

        return $response->json('choices.0.message.content') ?? "I reviewed your question, but couldn't generate a response.";
    }

    public function generateQuizFromFile(
        string $filePath,
        string $originalFilename,
        string $subject = 'Math',
        string $gradeLevel = 'Grade 3',
        int $itemCount = 5,
        string $questionType = 'multiple_choice',
        array $typeCounts = [],
        string $difficulty = 'mixed'
    ): array {
        if (empty($this->apiKey)) {
            throw new Exception("GROQ_API_KEY is missing in your .env file.");
        }

        $cleanTypeCounts = [];
        foreach ($typeCounts as $tKey => $tVal) {
            $cnt = max(0, (int) $tVal);
            if ($cnt > 0) {
                $cleanTypeCounts[$tKey] = $cnt;
            }
        }

        if (!empty($cleanTypeCounts)) {
            $itemCount = array_sum($cleanTypeCounts);
        }

        $ext = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION) ?: pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = @mime_content_type($filePath) ?: '';

        // 1. Photos / Worksheet Images -> Groq Vision
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true) || str_starts_with($mime, 'image/')) {
            return $this->generateQuizFromImage($filePath, $ext, $subject, $gradeLevel, $itemCount, $questionType, $cleanTypeCounts, $difficulty);
        }

        // 2. Audio & Video -> Groq Whisper Transcription -> Text Quiz Generator
        if (
            in_array($ext, ['mp3', 'wav', 'm4a', 'ogg', 'flac', 'mp4', 'webm', 'mpeg', 'mpga', 'mov', 'avi', 'mkv', 'aac', 'wma'], true)
            || str_starts_with($mime, 'audio/')
            || str_starts_with($mime, 'video/')
        ) {
            $transcript = $this->transcribeAudioOrVideo($filePath, $originalFilename);
            if (empty($transcript) || mb_strlen($transcript) < 15) {
                throw new Exception('No clear spoken words could be transcribed from the uploaded audio/video file.');
            }
            return $this->generateQuizFromText($transcript, $subject, $gradeLevel, $itemCount, $questionType, $cleanTypeCounts, $difficulty);
        }

        // 3. Any Document, Code, Spreadsheet, Archive, or General File
        $extractedText = $this->cachedFileText($filePath, $originalFilename);

        if (empty($extractedText) || mb_strlen($extractedText) < 15) {
            throw new Exception('The uploaded file contains no readable text or visual content. Please upload a file with readable lesson content.');
        }

        return $this->generateQuizFromText($extractedText, $subject, $gradeLevel, $itemCount, $questionType, $cleanTypeCounts, $difficulty);
    }

    public function generateQuizFromPdf(
        string $pdfFilePath,
        string $subject = 'Math',
        string $gradeLevel = 'Grade 3',
        int $itemCount = 5,
        string $questionType = 'multiple_choice'
    ): array {
        return $this->generateQuizFromFile($pdfFilePath, 'module.pdf', $subject, $gradeLevel, $itemCount, $questionType);
    }

    protected function encodeImageForGroqVision(string $imagePath, string $ext): string
    {
        $rawBytes = @file_get_contents($imagePath);
        if ($rawBytes === false) {
            throw new Exception('Unable to read the uploaded image file.');
        }

        // Convert non-standard formats (gif/bmp) or resize oversized images (> 3.2MB) via GD
        $needsConversion = !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || strlen($rawBytes) > 3300000;

        if ($needsConversion && function_exists('imagecreatefromstring')) {
            $srcImg = @imagecreatefromstring($rawBytes);
            if ($srcImg !== false) {
                $origW = imagesx($srcImg);
                $origH = imagesy($srcImg);
                $maxDim = 1600;

                if ($origW > $maxDim || $origH > $maxDim) {
                    $scale = min($maxDim / $origW, $maxDim / $origH);
                    $newW = max(1, (int) round($origW * $scale));
                    $newH = max(1, (int) round($origH * $scale));
                    $dstImg = imagecreatetruecolor($newW, $newH);
                    $white = imagecolorallocate($dstImg, 255, 255, 255);
                    imagefill($dstImg, 0, 0, $white);
                    imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
                    imagedestroy($srcImg);
                    $srcImg = $dstImg;
                }

                ob_start();
                imagejpeg($srcImg, null, 85);
                $jpegBytes = ob_get_clean();
                imagedestroy($srcImg);

                if (!empty($jpegBytes)) {
                    return 'data:image/jpeg;base64,' . base64_encode($jpegBytes);
                }
            }
        }

        $mimeType = match ($ext) {
            'png'   => 'image/png',
            'webp'  => 'image/webp',
            default => 'image/jpeg',
        };

        return 'data:' . $mimeType . ';base64,' . base64_encode($rawBytes);
    }

    protected function generateQuizFromImage(
        string $imagePath,
        string $ext,
        string $subject,
        string $gradeLevel,
        int $itemCount,
        string $questionType,
        array $typeCounts = [],
        string $difficulty = 'mixed'
    ): array {
        $base64Url = $this->encodeImageForGroqVision($imagePath, $ext);
        $prompt = $this->buildQuizPrompt('(Study the concepts, problems, and lessons shown in the attached picture as your reference)', $subject, $gradeLevel, $itemCount, $questionType, $typeCounts, $difficulty);

        $candidates = $this->getCandidateVisionModels(false);
        $lastError = 'No valid Groq vision model was available.';

        foreach ([false, true] as $refreshed) {
            if ($refreshed) {
                $candidates = $this->getCandidateVisionModels(true);
            }

            foreach ($candidates as $visionModel) {
                $response = $this->client()->timeout(60)->post($this->apiUrl, [
                    'model' => $visionModel,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role'    => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $prompt],
                                ['type' => 'image_url', 'image_url' => ['url' => $base64Url]],
                            ],
                        ],
                    ],
                    'temperature' => 0.2,
                ]);

                if ($response->successful()) {
                    $rawContent = $response->json('choices.0.message.content') ?? '{}';
                    return $this->parseQuizJsonResponse($rawContent, $itemCount);
                }

                $errorMsg = $response->json()['error']['message'] ?? $response->body();
                $lastError = "Groq Vision Error ({$response->status()}) [Model: {$visionModel}]: {$errorMsg}";
                Log::warning($lastError);

                // If not a model-not-found/decommissioned error, stop retrying
                if (!in_array($response->status(), [400, 404], true)) {
                    throw new Exception($lastError);
                }
            }
        }

        throw new Exception($lastError);
    }

    protected function generateQuizFromText(
        string $sourceText,
        string $subject,
        string $gradeLevel,
        int $itemCount,
        string $questionType,
        array $typeCounts = [],
        string $difficulty = 'mixed'
    ): array {
        $truncatedText = mb_substr($sourceText, 0, 12000);

        $systemPrompt = "You are an elementary school teacher creating a {$gradeLevel} {$subject} quiz. " .
            "Generate EXACTLY {$itemCount} standalone questions using the provided lesson material strictly as conceptual reference. " .
            "NEVER mention 'the document', 'the file', 'the text', 'the passage', 'the lesson', 'the image', 'the video', or 'the source material' in any question. " .
            "Adjust vocabulary, sentence structure, and complexity specifically for {$gradeLevel} students. " .
            "Return a valid JSON object containing an array of EXACTLY {$itemCount} question objects.";

        $userPrompt  = $this->buildQuizPrompt($truncatedText, $subject, $gradeLevel, $itemCount, $questionType, $typeCounts, $difficulty);
        $activeModel = $this->resolveModel();

        $response = $this->client()->timeout(50)->post($this->apiUrl, [
            'model' => $activeModel,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => 0.25,
        ]);

        if ($response->failed()) {
            $errorMsg = $response->json()['error']['message'] ?? $response->body();
            Log::error("Groq API Quiz Error ({$response->status()}) [Model: {$activeModel}]: {$errorMsg}");
            throw new Exception("Groq API Error ({$response->status()}): {$errorMsg}");
        }

        $rawContent = $response->json('choices.0.message.content') ?? '{}';
        return $this->parseQuizJsonResponse($rawContent, $itemCount);
    }

    protected function buildQuizPrompt(
        string $lessonContent,
        string $subject,
        string $gradeLevel,
        int $itemCount,
        string $questionType,
        array $typeCounts = [],
        string $difficulty = 'mixed'
    ): string {
        $diffInstruction = match (strtolower($difficulty)) {
            'easy'   => "All questions MUST have \"difficulty_level\": \"easy\".",
            'medium' => "All questions MUST have \"difficulty_level\": \"medium\".",
            'hard'   => "All questions MUST have \"difficulty_level\": \"hard\".",
            default  => "Distribute \"difficulty_level\" evenly across \"easy\", \"medium\", and \"hard\".",
        };

        $referenceRules = "PEDAGOGICAL & REFERENCE RULES:\n" .
            "- Target Audience: {$gradeLevel} elementary students studying {$subject}. Match reading level, vocabulary, and problem complexity to {$gradeLevel}.\n" .
            "- Use the Reference Material below ONLY to identify the topics, skills, rules, and examples to test.\n" .
            "- DO NOT refer to the source material in the questions (forbidden phrases: 'According to the text', 'Based on the document', 'In the file', 'From the passage', 'In the picture/video/lesson above'). Write natural, standalone quiz questions.\n\n";

        if (!empty($typeCounts)) {
            $breakdownLines = [];
            foreach ($typeCounts as $tName => $cnt) {
                $breakdownLines[] = "- EXACTLY {$cnt} question(s) of type \"{$tName}\"";
            }
            $breakdownText = implode("\n", $breakdownLines);

            return "Subject: {$subject}\n" .
                "Student Grade Level: {$gradeLevel}\n" .
                "Total Questions Required: {$itemCount}\n\n" .
                $referenceRules .
                "REQUIRED QUESTION TYPE BREAKDOWN:\n{$breakdownText}\n\n" .
                "Reference Material:\n{$lessonContent}\n\n" .
                "SCHEMA RULES PER QUESTION TYPE:\n" .
                "- \"multiple_choice\": \"options\" has 4 choices; \"correct_answer\" is the exact string of the 1 right choice; \"correct_answers\" is [\"exact right choice\"]; \"matching_pairs\" is [].\n" .
                "- \"multiple_select\": \"options\" has 4-5 choices with at least 2 right answers; \"correct_answers\" is an array of ALL right option strings; \"correct_answer\" is the first right choice; \"matching_pairs\" is [].\n" .
                "- \"true_false\": \"options\" is [\"True\", \"False\"]; \"correct_answer\" is \"True\" or \"False\"; \"correct_answers\" is [\"True\" or \"False\"]; \"matching_pairs\" is [].\n" .
                "- \"matching\": \"matching_pairs\" has 3-4 objects [{\"left\": \"Item A\", \"right\": \"Match A\"}]; \"options\" is []; \"correct_answer\" is \"\"; \"correct_answers\" is [].\n" .
                "- \"fill_blank\": \"question_text\" MUST contain ___ where each blank goes; \"correct_answers\" is an array of exact answer strings matching each ___ in order; \"options\" is []; \"matching_pairs\" is [].\n" .
                "- \"short_answer\": \"options\" is []; \"correct_answer\" is a concise expected phrase; \"correct_answers\" is [\"concise expected phrase\"]; \"matching_pairs\" is [].\n" .
                "- \"essay\": \"options\" is []; \"correct_answer\" is a short grading rubric; \"correct_answers\" is [\"short grading rubric\"]; \"matching_pairs\" is [].\n\n" .
                "CRITICAL REQUIREMENTS:\n" .
                "1. Generate EXACTLY {$itemCount} questions matching the exact counts per type above.\n" .
                "2. {$diffInstruction}\n\n" .
                "Return ONLY a valid JSON object matching this schema:\n" .
                "{\n" .
                "  \"questions\": [\n" .
                "    {\n" .
                "      \"question_text\": \"Question prompt here\",\n" .
                "      \"type\": \"multiple_choice\",\n" .
                "      \"options\": [\"Option 1\", \"Option 2\", \"Option 3\", \"Option 4\"],\n" .
                "      \"correct_answer\": \"Option 1\",\n" .
                "      \"correct_answers\": [\"Option 1\"],\n" .
                "      \"matching_pairs\": [],\n" .
                "      \"difficulty_level\": \"easy\"\n" .
                "    }\n" .
                "  ]\n" .
                "}";
        }

        $typeInstruction = match ($questionType) {
            'identification', 'short_answer' => "All {$itemCount} questions MUST be direct short answer questions with \"type\": \"short_answer\". Set \"options\" to []. \"correct_answer\" must be a short, clear phrase or single word.",
            default => "All {$itemCount} questions MUST be multiple-choice with \"type\": \"multiple_choice\". Populate \"options\" with exactly 4 choices. \"correct_answer\" MUST match one of the choices in \"options\" exactly."
        };

        return "Subject: {$subject}\n" .
            "Student Grade Level: {$gradeLevel}\n" .
            "Target Item Count: {$itemCount}\n" .
            "Question Format: {$questionType}\n\n" .
            $referenceRules .
            "Reference Material:\n{$lessonContent}\n\n" .
            "CRITICAL REQUIREMENTS:\n" .
            "1. Generate EXACTLY {$itemCount} questions. The 'questions' array MUST contain {$itemCount} elements.\n" .
            "2. {$typeInstruction}\n" .
            "3. {$diffInstruction}\n\n" .
            "Return ONLY a valid JSON object matching this exact schema (no markdown or extra commentary):\n" .
            "{\n" .
            "  \"questions\": [\n" .
            "    {\n" .
            "      \"question_text\": \"Question string here\",\n" .
            "      \"type\": \"{$questionType}\",\n" .
            "      \"options\": " . (in_array($questionType, ['identification', 'short_answer'], true) ? "[]" : "[\"Option 1\", \"Option 2\", \"Option 3\", \"Option 4\"]") . ",\n" .
            "      \"correct_answer\": \"Correct answer string\",\n" .
            "      \"correct_answers\": [\"Correct answer string\"],\n" .
            "      \"matching_pairs\": [],\n" .
            "      \"difficulty_level\": \"easy\"\n" .
            "    }\n" .
            "  ]\n" .
            "}";
    }

    protected function parseQuizJsonResponse(string $rawText, int $itemCount): array
    {
        $jsonText = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($rawText));
        $decoded  = json_decode($jsonText, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $start = strpos($jsonText, '{');
            $end   = strrpos($jsonText, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($jsonText, $start, $end - $start + 1), true);
            }
        }

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON returned by Groq AI: " . json_last_error_msg());
        }

        $questionsList = [];
        if (isset($decoded['questions']) && is_array($decoded['questions'])) {
            $questionsList = $decoded['questions'];
        } elseif (is_array($decoded) && isset($decoded[0]['question_text'])) {
            $questionsList = $decoded;
        }

        if (empty($questionsList)) {
            throw new Exception("AI response structure did not contain valid question objects.");
        }

        return array_slice($questionsList, 0, $itemCount);
    }

    public function analyzeStudentStruggles(array $wrongQuestionsData, ?string $studentName = null): string
    {
        if (empty($this->apiKey)) {
            throw new Exception("GROQ_API_KEY is missing in your .env file.");
        }

        if (empty($wrongQuestionsData)) {
            return "Great news! All questions were answered correctly. No learning gaps were detected.";
        }

        $activeModel = $this->resolveModel();
        $targetAudience = $studentName ? "for student '{$studentName}'" : "for the class";

        $prompt = "You are BrainBalance AI, a helpful elementary school teaching assistant.\n" .
                  "Review these questions that were answered INCORRECTLY {$targetAudience}:\n\n" .
                  json_encode($wrongQuestionsData, JSON_PRETTY_PRINT) . "\n\n" .
                  "Give a brief, plain-language summary for the teacher using ONLY these 3 short sections:\n\n" .
                  "**Topics Missed**\n" .
                  "• 1–2 short bullet points naming the exact concepts struggled with.\n\n" .
                  "**Why It Happened**\n" .
                  "• 1–2 short bullet points explaining the likely mistake in simple terms.\n\n" .
                  "**Next Steps**\n" .
                  "• 2 quick, practical classroom tips or practice ideas to help.\n\n" .
                  "STRICT FORMATTING RULES:\n" .
                  "- Keep the entire response under 130 words.\n" .
                  "- NEVER use tables, grids, pipes (|), or + and - border lines.\n" .
                  "- Use simple bullet points (•) and plain sentences only.";

        $response = $this->client()->timeout(25)->post($this->apiUrl, [
            'model' => $activeModel,
            'messages' => [
                [
                    'role'    => 'system',
                    'content' => 'You are BrainBalance AI. Write short, simple, encouraging teacher summaries using bullet points only. Never draw tables or ASCII grids.'
                ],
                [
                    'role'    => 'user',
                    'content' => $prompt
                ]
            ],
            'temperature' => 0.2,
        ]);

        if ($response->failed()) {
            $errorMsg = $response->json()['error']['message'] ?? $response->body();
            Log::error("Groq API Struggle Analysis Error ({$response->status()}): {$errorMsg}");
            throw new Exception("Groq API Error ({$response->status()}): {$errorMsg}");
        }

        $content = $response->json('choices.0.message.content') ?? "Could not generate diagnostic analysis.";
        $content = preg_replace('/^[+\-|=\s]{4,}$/m', '', $content);

        return trim($content);
    }
}