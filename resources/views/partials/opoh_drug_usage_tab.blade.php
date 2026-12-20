{{--
  Partial: แท็บรายงานการใช้ยา OPOH (ใช้ร่วมกันทั้งหน้า /web/opoh และ /manage/opoh)
  พารามิเตอร์:
    $isManageMode (bool) : true = หน้า /manage/opoh (คลิกตัวเลขดูรายเคสสดผ่าน Zero-Port ได้), false = หน้า /web/opoh (มีกราฟผู้บริหาร)
    $startDate (string)  : YYYY-MM-DD
    $endDate (string)    : YYYY-MM-DD
    $budgetYear (int)    : ปีงบประมาณ พ.ศ.
    $tabTriggerId (string) : ID ของปุ่มแท็บ เพื่อ lazy-load เมื่อเปิดแท็บครั้งแรก
--}}
@php
    $isManageMode = $isManageMode ?? false;
    $tabTriggerId = $tabTriggerId ?? ($isManageMode ? 'pills-admin-drugs-tab' : 'pills-drugs-tab');
    $startDate = $startDate ?? ($current_start ?? date('Y-m-01'));
    $endDate = $endDate ?? ($current_end ?? date('Y-m-d'));
    $budgetYear = $budgetYear ?? ($budget_year ?? ((int)date('n') >= 10 ? (int)date('Y') + 544 : (int)date('Y') + 543));
@endphp

<style>
.odu-sort-th {
    cursor: pointer;
    user-select: none;
    white-space: nowrap;
}
.odu-sort-th:hover {
    background-color: rgba(16, 185, 129, 0.08) !important;
    color: #047857 !important;
}
.odu-sort-th .odu-sort-ic {
    font-size: 0.72em;
    margin-left: 4px;
    opacity: 0.4;
}
.odu-sort-th.sort-active .odu-sort-ic {
    opacity: 1;
    color: #059669;
}
.odu-cell-btn {
    background: transparent;
    border: 0;
    padding: 2px 8px;
    border-radius: 999px;
    font-weight: 700;
    color: #047857;
    text-decoration: underline dotted;
    text-underline-offset: 3px;
    cursor: pointer;
    transition: all 0.15s ease;
}
.odu-cell-btn:hover {
    background: #059669;
    color: #ffffff;
    text-decoration: none;
}
</style>

<div id="opohDrugUsageRoot"
     data-report-url="{{ route('web.opoh.drug-usage') }}"
     data-live-url="{{ $isManageMode ? route('manage.opoh.drug-records') : '' }}"
     data-live-export-url="{{ $isManageMode ? route('manage.opoh.drug-records.export') : '' }}"
     data-manage-mode="{{ $isManageMode ? '1' : '0' }}"
     data-default-start="{{ $startDate }}"
     data-default-end="{{ $endDate }}"
     data-default-by="{{ $budgetYear }}"
     data-tab-trigger="{{ $tabTriggerId }}">

    {{-- แถบ Filter + สลับโหมดตัวเลข --}}
    <div class="p-3 rounded-4 border bg-light bg-opacity-75 mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="btn-group btn-group-sm" role="group" id="oduServiceBtns" title="ประเภทบริการ">
                    <button type="button" class="btn btn-success active fw-bold" data-svc="ALL">ทั้งหมด</button>
                    <button type="button" class="btn btn-outline-success fw-bold" data-svc="OPD">OPD</button>
                    <button type="button" class="btn btn-outline-success fw-bold" data-svc="IPD">IPD</button>
                </div>

                <div class="btn-group btn-group-sm" role="group" id="oduDoctorBtns" title="ผู้สั่งใช้ยา">
                    <button type="button" class="btn btn-primary active fw-bold" data-doc="ALL">ทุกแพทย์</button>
                    <button type="button" class="btn btn-outline-primary fw-bold" data-doc="OPOH">แพทย์ OPOH</button>
                    <button type="button" class="btn btn-outline-primary fw-bold" data-doc="LOCAL">แพทย์ รพช.</button>
                </div>

                <select class="form-select form-select-sm bg-white" id="oduPttypeFilter" style="width: 175px;">
                    <option value="all">สิทธิ: ทุกกลุ่มสิทธิ</option>
                    <option value="ucs_incup">UC ในจังหวัด</option>
                    <option value="ucs_outprov">UC ต่างจังหวัด</option>
                    <option value="ofc">ข้าราชการ (OFC)</option>
                    <option value="lgo">อปท. (LGO)</option>
                    <option value="sss">ประกันสังคม (SSS)</option>
                    <option value="other">อื่นๆ / ชำระเงิน</option>
                </select>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="small text-secondary fw-semibold">ตัวเลขราย รพ.:</span>
                <div class="btn-group btn-group-sm" role="group" id="oduMetricBtns">
                    <button type="button" class="btn btn-dark active fw-bold" data-metric="price">มูลค่าขาย (฿)</button>
                    <button type="button" class="btn btn-outline-dark fw-bold" data-metric="cost">ต้นทุน (฿)</button>
                    <button type="button" class="btn btn-outline-dark fw-bold" data-metric="qty">หน่วย (qty)</button>
                    <button type="button" class="btn btn-outline-dark fw-bold" data-metric="cases">เคส</button>
                </div>
                <button type="button" class="btn btn-light border btn-sm rounded-pill px-2.5" id="oduRefreshBtn" title="โหลดข้อมูลใหม่">
                    <i class="fa-solid fa-rotate-right"></i>
                </button>
            </div>
        </div>
    </div>

    {{-- Alert แจ้งเตือน / Loading --}}
    <div id="oduAlert" class="alert alert-warning py-2 small d-none"></div>
    <div id="oduLoader" class="text-center py-5 d-none">
        <div class="spinner-border text-success" role="status"></div>
        <div class="small text-secondary mt-2 fw-semibold">กำลังโหลดรายงานการใช้ยา OPOH...</div>
    </div>

    <div id="oduContent">
        {{-- KPI Cards 4 ใบ --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="p-3 rounded-4 border bg-white shadow-xs h-100">
                    <div class="text-secondary small fw-semibold"><i class="fa-solid fa-pills text-success me-1"></i>ยา OPOH ที่มีการใช้ (รพช.)</div>
                    <div class="fs-4 fw-bold text-dark mt-1" id="oduKpiDrugs">-</div>
                    <div class="text-muted" style="font-size: 0.74rem;" id="oduKpiDrugsSub">จากบัญชียาทั้งหมด - รายการ</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="p-3 rounded-4 border bg-white shadow-xs h-100">
                    <div class="text-secondary small fw-semibold"><i class="fa-solid fa-hospital-user text-primary me-1"></i>จำนวนเคสรับยา (รพช.)</div>
                    <div class="fs-4 fw-bold text-primary mt-1" id="oduKpiCases">-</div>
                    <div class="text-muted" style="font-size: 0.74rem;" id="oduKpiCasesSub">OPD - | IPD -</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="p-3 rounded-4 border bg-white shadow-xs h-100">
                    <div class="text-secondary small fw-semibold"><i class="fa-solid fa-boxes-stacked text-info me-1"></i>ปริมาณหน่วยรวม (รพช.)</div>
                    <div class="fs-4 fw-bold text-info mt-1" id="oduKpiQty">-</div>
                    <div class="text-muted" style="font-size: 0.74rem;" id="oduKpiQtySub">สั่งจ่าย - ครั้ง</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="p-3 rounded-4 border bg-white shadow-xs h-100">
                    <div class="text-secondary small fw-semibold"><i class="fa-solid fa-baht-sign text-success me-1"></i>มูลค่ารวม รพช. (ขาย / ต้นทุน)</div>
                    <div class="fs-4 fw-bold text-success mt-1" id="oduKpiPrice">-</div>
                    <div class="text-muted" style="font-size: 0.74rem;" id="oduKpiCostSub">ต้นทุนรวม ฿0.00</div>
                </div>
            </div>
        </div>

        @if(!$isManageMode)
        {{-- กราฟแนวโน้มรายเดือน + Top 5 ยา OPOH (เฉพาะหน้า /web/opoh) --}}
        <div class="row g-3 mb-3">
            <div class="col-12 col-lg-7">
                <div class="p-3 rounded-4 border bg-white shadow-xs h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="fa-solid fa-chart-column text-success me-1.5"></i>แนวโน้มการใช้ยา OPOH รายเดือน (รพช.)
                        </h6>
                        <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-2.5" id="oduChartYearBadge">ปีงบ {{ $budgetYear }}</span>
                    </div>
                    <div style="height: 260px; position: relative;">
                        <canvas id="oduMonthlyChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-5">
                <div class="p-3 rounded-4 border bg-white shadow-xs h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="fa-solid fa-ranking-star text-warning me-1.5"></i>5 อันดับยา OPOH มูลค่าสูงสุด (รพช.)
                        </h6>
                        <span class="badge bg-warning bg-opacity-10 text-dark rounded-pill px-2.5">Top 5</span>
                    </div>
                    <div id="oduTopDrugsBox" class="mt-2"></div>
                </div>
            </div>
        </div>
        @endif

        {{-- ตารางที่ 1: รายตัวยา OPOH × ราย รพ. --}}
        <div class="p-3 rounded-4 border bg-white shadow-xs mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h6 class="fw-bold text-dark mb-0">
                        <i class="fa-solid fa-capsules text-success me-1.5"></i>สรุปการใช้ยา OPOH แยกรายตัวยา × รายโรงพยาบาล
                    </h6>
                    <div class="small text-muted" id="oduDrugTableSub">
                        @if($isManageMode)
                            คลิกที่ตัวเลขในคอลัมน์โรงพยาบาลเพื่อดึงรายเคสสดจาก HOSxP ผ่าน Agent (Zero-Port)
                        @else
                            แสดงเฉพาะรายการยาที่กำหนดในบัญชียา OPOH ของจังหวัด
                        @endif
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" class="form-control form-control-sm" id="oduDrugSearch" style="width: 210px;" placeholder="ค้นหารหัส / ชื่อยา / GPU...">
                    <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="oduExportDrugExcel">
                        <i class="bi bi-file-earmark-excel"></i> Excel
                    </button>
                </div>
            </div>

            <div class="table-responsive rounded-3 border">
                <table class="table table-sm table-hover align-middle mb-0" id="oduDrugTable">
                    <thead class="table-light" id="oduDrugThead"></thead>
                    <tbody id="oduDrugTbody"></tbody>
                    <tfoot class="table-success fw-bold" id="oduDrugTfoot"></tfoot>
                </table>
            </div>
        </div>

        {{-- ตารางที่ 2: สรุปแยกตาม 6 กลุ่มสิทธิการรักษา × ราย รพ. (สำหรับชดเชยยา OPOH) --}}
        <div class="p-3 rounded-4 border bg-white shadow-xs">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h6 class="fw-bold text-dark mb-0">
                        <i class="fa-solid fa-scale-balanced text-primary me-1.5"></i>สรุปการใช้ยา OPOH แยกตามกลุ่มสิทธิการรักษา (สำหรับคำนวณงบชดเชยยา OPOH)
                    </h6>
                    <div class="small text-muted">จำแนกตาม 6 กลุ่มสิทธิมาตรฐานเดียวกับรายงานหมวดค่ารักษาพยาบาล</div>
                </div>
                <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="oduExportPttypeExcel">
                    <i class="bi bi-file-earmark-excel"></i> Excel
                </button>
            </div>

            <div class="table-responsive rounded-3 border">
                <table class="table table-sm table-hover align-middle mb-0" id="oduPttypeTable">
                    <thead class="table-light" id="oduPttypeThead"></thead>
                    <tbody id="oduPttypeTbody"></tbody>
                    <tfoot class="table-primary fw-bold" id="oduPttypeTfoot"></tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

@if($isManageMode)
{{-- Modal ดูรายเคสการใช้ยา OPOH สดจาก Agent (Zero-Port) --}}
<div class="modal fade" id="opohDrugRecordsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-2 pt-3 px-4 align-items-start">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-2.5 py-1 fw-bold">
                            <i class="fa-solid fa-pills me-1"></i>รายเคสการใช้ยา OPOH (สดจาก HOSxP)
                        </span>
                        <span id="oduLiveHospBadge" class="badge bg-light text-dark border rounded-pill px-2.5 py-1 fw-semibold">-</span>
                        <span class="badge bg-warning bg-opacity-10 text-dark border border-warning border-opacity-25 rounded-pill px-2.5 py-1">
                            <i class="fa-solid fa-user-shield me-1"></i>PDPA — ไม่เก็บข้อมูลผู้ป่วยบนเซิร์ฟเวอร์กลาง
                        </span>
                    </div>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="oduLiveTitle">-</h5>
                    <div class="text-muted small mt-0.5" id="oduLiveSubtitle">-</div>
                </div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-2">
                <div id="oduLiveAlert" class="alert alert-danger py-2 small d-none"></div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div id="oduLiveKpis" class="d-flex flex-wrap gap-1.5"></div>
                    <div class="d-flex align-items-center gap-2">
                        <input type="search" class="form-control form-control-sm" id="oduLiveSearch" style="width: 220px;" placeholder="ค้นหา HN AN ชื่อผู้ป่วย แพทย์...">
                        <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="oduLiveExportExcel">
                            <i class="bi bi-file-earmark-excel"></i> Excel
                        </button>
                        <a href="#" id="oduLiveExportCsv" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-bold">
                            <i class="fa-solid fa-file-csv me-1"></i>CSV
                        </a>
                    </div>
                </div>
                <div class="table-responsive border rounded-3" style="max-height: 55vh;">
                    <table class="table table-sm table-hover align-middle mb-0" id="oduLiveRecTable">
                        <thead class="table-light sticky-top">
                            <tr class="small text-secondary">
                                <th class="odu-sort-th" data-live-sort="rxdate">วันที่สั่ง <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th" data-live-sort="service_type">ประเภท <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th" data-live-sort="hn">HN / VN-AN <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th" data-live-sort="patient_name">ชื่อ-สกุลผู้ป่วย <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th" data-live-sort="drug_name">รายการยา (icode) <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th text-end" data-live-sort="qty">จำนวน <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th text-end" data-live-sort="sum_price">มูลค่าขาย (฿) <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th text-end" data-live-sort="sum_cost">ต้นทุน (฿) <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th" data-live-sort="pttype_name">สิทธิการรักษา <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                                <th class="odu-sort-th" data-live-sort="doctor_name">แพทย์ผู้สั่ง <i class="odu-sort-ic fa-solid fa-sort"></i></th>
                            </tr>
                        </thead>
                        <tbody id="oduLiveTbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 pb-3 px-4">
                <span class="small text-muted me-auto" id="oduLiveRowCount"></span>
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('opohDrugUsageRoot');
    if (!root) return;

    const reportUrl = root.dataset.reportUrl;
    const liveUrl = root.dataset.liveUrl || '';
    const liveExportUrl = root.dataset.liveExportUrl || '';
    const isManage = root.dataset.manageMode === '1';
    const triggerId = root.dataset.tabTrigger;

    const $id = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmtMoney = v => Number(v || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fmtNum = v => Number(v || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 });
    const fmtInt = v => Math.round(Number(v || 0)).toLocaleString('th-TH');
    const TH_SHORT_MONTHS = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const fmtThaiDateShort = d => {
        const s = String(d ?? '').trim();
        const m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (!m) return s || '-';
        const y = parseInt(m[1], 10);
        const mo = parseInt(m[2], 10);
        const day = parseInt(m[3], 10);
        const be = y > 2400 ? y : y + 543;
        return `${day} ${TH_SHORT_MONTHS[mo] || m[2]} ${be}`;
    };

    const cmp = (a, b, isNum, dir) => {
        const av = a ?? '', bv = b ?? '';
        if ((av === '' || av === null) && (bv === '' || bv === null)) return 0;
        if (av === '' || av === null) return 1;
        if (bv === '' || bv === null) return -1;
        const c = isNum ? ((Number(av) || 0) - (Number(bv) || 0)) : String(av).localeCompare(String(bv), 'th', { numeric: true, sensitivity: 'base' });
        return dir === 'desc' ? -c : c;
    };

    const st = {
        loaded: false,
        svc: 'ALL',
        doc: 'ALL',
        pttype: 'all',
        metric: 'price', // price | cost | qty | cases
        data: null,
        drugSort: { key: 'total_price', dir: 'desc' },
        ptSort: { key: 'total_price', dir: 'desc' },
        chart: null,
        liveRows: [],
        liveFiltered: [],
        liveSort: { key: 'rxdate', dir: 'desc' },
        liveCtx: null,
    };

    const getDateRange = () => {
        const sEl = document.getElementById('start_date');
        const eEl = document.getElementById('end_date');
        const bEl = document.getElementById('budget_year_select');
        return {
            start_date: (sEl && sEl.value) ? sEl.value : root.dataset.defaultStart,
            end_date: (eEl && eEl.value) ? eEl.value : root.dataset.defaultEnd,
            budget_year: (bEl && bEl.value) ? bEl.value : root.dataset.defaultBy,
        };
    };

    const fmtMetricCell = (obj, metric) => {
        if (!obj) return '-';
        const v = Number(obj[metric] || 0);
        if (v === 0) return '-';
        if (metric === 'price' || metric === 'cost') return fmtMoney(v);
        if (metric === 'cases') return fmtInt(v);
        return fmtNum(v);
    };

    function renderKpisAndCharts() {
        const d = st.data;
        if (!d) return;
        const k = d.kpi || {};
        $id('oduKpiDrugs').textContent = `${fmtInt(k.used_drugs)} รายการ`;
        $id('oduKpiDrugsSub').textContent = `จากบัญชียา OPOH ทั้งหมด ${fmtInt(k.total_drugs)} รายการ`;
        $id('oduKpiCases').textContent = `${fmtInt(k.case_count)} เคส`;
        $id('oduKpiCasesSub').textContent = `OPD ${fmtInt(k.opd_cases)} | IPD ${fmtInt(k.ipd_cases)}`;
        $id('oduKpiQty').textContent = fmtNum(k.total_qty);
        $id('oduKpiQtySub').textContent = `สั่งจ่ายรวม ${fmtInt(k.rx_count)} ครั้ง`;
        $id('oduKpiPrice').textContent = `฿${fmtMoney(k.total_price)}`;
        $id('oduKpiCostSub').textContent = `ต้นทุนรวม ฿${fmtMoney(k.total_cost)}`;

        if (!isManage && typeof Chart !== 'undefined' && $id('oduMonthlyChart')) {
            const mt = d.monthly_trend || {};
            if ($id('oduChartYearBadge')) $id('oduChartYearBadge').textContent = `ปีงบ ${d.budget_year || ''}`;
            const seriesKey = st.metric === 'cost' ? 'cost' : (st.metric === 'qty' ? 'qty' : 'price');
            const metricLabel = seriesKey === 'cost' ? 'ต้นทุน (บาท)' : (seriesKey === 'qty' ? 'จำนวนหน่วย (qty)' : 'มูลค่าขาย (บาท)');

            if (st.chart) st.chart.destroy();
            st.chart = new Chart($id('oduMonthlyChart').getContext('2d'), {
                type: 'bar',
                data: {
                    labels: mt.labels || [],
                    datasets: (mt.datasets || []).map(ds => ({
                        label: ds.label,
                        data: ds[seriesKey] || [],
                        backgroundColor: ds.color,
                        borderRadius: 4,
                        stack: 'hosps',
                    })),
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top', labels: { boxWidth: 10, font: { size: 11 } } },
                        tooltip: {
                            callbacks: {
                                label: ctx => `${ctx.dataset.label}: ${seriesKey === 'qty' ? fmtNum(ctx.raw) : '฿' + fmtMoney(ctx.raw)}`,
                            },
                        },
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false } },
                        y: { stacked: true, beginAtZero: true, title: { display: true, text: metricLabel, font: { size: 11 } } },
                    },
                },
            });

            // Top 5 Drugs
            const top = d.top_drugs || [];
            const box = $id('oduTopDrugsBox');
            if (!top.length) {
                box.innerHTML = '<div class="text-center text-muted py-5 small"><i class="fa-solid fa-pills fa-2x opacity-25 mb-2 d-block"></i>ยังไม่มีข้อมูลการใช้ยา OPOH ในช่วงที่เลือก</div>';
            } else {
                const maxVal = Math.max(...top.map(x => Number(x.total_price || 0)), 1);
                box.innerHTML = top.map((t, i) => {
                    const pct = Math.max(4, Math.round((Number(t.total_price || 0) * 100) / maxVal));
                    return `<div class="mb-2.5">
                        <div class="d-flex justify-content-between align-items-baseline small">
                            <span class="fw-semibold text-dark text-truncate me-2"><span class="badge bg-success bg-opacity-10 text-success me-1">#${i + 1}</span>${esc(t.drug_name)}</span>
                            <span class="font-monospace fw-bold text-success text-nowrap">฿${fmtMoney(t.total_price)}</span>
                        </div>
                        <div class="d-flex justify-content-between text-muted" style="font-size: 0.72rem;">
                            <span>หน่วย: ${fmtNum(t.total_qty)} • เคส: ${fmtInt(t.total_cases)}</span>
                            <span>ต้นทุน: ฿${fmtMoney(t.total_cost)}</span>
                        </div>
                        <div class="progress mt-1" style="height: 6px;">
                            <div class="progress-bar bg-success" style="width: ${pct}%;"></div>
                        </div>
                    </div>`;
                }).join('');
            }
        }
    }

    function renderDrugTable() {
        const d = st.data;
        if (!d) return;
        const hosps = d.hospitals?.community || [];
        const hubCode = d.hospitals?.hub_code || '';
        const hubName = d.hospitals?.hub_name || 'รพ.แม่ข่าย';
        const q = ($id('oduDrugSearch').value || '').trim().toLowerCase();

        let rows = (d.drug_matrix || []).filter(r => {
            if (!q) return true;
            return [r.drug_code, r.drug_name, r.gpu_code, r.spclty_name].some(v => String(v ?? '').toLowerCase().includes(q));
        });

        const sk = st.drugSort.key, sd = st.drugSort.dir;
        rows.sort((a, b) => {
            if (sk.startsWith('hosp_')) {
                const hc = sk.slice(5);
                return cmp(a.by_hosp?.[hc]?.[st.metric] || 0, b.by_hosp?.[hc]?.[st.metric] || 0, true, sd);
            }
            if (sk === 'hub') return cmp(a.hub?.[st.metric] || 0, b.hub?.[st.metric] || 0, true, sd);
            const isNum = ['total_cases', 'total_qty', 'total_price', 'total_cost'].includes(sk);
            return cmp(a[sk], b[sk], isNum, sd);
        });

        const th = (key, label, cls = '') => {
            const active = sk === key;
            const ic = active ? (sd === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort';
            return `<th class="odu-sort-th ${cls} ${active ? 'sort-active' : ''}" data-drug-sort="${esc(key)}">${esc(label)}<i class="odu-sort-ic fa-solid ${ic}"></i></th>`;
        };

        $id('oduDrugThead').innerHTML = `<tr class="small text-secondary">
            ${th('drug_code', 'รหัส')}
            ${th('drug_name', 'ชื่อยา OPOH')}
            ${th('spclty_name', 'สาขา')}
            ${th('total_cases', 'เคส', 'text-end')}
            ${th('total_qty', 'หน่วย', 'text-end')}
            ${th('total_price', 'มูลค่าขาย (฿)', 'text-end')}
            ${th('total_cost', 'ต้นทุน (฿)', 'text-end')}
            ${hosps.map(h => th('hosp_' + h.hospcode, h.short_name, 'text-end')).join('')}
            ${th('hub', hubName, 'text-end bg-light border-start')}
        </tr>`;

        const colCount = 8 + hosps.length;
        if (!rows.length) {
            $id('oduDrugTbody').innerHTML = `<tr><td colspan="${colCount}" class="text-center py-4 text-muted small">ยังไม่มีรายการยา OPOH หรือยังไม่มีข้อมูลการซิงก์การใช้ยาจาก Agent</td></tr>`;
            $id('oduDrugTfoot').innerHTML = '';
            return;
        }

        const totals = { cases: 0, qty: 0, price: 0, cost: 0, byHosp: {}, hub: { cases: 0, qty: 0, price: 0, cost: 0 } };
        hosps.forEach(h => totals.byHosp[h.hospcode] = { cases: 0, qty: 0, price: 0, cost: 0 });

        $id('oduDrugTbody').innerHTML = rows.map(r => {
            totals.cases += r.total_cases;
            totals.qty += r.total_qty;
            totals.price += r.total_price;
            totals.cost += r.total_cost;
            ['cases', 'qty', 'price', 'cost'].forEach(k => totals.hub[k] += (r.hub?.[k] || 0));

            const hCells = hosps.map(h => {
                const cell = r.by_hosp?.[h.hospcode];
                if (cell) {
                    ['cases', 'qty', 'price', 'cost'].forEach(k => totals.byHosp[h.hospcode][k] += (cell[k] || 0));
                }
                const txt = fmtMetricCell(cell, st.metric);
                if (txt === '-') return '<td class="text-end text-muted">-</td>';
                const tip = `${h.short_name} | เคส: ${fmtInt(cell.cases)} | หน่วย: ${fmtNum(cell.qty)} | ขาย: ฿${fmtMoney(cell.price)} | ต้นทุน: ฿${fmtMoney(cell.cost)}`;
                if (isManage) {
                    return `<td class="text-end text-nowrap"><button type="button" class="odu-cell-btn" data-hosp="${esc(h.hospcode)}" data-drug="${esc(r.drug_code)}" data-pt="all" title="${esc(tip)}">${txt}</button></td>`;
                }
                return `<td class="text-end font-monospace text-nowrap" title="${esc(tip)}">${txt}</td>`;
            }).join('');

            const hubTxt = fmtMetricCell(r.hub, st.metric);
            const hubTip = `${hubName} | เคส: ${fmtInt(r.hub?.cases)} | หน่วย: ${fmtNum(r.hub?.qty)} | ขาย: ฿${fmtMoney(r.hub?.price)} | ต้นทุน: ฿${fmtMoney(r.hub?.cost)}`;
            const hubCell = (isManage && hubTxt !== '-')
                ? `<td class="text-end bg-light border-start text-nowrap"><button type="button" class="odu-cell-btn text-secondary" data-hosp="${esc(hubCode)}" data-drug="${esc(r.drug_code)}" data-pt="all" title="${esc(hubTip)}">${hubTxt}</button></td>`
                : `<td class="text-end bg-light border-start font-monospace text-secondary text-nowrap" title="${esc(hubTip)}">${hubTxt}</td>`;

            return `<tr class="small">
                <td class="font-monospace fw-bold text-success">${esc(r.drug_code)}</td>
                <td>
                    <div class="fw-semibold text-dark">${esc(r.drug_name)}</div>
                    ${r.gpu_code ? `<span class="text-muted font-monospace" style="font-size:0.7rem;">GPU: ${esc(r.gpu_code)}</span>` : ''}
                </td>
                <td>${r.spclty_name ? `<span class="badge rounded-pill" style="background:${esc(r.spclty_color)}18; color:${esc(r.spclty_color)};">${esc(r.spclty_name)}</span>` : '<span class="text-muted">-</span>'}</td>
                <td class="text-end font-monospace">${fmtInt(r.total_cases)}</td>
                <td class="text-end font-monospace">${fmtNum(r.total_qty)}</td>
                <td class="text-end font-monospace fw-semibold text-success">${fmtMoney(r.total_price)}</td>
                <td class="text-end font-monospace text-secondary">${fmtMoney(r.total_cost)}</td>
                ${hCells}
                ${hubCell}
            </tr>`;
        }).join('');

        $id('oduDrugTfoot').innerHTML = `<tr class="small">
            <td colspan="3" class="fw-bold">รวมทั้งหมด รพช. (${hosps.length} แห่ง)</td>
            <td class="text-end font-monospace">${fmtInt(totals.cases)}</td>
            <td class="text-end font-monospace">${fmtNum(totals.qty)}</td>
            <td class="text-end font-monospace">${fmtMoney(totals.price)}</td>
            <td class="text-end font-monospace">${fmtMoney(totals.cost)}</td>
            ${hosps.map(h => `<td class="text-end font-monospace">${fmtMetricCell(totals.byHosp[h.hospcode], st.metric)}</td>`).join('')}
            <td class="text-end font-monospace bg-light border-start text-secondary">${fmtMetricCell(totals.hub, st.metric)}</td>
        </tr>`;
    }

    function renderPttypeTable() {
        const d = st.data;
        if (!d) return;
        const hosps = d.hospitals?.community || [];
        const hubCode = d.hospitals?.hub_code || '';
        const hubName = d.hospitals?.hub_name || 'รพ.แม่ข่าย';

        let rows = (d.pttype_summary || []).slice();
        const sk = st.ptSort.key, sd = st.ptSort.dir;
        rows.sort((a, b) => {
            if (sk.startsWith('hosp_')) {
                const hc = sk.slice(5);
                return cmp(a.by_hosp?.[hc]?.[st.metric] || 0, b.by_hosp?.[hc]?.[st.metric] || 0, true, sd);
            }
            if (sk === 'hub') return cmp(a.hub?.[st.metric] || 0, b.hub?.[st.metric] || 0, true, sd);
            const isNum = ['total_cases', 'total_qty', 'total_price', 'total_cost'].includes(sk);
            return cmp(a[sk], b[sk], isNum, sd);
        });

        const th = (key, label, cls = '') => {
            const active = sk === key;
            const ic = active ? (sd === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort';
            return `<th class="odu-sort-th ${cls} ${active ? 'sort-active' : ''}" data-pt-sort="${esc(key)}">${esc(label)}<i class="odu-sort-ic fa-solid ${ic}"></i></th>`;
        };

        $id('oduPttypeThead').innerHTML = `<tr class="small text-secondary">
            ${th('group_name', 'กลุ่มสิทธิการรักษา')}
            ${th('total_cases', 'เคส', 'text-end')}
            ${th('total_qty', 'หน่วย', 'text-end')}
            ${th('total_price', 'มูลค่าขาย (฿)', 'text-end')}
            ${th('total_cost', 'ต้นทุน (฿)', 'text-end')}
            ${hosps.map(h => th('hosp_' + h.hospcode, h.short_name, 'text-end')).join('')}
            ${th('hub', hubName, 'text-end bg-light border-start')}
        </tr>`;

        const totals = { cases: 0, qty: 0, price: 0, cost: 0, byHosp: {}, hub: { cases: 0, qty: 0, price: 0, cost: 0 } };
        hosps.forEach(h => totals.byHosp[h.hospcode] = { cases: 0, qty: 0, price: 0, cost: 0 });

        $id('oduPttypeTbody').innerHTML = rows.map(r => {
            totals.cases += r.total_cases;
            totals.qty += r.total_qty;
            totals.price += r.total_price;
            totals.cost += r.total_cost;
            ['cases', 'qty', 'price', 'cost'].forEach(k => totals.hub[k] += (r.hub?.[k] || 0));

            const hCells = hosps.map(h => {
                const cell = r.by_hosp?.[h.hospcode];
                if (cell) ['cases', 'qty', 'price', 'cost'].forEach(k => totals.byHosp[h.hospcode][k] += (cell[k] || 0));
                const txt = fmtMetricCell(cell, st.metric);
                if (txt === '-') return '<td class="text-end text-muted">-</td>';
                const tip = `${r.group_name} • ${h.short_name} | เคส: ${fmtInt(cell.cases)} | ขาย: ฿${fmtMoney(cell.price)} | ต้นทุน: ฿${fmtMoney(cell.cost)}`;
                if (isManage) {
                    return `<td class="text-end text-nowrap"><button type="button" class="odu-cell-btn" data-hosp="${esc(h.hospcode)}" data-drug="ALL" data-pt="${esc(r.group_code)}" title="${esc(tip)}">${txt}</button></td>`;
                }
                return `<td class="text-end font-monospace text-nowrap" title="${esc(tip)}">${txt}</td>`;
            }).join('');

            const hubTxt = fmtMetricCell(r.hub, st.metric);
            const hubCell = (isManage && hubTxt !== '-')
                ? `<td class="text-end bg-light border-start text-nowrap"><button type="button" class="odu-cell-btn text-secondary" data-hosp="${esc(hubCode)}" data-drug="ALL" data-pt="${esc(r.group_code)}">${hubTxt}</button></td>`
                : `<td class="text-end bg-light border-start font-monospace text-secondary text-nowrap">${hubTxt}</td>`;

            return `<tr class="small">
                <td class="fw-semibold text-dark">${esc(r.group_name)}</td>
                <td class="text-end font-monospace">${fmtInt(r.total_cases)}</td>
                <td class="text-end font-monospace">${fmtNum(r.total_qty)}</td>
                <td class="text-end font-monospace fw-semibold text-primary">${fmtMoney(r.total_price)}</td>
                <td class="text-end font-monospace text-secondary">${fmtMoney(r.total_cost)}</td>
                ${hCells}
                ${hubCell}
            </tr>`;
        }).join('');

        $id('oduPttypeTfoot').innerHTML = `<tr class="small">
            <td class="fw-bold">รวมทุกสิทธิ รพช.</td>
            <td class="text-end font-monospace">${fmtInt(totals.cases)}</td>
            <td class="text-end font-monospace">${fmtNum(totals.qty)}</td>
            <td class="text-end font-monospace">${fmtMoney(totals.price)}</td>
            <td class="text-end font-monospace">${fmtMoney(totals.cost)}</td>
            ${hosps.map(h => `<td class="text-end font-monospace">${fmtMetricCell(totals.byHosp[h.hospcode], st.metric)}</td>`).join('')}
            <td class="text-end font-monospace bg-light border-start text-secondary">${fmtMetricCell(totals.hub, st.metric)}</td>
        </tr>`;
    }

    async function loadDrugUsage() {
        const range = getDateRange();
        $id('oduAlert').classList.add('d-none');
        $id('oduLoader').classList.remove('d-none');
        $id('oduContent').classList.add('opacity-50');
        try {
            const params = new URLSearchParams({
                start_date: range.start_date,
                end_date: range.end_date,
                budget_year: range.budget_year,
                service_type: st.svc,
                doctor_scope: st.doc,
                pttype_group: st.pttype,
            });
            const res = await fetch(`${reportUrl}?${params.toString()}`, { headers: { Accept: 'application/json' } });
            const json = await res.json();
            if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);
            st.data = json;
            st.loaded = true;
            if (json.has_table === false) {
                $id('oduAlert').textContent = 'ยังไม่มีตาราง opoh_drug_usage กรุณากด Upgrade Structure ที่หน้าตั้งค่าระบบก่อน';
                $id('oduAlert').classList.remove('d-none');
            }
            renderKpisAndCharts();
            renderDrugTable();
            renderPttypeTable();
        } catch (err) {
            $id('oduAlert').textContent = err.message || 'ไม่สามารถโหลดข้อมูลการใช้ยา OPOH ได้';
            $id('oduAlert').classList.remove('d-none');
        } finally {
            $id('oduLoader').classList.add('d-none');
            $id('oduContent').classList.remove('opacity-50');
        }
    }

    // Event bindings
    const triggerEl = document.getElementById(triggerId);
    if (triggerEl) {
        triggerEl.addEventListener('shown.bs.tab', () => {
            if (!st.loaded) loadDrugUsage();
        });
        if (triggerEl.classList.contains('active')) {
            loadDrugUsage();
        }
    }

    $id('oduServiceBtns').addEventListener('click', e => {
        const btn = e.target.closest('button[data-svc]');
        if (!btn) return;
        st.svc = btn.dataset.svc;
        $id('oduServiceBtns').querySelectorAll('button').forEach(b => {
            const on = b === btn;
            b.classList.toggle('btn-success', on);
            b.classList.toggle('btn-outline-success', !on);
            b.classList.toggle('active', on);
        });
        loadDrugUsage();
    });

    $id('oduDoctorBtns').addEventListener('click', e => {
        const btn = e.target.closest('button[data-doc]');
        if (!btn) return;
        st.doc = btn.dataset.doc;
        $id('oduDoctorBtns').querySelectorAll('button').forEach(b => {
            const on = b === btn;
            b.classList.toggle('btn-primary', on);
            b.classList.toggle('btn-outline-primary', !on);
            b.classList.toggle('active', on);
        });
        loadDrugUsage();
    });

    $id('oduPttypeFilter').addEventListener('change', () => {
        st.pttype = $id('oduPttypeFilter').value || 'all';
        loadDrugUsage();
    });

    $id('oduMetricBtns').addEventListener('click', e => {
        const btn = e.target.closest('button[data-metric]');
        if (!btn) return;
        st.metric = btn.dataset.metric;
        $id('oduMetricBtns').querySelectorAll('button').forEach(b => {
            const on = b === btn;
            b.classList.toggle('btn-dark', on);
            b.classList.toggle('btn-outline-dark', !on);
            b.classList.toggle('active', on);
        });
        renderKpisAndCharts();
        renderDrugTable();
        renderPttypeTable();
    });

    $id('oduRefreshBtn').addEventListener('click', loadDrugUsage);
    $id('oduDrugSearch').addEventListener('input', renderDrugTable);

    $id('oduDrugThead').addEventListener('click', e => {
        const th = e.target.closest('th[data-drug-sort]');
        if (!th) return;
        const k = th.dataset.drugSort;
        st.drugSort.dir = (st.drugSort.key === k && st.drugSort.dir === 'desc') ? 'asc' : 'desc';
        st.drugSort.key = k;
        renderDrugTable();
    });

    $id('oduPttypeThead').addEventListener('click', e => {
        const th = e.target.closest('th[data-pt-sort]');
        if (!th) return;
        const k = th.dataset.ptSort;
        st.ptSort.dir = (st.ptSort.key === k && st.ptSort.dir === 'desc') ? 'asc' : 'desc';
        st.ptSort.key = k;
        renderPttypeTable();
    });

    // Excel Exports
    $id('oduExportDrugExcel').addEventListener('click', () => {
        if (typeof XLSX === 'undefined') { alert('กรุณารอไลบรารี XLSX โหลดสักครู่'); return; }
        const wb = XLSX.utils.table_to_book($id('oduDrugTable'), { sheet: 'การใช้ยา_OPOH' });
        XLSX.writeFile(wb, `รายงานการใช้ยา_OPOH_${new Date().toISOString().slice(0, 10)}.xlsx`);
    });
    $id('oduExportPttypeExcel').addEventListener('click', () => {
        if (typeof XLSX === 'undefined') { alert('กรุณารอไลบรารี XLSX โหลดสักครู่'); return; }
        const wb = XLSX.utils.table_to_book($id('oduPttypeTable'), { sheet: 'ชดเชยยา_ตามสิทธิ' });
        XLSX.writeFile(wb, `สรุปการใช้ยา_OPOH_ตามสิทธิ_${new Date().toISOString().slice(0, 10)}.xlsx`);
    });

    // Live Zero-Port Drug Records Modal (เฉพาะ /manage/opoh)
    if (isManage && $id('opohDrugRecordsModal')) {
        const liveModalEl = $id('opohDrugRecordsModal');
        // ย้าย Modal ออกไปไว้ใต้ document.body เพื่อไม่ให้ถูก .glass-card (backdrop-filter) บังใต้ .modal-backdrop
        if (liveModalEl.parentElement !== document.body) {
            document.body.appendChild(liveModalEl);
        }

        function renderLiveTable() {
            const q = ($id('oduLiveSearch').value || '').trim().toLowerCase();
            let list = q
                ? st.liveRows.filter(r => [r.rxdate, r.hn, r.vn, r.an, r.patient_name, r.icode, r.drug_name, r.pttype_name, r.doctor_name].some(v => String(v ?? '').toLowerCase().includes(q)))
                : st.liveRows.slice();

            const sk = st.liveSort.key, sd = st.liveSort.dir;
            const isNum = ['qty', 'sum_price', 'sum_cost'].includes(sk);
            list.sort((a, b) => {
                if (sk === 'rxdate') {
                    return cmp(`${a.rxdate || ''} ${a.rxtime || ''}`, `${b.rxdate || ''} ${b.rxtime || ''}`, false, sd);
                }
                return cmp(a[sk], b[sk], isNum, sd);
            });
            st.liveFiltered = list;

            liveModalEl.querySelectorAll('th[data-live-sort]').forEach(th => {
                const active = th.dataset.liveSort === sk;
                th.classList.toggle('sort-active', active);
                const ic = th.querySelector('.odu-sort-ic');
                if (ic) ic.className = 'odu-sort-ic fa-solid ' + (active ? (sd === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort');
            });

            $id('oduLiveRowCount').textContent = `แสดง ${list.length.toLocaleString()} รายการ`;
            if (!list.length) {
                $id('oduLiveTbody').innerHTML = '<tr><td colspan="10" class="text-center py-4 text-muted small">ไม่พบรายการจ่ายยาในช่วงที่เลือก</td></tr>';
                return;
            }
            $id('oduLiveTbody').innerHTML = list.map(r => `<tr class="small">
                <td class="text-nowrap"><span class="fw-semibold text-dark">${esc(fmtThaiDateShort(r.rxdate))}</span> <span class="text-muted font-monospace">${esc(r.rxtime || '')}</span></td>
                <td><span class="badge ${r.service_type === 'IPD' ? 'bg-danger bg-opacity-10 text-danger' : 'bg-primary bg-opacity-10 text-primary'}">${esc(r.service_type)}</span></td>
                <td class="font-monospace text-nowrap">
                    <div class="fw-semibold">${esc(r.hn)}</div>
                    <div class="text-muted" style="font-size:0.7rem;">${r.an ? 'AN:' + esc(r.an) : 'VN:' + esc(r.vn)}</div>
                </td>
                <td class="text-nowrap">${esc(r.patient_name || '-')}</td>
                <td>
                    <div class="fw-semibold text-dark">${esc(r.drug_name || '-')}</div>
                    <div class="text-muted font-monospace" style="font-size:0.7rem;">${esc(r.icode)}</div>
                </td>
                <td class="text-end font-monospace text-nowrap">${fmtNum(r.qty)} <span class="text-muted">${esc(r.units || '')}</span></td>
                <td class="text-end font-monospace fw-semibold text-success">${fmtMoney(r.sum_price)}</td>
                <td class="text-end font-monospace text-secondary">${fmtMoney(r.sum_cost)}</td>
                <td class="small">${esc(r.pttype_name || '-')}</td>
                <td class="small">
                    ${esc(r.doctor_name || '-')}
                    ${r.is_opoh_doctor === 'Y' ? '<span class="badge bg-primary bg-opacity-10 text-primary ms-1" style="font-size:0.65rem;">OPOH</span>' : ''}
                </td>
            </tr>`).join('');
        }

        async function openLiveModal(hospcode, drugCode, ptGroup) {
            const range = getDateRange();
            const effPt = (ptGroup && ptGroup !== 'all') ? ptGroup : st.pttype;
            st.liveCtx = { hospcode, drugCode, effPt, range };
            $id('oduLiveAlert').classList.add('d-none');
            $id('oduLiveSearch').value = '';
            $id('oduLiveKpis').innerHTML = '';
            $id('oduLiveTitle').textContent = 'กำลังดึงรายเคสสดจาก HOSxP...';
            $id('oduLiveSubtitle').textContent = `ช่วงวันที่ ${fmtThaiDateShort(range.start_date)} ถึง ${fmtThaiDateShort(range.end_date)}`;
            $id('oduLiveHospBadge').textContent = hospcode;
            $id('oduLiveTbody').innerHTML = '<tr><td colspan="10" class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm text-success me-2"></div>กำลังติดต่อ Agent ของโรงพยาบาล...</td></tr>';

            const qParams = new URLSearchParams({
                hospcode,
                drug_code: drugCode || 'ALL',
                start_date: range.start_date,
                end_date: range.end_date,
                service_type: st.svc,
                pttype_group: effPt,
                doctor_scope: st.doc,
            });
            $id('oduLiveExportCsv').href = `${liveExportUrl}?${qParams.toString()}`;
            bootstrap.Modal.getOrCreateInstance(liveModalEl).show();

            try {
                const res = await fetch(`${liveUrl}?${qParams.toString()}`, { headers: { Accept: 'application/json' } });
                const json = await res.json();
                if (!res.ok || !json.success) throw new Error(json.message || 'ไม่สามารถดึงข้อมูลจาก Agent ได้');
                $id('oduLiveHospBadge').textContent = `${json.hosp_name || hospcode} (${hospcode})`;
                $id('oduLiveTitle').textContent = json.drug_name || 'ยา OPOH';
                const sm = json.summary || {};
                $id('oduLiveKpis').innerHTML = `
                    <span class="badge bg-primary bg-opacity-10 text-primary border px-2.5 py-1.5">เคส: <b>${fmtInt(sm.total_cases)}</b></span>
                    <span class="badge bg-info bg-opacity-10 text-info border px-2.5 py-1.5">สั่งจ่าย: <b>${fmtInt(sm.total_rows)}</b> ครั้ง</span>
                    <span class="badge bg-secondary bg-opacity-10 text-dark border px-2.5 py-1.5">หน่วยรวม: <b>${fmtNum(sm.total_qty)}</b></span>
                    <span class="badge bg-success bg-opacity-10 text-success border px-2.5 py-1.5">ขาย: <b>฿${fmtMoney(sm.total_price)}</b></span>
                    <span class="badge bg-warning bg-opacity-10 text-dark border px-2.5 py-1.5">ต้นทุน: <b>฿${fmtMoney(sm.total_cost)}</b></span>
                `;
                st.liveRows = json.rows || [];
                renderLiveTable();
            } catch (err) {
                $id('oduLiveAlert').textContent = err.message || 'Agent ออฟไลน์ หรือยังไม่ได้อัปเดตเวอร์ชัน';
                $id('oduLiveAlert').classList.remove('d-none');
                $id('oduLiveTbody').innerHTML = '';
            }
        }

        root.addEventListener('click', e => {
            const btn = e.target.closest('.odu-cell-btn');
            if (!btn) return;
            openLiveModal(btn.dataset.hosp, btn.dataset.drug, btn.dataset.pt);
        });

        $id('oduLiveSearch').addEventListener('input', renderLiveTable);
        liveModalEl.querySelectorAll('th[data-live-sort]').forEach(th => {
            th.addEventListener('click', () => {
                const k = th.dataset.liveSort;
                st.liveSort.dir = (st.liveSort.key === k && st.liveSort.dir === 'desc') ? 'asc' : 'desc';
                st.liveSort.key = k;
                renderLiveTable();
            });
        });

        $id('oduLiveExportExcel').addEventListener('click', () => {
            if (typeof XLSX === 'undefined') { alert('กรุณารอไลบรารี XLSX โหลดสักครู่'); return; }
            const data = [['วันที่สั่ง', 'เวลา', 'ประเภท', 'HN', 'VN', 'AN', 'ชื่อผู้ป่วย', 'icode', 'ชื่อยา', 'จำนวน', 'หน่วย', 'มูลค่าขาย (บาท)', 'ต้นทุน (บาท)', 'สิทธิ', 'แพทย์ผู้สั่ง', 'แพทย์ OPOH']];
            st.liveFiltered.forEach(r => {
                data.push([fmtThaiDateShort(r.rxdate), r.rxtime || '', r.service_type, r.hn, r.vn, r.an, r.patient_name, r.icode, r.drug_name, r.qty, r.units, r.sum_price, r.sum_cost, r.pttype_name, r.doctor_name, r.is_opoh_doctor === 'Y' ? 'ใช่' : 'ไม่ใช่']);
            });
            const ws = XLSX.utils.aoa_to_sheet(data);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'รายเคสยา_OPOH');
            XLSX.writeFile(wb, `รายเคสยา_OPOH_${st.liveCtx?.hospcode || ''}_${new Date().toISOString().slice(0, 10)}.xlsx`);
        });
    }
});
</script>
@endpush
