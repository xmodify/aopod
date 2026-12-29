<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// สำรองฐานข้อมูล AOPOD ทุกวัน 02:00 น. (ดู / กู้คืนได้ที่แท็บสำรองข้อมูลในหน้า manage/settings)
Schedule::command('aopod:backup')->dailyAt('02:00')->name('aopod_database_backup');
