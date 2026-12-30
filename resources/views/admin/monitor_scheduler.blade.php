{{-- แท็บตรวจสอบระบบ: สถานะ Laravel Scheduler + วิธีตั้ง cron (ใช้ใน admin/monitor) --}}
@php
    // ตรวจสอบสถานะ Laravel Scheduler ผ่าน heartbeat ที่เขียนทุก 1 นาที (ดู routes/console.php)
    $hbFile = storage_path('app/scheduler-heartbeat');
    $hbTs = is_file($hbFile) ? (int) trim((string) @file_get_contents($hbFile)) : 0;
    $hbAge = $hbTs > 0 ? max(0, time() - $hbTs) : null;
    $schedulerOk = $hbAge !== null && $hbAge <= 120; // ถือว่าทำงานปกติถ้า heartbeat ไม่เกิน 2 นาที
    $hbAgoText = $hbAge === null
        ? null
        : ($hbAge < 60 ? $hbAge . ' วินาทีที่แล้ว' : intdiv($hbAge, 60) . ' นาทีที่แล้ว');
    $hbLastText = $hbTs > 0 ? \Carbon\Carbon::createFromTimestamp($hbTs)->format('d/m/Y H:i:s') : null;
    $cronCommand = '* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1';
@endphp
<div class="tab-pane fade show active" id="scheduler" role="tabpanel" aria-labelledby="scheduler-tab">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div class="d-flex align-items-center gap-3">
            <div class="p-3 bg-primary bg-opacity-10 text-primary rounded-3 d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; flex-shrink: 0;">
                <i class="bi bi-clock-history fs-3"></i>
            </div>
            <div>
                <h5 class="mb-0 fw-bold text-dark">สถานะ Scheduler (งานตามเวลา)</h5>
                <small class="text-secondary">
                    ตรวจจากสัญญาณ heartbeat ที่ระบบเขียนทุก 1 นาที · เป็นหัวใจของการสำรองข้อมูล 02:00 น. และระบบแจ้งเตือนตามเวลา
                </small>
            </div>
        </div>
        <button type="button" class="btn btn-outline-primary rounded-pill px-4 py-2 fw-bold" onclick="window.location.reload()">
            <i class="bi bi-arrow-clockwise me-1"></i> รีเฟรชสถานะ
        </button>
    </div>

    {{-- สถานะ Laravel Scheduler (ตรวจจาก heartbeat ทุก 1 นาที) --}}
    <div class="border rounded-4 overflow-hidden mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2.5 {{ $schedulerOk ? 'bg-success bg-opacity-10' : 'bg-danger bg-opacity-10' }}">
            <div class="d-flex align-items-center gap-2">
                @if ($schedulerOk)
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <span class="fw-bold text-success">Scheduler ทำงานปกติ</span>
                    <span class="text-secondary small">· ตรวจสอบล่าสุด {{ $hbAgoText }} ({{ $hbLastText }})</span>
                @else
                    <i class="bi bi-exclamation-triangle-fill text-danger fs-5"></i>
                    <span class="fw-bold text-danger">Scheduler ยังไม่ทำงาน</span>
                    <span class="text-secondary small">
                        @if ($hbLastText) · สัญญาณล่าสุด {{ $hbAgoText }} ({{ $hbLastText }}) @else · ยังไม่เคยได้รับสัญญาณ @endif
                    </span>
                @endif
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#schedulerCronHelp">
                <i class="bi bi-terminal me-1"></i> วิธีตั้ง cron
            </button>
        </div>
        <div class="collapse {{ $schedulerOk ? '' : 'show' }}" id="schedulerCronHelp">
            <div class="p-3 small text-secondary border-top">
                <div class="mb-2">
                    Laravel Scheduler คือหัวใจของงานตามเวลา (สำรองข้อมูล 02:00 น. และระบบแจ้งเตือนอื่นในอนาคต)
                    แต่จะทำงานได้ต่อเมื่อ <b>cron บนเครื่อง Linux เรียก <code>schedule:run</code> ทุก 1 นาที</b>
                    หากยังไม่ตั้ง งานตามเวลาทั้งหมดจะไม่ทำงาน
                </div>
                <div class="fw-bold text-dark mb-1">ตั้งครั้งเดียวบนเซิร์ฟเวอร์ (รัน <code>crontab -e</code> แล้วเพิ่มบรรทัดนี้):</div>
                <div class="input-group">
                    <input type="text" class="form-control font-monospace small" id="schedulerCronCmd" readonly value="{{ $cronCommand }}" style="border-radius: 10px 0 0 10px;">
                    <button type="button" class="btn btn-outline-success px-3" id="btnCopyCron" title="คัดลอกคำสั่ง" style="border-radius: 0 10px 10px 0;">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>
                <div class="mt-2 text-muted">
                    <i class="bi bi-info-circle me-1"></i>
                    ปรับ path <code>{{ base_path() }}</code> ให้ตรงกับที่ติดตั้งจริงบนเซิร์ฟเวอร์ และใช้ path ของ <code>php</code> แบบเต็มได้หากจำเป็น
                    (เช่น <code>/usr/bin/php</code>) · ตั้งเสร็จรอ 1–2 นาที แล้วกดรีเฟรชสถานะ จะเปลี่ยนเป็นสีเขียว
                </div>
            </div>
        </div>
    </div>

    {{-- งานตามเวลาที่ลงทะเบียนไว้ --}}
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
        <div class="px-3 py-2.5 border-bottom bg-light fw-bold text-dark small">
            <i class="bi bi-list-task me-1 text-primary"></i> งานตามเวลาที่ลงทะเบียนในระบบ
        </div>
        <div class="table-responsive p-3">
            <table class="table table-hover align-middle mb-0" style="width: 100%;">
                <thead class="table-light">
                    <tr>
                        <th class="js-sort-th">งาน</th>
                        <th class="js-sort-th">รอบการทำงาน</th>
                        <th class="js-sort-th">รายละเอียด</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="fw-semibold text-dark">สำรองฐานข้อมูลอัตโนมัติ</td>
                        <td class="text-nowrap">ทุกวัน 02:00 น.</td>
                        <td class="text-secondary">สร้างไฟล์สำรองและลบไฟล์เก่าเกินกำหนด (ดูที่แท็บสำรองข้อมูล)</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-dark">Heartbeat ตรวจสอบ Scheduler</td>
                        <td class="text-nowrap">ทุก 1 นาที</td>
                        <td class="text-secondary">เขียนสัญญาณเพื่อให้หน้านี้ตรวจสอบว่า cron ทำงานอยู่จริง</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script>
    $(document).ready(function () {
        // คัดลอกคำสั่ง cron ของ Scheduler
        $('#btnCopyCron').on('click', function () {
            const val = $('#schedulerCronCmd').val();
            const done = () => Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'คัดลอกคำสั่ง cron แล้ว', showConfirmButton: false, timer: 1800 });
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(val).then(done);
            } else {
                const t = $('#schedulerCronCmd')[0];
                t.select(); document.execCommand('copy'); done();
            }
        });
    });
</script>
@endpush
