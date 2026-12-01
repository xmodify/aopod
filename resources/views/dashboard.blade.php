@extends('layouts.app')

@section('title', 'Dashboard | AOPOD')

<style>
  .card-hospital {
  border: none;
  backdrop-filter: blur(10px);
  transition: all 0.3s ease-in-out;
  }
  /* เพิ่มสีม่วงสำหรับข้อความ */
  .text-purple {
    color: #8b5cf6 !important;
  }
  
  /* === Table Styling สวยๆ === */
  .custom-table {
    border-collapse: separate !important;
    border-spacing: 0 !important;
    border-radius: 12px !important;
    overflow: hidden !important;
    box-shadow: 0 4px 12px rgba(0,0,0,0.05) !important;
  }
  .custom-table thead th {
    font-weight: 700 !important;
    text-align: center !important;
    vertical-align: middle !important;
    padding: 10px 8px !important;
    font-size: 0.85rem !important;
  }
  .custom-table tbody td {
    padding: 8px !important;
    font-size: 0.85rem !important;
    color: #444 !important;
  }
  .custom-table tbody tr:hover {
    background-color: #f8fbff !important;
  }
  
  /* Header Color Groups */
  .th-blue { background: #e3f2fd !important; color: #0d47a1 !important; }
  .th-green { background: #e8f5e9 !important; color: #1b5e20 !important; }
  .th-orange { background: #fff3e0 !important; color: #e65100 !important; }
  .th-purple { background: #f3e5f5 !important; color: #4a148c !important; }
  .th-red { background: #ffebee !important; color: #b71c1c !important; }
  .th-grey { background: #f5f5f5 !important; color: #424242 !important; }
  .tr-total {
    background: #f1f8ff !important;
    font-weight: 800 !important;
    border-top: 2px solid #0d47a1 !important;
  }
  .text-orange { color: #e65100 !important; }
  
  /* === Premium Chart Cards (Refer-like minimal style) === */
  .card.card-chart-blue {
    border-top: 4px solid #2563eb !important;
  }
  .card.card-chart-blue .card-header {
    background: transparent !important;
    border-bottom: none !important;
    color: #2563eb !important;
    padding-top: 15px !important;
    padding-bottom: 2px !important;
  }
  .card.card-chart-orange {
    border-top: 4px solid #d97706 !important;
  }
  .card.card-chart-orange .card-header {
    background: transparent !important;
    border-bottom: none !important;
    color: #d97706 !important;
    padding-top: 15px !important;
    padding-bottom: 2px !important;
  }
  .card.card-chart-green {
    border-top: 4px solid #10b981 !important;
  }
  .card.card-chart-green .card-header {
    background: transparent !important;
    border-bottom: none !important;
    color: #10b981 !important;
    padding-top: 15px !important;
    padding-bottom: 2px !important;
  }
  .card.card-chart-red {
    border-top: 4px solid #ef4444 !important;
  }
  .card.card-chart-red .card-header {
    background: transparent !important;
    border-bottom: none !important;
    color: #ef4444 !important;
    padding-top: 15px !important;
    padding-bottom: 2px !important;
  }
</style>
<style>
  /* === BASE GLASS CARD (ใช้ร่วมกันทุก block) === */
  .glass-card {
    backdrop-filter: blur(14px);
    border: 1px solid rgba(255,255,255,0.35);
    box-shadow: 0 8px 20px rgba(0,0,0,0.18);
    color: #fff;
    min-height: 110px;
    padding: 12px 14px !important;
    border-radius: 16px;
    position: relative;
  }
  /* === ICON มุมขวาบน (ใช้ร่วมทุก block) === */
  .glass-icon {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: rgba(255,255,255,0.20);
    border: 1px solid rgba(255,255,255,0.26);
    backdrop-filter: blur(8px);
    display: flex;
    align-items: center;
    justify-content: center;
    position: absolute;
    top: 10px;
    right: 10px;
  }
  .glass-icon i {
    color: #ffffff;
    font-size: 1.05rem;
  }
  /* หัวข้อ */
  .glass-title {
    font-weight: bold;
    font-size: .9rem;
    margin-bottom: 2px;
  }
  /* ตัวเลข */
  .glass-number {
    font-size: 1.75rem;
    font-weight: bold;
    margin-top: 6px;
    text-align: center;
  }

  .card-hover {
    transition: all 0.3s ease-in-out;
  }
  .card-hover:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
  }

  .card-theme-admit {
    background: #ffffff !important;
    border: 1px solid var(--glass-bd) !important;
    border-left: 6px solid #475569 !important;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05) !important;
  }
  .card-theme-bed {
    background: linear-gradient(135deg, #e3f2fd 0%, #ffffff 100%);
    border-left: 6px solid #1976d2 !important;
  }
</style>
<style>
  /* ================================
    1) Operation – Green
  =================================*/
  .card-theme-op {
    background: linear-gradient(135deg, #e8f5e9 0%, #ffffff 100%);
    border-left: 6px solid #2e7d32 !important;
  }

  /* ================================
    2) Refer Out – Magenta
  =================================*/
  .card-theme-referout {
    background: linear-gradient(135deg, #fce4ec 0%, #ffffff 100%);
    border-left: 6px solid #c2185b !important;
  }

  /* ================================
    3) Refer In – Pink/Red
  =================================*/
  .card-theme-referin {
    background: linear-gradient(135deg, #ffebee 0%, #ffffff 100%);
    border-left: 6px solid #d32f2f !important;
  }

  /* ================================
    4) Refer Back – Orange/Yellow
  =================================*/
  .card-theme-referback {
    background: linear-gradient(135deg, #fff8e1 0%, #ffffff 100%);
    border-left: 6px solid #f57f17 !important;
  }
</style>


@section('content')
@php
  $yearName = $budget_year_select->firstWhere('LEAVE_YEAR_ID', $budget_year)->LEAVE_YEAR_NAME ?? $budget_year;
@endphp

  <!-- HERO -->
  <header class="py-4">
    <div class="container-fluid">      
        <div class="row g-4 align-items-center">
          <div class="col-lg-7">          
            <div class="d-flex align-items-center gap-3">
              <div class="bg-danger bg-opacity-10 rounded-3 p-2 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; border: 1px solid rgba(244, 63, 94, 0.2);">
                <i class="fa-solid fa-bed-pulse fs-4 text-danger"></i>
              </div>
              <div>
                <h4 class="fw-bold mb-1" style="color: #1e293b;">ข้อมูลบริการผู้ป่วยใน (IPD)</h4>
                <p class="text-secondary small mb-0"><i class="fa-solid fa-square-poll-vertical text-green me-1"></i>Amnatcharoen One Province One Data</p>
              </div>
            </div>          
          </div>
          {{-- ขวาสุด: select + ปุ่ม ติดกันและชิดขวา --}}
          <div class="col-lg-5 d-flex justify-content-lg-end align-items-center gap-3">
            <span class="text-secondary small fw-medium">
                วันที่ {{ \Carbon\Carbon::now()->locale('th')->isoFormat('D MMM YYYY เวลา H:mm') }} น.
            </span>
            <button type="button" class="btn btn-sm btn-glass-action" onclick="location.reload();">
              <i class="bi bi-arrow-clockwise"></i> โหลดใหม่
            </button>
          </div>
        </div>
    </div>
  </header>  
    @php
      $fmtInt   = fn($n) => number_format((int)($n ?? 0));
      $fmtMoney = fn($n) => number_format((float)($n ?? 0), 2);
    @endphp
  {{-- แบ่งหน้าเป็นสองโซน: ข้อมูล ณ ปัจจุบัน และรายงานย้อนหลัง --}}
  <style>
    .zone { margin: 0 .5rem 1.75rem; border-radius: 22px; padding-bottom: .75rem; border: 1px solid transparent; }
    .zone-now { background: rgba(209, 250, 229, .45); border-color: rgba(16, 185, 129, .25); }
    .zone-history { background: rgba(219, 234, 254, .5); border-color: rgba(59, 130, 246, .25); scroll-margin-top: 90px; }
    .zone-head { border-radius: 21px 21px 0 0; padding: .7rem 1rem; margin-bottom: 1rem; }
    .zone-now .zone-head { background: #d1fae5; color: #065f46; }
    .zone-history .zone-head { background: #dbeafe; color: #1e40af; }

    /* แถบตัวกรองของรายงานย้อนหลัง */
    .zone-filter { display: flex; flex-wrap: wrap; align-items: center; background: #fff; border-radius: 999px; padding: .25rem; box-shadow: 0 4px 14px rgba(30, 64, 175, .12); }
    .zone-filter label { display: flex; align-items: center; gap: .4rem; margin: 0; padding-left: .85rem; color: #3b82f6; }
    .zone-filter label + label { border-left: 1px solid #dbeafe; margin-left: .25rem; }
    .zone-filter .form-select { border: 0; background-color: transparent; font-weight: 600; color: #1e293b; width: auto; padding-left: .25rem; cursor: pointer; }
    .zone-filter .form-select:focus { box-shadow: 0 0 0 2px #93c5fd; border-radius: 999px; }
    .zone-filter .btn { border-radius: 999px; padding: .4rem 1.1rem; margin-left: .35rem; font-weight: 600; }

    .bed-row { display: grid; grid-template-columns: minmax(0, 1fr) 3rem 3rem 3rem 4.2rem; column-gap: .25rem; align-items: center; }
    .bed-row > div:not(:first-child) { white-space: nowrap; }

    /* มือถือ */
    @media (max-width: 575.98px) {
      .zone { margin-left: 0; margin-right: 0; }
      .zone-filter { width: 100%; border-radius: 16px; padding: .4rem; }
      .zone-filter label { flex: 1 1 100%; padding: .15rem .5rem; }
      .zone-filter label + label { border-left: 0; border-top: 1px solid #dbeafe; margin-left: 0; }
      .zone-filter .form-select { flex: 1; }
      .zone-filter .btn { flex: 1 1 100%; margin: .35rem 0 0; }
      #AdmiitDetailModal .modal-body { padding: .6rem; }
      #AdmiitDetailModal .bed-table th, #AdmiitDetailModal .bed-table td { padding: .4rem .3rem !important; font-size: .85rem; }
      #AdmiitDetailModal .bed-table th:last-child { width: auto !important; text-align: right; }
      #AdmiitDetailModal .bed-table td small, #AdmiitDetailModal .bed-bar { display: none; }
      #AdmiitDetailModal .bed-table td .d-flex { justify-content: flex-end; }
      #AdmiitDetailModal .bed-table td .d-flex span { min-width: 0 !important; }
      #AdmiitDetailModal .bed-table td:first-child { font-size: .8rem; }
      #AdmiitDetailModal .bed-stat .num { font-size: 1.35rem; }
    }
  </style>
  <div class="zone zone-now">
    <div class="zone-head d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="fw-bold mb-0"><i class="fa-solid fa-signal me-2"></i>สถานการณ์ปัจจุบัน</h5>
      <span class="small fw-semibold">
        {{ ($latestBed = $ipd_bed_dep->max('updated_at'))
            ? 'ข้อมูลเตียงล่าสุด ' . \Carbon\Carbon::parse($latestBed)->locale('th')->isoFormat('D MMM YYYY เวลา H:mm') . ' น.'
            : 'ยังไม่มีข้อมูลเตียง' }}
      </span>
    </div>
  <!-- ข้อมูลเตียง ---------------------------------------------------------------------------------------- -->
  <section id="bed" class="pb-2">
    <div class="container-fluid">
      <div class="row g-3">

        <!-- กำลังรักษาอยู่ (แดงพาสเทล) --------------------------------------------------------------------------------------------->
        <div class="col-12 col-md-6 col-xl-3">
          <a href="#" data-bs-toggle="modal" data-bs-target="#AdmiitDetailModal"
            class="text-decoration-none text-dark">

            <div class="card card-theme-admit card-hover glass p-3 h-100">

              <!-- ส่วนหัว -->
              <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="mb-0 fw-bold" style="color: #475569;">กำลังรักษาอยู่</h6>

                <div class="rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 45px; height: 45px; background-color: rgba(71, 85, 105, 0.1);">
                  <i class="fa-solid fa-hospital-user fs-4" style="color: #475569;"></i>
                </div>
              </div>

              <!-- ตัวเลข -->
              <div class="d-flex justify-content-between text-center">

                <div class="flex-fill px-1">
                  <div class="small text-secondary">จำนวนเตียง</div>
                  <div class="fw-bold text-primary" style="font-size:1.9rem;">
                    {{ $fmtInt($total_bed_qty ?? 0) }}
                  </div>
                  <i class="fa-solid fa-bed text-primary"></i>
                </div>

                <div class="vr mx-2 d-none d-sm-block"></div>

                <div class="flex-fill px-1">
                  <div class="small text-secondary">Admit</div>
                  <div class="fw-bold text-danger" style="font-size:1.9rem;">
                    {{ $fmtInt($total_bed_use ?? 0) }}
                  </div>
                  <i class="fa-solid fa-bed-pulse text-danger"></i>
                </div>

                <div class="vr mx-2 d-none d-sm-block"></div>

                <div class="flex-fill px-1">
                  <div class="small text-secondary">เตียงว่าง</div>
                  <div class="fw-bold text-success" style="font-size:1.9rem;">
                    {{ $fmtInt($total_bed_empty ?? 0) }}
                  </div>
                  <i class="fa-solid fa-bed text-success"></i>
                </div>

              </div>
            </div>
          </a>
        </div>
        {{-- Modal ข้อมูลเตียง: สรุปจังหวัด + ราย รพ. คลิกแถวเพื่อดูรายแผนก --}}
        <style>
          #AdmiitDetailModal .modal-content { border: 0; border-radius: 20px; overflow: hidden; background: #f8fafc; }
          #AdmiitDetailModal .bed-stat { background: #fff; border-radius: 14px; padding: .75rem; text-align: center; box-shadow: 0 2px 10px rgba(15, 23, 42, .06); }
          #AdmiitDetailModal .bed-stat .num { font-size: 1.7rem; font-weight: 700; line-height: 1.2; }
          #AdmiitDetailModal .bed-table { border-collapse: separate; border-spacing: 0 .35rem; margin: 0; }
          #AdmiitDetailModal .bed-table th { font-size: .85rem; color: #64748b; font-weight: 600; border: 0; background: transparent; white-space: nowrap; }
          #AdmiitDetailModal .bed-table tbody td, #AdmiitDetailModal .bed-table tfoot td { background: #fff; border: 0; padding: .55rem .75rem; }
          #AdmiitDetailModal .bed-table tfoot td { background: #e0ecff; font-weight: 700; }
          #AdmiitDetailModal .bed-table tr > td:first-child { border-radius: 12px 0 0 12px; }
          #AdmiitDetailModal .bed-table tr > td:last-child { border-radius: 0 12px 12px 0; }
          #AdmiitDetailModal tr.hosp-detail-link { cursor: pointer; }
          #AdmiitDetailModal tr.hosp-detail-link:hover td { background: #eff6ff; }
          #AdmiitDetailModal .bed-bar { height: 7px; border-radius: 99px; background: #e2e8f0; overflow: hidden; }
          #AdmiitDetailModal .bed-bar > span { display: block; height: 100%; border-radius: 99px; }
        </style>
        @php
          // สีตามอัตราใช้เตียง: ต่ำกว่า 60 เขียว, 60-79 ส้ม, 80 ขึ้นไปแดง (ตรงกับใน JavaScript ด้านล่าง)
          $bedColor = fn($rate) => $rate >= 80 ? '#e11d48' : ($rate >= 60 ? '#d97706' : '#059669');
          $sum_bed_qty = $ipd_bed_dep->sum('bed_qty');
          $sum_bed_use = $ipd_bed_dep->sum('bed_use');
          $total_occupancy = $sum_bed_qty > 0 ? ($sum_bed_use / $sum_bed_qty) * 100 : 0;
        @endphp
        <div class="modal fade" id="AdmiitDetailModal" tabindex="-1" aria-labelledby="hospitalDetailLabel" aria-hidden="true">
          <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content shadow-lg">
              <div class="modal-header text-white border-0" style="background: linear-gradient(135deg, #2f6fb6, #4b8edc);">
                <h5 class="modal-title fw-bold" id="hospitalDetailLabel">
                  <i class="fa-solid fa-bed-pulse me-2"></i>ข้อมูลเตียงขณะนี้
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>

              <div class="modal-body">
                {{-- หน้ารวมโรงพยาบาล --}}
                <div id="hospital-list">
                  <div class="row g-2 mb-2">
                    @foreach ([['จำนวนเตียง', number_format($sum_bed_qty), '#2563eb'], ['Admit', number_format($sum_bed_use), '#e11d48'], ['เตียงว่าง', number_format($sum_bed_qty - $sum_bed_use), '#059669'], ['อัตราใช้เตียง', number_format($total_occupancy, 2) . '%', $bedColor($total_occupancy)]] as [$label, $value, $color])
                      <div class="col-6 col-md-3">
                        <div class="bed-stat">
                          <div class="small text-secondary">{{ $label }}</div>
                          <div class="num" style="color: {{ $color }};">{{ $value }}</div>
                        </div>
                      </div>
                    @endforeach
                  </div>
                  <div class="table-responsive">
                    <table class="table align-middle bed-table">
                      <thead>
                        <tr>
                          <th>โรงพยาบาล</th>
                          <th class="text-end">เตียง</th>
                          <th class="text-end">Admit</th>
                          <th class="text-end">ว่าง</th>
                          <th style="width: 32%;">อัตราใช้เตียง</th>
                        </tr>
                      </thead>
                      <tbody>
                        @foreach($ipd_bed_dep as $h)
                          @php $rate = $h->bed_qty > 0 ? ($h->bed_use / $h->bed_qty) * 100 : 0; @endphp
                          <tr class="hosp-detail-link" tabindex="0" data-hospcode="{{ $h->hospcode }}" data-hospname="{{ $h->hospname }}">
                            <td>
                              <div class="fw-semibold text-dark">{{ $h->hospname }}</div>
                              <small class="text-muted">{{ $h->hospcode }} · {{ \Carbon\Carbon::parse($h->updated_at)->locale('th')->isoFormat('D MMM YYYY H:mm') }} น.</small>
                            </td>
                            <td class="text-end">{{ number_format($h->bed_qty) }}</td>
                            <td class="text-end text-danger fw-semibold">{{ number_format($h->bed_use) }}</td>
                            <td class="text-end text-success fw-semibold">{{ number_format($h->bed_qty - $h->bed_use) }}</td>
                            <td>
                              <div class="d-flex align-items-center gap-2">
                                <div class="bed-bar flex-grow-1"><span style="width: {{ min($rate, 100) }}%; background: {{ $bedColor($rate) }};"></span></div>
                                <span class="fw-bold text-end" style="min-width: 4.6rem; color: {{ $bedColor($rate) }};">{{ number_format($rate, 2) }}%</span>
                              </div>
                            </td>
                          </tr>
                        @endforeach
                      </tbody>
                    </table>
                  </div>
                  <div class="small text-secondary mt-1">คลิกที่ รพ. เพื่อดูรายแผนก · สีเขียวต่ำกว่า 60% ส้ม 60–79% แดงตั้งแต่ 80%</div>
                </div>

                {{-- หน้ารายละเอียดเตียง (ซ่อนเริ่มต้น) --}}
                <div id="bed-detail" style="display: none;">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 id="modal-hospname" class="fw-bold text-primary mb-0"></h6>
                    <button type="button" id="btn-back" class="btn btn-outline-primary btn-sm rounded-pill">
                      <i class="bi bi-arrow-left"></i> กลับ
                    </button>
                  </div>
                  <div class="table-responsive">
                    <table class="table align-middle bed-table" id="bedDetailTable">
                      <thead>
                        <tr>
                          <th>แผนก</th>
                          <th class="text-end">เตียง</th>
                          <th class="text-end">Admit</th>
                          <th class="text-end">ว่าง</th>
                          <th style="width: 32%;">อัตราใช้เตียง</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr><td colspan="5" class="text-muted">เลือกโรงพยาบาลเพื่อดูรายละเอียด...</td></tr>
                      </tbody>
                      <tfoot>
                        <tr>
                          <td>รวม</td>
                          <td class="text-end" id="sum-bed"></td>
                          <td class="text-end text-danger" id="sum-use"></td>
                          <td class="text-end text-success" id="sum-empty"></td>
                          <td class="text-end text-primary" id="sum-rate"></td>
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <script>
          document.addEventListener("DOMContentLoaded", () => {

            const hospitalList = document.getElementById('hospital-list');
            const bedDetail = document.getElementById('bed-detail');
            const btnBack = document.getElementById('btn-back');
            const tbody = document.querySelector('#bedDetailTable tbody');
            const sumBed = document.getElementById('sum-bed');
            const sumUse = document.getElementById('sum-use');
            const sumEmpty = document.getElementById('sum-empty');
            const sumRate = document.getElementById('sum-rate');
            const hospNameEl = document.getElementById('modal-hospname');

            console.log("✅ BedDetail JS Loaded");

            // ✅ คลิกชื่อโรงพยาบาลเพื่อดูรายละเอียดเตียง
            document.addEventListener('click', function (e) {
              const link = e.target.closest('.hosp-detail-link');
              if (!link) return;

              e.preventDefault();
              const hospcode = link.dataset.hospcode;
              const hospname = link.dataset.hospname;

              console.log("🏥 Clicked:", hospcode, hospname);
              hospNameEl.innerText = hospname;
              tbody.innerHTML = `<tr><td colspan="5" class="text-muted">กำลังโหลดข้อมูล...</td></tr>`;

              // ✅ ดึงข้อมูลจาก Controller
              fetch(`{{ url('web/bed_dep') }}/${hospcode}`)
                .then(res => {
                  if (!res.ok) throw new Error(`HTTP ${res.status}`);
                  return res.json();
                })
                .then(data => {
                  tbody.innerHTML = '';

                  if (data.beds && data.beds.length > 0) {
                    data.beds.forEach(b => {
                      const empty = b.bed_qty - b.bed_use;

                      const rate = Number(b.bed_rate) || 0;
                      const color = rate >= 80 ? '#e11d48' : (rate >= 60 ? '#d97706' : '#059669');

                      tbody.innerHTML += `
                        <tr>
                          <td><div class="fw-semibold">${b.bed_name ?? '-'}</div><small class="text-muted">${b.bed_code}</small></td>
                          <td class="text-end">${b.bed_qty}</td>
                          <td class="text-end text-danger fw-semibold">${b.bed_use}</td>
                          <td class="text-end text-success fw-semibold">${empty}</td>
                          <td>
                            <div class="d-flex align-items-center gap-2">
                              <div class="bed-bar flex-grow-1"><span style="width: ${Math.min(rate, 100)}%; background: ${color};"></span></div>
                              <span class="fw-bold text-end" style="min-width: 4.6rem; color: ${color};">${rate.toFixed(2)}%</span>
                            </div>
                          </td>
                        </tr>`;
                    });
                  } else {
                    tbody.innerHTML = `<tr><td colspan="5" class="text-muted">ไม่พบข้อมูลเตียง</td></tr>`;
                  }

                  // ✅ อัปเดตผลรวม
                  sumBed.innerText = (data.summary?.total || 0).toLocaleString();
                  sumUse.innerText = (data.summary?.used || 0).toLocaleString();
                  sumEmpty.innerText = (data.summary?.empty || 0).toLocaleString();
                  sumRate.innerText = `${data.summary?.rate || 0}%`;

                  // ✅ สลับหน้า
                  hospitalList.style.display = 'none';
                  bedDetail.style.display = 'block';
                })
                .catch(err => {
                  console.error("❌ Fetch error:", err);
                  tbody.innerHTML = `<tr><td colspan="5" class="text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>`;
                });
            });

            // เลือกแถวด้วยคีย์บอร์ด
            hospitalList.addEventListener('keydown', e => {
              if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('hosp-detail-link')) {
                e.preventDefault();
                e.target.click();
              }
            });

            // เปิดใหม่ทุกครั้งให้เริ่มที่หน้ารวม
            document.getElementById('AdmiitDetailModal').addEventListener('hidden.bs.modal', () => btnBack.click());

            // ✅ ปุ่ม "กลับ" เพื่อกลับมาหน้ารวม
            btnBack.addEventListener('click', () => {
              bedDetail.style.display = 'none';
              hospitalList.style.display = 'block';
            });
          });
        </script>
      <!-- Block แยกแต่ละ รพ --------------------------------------------------------------------------------------------->
        @foreach($bedData as $hospcode => $data)
        @php
          $hospColors = [
            '10985' => [
              'border' => '#8b5cf6',
              'bg_light' => '#f5f3ff',
              'text' => '#7c3aed',
              'icon_bg' => 'rgba(139, 92, 246, 0.12)'
            ],
            '10986' => [
              'border' => '#06b6d4',
              'bg_light' => '#ecfeff',
              'text' => '#0891b2',
              'icon_bg' => 'rgba(6, 182, 212, 0.12)'
            ],
            '10987' => [
              'border' => '#ec4899',
              'bg_light' => '#fdf2f8',
              'text' => '#db2777',
              'icon_bg' => 'rgba(236, 72, 153, 0.12)'
            ],
            '10988' => [
              'border' => '#f59e0b',
              'bg_light' => '#fef3c7',
              'text' => '#d97706',
              'icon_bg' => 'rgba(245, 158, 11, 0.12)'
            ],
            '10989' => [
              'border' => '#3b82f6',
              'bg_light' => '#eff6ff',
              'text' => '#2563eb',
              'icon_bg' => 'rgba(59, 130, 246, 0.12)'
            ],
            '10990' => [
              'border' => '#10b981',
              'bg_light' => '#ecfdf5',
              'text' => '#059669',
              'icon_bg' => 'rgba(16, 185, 129, 0.12)'
            ],
            '10703' => [
              'border' => '#f43f5e',
              'bg_light' => '#fff1f2',
              'text' => '#e11d48',
              'icon_bg' => 'rgba(244, 63, 94, 0.12)'
            ],
          ];
          $c = $hospColors[$hospcode] ?? [
            'border' => '#1976d2',
            'bg_light' => '#e3f2fd',
            'text' => '#0d47a1',
            'icon_bg' => 'rgba(25, 118, 210, 0.12)'
          ];
        @endphp
         <div class="col-12 col-md-6 col-xl-3" >
            <div class="card card-hover glass p-3 h-100" style="background: #ffffff !important; border: 1px solid var(--glass-bd) !important; border-left: 6px solid {{ $c['border'] }} !important; box-shadow: 0 4px 15px rgba(0,0,0,0.05) !important;">

                <!-- หัวข้อ Card -->
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <h6 class="mb-1 fw-bold" style="color: {{ $c['text'] }};">
                            ข้อมูลเตียง{{ $data['hospname'] }}
                        </h6>
                        @if(!empty($data['updated_at']))
                            <small class="text-muted d-block" style="font-size: 0.73rem;">
                                <i class="fa-regular fa-clock me-1 text-secondary"></i>อัปเดต {{ \Carbon\Carbon::parse($data['updated_at'])->locale('th')->isoFormat('D MMM YYYY H:mm') }} น.
                            </small>
                        @else
                            <small class="text-muted d-block" style="font-size: 0.73rem;">
                                <i class="fa-regular fa-clock me-1 text-secondary"></i>ยังไม่มีข้อมูล
                            </small>
                        @endif
                    </div>
                    <div class="rounded-circle p-2 d-flex align-items-center justify-content-center flex-shrink-0 ms-2" style="width: 35px; height: 35px; background: {{ $c['icon_bg'] }};">
                      <i class="fa-solid fa-bed-pulse fs-5" style="color: {{ $c['border'] }} !important;"></i>
                    </div>
                </div>
                <!-- Header -->
                <div class="bed-row mb-1">
                    <div class="small text-secondary">แผนก</div>
                    <div class="small text-secondary text-center">เตียง</div>
                    <div class="small text-secondary text-center">Admit</div>
                    <div class="small text-secondary text-center">ว่าง</div>
                    <div class="small text-secondary text-center">ใช้ (%)</div>
                </div>
                <hr class="my-2" style="border-top: 1px solid rgba(0,0,0,0.15); opacity: 1; margin: 6px 0;">
                <!-- รายการเตียงแต่ละแผนก -->
                @foreach($data['beds'] as $b)
                    @php 
                        $empty = $b->bed_qty - $b->bed_use;
                    @endphp
                    <div class="bed-row mb-1 small">
                        <div class="fw-bold">
                            {{ $b->bed_name }}
                        </div>
                        <div class="text-center fw-bold">
                            {{ $b->bed_qty }}
                        </div>
                        <div class="text-center fw-bold text-danger">
                            {{ $b->bed_use }}
                        </div>
                        <div class="text-center fw-bold text-success">
                            {{ $empty }}
                        </div>
                        <!-- อัตราครองเตียงพร้อมสี (เขียว / ส้ม / แดง) -->
                        <div class="text-center fw-bold"
                            @if($b->bed_rate >= 80)
                                style="color:#f43f5e;"      {{-- แดง (สูง) --}}
                            @elseif($b->bed_rate >= 60)
                                style="color:#f59e0b;"      {{-- ส้ม (ปานกลาง) --}}
                            @else
                                style="color:#10b981;"      {{-- เขียว (ปกติ) --}}
                            @endif
                        >
                            {{ $b->bed_rate }}%
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endforeach        
      </div>
    </div>
  </section>

  </div>{{-- จบโซนปัจจุบัน --}}

  <div class="zone zone-history" id="summary">
    {{-- เลือกปีงบประมาณ ----------------------------------------------------------------------------------------------------------}}
    <form method="POST" action="{{ route('web.index') }}#summary" class="zone-head d-flex flex-wrap justify-content-between align-items-center gap-2">
      @csrf
      <h5 class="fw-bold mb-0"><i class="fa-solid fa-chart-column me-2"></i>รายงานย้อนหลัง</h5>
      <div class="zone-filter">
                <label><i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                <select class="form-select" name="budget_year" aria-label="ปีงบประมาณ">
                  @foreach ($budget_year_select as $row)
                    <option value="{{ $row->LEAVE_YEAR_ID }}"
                      {{ (int)$budget_year === (int)$row->LEAVE_YEAR_ID ? 'selected' : '' }}>
                      {{ $row->LEAVE_YEAR_NAME }}
                    </option>
                  @endforeach
                </select>
                </label>
                <label><i class="fa-regular fa-calendar" aria-hidden="true"></i>
                <select class="form-select" name="month" aria-label="เดือนของตารางเทียบ">
                  <option value="">ทั้งปี</option>
                  @foreach ([10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม', 1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน', 5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม', 9 => 'กันยายน'] as $num => $name)
                    <option value="{{ $num }}" @selected($month === $num)>{{ $name }}</option>
                  @endforeach
                </select>
                </label>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass me-1"></i>{{ __('ค้นหา') }}</button>
      </div>
    </form>

  @include('dashboard_ipd_compare')

  {{-- ข้อมูลบริการ----------------------------------------------------------------------------------------------------------}}
  <section id="hospital" class="pb-2">
    <div class="container-fluid">
    
      <!-- NAV PILLS -->
      <ul class="nav nav-pills overflow-auto flex-nowrap pb-1" id="hospPills" role="tablist">
        <li class="nav-item me-2" role="presentation">
          <button class="nav-link active" id="tab-10985" data-bs-toggle="pill" data-bs-target="#pane-10985" type="button" role="tab" aria-controls="pane-10985" aria-selected="true">
            <i class="fa-solid fa-hospital me-1"></i> รพ.ชานุมาน
          </button>
        </li>
        <li class="nav-item me-2" role="presentation">
          <button class="nav-link" id="tab-10986" data-bs-toggle="pill" data-bs-target="#pane-10986" type="button" role="tab" aria-controls="pane-10986" aria-selected="false">
            <i class="fa-solid fa-hospital me-1"></i> รพ.ปทุมราชวงศา
          </button>
        </li>
        <li class="nav-item me-2" role="presentation">
          <button class="nav-link" id="tab-10987" data-bs-toggle="pill" data-bs-target="#pane-10987" type="button" role="tab" aria-controls="pane-10987" aria-selected="false">
            <i class="fa-solid fa-hospital me-1"></i> รพ.พนา
          </button>
        </li>
        <li class="nav-item me-2" role="presentation">
          <button class="nav-link" id="tab-10988" data-bs-toggle="pill" data-bs-target="#pane-10988" type="button" role="tab" aria-controls="pane-10988" aria-selected="false">
            <i class="fa-solid fa-hospital me-1"></i> รพ.เสนางคนิคม
          </button>
        </li>
        <li class="nav-item me-2" role="presentation">
          <button class="nav-link" id="tab-10989" data-bs-toggle="pill" data-bs-target="#pane-10989" type="button" role="tab" aria-controls="pane-10989" aria-selected="false">
            <i class="fa-solid fa-hospital me-1"></i> รพ.หัวตะพาน
          </button>
        </li>
        <li class="nav-item me-2" role="presentation">
          <button class="nav-link" id="tab-10990" data-bs-toggle="pill" data-bs-target="#pane-10990" type="button" role="tab" aria-controls="pane-10990" aria-selected="false">
            <i class="fa-solid fa-hospital me-1"></i> รพ.ลืออำนาจ
          </button>
        </li>    
        <li class="nav-item me-2" role="presentation">
          <button class="nav-link" id="tab-10703" data-bs-toggle="pill" data-bs-target="#pane-10703" type="button" role="tab" aria-controls="pane-10703" aria-selected="false">
            <i class="fa-solid fa-hospital-user me-1"></i> รพ.อำนาจเจริญ
          </button>
        </li>      
      </ul>

      <!-- TAB PANES -->
      <div class="tab-content mt-3" id="hospPillsContent">

        <!-- 10985 -->
        <div class="tab-pane fade show active" id="pane-10985" role="tabpanel" aria-labelledby="tab-10985" tabindex="0">          
          <!-- IPD -->
          <div class="glass p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold"><i class="fa-solid fa-hospital-user text-primary me-2"></i>[10985] ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลชานุมาน {{ $yearName }}</h6>
              <div class="d-flex align-items-center gap-2">
                <span class="text-secondary small">Update {{$update_at10985}}</span>
              </div>
            </div>
            <div class="row mt-3">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-blue">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 จำนวน AN</h6>
                  </div>
                  <div class="card-body">
                    <div id="an_chart_10985"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-green">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 อัตราครองเตียง (%)</h6>
                  </div>
                  <div class="card-body">
                    <div id="bed_occupancy_10985"></div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-orange">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 AdjRW</h6>
                  </div>
                  <div class="card-body">
                    <div id="adjrw_chart_10985"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-red">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 CMI</h6>
                  </div>
                  <div class="card-body">
                    <div id="cmi_chart_10985"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
              <div id="btn-10985-ipd"></div>
            </div>
            <div class="table-responsive">
              <table id="table10985_ipd" class="table custom-table my-3" width ="100%">
                <thead>
                  <tr>
                    <th class="th-grey" rowspan="2" width ="4%">เดือน</th>
                    <th class="th-blue" rowspan="2">จำนวน AN</th>
                    <th class="th-blue" rowspan="2">วันนอนรวม</th> 
                    <th class="th-green" rowspan="2">อัตราครองเตียง (%)</th>
                    <th class="th-green" rowspan="2">Active Base (เตียง)</th>       
                    <th class="th-orange" rowspan="2">AdjRW</th>  
                    <th class="th-orange" rowspan="2">CMI</th>
                    <th class="th-purple" colspan="3">ค่ารักษาพยาบาล</th>                
                  </tr>    
                  <tr> 
                    <th class="th-purple">ค่ารักษารวม</th>
                    <th class="th-purple">ค่า Lab</th>
                    <th class="th-purple">ค่า ยา</th>                 
                  </tr>    
                </thead>
                <tbody>
                  <?php 
                    $sum_an_total = 0; 
                    $sum_admdate = 0;   
                    $sum_adjrw = 0; 
                    $sum_inc_total = 0;  
                    $sum_inc_lab_total = 0;
                    $sum_inc_drug_total = 0;
                    $bed_report = $ipd_10985[0]->bed_report ?? 30; // ค่าเตียงจาก hospital_config
                  ?>  
                  @foreach($ipd_10985 as $row) 
                  <tr>
                    <td align="center">{{ $row->month }}</td>
                    <td align="right">{{ number_format($row->an_total) }}</td>
                    <td align="right">{{ number_format($row->admdate) }}</td>
                    <td align="right" class="fw-bold text-success">{{ number_format($row->bed_occupancy,2) }}%</td>
                    <td align="right">{{ number_format($row->active_bed,2) }}</td>
                    <td align="right">{{ number_format($row->adjrw,5) }}</td>
                    <td align="right" class="text-primary">{{ number_format($row->cmi,2) }}</td>
                    <td align="right">{{ number_format($row->inc_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_lab_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_drug_total,2) }}</td>
                  </tr>
                  <?php 
                    $sum_an_total += $row->an_total; $sum_admdate += $row->admdate; $sum_adjrw += $row->adjrw;
                    $sum_inc_total += $row->inc_total; $sum_inc_lab_total += $row->inc_lab_total; $sum_inc_drug_total += $row->inc_drug_total;
                  ?>
                  @endforeach 
                  <?php                   
                    $sum_bed_occupancy = ($sum_admdate > 0 && $bed_report > 0) ? round(($sum_admdate * 100) / ($bed_report * $diff_days), 2) : 0;  
                    $sum_active_bed = ($sum_admdate > 0 && $diff_days > 0) ? round($sum_admdate / $diff_days, 2) : 0;
                    $sum_cmi = ($sum_an_total > 0) ? round($sum_adjrw / $sum_an_total, 2) : 0; 
                  ?>   
                  <tr class="tr-total">
                    <td align="center">รวม</td>
                    <td align="right">{{number_format($sum_an_total)}}</td>
                    <td align="right">{{number_format($sum_admdate)}}</td>
                    <td align="right">{{number_format($sum_bed_occupancy,2)}}%</td>     
                    <td align="right">{{number_format($sum_active_bed,2)}}</td>   
                    <td align="right">{{number_format($sum_adjrw,4)}}</td>  
                    <td align="right" class="text-primary">{{number_format($sum_cmi,2)}}</td> 
                    <td align="right">{{number_format($sum_inc_total,2)}}</td>
                    <td align="right">{{number_format($sum_inc_lab_total)}}</td>
                    <td align="right">{{number_format($sum_inc_drug_total,2)}}</td>
                  </tr>   
                </tbody>
              </table>
            </div>
          </div>
          <br>
        </div>
                      <!-- 10986 -->
        <div class="tab-pane fade" id="pane-10986" role="tabpanel" aria-labelledby="tab-10986" tabindex="0">          
          <!-- IPD -->
          <div class="glass p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold"><i class="fa-solid fa-hospital-user text-primary me-2"></i>[10986] ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลปทุมราชวงศา {{ $yearName }}</h6>
              <div class="d-flex align-items-center gap-2">
                <span class="text-secondary small">Update {{$update_at10986}}</span>
              </div>
            </div>
            <div class="row mt-3">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-blue">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 จำนวน AN</h6>
                  </div>
                  <div class="card-body">
                    <div id="an_chart_10986"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-green">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 อัตราครองเตียง (%)</h6>
                  </div>
                  <div class="card-body">
                    <div id="bed_occupancy_10986"></div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-orange">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 AdjRW</h6>
                  </div>
                  <div class="card-body">
                    <div id="adjrw_chart_10986"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-red">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 CMI</h6>
                  </div>
                  <div class="card-body">
                    <div id="cmi_chart_10986"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
              <div id="btn-10986-ipd"></div>
            </div>
            <div class="table-responsive">
              <table id="table10986_ipd" class="table custom-table my-3" width ="100%">
                <thead>
                  <tr>
                    <th class="th-grey" rowspan="2" width ="4%">เดือน</th>
                    <th class="th-blue" rowspan="2">จำนวน AN</th>
                    <th class="th-blue" rowspan="2">วันนอนรวม</th> 
                    <th class="th-green" rowspan="2">อัตราครองเตียง (%)</th>
                    <th class="th-green" rowspan="2">Active Base (เตียง)</th>       
                    <th class="th-orange" rowspan="2">AdjRW</th>  
                    <th class="th-orange" rowspan="2">CMI</th>
                    <th class="th-purple" colspan="3">ค่ารักษาพยาบาล</th>                
                  </tr>    
                  <tr> 
                    <th class="th-purple">ค่ารักษารวม</th>
                    <th class="th-purple">ค่า Lab</th>
                    <th class="th-purple">ค่า ยา</th>                 
                  </tr>    
                </thead>
                <tbody>
                  <?php 
                    $sum_an_total = 0; $sum_admdate = 0; $sum_adjrw = 0; $sum_inc_total = 0; $sum_inc_lab_total = 0; $sum_inc_drug_total = 0;
                    $bed_report = $ipd_10986[0]->bed_report ?? 30;
                  ?>  
                  @foreach($ipd_10986 as $row) 
                  <tr>
                    <td align="center">{{ $row->month }}</td>
                    <td align="right">{{ number_format($row->an_total) }}</td>
                    <td align="right">{{ number_format($row->admdate) }}</td>
                    <td align="right" class="fw-bold text-success">{{ number_format($row->bed_occupancy,2) }}%</td>
                    <td align="right">{{ number_format($row->active_bed,2) }}</td>
                    <td align="right">{{ number_format($row->adjrw,5) }}</td>
                    <td align="right" class="text-primary">{{ number_format($row->cmi,2) }}</td>
                    <td align="right">{{ number_format($row->inc_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_lab_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_drug_total,2) }}</td>
                  </tr>
                  <?php 
                    $sum_an_total += $row->an_total; $sum_admdate += $row->admdate; $sum_adjrw += $row->adjrw;
                    $sum_inc_total += $row->inc_total; $sum_inc_lab_total += $row->inc_lab_total; $sum_inc_drug_total += $row->inc_drug_total;
                  ?>
                  @endforeach 
                  <?php                   
                    $sum_bed_occupancy = ($sum_admdate > 0 && $bed_report > 0) ? round(($sum_admdate * 100) / ($bed_report * $diff_days), 2) : 0;  
                    $sum_active_bed = ($sum_admdate > 0 && $diff_days > 0) ? round($sum_admdate / $diff_days, 2) : 0;
                    $sum_cmi = ($sum_an_total > 0) ? round($sum_adjrw / $sum_an_total, 2) : 0; 
                  ?>   
                  <tr class="tr-total">
                    <td align="center">รวม</td>
                    <td align="right">{{number_format($sum_an_total)}}</td>
                    <td align="right">{{number_format($sum_admdate)}}</td>
                    <td align="right">{{number_format($sum_bed_occupancy,2)}}%</td>     
                    <td align="right">{{number_format($sum_active_bed,2)}}</td>   
                    <td align="right">{{number_format($sum_adjrw,4)}}</td>  
                    <td align="right" class="text-primary">{{number_format($sum_cmi,2)}}</td> 
                    <td align="right">{{number_format($sum_inc_total,2)}}</td>
                    <td align="right">{{number_format($sum_inc_lab_total)}}</td>
                    <td align="right">{{number_format($sum_inc_drug_total,2)}}</td>
                  </tr>   
                </tbody>
              </table>
            </div>
          </div>
          <br>
        </div>

        <!-- 10987 -->
        <div class="tab-pane fade" id="pane-10987" role="tabpanel" aria-labelledby="tab-10987" tabindex="0">          
          <!-- IPD -->
          <div class="glass p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold"><i class="fa-solid fa-hospital-user text-primary me-2"></i>[10987] ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลพนา {{ $yearName }}</h6>
              <div class="d-flex align-items-center gap-2">
                <span class="text-secondary small">Update {{$update_at10987}}</span>
              </div>
            </div>
            <div class="row mt-3">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-blue">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 จำนวน AN</h6>
                  </div>
                  <div class="card-body">
                    <div id="an_chart_10987"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-green">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 อัตราครองเตียง (%)</h6>
                  </div>
                  <div class="card-body">
                    <div id="bed_occupancy_10987"></div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-orange">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 AdjRW</h6>
                  </div>
                  <div class="card-body">
                    <div id="adjrw_chart_10987"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-red">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 CMI</h6>
                  </div>
                  <div class="card-body">
                    <div id="cmi_chart_10987"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
              <div id="btn-10987-ipd"></div>
            </div>
            <div class="table-responsive">
              <table id="table10987_ipd" class="table custom-table my-3" width ="100%">
                <thead>
                  <tr>
                    <th class="th-grey" rowspan="2" width ="4%">เดือน</th>
                    <th class="th-blue" rowspan="2">จำนวน AN</th>
                    <th class="th-blue" rowspan="2">วันนอนรวม</th> 
                    <th class="th-green" rowspan="2">อัตราครองเตียง (%)</th>
                    <th class="th-green" rowspan="2">Active Base (เตียง)</th>       
                    <th class="th-orange" rowspan="2">AdjRW</th>  
                    <th class="th-orange" rowspan="2">CMI</th>
                    <th class="th-purple" colspan="3">ค่ารักษาพยาบาล</th>                
                  </tr>    
                  <tr> 
                    <th class="th-purple">ค่ารักษารวม</th>
                    <th class="th-purple">ค่า Lab</th>
                    <th class="th-purple">ค่า ยา</th>                 
                  </tr>    
                </thead>
                <tbody>
                  <?php 
                    $sum_an_total = 0; $sum_admdate = 0; $sum_adjrw = 0; $sum_inc_total = 0; $sum_inc_lab_total = 0; $sum_inc_drug_total = 0;
                    $bed_report = $ipd_10987[0]->bed_report ?? 30;
                  ?>  
                  @foreach($ipd_10987 as $row) 
                  <tr>
                    <td align="center">{{ $row->month }}</td>
                    <td align="right">{{ number_format($row->an_total) }}</td>
                    <td align="right">{{ number_format($row->admdate) }}</td>
                    <td align="right" class="fw-bold text-success">{{ number_format($row->bed_occupancy,2) }}%</td>
                    <td align="right">{{ number_format($row->active_bed,2) }}</td>
                    <td align="right">{{ number_format($row->adjrw,5) }}</td>
                    <td align="right" class="text-primary">{{ number_format($row->cmi,2) }}</td>
                    <td align="right">{{ number_format($row->inc_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_lab_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_drug_total,2) }}</td>
                  </tr>
                  <?php 
                    $sum_an_total += $row->an_total; $sum_admdate += $row->admdate; $sum_adjrw += $row->adjrw;
                    $sum_inc_total += $row->inc_total; $sum_inc_lab_total += $row->inc_lab_total; $sum_inc_drug_total += $row->inc_drug_total;
                  ?>
                  @endforeach 
                  <?php                   
                    $sum_bed_occupancy = ($sum_admdate > 0 && $bed_report > 0) ? round(($sum_admdate * 100) / ($bed_report * $diff_days), 2) : 0;  
                    $sum_active_bed = ($sum_admdate > 0 && $diff_days > 0) ? round($sum_admdate / $diff_days, 2) : 0;
                    $sum_cmi = ($sum_an_total > 0) ? round($sum_adjrw / $sum_an_total, 2) : 0; 
                  ?>   
                  <tr class="tr-total">
                    <td align="center">รวม</td>
                    <td align="right">{{number_format($sum_an_total)}}</td>
                    <td align="right">{{number_format($sum_admdate)}}</td>
                    <td align="right">{{number_format($sum_bed_occupancy,2)}}%</td>     
                    <td align="right">{{number_format($sum_active_bed,2)}}</td>   
                    <td align="right">{{number_format($sum_adjrw,4)}}</td>  
                    <td align="right" class="text-primary">{{number_format($sum_cmi,2)}}</td> 
                    <td align="right">{{number_format($sum_inc_total,2)}}</td>
                    <td align="right">{{number_format($sum_inc_lab_total)}}</td>
                    <td align="right">{{number_format($sum_inc_drug_total,2)}}</td>
                  </tr>   
                </tbody>
              </table>
            </div>
          </div>
          <br>
        </div>

        <!-- 10988 -->
        <div class="tab-pane fade" id="pane-10988" role="tabpanel" aria-labelledby="tab-10988" tabindex="0">          
          <!-- IPD -->
          <div class="glass p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold"><i class="fa-solid fa-hospital-user text-primary me-2"></i>[10988] ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลเสนางคนิคม {{ $yearName }}</h6>
              <div class="d-flex align-items-center gap-2">
                <span class="text-secondary small">Update {{$update_at10988}}</span>
              </div>
            </div>
            <div class="row mt-3">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-blue">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 จำนวน AN</h6>
                  </div>
                  <div class="card-body">
                    <div id="an_chart_10988"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-green">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 อัตราครองเตียง (%)</h6>
                  </div>
                  <div class="card-body">
                    <div id="bed_occupancy_10988"></div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-orange">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 AdjRW</h6>
                  </div>
                  <div class="card-body">
                    <div id="adjrw_chart_10988"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-red">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 CMI</h6>
                  </div>
                  <div class="card-body">
                    <div id="cmi_chart_10988"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
              <div id="btn-10988-ipd"></div>
            </div>
            <div class="table-responsive">
              <table id="table10988_ipd" class="table custom-table my-3" width ="100%">
                <thead>
                  <tr>
                    <th class="th-grey" rowspan="2" width ="4%">เดือน</th>
                    <th class="th-blue" rowspan="2">จำนวน AN</th>
                    <th class="th-blue" rowspan="2">วันนอนรวม</th> 
                    <th class="th-green" rowspan="2">อัตราครองเตียง (%)</th>
                    <th class="th-green" rowspan="2">Active Base (เตียง)</th>       
                    <th class="th-orange" rowspan="2">AdjRW</th>  
                    <th class="th-orange" rowspan="2">CMI</th>
                    <th class="th-purple" colspan="3">ค่ารักษาพยาบาล</th>                
                  </tr>    
                  <tr> 
                    <th class="th-purple">ค่ารักษารวม</th>
                    <th class="th-purple">ค่า Lab</th>
                    <th class="th-purple">ค่า ยา</th>                 
                  </tr>    
                </thead>
                <tbody>
                  <?php 
                    $sum_an_total = 0; $sum_admdate = 0; $sum_adjrw = 0; $sum_inc_total = 0; $sum_inc_lab_total = 0; $sum_inc_drug_total = 0;
                    $bed_report = $ipd_10988[0]->bed_report ?? 30;
                  ?>  
                  @foreach($ipd_10988 as $row) 
                  <tr>
                    <td align="center">{{ $row->month }}</td>
                    <td align="right">{{ number_format($row->an_total) }}</td>
                    <td align="right">{{ number_format($row->admdate) }}</td>
                    <td align="right" class="fw-bold text-success">{{ number_format($row->bed_occupancy,2) }}%</td>
                    <td align="right">{{ number_format($row->active_bed,2) }}</td>
                    <td align="right">{{ number_format($row->adjrw,5) }}</td>
                    <td align="right" class="text-primary">{{ number_format($row->cmi,2) }}</td>
                    <td align="right">{{ number_format($row->inc_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_lab_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_drug_total,2) }}</td>
                  </tr>
                  <?php 
                    $sum_an_total += $row->an_total; $sum_admdate += $row->admdate; $sum_adjrw += $row->adjrw;
                    $sum_inc_total += $row->inc_total; $sum_inc_lab_total += $row->inc_lab_total; $sum_inc_drug_total += $row->inc_drug_total;
                  ?>
                  @endforeach 
                  <?php                   
                    $sum_bed_occupancy = ($sum_admdate > 0 && $bed_report > 0) ? round(($sum_admdate * 100) / ($bed_report * $diff_days), 2) : 0;  
                    $sum_active_bed = ($sum_admdate > 0 && $diff_days > 0) ? round($sum_admdate / $diff_days, 2) : 0;
                    $sum_cmi = ($sum_an_total > 0) ? round($sum_adjrw / $sum_an_total, 2) : 0; 
                  ?>   
                  <tr class="tr-total">
                    <td align="center">รวม</td>
                    <td align="right">{{number_format($sum_an_total)}}</td>
                    <td align="right">{{number_format($sum_admdate)}}</td>
                    <td align="right">{{number_format($sum_bed_occupancy,2)}}%</td>     
                    <td align="right">{{number_format($sum_active_bed,2)}}</td>   
                    <td align="right">{{number_format($sum_adjrw,4)}}</td>  
                    <td align="right" class="text-primary">{{number_format($sum_cmi,2)}}</td> 
                    <td align="right">{{number_format($sum_inc_total,2)}}</td>
                    <td align="right">{{number_format($sum_inc_lab_total)}}</td>
                    <td align="right">{{number_format($sum_inc_drug_total,2)}}</td>
                  </tr>   
                </tbody>
              </table>
            </div>
          </div>
          <br>
        </div>

        <!-- 10989 -->
        <div class="tab-pane fade" id="pane-10989" role="tabpanel" aria-labelledby="tab-10989" tabindex="0">          
          <!-- IPD -->
          <div class="glass p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold"><i class="fa-solid fa-hospital-user text-primary me-2"></i>[10989] ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลหัวตะพาน {{ $yearName }}</h6>
              <div class="d-flex align-items-center gap-2">
                <span class="text-secondary small">Update {{$update_at10989}}</span>
              </div>
            </div>
            <div class="row mt-3">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-blue">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 จำนวน AN</h6>
                  </div>
                  <div class="card-body">
                    <div id="an_chart_10989"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-green">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 อัตราครองเตียง (%)</h6>
                  </div>
                  <div class="card-body">
                    <div id="bed_occupancy_10989"></div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-orange">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 AdjRW</h6>
                  </div>
                  <div class="card-body">
                    <div id="adjrw_chart_10989"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-red">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 CMI</h6>
                  </div>
                  <div class="card-body">
                    <div id="cmi_chart_10989"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
              <div id="btn-10989-ipd"></div>
            </div>
            <div class="table-responsive">
              <table id="table10989_ipd" class="table custom-table my-3" width ="100%">
                <thead>
                  <tr>
                    <th class="th-grey" rowspan="2" width ="4%">เดือน</th>
                    <th class="th-blue" rowspan="2">จำนวน AN</th>
                    <th class="th-blue" rowspan="2">วันนอนรวม</th> 
                    <th class="th-green" rowspan="2">อัตราครองเตียง (%)</th>
                    <th class="th-green" rowspan="2">Active Base (เตียง)</th>       
                    <th class="th-orange" rowspan="2">AdjRW</th>  
                    <th class="th-orange" rowspan="2">CMI</th>
                    <th class="th-purple" colspan="3">ค่ารักษาพยาบาล</th>                
                  </tr>    
                  <tr> 
                    <th class="th-purple">ค่ารักษารวม</th>
                    <th class="th-purple">ค่า Lab</th>
                    <th class="th-purple">ค่า ยา</th>                 
                  </tr>    
                </thead>
                <tbody>
                  <?php 
                    $sum_an_total = 0; $sum_admdate = 0; $sum_adjrw = 0; $sum_inc_total = 0; $sum_inc_lab_total = 0; $sum_inc_drug_total = 0;
                    $bed_report = $ipd_10989[0]->bed_report ?? 30;
                  ?>  
                  @foreach($ipd_10989 as $row) 
                  <tr>
                    <td align="center">{{ $row->month }}</td>
                    <td align="right">{{ number_format($row->an_total) }}</td>
                    <td align="right">{{ number_format($row->admdate) }}</td>
                    <td align="right" class="fw-bold text-success">{{ number_format($row->bed_occupancy,2) }}%</td>
                    <td align="right">{{ number_format($row->active_bed,2) }}</td>
                    <td align="right">{{ number_format($row->adjrw,5) }}</td>
                    <td align="right" class="text-primary">{{ number_format($row->cmi,2) }}</td>
                    <td align="right">{{ number_format($row->inc_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_lab_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_drug_total,2) }}</td>
                  </tr>
                  <?php 
                    $sum_an_total += $row->an_total; $sum_admdate += $row->admdate; $sum_adjrw += $row->adjrw;
                    $sum_inc_total += $row->inc_total; $sum_inc_lab_total += $row->inc_lab_total; $sum_inc_drug_total += $row->inc_drug_total;
                  ?>
                  @endforeach 
                  <?php                   
                    $sum_bed_occupancy = ($sum_admdate > 0 && $bed_report > 0) ? round(($sum_admdate * 100) / ($bed_report * $diff_days), 2) : 0;  
                    $sum_active_bed = ($sum_admdate > 0 && $diff_days > 0) ? round($sum_admdate / $diff_days, 2) : 0;
                    $sum_cmi = ($sum_an_total > 0) ? round($sum_adjrw / $sum_an_total, 2) : 0; 
                  ?>   
                  <tr class="tr-total">
                    <td align="center">รวม</td>
                    <td align="right">{{number_format($sum_an_total)}}</td>
                    <td align="right">{{number_format($sum_admdate)}}</td>
                    <td align="right">{{number_format($sum_bed_occupancy,2)}}%</td>     
                    <td align="right">{{number_format($sum_active_bed,2)}}</td>   
                    <td align="right">{{number_format($sum_adjrw,4)}}</td>  
                    <td align="right" class="text-primary">{{number_format($sum_cmi,2)}}</td> 
                    <td align="right">{{number_format($sum_inc_total,2)}}</td>
                    <td align="right">{{number_format($sum_inc_lab_total)}}</td>
                    <td align="right">{{number_format($sum_inc_drug_total,2)}}</td>
                  </tr>   
                </tbody>
              </table>
            </div>
          </div>
          <br>
        </div>

        <!-- 10990 -->
        <div class="tab-pane fade" id="pane-10990" role="tabpanel" aria-labelledby="tab-10990" tabindex="0">          
          <!-- IPD -->
          <div class="glass p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold"><i class="fa-solid fa-hospital-user text-primary me-2"></i>[10990] ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลลืออำนาจ {{ $yearName }}</h6>
              <div class="d-flex align-items-center gap-2">
                <span class="text-secondary small">Update {{$update_at10990}}</span>
              </div>
            </div>
            <div class="row mt-3">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-blue">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 จำนวน AN</h6>
                  </div>
                  <div class="card-body">
                    <div id="an_chart_10990"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-green">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 อัตราครองเตียง (%)</h6>
                  </div>
                  <div class="card-body">
                    <div id="bed_occupancy_10990"></div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-orange">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 AdjRW</h6>
                  </div>
                  <div class="card-body">
                    <div id="adjrw_chart_10990"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-red">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 CMI</h6>
                  </div>
                  <div class="card-body">
                    <div id="cmi_chart_10990"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
              <div id="btn-10990-ipd"></div>
            </div>
            <div class="table-responsive">
              <table id="table10990_ipd" class="table custom-table my-3" width ="100%">
                <thead>
                  <tr>
                    <th class="th-grey" rowspan="2" width ="4%">เดือน</th>
                    <th class="th-blue" rowspan="2">จำนวน AN</th>
                    <th class="th-blue" rowspan="2">วันนอนรวม</th> 
                    <th class="th-green" rowspan="2">อัตราครองเตียง (%)</th>
                    <th class="th-green" rowspan="2">Active Base (เตียง)</th>       
                    <th class="th-orange" rowspan="2">AdjRW</th>  
                    <th class="th-orange" rowspan="2">CMI</th>
                    <th class="th-purple" colspan="3">ค่ารักษาพยาบาล</th>                
                  </tr>    
                  <tr> 
                    <th class="th-purple">ค่ารักษารวม</th>
                    <th class="th-purple">ค่า Lab</th>
                    <th class="th-purple">ค่า ยา</th>                 
                  </tr>    
                </thead>
                <tbody>
                  <?php 
                    $sum_an_total = 0; $sum_admdate = 0; $sum_adjrw = 0; $sum_inc_total = 0; $sum_inc_lab_total = 0; $sum_inc_drug_total = 0;
                    $bed_report = $ipd_10990[0]->bed_report ?? 30;
                  ?>  
                  @foreach($ipd_10990 as $row) 
                  <tr>
                    <td align="center">{{ $row->month }}</td>
                    <td align="right">{{ number_format($row->an_total) }}</td>
                    <td align="right">{{ number_format($row->admdate) }}</td>
                    <td align="right" class="fw-bold text-success">{{ number_format($row->bed_occupancy,2) }}%</td>
                    <td align="right">{{ number_format($row->active_bed,2) }}</td>
                    <td align="right">{{ number_format($row->adjrw,5) }}</td>
                    <td align="right" class="text-primary">{{ number_format($row->cmi,2) }}</td>
                    <td align="right">{{ number_format($row->inc_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_lab_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_drug_total,2) }}</td>
                  </tr>
                  <?php 
                    $sum_an_total += $row->an_total; $sum_admdate += $row->admdate; $sum_adjrw += $row->adjrw;
                    $sum_inc_total += $row->inc_total; $sum_inc_lab_total += $row->inc_lab_total; $sum_inc_drug_total += $row->inc_drug_total;
                  ?>
                  @endforeach 
                  <?php                   
                    $sum_bed_occupancy = ($sum_admdate > 0 && $bed_report > 0) ? round(($sum_admdate * 100) / ($bed_report * $diff_days), 2) : 0;  
                    $sum_active_bed = ($sum_admdate > 0 && $diff_days > 0) ? round($sum_admdate / $diff_days, 2) : 0;
                    $sum_cmi = ($sum_an_total > 0) ? round($sum_adjrw / $sum_an_total, 2) : 0; 
                  ?>   
                  <tr class="tr-total">
                    <td align="center">รวม</td>
                    <td align="right">{{number_format($sum_an_total)}}</td>
                    <td align="right">{{number_format($sum_admdate)}}</td>
                    <td align="right">{{number_format($sum_bed_occupancy,2)}}%</td>     
                    <td align="right">{{number_format($sum_active_bed,2)}}</td>   
                    <td align="right">{{number_format($sum_adjrw,4)}}</td>  
                    <td align="right" class="text-primary">{{number_format($sum_cmi,2)}}</td> 
                    <td align="right">{{number_format($sum_inc_total,2)}}</td>
                    <td align="right">{{number_format($sum_inc_lab_total)}}</td>
                    <td align="right">{{number_format($sum_inc_drug_total,2)}}</td>
                  </tr>   
                </tbody>
              </table>
            </div>
          </div>
          <br>
        </div>

        <!-- 10703 -->
        <div class="tab-pane fade" id="pane-10703" role="tabpanel" aria-labelledby="tab-10703" tabindex="0">          
          <!-- IPD -->
          <div class="glass p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold"><i class="fa-solid fa-hospital-user text-primary me-2"></i>[10703] ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลอำนาจเจริญ {{ $yearName }}</h6>
              <div class="d-flex align-items-center gap-2">
                <span class="text-secondary small">Update {{$update_at10703}}</span>
              </div>
            </div>
            <div class="row mt-3">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-blue">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 จำนวน AN</h6>
                  </div>
                  <div class="card-body">
                    <div id="an_chart_10703"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-green">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📈 อัตราครองเตียง (%)</h6>
                  </div>
                  <div class="card-body">
                    <div id="bed_occupancy_10703"></div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-orange">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 AdjRW</h6>
                  </div>
                  <div class="card-body">
                    <div id="adjrw_chart_10703"></div>
                  </div>
                </div>
              </div>
              <div class="col-md-6 mb-4">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden card-chart-red">
                  <div class="card-header py-2">
                    <h6 class="text-center fw-bold mb-0">📊 CMI</h6>
                  </div>
                  <div class="card-body">
                    <div id="cmi_chart_10703"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
              <div id="btn-10703-ipd"></div>
            </div>
            <div class="table-responsive">
              <table id="table10703_ipd" class="table custom-table my-3" width ="100%">
                <thead>
                  <tr>
                    <th class="th-grey" rowspan="2" width ="4%">เดือน</th>
                    <th class="th-blue" rowspan="2">จำนวน AN</th>
                    <th class="th-blue" rowspan="2">วันนอนรวม</th> 
                    <th class="th-green" rowspan="2">อัตราครองเตียง (%)</th>
                    <th class="th-green" rowspan="2">Active Base (เตียง)</th>       
                    <th class="th-orange" rowspan="2">AdjRW</th>  
                    <th class="th-orange" rowspan="2">CMI</th>
                    <th class="th-purple" colspan="3">ค่ารักษาพยาบาล</th>                
                  </tr>    
                  <tr> 
                    <th class="th-purple">ค่ารักษารวม</th>
                    <th class="th-purple">ค่า Lab</th>
                    <th class="th-purple">ค่า ยา</th>                 
                  </tr>    
                </thead>
                <tbody>
                  <?php 
                    $sum_an_total = 0; $sum_admdate = 0; $sum_adjrw = 0; $sum_inc_total = 0; $sum_inc_lab_total = 0; $sum_inc_drug_total = 0;
                    $bed_report = $ipd_10703[0]->bed_report ?? 432;
                  ?>  
                  @foreach($ipd_10703 as $row) 
                  <tr>
                    <td align="center">{{ $row->month }}</td>
                    <td align="right">{{ number_format($row->an_total) }}</td>
                    <td align="right">{{ number_format($row->admdate) }}</td>
                    <td align="right" class="fw-bold text-success">{{ number_format($row->bed_occupancy,2) }}%</td>
                    <td align="right">{{ number_format($row->active_bed,2) }}</td>
                    <td align="right">{{ number_format($row->adjrw,5) }}</td>
                    <td align="right" class="text-primary">{{ number_format($row->cmi,2) }}</td>
                    <td align="right">{{ number_format($row->inc_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_lab_total,2) }}</td>
                    <td align="right">{{ number_format($row->inc_drug_total,2) }}</td>
                  </tr>
                  <?php 
                    $sum_an_total += $row->an_total; $sum_admdate += $row->admdate; $sum_adjrw += $row->adjrw;
                    $sum_inc_total += $row->inc_total; $sum_inc_lab_total += $row->inc_lab_total; $sum_inc_drug_total += $row->inc_drug_total;
                  ?>
                  @endforeach 
                  <?php                   
                    $sum_bed_occupancy = ($sum_admdate > 0 && $bed_report > 0) ? round(($sum_admdate * 100) / ($bed_report * $diff_days), 2) : 0;  
                    $sum_active_bed = ($sum_admdate > 0 && $diff_days > 0) ? round($sum_admdate / $diff_days, 2) : 0;
                    $sum_cmi = ($sum_an_total > 0) ? round($sum_adjrw / $sum_an_total, 2) : 0; 
                  ?>   
                  <tr class="tr-total">
                    <td align="center">รวม</td>
                    <td align="right">{{number_format($sum_an_total)}}</td>
                    <td align="right">{{number_format($sum_admdate)}}</td>
                    <td align="right">{{number_format($sum_bed_occupancy,2)}}%</td>     
                    <td align="right">{{number_format($sum_active_bed,2)}}</td>   
                    <td align="right">{{number_format($sum_adjrw,4)}}</td>  
                    <td align="right" class="text-primary">{{number_format($sum_cmi,2)}}</td> 
                    <td align="right">{{number_format($sum_inc_total,2)}}</td>
                    <td align="right">{{number_format($sum_inc_lab_total)}}</td>
                    <td align="right">{{number_format($sum_inc_drug_total,2)}}</td>
                  </tr>   
                </tbody>
              </table>
            </div>
          </div>
          <br>   
        <!-- END 10703 --> 
        </div>

      <!-- TAB PANES -->
      </div>
    </div>
  </section>
  </div>{{-- จบโซนรายงานย้อนหลัง --}}

<!-- แจังเตือน login--------------------------------------------------------------------------------------------------- -->
   @if($errors->any())
    <script>
        Swal.fire({
            icon: 'error',
            title: 'ผิดพลาด',
            text: '{{ $errors->first() }}', // แสดง error แรก
            confirmButtonText: 'ตกลง'
        });
    </script>
    @endif

@endsection



<!-- script กราฟ  ---------------------------------------------------------------------------------------->
@push('scripts')
<script src="{{ asset('assets/vendor/apexcharts/apexcharts.min.js') }}"></script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      // ✅ ดึงข้อมูลจาก PHP
      const months = {!! json_encode($ipd_10985->pluck('month')) !!};
      const an_total = {!! json_encode($ipd_10985->pluck('an_total')) !!};
      const adjrw = {!! json_encode($ipd_10985->pluck('adjrw')) !!};
      const bed_occupancy = {!! json_encode($ipd_10985->pluck('bed_occupancy')) !!};
      const cmi = {!! json_encode($ipd_10985->pluck('cmi')) !!};

      // 💙 กราฟจำนวน AN
      const anChart = new ApexCharts(document.querySelector("#an_chart_10985"), {
        series: [{
          name: 'จำนวน AN',
          data: an_total
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#2563eb'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? Math.round(val).toLocaleString('th-TH') : '',
          style: { fontSize: '11px', colors: ['#2563eb'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ราย' },
          labels: { formatter: val => Math.round(val).toLocaleString('th-TH') }
        }
      });
      anChart.render();

      // 🧡 กราฟ AdjRW
      const adjrwChart = new ApexCharts(document.querySelector("#adjrw_chart_10985"), {
        series: [{
          name: 'AdjRW',
          data: adjrw
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#d97706'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#d97706'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'AdjRW' },
          labels: { formatter: val => parseFloat(val).toFixed(2) }
        }
      });
      adjrwChart.render();

      // 💚 กราฟอัตราครองเตียง
      const bedChart = new ApexCharts(document.querySelector("#bed_occupancy_10985"), {
        series: [{
          name: 'อัตราครองเตียง (%)',
          data: bed_occupancy
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#10b981'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(1) + '%' : '',
          style: { fontSize: '11px', colors: ['#10b981'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ร้อยละ (%)' },
          labels: { formatter: val => val.toFixed(1) }
        }
      });
      bedChart.render();

      // ❤️ กราฟ CMI
      const cmiChart = new ApexCharts(document.querySelector("#cmi_chart_10985"), {
        series: [{
          name: 'CMI',
          data: cmi
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#ef4444'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#ef4444'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ค่า CMI' },
          labels: { formatter: val => val.toFixed(2) }
        }
      });
      cmiChart.render();

    });
  </script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      // ✅ ดึงข้อมูลจาก PHP
      const months = {!! json_encode($ipd_10986->pluck('month')) !!};
      const an_total = {!! json_encode($ipd_10986->pluck('an_total')) !!};
      const adjrw = {!! json_encode($ipd_10986->pluck('adjrw')) !!};
      const bed_occupancy = {!! json_encode($ipd_10986->pluck('bed_occupancy')) !!};
      const cmi = {!! json_encode($ipd_10986->pluck('cmi')) !!};

      // 💙 กราฟจำนวน AN
      const anChart = new ApexCharts(document.querySelector("#an_chart_10986"), {
        series: [{
          name: 'จำนวน AN',
          data: an_total
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#2563eb'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? Math.round(val).toLocaleString('th-TH') : '',
          style: { fontSize: '11px', colors: ['#2563eb'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ราย' },
          labels: { formatter: val => Math.round(val).toLocaleString('th-TH') }
        }
      });
      anChart.render();

      // 🧡 กราฟ AdjRW
      const adjrwChart = new ApexCharts(document.querySelector("#adjrw_chart_10986"), {
        series: [{
          name: 'AdjRW',
          data: adjrw
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#d97706'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#d97706'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'AdjRW' },
          labels: { formatter: val => parseFloat(val).toFixed(2) }
        }
      });
      adjrwChart.render();

      // 💚 กราฟอัตราครองเตียง
      const bedChart = new ApexCharts(document.querySelector("#bed_occupancy_10986"), {
        series: [{
          name: 'อัตราครองเตียง (%)',
          data: bed_occupancy
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#10b981'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(1) + '%' : '',
          style: { fontSize: '11px', colors: ['#10b981'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ร้อยละ (%)' },
          labels: { formatter: val => val.toFixed(1) }
        }
      });
      bedChart.render();

      // ❤️ กราฟ CMI
      const cmiChart = new ApexCharts(document.querySelector("#cmi_chart_10986"), {
        series: [{
          name: 'CMI',
          data: cmi
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#ef4444'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#ef4444'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ค่า CMI' },
          labels: { formatter: val => val.toFixed(2) }
        }
      });
      cmiChart.render();

    });
  </script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      // ✅ ดึงข้อมูลจาก PHP
      const months = {!! json_encode($ipd_10987->pluck('month')) !!};
      const an_total = {!! json_encode($ipd_10987->pluck('an_total')) !!};
      const adjrw = {!! json_encode($ipd_10987->pluck('adjrw')) !!};
      const bed_occupancy = {!! json_encode($ipd_10987->pluck('bed_occupancy')) !!};
      const cmi = {!! json_encode($ipd_10987->pluck('cmi')) !!};

      // 💙 กราฟจำนวน AN
      const anChart = new ApexCharts(document.querySelector("#an_chart_10987"), {
        series: [{
          name: 'จำนวน AN',
          data: an_total
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#2563eb'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? Math.round(val).toLocaleString('th-TH') : '',
          style: { fontSize: '11px', colors: ['#2563eb'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ราย' },
          labels: { formatter: val => Math.round(val).toLocaleString('th-TH') }
        }
      });
      anChart.render();

      // 🧡 กราฟ AdjRW
      const adjrwChart = new ApexCharts(document.querySelector("#adjrw_chart_10987"), {
        series: [{
          name: 'AdjRW',
          data: adjrw
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#d97706'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#d97706'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'AdjRW' },
          labels: { formatter: val => parseFloat(val).toFixed(2) }
        }
      });
      adjrwChart.render();

      // 💚 กราฟอัตราครองเตียง
      const bedChart = new ApexCharts(document.querySelector("#bed_occupancy_10987"), {
        series: [{
          name: 'อัตราครองเตียง (%)',
          data: bed_occupancy
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#10b981'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(1) + '%' : '',
          style: { fontSize: '11px', colors: ['#10b981'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ร้อยละ (%)' },
          labels: { formatter: val => val.toFixed(1) }
        }
      });
      bedChart.render();

      // ❤️ กราฟ CMI
      const cmiChart = new ApexCharts(document.querySelector("#cmi_chart_10987"), {
        series: [{
          name: 'CMI',
          data: cmi
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#ef4444'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#ef4444'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ค่า CMI' },
          labels: { formatter: val => val.toFixed(2) }
        }
      });
      cmiChart.render();

    });
  </script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      // ✅ ดึงข้อมูลจาก PHP
      const months = {!! json_encode($ipd_10988->pluck('month')) !!};
      const an_total = {!! json_encode($ipd_10988->pluck('an_total')) !!};
      const adjrw = {!! json_encode($ipd_10988->pluck('adjrw')) !!};
      const bed_occupancy = {!! json_encode($ipd_10988->pluck('bed_occupancy')) !!};
      const cmi = {!! json_encode($ipd_10988->pluck('cmi')) !!};

      // 💙 กราฟจำนวน AN
      const anChart = new ApexCharts(document.querySelector("#an_chart_10988"), {
        series: [{
          name: 'จำนวน AN',
          data: an_total
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#2563eb'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? Math.round(val).toLocaleString('th-TH') : '',
          style: { fontSize: '11px', colors: ['#2563eb'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ราย' },
          labels: { formatter: val => Math.round(val).toLocaleString('th-TH') }
        }
      });
      anChart.render();

      // 🧡 กราฟ AdjRW
      const adjrwChart = new ApexCharts(document.querySelector("#adjrw_chart_10988"), {
        series: [{
          name: 'AdjRW',
          data: adjrw
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#d97706'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#d97706'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'AdjRW' },
          labels: { formatter: val => parseFloat(val).toFixed(2) }
        }
      });
      adjrwChart.render();

      // 💚 กราฟอัตราครองเตียง
      const bedChart = new ApexCharts(document.querySelector("#bed_occupancy_10988"), {
        series: [{
          name: 'อัตราครองเตียง (%)',
          data: bed_occupancy
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#10b981'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(1) + '%' : '',
          style: { fontSize: '11px', colors: ['#10b981'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ร้อยละ (%)' },
          labels: { formatter: val => val.toFixed(1) }
        }
      });
      bedChart.render();

      // ❤️ กราฟ CMI
      const cmiChart = new ApexCharts(document.querySelector("#cmi_chart_10988"), {
        series: [{
          name: 'CMI',
          data: cmi
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#ef4444'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#ef4444'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ค่า CMI' },
          labels: { formatter: val => val.toFixed(2) }
        }
      });
      cmiChart.render();

    });
  </script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      // ✅ ดึงข้อมูลจาก PHP
      const months = {!! json_encode($ipd_10989->pluck('month')) !!};
      const an_total = {!! json_encode($ipd_10989->pluck('an_total')) !!};
      const adjrw = {!! json_encode($ipd_10989->pluck('adjrw')) !!};
      const bed_occupancy = {!! json_encode($ipd_10989->pluck('bed_occupancy')) !!};
      const cmi = {!! json_encode($ipd_10989->pluck('cmi')) !!};

      // 💙 กราฟจำนวน AN
      const anChart = new ApexCharts(document.querySelector("#an_chart_10989"), {
        series: [{
          name: 'จำนวน AN',
          data: an_total
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#2563eb'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? Math.round(val).toLocaleString('th-TH') : '',
          style: { fontSize: '11px', colors: ['#2563eb'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ราย' },
          labels: { formatter: val => Math.round(val).toLocaleString('th-TH') }
        }
      });
      anChart.render();

      // 🧡 กราฟ AdjRW
      const adjrwChart = new ApexCharts(document.querySelector("#adjrw_chart_10989"), {
        series: [{
          name: 'AdjRW',
          data: adjrw
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#d97706'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#d97706'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'AdjRW' },
          labels: { formatter: val => parseFloat(val).toFixed(2) }
        }
      });
      adjrwChart.render();

      // 💚 กราฟอัตราครองเตียง
      const bedChart = new ApexCharts(document.querySelector("#bed_occupancy_10989"), {
        series: [{
          name: 'อัตราครองเตียง (%)',
          data: bed_occupancy
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#10b981'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(1) + '%' : '',
          style: { fontSize: '11px', colors: ['#10b981'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ร้อยละ (%)' },
          labels: { formatter: val => val.toFixed(1) }
        }
      });
      bedChart.render();

      // ❤️ กราฟ CMI
      const cmiChart = new ApexCharts(document.querySelector("#cmi_chart_10989"), {
        series: [{
          name: 'CMI',
          data: cmi
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#ef4444'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#ef4444'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ค่า CMI' },
          labels: { formatter: val => val.toFixed(2) }
        }
      });
      cmiChart.render();

    });
  </script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      // ✅ ดึงข้อมูลจาก PHP
      const months = {!! json_encode($ipd_10990->pluck('month')) !!};
      const an_total = {!! json_encode($ipd_10990->pluck('an_total')) !!};
      const adjrw = {!! json_encode($ipd_10990->pluck('adjrw')) !!};
      const bed_occupancy = {!! json_encode($ipd_10990->pluck('bed_occupancy')) !!};
      const cmi = {!! json_encode($ipd_10990->pluck('cmi')) !!};

      // 💙 กราฟจำนวน AN
      const anChart = new ApexCharts(document.querySelector("#an_chart_10990"), {
        series: [{
          name: 'จำนวน AN',
          data: an_total
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#2563eb'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? Math.round(val).toLocaleString('th-TH') : '',
          style: { fontSize: '11px', colors: ['#2563eb'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ราย' },
          labels: { formatter: val => Math.round(val).toLocaleString('th-TH') }
        }
      });
      anChart.render();

      // 🧡 กราฟ AdjRW
      const adjrwChart = new ApexCharts(document.querySelector("#adjrw_chart_10990"), {
        series: [{
          name: 'AdjRW',
          data: adjrw
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#d97706'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#d97706'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'AdjRW' },
          labels: { formatter: val => parseFloat(val).toFixed(2) }
        }
      });
      adjrwChart.render();

      // 💚 กราฟอัตราครองเตียง
      const bedChart = new ApexCharts(document.querySelector("#bed_occupancy_10990"), {
        series: [{
          name: 'อัตราครองเตียง (%)',
          data: bed_occupancy
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#10b981'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(1) + '%' : '',
          style: { fontSize: '11px', colors: ['#10b981'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ร้อยละ (%)' },
          labels: { formatter: val => val.toFixed(1) }
        }
      });
      bedChart.render();

      // ❤️ กราฟ CMI
      const cmiChart = new ApexCharts(document.querySelector("#cmi_chart_10990"), {
        series: [{
          name: 'CMI',
          data: cmi
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#ef4444'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#ef4444'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ค่า CMI' },
          labels: { formatter: val => val.toFixed(2) }
        }
      });
      cmiChart.render();

    });
  </script>
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      // ✅ ดึงข้อมูลจาก PHP
      const months = {!! json_encode($ipd_10703->pluck('month')) !!};
      const an_total = {!! json_encode($ipd_10703->pluck('an_total')) !!};
      const adjrw = {!! json_encode($ipd_10703->pluck('adjrw')) !!};
      const bed_occupancy = {!! json_encode($ipd_10703->pluck('bed_occupancy')) !!};
      const cmi = {!! json_encode($ipd_10703->pluck('cmi')) !!};

      // 💙 กราฟจำนวน AN
      const anChart = new ApexCharts(document.querySelector("#an_chart_10703"), {
        series: [{
          name: 'จำนวน AN',
          data: an_total
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#2563eb'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? Math.round(val).toLocaleString('th-TH') : '',
          style: { fontSize: '11px', colors: ['#2563eb'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ราย' },
          labels: { formatter: val => Math.round(val).toLocaleString('th-TH') }
        }
      });
      anChart.render();

      // 🧡 กราฟ AdjRW
      const adjrwChart = new ApexCharts(document.querySelector("#adjrw_chart_10703"), {
        series: [{
          name: 'AdjRW',
          data: adjrw
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#d97706'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#d97706'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'AdjRW' },
          labels: { formatter: val => parseFloat(val).toFixed(2) }
        }
      });
      adjrwChart.render();

      // 💚 กราฟอัตราครองเตียง
      const bedChart = new ApexCharts(document.querySelector("#bed_occupancy_10703"), {
        series: [{
          name: 'อัตราครองเตียง (%)',
          data: bed_occupancy
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#10b981'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(1) + '%' : '',
          style: { fontSize: '11px', colors: ['#10b981'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ร้อยละ (%)' },
          labels: { formatter: val => val.toFixed(1) }
        }
      });
      bedChart.render();

      // ❤️ กราฟ CMI
      const cmiChart = new ApexCharts(document.querySelector("#cmi_chart_10703"), {
        series: [{
          name: 'CMI',
          data: cmi
        }],
        chart: {
          height: 250,
          type: 'area',
          toolbar: { show: false },
          animations: { enabled: true, easing: 'easeinout', speed: 800 }
        },
        colors: ['#ef4444'],
        markers: { size: 4 },
        fill: {
          type: "gradient",
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.3,
            opacityTo: 0.4,
            stops: [0, 90, 100]
          }
        },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: {
          enabled: true,
          formatter: val => val ? parseFloat(val).toFixed(2) : '',
          style: { fontSize: '11px', colors: ['#ef4444'] },
          background: { enabled: true, foreColor: '#fff', borderRadius: 2 }
        },
        xaxis: {
          categories: months,
          labels: { style: { fontSize: '13px' } }
        },
        yaxis: {
          title: { text: 'ค่า CMI' },
          labels: { formatter: val => val.toFixed(2) }
        }
      });
      cmiChart.render();

    });
  </script>
  <script>
    $(function () {
      const config = {
        dom: 'rt',
        ordering: false,
        paging: false,
        info: false,
        lengthChange: false,
        language: { search: "ค้นหา:" }
      };

      // 10985
      var t10985_ipd = $('#table10985_ipd').DataTable({...config, buttons: [{extend:'excelHtml5', text:'<i class="bi bi-file-earmark-excel"></i> Excel', className:'btn btn-success btn-sm rounded-pill px-3', title:@json('ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลชานุมาน ' . $yearName)}]});
      t10985_ipd.buttons().container().appendTo('#btn-10985-ipd');


      // 10986
      var t10986_ipd = $('#table10986_ipd').DataTable({...config, buttons: [{extend:'excelHtml5', text:'<i class="bi bi-file-earmark-excel"></i> Excel', className:'btn btn-success btn-sm rounded-pill px-3', title:@json('ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลปทุมราชวงศา ' . $yearName)}]});
      t10986_ipd.buttons().container().appendTo('#btn-10986-ipd');


      // 10987
      var t10987_ipd = $('#table10987_ipd').DataTable({...config, buttons: [{extend:'excelHtml5', text:'<i class="bi bi-file-earmark-excel"></i> Excel', className:'btn btn-success btn-sm rounded-pill px-3', title:@json('ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลพนา ' . $yearName)}]});
      t10987_ipd.buttons().container().appendTo('#btn-10987-ipd');


      // 10988
      var t10988_ipd = $('#table10988_ipd').DataTable({...config, buttons: [{extend:'excelHtml5', text:'<i class="bi bi-file-earmark-excel"></i> Excel', className:'btn btn-success btn-sm rounded-pill px-3', title:@json('ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลเสนางคนิคม ' . $yearName)}]});
      t10988_ipd.buttons().container().appendTo('#btn-10988-ipd');


      // 10989
      var t10989_ipd = $('#table10989_ipd').DataTable({...config, buttons: [{extend:'excelHtml5', text:'<i class="bi bi-file-earmark-excel"></i> Excel', className:'btn btn-success btn-sm rounded-pill px-3', title:@json('ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลหัวตะพาน ' . $yearName)}]});
      t10989_ipd.buttons().container().appendTo('#btn-10989-ipd');


      // 10990
      var t10990_ipd = $('#table10990_ipd').DataTable({...config, buttons: [{extend:'excelHtml5', text:'<i class="bi bi-file-earmark-excel"></i> Excel', className:'btn btn-success btn-sm rounded-pill px-3', title:@json('ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลลืออำนาจ ' . $yearName)}]});
      t10990_ipd.buttons().container().appendTo('#btn-10990-ipd');


      // 10703
      var t10703_ipd = $('#table10703_ipd').DataTable({...config, buttons: [{extend:'excelHtml5', text:'<i class="bi bi-file-earmark-excel"></i> Excel', className:'btn btn-success btn-sm rounded-pill px-3', title:@json('ข้อมูลบริการผู้ป่วยใน IPD โรงพยาบาลอำนาจเจริญ ' . $yearName)}]});
      t10703_ipd.buttons().container().appendTo('#btn-10703-ipd');

    });
  </script>
@endpush
