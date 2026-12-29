<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;

/**
 * สำรองและกู้คืนฐานข้อมูล AOPOD เป็นไฟล์ .sql.gz ใน storage/app/backups
 * ทำด้วย PHP ล้วน จึงไม่ต้องพึ่ง mysqldump และใช้กับ MariaDB / MySQL ได้ทุกเวอร์ชัน
 * หนึ่งคำสั่ง SQL จบด้วย ";" ท้ายบรรทัดเสมอ (ค่าข้อมูลถูก escape ไม่มีการขึ้นบรรทัดใหม่)
 */
class DatabaseBackupService
{
    public const RETENTION_DAYS = 7;

    private const HEADER = '-- AOPOD DATABASE BACKUP';

    private const FOOTER = '-- AOPOD BACKUP END';

    /** ตารางชั่วคราวของระบบ: เก็บเฉพาะโครงสร้าง ไม่ลบของเดิมตอนกู้คืน (ผู้ใช้จะไม่หลุดจากระบบ) */
    private const STRUCTURE_ONLY = ['sessions', 'cache', 'cache_locks'];

    private const NAME_PATTERN = '/^backup_aopod_[A-Za-z0-9_\-]+\.sql\.gz$/';

    public function directory(): string
    {
        $dir = storage_path('app/backups');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0750, true);
        }
        return $dir;
    }

    /** คืน path ของไฟล์สำรองที่มีอยู่จริง หากชื่อไม่ถูกรูปแบบหรือไม่มีไฟล์คืน null */
    public function path(string $filename): ?string
    {
        if (!preg_match(self::NAME_PATTERN, $filename)) {
            return null;
        }
        $path = $this->directory() . DIRECTORY_SEPARATOR . $filename;
        return File::isFile($path) ? $path : null;
    }

    /** รายการไฟล์สำรอง (ใหม่สุดก่อน) */
    public function files(): array
    {
        $thaiMonths = [
            1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
            5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
            9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
        ];

        $list = [];
        foreach (File::files($this->directory()) as $file) {
            if (!preg_match(self::NAME_PATTERN, $file->getFilename())) {
                continue;
            }
            $created = Carbon::createFromTimestamp($file->getMTime(), config('app.timezone'));
            $days = (int) $created->copy()->startOfDay()->diffInDays(now()->startOfDay(), true);
            $bytes = (int) $file->getSize();
            $thaiYear = $created->year + 543;
            $thaiMonth = $thaiMonths[$created->month] ?? '';

            $list[] = [
                'filename' => $file->getFilename(),
                'bytes' => $bytes,
                'size' => $this->formatBytes($bytes),
                'created_at' => $created,
                'created_sort' => $created->format('Y-m-d H:i:s'),
                'created_thai' => sprintf('%d %s %d %s', $created->day, $thaiMonth, $thaiYear, $created->format('H:i')),
                'age_days' => $days,
                'age' => $days === 0 ? 'วันนี้' : "{$days} วันที่แล้ว",
            ];
        }
        usort($list, fn ($a, $b) => [$b['created_sort'], $b['filename']] <=> [$a['created_sort'], $a['filename']]);
        return $list;
    }

    /**
     * สร้างไฟล์สำรองฐานข้อมูล (.sql.gz)
     *
     * @param  string  $tag  คำต่อท้ายชื่อไฟล์ เช่น auto, manual, before_restore
     * @param  array|null  $only  สำรองเฉพาะตารางเหล่านี้ (null = ทุกตาราง)
     */
    public function create(string $tag = 'manual', ?array $only = null): array
    {
        @set_time_limit(600);
        @ini_set('memory_limit', '512M');

        $safeTag = preg_replace('/[^a-z_]/', '', $tag) ?: 'manual';
        $filename = sprintf('backup_aopod_%s_%s_%s.sql.gz', date('Y-m-d_His'), $safeTag, bin2hex(random_bytes(3)));
        $path = $this->directory() . DIRECTORY_SEPARATOR . $filename;
        $gz = gzopen($path, 'w6');
        if (!$gz) {
            throw new RuntimeException('สร้างไฟล์สำรองไม่ได้ (ตรวจสิทธิ์เขียนโฟลเดอร์ storage/app/backups)');
        }

        $pdo = DB::connection()->getPdo();
        $origBuffered = null;
        if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            try {
                $origBuffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
            } catch (\Throwable $ignored) {
            }
        }

        $write = function (string $text) use ($gz) {
            if (gzwrite($gz, $text) !== strlen($text)) {
                throw new RuntimeException('เขียนไฟล์สำรองไม่สำเร็จ (พื้นที่ดิสก์อาจเต็ม)');
            }
        };

        try {
            $pdo->exec('SET NAMES utf8mb4');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

            $tables = array_column(
                $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM),
                0
            );
            if ($only !== null) {
                $tables = array_values(array_intersect($tables, $only));
            }

            $write(self::HEADER . "\n-- " . date('Y-m-d H:i:s') . "\n");
            $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");

            $rows = 0;
            foreach ($tables as $table) {
                $quoted = '`' . str_replace('`', '``', $table) . '`';
                $ddl = $pdo->query("SHOW CREATE TABLE {$quoted}")->fetch(PDO::FETCH_NUM)[1];

                if (in_array($table, self::STRUCTURE_ONLY, true)) {
                    $write(preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $ddl) . ";\n");
                    continue;
                }

                $write("DROP TABLE IF EXISTS {$quoted};\n{$ddl};\n");

                // ใช้ unbuffered query เพื่อไม่ให้กิน RAM สูงเมื่อตารางข้อมูลมีจำนวนแถวมาก
                if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                }

                $data = $pdo->query("SELECT * FROM {$quoted}");
                $batch = [];
                $names = '';
                while ($row = $data->fetch(PDO::FETCH_ASSOC)) {
                    $rows++;
                    if ($names === '') {
                        $names = '`' . implode('`,`', array_map(fn ($c) => str_replace('`', '``', (string) $c), array_keys($row))) . '`';
                    }
                    $values = array_map(function ($v) use ($pdo) {
                        if ($v === null) {
                            return 'NULL';
                        }
                        $q = $pdo->quote((string) $v);
                        // ป้องกันอักขระขึ้นบรรทัดใหม่ดิบในคำสั่ง SQL เพื่อให้ restore อ่านทีละบรรทัดได้อย่างปลอดภัย
                        return str_replace(["\r", "\n"], ['\\r', '\\n'], $q);
                    }, array_values($row));
                    $batch[] = '(' . implode(',', $values) . ')';
                    if (count($batch) >= 200) {
                        $write("INSERT INTO {$quoted} ({$names}) VALUES " . implode(',', $batch) . ";\n");
                        $batch = [];
                    }
                }
                if ($batch) {
                    $write("INSERT INTO {$quoted} ({$names}) VALUES " . implode(',', $batch) . ";\n");
                }
                $data->closeCursor();

                if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $origBuffered ?? true);
                }
            }

            $write("SET FOREIGN_KEY_CHECKS=1;\n" . self::FOOTER . "\n");
            $pdo->exec('COMMIT');
            gzclose($gz);
        } catch (\Throwable $e) {
            if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
                try {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $origBuffered ?? true);
                } catch (\Throwable $ignored) {
                }
            }
            try {
                $pdo->exec('ROLLBACK');
            } catch (\Throwable $ignored) {
            }
            gzclose($gz);
            File::delete($path);
            Log::error('Database backup failed: ' . $e->getMessage());
            throw $e;
        }

        Log::info("Database backup created: {$filename}");

        return [
            'filename' => $filename,
            'size' => $this->formatBytes((int) filesize($path)),
            'tables' => count($tables),
            'rows' => $rows,
        ];
    }

    /** ลบไฟล์ที่เก่ากว่ากำหนด โดยเก็บไฟล์ล่าสุดไว้เสมอ */
    public function prune(int $days = self::RETENTION_DAYS): int
    {
        $cutoff = now()->subDays($days);
        $deleted = 0;
        foreach (array_slice($this->files(), 1) as $file) {
            if ($file['created_at']->lt($cutoff)) {
                $this->delete($file['filename']);
                $deleted++;
            }
        }
        return $deleted;
    }

    public function delete(string $filename): bool
    {
        $path = $this->path($filename);
        return $path !== null && File::delete($path);
    }

    /** ตรวจสอบว่าไฟล์เป็นของระบบ AOPOD และเขียนจบครบ (มี header/footer) */
    public function isComplete(string $path): bool
    {
        $gz = @gzopen($path, 'rb');
        if (!$gz) {
            return false;
        }
        $first = rtrim((string) gzgets($gz));
        $last = $first;
        while (($line = gzgets($gz)) !== false) {
            if (trim($line) !== '') {
                $last = rtrim($line);
            }
        }
        gzclose($gz);
        return $first === self::HEADER && $last === self::FOOTER;
    }

    /**
     * กู้คืนจากไฟล์สำรอง: ข้อมูลปัจจุบันของตารางในไฟล์จะถูกแทนที่ทั้งหมด
     * สำรองข้อมูลปัจจุบันไว้ก่อนเสมอ (before_restore) แล้วล้าง cache
     *
     * @param  bool  $safety  false ใช้เฉพาะกรณีทดสอบ
     */
    public function restore(string $filename, bool $safety = true): array
    {
        $path = $this->path($filename);
        if ($path === null) {
            throw new RuntimeException('ไม่พบไฟล์สำรอง');
        }
        if (!$this->isComplete($path)) {
            throw new RuntimeException('ไฟล์สำรองไม่สมบูรณ์หรือไม่ใช่ไฟล์ของระบบ AOPOD จึงไม่กู้คืน');
        }

        @set_time_limit(1200);
        @ignore_user_abort(true);
        @ini_set('memory_limit', '1024M');

        $before = $safety ? $this->create('before_restore')['filename'] : null;

        $pdo = DB::connection()->getPdo();
        $gz = gzopen($path, 'rb');
        $statement = '';
        try {
            while (($line = gzgets($gz)) !== false) {
                if ($statement === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                    continue;
                }
                $statement .= $line;
                if (str_ends_with(rtrim($line), ';')) {
                    $pdo->exec($statement);
                    $statement = '';
                }
            }
        } catch (\Throwable $e) {
            Log::error("Database restore failed ({$filename}): " . $e->getMessage());
            throw new RuntimeException('กู้คืนไม่สำเร็จ: ' . $e->getMessage() . ($before ? " — ข้อมูลก่อนกู้คืนอยู่ในไฟล์ {$before}" : ''));
        } finally {
            gzclose($gz);
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            } catch (\Throwable $ignored) {
            }
        }

        if ($safety) {
            try {
                Artisan::call('cache:clear');
            } catch (\Throwable $ignored) {
            }
        }

        Log::warning("Database restored from {$filename}" . ($before ? " (previous data saved as {$before})" : ''));

        return ['filename' => $filename, 'safety_backup' => $before];
    }

    public function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $pow = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;
        return round($bytes / (1024 ** $pow), 2) . ' ' . $units[$pow];
    }
}
