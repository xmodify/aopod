{{-- แท็บสำรองและกู้คืนฐานข้อมูล (ใช้ใน admin/settings) : ฟอร์มอยู่ใน settings_backup_forms.blade.php --}}
@php
    $backupFiles = app(\App\Services\DatabaseBackupService::class)->files();
    $backupDbName = config('database.connections.' . config('database.default') . '.database');
@endphp
<div class="tab-pane fade" id="backup" role="tabpanel" aria-labelledby="backup-tab">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div class="d-flex align-items-center gap-3">
            <div class="p-3 bg-success bg-opacity-10 text-success rounded-3 d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; flex-shrink: 0;">
                <i class="bi bi-database-fill-gear fs-3"></i>
            </div>
            <div>
                <h5 class="mb-0 fw-bold text-dark">สำรองและกู้คืนฐานข้อมูล</h5>
                <small class="text-secondary">
                    ฐาน <b>{{ $backupDbName }}</b> · สำรองอัตโนมัติทุกวัน 02:00 น. (เมื่อเปิด Scheduler) · เก็บย้อนหลัง {{ \App\Services\DatabaseBackupService::RETENTION_DAYS }} วัน (ไฟล์ล่าสุดเก็บไว้เสมอ)
                </small>
            </div>
        </div>
        <button type="submit" form="backupCreateForm" class="btn btn-success rounded-pill px-4 py-2 fw-bold shadow-sm btn-backup-now">
            <i class="bi bi-plus-circle me-1"></i> สำรองข้อมูลทันที
        </button>
    </div>

    @if (session('backup_error'))
        <div class="alert alert-danger rounded-3 py-2.5">
            <i class="bi bi-exclamation-triangle-fill me-1"></i> {{ session('backup_error') }}
        </div>
    @endif

    <div class="alert alert-warning small rounded-3 mb-3">
        <i class="bi bi-shield-exclamation me-1"></i>
        ไฟล์สำรองมีข้อมูลผู้ใช้ รหัสผ่านที่เข้ารหัส และ Token ของระบบ กรุณาเก็บไว้ในที่ปลอดภัย
        และควรดาวน์โหลดสำรองไว้อีกเครื่องเป็นระยะ เพื่อป้องกันกรณีดิสก์เซิร์ฟเวอร์เสียหาย
    </div>

    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2.5 border-bottom bg-light">
            <div class="fw-bold text-dark small">
                <i class="bi bi-archive me-1 text-primary"></i> รายการไฟล์สำรอง ({{ count($backupFiles) }} ไฟล์)
            </div>
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="backupExportExcel">
                <i class="bi bi-file-earmark-excel"></i> Excel
            </button>
        </div>

        <div class="table-responsive p-3">
            <table class="table table-hover align-middle mb-0" id="backupTable" style="width: 100%;">
                <thead class="table-light">
                    <tr>
                        <th class="js-sort-th">ชื่อไฟล์</th>
                        <th class="text-end js-sort-th">ขนาด</th>
                        <th class="js-sort-th">วันที่สำรอง</th>
                        <th class="js-sort-th">อายุ</th>
                        <th class="text-end">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($backupFiles as $file)
                        <tr>
                            <td class="font-monospace small text-break">{{ $file['filename'] }}</td>
                            <td class="text-end text-nowrap" data-order="{{ $file['bytes'] }}" data-sort-value="{{ $file['bytes'] }}">{{ $file['size'] }}</td>
                            <td class="text-nowrap" data-order="{{ $file['created_sort'] }}" data-sort-value="{{ $file['created_sort'] }}">{{ $file['created_thai'] }}</td>
                            <td data-order="{{ $file['age_days'] }}" data-sort-value="{{ $file['age_days'] }}">
                                <span class="badge bg-light text-dark border">{{ $file['age'] }}</span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('manage.backup.download', $file['filename']) }}" class="btn btn-sm btn-outline-success" title="ดาวน์โหลด">
                                    <i class="bi bi-download"></i>
                                </a>
                                <button type="button"
                                    class="btn btn-sm btn-outline-primary btn-restore"
                                    data-bs-toggle="modal"
                                    data-bs-target="#restoreModal"
                                    data-filename="{{ $file['filename'] }}"
                                    data-action="{{ route('manage.backup.restore', $file['filename']) }}">
                                    <i class="bi bi-arrow-counterclockwise"></i> กู้คืน
                                </button>
                                <button type="button"
                                    class="btn btn-sm btn-outline-danger btn-delete-backup"
                                    title="ลบ"
                                    data-filename="{{ $file['filename'] }}"
                                    data-action="{{ route('manage.backup.destroy', $file['filename']) }}">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">ยังไม่มีไฟล์สำรอง กด "สำรองข้อมูลทันที" เพื่อสร้างไฟล์แรก</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
