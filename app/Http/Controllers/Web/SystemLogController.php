<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

/**
 * ดู ดาวน์โหลด และล้างไฟล์ Laravel Log จากหน้าตั้งค่าระบบ (เฉพาะ auth:web + admin)
 */
class SystemLogController extends Controller
{
    private const MAX_TAIL_BYTES = 2097152; // 2 MB
    private const MAX_DOWNLOAD_BYTES = 10485760; // 10 MB
    private const MAX_DETAIL_CHARS = 6000;
    private const FILENAME_PATTERN = '/^[A-Za-z0-9_.\-]+\.log$/';

    private const THAI_MONTHS = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];

    public function index(Request $request)
    {
        $files = $this->listLogFiles();
        $requestedFile = (string) $request->query('file', 'laravel.log');
        $limit = max(50, min(1000, (int) $request->query('limit', 300)));

        $path = $this->resolveLogPath($requestedFile);
        if ($path === null && !empty($files)) {
            $requestedFile = $files[0]['filename'];
            $path = $this->resolveLogPath($requestedFile);
        }

        if ($path === null) {
            return response()->json([
                'success' => true,
                'files' => [],
                'current_file' => null,
                'file_size' => '0 B',
                'file_bytes' => 0,
                'file_modified_thai' => '-',
                'truncated_tail' => false,
                'counts' => $this->emptyCounts(),
                'entries' => [],
            ]);
        }

        $bytes = (int) @filesize($path);
        $mtime = @filemtime($path) ?: time();
        $tailData = $this->readTail($path, self::MAX_TAIL_BYTES);
        $entries = $this->parseEntries($tailData['content'], $limit);

        $counts = $this->emptyCounts();
        foreach ($entries as $entry) {
            $lvl = $entry['level'];
            if (isset($counts[$lvl])) {
                $counts[$lvl]++;
            } elseif (in_array($lvl, ['EMERGENCY', 'ALERT', 'CRITICAL'], true)) {
                $counts['ERROR']++;
            } else {
                $counts['OTHER']++;
            }
            if ($entry['is_bms']) {
                $counts['BMS']++;
            }
        }

        return response()->json([
            'success' => true,
            'files' => $files,
            'current_file' => basename($path),
            'file_size' => $this->formatBytes($bytes),
            'file_bytes' => $bytes,
            'file_modified_thai' => $this->formatThaiDateTime(Carbon::createFromTimestamp($mtime, config('app.timezone'))),
            'truncated_tail' => $tailData['truncated'],
            'counts' => $counts,
            'entries' => $entries,
        ]);
    }

    public function download(Request $request)
    {
        $requestedFile = (string) $request->query('file', 'laravel.log');
        $path = $this->resolveLogPath($requestedFile);
        abort_if($path === null, 404, 'ไม่พบไฟล์ Log ที่ระบุ');

        $tailData = $this->readTail($path, self::MAX_DOWNLOAD_BYTES);
        $sanitized = $this->redact($tailData['content']);
        if ($tailData['truncated']) {
            $sanitized = "[... ตัดส่วนต้นออก เหลือเฉพาะ 10 MB ล่าสุด ...]\n" . $sanitized;
        }

        $downloadName = pathinfo(basename($path), PATHINFO_FILENAME) . '_sanitized_' . date('Ymd_His') . '.log';

        return response($sanitized, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function clear(Request $request)
    {
        $requestedFile = (string) $request->input('file', 'laravel.log');
        $path = $this->resolveLogPath($requestedFile);
        abort_if($path === null, 404, 'ไม่พบไฟล์ Log ที่ระบุ');

        if (@file_put_contents($path, '', LOCK_EX) === false) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถล้างไฟล์ Log ได้ กรุณาตรวจสอบสิทธิ์เขียนไฟล์ใน storage/logs',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'ล้างไฟล์ ' . basename($path) . ' เรียบร้อยแล้ว',
        ]);
    }

    private function emptyCounts(): array
    {
        return [
            'ERROR' => 0,
            'WARNING' => 0,
            'INFO' => 0,
            'DEBUG' => 0,
            'OTHER' => 0,
            'BMS' => 0,
        ];
    }

    private function logsDirectory(): string
    {
        return storage_path('logs');
    }

    private function resolveLogPath(string $filename): ?string
    {
        $filename = trim($filename);
        if ($filename === '' || !preg_match(self::FILENAME_PATTERN, $filename)) {
            return null;
        }

        $dirReal = realpath($this->logsDirectory());
        if ($dirReal === false) {
            return null;
        }

        $candidate = realpath($dirReal . DIRECTORY_SEPARATOR . $filename);
        if ($candidate === false || !is_file($candidate)) {
            return null;
        }

        $prefix = rtrim($dirReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($candidate, $prefix)) {
            return null;
        }

        return $candidate;
    }

    private function listLogFiles(): array
    {
        $dir = $this->logsDirectory();
        if (!File::isDirectory($dir)) {
            return [];
        }

        $list = [];
        foreach (File::files($dir) as $file) {
            $name = $file->getFilename();
            if (!preg_match(self::FILENAME_PATTERN, $name)) {
                continue;
            }
            $bytes = (int) $file->getSize();
            $mtime = Carbon::createFromTimestamp($file->getMTime(), config('app.timezone'));
            $list[] = [
                'filename' => $name,
                'bytes' => $bytes,
                'size' => $this->formatBytes($bytes),
                'modified_sort' => $mtime->format('Y-m-d H:i:s'),
                'modified_thai' => $this->formatThaiDateTime($mtime),
            ];
        }

        usort($list, fn ($a, $b) => [$b['modified_sort'], $a['filename']] <=> [$a['modified_sort'], $b['filename']]);

        return $list;
    }

    private function readTail(string $path, int $maxBytes): array
    {
        $size = (int) @filesize($path);
        if ($size <= 0) {
            return ['content' => '', 'truncated' => false];
        }

        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return ['content' => '', 'truncated' => false];
        }

        $truncated = false;
        if ($size > $maxBytes) {
            $truncated = true;
            fseek($fh, -$maxBytes, SEEK_END);
            // ทิ้งบรรทัดแรกที่อาจถูกตัดกลางคัน
            fgets($fh);
        }

        $content = stream_get_contents($fh) ?: '';
        fclose($fh);

        // แก้ byte UTF-8 ที่ไม่สมบูรณ์ถ้ามี
        if (function_exists('mb_convert_encoding')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
        }

        return ['content' => $content, 'truncated' => $truncated];
    }

    private function parseEntries(string $content, int $limit): array
    {
        if (trim($content) === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $entries = [];
        $current = null;
        $headerRegex = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}[^\]]*)\]\s+([A-Za-z0-9_.\-]+)\.([A-Z]+):\s*(.*)$/';

        foreach ($lines as $line) {
            if (preg_match($headerRegex, $line, $m)) {
                if ($current !== null) {
                    $entries[] = $this->finalizeEntry($current);
                }
                $current = [
                    'raw_ts' => $m[1],
                    'env' => $m[2],
                    'level' => $m[3],
                    'message' => $m[4],
                    'extra' => [],
                ];
            } elseif ($current !== null) {
                $current['extra'][] = $line;
            }
        }

        if ($current !== null) {
            $entries[] = $this->finalizeEntry($current);
        }

        // เอาเฉพาะล่าสุดก่อน
        $entries = array_reverse($entries);

        if (count($entries) > $limit) {
            $entries = array_slice($entries, 0, $limit);
        }

        return $entries;
    }

    private function finalizeEntry(array $entry): array
    {
        $tsSort = substr(str_replace('T', ' ', $entry['raw_ts']), 0, 19);
        try {
            $dt = Carbon::createFromFormat('Y-m-d H:i:s', $tsSort, config('app.timezone'));
            $tsThai = $this->formatThaiDateTime($dt);
        } catch (\Throwable $e) {
            $tsThai = $entry['raw_ts'];
        }

        $message = $this->redact(trim($entry['message']));
        $fullRaw = $entry['message'];
        if (!empty($entry['extra'])) {
            $fullRaw .= "\n" . implode("\n", $entry['extra']);
        }
        $detail = $this->redact(trim($fullRaw));
        if (mb_strlen($detail) > self::MAX_DETAIL_CHARS) {
            $detail = mb_substr($detail, 0, self::MAX_DETAIL_CHARS) . "\n... [ตัดข้อความส่วนที่เกิน]";
        }

        $haystack = $message . ' ' . mb_substr($detail, 0, 800);
        $isBms = (bool) preg_match('/\b(BMS|HOSxP|PasteJSON|bms-session-id|A-EMR|aemr)\b/i', $haystack);

        return [
            'timestamp_sort' => $tsSort,
            'timestamp_thai' => $tsThai,
            'env' => $entry['env'],
            'level' => strtoupper($entry['level']),
            'message' => mb_strlen($message) > 260 ? (mb_substr($message, 0, 260) . '…') : $message,
            'detail' => $detail,
            'is_bms' => $isBms,
            'has_more' => mb_strlen($detail) > 260 || str_contains($detail, "\n"),
        ];
    }

    private function redact(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // ซ่อน Bearer Token / Authorization header
        $text = preg_replace('/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i', '$1[REDACTED]', $text) ?? $text;
        $text = preg_replace('/(Authorization["\']?\s*[:=]\s*["\']?)[^\s,"\'\]]+/i', '$1[REDACTED]', $text) ?? $text;

        // ซ่อนค่า secret/password/token ใน JSON หรือ query string
        $text = preg_replace('/("(?:password|secret|client_secret|secret_key|api_key|access_token|refresh_token|token|bms_session_code)"\s*:\s*")[^"]*(")/i', '$1[REDACTED]$2', $text) ?? $text;
        $text = preg_replace('/\b(password|secret|client_secret|secret_key|api_key|access_token|refresh_token|token)=([^&\s"\']+)/i', '$1=[REDACTED]', $text) ?? $text;

        // Mask bms-session-id ให้เหลือเฉพาะ 4 ตัวท้ายเพื่อใช้อ้างอิง
        $text = preg_replace_callback('/(bms[-_]session[-_]id[=:\s]+)([A-Za-z0-9\-]{8,})/i', function ($m) {
            return $m[1] . '****' . substr($m[2], -4);
        }, $text) ?? $text;

        return $text;
    }

    private function formatThaiDateTime(Carbon $dt): string
    {
        $thaiYear = $dt->year + 543;
        $thaiMonth = self::THAI_MONTHS[$dt->month] ?? '';
        return sprintf('%d %s %d %s', $dt->day, $thaiMonth, $thaiYear, $dt->format('H:i:s'));
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $units = ['KB', 'MB', 'GB'];
        $value = $bytes / 1024;
        foreach ($units as $unit) {
            if ($value < 1024) {
                return number_format($value, 1) . ' ' . $unit;
            }
            $value /= 1024;
        }
        return number_format($value, 1) . ' TB';
    }
}
