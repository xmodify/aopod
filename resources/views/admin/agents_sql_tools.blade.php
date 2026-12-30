{{-- รายการคำสั่ง SQL ทั้งหมดของระบบ + ส่งรันผ่าน Agent แบบตาราง Navicat --}}
<style>
.sql-catalog-cat-btn.active {
    background: #0f172a !important;
    color: #fff !important;
    border-color: #0f172a !important;
}
.navicat-sql-editor {
    background-color: #0f172a !important;
    color: #7dd3fc !important;
    font-family: 'Consolas', 'Monaco', 'Courier New', monospace !important;
    font-size: 0.84rem !important;
    line-height: 1.55 !important;
    border: 1px solid #334155 !important;
    border-radius: 10px !important;
    padding: 12px 14px !important;
    resize: vertical;
}
.navicat-grid-wrap {
    max-height: 54vh;
    overflow: auto;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: #ffffff;
}
.navicat-grid {
    font-family: 'Consolas', 'Inter', 'Noto Sans Thai', monospace;
    font-size: 0.8rem;
    border-collapse: separate;
    border-spacing: 0;
    width: max-content;
    min-width: 100%;
    margin-bottom: 0;
}
.navicat-grid thead th {
    position: sticky;
    top: 0;
    z-index: 3;
    background: #f1f5f9;
    color: #0f172a;
    border-bottom: 2px solid #cbd5e1;
    border-right: 1px solid #e2e8f0;
    padding: 7px 10px;
    white-space: nowrap;
    font-weight: 700;
    font-size: 0.78rem;
}
.navicat-grid thead th.navicat-rn-col,
.navicat-grid tbody td.navicat-rn-col {
    position: sticky;
    left: 0;
    z-index: 2;
    background: #f8fafc;
    color: #64748b;
    text-align: right;
    min-width: 44px;
    border-right: 2px solid #cbd5e1;
    user-select: none;
}
.navicat-grid thead th.navicat-rn-col {
    z-index: 4;
    background: #e2e8f0;
}
.navicat-grid tbody td {
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #f1f5f9;
    padding: 5px 10px;
    white-space: nowrap;
    max-width: 360px;
    overflow: hidden;
    text-overflow: ellipsis;
    vertical-align: middle;
}
.navicat-grid tbody tr:nth-child(even) td {
    background-color: #fafcff;
}
.navicat-grid tbody tr:hover td {
    background-color: #eff6ff !important;
}
.navicat-null {
    color: #94a3b8;
    font-style: italic;
    font-size: 0.74rem;
    background: #f1f5f9;
    padding: 1px 5px;
    border-radius: 4px;
}
.navicat-status-bar {
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-top: none;
    border-radius: 0 0 10px 10px;
    padding: 6px 12px;
    font-size: 0.78rem;
    color: #475569;
}
.sql-cat-row-mismatch {
    opacity: 0.68;
}
</style>

@php
    $totalCatalogCount = collect($sqlCatalog ?? [])->sum(fn($g) => count($g['items'] ?? []));
    $sqlDefaultEnd = now()->format('Y-m-d');
    $sqlDefaultStart = now()->subDays(6)->format('Y-m-d');
@endphp

<div class="col-12">
    <div class="glass-card bg-white p-4 rounded-4 border shadow-sm">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 pb-3 mb-3 border-bottom">
            <div>
                <h6 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2 flex-wrap">
                    <i class="fa-solid fa-list-ul text-success"></i>
                    <span>รายการคำสั่ง SQL ทั้งหมดสำหรับส่งให้ รพ. (Navicat) &amp; ทดสอบรันผ่าน Agent</span>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-2.5 py-1" style="font-size: 0.74rem;" id="sqlCatalogHeaderCount">
                        ทั้งหมด {{ $totalCatalogCount }} คำสั่ง
                    </span>
                </h6>
                <small class="text-secondary">
                    รวมคำสั่งส่วนกลาง 6 ชุด + <strong>ระยะเวลารอคอย OPD/ER (HOSxP V3 / XE4 / ER)</strong> + Master Data + OPOH — ดูอย่างเดียว (หากต้องแก้ไขให้ปรับในโค้ด Agent แล้วออกเวอร์ชันใหม่) พร้อมคัดลอกไปวางใน Navicat หรือส่งรันสดผ่าน Agent รพ. ได้ทันที
                </small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap flex-shrink-0">
                <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold" id="btnSqlOpenBlankRunner">
                    <i class="fa-solid fa-terminal me-1"></i> เปิด SQL Runner
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" id="btnSqlCopyAll">
                    <i class="fa-solid fa-copy me-1"></i> คัดลอกทุกคำสั่ง
                </button>
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" id="btnSqlDownloadAll" style="background: linear-gradient(135deg, #0d6efd 0%, #0b5ed7 100%); border: none;">
                    <i class="fa-solid fa-file-arrow-down me-1"></i> ดาวน์โหลด .sql
                </button>
            </div>
        </div>

        <!-- Parameter Bar -->
        <div class="p-3 rounded-3 bg-light border mb-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-lg-4">
                    <label class="form-label small fw-bold text-dark mb-1">
                        <i class="fa-solid fa-hospital text-success me-1"></i> โรงพยาบาลเป้าหมาย (ใช้แทน <code>@{{HOSPCODE}}</code> และส่งรันผ่าน Agent)
                    </label>
                    <select class="form-select form-select-sm fw-semibold bg-white" id="sqlParamHosp">
                        @foreach(($sqlContext['hospitals'] ?? []) as $h)
                            <option value="{{ $h['hospcode'] }}"
                                data-name="{{ $h['name'] }}"
                                data-bed="{{ $h['bed_qty'] }}"
                                data-ver="{{ strtoupper($h['hosxp_version']) }}"
                                data-online="{{ $h['is_online'] ? '1' : '0' }}"
                                data-agent-ver="{{ $h['agent_version'] ?? '' }}">
                                {{ $h['hospcode'] }} - {{ $h['name'] }}
                                @if($h['hosxp_version']) [{{ strtoupper($h['hosxp_version']) }}] @endif
                                @if($h['is_online']) ● ออนไลน์ {{ $h['agent_version'] ? '(v'.$h['agent_version'].')' : '' }} @else ○ ออฟไลน์ @endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <label class="form-label small fw-bold text-dark mb-1">
                        <i class="fa-solid fa-calendar-day text-primary me-1"></i> วันที่เริ่มต้น
                    </label>
                    <input type="text" class="form-control form-control-sm bg-white" id="sqlParamStart" value="{{ $sqlDefaultStart }}">
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <label class="form-label small fw-bold text-dark mb-1">
                        <i class="fa-solid fa-calendar-check text-primary me-1"></i> วันที่สิ้นสุด
                    </label>
                    <input type="text" class="form-control form-control-sm bg-white" id="sqlParamEnd" value="{{ $sqlDefaultEnd }}">
                </div>
                <div class="col-6 col-md-4 col-lg-1">
                    <label class="form-label small fw-bold text-dark mb-1" title="จำนวนเตียงสำหรับ IPD และ Bed Total">
                        เตียง
                    </label>
                    <input type="number" class="form-control form-control-sm bg-white text-center fw-bold" id="sqlParamBed" min="1" value="30">
                </div>
                <div class="col-6 col-md-12 col-lg-3">
                    <label class="form-label small fw-bold text-dark mb-1">สถานะ Agent รพ. ที่เลือก</label>
                    <div id="sqlParamHospStatus" class="form-control form-control-sm bg-white d-flex align-items-center justify-content-between gap-2 text-truncate">
                        <span class="text-muted small">-</span>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
                <div class="d-flex flex-wrap align-items-center gap-1.5" id="sqlCatalogCatFilter">
                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 sql-catalog-cat-btn active" data-cat="all" style="font-size: 0.76rem;">
                        ทั้งหมด (<span class="js-cat-count" data-cat="all">{{ $totalCatalogCount }}</span>)
                    </button>
                    @foreach(($sqlCatalog ?? []) as $group)
                        <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 sql-catalog-cat-btn" data-cat="{{ $group['key'] }}" style="font-size: 0.76rem;">
                            <i class="fa-solid {{ $group['icon'] }} me-1"></i> {{ $group['label'] }} (<span class="js-cat-count" data-cat="{{ $group['key'] }}">{{ count($group['items']) }}</span>)
                        </button>
                    @endforeach
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" class="form-control form-control-sm bg-white" id="sqlCatalogSearch" placeholder="ค้นหาคำสั่ง / ตาราง..." style="width: 210px;">
                    <button type="button" class="btn btn-success btn-sm rounded-pill px-3 text-nowrap" id="btnSqlCatalogExcel">
                        <i class="bi bi-file-earmark-excel"></i> Excel
                    </button>
                </div>
            </div>
        </div>

        <!-- Catalog Table -->
        <div class="table-responsive border rounded-3" style="max-height: 520px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0" id="sqlCatalogTable">
                <thead class="table-light sticky-top small text-secondary">
                    <tr>
                        <th class="js-sort-th text-center" data-sort-type="num" style="width: 56px;">#<i class="js-sort-icon fa-solid fa-sort"></i></th>
                        <th class="js-sort-th" style="width: 190px;">หมวดหมู่<i class="js-sort-icon fa-solid fa-sort"></i></th>
                        <th class="js-sort-th">ชื่อคำสั่ง / ตารางที่ใช้<i class="js-sort-icon fa-solid fa-sort"></i></th>
                        <th class="js-sort-th text-center" style="width: 96px;">รุ่น HOSxP<i class="js-sort-icon fa-solid fa-sort"></i></th>
                        <th class="text-center" style="width: 295px;">จัดการ (Navicat / Agent)</th>
                    </tr>
                </thead>
                <tbody id="sqlCatalogTbody"></tbody>
            </table>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-2 small text-secondary flex-wrap gap-2">
            <span id="sqlCatalogCountInfo">-</span>
            <span><i class="fa-solid fa-shield-halved text-success me-1"></i> การส่งรันผ่าน Agent รองรับเฉพาะคำสั่งอ่านข้อมูล (<code>SELECT</code>, <code>SHOW</code>, <code>WITH</code>, <code>EXPLAIN</code>, <code>DESCRIBE</code>) และจำกัดเวลา 30 วินาที</span>
        </div>
    </div>
</div>

<!-- Modal: Navicat-style SQL Runner & Result Grid -->
<div class="modal fade" id="sqlNavicatModal" tabindex="-1" aria-labelledby="sqlNavicatModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl" style="max-width: 96vw;">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-2 px-4 pt-3">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="p-2 rounded-3 bg-dark text-info fs-5 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
                        <i class="fa-solid fa-database"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="sqlNavicatModalTitle">SQL Runner (Navicat Mode)</h5>
                        <div class="small text-secondary" id="sqlNavicatModalSubtitle">-</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 pt-2 pb-3">
                <!-- Controls Bar -->
                <div class="d-flex flex-wrap align-items-end gap-2 p-2.5 px-3 bg-light border rounded-3 mb-2">
                    <div style="min-width: 240px; flex: 1 1 240px;">
                        <label class="form-label small fw-bold text-dark mb-0.5">โรงพยาบาลเป้าหมาย</label>
                        <select class="form-select form-select-sm bg-white fw-semibold" id="navicatHospSelect"></select>
                    </div>
                    <div style="width: 120px;">
                        <label class="form-label small fw-bold text-dark mb-0.5">จำกัดแถว</label>
                        <select class="form-select form-select-sm bg-white" id="navicatMaxRows">
                            <option value="100">100 แถว</option>
                            <option value="500" selected>500 แถว</option>
                            <option value="1000">1,000 แถว</option>
                            <option value="2000">2,000 แถว</option>
                        </select>
                    </div>
                    <div class="d-flex flex-wrap gap-1.5 ms-auto">
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="btnNavicatReapplyParams" title="นำพารามิเตอร์วันที่/เตียง/รหัส รพ. จากแถบด้านบนมาแทนที่ใหม่">
                            <i class="fa-solid fa-arrows-rotate me-1"></i> แทนค่าใหม่
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="btnNavicatCopySql">
                            <i class="fa-solid fa-copy me-1"></i> คัดลอก SQL
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3" id="btnNavicatDownloadSql">
                            <i class="fa-solid fa-file-arrow-down me-1"></i> .sql
                        </button>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3.5 fw-bold" id="btnNavicatRun">
                            <i class="fa-solid fa-play me-1"></i> รันบน Agent รพ. (Ctrl+Enter)
                        </button>
                    </div>
                </div>

                <!-- Note / Warning -->
                <div class="alert alert-info py-1.5 px-3 small mb-2 d-none" id="navicatNoteAlert"></div>
                <div class="alert alert-warning py-1.5 px-3 small mb-2 d-none" id="navicatOfflineAlert"></div>
                <div class="alert alert-danger py-2 px-3 small mb-2 d-none" id="navicatErrorAlert"></div>

                <!-- SQL Editor (collapsible) -->
                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-bold text-secondary">
                            <i class="fa-solid fa-code me-1"></i> คำสั่ง SQL (พร้อมวางใน Navicat ทันที — ปรับแก้ชั่วคราวเพื่อทดสอบได้ ไม่บันทึกทับระบบจริง)
                        </span>
                        <button type="button" class="btn btn-xs btn-link text-decoration-none p-0 small" id="btnNavicatToggleEditor">
                            <i class="fa-solid fa-chevron-up me-1"></i> ซ่อน/ย่อช่อง SQL
                        </button>
                    </div>
                    <div id="navicatEditorWrap">
                        <textarea id="navicatSqlTextarea" class="form-control navicat-sql-editor" rows="8" spellcheck="false" placeholder="SELECT * FROM ovst LIMIT 20"></textarea>
                    </div>
                </div>

                <!-- Result Toolbar -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 mt-2">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="fw-bold small text-dark"><i class="fa-solid fa-table text-success me-1"></i> ผลลัพธ์ (Results)</span>
                        <span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill px-2.5 py-1" id="navicatMetaRows">ยังไม่ได้รัน</span>
                        <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-2.5 py-1 d-none" id="navicatMetaTime"></span>
                        <span class="badge bg-warning text-dark rounded-pill px-2.5 py-1 d-none" id="navicatMetaTrunc"></span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <input type="search" class="form-control form-control-sm bg-white" id="navicatResultFilter" placeholder="กรองผลลัพธ์ในตาราง..." style="width: 220px;" disabled>
                        <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="btnNavicatExportExcel" disabled>
                            <i class="bi bi-file-earmark-excel"></i> Excel
                        </button>
                    </div>
                </div>

                <!-- Result Table Grid -->
                <div class="navicat-grid-wrap" id="navicatGridWrap">
                    <table class="table table-sm navicat-grid" id="navicatResultTable">
                        <thead id="navicatResultThead">
                            <tr><th class="navicat-rn-col">#</th><th>ผลลัพธ์</th></tr>
                        </thead>
                        <tbody id="navicatResultTbody">
                            <tr>
                                <td colspan="2" class="text-center text-muted py-5">
                                    <i class="fa-solid fa-table-cells fs-2 d-block opacity-25 mb-2"></i>
                                    กดปุ่ม <strong>"รันบน Agent รพ."</strong> เพื่อดึงผลลัพธ์จากฐานข้อมูล HOSxP ของโรงพยาบาลมาแสดงแบบ Navicat<br>
                                    <small class="text-secondary">หรือกด <strong>"คัดลอก SQL"</strong> เพื่อส่งให้เจ้าหน้าที่ รพ. ไปรันใน Navicat ได้ทันที</small>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="navicat-status-bar d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span id="navicatFooterStatus">พร้อมใช้งาน</span>
                    <span id="navicatFooterHosp">-</span>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function() {
    window.AOPOD_SQL_CATALOG = @json($sqlCatalog ?? []);
    window.AOPOD_SQL_CONTEXT = @json($sqlContext ?? []);

    const TH_MONTHS = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const PREVIEW_URL = @json(route('manage.agents.sql-preview'));
    const CSRF_TOKEN = @json(csrf_token());

    let currentCat = 'all';
    let activeTemplateItem = null; // null = custom SQL
    let activeTemplateResolvedSql = null; // SQL ที่สร้างจาก template ล่าสุด (ใช้เช็คว่ามีการแก้ไขเองหรือไม่)
    let lastResultData = null;     // { columns, rows, row_count, truncated, elapsed_ms, hospcode, hospitalName }
    let startPicker = null;
    let endPicker = null;

    function getFlatItems() {
        const list = [];
        let idx = 1;
        (window.AOPOD_SQL_CATALOG || []).forEach(group => {
            (group.items || []).forEach(item => {
                list.push(Object.assign({}, item, {
                    _idx: idx++,
                    _groupLabel: group.label,
                    _groupIcon: group.icon,
                    _groupColor: group.color
                }));
            });
        });
        return list;
    }

    function escapeHtml(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatThaiDateIfIso(val) {
        if (val === null || val === undefined) return null;
        const s = String(val).trim();
        let m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (m) {
            const y = parseInt(m[1], 10);
            const mo = parseInt(m[2], 10);
            const d = parseInt(m[3], 10);
            if (mo >= 1 && mo <= 12 && d >= 1 && d <= 31 && y > 1900 && y < 2200) {
                return { display: `${d} ${TH_MONTHS[mo]} ${y + 543}`, iso: s };
            }
        }
        m = s.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2})(?::(\d{2}))?(?:\.\d+)?$/);
        if (m) {
            const y = parseInt(m[1], 10);
            const mo = parseInt(m[2], 10);
            const d = parseInt(m[3], 10);
            if (mo >= 1 && mo <= 12 && d >= 1 && d <= 31 && y > 1900 && y < 2200) {
                return { display: `${d} ${TH_MONTHS[mo]} ${y + 543} ${m[4]}`, iso: `${m[1]}-${m[2]}-${m[3]} ${m[4]}:${m[5] || '00'}` };
            }
        }
        return null;
    }

    function getSelectedHospital(selectEl) {
        const hcode = (selectEl ? selectEl.value : ($('#sqlParamHosp').val() || '')) || '';
        const list = window.AOPOD_SQL_CONTEXT.hospitals || [];
        return list.find(h => h.hospcode === hcode) || list[0] || { hospcode: '10703', name: 'โรงพยาบาล', bed_qty: 30, hosxp_version: '', is_online: false };
    }

    function getParamDates() {
        const s = (startPicker && startPicker.selectedDates && startPicker.selectedDates[0])
            ? formatIsoLocal(startPicker.selectedDates[0])
            : ($('#sqlParamStart').val() || '{{ $sqlDefaultStart }}');
        const e = (endPicker && endPicker.selectedDates && endPicker.selectedDates[0])
            ? formatIsoLocal(endPicker.selectedDates[0])
            : ($('#sqlParamEnd').val() || '{{ $sqlDefaultEnd }}');
        return { startDate: s, endDate: e };
    }

    function formatIsoLocal(d) {
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function quoteSqlList(arr, fallback) {
        if (!Array.isArray(arr) || arr.length === 0) return fallback;
        return arr.map(v => `'${String(v).replace(/'/g, "''")}'`).join(', ');
    }

    // แทนที่ ? เฉพาะที่อยู่นอกเครื่องหมายคำพูดและคอมเมนต์
    function replaceQuestionParams(sql, paramMode, startDate, endDate, bedQty) {
        if (paramMode === 'none') return sql;
        let out = '';
        let i = 0;
        const n = sql.length;
        let qIdx = 0;
        const getVal = () => {
            if (paramMode === 'single_bed') {
                return String(bedQty);
            }
            if (paramMode === 'bed_then_date_pair') {
                if (qIdx === 0) { qIdx++; return String(bedQty); }
                const val = ((qIdx - 1) % 2 === 0) ? `'${startDate}'` : `'${endDate}'`;
                qIdx++;
                return val;
            }
            const val = (qIdx % 2 === 0) ? `'${startDate}'` : `'${endDate}'`;
            qIdx++;
            return val;
        };

        while (i < n) {
            const c = sql[i];
            if (c === "'" || c === '"') {
                const quote = c;
                out += c; i++;
                while (i < n) {
                    if (sql[i] === '\\' && i + 1 < n) {
                        out += sql[i] + sql[i + 1]; i += 2; continue;
                    }
                    out += sql[i];
                    if (sql[i] === quote) {
                        if (i + 1 < n && sql[i + 1] === quote) {
                            out += sql[i + 1]; i += 2; continue;
                        }
                        i++; break;
                    }
                    i++;
                }
                continue;
            }
            if (c === '-' && i + 1 < n && sql[i + 1] === '-') {
                while (i < n && sql[i] !== '\n') { out += sql[i]; i++; }
                continue;
            }
            if (c === '#') {
                while (i < n && sql[i] !== '\n') { out += sql[i]; i++; }
                continue;
            }
            if (c === '/' && i + 1 < n && sql[i + 1] === '*') {
                out += '/*'; i += 2;
                while (i + 1 < n && !(sql[i] === '*' && sql[i + 1] === '/')) { out += sql[i]; i++; }
                if (i + 1 < n) { out += '*/'; i += 2; }
                continue;
            }
            if (c === '?') {
                out += getVal();
                i++;
                continue;
            }
            out += c;
            i++;
        }
        return out;
    }

    function resolveSql(rawSql, paramMode, hosp) {
        const ctx = window.AOPOD_SQL_CONTEXT || {};
        const h = hosp || getSelectedHospital();
        const dates = getParamDates();
        const bedQty = Math.max(1, parseInt($('#sqlParamBed').val(), 10) || h.bed_qty || 30);

        const ppList = quoteSqlList(ctx.pp_icd10_list, "'Z00', 'Z000', 'Z010'");
        const provList = quoteSqlList(ctx.province_hospcodes, "'10703'");
        const opohMatch = ctx.opoh_doctor_match || '1=0';
        const drugArr = (ctx.opoh_drug_icodes && ctx.opoh_drug_icodes[h.hospcode]) ? ctx.opoh_drug_icodes[h.hospcode] : [];
        const drugList = quoteSqlList(drugArr, "'__NO_MAPPING__'");

        const endYear = parseInt(String(dates.endDate || '').slice(0, 4), 10) || new Date().getFullYear();
        const yearTh = endYear < 2400 ? (endYear + 543) : endYear;

        let sql = String(rawSql || '');
        sql = sql
            .replaceAll('@{{PP_ICD10_LIST}}', ppList)
            .replaceAll('@{{HOSPCODE}}', h.hospcode)
            .replaceAll('@{{MAIN_HOSPCODE}}', h.hospcode)
            .replaceAll('@{{MAIN_SSS_HOSPCODE}}', ctx.main_sss_hospcode || '10703')
            .replaceAll('@{{PROVINCE_HOSPCODES}}', provList)
            .replaceAll('@{{OPOH_DOCTOR_MATCH}}', opohMatch)
            .replaceAll('@{{OPOH_DRUG_ICODES}}', drugList)
            .replaceAll('@{{START_DATE}}', dates.startDate)
            .replaceAll('@{{END_DATE}}', dates.endDate)
            .replaceAll('@{{YEAR_TH}}', String(yearTh));

        sql = replaceQuestionParams(sql, paramMode || 'date_pairs', dates.startDate, dates.endDate, bedQty);
        return sql.trim();
    }

    function getEffectiveHosxpVersion(hosp) {
        const h = hosp || getSelectedHospital();
        const hv = String(h.hosxp_version || '').toUpperCase();
        return (hv === 'V3' || hv === 'XE4') ? hv : 'XE4';
    }

    function resolveItemMeta(item, hosp) {
        const hv = getEffectiveHosxpVersion(hosp);
        if (item.version === 'BY_HOSP') {
            const isV3 = hv === 'V3';
            return {
                sql: (isV3 ? item.sql_v3 : item.sql_xe4) || item.sql || '',
                desc: (isV3 ? item.desc_v3 : item.desc_xe4) || item.desc || '',
                tables: (isV3 ? item.tables_v3 : item.tables_xe4) || item.tables || '',
                verLabel: hv,
                isVersioned: true,
            };
        }
        return {
            sql: item.sql || '',
            desc: item.desc || '',
            tables: item.tables || '',
            verLabel: item.version === 'ALL' ? 'ทุกรุ่น' : item.version,
            isVersioned: false,
        };
    }

    function getLiveSqlForItem(item, hosp) {
        return resolveItemMeta(item, hosp).sql;
    }

    function updateCatPillCounts(hosp) {
        const hv = getEffectiveHosxpVersion(hosp);
        const applicable = getFlatItems().filter(item => !((item.version === 'V3' || item.version === 'XE4') && item.version !== hv));
        $('#sqlCatalogHeaderCount').text(`ทั้งหมด ${applicable.length} คำสั่ง (${hv})`);
        $('.js-cat-count').each(function() {
            const cat = $(this).data('cat');
            const cnt = cat === 'all' ? applicable.length : applicable.filter(x => x.category === cat).length;
            $(this).text(cnt);
        });
    }

    function compareVersion(a, b) {
        const pa = String(a || '').split('.').map(x => parseInt(x, 10) || 0);
        const pb = String(b || '').split('.').map(x => parseInt(x, 10) || 0);
        for (let i = 0; i < Math.max(pa.length, pb.length); i++) {
            const da = pa[i] || 0, db = pb[i] || 0;
            if (da !== db) return da - db;
        }
        return 0;
    }

    function updateHospStatusBadge() {
        const h = getSelectedHospital();
        $('#sqlParamBed').val(h.bed_qty || 30);
        const verTag = h.hosxp_version ? `<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">HOSxP ${escapeHtml(h.hosxp_version.toUpperCase())}</span>` : `<span class="badge bg-secondary bg-opacity-10 text-secondary">ยังไม่ระบุรุ่น</span>`;
        if (h.is_online) {
            const av = h.agent_version ? `v${escapeHtml(h.agent_version)}` : '';
            const needUp = h.agent_version && compareVersion(h.agent_version, '1.1.18') < 0;
            $('#sqlParamHospStatus').html(`
                <span class="badge bg-success bg-opacity-10 text-success"><i class="fa-solid fa-circle" style="font-size:.5rem"></i> ออนไลน์ ${av}</span>
                <span class="d-flex align-items-center gap-1">${verTag}${needUp ? '<span class="badge bg-warning text-dark" title="ต้องอัปเดตเป็น v1.1.18 เพื่อรัน SQL ผ่าน Agent">รุ่นเก่า</span>' : ''}</span>
            `);
        } else {
            $('#sqlParamHospStatus').html(`
                <span class="badge bg-secondary bg-opacity-10 text-secondary"><i class="fa-solid fa-circle text-muted" style="font-size:.5rem"></i> ออฟไลน์</span>
                ${verTag}
            `);
        }
    }

    function getFilteredItems() {
        const q = ($('#sqlCatalogSearch').val() || '').trim().toLowerCase();
        const h = getSelectedHospital();
        const hv = getEffectiveHosxpVersion(h);
        return getFlatItems().filter(item => {
            if (currentCat !== 'all' && item.category !== currentCat) return false;
            if ((item.version === 'V3' || item.version === 'XE4') && item.version !== hv) return false;
            if (q) {
                const meta = resolveItemMeta(item, h);
                const hay = `${item.title} ${meta.desc} ${meta.tables} ${item._groupLabel} ${meta.verLabel}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }

    function renderCatalogTable() {
        const h = getSelectedHospital();
        const hv = getEffectiveHosxpVersion(h);
        updateCatPillCounts(h);
        const items = getFilteredItems();
        const tbody = $('#sqlCatalogTbody');
        if (items.length === 0) {
            tbody.html(`<tr><td colspan="5" class="text-center text-muted py-4"><i class="fa-solid fa-search me-1"></i> ไม่พบคำสั่งที่ตรงกับเงื่อนไขค้นหา</td></tr>`);
            $('#sqlCatalogCountInfo').text('แสดง 0 รายการ');
            return;
        }

        const rowsHtml = items.map((item, i) => {
            const meta = resolveItemMeta(item, h);
            const verBadge = meta.verLabel === 'V3'
                ? '<span class="badge bg-warning bg-opacity-25 text-dark rounded-pill px-2.5">V3</span>'
                : meta.verLabel === 'XE4'
                    ? '<span class="badge bg-info bg-opacity-25 text-info rounded-pill px-2.5">XE4</span>'
                    : '<span class="badge bg-success bg-opacity-10 text-success rounded-pill px-2.5">ทุกรุ่น</span>';
            const autoTag = meta.isVersioned
                ? `<div class="text-muted" style="font-size:.65rem;">สลับตาม รพ.</div>`
                : '';
            const noteHtml = item.note
                ? `<div class="text-primary mt-0.5" style="font-size: 0.72rem;"><i class="fa-solid fa-circle-info me-1"></i>${escapeHtml(item.note)}</div>`
                : '';

            return `
                <tr data-item-id="${escapeHtml(item.id)}">
                    <td class="text-center font-monospace text-muted small" data-sort-value="${i + 1}">${i + 1}</td>
                    <td>
                        <span class="badge bg-${escapeHtml(item._groupColor)} bg-opacity-10 text-${escapeHtml(item._groupColor)} border border-${escapeHtml(item._groupColor)} border-opacity-25 rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">
                            <i class="fa-solid ${escapeHtml(item._groupIcon)} me-1"></i>${escapeHtml(item._groupLabel)}
                        </span>
                    </td>
                    <td>
                        <div class="fw-bold text-dark small">${escapeHtml(item.title)}</div>
                        <div class="text-secondary" style="font-size: 0.75rem;">${escapeHtml(meta.desc)}</div>
                        <div class="text-muted font-monospace mt-0.5" style="font-size: 0.69rem;"><i class="fa-solid fa-table me-1"></i>${escapeHtml(meta.tables)}</div>
                        ${noteHtml}
                    </td>
                    <td class="text-center">
                        ${verBadge}
                        ${autoTag}
                    </td>
                    <td class="text-center">
                        <div class="d-inline-flex gap-1 flex-wrap justify-content-center">
                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 btn-sql-view" data-item-id="${escapeHtml(item.id)}" style="font-size: 0.74rem;" title="ดู SQL ที่แทนค่าแล้ว">
                                <i class="fa-solid fa-eye me-1"></i>ดู
                            </button>
                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2.5 py-1 btn-sql-copy-navicat" data-item-id="${escapeHtml(item.id)}" style="font-size: 0.74rem;" title="คัดลอก SQL พร้อมค่าจริงสำหรับวางใน Navicat">
                                <i class="fa-solid fa-copy me-1"></i>Navicat
                            </button>
                            <button type="button" class="btn btn-xs btn-success rounded-pill px-2.5 py-1 fw-semibold btn-sql-run-agent" data-item-id="${escapeHtml(item.id)}" style="font-size: 0.74rem;" title="ส่งคำสั่งนี้ไปรันที่ Agent รพ. และแสดงตารางผลลัพธ์">
                                <i class="fa-solid fa-play me-1"></i>รันผ่าน Agent
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        tbody.html(rowsHtml);
        $('#sqlCatalogCountInfo').text(`แสดง ${items.length} คำสั่ง (เลือก SQL ตามรุ่น HOSxP ${hv} ของ ${h.hospcode} - ${h.name})`);
    }

    function buildCombinedSql(items) {
        const h = getSelectedHospital();
        const dates = getParamDates();
        const header = [
            `-- =========================================================`,
            `-- AOPOD SQL Pack for Navicat`,
            `-- Hospital: ${h.hospcode} - ${h.name} (HOSxP: ${h.hosxp_version ? h.hosxp_version.toUpperCase() : 'ALL'})`,
            `-- Date Range: ${dates.startDate} to ${dates.endDate} | bedQty: ${$('#sqlParamBed').val() || h.bed_qty || 30}`,
            `-- Total Commands: ${items.length}`,
            `-- Generated: ${new Date().toISOString().slice(0, 19).replace('T', ' ')}`,
            `-- =========================================================`,
            ''
        ].join('\n');

        const blocks = items.map((item, i) => {
            const meta = resolveItemMeta(item, h);
            const resolved = resolveSql(meta.sql, item.param_mode, h);
            return [
                `-- ---------------------------------------------------------`,
                `-- [${i + 1}] ${item.title} (${item._groupLabel} | ${meta.verLabel})`,
                `-- Tables: ${meta.tables}`,
                item.note ? `-- Note: ${item.note}` : null,
                `-- ---------------------------------------------------------`,
                resolved + ';',
                ''
            ].filter(Boolean).join('\n');
        });
        return header + blocks.join('\n');
    }

    function downloadTextFile(filename, text) {
        const blob = new Blob([text], { type: 'text/sql;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    function syncNavicatHospDropdown() {
        const sel = $('#navicatHospSelect');
        const curMain = $('#sqlParamHosp').val();
        const html = (window.AOPOD_SQL_CONTEXT.hospitals || []).map(h => {
            const tag = h.is_online ? `● ออนไลน์${h.agent_version ? ' v' + h.agent_version : ''}` : '○ ออฟไลน์';
            const hv = h.hosxp_version ? ` [${h.hosxp_version.toUpperCase()}]` : '';
            return `<option value="${escapeHtml(h.hospcode)}" ${h.hospcode === curMain ? 'selected' : ''}>${escapeHtml(h.hospcode)} - ${escapeHtml(h.name)}${hv} (${tag})</option>`;
        }).join('');
        sel.html(html);
        updateNavicatHospWarning();
    }

    function updateNavicatHospWarning() {
        const h = getSelectedHospital(document.getElementById('navicatHospSelect'));
        const $warn = $('#navicatOfflineAlert');
        if (!h.is_online) {
            $warn.removeClass('d-none').html(`<i class="fa-solid fa-triangle-exclamation me-1"></i> Agent ของ <strong>${escapeHtml(h.name)} (${escapeHtml(h.hospcode)})</strong> ยังออฟไลน์อยู่ — คุณยังสามารถคัดลอก SQL หรือดาวน์โหลดไฟล์ <code>.sql</code> ไปรันที่ Navicat ได้`);
        } else if (h.agent_version && compareVersion(h.agent_version, '1.1.18') < 0) {
            $warn.removeClass('d-none').html(`<i class="fa-solid fa-code-branch me-1"></i> Agent ของ <strong>${escapeHtml(h.name)}</strong> เป็นเวอร์ชัน <code>v${escapeHtml(h.agent_version)}</code> (ต้องอัปเดตเป็น <code>v1.1.18</code> ขึ้นไปจึงจะรัน SQL จากหน้าเว็บได้)`);
        } else {
            $warn.addClass('d-none').empty();
        }
        $('#navicatFooterHosp').text(`${h.hospcode} - ${h.name}${h.hosxp_version ? ' [' + h.hosxp_version.toUpperCase() + ']' : ''}`);
    }

    function openNavicatModal(item, autoRun, customRawSql, customTitle, customParamMode) {
        activeTemplateItem = item || null;
        syncNavicatHospDropdown();
        const h = getSelectedHospital(document.getElementById('navicatHospSelect'));

        $('#navicatErrorAlert').addClass('d-none').empty();
        if (item) {
            const meta = resolveItemMeta(item, h);
            $('#sqlNavicatModalTitle').text(`${item.title} [${meta.verLabel}]`);
            $('#sqlNavicatModalSubtitle').text(`${item._groupLabel} • ตาราง: ${meta.tables}`);
            const sql = resolveSql(meta.sql, item.param_mode, h);
            activeTemplateResolvedSql = sql;
            $('#navicatSqlTextarea').val(sql);
            if (item.note) {
                $('#navicatNoteAlert').removeClass('d-none').html(`<i class="fa-solid fa-circle-info me-1"></i> ${escapeHtml(item.note)}`);
            } else {
                $('#navicatNoteAlert').addClass('d-none').empty();
            }
            $('#btnNavicatReapplyParams').prop('disabled', false);
        } else {
            activeTemplateResolvedSql = null;
            $('#sqlNavicatModalTitle').text('SQL Runner (Navicat Mode)');
            $('#sqlNavicatModalSubtitle').text('รันคำสั่ง SELECT / SHOW / WITH / EXPLAIN / DESCRIBE แบบอ่านอย่างเดียวผ่าน Agent รพ.');
            if (!$('#navicatSqlTextarea').val().trim()) {
                $('#navicatSqlTextarea').val("SELECT vstdate, COUNT(DISTINCT hn) AS hn_total, COUNT(vn) AS visit_total\nFROM ovst\nWHERE vstdate BETWEEN '" + getParamDates().startDate + "' AND '" + getParamDates().endDate + "'\nGROUP BY vstdate\nORDER BY vstdate");
            }
            $('#navicatNoteAlert').addClass('d-none').empty();
            $('#btnNavicatReapplyParams').prop('disabled', true);
        }

        // Reset previous results only when switching template
        if (!lastResultData || autoRun) {
            resetResultGrid();
        }

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('sqlNavicatModal'));
        modal.show();

        if (autoRun) {
            setTimeout(() => runNavicatQuery(), 150);
        }
    }

    function resetResultGrid() {
        lastResultData = null;
        $('#navicatResultThead').html('<tr><th class="navicat-rn-col">#</th><th>ผลลัพธ์</th></tr>');
        $('#navicatResultTbody').html('<tr><td colspan="2" class="text-center text-muted py-5"><i class="fa-solid fa-table-cells fs-2 d-block opacity-25 mb-2"></i>กดปุ่ม <strong>"รันบน Agent รพ."</strong> เพื่อดึงผลลัพธ์จาก HOSxP</td></tr>');
        $('#navicatMetaRows').text('ยังไม่ได้รัน');
        $('#navicatMetaTime').addClass('d-none');
        $('#navicatMetaTrunc').addClass('d-none');
        $('#navicatResultFilter').val('').prop('disabled', true);
        $('#btnNavicatExportExcel').prop('disabled', true);
        $('#navicatFooterStatus').text('พร้อมใช้งาน');
    }

    function renderNavicatResult(hospcode, hospitalName, data) {
        const cols = data.columns || [];
        const rows = data.rows || [];
        lastResultData = Object.assign({}, data, { hospcode, hospitalName });

        // Header (all sortable via universal js-sort-th!)
        const sampleColTypes = cols.map((_, ci) => {
            let numCount = 0, checked = 0;
            for (let ri = 0; ri < Math.min(rows.length, 30); ri++) {
                const v = rows[ri][ci];
                if (v === null || v === undefined || v === '') continue;
                checked++;
                if (typeof v === 'number' || /^-?\d+(\.\d+)?$/.test(String(v).trim())) numCount++;
            }
            return checked > 0 && numCount === checked ? 'num' : 'text';
        });

        const theadHtml = '<tr><th class="navicat-rn-col js-sort-th" data-sort-type="num">#<i class="js-sort-icon fa-solid fa-sort"></i></th>' +
            cols.map((col, ci) => {
                const tAttr = sampleColTypes[ci] === 'num' ? ' data-sort-type="num"' : '';
                return `<th class="js-sort-th"${tAttr}>${escapeHtml(col)}<i class="js-sort-icon fa-solid fa-sort"></i></th>`;
            }).join('') + '</tr>';
        $('#navicatResultThead').html(theadHtml);

        renderResultBody(rows, cols, sampleColTypes);

        $('#navicatMetaRows').text(`${rows.length.toLocaleString()} แถว`);
        $('#navicatMetaTime').removeClass('d-none').html(`<i class="fa-solid fa-bolt me-1"></i>${data.elapsed_ms ?? 0} ms`);
        if (data.truncated) {
            $('#navicatMetaTrunc').removeClass('d-none').text(`แสดงเฉพาะ ${data.max_rows || rows.length} แถวแรก (ยังมีข้อมูลต่อ)`);
        } else {
            $('#navicatMetaTrunc').addClass('d-none');
        }
        $('#navicatResultFilter').val('').prop('disabled', rows.length === 0);
        $('#btnNavicatExportExcel').prop('disabled', cols.length === 0);
        $('#navicatFooterStatus').text(`สำเร็จ • ${rows.length.toLocaleString()} แถว • ${cols.length} คอลัมน์ • ใช้เวลา ${data.elapsed_ms ?? 0} ms`);
    }

    function renderResultBody(rows, cols, colTypes) {
        if (!rows || rows.length === 0) {
            $('#navicatResultTbody').html(`<tr><td colspan="${Math.max(2, cols.length + 1)}" class="text-center text-muted py-4">คำสั่งทำงานสำเร็จ แต่ไม่พบข้อมูล (0 แถว)</td></tr>`);
            return;
        }
        const html = rows.map((row, ri) => {
            const tds = row.map((val, ci) => {
                if (val === null || val === undefined) {
                    return `<td data-sort-value=""><span class="navicat-null">NULL</span></td>`;
                }
                const thai = formatThaiDateIfIso(val);
                if (thai) {
                    return `<td data-sort-value="${escapeHtml(thai.iso)}" title="${escapeHtml(val)}">${escapeHtml(thai.display)}</td>`;
                }
                const str = String(val);
                const isNum = colTypes && colTypes[ci] === 'num';
                return `<td class="${isNum ? 'text-end' : ''}" data-sort-value="${escapeHtml(str)}" title="${escapeHtml(str)}">${escapeHtml(str)}</td>`;
            }).join('');
            return `<tr><td class="navicat-rn-col" data-sort-value="${ri + 1}">${ri + 1}</td>${tds}</tr>`;
        }).join('');
        $('#navicatResultTbody').html(html);
    }

    function runNavicatQuery() {
        const hcode = $('#navicatHospSelect').val();
        const sql = ($('#navicatSqlTextarea').val() || '').trim();
        const maxRows = parseInt($('#navicatMaxRows').val(), 10) || 500;
        if (!hcode) {
            Swal.fire('แจ้งเตือน', 'กรุณาเลือกโรงพยาบาลเป้าหมาย', 'warning');
            return;
        }
        if (!sql) {
            Swal.fire('แจ้งเตือน', 'กรุณาระบุคำสั่ง SQL', 'warning');
            return;
        }

        const $btn = $('#btnNavicatRun');
        $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin me-1"></i> กำลังส่งรัน...');
        $('#navicatErrorAlert').addClass('d-none').empty();
        $('#navicatFooterStatus').html('<i class="fa-solid fa-spinner fa-spin me-1"></i> กำลังรอผลลัพธ์จาก Agent โรงพยาบาล...');
        $('#navicatResultTbody').html('<tr><td colspan="2" class="text-center py-5 text-primary"><div class="spinner-border spinner-border-sm me-2"></div>กำลังส่งคำสั่งไปรันบนฐานข้อมูล HOSxP ของโรงพยาบาล...</td></tr>');

        const isUnmodifiedTemplate = Boolean(
            activeTemplateItem &&
            activeTemplateResolvedSql !== null &&
            sql === String(activeTemplateResolvedSql).trim()
        );
        const h = getSelectedHospital(document.getElementById('navicatHospSelect'));
        const dates = getParamDates();
        const bedQty = Math.max(1, parseInt($('#sqlParamBed').val(), 10) || h.bed_qty || 30);

        const payload = isUnmodifiedTemplate
            ? {
                _token: CSRF_TOKEN,
                hospcode: hcode,
                template_id: activeTemplateItem.id,
                start_date: dates.startDate,
                end_date: dates.endDate,
                bed_qty: bedQty,
                max_rows: maxRows
            }
            : {
                _token: CSRF_TOKEN,
                hospcode: hcode,
                sql: sql,
                max_rows: maxRows
            };

        $.ajax({
            url: PREVIEW_URL,
            method: 'POST',
            timeout: 55000,
            data: payload,
            success: function(res) {
                if (res.status === 'success' && res.result) {
                    renderNavicatResult(res.hospcode, res.hospital, res.result);
                } else {
                    showNavicatError(res.message || 'ไม่สามารถดึงผลลัพธ์ได้');
                }
            },
            error: function(xhr) {
                let msg = xhr.responseJSON?.message;
                if (!msg) {
                    if (xhr.status === 403) {
                        msg = 'ถูกบล็อกโดย Cloudflare/WAF (HTTP 403) เพราะมีการส่งคำสั่ง SQL แบบกำหนดเองผ่านโดเมน หากใช้คำสั่งมาตรฐานให้กด "แทนค่าใหม่" แล้วรันอีกครั้ง หรือกด "คัดลอก SQL" ไปรันใน Navicat';
                    } else if (xhr.statusText === 'timeout') {
                        msg = 'หมดเวลารอผลลัพธ์จาก Agent (Timeout)';
                    } else {
                        msg = 'เกิดข้อผิดพลาดในการรันคำสั่ง SQL';
                    }
                }
                showNavicatError(msg);
            },
            complete: function() {
                $btn.prop('disabled', false).html('<i class="fa-solid fa-play me-1"></i> รันบน Agent รพ. (Ctrl+Enter)');
            }
        });
    }

    function showNavicatError(msg) {
        $('#navicatErrorAlert').removeClass('d-none').html(`<i class="fa-solid fa-triangle-exclamation me-1"></i> ${escapeHtml(msg)}`);
        $('#navicatResultTbody').html(`<tr><td colspan="2" class="text-center text-danger py-4"><i class="fa-solid fa-circle-xmark me-1"></i> ${escapeHtml(msg)}</td></tr>`);
        $('#navicatFooterStatus').text('เกิดข้อผิดพลาด');
    }

    $(document).ready(function() {
        // Thai Buddhist Date Pickers (same helper used by agents.blade.php)
        if (typeof initThaiDatePicker === 'function') {
            startPicker = initThaiDatePicker('#sqlParamStart', { defaultDate: @json($sqlDefaultStart) });
            endPicker = initThaiDatePicker('#sqlParamEnd', { defaultDate: @json($sqlDefaultEnd) });
        }

        // Auto-select first online hospital if available
        const firstOnline = (window.AOPOD_SQL_CONTEXT.hospitals || []).find(h => h.is_online);
        if (firstOnline) {
            $('#sqlParamHosp').val(firstOnline.hospcode);
        }
        updateHospStatusBadge();
        renderCatalogTable();

        $('#sqlParamHosp').on('change', function() {
            updateHospStatusBadge();
            renderCatalogTable();
        });
        $('#sqlParamStart, #sqlParamEnd, #sqlParamBed').on('change input', function() {
            renderCatalogTable();
        });
        $('#sqlCatalogSearch').on('input', renderCatalogTable);

        $(document).on('click', '.sql-catalog-cat-btn', function() {
            $('.sql-catalog-cat-btn').removeClass('active');
            $(this).addClass('active');
            currentCat = $(this).data('cat');
            renderCatalogTable();
        });

        $(document).on('click', '.btn-sql-view', function() {
            const id = $(this).data('item-id');
            const item = getFlatItems().find(x => x.id === id);
            if (item) openNavicatModal(item, false);
        });

        $(document).on('click', '.btn-sql-copy-navicat', function() {
            const id = $(this).data('item-id');
            const item = getFlatItems().find(x => x.id === id);
            if (!item) return;
            const h = getSelectedHospital();
            const sql = resolveSql(getLiveSqlForItem(item, h), item.param_mode, h);
            navigator.clipboard.writeText(sql).then(() => {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: `คัดลอก "${item.title}" สำหรับ Navicat แล้ว`, showConfirmButton: false, timer: 2000 });
            });
        });

        $(document).on('click', '.btn-sql-run-agent', function() {
            const id = $(this).data('item-id');
            const item = getFlatItems().find(x => x.id === id);
            if (item) openNavicatModal(item, true);
        });

        $('#btnSqlOpenBlankRunner').on('click', () => openNavicatModal(null, false));

        $('#btnSqlCopyAll').on('click', function() {
            const items = getFilteredItems();
            if (items.length === 0) return;
            const text = buildCombinedSql(items);
            navigator.clipboard.writeText(text).then(() => {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: `คัดลอกรวม ${items.length} คำสั่งสำหรับ Navicat แล้ว`, showConfirmButton: false, timer: 2200 });
            });
        });

        $('#btnSqlDownloadAll').on('click', function() {
            const items = getFilteredItems();
            if (items.length === 0) return;
            const h = getSelectedHospital();
            const dates = getParamDates();
            const fname = `AOPOD_SQL_${h.hospcode}_${dates.startDate}_${dates.endDate}.sql`;
            downloadTextFile(fname, buildCombinedSql(items));
        });

        $('#btnSqlCatalogExcel').on('click', function() {
            if (typeof XLSX === 'undefined') { alert('กรุณารอไลบรารี XLSX โหลดสักครู่'); return; }
            const h = getSelectedHospital();
            const items = getFilteredItems();
            const aoa = [['#', 'หมวดหมู่', 'ชื่อคำสั่ง', 'รายละเอียด', 'ตารางที่ใช้', 'รุ่น HOSxP', 'SQL (พร้อมรันใน Navicat)']];
            items.forEach((item, i) => {
                const meta = resolveItemMeta(item, h);
                aoa.push([
                    i + 1,
                    item._groupLabel,
                    item.title,
                    meta.desc,
                    meta.tables,
                    meta.verLabel,
                    resolveSql(meta.sql, item.param_mode, h)
                ]);
            });
            const ws = XLSX.utils.aoa_to_sheet(aoa);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'AOPOD_SQL_Catalog');
            XLSX.writeFile(wb, `AOPOD_SQL_Catalog_${h.hospcode}_${new Date().toISOString().slice(0, 10)}.xlsx`);
        });

        // Navicat Modal interactions
        $('#navicatHospSelect').on('change', function() {
            updateNavicatHospWarning();
            if (activeTemplateItem) {
                const h = getSelectedHospital(document.getElementById('navicatHospSelect'));
                const meta = resolveItemMeta(activeTemplateItem, h);
                $('#sqlNavicatModalTitle').text(`${activeTemplateItem.title} [${meta.verLabel}]`);
                $('#sqlNavicatModalSubtitle').text(`${activeTemplateItem._groupLabel} • ตาราง: ${meta.tables}`);
                const resolvedSql = resolveSql(meta.sql, activeTemplateItem.param_mode, h);
                activeTemplateResolvedSql = resolvedSql;
                $('#navicatSqlTextarea').val(resolvedSql);
            }
        });

        $('#btnNavicatReapplyParams').on('click', function() {
            if (!activeTemplateItem) return;
            const h = getSelectedHospital(document.getElementById('navicatHospSelect'));
            const meta = resolveItemMeta(activeTemplateItem, h);
            const resolvedSql = resolveSql(meta.sql, activeTemplateItem.param_mode, h);
            activeTemplateResolvedSql = resolvedSql;
            $('#navicatSqlTextarea').val(resolvedSql);
            Swal.fire({ toast: true, position: 'top-end', icon: 'info', title: `แทนค่าพารามิเตอร์สำหรับ ${h.hospcode} (${meta.verLabel}) แล้ว`, showConfirmButton: false, timer: 1500 });
        });

        $('#btnNavicatCopySql').on('click', function() {
            const sql = $('#navicatSqlTextarea').val() || '';
            navigator.clipboard.writeText(sql).then(() => {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'คัดลอก SQL แล้ว', showConfirmButton: false, timer: 1500 });
            });
        });

        $('#btnNavicatDownloadSql').on('click', function() {
            const sql = ($('#navicatSqlTextarea').val() || '').trim();
            if (!sql) return;
            const h = getSelectedHospital(document.getElementById('navicatHospSelect'));
            const idPart = activeTemplateItem ? activeTemplateItem.id : 'custom_query';
            downloadTextFile(`${idPart}_${h.hospcode}.sql`, sql + ';\n');
        });

        $('#btnNavicatRun').on('click', runNavicatQuery);

        $('#navicatSqlTextarea').on('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                runNavicatQuery();
            }
        });

        $('#btnNavicatToggleEditor').on('click', function() {
            const $wrap = $('#navicatEditorWrap');
            $wrap.slideToggle(150, () => {
                const visible = $wrap.is(':visible');
                $(this).html(visible ? '<i class="fa-solid fa-chevron-up me-1"></i> ซ่อน/ย่อช่อง SQL' : '<i class="fa-solid fa-chevron-down me-1"></i> แสดงช่อง SQL');
            });
        });

        // Client-side filter inside result grid
        $('#navicatResultFilter').on('input', function() {
            const q = ($(this).val() || '').trim().toLowerCase();
            if (!lastResultData) return;
            let visibleCount = 0;
            $('#navicatResultTbody tr').each(function() {
                const text = ($(this).text() || '').toLowerCase();
                const show = !q || text.includes(q);
                $(this).toggle(show);
                if (show) visibleCount++;
            });
            $('#navicatMetaRows').text(q ? `${visibleCount.toLocaleString()} / ${lastResultData.rows.length.toLocaleString()} แถว` : `${lastResultData.rows.length.toLocaleString()} แถว`);
        });

        // Export Navicat result grid to Excel (.xlsx)
        $('#btnNavicatExportExcel').on('click', function() {
            if (typeof XLSX === 'undefined') { alert('กรุณารอไลบรารี XLSX โหลดสักครู่'); return; }
            if (!lastResultData || !lastResultData.columns) return;
            const aoa = [lastResultData.columns];
            lastResultData.rows.forEach(row => {
                aoa.push(row.map(v => {
                    if (v === null || v === undefined) return '';
                    const thai = formatThaiDateIfIso(v);
                    if (thai) return thai.display;
                    return v;
                }));
            });
            const ws = XLSX.utils.aoa_to_sheet(aoa);
            const wb = XLSX.utils.book_new();
            const sheetName = (activeTemplateItem ? activeTemplateItem.id : 'SQL_Result').slice(0, 31);
            XLSX.utils.book_append_sheet(wb, ws, sheetName);
            const stamp = new Date().toISOString().slice(0, 10);
            XLSX.writeFile(wb, `${sheetName}_${lastResultData.hospcode || 'hosp'}_${stamp}.xlsx`);
        });
    });
})();
</script>
@endpush
