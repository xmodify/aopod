{{-- แท็บ Log ระบบ (ใช้ใน admin/settings) --}}
<div class="tab-pane fade" id="logs" role="tabpanel" aria-labelledby="logs-tab"
     data-index-url="{{ route('manage.logs.index') }}"
     data-download-url="{{ route('manage.logs.download') }}"
     data-clear-url="{{ route('manage.logs.clear') }}"
     data-csrf="{{ csrf_token() }}">

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div class="d-flex align-items-center gap-3">
            <div class="p-3 bg-primary bg-opacity-10 text-primary rounded-3 d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; flex-shrink: 0;">
                <i class="bi bi-journal-code fs-3"></i>
            </div>
            <div>
                <h5 class="mb-0 fw-bold text-dark">Log ระบบ (Laravel Log)</h5>
                <small class="text-secondary" id="sysLogMeta">กดเปิดแท็บเพื่อโหลดรายการล่าสุดจาก <code>storage/logs/</code> (ซ่อนค่า Token/Password ให้อัตโนมัติ)</small>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold" id="sysLogRefreshBtn">
                <i class="bi bi-arrow-clockwise me-1"></i> รีเฟรช
            </button>
            <a href="{{ route('manage.logs.download') }}" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold" id="sysLogDownloadBtn">
                <i class="bi bi-download me-1"></i> ดาวน์โหลด
            </a>
            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-semibold" id="sysLogClearBtn">
                <i class="bi bi-trash me-1"></i> ล้าง Log
            </button>
        </div>
    </div>

    {{-- แถบสรุปจำนวนและตัวกรอง --}}
    <div class="p-3 bg-light border rounded-4 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-bold text-secondary mb-1" for="sysLogFileSelect">ไฟล์ Log</label>
                <select class="form-select form-select-sm" id="sysLogFileSelect" style="border-radius: 10px;">
                    <option value="laravel.log">laravel.log</option>
                </select>
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-bold text-secondary mb-1" for="sysLogLimitSelect">จำนวนล่าสุด</label>
                <select class="form-select form-select-sm" id="sysLogLimitSelect" style="border-radius: 10px;">
                    <option value="100">100 รายการ</option>
                    <option value="300" selected>300 รายการ</option>
                    <option value="500">500 รายการ</option>
                    <option value="1000">1,000 รายการ</option>
                </select>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-bold text-secondary mb-1" for="sysLogLevelSelect">ระดับ (Level)</label>
                <select class="form-select form-select-sm" id="sysLogLevelSelect" style="border-radius: 10px;">
                    <option value="">ทั้งหมด</option>
                    <option value="ERROR">ERROR / CRITICAL</option>
                    <option value="WARNING">WARNING</option>
                    <option value="INFO">INFO</option>
                    <option value="DEBUG">DEBUG</option>
                    <option value="BMS">เฉพาะ BMS / HOSxP</option>
                </select>
            </div>
            <div class="col-md-4 col-sm-6">
                <label class="form-label small fw-bold text-secondary mb-1" for="sysLogSearchInput">ค้นหาข้อความ</label>
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" id="sysLogSearchInput" placeholder="เช่น BMS, cURL, PasteJSON" style="border-radius: 10px 0 0 10px;">
                    <button type="button" class="btn btn-outline-info fw-semibold" id="sysLogQuickBmsBtn" title="กรองเฉพาะรายการ BMS / HOSxP">BMS</button>
                    <button type="button" class="btn btn-outline-secondary" id="sysLogClearFilterBtn" title="ล้างตัวกรอง" style="border-radius: 0 10px 10px 0;">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-2 pt-2 border-top small" id="sysLogSummaryBadges">
            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-2">ERROR: <span id="sysLogCountError">0</span></span>
            <span class="badge bg-warning bg-opacity-10 text-dark border border-warning border-opacity-25 rounded-pill px-2">WARNING: <span id="sysLogCountWarning">0</span></span>
            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 rounded-pill px-2">INFO: <span id="sysLogCountInfo">0</span></span>
            <span class="badge bg-info bg-opacity-10 text-dark border border-info border-opacity-25 rounded-pill px-2">BMS/HOSxP: <span id="sysLogCountBms">0</span></span>
            <span class="text-muted ms-auto d-none" id="sysLogTruncatedNote">
                <i class="bi bi-info-circle me-1"></i> ไฟล์ใหญ่เกิน 2 MB — แสดงเฉพาะช่วงท้ายล่าสุด
            </span>
        </div>
    </div>

    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2.5 border-bottom bg-light">
            <div class="fw-bold text-dark small">
                <i class="bi bi-list-ul me-1 text-primary"></i> รายการ Log (<span id="sysLogShowingCount">0</span> รายการ)
            </div>
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="sysLogExportExcel">
                <i class="bi bi-file-earmark-excel"></i> Excel
            </button>
        </div>

        <div class="table-responsive p-3">
            <table class="table table-hover align-middle mb-0" id="sysLogTable" style="width: 100%;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 170px;">วันเวลา</th>
                        <th style="width: 110px;">ระดับ</th>
                        <th style="width: 110px;">Env</th>
                        <th>ข้อความ</th>
                        <th class="text-end" style="width: 80px;">ดูเต็ม</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
