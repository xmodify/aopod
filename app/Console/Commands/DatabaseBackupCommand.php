<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'aopod:backup';

    protected $description = 'สำรองฐานข้อมูล AOPOD (.sql.gz) และลบไฟล์ที่เก่ากว่า 7 วัน';

    public function handle(DatabaseBackupService $backup): int
    {
        try {
            $result = $backup->create('auto');
            $deleted = $backup->prune();
            $this->info("สำรองสำเร็จ: {$result['filename']} ({$result['size']}, {$result['tables']} ตาราง, {$result['rows']} แถว) ลบไฟล์เก่า {$deleted} ไฟล์");
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('สำรองไม่สำเร็จ: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
