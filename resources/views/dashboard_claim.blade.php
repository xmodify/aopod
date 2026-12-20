@extends('layouts.app')

@section('title', 'ข้อมูลจัดเก็บรายได้ (Claim) | AOPOD')

@section('content')
@include('layouts.partials.dashboard_zones')

<style>
  .claim-mode-switch {
    display: inline-flex;
    background: #fff;
    border: 1px solid #cbd5e1;
    border-radius: 999px;
    padding: 3px;
    gap: 4px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .05);
  }
  .claim-mode-btn {
    border: 0;
    background: transparent;
    color: #475569;
    font-weight: 600;
    font-size: .9rem;
    padding: .42rem 1.15rem;
    border-radius: 999px;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
    white-space: nowrap;
  }
  .claim-mode-btn.active {
    background: #1d4ed8;
    color: #fff;
  }
  .claim-mode-btn:not(.active):hover {
    background: #f1f5f9;
    color: #0f172a;
  }

  .claim-scope-bar {
    background: #fff;
    border: 1px solid #dbeafe;
    border-radius: 14px;
    padding: .6rem .85rem;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .03);
  }
  .claim-scope-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .4rem;
  }
  .claim-scope-label {
    font-size: .78rem;
    font-weight: 700;
    color: #64748b;
    min-width: 74px;
  }

  .claim-chip {
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #334155;
    font-size: .8rem;
    font-weight: 600;
    padding: .28rem .8rem;
    border-radius: 999px;
    cursor: pointer;
    transition: all .15s ease;
    white-space: nowrap;
  }
  .claim-chip:hover {
    border-color: #0f766e;
    color: #0f766e;
    background: #f0fdfa;
  }
  .claim-chip-hosp.active {
    background: #0f766e;
    border-color: #0f766e;
    color: #fff;
  }

  .claim-kpi-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: .95rem 1.1rem;
    height: 100%;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .03);
  }
  .claim-kpi-label {
    font-size: .8rem;
    color: #64748b;
    font-weight: 600;
    margin-bottom: .3rem;
  }
  .claim-kpi-val {
    font-size: 1.5rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
  }
  .claim-kpi-sub {
    font-size: .78rem;
    color: #64748b;
    margin-top: .28rem;
  }

  .claim-panel {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 1rem 1.15rem;
    box-shadow: 0 2px 10px rgba(15, 23, 42, .03);
  }

  .claim-table {
    font-size: .85rem;
    margin-bottom: .25rem;
    font-variant-numeric: tabular-nums;
  }
  .claim-table thead th {
    background: #d9e8fb;
    color: #1e40af;
    font-weight: 600;
    white-space: nowrap;
    border-bottom: 1px solid #bfdbfe;
    vertical-align: middle;
  }
  .claim-table td {
    white-space: nowrap;
    vertical-align: middle;
    color: #1e293b;
  }
  .claim-table th:first-child,
  .claim-table td:first-child {
    position: sticky;
    left: 0;
    background: #fff;
    z-index: 1;
  }
  .claim-table thead th:first-child {
    background: #d9e8fb;
  }
  .claim-table tr.claim-row-cat td {
    background: #f1f5f9;
    color: #334155;
    font-weight: 700;
    font-size: .8rem;
  }
  .claim-table tr.claim-row-cat td:first-child {
    background: #f1f5f9;
  }
  .claim-table tr.claim-row-total td {
    background: #f8fafc;
    font-weight: 700;
    border-top: 2px solid #cbd5e1;
  }
  .claim-table tr.claim-row-total td:first-child {
    background: #f8fafc;
  }
  .claim-table tr.claim-clickable {
    cursor: pointer;
  }
  .claim-table tr.claim-clickable:hover td {
    background: #f0f7ff;
  }
  .claim-table tr.claim-selected td {
    background: #eff6ff !important;
    font-weight: 600;
  }

  .claim-pct-bar {
    display: inline-block;
    width: 44px;
    height: 6px;
    background: #e2e8f0;
    border-radius: 999px;
    overflow: hidden;
    vertical-align: middle;
    margin-right: 6px;
  }
  .claim-pct-bar > span {
    display: block;
    height: 100%;
    border-radius: 999px;
  }

  .claim-chart-wrap {
    position: relative;
    height: 260px;
  }
  .ipd-only { display: none; }
  .is-ipd .ipd-only { display: table-cell; }
  .is-ipd .ipd-only-inline { display: inline; }
  .ipd-only-inline { display: none; }
</style>

@php
  $thaiMonthNames = [
    1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
    5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
    9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
  ];
  $fiscalMonthOrder = [10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9];
@endphp

<!-- HEADER -->
<header class="py-3">
  <div class="container-fluid">
    <div class="row g-3 align-items-center">
      <div class="col-lg-6">
        <div class="d-flex align-items-center gap-3">
          <div class="bg-warning bg-opacity-10 rounded-3 p-2 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px; border: 1px solid rgba(245, 158, 11, 0.25);">
            <i class="bi bi-coin fs-4 text-warning"></i>
          </div>
          <div>
            <h4 class="fw-bold mb-0" style="color: #0f172a;">ข้อมูลจัดเก็บรายได้ (Claim)</h4>
            <p class="text-secondary small mb-0">Amnatcharoen One Province One Data · แหล่งข้อมูล RiMS</p>
          </div>
        </div>
      </div>
      <div class="col-lg-6 d-flex flex-wrap justify-content-lg-end align-items-center gap-3">
        <div class="claim-mode-switch" role="tablist" aria-label="ประเภทบริการ Claim">
          <button type="button" class="claim-mode-btn {{ $activeTab === 'opd' ? 'active' : '' }}" data-claim-tab="opd">
            <i class="fa-solid fa-stethoscope me-1"></i>ผู้ป่วยนอก (OPD)
          </button>
          <button type="button" class="claim-mode-btn {{ $activeTab === 'ipd' ? 'active' : '' }}" data-claim-tab="ipd">
            <i class="fa-solid fa-bed-pulse me-1"></i>ผู้ป่วยใน (IPD)
          </button>
        </div>
        <span class="text-secondary small">
          อัปเดตล่าสุด:
          @if($latestClaim)
            {{ \Carbon\Carbon::parse($latestClaim)->locale('th')->isoFormat('D MMM YYYY เวลา H:mm') }} น.
          @else
            ยังไม่มีข้อมูล
          @endif
        </span>
        <button type="button" class="btn btn-sm btn-glass-action" onclick="location.reload();">
          <i class="bi bi-arrow-clockwise"></i> โหลดใหม่
        </button>
      </div>
    </div>
  </div>
</header>

<!-- MAIN ZONE -->
<div id="claimRoot" class="zone zone-history {{ $activeTab === 'ipd' ? 'is-ipd' : '' }}">
  <div class="zone-head d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="fw-bold fs-6" id="claimZoneTitle">
      <i class="fa-solid fa-chart-column me-2"></i>สรุปการจัดเก็บรายได้ผู้ป่วยนอก (OPD) · {{ $yearName }}{{ $month ? ' เดือน' . $thaiMonthNames[$month] : '' }}
    </div>
    <form method="GET" action="{{ url()->current() }}" class="zone-filter">
      <input type="hidden" name="tab" id="claimTabInput" value="{{ $activeTab }}">
      <label>
        <i class="bi bi-calendar3"></i>
        <select name="budget_year" class="form-select form-select-sm" aria-label="ปีงบประมาณ">
          @foreach ($budget_year_select as $row)
            <option value="{{ $row->LEAVE_YEAR_ID }}" @selected((string)$row->LEAVE_YEAR_ID === (string)$budget_year)>
              {{ $row->LEAVE_YEAR_NAME }}
            </option>
          @endforeach
        </select>
      </label>
      <label>
        <i class="bi bi-calendar-month"></i>
        <select name="month" class="form-select form-select-sm" aria-label="เดือน">
          <option value="">ทั้งปีงบ</option>
          @foreach ($fiscalMonthOrder as $mNo)
            <option value="{{ $mNo }}" @selected($month === $mNo)>{{ $thaiMonthNames[$mNo] }}</option>
          @endforeach
        </select>
      </label>
      <button type="submit" class="btn btn-primary btn-sm">
        <i class="bi bi-search me-1"></i>ค้นหา
      </button>
    </form>
  </div>

  <div class="container-fluid">
    <!-- แถบเลือกหน่วยบริการแถวเดียว (ทั้งจังหวัด / 7 รพ.) -->
    <div class="claim-scope-bar mb-3">
      <div class="claim-scope-row" id="claimHospChips">
        <span class="claim-scope-label">หน่วยบริการ</span>
        <button type="button" class="claim-chip claim-chip-hosp active" data-hosp="ALL">ทั้งจังหวัด (7 รพ.)</button>
        @foreach ($hospitals as $h)
          <button type="button" class="claim-chip claim-chip-hosp" data-hosp="{{ $h['code'] }}">{{ $h['short'] }}</button>
        @endforeach
        <div class="d-flex align-items-center gap-2 ms-auto">
          <span class="small text-secondary" id="claimActiveFilterText">ทั้งจังหวัด · ทุกกองทุน</span>
          <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-none" id="claimResetFilterBtn">
            แสดงทุกกองทุน
          </button>
        </div>
      </div>
    </div>

    <!-- LAYER 1: 4 EXECUTIVE KPI CARDS (อัปเดตตามหน่วยบริการ + กองทุนที่เลือก) -->
    <div class="row g-3 mb-3">
      <div class="col-6 col-xl-3">
        <div class="claim-kpi-card">
          <div class="claim-kpi-label" id="kpiCaseLabel">ส่งเคลม / ทั้งหมด (ครั้ง)</div>
          <div class="claim-kpi-val">
            <span id="kpiCaseClaim">0</span>
            <span class="fs-6 fw-normal text-secondary">/ <span id="kpiCaseTotal">0</span></span>
          </div>
          <div class="claim-kpi-sub">
            อัตราการส่งเคลม <strong id="kpiClaimPct" class="text-primary">0.00%</strong>
            <span class="ipd-only-inline"> · AdjRW <strong id="kpiAdjrw">0.00</strong></span>
          </div>
        </div>
      </div>
      <div class="col-6 col-xl-3">
        <div class="claim-kpi-card">
          <div class="claim-kpi-label">ยอดเรียกเก็บ (บาท)</div>
          <div class="claim-kpi-val text-primary" id="kpiIncClaim">0.00</div>
          <div class="claim-kpi-sub">
            ค่ารักษารวม <strong id="kpiIncTotal">0.00</strong> บาท
          </div>
        </div>
      </div>
      <div class="col-6 col-xl-3">
        <div class="claim-kpi-card">
          <div class="claim-kpi-label">รับชดเชยจริงจาก STM (บาท)</div>
          <div class="claim-kpi-val text-success" id="kpiIncReceive">0.00</div>
          <div class="claim-kpi-sub">
            อัตราชดเชย <strong id="kpiRecPct" class="text-success">0.00%</strong>
            <span class="ipd-only-inline"> · <strong id="kpiRecPerRw">–</strong> บ./AdjRW</span>
          </div>
        </div>
      </div>
      <div class="col-6 col-xl-3">
        <div class="claim-kpi-card">
          <div class="claim-kpi-label">ส่วนต่าง (ชดเชย − เรียกเก็บ)</div>
          <div class="claim-kpi-val" id="kpiDiff">0.00</div>
          <div class="claim-kpi-sub" id="kpiUpdatedNote">เทียบกับยอดที่ส่งเคลมแล้ว</div>
        </div>
      </div>
    </div>

    <!-- LAYER 2A: ตารางเทียบ 7 โรงพยาบาล (แสดงเมื่อเลือก "ทั้งจังหวัด") -->
    <section class="mb-3" id="hospCompareSection">
      <div class="claim-panel">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <h6 class="fw-bold text-primary mb-0" id="hospCompareTitle">
            <i class="fa-solid fa-hospital me-2"></i>เทียบการจัดเก็บรายได้รายโรงพยาบาล
          </h6>
          <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="exportHospCompareBtn">
            <i class="bi bi-file-earmark-excel"></i> Excel
          </button>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle claim-table" id="hospCompareTable">
            <thead>
              <tr class="text-center">
                <th class="text-start">โรงพยาบาล</th>
                <th class="text-end" id="thHospCaseTotal">ทั้งหมด (ครั้ง)</th>
                <th class="text-end">ส่งเคลม</th>
                <th class="text-end">% ส่งเคลม</th>
                <th class="text-end ipd-only">AdjRW</th>
                <th class="text-end">ค่ารักษา (บาท)</th>
                <th class="text-end">เรียกเก็บ (บาท)</th>
                <th class="text-end">ชดเชยจริง (บาท)</th>
                <th class="text-end">ส่วนต่าง (บาท)</th>
                <th class="text-end">% ชดเชย</th>
                <th class="text-end ipd-only">ชดเชย/AdjRW</th>
              </tr>
            </thead>
            <tbody id="hospCompareBody"></tbody>
          </table>
        </div>
        <div class="small text-secondary mt-1">คลิกแถวโรงพยาบาลเพื่อเจาะดูข้อมูลของโรงพยาบาลนั้นทันที</div>
      </div>
    </section>

    <!-- LAYER 2B: ตารางสรุปแยกตามกองทุน / สิทธิ (อยู่เหนือกราฟ — คลิกกองทุนแล้วกราฟและรายเดือนด้านล่างเปลี่ยนตาม) -->
    <section class="mb-3">
      <div class="claim-panel">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <h6 class="fw-bold text-primary mb-0" id="fundTableTitle">
            <i class="fa-solid fa-layer-group me-2"></i>สรุปแยกตามกองทุน / สิทธิ
          </h6>
          <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="exportFundTableBtn">
            <i class="bi bi-file-earmark-excel"></i> Excel
          </button>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle claim-table" id="fundSummaryTable">
            <thead>
              <tr class="text-center">
                <th class="text-start">กองทุน / สิทธิ</th>
                <th class="text-end" id="thFundCaseTotal">ทั้งหมด (ครั้ง)</th>
                <th class="text-end">ส่งเคลม</th>
                <th class="text-end">% ส่งเคลม</th>
                <th class="text-end ipd-only">AdjRW</th>
                <th class="text-end">ค่ารักษา (บาท)</th>
                <th class="text-end">เรียกเก็บ (บาท)</th>
                <th class="text-end">ชดเชยจริง (บาท)</th>
                <th class="text-end">ส่วนต่าง (บาท)</th>
                <th class="text-end">% ชดเชย</th>
                <th class="text-end ipd-only">ชดเชย/AdjRW</th>
              </tr>
            </thead>
            <tbody id="fundSummaryBody"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- LAYER 3: กราฟและตารางรายเดือน (แสดงรายละเอียดรายเดือนด้านล่างตามหน่วยบริการและกองทุนที่เลือก) -->
    <section class="pb-2" id="hospMonthlySection">
      <div class="claim-panel">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <h6 class="fw-bold text-primary mb-0" id="monthlyTitle">แนวโน้มรายเดือน</h6>
            <div class="small text-secondary" id="monthlyUpdated">อัปเดตล่าสุด: –</div>
          </div>
        </div>

        <div class="claim-chart-wrap mb-3">
          <canvas id="claimMonthlyChart"></canvas>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 pt-2 border-top">
          <h6 class="fw-bold text-primary mb-0 small"><i class="fa-solid fa-table me-2"></i>ตารางสรุปรายเดือน</h6>
          <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="exportMonthlyBtn">
            <i class="bi bi-file-earmark-excel"></i> Excel
          </button>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle claim-table" id="monthlyTable">
            <thead>
              <tr class="text-center">
                <th class="text-start">เดือน</th>
                <th class="text-end" id="thMonthCaseTotal">ทั้งหมด (ครั้ง)</th>
                <th class="text-end">ส่งเคลม</th>
                <th class="text-end">% ส่งเคลม</th>
                <th class="text-end ipd-only">AdjRW</th>
                <th class="text-end">ค่ารักษา (บาท)</th>
                <th class="text-end">เรียกเก็บ (บาท)</th>
                <th class="text-end">ชดเชยจริง (บาท)</th>
                <th class="text-end">ส่วนต่าง (บาท)</th>
                <th class="text-end">% ชดเชย</th>
                <th class="text-end ipd-only">ชดเชย/AdjRW</th>
              </tr>
            </thead>
            <tbody id="monthlyTableBody"></tbody>
          </table>
        </div>
      </div>
    </section>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const DATA = @json($claimPayload);
  DATA.hospitals.forEach(h => { h.code = String(h.code); });

  const CATS_BY_TAB = {
    opd: [
      { key: 'all',   label: 'ทุกกองทุน' },
      { key: 'ucs',   label: 'บัตรทอง / กองทุนเฉพาะ' },
      { key: 'gov',   label: 'ข้าราชการ / อปท.' },
      { key: 'sss',   label: 'ประกันสังคม' },
      { key: 'other', label: 'ฟอกไต' },
    ],
    ipd: [
      { key: 'all', label: 'ทุกกองทุน' },
      { key: 'ucs', label: 'บัตรทอง / STP' },
      { key: 'gov', label: 'ข้าราชการ / อปท.' },
      { key: 'sss', label: 'ประกันสังคม' },
    ],
  };

  const state = {
    tab: DATA.activeTab === 'ipd' ? 'ipd' : 'opd',
    hosp: 'ALL', // 'ALL' = ทั้งจังหวัด หรือรหัส รพ. เช่น '10989'
    cat: 'all',
    fund: null,
  };

  let monthlyChart = null;
  let lastHospExport = { title: '', headers: [], rows: [] };
  let lastFundExport = { title: '', headers: [], rows: [] };
  let lastMonthExport = { title: '', headers: [], rows: [] };

  const fmtInt = n => Math.round(n || 0).toLocaleString('th-TH');
  const fmtMoney = n => (Number(n) || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const fmtRw = n => (Number(n) || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const fmtPct = (num, den) => den > 0 ? ((num / den) * 100).toFixed(2) + '%' : '–';

  function pctCellHtml(num, den, goodThreshold = 85) {
    if (!den) return '<span class="text-secondary">–</span>';
    const p = (num / den) * 100;
    const color = p >= goodThreshold ? '#16a34a' : (p >= 60 ? '#d97706' : '#dc2626');
    return `<span class="claim-pct-bar"><span style="width:${Math.min(100, p).toFixed(1)}%;background:${color};"></span></span><span style="color:${color};font-weight:600;">${p.toFixed(1)}%</span>`;
  }

  function diffHtml(rec, clm) {
    const d = (rec || 0) - (clm || 0);
    if (Math.abs(d) < 0.005) return '<span class="text-secondary">0.00</span>';
    const cls = d > 0 ? 'text-success fw-semibold' : 'text-danger fw-semibold';
    return `<span class="${cls}">${d > 0 ? '+' : ''}${fmtMoney(d)}</span>`;
  }

  function currentFunds() {
    return state.tab === 'ipd' ? DATA.ipdFunds : DATA.opdFunds;
  }

  function rawRows() {
    return state.tab === 'ipd' ? DATA.ipdRows : DATA.opdRows;
  }

  function matchesMonth(r) {
    return !DATA.month || r.m === DATA.month;
  }

  function matchesHosp(r) {
    return state.hosp === 'ALL' || String(r.h) === String(state.hosp);
  }

  function matchesFundFilter(r) {
    if (state.fund) return r.g === state.fund;
    if (state.cat === 'all') return true;
    const meta = currentFunds()[r.g];
    return meta ? meta.cat === state.cat : false;
  }

  function emptyAgg() {
    return { ct: 0, cc: 0, rt: 0, rc: 0, it: 0, ic: 0, ir: 0 };
  }

  function addAgg(a, r) {
    a.ct += r.ct || 0;
    a.cc += r.cc || 0;
    a.rt += r.rt || 0;
    a.rc += r.rc || 0;
    a.it += r.it || 0;
    a.ic += r.ic || 0;
    a.ir += r.ir || 0;
  }

  function activeHospObj() {
    if (state.hosp === 'ALL') return { code: 'ALL', short: 'ทั้งจังหวัด', full: 'ภาพรวมทั้งจังหวัด (7 โรงพยาบาล)' };
    return DATA.hospitals.find(h => String(h.code) === String(state.hosp)) || { code: state.hosp, short: state.hosp, full: state.hosp };
  }

  function activeFilterLabel() {
    if (state.fund) return currentFunds()[state.fund]?.label || state.fund;
    const c = (CATS_BY_TAB[state.tab] || []).find(x => x.key === state.cat);
    return c ? c.label : 'ทุกกองทุน';
  }

  function renderTopFilters() {
    document.querySelectorAll('#claimHospChips [data-hosp]').forEach(btn => {
      btn.classList.toggle('active', String(btn.dataset.hosp) === String(state.hosp));
    });

    const hasFundFilter = state.cat !== 'all' || state.fund !== null;
    document.getElementById('claimResetFilterBtn').classList.toggle('d-none', !hasFundFilter);
    document.getElementById('claimActiveFilterText').textContent = `${activeHospObj().short} · ${activeFilterLabel()}`;
  }

  function renderAll() {
    const isIpd = state.tab === 'ipd';
    const unitLabel = isIpd ? 'ราย' : 'ครั้ง';
    const hospObj = activeHospObj();

    document.getElementById('claimRoot').classList.toggle('is-ipd', isIpd);
    document.getElementById('claimTabInput').value = state.tab;

    document.querySelectorAll('.claim-mode-btn').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.claimTab === state.tab);
    });

    const monthSuffix = DATA.month
      ? ' เดือน' + ['','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'][DATA.month]
      : '';
    document.getElementById('claimZoneTitle').innerHTML =
      `<i class="fa-solid fa-chart-column me-2"></i>จัดเก็บรายได้${isIpd ? 'ผู้ป่วยใน (IPD)' : 'ผู้ป่วยนอก (OPD)'} · ${hospObj.short} · ${DATA.yearName}${monthSuffix}`;

    const caseHdr = `ทั้งหมด (${unitLabel})`;
    document.getElementById('kpiCaseLabel').textContent = `ส่งเคลม / ทั้งหมด (${unitLabel})`;
    document.getElementById('thHospCaseTotal').textContent = caseHdr;
    document.getElementById('thFundCaseTotal').textContent = caseHdr;
    document.getElementById('thMonthCaseTotal').textContent = caseHdr;

    renderTopFilters();

    const rowsPeriodAllHosp = rawRows().filter(matchesMonth);
    const rowsPeriodScope = rowsPeriodAllHosp.filter(matchesHosp);
    const rowsKpi = rowsPeriodScope.filter(matchesFundFilter);

    // 1. 4 KPI Cards (ตามหน่วยบริการ + กองทุน + ช่วงเวลาที่เลือก)
    const kpi = emptyAgg();
    rowsKpi.forEach(r => addAgg(kpi, r));

    document.getElementById('kpiCaseClaim').textContent = fmtInt(kpi.cc);
    document.getElementById('kpiCaseTotal').textContent = fmtInt(kpi.ct);
    document.getElementById('kpiClaimPct').textContent = fmtPct(kpi.cc, kpi.ct);
    document.getElementById('kpiAdjrw').textContent = fmtRw(kpi.rt);
    document.getElementById('kpiIncClaim').textContent = fmtMoney(kpi.ic);
    document.getElementById('kpiIncTotal').textContent = fmtMoney(kpi.it);
    document.getElementById('kpiIncReceive').textContent = fmtMoney(kpi.ir);
    document.getElementById('kpiRecPct').textContent = fmtPct(kpi.ir, kpi.ic);
    document.getElementById('kpiRecPerRw').textContent = kpi.rc > 0 ? fmtInt(kpi.ir / kpi.rc) : '–';

    const diffVal = kpi.ir - kpi.ic;
    const diffEl = document.getElementById('kpiDiff');
    diffEl.textContent = (diffVal > 0 ? '+' : '') + fmtMoney(diffVal);
    diffEl.className = 'claim-kpi-val ' + (diffVal > 0 ? 'text-success' : (diffVal < 0 ? 'text-danger' : 'text-secondary'));

    // 2A. ตารางเทียบ 7 รพ. (แสดงเมื่อดู "ทั้งจังหวัด", ซ่อนเมื่อเจาะ รพ. เดี่ยวเพื่อไม่ให้รก)
    const hospSec = document.getElementById('hospCompareSection');
    hospSec.classList.toggle('d-none', state.hosp !== 'ALL');
    if (state.hosp === 'ALL') {
      renderHospCompare(rowsPeriodAllHosp.filter(matchesFundFilter), isIpd, unitLabel, monthSuffix);
    }

    // 2B. กราฟและตารางรายเดือน (ทั้งปีงบ ของหน่วยบริการ + กองทุนที่เลือก)
    renderMonthly(rawRows().filter(r => matchesHosp(r) && matchesFundFilter(r)), isIpd, unitLabel, hospObj);

    // 3. ตารางแยกตามกองทุน/สิทธิ (ของหน่วยบริการที่เลือก)
    renderFundTable(rowsPeriodScope, isIpd, unitLabel, monthSuffix, hospObj);
  }

  function renderHospCompare(rows, isIpd, unitLabel, monthSuffix) {
    const byHosp = {};
    DATA.hospitals.forEach(h => { byHosp[h.code] = emptyAgg(); });
    rows.forEach(r => {
      const code = String(r.h);
      if (!byHosp[code]) byHosp[code] = emptyAgg();
      addAgg(byHosp[code], r);
    });

    const total = emptyAgg();
    const filterName = activeFilterLabel();
    const title = `เทียบจัดเก็บรายได้${isIpd ? ' IPD' : ' OPD'} (${filterName}) ราย รพ. ${DATA.yearName}${monthSuffix}`;
    document.getElementById('hospCompareTitle').innerHTML = `<i class="fa-solid fa-hospital me-2"></i>${title}`;

    const headers = isIpd
      ? ['โรงพยาบาล', `ทั้งหมด (${unitLabel})`, 'ส่งเคลม', '% ส่งเคลม', 'AdjRW', 'ค่ารักษา (บาท)', 'เรียกเก็บ (บาท)', 'ชดเชยจริง (บาท)', 'ส่วนต่าง (บาท)', '% ชดเชย', 'ชดเชย/AdjRW']
      : ['โรงพยาบาล', `ทั้งหมด (${unitLabel})`, 'ส่งเคลม', '% ส่งเคลม', 'ค่ารักษา (บาท)', 'เรียกเก็บ (บาท)', 'ชดเชยจริง (บาท)', 'ส่วนต่าง (บาท)', '% ชดเชย'];

    const exportRows = [];
    let html = '';

    DATA.hospitals.forEach(h => {
      const s = byHosp[h.code];
      addAgg(total, s);
      const diff = s.ir - s.ic;
      const perRw = s.rc > 0 ? s.ir / s.rc : null;

      html += `<tr class="claim-clickable" data-hosp-row="${h.code}">
        <td class="fw-semibold">${h.short}</td>
        <td class="text-end">${fmtInt(s.ct)}</td>
        <td class="text-end">${fmtInt(s.cc)}</td>
        <td class="text-end">${pctCellHtml(s.cc, s.ct, 85)}</td>
        <td class="text-end ipd-only">${fmtRw(s.rt)}</td>
        <td class="text-end">${fmtMoney(s.it)}</td>
        <td class="text-end text-primary fw-semibold">${fmtMoney(s.ic)}</td>
        <td class="text-end text-success fw-semibold">${fmtMoney(s.ir)}</td>
        <td class="text-end">${diffHtml(s.ir, s.ic)}</td>
        <td class="text-end">${pctCellHtml(s.ir, s.ic, 80)}</td>
        <td class="text-end ipd-only">${perRw !== null ? fmtInt(perRw) : '–'}</td>
      </tr>`;

      exportRows.push(isIpd
        ? [h.short, s.ct, s.cc, s.ct > 0 ? Number(((s.cc / s.ct) * 100).toFixed(2)) : 0, Number(s.rt.toFixed(4)), s.it, s.ic, s.ir, Number(diff.toFixed(2)), s.ic > 0 ? Number(((s.ir / s.ic) * 100).toFixed(2)) : 0, perRw !== null ? Math.round(perRw) : 0]
        : [h.short, s.ct, s.cc, s.ct > 0 ? Number(((s.cc / s.ct) * 100).toFixed(2)) : 0, s.it, s.ic, s.ir, Number(diff.toFixed(2)), s.ic > 0 ? Number(((s.ir / s.ic) * 100).toFixed(2)) : 0]);
    });

    const totPerRw = total.rc > 0 ? total.ir / total.rc : null;
    html += `<tr class="claim-row-total">
      <td>ทั้งจังหวัด</td>
      <td class="text-end">${fmtInt(total.ct)}</td>
      <td class="text-end">${fmtInt(total.cc)}</td>
      <td class="text-end">${fmtPct(total.cc, total.ct)}</td>
      <td class="text-end ipd-only">${fmtRw(total.rt)}</td>
      <td class="text-end">${fmtMoney(total.it)}</td>
      <td class="text-end text-primary">${fmtMoney(total.ic)}</td>
      <td class="text-end text-success">${fmtMoney(total.ir)}</td>
      <td class="text-end">${diffHtml(total.ir, total.ic)}</td>
      <td class="text-end">${fmtPct(total.ir, total.ic)}</td>
      <td class="text-end ipd-only">${totPerRw !== null ? fmtInt(totPerRw) : '–'}</td>
    </tr>`;

    exportRows.push(isIpd
      ? ['ทั้งจังหวัด', total.ct, total.cc, total.ct > 0 ? Number(((total.cc / total.ct) * 100).toFixed(2)) : 0, Number(total.rt.toFixed(4)), total.it, total.ic, total.ir, Number((total.ir - total.ic).toFixed(2)), total.ic > 0 ? Number(((total.ir / total.ic) * 100).toFixed(2)) : 0, totPerRw !== null ? Math.round(totPerRw) : 0]
      : ['ทั้งจังหวัด', total.ct, total.cc, total.ct > 0 ? Number(((total.cc / total.ct) * 100).toFixed(2)) : 0, total.it, total.ic, total.ir, Number((total.ir - total.ic).toFixed(2)), total.ic > 0 ? Number(((total.ir / total.ic) * 100).toFixed(2)) : 0]);

    document.getElementById('hospCompareBody').innerHTML = html;
    lastHospExport = { title, headers, rows: exportRows };
  }

  function renderMonthly(rows, isIpd, unitLabel, hospObj) {
    const updMap = isIpd ? DATA.ipdUpdated : DATA.opdUpdated;
    let lastAt = null;
    if (state.hosp === 'ALL') {
      const vals = Object.values(updMap || {}).filter(Boolean).sort();
      lastAt = vals.length ? vals[vals.length - 1] : null;
    } else {
      lastAt = updMap[state.hosp] || null;
    }

    const scopeTitle = state.hosp === 'ALL' ? hospObj.full : `[${hospObj.code}] ${hospObj.full}`;
    const title = `แนวโน้มรายเดือน · ${scopeTitle} · ${isIpd ? 'IPD' : 'OPD'} (${activeFilterLabel()}) ${DATA.yearName}`;
    document.getElementById('monthlyTitle').textContent = title;
    document.getElementById('monthlyUpdated').textContent = lastAt ? ('อัปเดตข้อมูลล่าสุดจาก RiMS: ' + lastAt) : 'ยังไม่มีข้อมูลการส่งจาก RiMS';

    const byMonth = {};
    DATA.months.forEach(m => { byMonth[m.ym] = emptyAgg(); });
    rows.forEach(r => {
      if (!byMonth[r.ym]) byMonth[r.ym] = emptyAgg();
      addAgg(byMonth[r.ym], r);
    });

    const headers = isIpd
      ? ['เดือน', `ทั้งหมด (${unitLabel})`, 'ส่งเคลม', '% ส่งเคลม', 'AdjRW', 'ค่ารักษา (บาท)', 'เรียกเก็บ (บาท)', 'ชดเชยจริง (บาท)', 'ส่วนต่าง (บาท)', '% ชดเชย', 'ชดเชย/AdjRW']
      : ['เดือน', `ทั้งหมด (${unitLabel})`, 'ส่งเคลม', '% ส่งเคลม', 'ค่ารักษา (บาท)', 'เรียกเก็บ (บาท)', 'ชดเชยจริง (บาท)', 'ส่วนต่าง (บาท)', '% ชดเชย'];

    const labels = [];
    const seriesClaim = [];
    const seriesRec = [];
    const total = emptyAgg();
    const exportRows = [];
    let html = '';

    DATA.months.forEach(m => {
      const s = byMonth[m.ym];
      addAgg(total, s);
      labels.push(m.label);
      seriesClaim.push(Number(s.ic.toFixed(2)));
      seriesRec.push(Number(s.ir.toFixed(2)));

      const perRw = s.rc > 0 ? s.ir / s.rc : null;
      const highlight = DATA.month && DATA.month === m.no ? 'claim-selected' : '';

      html += `<tr class="${highlight}">
        <td class="fw-semibold">${m.label}</td>
        <td class="text-end">${fmtInt(s.ct)}</td>
        <td class="text-end">${fmtInt(s.cc)}</td>
        <td class="text-end">${pctCellHtml(s.cc, s.ct, 85)}</td>
        <td class="text-end ipd-only">${fmtRw(s.rt)}</td>
        <td class="text-end">${fmtMoney(s.it)}</td>
        <td class="text-end text-primary fw-semibold">${fmtMoney(s.ic)}</td>
        <td class="text-end text-success fw-semibold">${fmtMoney(s.ir)}</td>
        <td class="text-end">${diffHtml(s.ir, s.ic)}</td>
        <td class="text-end">${pctCellHtml(s.ir, s.ic, 80)}</td>
        <td class="text-end ipd-only">${perRw !== null ? fmtInt(perRw) : '–'}</td>
      </tr>`;

      exportRows.push(isIpd
        ? [m.label, s.ct, s.cc, s.ct > 0 ? Number(((s.cc / s.ct) * 100).toFixed(2)) : 0, Number(s.rt.toFixed(4)), s.it, s.ic, s.ir, Number((s.ir - s.ic).toFixed(2)), s.ic > 0 ? Number(((s.ir / s.ic) * 100).toFixed(2)) : 0, perRw !== null ? Math.round(perRw) : 0]
        : [m.label, s.ct, s.cc, s.ct > 0 ? Number(((s.cc / s.ct) * 100).toFixed(2)) : 0, s.it, s.ic, s.ir, Number((s.ir - s.ic).toFixed(2)), s.ic > 0 ? Number(((s.ir / s.ic) * 100).toFixed(2)) : 0]);
    });

    const totPerRw = total.rc > 0 ? total.ir / total.rc : null;
    html += `<tr class="claim-row-total">
      <td>รวมทั้งปี</td>
      <td class="text-end">${fmtInt(total.ct)}</td>
      <td class="text-end">${fmtInt(total.cc)}</td>
      <td class="text-end">${fmtPct(total.cc, total.ct)}</td>
      <td class="text-end ipd-only">${fmtRw(total.rt)}</td>
      <td class="text-end">${fmtMoney(total.it)}</td>
      <td class="text-end text-primary">${fmtMoney(total.ic)}</td>
      <td class="text-end text-success">${fmtMoney(total.ir)}</td>
      <td class="text-end">${diffHtml(total.ir, total.ic)}</td>
      <td class="text-end">${fmtPct(total.ir, total.ic)}</td>
      <td class="text-end ipd-only">${totPerRw !== null ? fmtInt(totPerRw) : '–'}</td>
    </tr>`;

    exportRows.push(isIpd
      ? ['รวมทั้งปี', total.ct, total.cc, total.ct > 0 ? Number(((total.cc / total.ct) * 100).toFixed(2)) : 0, Number(total.rt.toFixed(4)), total.it, total.ic, total.ir, Number((total.ir - total.ic).toFixed(2)), total.ic > 0 ? Number(((total.ir / total.ic) * 100).toFixed(2)) : 0, totPerRw !== null ? Math.round(totPerRw) : 0]
      : ['รวมทั้งปี', total.ct, total.cc, total.ct > 0 ? Number(((total.cc / total.ct) * 100).toFixed(2)) : 0, total.it, total.ic, total.ir, Number((total.ir - total.ic).toFixed(2)), total.ic > 0 ? Number(((total.ir / total.ic) * 100).toFixed(2)) : 0]);

    document.getElementById('monthlyTableBody').innerHTML = html;
    lastMonthExport = { title, headers, rows: exportRows };

    const fmtBarVal = v => {
      if (!v || v <= 0) return '';
      if (v >= 1000000) return (v / 1000000).toFixed(2) + 'M';
      if (v >= 1000) return (v / 1000).toFixed(1) + 'K';
      return Math.round(v).toLocaleString('th-TH');
    };

    const barValuePlugin = {
      id: 'claimBarValues',
      afterDatasetsDraw(chart) {
        const { ctx } = chart;
        ctx.save();
        ctx.font = '600 11px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'bottom';
        chart.data.datasets.forEach((ds, dsIdx) => {
          const meta = chart.getDatasetMeta(dsIdx);
          if (meta.hidden) return;
          ctx.fillStyle = dsIdx === 0 ? '#1d4ed8' : '#15803d';
          meta.data.forEach((bar, i) => {
            const val = Number(ds.data[i] || 0);
            if (val <= 0) return;
            const txt = fmtBarVal(val);
            ctx.fillText(txt, bar.x, bar.y - 4);
          });
        });
        ctx.restore();
      },
    };

    const ctx = document.getElementById('claimMonthlyChart').getContext('2d');
    if (monthlyChart) {
      monthlyChart.destroy();
    }
    monthlyChart = new Chart(ctx, {
      type: 'bar',
      plugins: [barValuePlugin],
      data: {
        labels,
        datasets: [
          {
            label: 'ยอดเรียกเก็บ (บาท)',
            data: seriesClaim,
            backgroundColor: 'rgba(37, 99, 235, 0.82)',
            borderRadius: 5,
            categoryPercentage: 0.72,
            barPercentage: 0.90,
            maxBarThickness: 54,
          },
          {
            label: 'รับชดเชยจริง STM (บาท)',
            data: seriesRec,
            backgroundColor: 'rgba(22, 163, 74, 0.85)',
            borderRadius: 5,
            categoryPercentage: 0.72,
            barPercentage: 0.90,
            maxBarThickness: 54,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        layout: { padding: { top: 22 } },
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 10 } },
          tooltip: {
            callbacks: {
              label: c => `${c.dataset.label}: ${fmtMoney(c.parsed.y)} บาท`,
            },
          },
        },
        scales: {
          x: { grid: { display: false } },
          y: {
            beginAtZero: true,
            grace: '12%',
            suggestedMax: Math.max(...seriesClaim, ...seriesRec, 0) > 0 ? undefined : 10000,
            grid: { color: '#f1f5f9' },
            ticks: {
              callback: v => v >= 1000000 ? (v / 1000000).toFixed(1) + 'M' : (v >= 1000 ? (v / 1000).toFixed(0) + 'K' : v),
            },
          },
        },
      },
    });
  }

  function renderFundTable(rowsScope, isIpd, unitLabel, monthSuffix, hospObj) {
    const funds = currentFunds();
    const byFund = {};
    Object.keys(funds).forEach(k => { byFund[k] = emptyAgg(); });
    rowsScope.forEach(r => {
      if (!byFund[r.g]) byFund[r.g] = emptyAgg();
      addAgg(byFund[r.g], r);
    });

    const catsOrder = (CATS_BY_TAB[state.tab] || []).filter(c => c.key !== 'all');
    const total = emptyAgg();
    const title = `สรุปแยกตามกองทุน/สิทธิ · ${hospObj.short} · ${isIpd ? 'IPD' : 'OPD'} ${DATA.yearName}${monthSuffix}`;
    document.getElementById('fundTableTitle').innerHTML = `<i class="fa-solid fa-layer-group me-2"></i>${title} <span class="fw-normal small text-secondary">(คลิกแถวหมวดหรือกองทุนเพื่อดูกราฟและรายเดือนด้านล่าง)</span>`;

    const headers = isIpd
      ? ['กองทุน / สิทธิ', `ทั้งหมด (${unitLabel})`, 'ส่งเคลม', '% ส่งเคลม', 'AdjRW', 'ค่ารักษา (บาท)', 'เรียกเก็บ (บาท)', 'ชดเชยจริง (บาท)', 'ส่วนต่าง (บาท)', '% ชดเชย', 'ชดเชย/AdjRW']
      : ['กองทุน / สิทธิ', `ทั้งหมด (${unitLabel})`, 'ส่งเคลม', '% ส่งเคลม', 'ค่ารักษา (บาท)', 'เรียกเก็บ (บาท)', 'ชดเชยจริง (บาท)', 'ส่วนต่าง (บาท)', '% ชดเชย'];

    const exportRows = [];
    let html = '';

    catsOrder.forEach(cat => {
      const fundKeys = Object.keys(funds).filter(k => funds[k].cat === cat.key);
      if (!fundKeys.length) return;

      const catSum = emptyAgg();
      fundKeys.forEach(k => addAgg(catSum, byFund[k]));
      const catPerRw = catSum.rc > 0 ? catSum.ir / catSum.rc : null;
      const catSelected = !state.fund && state.cat === cat.key ? 'claim-selected' : '';

      html += `<tr class="claim-row-cat claim-clickable ${catSelected}" data-cat-row="${cat.key}">
        <td>${cat.label}</td>
        <td class="text-end">${fmtInt(catSum.ct)}</td>
        <td class="text-end">${fmtInt(catSum.cc)}</td>
        <td class="text-end">${fmtPct(catSum.cc, catSum.ct)}</td>
        <td class="text-end ipd-only">${fmtRw(catSum.rt)}</td>
        <td class="text-end">${fmtMoney(catSum.it)}</td>
        <td class="text-end">${fmtMoney(catSum.ic)}</td>
        <td class="text-end">${fmtMoney(catSum.ir)}</td>
        <td class="text-end">${diffHtml(catSum.ir, catSum.ic)}</td>
        <td class="text-end">${fmtPct(catSum.ir, catSum.ic)}</td>
        <td class="text-end ipd-only">${catPerRw !== null ? fmtInt(catPerRw) : '–'}</td>
      </tr>`;

      fundKeys.forEach(k => {
        const s = byFund[k];
        addAgg(total, s);
        const perRw = s.rc > 0 ? s.ir / s.rc : null;
        const selected = state.fund === k ? 'claim-selected' : '';
        const dim = s.ct === 0 && s.it === 0 && s.ir === 0 ? 'text-secondary' : '';

        html += `<tr class="claim-clickable ${selected}" data-fund-row="${k}">
          <td class="ps-4 ${dim}">${funds[k].label}</td>
          <td class="text-end ${dim}">${fmtInt(s.ct)}</td>
          <td class="text-end ${dim}">${fmtInt(s.cc)}</td>
          <td class="text-end">${pctCellHtml(s.cc, s.ct, 85)}</td>
          <td class="text-end ipd-only ${dim}">${fmtRw(s.rt)}</td>
          <td class="text-end ${dim}">${fmtMoney(s.it)}</td>
          <td class="text-end ${dim}">${fmtMoney(s.ic)}</td>
          <td class="text-end ${dim}">${fmtMoney(s.ir)}</td>
          <td class="text-end">${diffHtml(s.ir, s.ic)}</td>
          <td class="text-end">${pctCellHtml(s.ir, s.ic, 80)}</td>
          <td class="text-end ipd-only ${dim}">${perRw !== null ? fmtInt(perRw) : '–'}</td>
        </tr>`;

        exportRows.push(isIpd
          ? [funds[k].label, s.ct, s.cc, s.ct > 0 ? Number(((s.cc / s.ct) * 100).toFixed(2)) : 0, Number(s.rt.toFixed(4)), s.it, s.ic, s.ir, Number((s.ir - s.ic).toFixed(2)), s.ic > 0 ? Number(((s.ir / s.ic) * 100).toFixed(2)) : 0, perRw !== null ? Math.round(perRw) : 0]
          : [funds[k].label, s.ct, s.cc, s.ct > 0 ? Number(((s.cc / s.ct) * 100).toFixed(2)) : 0, s.it, s.ic, s.ir, Number((s.ir - s.ic).toFixed(2)), s.ic > 0 ? Number(((s.ir / s.ic) * 100).toFixed(2)) : 0]);
      });
    });

    const totPerRw = total.rc > 0 ? total.ir / total.rc : null;
    const allSelected = !state.fund && state.cat === 'all' ? 'claim-selected' : '';
    html += `<tr class="claim-row-total claim-clickable ${allSelected}" data-all-fund-row="1">
      <td>รวมทุกกองทุน</td>
      <td class="text-end">${fmtInt(total.ct)}</td>
      <td class="text-end">${fmtInt(total.cc)}</td>
      <td class="text-end">${fmtPct(total.cc, total.ct)}</td>
      <td class="text-end ipd-only">${fmtRw(total.rt)}</td>
      <td class="text-end">${fmtMoney(total.it)}</td>
      <td class="text-end text-primary">${fmtMoney(total.ic)}</td>
      <td class="text-end text-success">${fmtMoney(total.ir)}</td>
      <td class="text-end">${diffHtml(total.ir, total.ic)}</td>
      <td class="text-end">${fmtPct(total.ir, total.ic)}</td>
      <td class="text-end ipd-only">${totPerRw !== null ? fmtInt(totPerRw) : '–'}</td>
    </tr>`;

    exportRows.push(isIpd
      ? ['รวมทุกกองทุน', total.ct, total.cc, total.ct > 0 ? Number(((total.cc / total.ct) * 100).toFixed(2)) : 0, Number(total.rt.toFixed(4)), total.it, total.ic, total.ir, Number((total.ir - total.ic).toFixed(2)), total.ic > 0 ? Number(((total.ir / total.ic) * 100).toFixed(2)) : 0, totPerRw !== null ? Math.round(totPerRw) : 0]
      : ['รวมทุกกองทุน', total.ct, total.cc, total.ct > 0 ? Number(((total.cc / total.ct) * 100).toFixed(2)) : 0, total.it, total.ic, total.ir, Number((total.ir - total.ic).toFixed(2)), total.ic > 0 ? Number(((total.ir / total.ic) * 100).toFixed(2)) : 0]);

    document.getElementById('fundSummaryBody').innerHTML = html;
    lastFundExport = { title, headers, rows: exportRows };
  }

  // สร้างไฟล์ .xlsx แท้ด้วย JSZip (ไม่ใช้ literal xml tag ตามกฎ short_open_tag)
  async function downloadXlsx(filename, headers, rows) {
    if (typeof JSZip === 'undefined') {
      alert('ไม่พบไลบรารี JSZip สำหรับส่งออก Excel');
      return;
    }
    const xmlDecl = '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?' + '>';
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const colName = idx => {
      let n = idx + 1, s = '';
      while (n > 0) { const r = (n - 1) % 26; s = String.fromCharCode(65 + r) + s; n = Math.floor((n - 1) / 26); }
      return s;
    };

    const allRows = [headers, ...rows];
    let sheetRowsXml = '';
    allRows.forEach((row, rIdx) => {
      const rNum = rIdx + 1;
      let cells = '';
      row.forEach((val, cIdx) => {
        const ref = colName(cIdx) + rNum;
        if (typeof val === 'number' && !isNaN(val) && rIdx > 0) {
          cells += `<c r="${ref}"><v>${val}</v></c>`;
        } else {
          cells += `<c r="${ref}" t="inlineStr"><is><t>${esc(val)}</t></is></c>`;
        }
      });
      sheetRowsXml += `<row r="${rNum}">${cells}</row>`;
    });

    const zip = new JSZip();
    zip.file('[Content_Types].xml', xmlDecl + '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
    zip.file('_rels/.rels', xmlDecl + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    zip.file('xl/_rels/workbook.xml.rels', xmlDecl + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    zip.file('xl/workbook.xml', xmlDecl + '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Claim" sheetId="1" r:id="rId1"/></sheets></workbook>');
    zip.file('xl/worksheets/sheet1.xml', xmlDecl + `<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>${sheetRowsXml}</sheetData></worksheet>`);

    const blob = await zip.generateAsync({ type: 'blob', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = (filename || 'aopod_claim').replace(/[\\/:*?"<>|]/g, '_') + '.xlsx';
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  }

  // Events
  document.querySelectorAll('.claim-mode-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      if (state.tab === btn.dataset.claimTab) return;
      state.tab = btn.dataset.claimTab;
      state.cat = 'all';
      state.fund = null;
      const u = new URL(window.location.href);
      u.searchParams.set('tab', state.tab);
      history.replaceState(null, '', u.toString());
      renderAll();
    });
  });

  document.getElementById('claimHospChips').addEventListener('click', e => {
    const btn = e.target.closest('[data-hosp]');
    if (!btn) return;
    state.hosp = String(btn.dataset.hosp);
    renderAll();
  });

  document.getElementById('claimResetFilterBtn').addEventListener('click', () => {
    state.cat = 'all';
    state.fund = null;
    renderAll();
  });

  document.getElementById('hospCompareBody').addEventListener('click', e => {
    const tr = e.target.closest('tr[data-hosp-row]');
    if (!tr) return;
    state.hosp = String(tr.dataset.hospRow);
    renderAll();
    document.getElementById('claimRoot').scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  document.getElementById('fundSummaryBody').addEventListener('click', e => {
    const allTr = e.target.closest('tr[data-all-fund-row]');
    if (allTr) {
      state.cat = 'all';
      state.fund = null;
      renderAll();
      return;
    }
    const fundTr = e.target.closest('tr[data-fund-row]');
    if (fundTr) {
      const g = fundTr.dataset.fundRow;
      state.fund = (state.fund === g) ? null : g;
      state.cat = 'all';
      renderAll();
      return;
    }
    const catTr = e.target.closest('tr[data-cat-row]');
    if (catTr) {
      const c = catTr.dataset.catRow;
      state.fund = null;
      state.cat = (state.cat === c) ? 'all' : c;
      renderAll();
    }
  });

  document.getElementById('exportHospCompareBtn').addEventListener('click', () => {
    downloadXlsx(lastHospExport.title, lastHospExport.headers, lastHospExport.rows);
  });
  document.getElementById('exportFundTableBtn').addEventListener('click', () => {
    downloadXlsx(lastFundExport.title, lastFundExport.headers, lastFundExport.rows);
  });
  document.getElementById('exportMonthlyBtn').addEventListener('click', () => {
    downloadXlsx(lastMonthExport.title, lastMonthExport.headers, lastMonthExport.rows);
  });

  renderAll();
});
</script>
@endpush
