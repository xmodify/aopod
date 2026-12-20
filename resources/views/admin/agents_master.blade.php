{{-- หน้าต่างตรวจสอบข้อมูลพื้นฐาน (Master Data) รายโรงพยาบาล: drugitems (พร้อมจับคู่ยา OPOH), labitems, pttype, doctor --}}
<style>
.sortable-th {
    cursor: pointer;
    user-select: none;
    white-space: nowrap;
    transition: background-color 0.15s ease;
}
.sortable-th:hover {
    background-color: #e2e8f0 !important;
}
.sortable-th .sort-icon {
    font-size: 0.72rem;
    margin-left: 4px;
    opacity: 0.4;
}
.sortable-th.sort-asc .sort-icon,
.sortable-th.sort-desc .sort-icon {
    opacity: 1;
    color: #0d6efd;
}
</style>

<div class="modal fade" id="masterDataModal" tabindex="-1" aria-labelledby="masterDataModalTitle" aria-hidden="true"
     data-base-url="{{ url('/manage/master') }}"
     data-opoh-map-url="{{ route('manage.opoh-drugs.map') }}"
     data-token="{{ csrf_token() }}">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-2">
                <div>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="masterDataModalTitle">ข้อมูลพื้นฐาน (Master Data)</h5>
                    <div class="text-secondary small" id="masterDataModalSubtitle">-</div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-bold d-none btn-opoh-drug-setting" id="mdOpenOpohSettingBtn">
                        <i class="fa-solid fa-pills me-1"></i> ตั้งค่าบัญชียา OPOH
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body pt-2">
                <div class="alert alert-warning py-2 d-none" id="mdError" role="alert"></div>

                <!-- Summary KPI badges & Toolbar -->
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex flex-wrap gap-2" id="mdSummary"></div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <select class="form-select form-select-sm d-none" id="mdOpohFilter" style="width: 155px;" title="กรองตามสถานะจับคู่ยา OPOH">
                            <option value="ALL">OPOH: ทั้งหมด</option>
                            <option value="MAPPED">จับคู่ OPOH แล้ว</option>
                            <option value="UNMAPPED">ยังไม่จับคู่ OPOH</option>
                        </select>
                        <div class="form-check form-switch mb-0 small me-1">
                            <input class="form-check-input" type="checkbox" id="mdOnlyActive" checked>
                            <label class="form-check-label text-secondary fw-semibold" for="mdOnlyActive">เฉพาะ Active</label>
                        </div>
                        <input type="search" class="form-control form-control-sm" id="mdSearch" style="width: 240px;" placeholder="ค้นหา icode ชื่อยา TMT TMLT 24 หลัก...">
                        <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="mdExportExcel">
                            <i class="bi bi-file-earmark-excel"></i> Excel
                        </button>
                    </div>
                </div>

                <div class="table-responsive border rounded-3" style="max-height: 55vh;">
                    <table class="table table-sm table-hover align-middle mb-0" id="mdTable">
                        <thead class="table-light sticky-top" id="mdThead"></thead>
                        <tbody id="mdTbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 pt-2">
                <span class="small text-secondary me-auto" id="mdRowCount"></span>
                <span class="small text-danger fw-bold d-none me-2" id="mdDirtyBadge"></span>
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ปิด</button>
                <button type="button" class="btn btn-primary rounded-pill px-4 fw-bold d-none" id="mdSaveOpohMap" disabled>
                    <i class="fa-solid fa-floppy-disk me-1"></i> บันทึกการจับคู่ OPOH
                </button>
            </div>
        </div>
    </div>
</div>

{{-- หน้าต่างตั้งค่าบัญชียา OPOH กลางจังหวัด (2 แท็บ: ภาพรวม Matrix ทั้งจังหวัด + จับคู่ราย รพ./ทุก รพ. + ตรวจ GPU) --}}
<div class="modal fade" id="opohDrugSettingModal" tabindex="-1" aria-labelledby="opohDrugSettingTitle" aria-hidden="true"
     data-index-url="{{ route('manage.opoh-drugs.index') }}"
     data-store-url="{{ route('manage.opoh-drugs.store') }}"
     data-suggest-url="{{ route('manage.opoh-drugs.suggest') }}"
     data-hospital-drugs-url="{{ route('manage.opoh-drugs.hospital-drugs') }}"
     data-map-url="{{ route('manage.opoh-drugs.map') }}"
     data-token="{{ csrf_token() }}">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-2">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="opohDrugSettingTitle">
                            <i class="fa-solid fa-pills text-success me-1.5"></i> บัญชียา OPOH กลางจังหวัด &amp; จับคู่รายโรงพยาบาล
                        </h5>
                        <div class="text-secondary small">กำหนดบัญชียากลาง ดูภาพรวม Matrix ทุก รพ. ตรวจสอบความตรงกันของรหัส <code>GPU</code> และจับคู่ <code>icode</code> ได้ในหน้าเดียว</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body pt-1">
                <div class="alert alert-warning py-2 d-none" id="odError" role="alert"></div>

                <!-- 2 Tabs Navigation -->
                <ul class="nav nav-pills nav-fill gap-2 p-1 rounded-3 bg-light border mb-3" id="odTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-bold py-2 rounded-2" id="od-tab-matrix-btn" data-bs-toggle="pill" data-bs-target="#od-tab-matrix" type="button" role="tab">
                            <i class="fa-solid fa-table-cells me-1.5"></i> ภาพรวมทั้งจังหวัด (Matrix รายยา × ทุก รพ. &amp; ตรวจ GPU)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-bold py-2 rounded-2" id="od-tab-mapping-btn" data-bs-toggle="pill" data-bs-target="#od-tab-mapping" type="button" role="tab">
                            <i class="fa-solid fa-link me-1.5"></i> จับคู่รายการยา (เลือก รพ. / ดูทุก รพ.)
                            <span class="badge bg-warning text-dark ms-1 d-none" id="odTabMapDirtyBadge">0</span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- TAB 1: PROVINCIAL MATRIX OVERVIEW -->
                    <div class="tab-pane fade show active" id="od-tab-matrix" role="tabpanel">
                        <!-- ฟอร์มเพิ่มยา OPOH ใหม่ + ค้นหาจากคลังยาจังหวัด (แสดง รพ. ต้นทาง + GPU) -->
                        <div class="p-3 rounded-3 border bg-light bg-opacity-75 mb-3">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-lg-5 position-relative">
                                    <label class="form-label small fw-bold text-dark mb-1">
                                        ชื่อยา OPOH <span class="text-muted fw-normal">(พิมพ์ชื่อยา / icode / TMT / GPU เพื่อค้นจากคลังยา รพ.)</span>
                                    </label>
                                    <input type="text" class="form-control form-control-sm bg-white" id="odInputName" placeholder="เช่น Bisoprolol 5 mg tab, 1500123, 215620..." autocomplete="off">
                                    <div class="list-group position-absolute w-100 shadow d-none" id="odSuggestList" style="z-index: 1080; max-height: 260px; overflow-y: auto; top: 100%;"></div>
                                </div>
                                <div class="col-6 col-lg-2">
                                    <label class="form-label small fw-bold text-dark mb-1">รหัส GPU กลาง <span class="text-muted fw-normal">(ไม่บังคับ)</span></label>
                                    <input type="text" class="form-control form-control-sm bg-white font-monospace" id="odInputGpu" placeholder="เช่น 215620">
                                </div>
                                <div class="col-6 col-lg-3">
                                    <label class="form-label small fw-bold text-dark mb-1">สาขาเฉพาะทาง (ไม่บังคับ)</label>
                                    <select class="form-select form-select-sm bg-white" id="odInputSpclty">
                                        <option value="">-- ทุกสาขา / ไม่ระบุ --</option>
                                    </select>
                                </div>
                                <div class="col-12 col-lg-2">
                                    <button type="button" class="btn btn-primary btn-sm w-100 fw-bold rounded-pill py-1.5" id="odAddBtn">
                                        <i class="fa-solid fa-plus me-1"></i> เพิ่มยา OPOH
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                                <div class="form-check form-switch mb-0 small">
                                    <input class="form-check-input" type="checkbox" id="odAutoMapGpu" checked>
                                    <label class="form-check-label text-secondary fw-semibold" for="odAutoMapGpu">
                                        จับคู่อัตโนมัติให้ทุก รพ. ที่มีรหัส <code>GPU</code> ตรงกันทันทีเมื่อกดเพิ่ม
                                    </label>
                                </div>
                                <div class="small d-none" id="odSourceRefWrap">
                                    <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 rounded-pill px-2.5 py-1">
                                        <i class="fa-solid fa-hospital me-1"></i>
                                        <span id="odSourceRefText"></span>
                                        <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-info text-decoration-none" id="odClearSourceRef" title="ล้างข้อมูลอ้างอิง">&times;</button>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- แถบสรุปสถานะ GPU + ค้นหา + Excel -->
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="d-flex flex-wrap align-items-center gap-1.5" id="odSummaryChips"></div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <select class="form-select form-select-sm" id="odGpuFilter" style="width: 175px;">
                                    <option value="ALL">ตรวจ GPU: ทั้งหมด</option>
                                    <option value="match">🟢 GPU ตรงกัน</option>
                                    <option value="mismatch">🟡 GPU ไม่ตรงกัน</option>
                                    <option value="partial">⚠️ ขาด GPU บาง รพ.</option>
                                    <option value="no_gpu">⚪ ไม่มีรหัส GPU</option>
                                    <option value="unmapped">ยังไม่จับคู่ รพ.</option>
                                </select>
                                <input type="search" class="form-control form-control-sm" id="odSearch" style="width: 220px;" placeholder="ค้นหารหัส / ชื่อยา / GPU / รพ....">
                                <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="odExportExcel">
                                    <i class="bi bi-file-earmark-excel"></i> Excel
                                </button>
                            </div>
                        </div>

                        <div class="table-responsive border rounded-3" style="max-height: 50vh;">
                            <table class="table table-sm table-hover align-middle mb-0" id="odTable">
                                <thead class="table-light sticky-top" id="odThead"></thead>
                                <tbody id="odTbody"></tbody>
                            </table>
                        </div>
                        <div class="small text-muted mt-1.5">
                            <i class="fa-solid fa-circle-info text-info me-1"></i>
                            คลิกที่ช่องของแต่ละ รพ. เพื่อกระโดดไปจับคู่ยาของ รพ. นั้นทันที •
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">icode</span> = GPU ตรงกัน,
                            <span class="badge bg-warning bg-opacity-25 text-dark border border-warning">icode</span> = GPU ไม่ตรง,
                            <span class="badge bg-secondary bg-opacity-10 text-secondary border">icode</span> = ยังไม่มีรหัส GPU ใน HOSxP
                        </div>
                    </div>

                    <!-- TAB 2: HOSPITAL DRUG MAPPING (ALL OR SINGLE HOSPITAL) -->
                    <div class="tab-pane fade" id="od-tab-mapping" role="tabpanel">
                        <!-- แถบแจ้งเตือนเมื่อยังไม่มีบัญชียา OPOH กลาง -->
                        <div class="alert alert-info py-2 px-3 small d-none mb-2" id="odMapEmptyNotice">
                            <i class="fa-solid fa-lightbulb text-warning me-1.5"></i>
                            ยังไม่มีรายชื่อยากลางใน <strong>บัญชียา OPOH</strong> — สามารถกดปุ่ม
                            <span class="badge bg-success text-white">+ ตั้งเป็น OPOH</span>
                            ท้ายแถวยาที่ต้องการได้เลย (ระบบจะสร้างยากลางพร้อมจับคู่ รพ. อื่นที่ <code>GPU</code> ตรงกันให้อัตโนมัติ) หรือไปเพิ่มชื่อยาในแท็บภาพรวม
                        </div>
                        <!-- Banner แสดงเมื่อโฟกัสยา OPOH ตัวใดตัวหนึ่งจาก Tab 1 -->
                        <div class="alert alert-primary py-2 px-3 d-none d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2" id="odFocusBanner">
                            <div class="small">
                                <i class="fa-solid fa-crosshairs me-1"></i>
                                กำลังจับคู่ยา: <strong id="odFocusTitle"></strong>
                                <span class="ms-2 badge bg-white text-primary border font-monospace d-none" id="odFocusGpuBadge"></span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-warning btn-sm rounded-pill px-2.5 fw-bold d-none" id="odFocusAutoMapBtn">
                                    <i class="fa-solid fa-bolt me-1"></i> Auto-Map ตาม GPU
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-2.5" id="odFocusClearBtn">
                                    <i class="fa-solid fa-xmark me-1"></i> ดูรายการยาทั้งหมด
                                </button>
                            </div>
                        </div>

                        <!-- Filter bar: เลือก รพ. / สถานะ / ค้นหา / Excel -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <select class="form-select form-select-sm fw-semibold" id="odMapHosp" style="min-width: 210px;">
                                    <option value="ALL">-- ทุกโรงพยาบาล --</option>
                                </select>
                                <select class="form-select form-select-sm" id="odMapStatus" style="width: 195px;">
                                    <option value="ALL">สถานะ: ทั้งหมด</option>
                                    <option value="MAPPED">จับคู่ OPOH แล้ว</option>
                                    <option value="UNMAPPED">ยังไม่จับคู่ OPOH</option>
                                    <option value="FOCUS_DRUG">เฉพาะยาเป้าหมาย / GPU ตรง</option>
                                    <option value="GPU_MISMATCH">🟡 จับคู่แล้วแต่ GPU ไม่ตรง</option>
                                </select>
                                <input type="search" class="form-control form-control-sm" id="odMapSearch" style="width: 240px;" placeholder="ค้นหา icode ชื่อยา TMT GPU 24 หลัก...">
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="small text-secondary fw-semibold" id="odMapCountText"></span>
                                <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="odMapExportExcel">
                                    <i class="bi bi-file-earmark-excel"></i> Excel
                                </button>
                            </div>
                        </div>

                        <div class="table-responsive border rounded-3" style="max-height: 50vh;">
                            <table class="table table-sm table-hover align-middle mb-0" id="odMapTable">
                                <thead class="table-light sticky-top">
                                    <tr class="small text-secondary">
                                        <th class="sortable-th" data-map-sort="hosp_name" style="width: 145px;">โรงพยาบาล <i class="fa-solid fa-sort sort-icon"></i></th>
                                        <th class="sortable-th" data-map-sort="icode" style="width: 105px;">icode <i class="fa-solid fa-sort sort-icon"></i></th>
                                        <th class="sortable-th" data-map-sort="name">ชื่อยา / Generic Name <i class="fa-solid fa-sort sort-icon"></i></th>
                                        <th class="sortable-th" data-map-sort="strength" style="width: 140px;">ความแรง / หน่วย <i class="fa-solid fa-sort sort-icon"></i></th>
                                        <th class="sortable-th" data-map-sort="gpu_code" style="width: 135px;">GPU / TMT <i class="fa-solid fa-sort sort-icon"></i></th>
                                        <th class="sortable-th text-center" data-map-sort="gpu_check" style="width: 115px;">ตรวจ GPU <i class="fa-solid fa-sort sort-icon"></i></th>
                                        <th class="sortable-th" data-map-sort="opoh_drug_code" style="width: 245px;">จับคู่ยา OPOH <i class="fa-solid fa-sort sort-icon"></i></th>
                                    </tr>
                                </thead>
                                <tbody id="odMapTbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-0 pt-2">
                <span class="small text-danger fw-bold me-auto d-none" id="odMapDirtyText"></span>
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ปิด</button>
                <button type="button" class="btn btn-primary rounded-pill px-4 fw-bold d-none" id="odMapSaveBtn" disabled>
                    <i class="fa-solid fa-floppy-disk me-1"></i> บันทึกการจับคู่ OPOH
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('masterDataModal');
    const odModalEl = document.getElementById('opohDrugSettingModal');
    if (!modalEl && !odModalEl) return;

    const $id = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const toast = title => Swal.fire({ toast: true, position: 'top-end', icon: 'success', title, showConfirmButton: false, timer: 2000 });

    const compareVals = (a, b, isNum, dir) => {
        const av = a ?? '';
        const bv = b ?? '';
        const aEmpty = av === '' || av === null || av === undefined;
        const bEmpty = bv === '' || bv === null || bv === undefined;
        if (aEmpty && bEmpty) return 0;
        if (aEmpty) return 1;
        if (bEmpty) return -1;
        let cmp = 0;
        if (isNum) {
            cmp = (Number(av) || 0) - (Number(bv) || 0);
        } else {
            cmp = String(av).localeCompare(String(bv), 'th', { numeric: true, sensitivity: 'base' });
        }
        return dir === 'desc' ? -cmp : cmp;
    };

    // =========================================================================
    // 1. MASTER DATA MODAL (drugitems + OPOH mapping, labitems, pttype, doctor)
    // =========================================================================
    if (modalEl) {
        const baseUrl = modalEl.dataset.baseUrl;
        const opohMapUrl = modalEl.dataset.opohMapUrl;
        const csrfToken = modalEl.dataset.token;

        const COLUMNS = {
            drugitems: [
                { key: 'icode', label: 'icode' },
                { key: 'name', label: 'ชื่อยา (Tradename)' },
                { key: 'genericname', label: 'Generic Name' },
                { key: 'strength', label: 'ความแรง' },
                { key: 'units', label: 'หน่วย' },
                { key: 'unitprice', label: 'ราคา', align: 'end', numeric: true },
                { key: 'ised', label: 'บัญชี' },
                { key: 'tmtid', label: 'TMT' },
                { key: 'gpu_code', label: 'GPU' },
                { key: 'did', label: 'รหัส 24 หลัก' },
                { key: 'opoh_drug_code', label: 'ยา OPOH', width: '215px' },
                { key: 'is_active', label: 'Active' },
            ],
            labitems: [
                { key: 'item_type', label: 'ประเภท' },
                { key: 'lccode', label: 'รหัส Lab' },
                { key: 'icode', label: 'icode' },
                { key: 'name', label: 'ชื่อรายการตรวจ' },
                { key: 'lab_group_name', label: 'กลุ่ม Lab' },
                { key: 'unit', label: 'หน่วย' },
                { key: 'unitprice', label: 'ราคา', align: 'end', numeric: true },
                { key: 'tmlt', label: 'TMLT' },
                { key: 'loinc', label: 'LOINC' },
                { key: 'cscode', label: 'CSCODE' },
                { key: 'provis_labcode', label: '43 แฟ้ม' },
                { key: 'is_active', label: 'Active' },
            ],
            pttype: [
                { key: 'pttype', label: 'รหัสสิทธิ' },
                { key: 'name', label: 'ชื่อสิทธิการรักษา' },
                { key: 'pcode', label: 'pcode' },
                { key: 'hipdata_code', label: 'Hipdata' },
                { key: 'nhso_code', label: 'NHSO' },
                { key: 'pttype_std_code', label: 'รหัสมาตรฐาน 4 หลัก' },
                { key: 'provis_code', label: 'Provis' },
                { key: 'paidst', label: 'Paidst' },
                { key: 'is_active', label: 'Active' },
            ],
            doctor: [
                { key: 'code', label: 'รหัส' },
                { key: 'name', label: 'ชื่อ-สกุล' },
                { key: 'licenseno', label: 'เลข ว./ใบประกอบฯ' },
                { key: 'cid', label: 'CID 13 หลัก' },
                { key: 'spclty', label: 'สาขา (spclty)' },
                { key: 'position_name', label: 'ตำแหน่ง' },
                { key: 'provider_type_code', label: 'Provider Type (43)' },
                { key: 'is_active', label: 'Active' },
            ],
        };

        let state = {
            type: '',
            hcode: '',
            hname: '',
            rows: [],
            filtered: [],
            opohDrugs: [],
            changed: {}, // icode -> opoh_drug_code
            sortKey: '',
            sortDir: 'asc',
        };

        const currentOpoh = r => (r.icode in state.changed) ? state.changed[r.icode] : (r.opoh_drug_code || '');
        const opohDrugLabel = code => {
            if (!code) return '';
            const found = state.opohDrugs.find(d => d.drug_code === code);
            return found ? `${found.drug_code} - ${found.drug_name}` : code;
        };

        function updateDirtyUI() {
            const count = Object.keys(state.changed).length;
            const isDrug = state.type === 'drugitems';
            $id('mdSaveOpohMap').classList.toggle('d-none', !isDrug);
            $id('mdSaveOpohMap').disabled = count === 0;
            $id('mdDirtyBadge').classList.toggle('d-none', count === 0);
            $id('mdDirtyBadge').textContent = count > 0 ? `ยังไม่ได้บันทึก (${count} รายการ)` : '';
        }

        function renderRows() {
            const cols = COLUMNS[state.type] || [];
            const isDrug = state.type === 'drugitems';
            const q = ($id('mdSearch').value || '').trim().toLowerCase();
            const opohFilter = isDrug ? ($id('mdOpohFilter').value || 'ALL') : 'ALL';

            let list = state.rows.filter(r => {
                if (isDrug && opohFilter !== 'ALL') {
                    const mapped = !!currentOpoh(r);
                    if (opohFilter === 'MAPPED' && !mapped) return false;
                    if (opohFilter === 'UNMAPPED' && mapped) return false;
                }
                if (!q) return true;
                return cols.some(c => {
                    const v = c.key === 'opoh_drug_code' ? opohDrugLabel(currentOpoh(r)) : r[c.key];
                    return String(v ?? '').toLowerCase().includes(q);
                });
            });

            if (state.sortKey) {
                const colDef = cols.find(c => c.key === state.sortKey);
                const isNum = !!(colDef && colDef.numeric);
                list = list.slice().sort((a, b) => {
                    const av = state.sortKey === 'opoh_drug_code' ? opohDrugLabel(currentOpoh(a)) : a[state.sortKey];
                    const bv = state.sortKey === 'opoh_drug_code' ? opohDrugLabel(currentOpoh(b)) : b[state.sortKey];
                    return compareVals(av, bv, isNum, state.sortDir);
                });
            }

            state.filtered = list;

            $id('mdThead').innerHTML = '<tr class="small text-secondary">' +
                cols.map(c => {
                    const isSorted = state.sortKey === c.key;
                    const cls = [
                        'sortable-th',
                        c.align === 'end' ? 'text-end' : '',
                        isSorted ? (state.sortDir === 'asc' ? 'sort-asc' : 'sort-desc') : '',
                    ].filter(Boolean).join(' ');
                    const icon = isSorted ? (state.sortDir === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort';
                    const style = c.width ? `style="min-width: ${c.width};"` : '';
                    return `<th class="${cls}" data-sort-key="${esc(c.key)}" ${style}>${esc(c.label)}<i class="fa-solid ${icon} sort-icon"></i></th>`;
                }).join('') +
                '</tr>';

            if (!state.filtered.length) {
                $id('mdTbody').innerHTML = `<tr><td colspan="${cols.length}" class="text-center py-4 text-muted small">ไม่พบข้อมูลในหมวดนี้ (สามารถกด "สั่ง Sync ทุก รพ." → หมวดข้อมูลพื้นฐานเพื่อดึงข้อมูลจาก Agent)</td></tr>`;
                $id('mdRowCount').textContent = '0 รายการ';
                return;
            }

            const opohOptionsHtml = '<option value="">- ไม่ใช่ยา OPOH -</option>' +
                state.opohDrugs.map(d => `<option value="${esc(d.drug_code)}">${esc(d.drug_code)}: ${esc(d.drug_name)}</option>`).join('');

            const maxDisplay = 500;
            const slice = state.filtered.slice(0, maxDisplay);
            $id('mdTbody').innerHTML = slice.map(r => {
                return '<tr class="small">' + cols.map(c => {
                    if (isDrug && c.key === 'opoh_drug_code') {
                        const val = currentOpoh(r);
                        const dirty = r.icode in state.changed;
                        const selCls = `form-select form-select-sm md-opoh-select ${val ? 'border-primary text-primary fw-semibold' : 'text-secondary'} ${dirty ? 'bg-warning bg-opacity-10' : ''}`;
                        const opts = opohOptionsHtml.replace(`value="${esc(val)}"`, `value="${esc(val)}" selected`);
                        return `<td><select class="${selCls}" data-icode="${esc(r.icode)}" style="min-width: 195px; font-size: 0.78rem;">${opts}</select></td>`;
                    }
                    let val = r[c.key];
                    let cls = c.align === 'end' ? 'text-end font-monospace' : '';
                    if (c.key === 'is_active') {
                        const ok = val === 'Y';
                        return `<td><span class="badge ${ok ? 'bg-success bg-opacity-10 text-success' : 'bg-secondary bg-opacity-10 text-secondary'}">${ok ? 'Active' : 'Inactive'}</span></td>`;
                    }
                    if (c.key === 'item_type') {
                        const isProf = val === 'PROFILE';
                        return `<td><span class="badge ${isProf ? 'bg-purple bg-opacity-10 text-primary border' : 'bg-info bg-opacity-10 text-info'}">${esc(val)}</span></td>`;
                    }
                    if (c.key === 'unitprice' && val !== null && val !== undefined && val !== '') {
                        val = Number(val).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    }
                    if (c.key === 'gpu_code') {
                        return val
                            ? `<td class="font-monospace text-nowrap" title="${esc(r.gpu_name || '')}"><span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">${esc(val)}</span></td>`
                            : '<td><span class="text-muted">-</span></td>';
                    }
                    if (['icode', 'lccode', 'tmtid', 'did', 'tmlt', 'loinc', 'cscode', 'pttype', 'pttype_std_code', 'cid', 'licenseno', 'code'].includes(c.key)) {
                        cls += ' font-monospace text-nowrap';
                    }
                    return `<td class="${cls}">${val !== null && val !== undefined && val !== '' ? esc(val) : '<span class="text-muted">-</span>'}</td>`;
                }).join('') + '</tr>';
            }).join('');

            $id('mdRowCount').textContent = state.filtered.length > maxDisplay
                ? `แสดง ${maxDisplay.toLocaleString()} จาก ${state.filtered.length.toLocaleString()} รายการ (ส่งออก Excel จะได้ครบทั้งหมด ${state.filtered.length.toLocaleString()} รายการ)`
                : `ทั้งหมด ${state.filtered.length.toLocaleString()} รายการ`;
        }

        async function loadMasterData() {
            const isDrug = state.type === 'drugitems';
            $id('mdOpohFilter').classList.toggle('d-none', !isDrug);
            $id('mdOpenOpohSettingBtn').classList.toggle('d-none', !isDrug);
            $id('mdError').classList.add('d-none');
            $id('mdSummary').innerHTML = '';
            $id('mdTbody').innerHTML = '<tr><td colspan="12" class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>กำลังโหลดข้อมูล...</td></tr>';
            state.changed = {};
            updateDirtyUI();

            const activeParam = $id('mdOnlyActive').checked ? 'Y' : 'ALL';
            try {
                const res = await fetch(`${baseUrl}/${encodeURIComponent(state.type)}?hospcode=${encodeURIComponent(state.hcode)}&active=${activeParam}`, {
                    headers: { Accept: 'application/json' },
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);

                $id('masterDataModalTitle').textContent = json.title || 'ข้อมูลพื้นฐาน';
                $id('mdSummary').innerHTML = (json.summary || []).map(s =>
                    `<span class="badge bg-${esc(s.color)} bg-opacity-10 text-${esc(s.color)} border border-${esc(s.color)} border-opacity-25 px-2.5 py-1.5 rounded-pill" style="font-size: 0.78rem;">${esc(s.label)}: <b>${Number(s.value || 0).toLocaleString()}</b></span>`
                ).join('');

                state.rows = json.rows || [];
                state.opohDrugs = json.opoh_drugs || [];
                renderRows();
            } catch (err) {
                $id('mdError').textContent = err.message || 'ไม่สามารถโหลดข้อมูลได้';
                $id('mdError').classList.remove('d-none');
                $id('mdTbody').innerHTML = '';
            }
        }

        // เปิด Modal เมื่อคลิกปุ่มข้อมูลพื้นฐาน
        document.addEventListener('click', e => {
            const btn = e.target.closest('.btn-view-master');
            if (!btn) return;
            state.type = btn.dataset.masterType || '';
            state.hcode = btn.dataset.hcode || '';
            state.hname = btn.dataset.name || '';
            state.sortKey = '';
            state.sortDir = 'asc';
            $id('mdSearch').value = '';
            $id('mdOpohFilter').value = 'ALL';
            $id('mdOnlyActive').checked = true;
            $id('masterDataModalSubtitle').textContent = `${state.hname} (รหัส รพ. ${state.hcode})`;
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            loadMasterData();
        });

        // คลิกหัวคอลัมน์เพื่อเรียงลำดับ
        $id('mdThead').addEventListener('click', e => {
            const th = e.target.closest('th[data-sort-key]');
            if (!th) return;
            const key = th.dataset.sortKey;
            if (state.sortKey === key) {
                state.sortDir = state.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                state.sortKey = key;
                state.sortDir = 'asc';
            }
            renderRows();
        });

        // เปลี่ยนค่า dropdown จับคู่ยา OPOH
        $id('mdTbody').addEventListener('change', e => {
            const sel = e.target.closest('.md-opoh-select');
            if (!sel) return;
            const icode = sel.dataset.icode;
            const newVal = sel.value || '';
            const origRow = state.rows.find(r => String(r.icode) === String(icode));
            const origVal = origRow ? (origRow.opoh_drug_code || '') : '';
            if (newVal === origVal) {
                delete state.changed[icode];
                sel.classList.remove('bg-warning', 'bg-opacity-10');
            } else {
                state.changed[icode] = newVal;
                sel.classList.add('bg-warning', 'bg-opacity-10');
            }
            sel.classList.toggle('border-primary', !!newVal);
            sel.classList.toggle('text-primary', !!newVal);
            sel.classList.toggle('fw-semibold', !!newVal);
            sel.classList.toggle('text-secondary', !newVal);
            updateDirtyUI();
        });

        // บันทึกการจับคู่ยา OPOH
        $id('mdSaveOpohMap').addEventListener('click', async () => {
            const items = Object.entries(state.changed).map(([icode, opoh_drug_code]) => ({
                icode,
                opoh_drug_code: opoh_drug_code || null,
            }));
            if (!items.length) return;
            const btn = $id('mdSaveOpohMap');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> กำลังบันทึก...';
            try {
                const res = await fetch(opohMapUrl, {
                    method: 'PUT',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ hospcode: state.hcode, items }),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);
                toast(json.message || 'บันทึกการจับคู่ยา OPOH แล้ว');
                await loadMasterData();
            } catch (err) {
                $id('mdError').textContent = err.message || 'ไม่สามารถบันทึกได้';
                $id('mdError').classList.remove('d-none');
                btn.disabled = false;
            } finally {
                btn.innerHTML = '<i class="fa-solid fa-floppy-disk me-1"></i> บันทึกการจับคู่ OPOH';
            }
        });

        $id('mdSearch').addEventListener('input', renderRows);
        $id('mdOpohFilter').addEventListener('change', renderRows);
        $id('mdOnlyActive').addEventListener('change', loadMasterData);

        $id('mdExportExcel').addEventListener('click', () => {
            if (typeof XLSX === 'undefined') {
                alert('กรุณารอไลบรารี XLSX โหลดสักครู่');
                return;
            }
            const cols = COLUMNS[state.type] || [];
            const data = [cols.map(c => c.label)];
            state.filtered.forEach(r => {
                data.push(cols.map(c => {
                    if (state.type === 'drugitems' && c.key === 'opoh_drug_code') {
                        return opohDrugLabel(currentOpoh(r));
                    }
                    return r[c.key] ?? '';
                }));
            });
            const ws = XLSX.utils.aoa_to_sheet(data);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, ('master_' + state.type).substring(0, 31));
            const stamp = new Date().toISOString().slice(0, 10);
            XLSX.writeFile(wb, `master_${state.type}_${state.hcode}_${stamp}.xlsx`);
        });

        // รีโหลด dropdown เมื่อมีการแก้บัญชียา OPOH กลาง
        window.addEventListener('opoh-drugs-updated', () => {
            if (modalEl.classList.contains('show') && state.type === 'drugitems' && Object.keys(state.changed).length === 0) {
                loadMasterData();
            }
        });
    }

    // =========================================================================
    // 2. OPOH DRUG MASTER & PROVINCIAL MATRIX + HOSPITAL MAPPING MODAL (2 TABS)
    // =========================================================================
    if (odModalEl) {
        const indexUrl = odModalEl.dataset.indexUrl;
        const storeUrl = odModalEl.dataset.storeUrl;
        const suggestUrl = odModalEl.dataset.suggestUrl;
        const hospDrugsUrl = odModalEl.dataset.hospitalDrugsUrl;
        const mapUrl = odModalEl.dataset.mapUrl;
        const csrfToken = odModalEl.dataset.token;

        let odState = {
            hospitals: [],
            drugs: [],
            specialties: [],
            summary: {},
            filtered: [],
            sortKey: 'drug_code',
            sortDir: 'asc',
            sourceRef: null, // { hospcode, hosp_name, icode, gpu_code, gpu_name }
        };

        let mapState = {
            rows: [],
            filtered: [],
            opohDrugs: [],
            changed: {}, // "hospcode::icode" -> opoh_drug_code
            sortKey: 'hosp_name',
            sortDir: 'asc',
            focusDrugCode: '',
            loaded: false,
        };

        async function odApi(url, method = 'GET', body = null) {
            const res = await fetch(url, {
                method,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: body ? JSON.stringify(body) : null,
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);
            return json;
        }

        const showOdError = msg => {
            $id('odError').textContent = msg || '';
            $id('odError').classList.toggle('d-none', !msg);
        };

        function clearSourceRef() {
            odState.sourceRef = null;
            $id('odSourceRefWrap').classList.add('d-none');
            $id('odSourceRefText').textContent = '';
        }

        function setSourceRef(ref) {
            odState.sourceRef = ref;
            if (!ref) return clearSourceRef();
            $id('odSourceRefText').textContent = `อ้างอิงจาก: ${ref.hosp_name} (icode: ${ref.icode})` + (ref.gpu_code ? ` • GPU: ${ref.gpu_code}` : '');
            $id('odSourceRefWrap').classList.remove('d-none');
        }

        function gpuStatusBadge(d) {
            const tip = (d.gpu_groups || [])
                .map(g => `GPU ${g.gpu_code}${g.gpu_name ? ' (' + g.gpu_name + ')' : ''}: ${g.hospitals.join(', ')} [${g.count}]`)
                .join('\n');
            const titleAttr = tip ? `title="${esc(tip)}"` : '';
            if (d.gpu_status === 'match') {
                return `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 text-nowrap" ${titleAttr}><i class="fa-solid fa-circle-check me-1"></i>${esc(d.gpu_label)}</span>`;
            }
            if (d.gpu_status === 'mismatch') {
                return `<span class="badge bg-warning bg-opacity-25 text-dark border border-warning text-nowrap" ${titleAttr}><i class="fa-solid fa-triangle-exclamation text-danger me-1"></i>${esc(d.gpu_label)}</span>`;
            }
            if (d.gpu_status === 'partial') {
                return `<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 text-nowrap" ${titleAttr}><i class="fa-solid fa-circle-half-stroke me-1"></i>${esc(d.gpu_label)}</span>`;
            }
            if (d.gpu_status === 'no_gpu') {
                return `<span class="badge bg-secondary bg-opacity-10 text-secondary border text-nowrap" ${titleAttr}>${esc(d.gpu_label)}</span>`;
            }
            return `<span class="text-muted small">ยังไม่จับคู่</span>`;
        }

        function renderSummaryChips() {
            const s = odState.summary || {};
            const chips = [
                { key: 'ALL', label: 'ทั้งหมด', val: s.total || 0, cls: 'bg-primary bg-opacity-10 text-primary border-primary border-opacity-25' },
                { key: 'match', label: '🟢 GPU ตรงกัน', val: s.match || 0, cls: 'bg-success bg-opacity-10 text-success border-success border-opacity-25' },
                { key: 'mismatch', label: '🟡 GPU ไม่ตรง', val: s.mismatch || 0, cls: 'bg-warning bg-opacity-25 text-dark border-warning' },
                { key: 'partial', label: '⚠️ ขาด GPU บาง รพ.', val: s.partial || 0, cls: 'bg-info bg-opacity-10 text-info border-info border-opacity-25' },
                { key: 'unmapped', label: 'ยังไม่จับคู่', val: s.unmapped || 0, cls: 'bg-secondary bg-opacity-10 text-secondary border-secondary border-opacity-25' },
            ];
            $id('odSummaryChips').innerHTML = chips.map(c =>
                `<button type="button" class="badge rounded-pill border px-2.5 py-1.5 small fw-semibold od-chip-filter ${c.cls}" data-gpu-filter="${c.key}" style="cursor:pointer;">${c.label}: <b>${c.val}</b></button>`
            ).join('');
        }

        function renderOdMatrixTable() {
            const q = ($id('odSearch').value || '').trim().toLowerCase();
            const gf = $id('odGpuFilter').value || 'ALL';
            const hosps = odState.hospitals || [];

            let list = odState.drugs.filter(d => {
                if (gf !== 'ALL' && d.gpu_status !== gf) return false;
                if (!q) return true;
                const hay = [
                    d.drug_code, d.drug_name, d.gpu_code, d.gpu_name, d.spclty_name, d.gpu_label,
                    ...Object.values(d.by_hosp || {}).flat().map(x => `${x.icode} ${x.name} ${x.gpu_code || ''}`),
                ];
                return hay.some(v => String(v ?? '').toLowerCase().includes(q));
            });

            list.sort((a, b) => {
                if (odState.sortKey.startsWith('hosp_')) {
                    const hc = odState.sortKey.slice(5);
                    const ac = (a.by_hosp?.[hc] || []).length;
                    const bc = (b.by_hosp?.[hc] || []).length;
                    return compareVals(ac, bc, true, odState.sortDir);
                }
                const isNum = odState.sortKey === 'hosp_cnt';
                return compareVals(a[odState.sortKey], b[odState.sortKey], isNum, odState.sortDir);
            });
            odState.filtered = list;

            // Build dynamic Matrix thead
            const thHtml = (key, label, extraCls = '', style = '') => {
                let cls = 'sortable-th ' + extraCls;
                let icon = 'fa-sort';
                if (odState.sortKey === key) {
                    cls += odState.sortDir === 'asc' ? ' sort-asc' : ' sort-desc';
                    icon = odState.sortDir === 'asc' ? 'fa-sort-up' : 'fa-sort-down';
                }
                return `<th class="${cls}" data-od-sort="${esc(key)}" ${style}>${esc(label)} <i class="fa-solid ${icon} sort-icon"></i></th>`;
            };

            $id('odThead').innerHTML = '<tr class="small text-secondary">' +
                thHtml('drug_code', 'รหัส', '', 'style="width:76px;"') +
                thHtml('drug_name', 'ชื่อยา OPOH', '', 'style="min-width:190px;"') +
                thHtml('spclty_name', 'สาขา', '', 'style="width:115px;"') +
                thHtml('gpu_code', 'GPU กลาง', 'text-center', 'style="width:95px;"') +
                thHtml('gpu_status', 'ตรวจ GPU', 'text-center', 'style="width:140px;"') +
                hosps.map(h => thHtml('hosp_' + h.hospcode, h.short_name, 'text-center', `title="${esc(h.name)} (${h.hospcode}) • ยา ${h.drug_cnt} รายการ" style="min-width:96px;"`)).join('') +
                '<th class="text-center" style="width:125px;">จัดการ</th>' +
                '</tr>';

            const totalCols = 6 + hosps.length;
            if (!list.length) {
                $id('odTbody').innerHTML = `<tr><td colspan="${totalCols}" class="text-center py-4 text-muted small">ยังไม่มีรายการยา OPOH ที่ตรงเงื่อนไข — พิมพ์ค้นหาชื่อยาจากคลังยาจังหวัดด้านบนเพื่อเพิ่มรายการแรกได้เลย</td></tr>`;
                return;
            }

            $id('odTbody').innerHTML = list.map(d => {
                const hospCells = hosps.map(h => {
                    const items = (d.by_hosp && d.by_hosp[h.hospcode]) ? d.by_hosp[h.hospcode] : [];
                    if (!items.length) {
                        return `<td class="text-center">
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted od-cell-map" style="font-size:0.72rem;"
                                data-drug-code="${esc(d.drug_code)}" data-hospcode="${esc(h.hospcode)}" title="คลิกเพื่อจับคู่ยาของ ${esc(h.short_name)}">
                                <i class="fa-solid fa-plus-circle opacity-50"></i>
                            </button>
                        </td>`;
                    }
                    const badges = items.map(it => {
                        const cls = it.gpu_state === 'match'
                            ? 'bg-success bg-opacity-10 text-success border-success border-opacity-25'
                            : (it.gpu_state === 'mismatch'
                                ? 'bg-warning bg-opacity-25 text-dark border-warning'
                                : 'bg-secondary bg-opacity-10 text-secondary border-secondary border-opacity-25');
                        const warn = it.gpu_state === 'mismatch' ? '<i class="fa-solid fa-triangle-exclamation text-danger me-0.5"></i>' : '';
                        const tip = `${h.short_name} (${h.hospcode})\nicode: ${it.icode}\nชื่อยา: ${it.name || '-'} ${it.strength || ''} ${it.units || ''}\nTMT: ${it.sks_drug_code || it.tmtid || '-'}\nGPU: ${it.gpu_code || 'ไม่มี'}${it.gpu_name ? ' (' + it.gpu_name + ')' : ''}`;
                        return `<button type="button" class="badge border font-monospace ${cls} od-cell-map" style="font-size:0.7rem; cursor:pointer;"
                            data-drug-code="${esc(d.drug_code)}" data-hospcode="${esc(h.hospcode)}" title="${esc(tip)}">${warn}${esc(it.icode)}</button>`;
                    }).join(' ');
                    return `<td class="text-center">${badges}</td>`;
                }).join('');

                const autoBtn = (d.auto_match_item_cnt > 0 && d.gpu_code)
                    ? `<div class="mt-1"><button type="button" class="btn btn-warning btn-xs py-0 px-1.5 rounded-pill fw-bold od-automap-btn" style="font-size:0.68rem;" data-code="${esc(d.drug_code)}" title="พบรายการยาที่ยังไม่จับคู่ซึ่งมี GPU ${esc(d.gpu_code)} อีก ${d.auto_match_item_cnt} รายการ (${d.auto_match_hosp_cnt} รพ.)">
                        <i class="fa-solid fa-bolt me-0.5"></i>Auto +${d.auto_match_item_cnt}
                    </button></div>`
                    : '';

                return `<tr class="small">
                    <td class="font-monospace fw-bold text-primary">${esc(d.drug_code)}</td>
                    <td>
                        <div class="fw-semibold text-dark">${esc(d.drug_name)}</div>
                        ${d.gpu_name ? `<div class="text-muted text-truncate" style="max-width:240px; font-size:0.7rem;" title="${esc(d.gpu_name)}">${esc(d.gpu_name)}</div>` : ''}
                    </td>
                    <td>${d.spclty_name ? `<span class="badge rounded-pill" style="background:${esc(d.spclty_color)}18; color:${esc(d.spclty_color)};">${esc(d.spclty_name)}</span>` : '<span class="text-muted">-</span>'}</td>
                    <td class="text-center font-monospace">
                        ${d.gpu_code ? `<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="${esc(d.gpu_name || '')}">${esc(d.gpu_code)}</span>` : '<span class="text-muted">-</span>'}
                    </td>
                    <td class="text-center">${gpuStatusBadge(d)}${autoBtn}</td>
                    ${hospCells}
                    <td class="text-center text-nowrap">
                        <button type="button" class="btn btn-xs btn-outline-success py-0.5 px-1.5 od-jump-map-btn me-1" data-code="${esc(d.drug_code)}" title="จับคู่กับทุก รพ."><i class="fa-solid fa-link"></i></button>
                        <button type="button" class="btn btn-xs btn-light border text-primary py-0.5 px-1.5 od-edit-btn me-1" data-code="${esc(d.drug_code)}" title="แก้ไข"><i class="fa-solid fa-pen"></i></button>
                        <button type="button" class="btn btn-xs btn-light border text-danger py-0.5 px-1.5 od-del-btn" data-code="${esc(d.drug_code)}" title="ลบ"><i class="fa-solid fa-trash"></i></button>
                    </td>
                </tr>`;
            }).join('');
        }

        async function loadOpohDrugs() {
            showOdError('');
            $id('odTbody').innerHTML = '<tr><td colspan="10" class="text-center py-4 text-muted small"><div class="spinner-border spinner-border-sm text-primary me-1"></div>กำลังโหลดภาพรวมบัญชียา OPOH...</td></tr>';
            try {
                const json = await odApi(indexUrl);
                odState.hospitals = json.hospitals || [];
                odState.drugs = json.drugs || [];
                odState.specialties = json.specialties || [];
                odState.summary = json.summary || {};

                // Populate specialty select
                const spSel = $id('odInputSpclty');
                const prevSp = spSel.value;
                spSel.innerHTML = '<option value="">-- ทุกสาขา / ไม่ระบุ --</option>' +
                    odState.specialties.map(s => `<option value="${esc(s.spclty_code)}">${esc(s.name)}</option>`).join('');
                spSel.value = prevSp;

                // Populate hospital dropdown in Tab 2
                const hSel = $id('odMapHosp');
                const prevH = hSel.value || 'ALL';
                const totalDrugsAll = odState.hospitals.reduce((acc, h) => acc + (h.drug_cnt || 0), 0);
                hSel.innerHTML = `<option value="ALL">-- ทุกโรงพยาบาล (${totalDrugsAll.toLocaleString()} รายการ) --</option>` +
                    odState.hospitals.map(h => `<option value="${esc(h.hospcode)}">${esc(h.short_name)} (${esc(h.hospcode)}) — ${Number(h.drug_cnt || 0).toLocaleString()} รายการ</option>`).join('');
                if ([...hSel.options].some(o => o.value === prevH)) hSel.value = prevH;

                renderSummaryChips();
                renderOdMatrixTable();
            } catch (err) {
                showOdError(err.message || 'ไม่สามารถโหลดบัญชียา OPOH ได้');
                $id('odTbody').innerHTML = '';
            }
        }

        // =====================================================================
        // TAB 2: HOSPITAL DRUG MAPPING (ALL OR SINGLE HOSPITAL)
        // =====================================================================
        const mapRowKey = r => `${r.hospcode}::${r.icode}`;
        const currentMapOpoh = r => (mapRowKey(r) in mapState.changed) ? mapState.changed[mapRowKey(r)] : (r.opoh_drug_code || '');

        function updateMapDirtyUi() {
            const cnt = Object.keys(mapState.changed).length;
            $id('odMapDirtyText').textContent = cnt ? `ยังไม่บันทึกการจับคู่ ${cnt} รายการ` : '';
            $id('odMapDirtyText').classList.toggle('d-none', !cnt);
            $id('odTabMapDirtyBadge').textContent = String(cnt);
            $id('odTabMapDirtyBadge').classList.toggle('d-none', !cnt);
            const saveBtn = $id('odMapSaveBtn');
            const isTab2 = $id('od-tab-mapping-btn').classList.contains('active');
            saveBtn.classList.toggle('d-none', !isTab2 && !cnt);
            saveBtn.disabled = !cnt;
        }

        function updateFocusBanner() {
            const d = mapState.focusDrugCode ? odState.drugs.find(x => x.drug_code === mapState.focusDrugCode) : null;
            if (!d) {
                $id('odFocusBanner').classList.add('d-none');
                return;
            }
            $id('odFocusTitle').textContent = `${d.drug_code}: ${d.drug_name}`;
            if (d.gpu_code) {
                $id('odFocusGpuBadge').textContent = `GPU: ${d.gpu_code}`;
                $id('odFocusGpuBadge').classList.remove('d-none');
                $id('odFocusAutoMapBtn').classList.toggle('d-none', !(d.auto_match_item_cnt > 0));
                $id('odFocusAutoMapBtn').dataset.code = d.drug_code;
            } else {
                $id('odFocusGpuBadge').classList.add('d-none');
                $id('odFocusAutoMapBtn').classList.add('d-none');
            }
            $id('odFocusBanner').classList.remove('d-none');
        }

        function renderMapTable() {
            const list = mapState.rows.slice();
            list.sort((a, b) => {
                const k = mapState.sortKey;
                const av = k === 'opoh_drug_code' ? currentMapOpoh(a) : a[k];
                const bv = k === 'opoh_drug_code' ? currentMapOpoh(b) : b[k];
                return compareVals(av, bv, false, mapState.sortDir);
            });
            mapState.filtered = list;

            odModalEl.querySelectorAll('th[data-map-sort]').forEach(th => {
                const k = th.dataset.mapSort;
                th.classList.remove('sort-asc', 'sort-desc');
                const ic = th.querySelector('.sort-icon');
                if (ic) ic.className = 'fa-solid fa-sort sort-icon';
                if (k === mapState.sortKey) {
                    th.classList.add(mapState.sortDir === 'asc' ? 'sort-asc' : 'sort-desc');
                    if (ic) ic.className = 'fa-solid ' + (mapState.sortDir === 'asc' ? 'fa-sort-up' : 'fa-sort-down') + ' sort-icon';
                }
            });

            $id('odMapEmptyNotice').classList.toggle('d-none', mapState.opohDrugs.length > 0);

            if (!list.length) {
                $id('odMapTbody').innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted small">ไม่พบรายการยาที่ตรงเงื่อนไข ลองพิมพ์คำค้นหาใหม่หรือเปลี่ยนตัวกรอง</td></tr>';
                return;
            }

            const opohOptsHtml = mapState.opohDrugs.length
                ? '<option value="">- ไม่ใช่ยา OPOH -</option>' +
                  mapState.opohDrugs.map(d => `<option value="${esc(d.drug_code)}">${esc(d.drug_code)}: ${esc(d.drug_name)}${d.gpu_code ? ' [GPU ' + esc(d.gpu_code) + ']' : ''}</option>`).join('')
                : '<option value="">- ยังไม่มีบัญชียา OPOH -</option>';

            const focusD = mapState.focusDrugCode ? odState.drugs.find(x => x.drug_code === mapState.focusDrugCode) : null;

            $id('odMapTbody').innerHTML = list.map(r => {
                const key = mapRowKey(r);
                const val = currentMapOpoh(r);
                const dirty = key in mapState.changed;

                // คำนวณสถานะ GPU แบบสดตามค่าที่เลือกปัจจุบัน
                let checkBadge = '<span class="text-muted">-</span>';
                const selDrug = val ? mapState.opohDrugs.find(x => x.drug_code === val) : null;
                if (val) {
                    if (!r.gpu_code) {
                        checkBadge = '<span class="badge bg-secondary bg-opacity-10 text-secondary border" title="รายการยานี้ยังไม่มีรหัส TMT/GPU ใน HOSxP">ไม่มี GPU</span>';
                    } else if (selDrug && selDrug.gpu_code) {
                        if (r.gpu_code === selDrug.gpu_code) {
                            checkBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="fa-solid fa-check me-0.5"></i>GPU ตรงกัน</span>';
                        } else {
                            checkBadge = `<span class="badge bg-warning bg-opacity-25 text-dark border border-warning" title="GPU รพ. = ${esc(r.gpu_code)} แต่ GPU กลาง = ${esc(selDrug.gpu_code)}"><i class="fa-solid fa-triangle-exclamation text-danger me-0.5"></i>ไม่ตรง (${esc(selDrug.gpu_code)})</span>`;
                        }
                    } else {
                        checkBadge = r.gpu_check === 'mismatch'
                            ? '<span class="badge bg-warning bg-opacity-25 text-dark border border-warning"><i class="fa-solid fa-triangle-exclamation text-danger me-0.5"></i>GPU ต่างกลุ่ม</span>'
                            : '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="fa-solid fa-check me-0.5"></i>GPU ตรงกัน</span>';
                    }
                } else if (focusD && focusD.gpu_code && r.gpu_code === focusD.gpu_code) {
                    checkBadge = '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25"><i class="fa-solid fa-sparkles me-0.5"></i>GPU ตรงเป้า</span>';
                }

                const selCls = `form-select form-select-sm od-map-select ${val ? 'border-primary text-primary fw-semibold' : 'text-secondary'} ${dirty ? 'bg-warning bg-opacity-10' : ''}`;
                const opts = opohOptsHtml.replace(`value="${esc(val)}"`, `value="${esc(val)}" selected`);
                const quickPickBtn = (focusD && val !== focusD.drug_code)
                    ? `<button type="button" class="btn btn-xs btn-outline-success py-0.5 px-1.5 flex-shrink-0 od-quick-pick" data-key="${esc(key)}" data-drug="${esc(focusD.drug_code)}" title="เลือกเป็น ${esc(focusD.drug_code)}: ${esc(focusD.drug_name)}"><i class="fa-solid fa-check"></i></button>`
                    : '';
                const createNewBtn = !val
                    ? `<button type="button" class="btn btn-xs btn-success py-0.5 px-2 flex-shrink-0 text-nowrap fw-semibold od-create-from-row" data-key="${esc(key)}" style="font-size:0.72rem;" title="สร้างยา OPOH ใหม่จากแถวนี้ + Auto-Map ทุก รพ. ที่ GPU ตรงกัน"><i class="fa-solid fa-plus me-0.5"></i>ตั้งเป็น OPOH</button>`
                    : '';

                return `<tr class="small ${dirty ? 'table-warning bg-opacity-10' : ''}">
                    <td class="text-nowrap">
                        <span class="badge bg-light text-dark border fw-semibold">${esc(r.hosp_name)}</span>
                        <div class="text-muted font-monospace" style="font-size:0.68rem;">${esc(r.hospcode)}</div>
                    </td>
                    <td class="font-monospace fw-semibold text-nowrap">${esc(r.icode)}</td>
                    <td>
                        <div class="fw-semibold text-dark">${esc(r.name || '-')}</div>
                        ${r.genericname ? `<div class="text-muted" style="font-size:0.73rem;">${esc(r.genericname)}</div>` : ''}
                    </td>
                    <td class="text-secondary">${esc([r.strength, r.units].filter(Boolean).join(' ') || '-')}</td>
                    <td class="font-monospace">
                        ${r.gpu_code ? `<div><span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="${esc(r.gpu_name || '')}">GPU: ${esc(r.gpu_code)}</span></div>` : ''}
                        <div class="text-muted" style="font-size:0.7rem;">TMT: ${esc(r.sks_drug_code || r.tmtid || '-')}</div>
                    </td>
                    <td class="text-center text-nowrap">${checkBadge}</td>
                    <td>
                        <div class="d-flex align-items-center gap-1">
                            ${quickPickBtn}
                            ${mapState.opohDrugs.length ? `<select class="${selCls}" data-key="${esc(key)}" style="min-width:165px; font-size:0.77rem;">${opts}</select>` : ''}
                            ${createNewBtn}
                        </div>
                    </td>
                </tr>`;
            }).join('');
        }

        async function loadHospitalDrugs() {
            showOdError('');
            updateFocusBanner();
            $id('odMapTbody').innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted small"><div class="spinner-border spinner-border-sm text-primary me-1"></div>กำลังค้นหารายการยา...</td></tr>';
            const params = new URLSearchParams({
                hospcode: $id('odMapHosp').value || 'ALL',
                opoh_filter: $id('odMapStatus').value || 'ALL',
                q: ($id('odMapSearch').value || '').trim(),
                focus_drug_code: mapState.focusDrugCode || '',
            });
            try {
                const json = await odApi(`${hospDrugsUrl}?${params.toString()}`);
                mapState.rows = json.rows || [];
                mapState.opohDrugs = json.opoh_drugs || [];
                mapState.loaded = true;
                $id('odMapCountText').textContent = json.truncated
                    ? `แสดง ${mapState.rows.length.toLocaleString()} จาก ${Number(json.total_matched || 0).toLocaleString()} รายการ (พิมพ์ค้นหาหรือเลือก รพ. เพื่อกรองเพิ่ม)`
                    : `พบ ${mapState.rows.length.toLocaleString()} รายการ`;
                renderMapTable();
                updateMapDirtyUi();
            } catch (err) {
                showOdError(err.message || 'ไม่สามารถโหลดรายการยาของโรงพยาบาลได้');
                $id('odMapTbody').innerHTML = '';
            }
        }

        function jumpToMappingTab({ hospcode = 'ALL', drugCode = '', status = 'ALL', search = '' }) {
            mapState.focusDrugCode = drugCode || '';
            $id('odMapHosp').value = hospcode || 'ALL';
            $id('odMapStatus').value = status || 'ALL';
            $id('odMapSearch').value = search || '';
            const tabEl = $id('od-tab-mapping-btn');
            bootstrap.Tab.getOrCreateInstance(tabEl).show();
            loadHospitalDrugs();
        }

        // Open Modal
        document.addEventListener('click', e => {
            const btn = e.target.closest('.btn-opoh-drug-setting');
            if (!btn) return;
            $id('odSearch').value = '';
            $id('odGpuFilter').value = 'ALL';
            $id('odInputName').value = '';
            $id('odInputGpu').value = '';
            clearSourceRef();
            $id('odSuggestList').classList.add('d-none');
            mapState.changed = {};
            mapState.focusDrugCode = '';
            mapState.loaded = false;
            bootstrap.Tab.getOrCreateInstance($id('od-tab-matrix-btn')).show();
            updateMapDirtyUi();
            bootstrap.Modal.getOrCreateInstance(odModalEl).show();
            loadOpohDrugs();
        });

        // Switch tabs
        $id('od-tab-mapping-btn').addEventListener('shown.bs.tab', () => {
            updateMapDirtyUi();
            if (!mapState.loaded) loadHospitalDrugs();
        });
        $id('od-tab-matrix-btn').addEventListener('shown.bs.tab', () => {
            updateMapDirtyUi();
        });

        // Matrix sort
        $id('odThead').addEventListener('click', e => {
            const th = e.target.closest('th[data-od-sort]');
            if (!th) return;
            const k = th.dataset.odSort;
            if (odState.sortKey === k) odState.sortDir = odState.sortDir === 'asc' ? 'desc' : 'asc';
            else { odState.sortKey = k; odState.sortDir = 'asc'; }
            renderOdMatrixTable();
        });

        // Matrix GPU filter chips
        $id('odSummaryChips').addEventListener('click', e => {
            const chip = e.target.closest('.od-chip-filter');
            if (!chip) return;
            $id('odGpuFilter').value = chip.dataset.gpuFilter || 'ALL';
            renderOdMatrixTable();
        });
        $id('odGpuFilter').addEventListener('change', renderOdMatrixTable);
        $id('odSearch').addEventListener('input', renderOdMatrixTable);

        // Rich Autocomplete (แสดงชื่อ รพ. + icode + GPU ชัดเจน!)
        let suggestTimer = null;
        $id('odInputName').addEventListener('input', () => {
            clearSourceRef();
            clearTimeout(suggestTimer);
            const q = $id('odInputName').value.trim();
            if (q.length < 2) {
                $id('odSuggestList').classList.add('d-none');
                return;
            }
            suggestTimer = setTimeout(async () => {
                try {
                    const json = await odApi(`${suggestUrl}?q=${encodeURIComponent(q)}`);
                    const items = json.items || [];
                    if (!items.length) {
                        $id('odSuggestList').classList.add('d-none');
                        return;
                    }
                    $id('odSuggestList').innerHTML = items.map((it, idx) => `
                        <button type="button" class="list-group-item list-group-item-action py-1.5 px-2.5 small od-suggest-item"
                            data-label="${esc(it.generic_label || it.label)}"
                            data-hospcode="${esc(it.hospcode)}"
                            data-hospname="${esc(it.hosp_name)}"
                            data-icode="${esc(it.icode)}"
                            data-gpu="${esc(it.gpu_code || '')}"
                            data-gpuname="${esc(it.gpu_name || '')}">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="text-truncate">
                                    <span class="fw-bold text-dark">${esc(it.generic_label || it.label)}</span>
                                    ${it.name && it.generic_label && it.name.toLowerCase() !== it.generic_label.toLowerCase() ? `<span class="text-muted ms-1">[${esc(it.name)}]</span>` : ''}
                                </div>
                                <span class="badge bg-light text-dark border flex-shrink-0">
                                    <i class="fa-solid fa-hospital text-primary me-1"></i>${esc(it.hosp_name)} • <span class="font-monospace">${esc(it.icode)}</span>
                                </span>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-1.5 mt-0.5" style="font-size:0.71rem;">
                                ${it.gpu_code
                                    ? `<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 font-monospace">GPU: ${esc(it.gpu_code)} • พบใน ${it.gpu_hosp_cnt} รพ.</span>`
                                    : '<span class="text-muted">ยังไม่มีรหัส GPU</span>'}
                                ${it.opoh_drug_code ? `<span class="badge bg-success bg-opacity-10 text-success">จับคู่แล้ว (${esc(it.opoh_drug_code)})</span>` : ''}
                            </div>
                        </button>
                    `).join('');
                    $id('odSuggestList').classList.remove('d-none');
                } catch (_) {}
            }, 220);
        });

        $id('odSuggestList').addEventListener('click', e => {
            const item = e.target.closest('.od-suggest-item');
            if (!item) return;
            $id('odInputName').value = item.dataset.label || '';
            if (item.dataset.gpu) $id('odInputGpu').value = item.dataset.gpu;
            setSourceRef({
                hospcode: item.dataset.hospcode,
                hosp_name: item.dataset.hospname,
                icode: item.dataset.icode,
                gpu_code: item.dataset.gpu || '',
                gpu_name: item.dataset.gpuname || '',
            });
            $id('odSuggestList').classList.add('d-none');
            $id('odInputName').focus();
        });

        $id('odClearSourceRef').addEventListener('click', clearSourceRef);

        document.addEventListener('click', e => {
            if (!e.target.closest('#odInputName') && !e.target.closest('#odSuggestList')) {
                $id('odSuggestList').classList.add('d-none');
            }
        });

        // เพิ่มยา OPOH
        $id('odAddBtn').addEventListener('click', async () => {
            const drug_name = $id('odInputName').value.trim();
            const gpu_code = $id('odInputGpu').value.trim() || null;
            const spclty_code = $id('odInputSpclty').value || null;
            const auto_map_gpu = $id('odAutoMapGpu').checked;
            if (!drug_name) { $id('odInputName').focus(); return; }
            showOdError('');
            try {
                const payload = {
                    drug_name,
                    spclty_code,
                    gpu_code,
                    gpu_name: (odState.sourceRef && odState.sourceRef.gpu_code === gpu_code) ? odState.sourceRef.gpu_name : null,
                    auto_map_gpu,
                    initial_hospcode: odState.sourceRef?.hospcode || null,
                    initial_icode: odState.sourceRef?.icode || null,
                };
                const json = await odApi(storeUrl, 'POST', payload);
                $id('odInputName').value = '';
                $id('odInputGpu').value = '';
                clearSourceRef();
                toast(json.message || 'เพิ่มยา OPOH แล้ว');
                await loadOpohDrugs();
                mapState.loaded = false;
                window.dispatchEvent(new CustomEvent('opoh-drugs-updated'));
            } catch (err) {
                showOdError(err.message || 'ไม่สามารถเพิ่มรายการได้');
            }
        });

        // Action clicks inside Matrix table (cell jump, auto-map, jump all, edit, delete)
        async function runAutoMap(code) {
            const d = odState.drugs.find(x => x.drug_code === code);
            if (!d || !d.gpu_code) return;
            const ok = await Swal.fire({
                target: odModalEl,
                title: `Auto-Map ตาม GPU ${d.gpu_code}?`,
                html: `ระบบจะจับคู่รายการยาที่ยังไม่จับคู่ของทุก รพ. ที่มีรหัส <b>GPU ${esc(d.gpu_code)}</b> เข้ากับ <b>${esc(d.drug_code)}: ${esc(d.drug_name)}</b>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'ยืนยันจับคู่อัตโนมัติ',
                cancelButtonText: 'ยกเลิก',
            });
            if (!ok.isConfirmed) return;
            try {
                const json = await odApi(`${storeUrl}/${encodeURIComponent(code)}/auto-map-gpu`, 'POST');
                toast(json.message || 'จับคู่อัตโนมัติเรียบร้อย');
                await loadOpohDrugs();
                if ($id('od-tab-mapping').classList.contains('show')) await loadHospitalDrugs();
                else mapState.loaded = false;
                window.dispatchEvent(new CustomEvent('opoh-drugs-updated'));
            } catch (err) {
                showOdError(err.message);
            }
        }

        $id('odTbody').addEventListener('click', async e => {
            const cellBtn = e.target.closest('.od-cell-map');
            if (cellBtn) {
                const code = cellBtn.dataset.drugCode;
                const hc = cellBtn.dataset.hospcode;
                const d = odState.drugs.find(x => x.drug_code === code);
                const hasMapped = (d?.by_hosp?.[hc] || []).length > 0;
                const keyword = hasMapped ? '' : (d?.drug_name ? d.drug_name.split(/\s+/)[0] : '');
                jumpToMappingTab({
                    hospcode: hc,
                    drugCode: code,
                    status: hasMapped ? 'FOCUS_DRUG' : 'ALL',
                    search: keyword,
                });
                return;
            }

            const jumpBtn = e.target.closest('.od-jump-map-btn');
            if (jumpBtn) {
                const code = jumpBtn.dataset.code;
                const d = odState.drugs.find(x => x.drug_code === code);
                jumpToMappingTab({
                    hospcode: 'ALL',
                    drugCode: code,
                    status: (d?.item_cnt > 0 || d?.gpu_code) ? 'FOCUS_DRUG' : 'ALL',
                    search: (!d?.item_cnt && !d?.gpu_code && d?.drug_name) ? d.drug_name.split(/\s+/)[0] : '',
                });
                return;
            }

            const autoBtn = e.target.closest('.od-automap-btn');
            if (autoBtn) {
                await runAutoMap(autoBtn.dataset.code);
                return;
            }

            const editBtn = e.target.closest('.od-edit-btn');
            if (editBtn) {
                const code = editBtn.dataset.code;
                const d = odState.drugs.find(x => x.drug_code === code);
                if (!d) return;
                const specOpts = '<option value="">-- ทุกสาขา / ไม่ระบุ --</option>' +
                    odState.specialties.map(s => `<option value="${esc(s.spclty_code)}" ${s.spclty_code === d.spclty_code ? 'selected' : ''}>${esc(s.name)}</option>`).join('');
                const { value: formVal } = await Swal.fire({
                    target: odModalEl,
                    title: `แก้ไขยา OPOH (${code})`,
                    html: `<div class="text-start">
                        <label class="form-label small fw-bold">ชื่อยา OPOH</label>
                        <input id="swalOdName" class="form-control mb-2" value="${esc(d.drug_name)}">
                        <label class="form-label small fw-bold">รหัส GPU กลาง (ไม่บังคับ)</label>
                        <input id="swalOdGpu" class="form-control font-monospace mb-2" value="${esc(d.gpu_code || '')}" placeholder="เช่น 215620">
                        <label class="form-label small fw-bold">สาขาเฉพาะทาง</label>
                        <select id="swalOdSpclty" class="form-select">${specOpts}</select>
                    </div>`,
                    showCancelButton: true,
                    confirmButtonText: 'บันทึก',
                    cancelButtonText: 'ยกเลิก',
                    preConfirm: () => ({
                        drug_name: document.getElementById('swalOdName').value.trim(),
                        gpu_code: document.getElementById('swalOdGpu').value.trim() || null,
                        spclty_code: document.getElementById('swalOdSpclty').value || null,
                    }),
                });
                if (!formVal || !formVal.drug_name) return;
                try {
                    await odApi(`${storeUrl}/${encodeURIComponent(code)}`, 'PUT', formVal);
                    toast('แก้ไขเรียบร้อย');
                    await loadOpohDrugs();
                    mapState.loaded = false;
                    window.dispatchEvent(new CustomEvent('opoh-drugs-updated'));
                } catch (err) {
                    showOdError(err.message);
                }
                return;
            }

            const delBtn = e.target.closest('.od-del-btn');
            if (delBtn) {
                const code = delBtn.dataset.code;
                const d = odState.drugs.find(x => x.drug_code === code);
                const ok = await Swal.fire({
                    target: odModalEl,
                    title: `ลบ "${d ? d.drug_name : code}"?`,
                    text: 'รายการยาของ รพ. ที่จับคู่กับรหัสนี้จะถูกล้างการจับคู่ออก',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'ยืนยันลบ',
                    cancelButtonText: 'ยกเลิก',
                    confirmButtonColor: '#dc3545',
                });
                if (!ok.isConfirmed) return;
                try {
                    await odApi(`${storeUrl}/${encodeURIComponent(code)}`, 'DELETE');
                    toast('ลบเรียบร้อย');
                    await loadOpohDrugs();
                    mapState.loaded = false;
                    window.dispatchEvent(new CustomEvent('opoh-drugs-updated'));
                } catch (err) {
                    showOdError(err.message);
                }
            }
        });

        // Tab 2 controls
        $id('odFocusAutoMapBtn').addEventListener('click', () => runAutoMap($id('odFocusAutoMapBtn').dataset.code));
        $id('odFocusClearBtn').addEventListener('click', () => {
            mapState.focusDrugCode = '';
            if ($id('odMapStatus').value === 'FOCUS_DRUG') $id('odMapStatus').value = 'ALL';
            $id('odMapSearch').value = '';
            loadHospitalDrugs();
        });

        $id('odMapHosp').addEventListener('change', loadHospitalDrugs);
        $id('odMapStatus').addEventListener('change', loadHospitalDrugs);
        let mapSearchTimer = null;
        $id('odMapSearch').addEventListener('input', () => {
            clearTimeout(mapSearchTimer);
            mapSearchTimer = setTimeout(loadHospitalDrugs, 260);
        });

        odModalEl.querySelectorAll('th[data-map-sort]').forEach(th => {
            th.addEventListener('click', () => {
                const k = th.dataset.mapSort;
                if (mapState.sortKey === k) mapState.sortDir = mapState.sortDir === 'asc' ? 'desc' : 'asc';
                else { mapState.sortKey = k; mapState.sortDir = 'asc'; }
                renderMapTable();
            });
        });

        $id('odMapTbody').addEventListener('change', e => {
            const sel = e.target.closest('.od-map-select');
            if (!sel) return;
            const key = sel.dataset.key;
            const row = mapState.rows.find(r => mapRowKey(r) === key);
            if (!row) return;
            const orig = row.opoh_drug_code || '';
            if (sel.value === orig) delete mapState.changed[key];
            else mapState.changed[key] = sel.value;
            renderMapTable();
            updateMapDirtyUi();
        });

        $id('odMapTbody').addEventListener('click', async e => {
            const createBtn = e.target.closest('.od-create-from-row');
            if (createBtn) {
                const key = createBtn.dataset.key;
                const row = mapState.rows.find(r => mapRowKey(r) === key);
                if (!row) return;
                const cleanPart = v => {
                    const s = String(v ?? '').trim().replace(/^\*+\s*/, '').replace(/\s+/g, ' ');
                    return (!s || /^[-.]+$/.test(s)) ? '' : s;
                };
                const baseName = cleanPart(row.genericname) || cleanPart(row.name) || row.icode;
                const strPart = cleanPart(row.strength);
                const unitPart = cleanPart(row.units) === '1' ? '' : cleanPart(row.units);
                const nameParts = [baseName];
                if (strPart && !baseName.toLowerCase().includes(strPart.toLowerCase())) nameParts.push(strPart);
                if (unitPart && !nameParts.join(' ').toLowerCase().includes(unitPart.toLowerCase())) nameParts.push(unitPart);
                const defName = nameParts.join(' ');
                const specOpts = '<option value="">-- ทุกสาขา / ไม่ระบุ --</option>' +
                    (odState.specialties || []).map(s => `<option value="${esc(s.spclty_code)}">${esc(s.name)}</option>`).join('');
                const { value: formVal } = await Swal.fire({
                    target: odModalEl,
                    title: 'ตั้งเป็นยา OPOH กลางจังหวัด',
                    html: `<div class="text-start small">
                        <div class="alert alert-light border py-1.5 px-2.5 mb-2">
                            ต้นทาง: <b>${esc(row.hosp_name)}</b> • icode <code class="fw-bold">${esc(row.icode)}</code>
                            ${row.gpu_code ? `<br>GPU มาตรฐาน: <code class="fw-bold text-info">${esc(row.gpu_code)}</code> ${row.gpu_name ? '<span class="text-muted">(' + esc(row.gpu_name) + ')</span>' : ''}` : '<br><span class="text-muted">ยังไม่มีรหัส GPU</span>'}
                        </div>
                        <label class="form-label fw-bold mb-1">ชื่อยากลาง OPOH</label>
                        <input id="swalRowName" class="form-control form-control-sm mb-2" value="${esc(defName)}">
                        <label class="form-label fw-bold mb-1">สาขาเฉพาะทาง (ไม่บังคับ)</label>
                        <select id="swalRowSpclty" class="form-select form-select-sm mb-2">${specOpts}</select>
                        ${row.gpu_code ? `<div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" id="swalRowAutoGpu" checked>
                            <label class="form-check-label fw-semibold" for="swalRowAutoGpu">จับคู่อัตโนมัติให้ทุก รพ. อื่นในจังหวัดที่มี <code>GPU ${esc(row.gpu_code)}</code> ตรงกัน</label>
                        </div>` : ''}
                    </div>`,
                    showCancelButton: true,
                    confirmButtonText: 'เพิ่มและจับคู่เลย',
                    cancelButtonText: 'ยกเลิก',
                    confirmButtonColor: '#198754',
                    preConfirm: () => ({
                        drug_name: document.getElementById('swalRowName').value.trim(),
                        spclty_code: document.getElementById('swalRowSpclty').value || null,
                        gpu_code: row.gpu_code || null,
                        gpu_name: row.gpu_name || null,
                        auto_map_gpu: document.getElementById('swalRowAutoGpu') ? document.getElementById('swalRowAutoGpu').checked : false,
                        initial_hospcode: row.hospcode,
                        initial_icode: row.icode,
                    }),
                });
                if (!formVal || !formVal.drug_name) return;
                showOdError('');
                try {
                    const json = await odApi(storeUrl, 'POST', formVal);
                    toast(json.message || 'เพิ่มและจับคู่ยา OPOH แล้ว');
                    await Promise.all([loadOpohDrugs(), loadHospitalDrugs()]);
                    window.dispatchEvent(new CustomEvent('opoh-drugs-updated'));
                } catch (err) {
                    showOdError(err.message || 'ไม่สามารถเพิ่มยา OPOH ได้');
                }
                return;
            }

            const btn = e.target.closest('.od-quick-pick');
            if (!btn) return;
            const key = btn.dataset.key;
            const drugCode = btn.dataset.drug;
            const row = mapState.rows.find(r => mapRowKey(r) === key);
            if (!row) return;
            const orig = row.opoh_drug_code || '';
            if (drugCode === orig) delete mapState.changed[key];
            else mapState.changed[key] = drugCode;
            renderMapTable();
            updateMapDirtyUi();
        });

        $id('odMapSaveBtn').addEventListener('click', async () => {
            const entries = Object.entries(mapState.changed);
            if (!entries.length) return;
            const items = entries.map(([key, opoh_drug_code]) => {
                const [hospcode, icode] = key.split('::');
                return { hospcode, icode, opoh_drug_code: opoh_drug_code || null };
            });
            $id('odMapSaveBtn').disabled = true;
            try {
                const json = await odApi(mapUrl, 'PUT', { items });
                mapState.changed = {};
                toast(`บันทึกการจับคู่แล้ว ${json.updated ?? items.length} รายการ`);
                await Promise.all([loadOpohDrugs(), loadHospitalDrugs()]);
                window.dispatchEvent(new CustomEvent('opoh-drugs-updated'));
            } catch (err) {
                showOdError(err.message || 'ไม่สามารถบันทึกการจับคู่ได้');
            } finally {
                updateMapDirtyUi();
            }
        });

        // Excel Export Tab 1 (Provincial Matrix)
        $id('odExportExcel').addEventListener('click', () => {
            if (typeof XLSX === 'undefined') { alert('กรุณารอไลบรารี XLSX โหลดสักครู่'); return; }
            const hosps = odState.hospitals || [];
            const header = ['รหัส', 'ชื่อยา OPOH', 'สาขาเฉพาะทาง', 'GPU กลาง', 'ชื่อ GPU มาตรฐาน', 'สถานะตรวจ GPU', 'จำนวน รพ.', ...hosps.map(h => h.short_name)];
            const data = [header];
            odState.filtered.forEach(d => {
                data.push([
                    d.drug_code,
                    d.drug_name,
                    d.spclty_name || '-',
                    d.gpu_code || '-',
                    d.gpu_name || '-',
                    d.gpu_label || '-',
                    d.hosp_cnt,
                    ...hosps.map(h => {
                        const arr = (d.by_hosp && d.by_hosp[h.hospcode]) ? d.by_hosp[h.hospcode] : [];
                        return arr.map(x => `${x.icode}${x.gpu_code ? ' (GPU:' + x.gpu_code + ')' : ''}`).join(', ') || '-';
                    }),
                ]);
            });
            const ws = XLSX.utils.aoa_to_sheet(data);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Matrix_ยา_OPOH');
            XLSX.writeFile(wb, `Matrix_บัญชียา_OPOH_${new Date().toISOString().slice(0, 10)}.xlsx`);
        });

        // Excel Export Tab 2 (Hospital Drug Mapping)
        $id('odMapExportExcel').addEventListener('click', () => {
            if (typeof XLSX === 'undefined') { alert('กรุณารอไลบรารี XLSX โหลดสักครู่'); return; }
            const data = [['รหัส รพ.', 'โรงพยาบาล', 'icode', 'ชื่อยา', 'Generic Name', 'ความแรง', 'หน่วย', 'TMT', 'GPU', 'ชื่อ GPU', 'รหัส 24 หลัก', 'รหัสยา OPOH', 'ชื่อยา OPOH']];
            mapState.filtered.forEach(r => {
                const cur = currentMapOpoh(r);
                const dObj = cur ? mapState.opohDrugs.find(x => x.drug_code === cur) : null;
                data.push([
                    r.hospcode, r.hosp_name, r.icode, r.name || '', r.genericname || '',
                    r.strength || '', r.units || '', r.sks_drug_code || r.tmtid || '',
                    r.gpu_code || '', r.gpu_name || '', r.did || '',
                    cur || '', dObj ? dObj.drug_name : '',
                ]);
            });
            const ws = XLSX.utils.aoa_to_sheet(data);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'จับคู่ยา_OPOH');
            XLSX.writeFile(wb, `จับคู่ยา_OPOH_${$id('odMapHosp').value || 'ALL'}_${new Date().toISOString().slice(0, 10)}.xlsx`);
        });
    }
});
</script>
@endpush
