<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// สำรองฐานข้อมูล AOPOD ทุกวัน 02:00 น. (ดู / กู้คืนได้ที่แท็บสำรองข้อมูลในหน้า manage/settings)
Schedule::command('aopod:backup')->dailyAt('02:00')->name('aopod_database_backup');

// Heartbeat: เขียน timestamp ทุก 1 นาที เพื่อให้หน้า manage/settings ตรวจสอบได้ว่า
// cron บน Linux เรียก `php artisan schedule:run` อยู่จริง (ใช้ร่วมกับงานตามเวลาอื่น เช่น ระบบแจ้งเตือน)
Schedule::call(function () {
    @file_put_contents(storage_path('app/scheduler-heartbeat'), (string) time());
})->everyMinute()->name('aopod_scheduler_heartbeat');
