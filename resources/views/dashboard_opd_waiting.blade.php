@extends('layouts.app')

@section('title', ($dept ?? 'OPD') === 'ER' ? 'ระยะเวลารอคอย ER | AOPOD' : 'ระยะเวลารอคอย OPD | AOPOD')

@section('content')
{{-- หน้าระยะเวลารอคอย OPD/ER แยกจากหน้าข้อมูลบริการ OPD --}}
@php
  // ลำดับและสีของ รพ. ตรงกับแท็บข้อมูลบริการ
  $wtHospitals = [
    '10985' => ['ชานุมาน', '#8b5cf6'],
    '10986' => ['ปทุมราชวงศา', '#06b6d4'],
    '10987' => ['พนา', '#ec4899'],
    '10988' => ['เสนางคนิคม', '#f59e0b'],
    '10989' => ['หัวตะพาน', '#3b82f6'],
    '10990' => ['ลืออำนาจ', '#10b981'],
    '10703' => ['อำนาจเจริญ', '#f43f5e'],
  ];
  // เรียงตามลำดับที่ผู้ป่วยเดินหลังขึ้นบัตร
  $wtSteps = [
    'wait_screen' => ['รอซักประวัติ', 'phy', '#ff7043', 'fa-hourglass-half'],
    'screen' => ['ซักประวัติ', 'anc', '#ec407a', 'fa-heart-pulse'],
    'wait_doctor' => ['รอแพทย์ตรวจ', 'hm', '#26a69a', 'fa-clock'],
    'doctor' => ['ตรวจรักษา', 'tele', '#26c6da', 'fa-user-doctor'],
    'rx' => ['รอรับยา', 'oapp', '#66bb6a', 'fa-pills'],
  ];
  // ตารางเทียบ รพ. : คอลัมน์เวลาให้บริการซ่อนไว้จนกว่าจะกด "ดูทุกคอลัมน์"
  $wtColumns = ['total' => 'เวลารวม'] + array_map(fn($s) => $s[0], $wtSteps) + ['lab' => 'รอผล Lab', 'xray' => 'รอ X-ray'];
  $wtExtra = ['screen', 'doctor'];
  // ER แยกตามความรุนแรง: ช่วงเวลาจาก er_regist (ดู agent/collector/waiting.go erLevelQuery)
  $wtErColumns = ['register' => 'ขึ้นบัตร→เข้า ER', 'triage' => 'เข้า ER→คัดกรอง', 'wait_doctor' => 'รอแพทย์ตรวจ*', 'doctor' => 'ตรวจรักษา*', 'stay' => 'เข้า→ออก ER'];
  // ชื่อระดับความรุนแรงตาม er_regist.er_emergency_type (0 = ไม่ระบุ)
  $wtErLevels = [1 => 'Resuscitate', 2 => 'Emergency', 3 => 'Urgency', 4 => 'Semi Urgency', 5 => 'Non Urgency', 0 => 'Unspecified'];
  $wtErOrder = [1, 2, 3, 4, 5, 0];
  // สีและไอคอนของแต่ละระดับ (ระดับ 5 ใช้ฟ้าเพราะขาวมองไม่เห็นบนพื้นสว่าง)
  $wtErCards = [
    1 => ['#dc2626', 'fa-heart-pulse'],
    2 => ['#f97316', 'fa-truck-medical'],
    3 => ['#eab308', 'fa-triangle-exclamation'],
    4 => ['#22c55e', 'fa-bell'],
    5 => ['#38bdf8', 'fa-hourglass-half'],
    0 => ['#6b7280', 'fa-circle-question'],
  ];
  $wtTips = ['rx' => 'V3 นับถึงห้องยาคีย์ยาเสร็จ, XE4 นับถึงจ่ายยา จึงเทียบข้ามรุ่นไม่ได้', 'xray' => 'V3 (OPD) นับถึงถ่ายเสร็จ, XE4 นับถึงรายงานผล', 'lab' => 'สั่งตรวจถึงรายงานผล เฉพาะรายที่สั่งตรวจ'];
@endphp

<style>
  /* === Shared OPD Table & Card Styling === */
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
  .custom-table tbody tr:hover { background-color: #f8fbff !important; }
  .th-blue { background: #e3f2fd !important; color: #0d47a1 !important; }
  .th-green { background: #e8f5e9 !important; color: #1b5e20 !important; }
  .th-orange { background: #fff3e0 !important; color: #e65100 !important; }
  .th-purple { background: #f3e5f5 !important; color: #4a148c !important; }
  .th-red { background: #ffebee !important; color: #b71c1c !important; }
  .th-cyan { background: #e0f7fa !important; color: #006064 !important; }
  .th-grey { background: #f5f5f5 !important; color: #424242 !important; }
  .tr-total {
    background: #f1f8ff !important;
    font-weight: 800 !important;
    border-top: 2px solid #0d47a1 !important;
  }
  .card-hover { transition: all 0.3s ease-in-out; }
  .card-hover:hover { transform: translateY(-4px); box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15); }
  .card-theme-opd { background: linear-gradient(135deg, #e3f2fd 0%, #ffffff 100%); border-left: 6px solid #1976d2 !important; }
  .card-theme-chart { background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%); border-left: 6px solid #6c757d !important; }
  .card-theme-dent { background: linear-gradient(135deg, #f3e5f5 0%, #ffffff 100%); border-left: 6px solid #ab47bc !important; }
  .card-theme-phy { background: linear-gradient(135deg, #fbe9e7 0%, #ffffff 100%); border-left: 6px solid #ff7043 !important; }
  .card-theme-anc { background: linear-gradient(135deg, #fce4ec 0%, #ffffff 100%); border-left: 6px solid #ec407a !important; }
  .card-theme-hm { background: linear-gradient(135deg, #e0f2f1 0%, #ffffff 100%); border-left: 6px solid #26a69a !important; }
  .card-theme-tele { background: linear-gradient(135deg, #e0f7fa 0%, #ffffff 100%); border-left: 6px solid #26c6da !important; }
  .card-theme-oapp { background: linear-gradient(135deg, #e8f5e9 0%, #ffffff 100%); border-left: 6px solid #66bb6a !important; }

  #waitingTime .wt-pill.active {
    background: #fff !important;
    border-left: 5px solid var(--hosp) !important;
    color: var(--hosp) !important;
    box-shadow: 0 6px 15px rgba(0, 0, 0, 0.08) !important;
  }
  #waitingTime .wt-panel { --hosp: #8b5cf6; }
  #waitingTime .wt-panel h6.wt-heading, #waitingTime .wt-panel h6.wt-heading i { color: var(--hosp) !important; }
  #waitingTime .wt-panel .tr-total { border-top: 2px solid var(--hosp) !important; }
  #waitingTime .wt-chart-card { background: rgba(255, 255, 255, 0.75); backdrop-filter: blur(8px); }
  #waitingTime .wt-big { font-size: 1.85rem; }
  #waitingTime .wt-unit { font-size: .95rem; font-weight: 600; margin: 0 .15rem; }
  #waitingTime .wt-heat { font-size: .8rem; text-align: center; white-space: nowrap; }
  #waitingTime .wt-heat thead tr:first-child th:first-child, #waitingTime .wt-heat tbody td:first-child { position: sticky; left: 0; background: #fff; text-align: left; }
  #waitingTime .wt-heat tbody td[data-hi] { cursor: pointer; line-height: 1.15; padding: .28rem .35rem; vertical-align: middle; }
  #waitingTime .wt-heat tbody td[data-hi]:hover,
  #waitingTime .wt-heat tbody td[data-hi].wt-heat-active { outline: 2px solid #2563eb; outline-offset: -2px; position: relative; z-index: 2; }
  #waitingTime .wt-heat-sub { display: block; font-size: .66rem; color: #64748b; font-weight: 400; margin-top: 1px; }
  #wtHeatTip { position: fixed; z-index: 1090; pointer-events: none; display: none; min-width: 220px; max-width: 280px; background: #0f172a; color: #f8fafc; border-radius: .6rem; padding: .55rem .75rem; font-size: .78rem; line-height: 1.45; box-shadow: 0 10px 25px rgba(15,23,42,.28); }
  #wtHeatTip .ht-head { font-weight: 700; color: #93c5fd; margin-bottom: .25rem; }
  #wtHeatTip .ht-row { display: flex; justify-content: space-between; gap: .75rem; }
  #wtHeatTip .ht-sep { border-top: 1px solid rgba(148,163,184,.25); margin: .3rem 0; }
  #wtHeatTip .ht-muted { color: #94a3b8; font-size: .72rem; }
  #waitingTime [data-open], #waitingTime [data-open-er], #waitingTime .wt-compare tbody tr[data-code], #waitingTime #wtErCompareTable tbody tr[data-code], #waitingTime #wtErKpiTable tbody tr[data-code] { cursor: pointer; }
  #waitingTime:not(.wt-all) .wt-extra { display: none; }
  /* เลือก ER: การ์ดแถวล่างเปลี่ยนเป็นตามความรุนแรง */
  #waitingTime.wt-er-mode .wt-opd-only, #waitingTime:not(.wt-er-mode) .wt-er-only { display: none !important; }
  #waitingTime.wt-er-mode.wt-today-er-kpi .wt-today-er-overview { display: none; }
  #waitingTime:not(.wt-er-mode) #wtTodayErKpiBox, #waitingTime:not(.wt-today-er-kpi) #wtTodayErKpiBox { display: none; }
  #waitingTime #wtTodayErKpiTable tbody tr[data-code] { cursor: pointer; }
  #waitingTime #wtRoomsTable tbody tr[data-depcode] { cursor: pointer; }
  #waitingTime #wtRoomsTable tbody tr[data-depcode]:hover > td { background-color: #eff6ff; }
  #waitingTime #wtRoomsTable tbody tr.wt-room-active > td { background-color: #dbeafe !important; font-weight: 600; }
  #waitingTime #wtTodayErKpiTable tbody td:first-child { position: sticky; left: 0; background: #fff; z-index: 1; }
  #waitingTime #wtTodayErKpiTable tbody tr.table-light > td { background: #e3eefc; font-weight: 700; border-top: 2px solid #93b8ea; }
  #wtErModal:not(.wt-all) .wt-er-extra { display: none; }
  /* รายงานแยกคลินิก: การ์ดคลินิกแทนการ์ดภาพรวม และกราฟรายวันนี้กว้างเต็มแถว */
  #waitingTime.wt-by-clinic .wt-plain-only { display: none; }
  #waitingTime.wt-by-clinic:not(.wt-er-mode) .wt-today-chart { width: 100%; }
  #waitingTime .wt-clinic-card { cursor: pointer; border-left: 5px solid var(--clinic); }
  #waitingTime .wt-tabs { display: flex; gap: .35rem; overflow-x: auto; border-bottom: 2px solid #e2e8f0; }
  #waitingTime .wt-tab { flex: 1 0 9.5rem; border: 1px solid #e2e8f0; border-bottom: 0; border-top: 4px solid var(--clinic); border-radius: .6rem .6rem 0 0; background: rgba(255, 255, 255, .45); padding: .4rem .5rem; line-height: 1.25; text-align: center; }
  #waitingTime .wt-tab-name { display: block; font-weight: 700; color: var(--clinic); }
  #waitingTime .wt-tab-time { display: block; font-size: 1.15rem; font-weight: 700; }
  #waitingTime .wt-tab.active { background: #fff; box-shadow: inset 0 -4px 0 var(--clinic); }
  #waitingTime .wt-tab:not(.active) { opacity: .75; }
  #waitingTime .wt-clinic-card dl { display: grid; grid-template-columns: 1fr auto; row-gap: .15rem; margin: 0; font-size: .85rem; }
  #waitingTime .wt-clinic-card dt { font-weight: 400; color: #64748b; }
  #waitingTime .wt-clinic-card dd { margin: 0; text-align: right; font-weight: 600; }
  /* ตารางเทียบ: ชื่อ รพ. ติดซ้ายเวลาเลื่อนดูคอลัมน์บนจอเล็ก */
  #waitingTime .wt-compare tbody td:first-child, #waitingTime #wtErCompareTable tbody td:first-child, #waitingTime #wtErKpiTable tbody td:first-child,
  #wtErTable tbody td:first-child { position: sticky; left: 0; background: #fff; z-index: 1; }
  /* แถวรวม: สีเดียวกันทั้งแถว รวมช่องชื่อที่ติดซ้าย */
  #waitingTime .wt-compare tbody tr.table-light > td, #waitingTime #wtErCompareTable tbody tr.table-light > td, #waitingTime #wtErKpiTable tbody tr.table-light > td, #waitingTime #wtErKpiPeriodTable tbody tr.table-light > td,
  #wtErTable tbody tr.table-light > td { background: #e3eefc; font-weight: 700; border-top: 2px solid #93b8ea; }
  /* สวิตช์หลักเลือกแผนก OPD | ER เหนือโซนสถานการณ์วันนี้ (คุมทั้งหน้า) */
  .wt-dept-switcher {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    padding: .3rem;
    border-radius: 14px;
    background: rgba(255, 255, 255, .85);
    border: 1px solid rgba(15, 23, 42, .08);
    box-shadow: 0 4px 14px rgba(15, 23, 42, .06);
  }
  .wt-dept-switcher .wt-dept-btn {
    border: 0;
    border-radius: 10px;
    padding: .5rem 1.15rem;
    font-weight: 700;
    font-size: .92rem;
    color: #475569;
    background: transparent;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .45rem;
    cursor: pointer;
    transition: all .2s ease;
    white-space: nowrap;
  }
  .wt-dept-switcher .wt-dept-btn:hover {
    background: rgba(15, 23, 42, .05);
    color: #0f172a;
  }
  .wt-dept-switcher input[value="OPD"]:checked + .wt-dept-btn {
    background: linear-gradient(135deg, #0d6efd 0%, #2563eb 100%);
    color: #fff;
    box-shadow: 0 4px 12px rgba(37, 99, 235, .28);
  }
  .wt-dept-switcher input[value="ER"]:checked + .wt-dept-btn {
    background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
    color: #fff;
    box-shadow: 0 4px 12px rgba(220, 38, 38, .28);
  }

  @media (max-width: 575.98px) {
    .wt-dept-switcher { display: flex; width: 100%; }
    .wt-dept-switcher .wt-dept-btn { flex: 1; padding: .5rem .65rem; font-size: .86rem; }
    #waitingTime .wt-big { font-size: 1.4rem; }
    #waitingTime .wt-unit { font-size: .75rem; margin: 0 .1rem; }
    #waitingTime .card.p-3 { padding: .75rem !important; }
    #waitingTime .wt-compare th:first-child, #waitingTime .wt-compare td:first-child,
    #waitingTime #wtErCompareTable th:first-child, #waitingTime #wtErCompareTable td:first-child,
    #waitingTime #wtErKpiTable th:first-child, #waitingTime #wtErKpiTable td:first-child { min-width: 7.5rem; }
    #waitingTime .nav-link.wt-pill { padding: .4rem .75rem; font-size: .85rem; }
    #waitingTime #wtTodayErKpiTable th:first-child, #waitingTime #wtTodayErKpiTable td:first-child { min-width: 7.5rem; }
  }
</style>

@include('layouts.partials.dashboard_zones')

<div id="waitingTime" data-url="{{ url('web/opd/waiting-data') }}" data-room-url="{{ url('web/opd/waiting-room-data') }}" @class(['wt-er-mode' => ($dept ?? 'OPD') === 'ER'])>

<!-- HERO -->
<header class="pt-4 pb-3">
  <div class="container-fluid">
    <div class="row g-3 align-items-center">
      <div class="col-lg-7">
        <div class="d-flex align-items-center gap-3">
          <div class="bg-primary bg-opacity-10 rounded-3 p-2 d-flex align-items-center justify-content-center flex-shrink-0 wt-opd-only" style="width: 48px; height: 48px; border: 1px solid rgba(13, 110, 253, 0.2);">
            <i class="fa-solid fa-clock fs-4 text-primary"></i>
          </div>
          <div class="bg-danger bg-opacity-10 rounded-3 p-2 d-flex align-items-center justify-content-center flex-shrink-0 wt-er-only" style="width: 48px; height: 48px; border: 1px solid rgba(220, 38, 38, 0.22);">
            <i class="fa-solid fa-truck-medical fs-4 text-danger"></i>
          </div>
          <div>
            <h4 class="fw-bold mb-1 wt-opd-only" style="color: #1e293b;">ระยะเวลารอคอยผู้ป่วยนอก (OPD)</h4>
            <h4 class="fw-bold mb-1 wt-er-only" style="color: #991b1b;">ระยะเวลารอคอยห้องฉุกเฉิน (ER)</h4>
            <p class="text-secondary small mb-0"><i class="fa-solid fa-square-poll-vertical text-green me-1"></i>Amnatcharoen One Province One Data</p>
          </div>
        </div>
      </div>
      <div class="col-lg-5 d-flex flex-wrap justify-content-lg-end align-items-center gap-3">
        <span class="text-secondary small fw-medium">
          วันที่ {{ \Carbon\Carbon::now()->locale('th')->isoFormat('D MMM YYYY เวลา H:mm') }} น.
        </span>
        <button type="button" class="btn btn-sm btn-glass-action" onclick="location.reload();">
          <i class="bi bi-arrow-clockwise"></i> โหลดใหม่
        </button>
      </div>
    </div>

    {{-- สวิตช์หลัก OPD | ER คุมทั้งหน้า (สถานการณ์วันนี้ + รายงานย้อนหลัง) --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
      <div class="wt-dept-switcher" role="group" aria-label="เลือกแผนกระยะเวลารอคอย">
        <input type="radio" class="btn-check" name="wtDept" id="wtDeptOpd" value="OPD" @checked(($dept ?? 'OPD') !== 'ER')>
        <label class="wt-dept-btn" for="wtDeptOpd"><i class="fa-solid fa-user-doctor"></i> OPD ผู้ป่วยนอก</label>
        <input type="radio" class="btn-check" name="wtDept" id="wtDeptEr" value="ER" @checked(($dept ?? 'OPD') === 'ER')>
        <label class="wt-dept-btn" for="wtDeptEr"><i class="fa-solid fa-truck-medical"></i> ER ห้องฉุกเฉิน</label>
      </div>
      <span class="small text-secondary d-none d-md-inline">สลับมุมมองเพื่อดูข้อมูลทั้งสถานการณ์วันนี้และรายงานย้อนหลัง</span>
    </div>
  </div>
</header>

  {{-- วันนี้ ------------------------------------------------------------------------------------------------------- --}}
  <div class="zone zone-now zone-round">
    <div class="zone-head d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="fw-bold mb-0"><i class="fa-solid fa-signal me-2"></i>สถานการณ์วันนี้</h5>
    </div>
  <section class="pb-2">
    <div class="container-fluid">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="small text-secondary">
          <span class="badge bg-warning text-dark">เบื้องต้น</span> <span class="fw-semibold" id="wtUpdated"></span>
          <span class="text-danger ms-2" id="wtStatus" role="status"></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
          <div class="btn-group btn-group-sm wt-er-only" role="group" aria-label="มุมมอง ER วันนี้" id="wtTodayErModeSwitch">
            <button type="button" class="btn btn-primary" data-today-er-mode="overview">แยกความรุนแรง</button>
            <button type="button" class="btn btn-outline-primary" data-today-er-mode="kpi">เกณฑ์เวลา &amp; 20-70-30</button>
          </div>
        </div>
      </div>
      <div class="small text-secondary mb-2 wt-opd-only wt-clinic-only d-none">ตัวเลข OPD คิดเฉพาะห้องตรวจที่จับคู่คลินิกแล้ว</div>

      <div class="row g-3 wt-today-er-overview">
        <div class="col-12 col-xl-4 wt-er-only wt-today-er-overview">
          <div class="card card-theme-opd glass p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
              <h6 class="mb-0 text-danger fw-bold">ER วันนี้ · ทั้งจังหวัด</h6>
              <div class="bg-danger bg-opacity-10 rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                <i class="fa-solid fa-truck-medical fs-4 text-danger"></i>
              </div>
            </div>
            <div class="d-flex justify-content-between align-items-center text-center">
              @foreach (['visits' => ['ผู้ป่วย ER', 'text-dark'], 'stay' => ['อยู่ ER เฉลี่ย', 'text-danger'], 'max' => ['นานสุด', 'text-secondary']] as $key => [$label, $color])
                @if (!$loop->first)
                  <div class="vr mx-2 d-none d-sm-block" style="opacity:0.15;"></div>
                @endif
                <div class="flex-fill">
                  <div class="small text-secondary">{{ $label }}</div>
                  <div class="fw-bold wt-big {{ $color }}" data-er-top="{{ $key }}">–</div>
                  @if ($key === 'stay')
                    <div class="small fw-semibold" data-er-top="over2h"></div>
                  @endif
                </div>
              @endforeach
            </div>
          </div>
        </div>
        {{-- รายงานแยกคลินิก: คลินิกละการ์ด (สร้างด้วย JS) --}}
        <div class="col-12 wt-opd-only wt-clinic-only d-none"><div class="row g-3" id="wtTodayCards"></div></div>
        <div class="col-12 col-xl-4 wt-opd-only wt-plain-only">
          <div class="card card-theme-opd card-hover glass p-3 h-100" data-open="total" role="button" tabindex="0" aria-label="ดูระยะเวลารอคอยวันนี้ราย รพ.">
            <div class="d-flex align-items-center justify-content-between mb-3">
              <h6 class="mb-0 text-primary fw-bold">ระยะเวลาเฉลี่ย <span class="wt-dept">OPD</span> วันนี้ · ทั้งจังหวัด</h6>
              <div class="bg-primary bg-opacity-10 rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                <i class="fa-solid fa-stopwatch fs-4 text-primary"></i>
              </div>
            </div>
            <div class="d-flex justify-content-between align-items-center text-center">
              @foreach (['total' => ['เวลารวม', 'text-dark'], 'lab' => ['รอผล Lab', 'text-primary'], 'xray' => ['รอ X-ray', 'text-success']] as $key => [$label, $color])
                @if (!$loop->first)
                  <div class="vr mx-2 d-none d-sm-block" style="opacity:0.15;"></div>
                @endif
                <div class="flex-fill">
                  <div class="small text-secondary">{{ $label }}</div>
                  <div class="fw-bold wt-big {{ $color }}" data-today="{{ $key }}">–</div>
                  <div class="small text-secondary" data-today-count="{{ $key }}"></div>
                </div>
              @endforeach
            </div>
          </div>
        </div>
        <div class="col-12 col-xl-8 wt-today-chart wt-today-er-overview">
          <div class="card card-theme-chart glass p-3 h-100">
            <div style="position: relative; height: 160px;"><canvas id="wtTodayChart" role="img" aria-label="เวลารวมเฉลี่ยวันนี้ราย รพ."></canvas></div>
          </div>
        </div>

        @foreach ($wtSteps as $key => [$label, $theme, $color, $icon])
          <div class="col-6 col-lg-4 col-xl wt-opd-only wt-plain-only">
            <div class="card card-theme-{{ $theme }} card-hover glass p-3 h-100" data-open="{{ $key }}" role="button" tabindex="0" aria-label="ดู{{ $label }}วันนี้ราย รพ.">
              <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="mb-0 fw-bold" style="color: {{ $color }};">{{ $label }} (เฉลี่ย)</h6>
                <div class="rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background: {{ $color }}1a;">
                  <i class="fa-solid {{ $icon }}" style="color: {{ $color }};"></i>
                </div>
              </div>
              <div class="text-center">
                <div class="fw-bold wt-big" style="color: {{ $color }};" data-today="{{ $key }}">–</div>
                <div class="small text-secondary" data-today-count="{{ $key }}"></div>
              </div>
            </div>
          </div>
        @endforeach

        {{-- ER: แยกตามความรุนแรง (เติมตัวเลขด้วย JS) --}}
        @foreach ($wtErCards as $level => [$color, $icon])
          <div class="col-6 col-lg-4 col-xl-2 wt-er-only wt-today-er-overview">
            <div class="card card-hover glass p-3 h-100" style="border-left: 5px solid {{ $color }};" data-open-er="{{ $level }}" role="button" tabindex="0" aria-label="ดู {{ $wtErLevels[$level] }} วันนี้ราย รพ.">
              <div class="d-flex align-items-center justify-content-between mb-2">
                <h6 class="mb-0 fw-bold" style="color: {{ $color }};">{{ $wtErLevels[$level] }}</h6>
                <div class="rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background: {{ $color }}1f;">
                  <i class="fa-solid {{ $icon }}" style="color: {{ $color }};"></i>
                </div>
              </div>
              <div class="text-center">
                <div class="fw-bold wt-big" style="color: {{ $color }};"><span data-er-visits="{{ $level }}">–</span> <span class="wt-unit">ราย</span></div>
                <div class="fw-semibold" data-er-stay="{{ $level }}">–</div>
                <div class="small text-secondary" data-er-note="{{ $level }}">อยู่ ER เฉลี่ย</div>
              </div>
            </div>
          </div>
        @endforeach
      </div>

      {{-- ER วันนี้: เกณฑ์เวลาและช่วง 20-70-30 --}}
      <div class="glass p-3 mt-3" id="wtTodayErKpiBox">
        <div class="mb-2">
          <h6 class="fw-bold text-primary mb-0"><i class="fa-solid fa-gauge-high me-2"></i><span id="wtTodayErKpiTitle">เกณฑ์เวลา ER และช่วง 20-70-30 วันนี้</span></h6>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-1 mb-3" id="wtTodayErKpiFilter" role="group" aria-label="กรองความรุนแรง ER วันนี้">
          <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-today-er-filter="all">ทุกระดับ</button>
          <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" data-today-er-filter="critical">วิกฤต (1–2)</button>
          @foreach ($wtErOrder as $lv)
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-today-er-filter="{{ $lv }}" data-color="{{ $wtErCards[$lv][0] }}">{{ $wtErLevels[$lv] }}</button>
          @endforeach
        </div>

        <div class="row g-3 mb-3" id="wtTodayErKpiCards"></div>

        <div class="d-flex justify-content-end align-items-center mb-2">
          <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtTodayErKpiTable" data-excel-title="wtTodayErKpiTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle bg-white mb-1" style="font-size: .85rem;" id="wtTodayErKpiTable">
            <thead>
              <tr>
                <th class="align-bottom">โรงพยาบาล</th>
                <th class="text-end align-bottom">Visit</th>
                <th class="text-end border-start">คัดแยก<div class="small fw-normal text-secondary">≤ 4 น.</div></th>
                <th class="text-end">พบแพทย์<div class="small fw-normal text-secondary">ตามระดับ</div></th>
                <th class="text-end border-start">รอแพทย์<div class="small fw-normal text-secondary">≤ 20 น.</div></th>
                <th class="text-end">วินิจฉัย<div class="small fw-normal text-secondary">≤ 70 น.</div></th>
                <th class="text-end">ย้าย/กลับ<div class="small fw-normal text-secondary">≤ 30 น.</div></th>
                <th class="text-end border-start">อยู่ ER<div class="small fw-normal text-secondary">≤ 120 น.</div></th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
        <div class="small text-secondary">
          แต่ละช่องแสดง <b>% ทันเกณฑ์ · เวลาเฉลี่ย (นาที)</b> และบรรทัดล่างคือจำนวนราย <b>ตามเกณฑ์ · เกินเกณฑ์</b> (เป้าหมาย ≥ <span id="wtTodayErTargetText">80</span>% · เขียว = ถึงเป้า · แดง = ต่ำกว่าเป้า/เกินเกณฑ์) ·
          เกณฑ์พบแพทย์ตามระดับ: 1 ทันที (≤ 1 น.) · 2 ≤ 10 น. · 3 ≤ 30 น. · 4 ≤ 60 น. · 5 ≤ 120 น. · คลิกแถวเพื่อดูราย รพ.
        </div>
      </div>
    </div>
  </section>
  </div>{{-- จบโซนวันนี้ --}}

  {{-- Modal รายละเอียดของวันนี้ราย รพ. ------------------------------------------------------------------------- --}}
  <div class="modal fade" id="wtTodayModal" tabindex="-1" aria-labelledby="wtTodayModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content border-0 shadow-lg rounded-3" style="background-color:#f5f8fc;">
        <div class="modal-header text-white rounded-top-3" style="background: linear-gradient(135deg, #2f6fb6, #4b8edc);">
          <h5 class="modal-title fw-bold" id="wtTodayModalLabel"><i class="fa-solid fa-stopwatch me-2"></i>ระยะเวลาเฉลี่ย <span class="wt-dept">OPD</span> วันนี้ ราย รพ. (นาที)</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body py-3">
          <div class="d-flex justify-content-end align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-sm btn-outline-secondary wt-toggle" aria-pressed="false">ดูทุกคอลัมน์</button>
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtTodayTable" data-excel-title="wtTodayModalLabel"><i class="bi bi-file-earmark-excel"></i> Excel</button>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle shadow-sm rounded-3 overflow-hidden mb-1 bg-white wt-compare" style="font-size: .85rem;" id="wtTodayTable">
              @include('dashboard_opd_waiting_head')
              <tbody></tbody>
            </table>
          </div>
          <div class="small text-secondary mb-3">คลิกแถวเพื่อดูรายชั่วโมงของ รพ. นั้น ชี้ที่ตัวเลขเพื่อดูจำนวนราย ตัวแดงคือช่วงรอที่นานสุด (ไม่รวม Lab / X-ray)<span class="wt-opd-only"> · "–" = ไม่มีข้อมูลบันทึกเวลาช่วงนั้น (ค่าเฉลี่ยคิดจากทุกรายที่มีเวลา ชี้ที่ตัวเลขเพื่อดูจำนวนราย)</span></div>

          <div class="d-none mb-3" id="wtTodayRooms">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
              <h6 class="fw-bold text-primary mb-0" id="wtTodayRoomsTitle"></h6>
              <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtTodayRoomsTable" data-excel-title="wtTodayRoomsTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
            </div>
            <div class="table-responsive">
              <table class="table table-sm align-middle shadow-sm bg-white mb-0 wt-compare" style="font-size: .85rem;" id="wtTodayRoomsTable"><thead style="background-color:#d9e8fb;"></thead><tbody></tbody></table>
            </div>
          </div>

          <h6 class="fw-bold text-primary" id="wtTodayHourTitle"></h6>
          @include('dashboard_opd_waiting_steps', ['name' => 'wtTodayStep'])
          <div class="card border-0 shadow-sm rounded-4 p-2 bg-white" style="border-top: 4px solid #2563eb !important;">
            <div id="wtTodayHourChart" style="min-height: 300px;"></div>
          </div>
          <div class="small text-secondary mt-2">ข้อมูลเบื้องต้น: ผู้ที่มาช่วงชั่วโมงล่าสุดอาจยังรับบริการไม่เสร็จ เวลาเฉลี่ยจึงอาจต่ำกว่าจริง</div>
        </div>
      </div>
    </div>
  </div>

  {{-- รายงานย้อนหลัง: เลือกปีงบประมาณ / เดือน / ประเภทวัน --------------------------------------------------------- --}}
  <div class="zone zone-history" id="history">
    <form id="wtFilter" class="zone-head d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="fw-bold mb-0"><i class="fa-solid fa-chart-column me-2"></i>รายงานย้อนหลัง</h5>
      <div class="zone-filter">
        <label><i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
          <select class="form-select" id="wtYear" aria-label="ปีงบประมาณ">
            @foreach ($budget_year_select as $row)
              <option value="{{ $row->LEAVE_YEAR_ID }}" @selected((int) $budget_year === (int) $row->LEAVE_YEAR_ID)>{{ $row->LEAVE_YEAR_NAME }}</option>
            @endforeach
          </select>
        </label>
        <label><i class="fa-regular fa-calendar" aria-hidden="true"></i>
          <select class="form-select" id="wtMonth" aria-label="เดือน">
            <option value="">ทั้งปี (รายเดือน)</option>
            @foreach ([10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม', 1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน', 5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม', 9 => 'กันยายน'] as $num => $name)
              <option value="{{ $num }}" @selected($num === now()->month)>{{ $name }}</option>
            @endforeach
          </select>
        </label>
        <label><i class="fa-regular fa-calendar-check" aria-hidden="true"></i>
          <select class="form-select" id="wtDayType" aria-label="ประเภทวัน">
            <option value="work">วันทำการ</option>
            <option value="off">วันหยุด</option>
            <option value="all" selected>ทุกวัน</option>
          </select>
        </label>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass me-1"></i>ค้นหา</button>
      </div>
    </form>
    <div class="small text-secondary text-end px-3 mb-2" id="wtDayNote"></div>

  {{-- ภาพรวมเทียบ รพ. -------------------------------------------------------------------------------------------- --}}
  <section class="pb-3 wt-opd-only">
    <div class="container-fluid">
      <div class="glass p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div>
            <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-table me-2"></i><span id="wtCompareTitle"></span></h6>
            <div class="small fw-semibold" id="wtSummary"></div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary wt-toggle" aria-pressed="false">ดูทุกคอลัมน์</button>
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtCompareTable" data-excel-title="wtCompareTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
          </div>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle bg-white mb-1 wt-compare" style="font-size: .85rem;" id="wtCompareTable">
            @include('dashboard_opd_waiting_head')
            <tbody></tbody>
          </table>
        </div>
        <div class="small text-secondary">หน่วยเป็นนาที ตัวแดงคือช่วงรอที่นานสุด (ไม่รวม Lab / X-ray) ชี้ที่ตัวเลขเพื่อดูจำนวนราย คลิกแถวเพื่อดูราย รพ.<br>เวลารวม = ขึ้นบัตรจนรับยา ถ้าไม่มียานับถึงแพทย์ตรวจ (เวลารอ Lab / X-ray ระหว่างนั้นรวมอยู่ด้วย) · เกิน 2 ชม. = รายที่เวลารวมมากกว่า 120 นาที<br>"–" = ไม่มีข้อมูลบันทึกเวลาช่วงนั้น (ค่าเฉลี่ยคิดจากทุกรายที่มีเวลา ชี้ที่ตัวเลขเพื่อดูจำนวนราย) · รายที่ผล Lab ออกระหว่างยังไม่ปิดซักประวัติ: ไม่นับเวลาซักประวัติ และนับรอแพทย์ตรวจจากผล Lab ออก</div>
      </div>
    </div>
  </section>

  {{-- ER: กล่องเดียวรวมเกณฑ์เวลา 20-70-30 และเทียบเวลาอยู่ ER แยกความรุนแรง --}}
  <section class="pb-3 wt-er-only" id="wtErKpi">
    <div class="container-fluid">
      <div class="glass p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div>
            <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-gauge-high me-2"></i><span id="wtErBoxTitle">เกณฑ์เวลา ER และช่วง 20-70-30</span></h6>
            <div class="small fw-semibold" id="wtErSummary"></div>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group btn-group-sm" role="group" aria-label="มุมมองตาราง ER" id="wtErModeSwitch">
              <button type="button" class="btn btn-primary" data-er-mode="severity">แยกความรุนแรง (นาที)</button>
              <button type="button" class="btn btn-outline-primary" data-er-mode="kpi">เกณฑ์เวลา &amp; 20-70-30</button>
            </div>
          </div>
        </div>

        <div id="wtErViewKpi" class="d-none">
          <div class="d-flex flex-wrap align-items-center gap-1 mb-3" id="wtErKpiFilter" role="group" aria-label="กรองความรุนแรง ER">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-er-filter="all">ทุกระดับ</button>
            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" data-er-filter="critical">วิกฤต (1–2)</button>
            @foreach ($wtErOrder as $lv)
              <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-er-filter="{{ $lv }}" data-color="{{ $wtErCards[$lv][0] }}">{{ $wtErLevels[$lv] }}</button>
            @endforeach
          </div>

          <div class="row g-3 mb-3" id="wtErKpiCards"></div>

          <div class="d-flex justify-content-end align-items-center mb-2">
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtErKpiTable" data-excel-title="wtErBoxTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
          </div>

          <div class="table-responsive">
            <table class="table table-hover align-middle bg-white mb-1" style="font-size: .85rem;" id="wtErKpiTable">
              <thead>
                <tr>
                  <th class="align-bottom">โรงพยาบาล</th>
                  <th class="text-end align-bottom">Visit</th>
                  <th class="text-end border-start">คัดแยก<div class="small fw-normal text-secondary">≤ 4 น.</div></th>
                  <th class="text-end">พบแพทย์<div class="small fw-normal text-secondary">ตามระดับ</div></th>
                  <th class="text-end border-start">รอแพทย์<div class="small fw-normal text-secondary">≤ 20 น.</div></th>
                  <th class="text-end">วินิจฉัย<div class="small fw-normal text-secondary">≤ 70 น.</div></th>
                  <th class="text-end">ย้าย/กลับ<div class="small fw-normal text-secondary">≤ 30 น.</div></th>
                  <th class="text-end border-start">อยู่ ER<div class="small fw-normal text-secondary">≤ 120 น.</div></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="small text-secondary">
            แต่ละช่องแสดง <b>% ทันเกณฑ์ · เวลาเฉลี่ย (นาที)</b> และบรรทัดล่างคือจำนวนราย <b>ตามเกณฑ์ · เกินเกณฑ์</b> (เป้าหมาย ≥ <span id="wtErTargetText">80</span>% · เขียว = ถึงเป้า · แดง = ต่ำกว่าเป้า/เกินเกณฑ์) ·
            เกณฑ์พบแพทย์ตามระดับ: 1 ทันที (≤ 1 น.) · 2 ≤ 10 น. · 3 ≤ 30 น. · 4 ≤ 60 น. · 5 ≤ 120 น. · คลิกแถวเพื่อดูราย รพ.
          </div>
        </div>

        <div id="wtErViewSeverity">
          <div class="row g-3 mb-3" id="wtErSevCards"></div>

          <div class="d-flex justify-content-end align-items-center mb-2">
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtErCompareTable" data-excel-title="wtErBoxTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle bg-white mb-1" style="font-size: .85rem;" id="wtErCompareTable">
              <thead>
                <tr>
                  <th>โรงพยาบาล</th>
                  <th class="text-end">Visit</th>
                  @foreach ($wtErOrder as $lv)
                    <th class="text-end" style="color: {{ $wtErCards[$lv][0] }};">{{ $wtErLevels[$lv] }}</th>
                  @endforeach
                  <th class="text-end">ทุกระดับ</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="small text-secondary">หน่วยเป็นนาที = เวลาอยู่ ER เฉลี่ย (เข้า ER→ออก ER หรือถึงแพทย์ตรวจเสร็จ ถ้า รพ. ไม่ลงเวลาออก) ชี้ที่ตัวเลขเพื่อดูจำนวนราย คลิกแถวเพื่อดูราย รพ.</div>
        </div>
      </div>
    </div>
  </section>

  {{-- Modal ER ตามความรุนแรง: เทียบราย รพ. ของระดับที่คลิก ---------------------------------------------------- --}}
  <div class="modal fade" id="wtErModal" tabindex="-1" aria-labelledby="wtErModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content border-0 shadow-lg rounded-3" style="background-color:#f5f8fc;">
        <div class="modal-header text-white rounded-top-3" style="background: linear-gradient(135deg, #2f6fb6, #4b8edc);">
          <h5 class="modal-title fw-bold" id="wtErModalLabel"><i class="fa-solid fa-truck-medical me-2"></i><span id="wtErModalTitle"></span></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body py-3">
          <div class="d-flex justify-content-end align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="wtErToggle" aria-pressed="false">ดูทุกคอลัมน์</button>
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtErTable" data-excel-title="wtErModalTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle shadow-sm rounded-3 overflow-hidden mb-1 bg-white" style="font-size: .85rem;" id="wtErTable">
              <thead>
                <tr>
                  <th>โรงพยาบาล</th>
                  <th class="text-end">ราย<div class="small fw-normal text-secondary">(visit)</div></th>
                  @foreach ($wtErColumns as $key => $title)
                    <th class="text-end {{ in_array($key, ['wait_doctor', 'doctor']) ? 'wt-er-extra text-secondary' : '' }}">{{ $title }}<div class="small fw-normal text-secondary">เฉลี่ย (นาที)</div></th>
                  @endforeach
                  <th class="text-end">นานสุด<div class="small fw-normal text-secondary">สูงสุด 1 ราย (นาที)</div></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="small text-secondary">
            หน่วยเป็นนาที (เฉลี่ย) เวลาจากทะเบียน ER (er_regist) ชี้ที่ตัวเลขเพื่อดูจำนวนรายที่คิดเวลาได้ ·
            <b>เข้า→ออก ER</b> เชื่อถือได้ที่สุด ส่วน <b>รอแพทย์ตรวจ*</b> และ <b>ตรวจรักษา*</b> หลาย รพ. คีย์เวลาย้อนหลังเป็นชุด ให้ใช้ประกอบเท่านั้น
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- ราย รพ. ------------------------------------------------------------------------------------------------------ --}}
  <section class="pb-2">
    <div class="container-fluid">
      <ul class="nav nav-pills overflow-auto flex-nowrap pb-1" role="tablist">
        @foreach ($wtHospitals as $code => [$name, $color])
          <li class="nav-item me-2" role="presentation">
            <button type="button" class="nav-link wt-pill text-nowrap {{ $loop->first ? 'active' : '' }}" style="--hosp: {{ $color }};"
                    data-code="{{ $code }}" data-name="{{ $name }}" data-color="{{ $color }}" role="tab">
              <i class="fa-solid {{ $code === '10703' ? 'fa-hospital-user' : 'fa-hospital' }} me-1"></i> รพ.{{ $name }}
            </button>
          </li>
        @endforeach
      </ul>

      <div class="wt-panel mt-3" id="wtPanel">
        <div class="wt-tabs wt-opd-only wt-clinic-only d-none mb-3" id="wtClinicTabs" role="group" aria-label="เลือกคลินิก"></div>
        <div class="glass p-3 mb-3 wt-opd-only wt-clinic-only d-none">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h6 class="fw-bold wt-heading mb-0"><i class="fa-solid fa-door-open me-2"></i><span id="wtRoomsTitle"></span></h6>
            <div class="d-flex align-items-center gap-2">
              <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 d-none" id="wtRoomReset">
                <i class="fa-solid fa-rotate-left me-1"></i> ดูรวมทั้งคลินิก
              </button>
              <button type="button" class="btn btn-sm btn-outline-secondary wt-toggle" aria-pressed="false">ดูทุกคอลัมน์</button>
              <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtRoomsTable" data-excel-title="wtRoomsTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
            </div>
          </div>
          <div class="table-responsive">
            <table class="table table-sm align-middle bg-white mb-1 wt-compare" style="font-size: .85rem;" id="wtRoomsTable"><thead style="background-color:#d9e8fb;"></thead><tbody></tbody></table>
          </div>
          <div class="small text-secondary">หน่วยเป็นนาที ตัวแดงคือช่วงรอที่นานสุด (ไม่รวม Lab / X-ray) ชี้ที่ตัวเลขเพื่อดูจำนวนราย<br>เวลารวม = ขึ้นบัตรจนรับยา ถ้าไม่มียานับถึงแพทย์ตรวจ (เวลารอ Lab / X-ray ระหว่างนั้นรวมอยู่ด้วย) · เกิน 2 ชม. = รายที่เวลารวมมากกว่า 120 นาที<br>"–" = ไม่มีข้อมูลบันทึกเวลาช่วงนั้น (ค่าเฉลี่ยคิดจากทุกรายที่มีเวลา ชี้ที่ตัวเลขเพื่อดูจำนวนราย) · รายที่ผล Lab ออกระหว่างยังไม่ปิดซักประวัติ: ไม่นับเวลาซักประวัติ และนับรอแพทย์ตรวจจากผล Lab ออก</div>
        </div>
        <div class="glass p-3 wt-opd-only">
          <h6 class="fw-bold wt-heading"><i class="fa-solid fa-clock me-2"></i><span id="wtHourTitle"></span></h6>
          <div class="small text-secondary mb-2" id="wtHourSummary"></div>
          @include('dashboard_opd_waiting_steps', ['name' => 'wtHistStep'])
          <div class="small text-secondary mt-1" id="wtHourFormula"></div>
          <div class="card border-0 shadow-sm rounded-4 p-2 mt-2 wt-chart-card" style="border-top: 4px solid #2563eb !important;">
            <div id="wtChartHour" style="min-height: 320px;"></div>
          </div>
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 mb-2">
            <div class="small fw-bold text-secondary" id="wtHeatTitle"></div>
            <div class="d-flex flex-wrap align-items-center gap-3">
              <div class="small text-secondary d-flex align-items-center gap-1">
                <span>เร็ว</span>
                <span style="display:inline-block;width:54px;height:10px;border-radius:3px;background:linear-gradient(90deg,rgba(234,88,12,.06),rgba(234,88,12,.56));border:1px solid rgba(234,88,12,.25);"></span>
                <span>นาน</span>
              </div>
              <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel" data-excel-table="wtHeatTable" data-excel-title="wtHeatTitle" data-excel-prefix="wtHourTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
            </div>
          </div>
          <div class="table-responsive">
            <table class="table table-sm bg-white mb-0 wt-heat" id="wtHeatTable"></table>
          </div>
          <div id="wtHeatTip" role="tooltip"></div>
          <div class="small text-secondary mt-1">ชั่วโมงนับตามเวลาขึ้นบัตร (เช่น 07:00 = 07:00–07:59 น.) · ตัวเลขบน = เวลาเฉลี่ย (นาที), ตัวเลขล่าง = จำนวนราย · แถวล่างสุดตรงกับกราฟด้านบน · ชี้ที่ช่องเพื่อดูรายละเอียดจุดรอทั้งหมด</div>
        </div>
        <div class="glass p-3 mt-3">
          <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <div>
              <h6 class="fw-bold wt-heading mb-0"><i class="fa-solid fa-hospital-user me-2"></i><span id="wtTitle"></span></h6>
              <span class="text-secondary small" id="wtHospUpdate"></span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 wt-er-only">
              <div class="btn-group btn-group-sm" role="group" aria-label="มุมมองราย รพ. ER" id="wtErHospModeSwitch">
                <button type="button" class="btn btn-primary" data-er-hosp-mode="severity">แยกความรุนแรง (นาที)</button>
                <button type="button" class="btn btn-outline-primary" data-er-hosp-mode="kpi">เกณฑ์เวลา &amp; 20-70-30</button>
              </div>
            </div>
          </div>
          {{-- ER ราย รพ.: ปุ่มกรองความรุนแรงสำหรับโหมดเกณฑ์เวลา & 20-70-30 --}}
          <div class="d-flex flex-wrap align-items-center gap-1 mb-3 wt-er-only d-none" id="wtErHospFilter" role="group" aria-label="กรองความรุนแรงราย รพ.">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-er-hosp-filter="all">ทุกระดับ</button>
            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" data-er-hosp-filter="critical">วิกฤต (1–2)</button>
            @foreach ($wtErOrder as $lv)
              <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-er-hosp-filter="{{ $lv }}" data-color="{{ $wtErCards[$lv][0] }}">{{ $wtErLevels[$lv] }}</button>
            @endforeach
          </div>
          <div class="row g-3 mb-3 wt-er-only" id="wtErHospCards"></div>
          {{-- กราฟแนวโน้มกราฟเดียว ติ๊กเลือกรายการที่จะแสดง --}}
          <div class="card border-0 shadow-sm rounded-4 p-2 mb-4 mt-2 wt-chart-card wt-opd-only" style="border-top: 4px solid #2563eb !important;">
            <div class="d-flex flex-wrap justify-content-center align-items-center small pt-1" style="gap: .4rem 1.25rem;">
              <span class="fw-bold text-secondary">แนวโน้มเวลาเฉลี่ย (นาที):</span>
              @foreach ($wtColumns as $key => $label)
                <div class="form-check form-check-inline m-0">
                  <input class="form-check-input" type="checkbox" name="wtTrend" id="wtTrend-{{ $key }}" value="{{ $key }}"
                         @checked(in_array($key, ['total', 'wait_screen', 'wait_doctor', 'rx']))>
                  <label class="form-check-label" for="wtTrend-{{ $key }}">{{ $label }}</label>
                </div>
              @endforeach
            </div>
            <div id="wtChartTrend" style="min-height: 320px;"></div>
          </div>
          {{-- ER ราย รพ.: กราฟแนวโน้ม % ทันเกณฑ์ (โหมดเกณฑ์เวลา & 20-70-30) --}}
          <div class="card border-0 shadow-sm rounded-4 p-2 mb-3 mt-2 wt-chart-card wt-er-only d-none" id="wtErHospKpiChartBox" style="border-top: 4px solid #0ea5e9 !important;">
            <div class="d-flex flex-wrap justify-content-center align-items-center small pt-1" style="gap: .4rem 1.25rem;">
              <span class="fw-bold text-secondary">แนวโน้ม % ทันเกณฑ์ (เป้า ≥ 80%):</span>
              @foreach ([['triage','คัดแยก ≤ 4 น.',true], ['doctor','พบแพทย์ตามระดับ',true], ['p20','รอแพทย์ ≤ 20 น.',false], ['p70','วินิจฉัย ≤ 70 น.',true], ['p30','ย้าย/กลับ ≤ 30 น.',false], ['p120','อยู่ ER ≤ 120 น.',true]] as [$k,$lbl,$chk])
                <div class="form-check form-check-inline m-0">
                  <input class="form-check-input" type="checkbox" name="wtErKpiTrend" id="wtErKpiTrend-{{ $k }}" value="{{ $k }}" @checked($chk)>
                  <label class="form-check-label" for="wtErKpiTrend-{{ $k }}">{{ $lbl }}</label>
                </div>
              @endforeach
            </div>
            <div id="wtChartErKpiTrend" style="min-height: 320px;"></div>
          </div>
          {{-- ER ราย รพ.: เส้นเวลาอยู่ ER เฉลี่ยแยกตามความรุนแรง (โหมดแยกความรุนแรง) --}}
          <div class="card border-0 shadow-sm rounded-4 p-2 mb-4 mt-2 wt-chart-card wt-er-only" id="wtErHospSevChartBox" style="border-top: 4px solid #2563eb !important;">
            <div class="d-flex flex-wrap justify-content-center align-items-center small pt-1" style="gap: .4rem 1.25rem;">
              <span class="fw-bold text-secondary">แนวโน้มเวลาอยู่ ER เฉลี่ย (นาที):</span>
              @foreach ($wtErOrder as $lv)
                <div class="form-check form-check-inline m-0">
                  <input class="form-check-input" type="checkbox" name="wtErTrend" id="wtErTrend-{{ $lv }}" value="{{ $lv }}" @checked(in_array($lv, [2, 3, 4, 5]))>
                  <label class="form-check-label" for="wtErTrend-{{ $lv }}">{{ $wtErLevels[$lv] }}</label>
                </div>
              @endforeach
              <div class="form-check form-check-inline m-0">
                <input class="form-check-input" type="checkbox" name="wtErTrend" id="wtErTrend-all" value="all" checked>
                <label class="form-check-label" for="wtErTrend-all">ทุกระดับ</label>
              </div>
            </div>
            <div id="wtChartErTrend" style="min-height: 320px;"></div>
          </div>
          <div class="d-flex justify-content-end align-items-center gap-2 mb-2" id="wtExportWrap">
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 wt-excel wt-er-only d-none" id="wtErHospExcelBtn" data-excel-table="wtErKpiPeriodTable" data-excel-title="wtTitle"><i class="bi bi-file-earmark-excel"></i> Excel</button>
            <div id="wtExport"></div>
          </div>
          <div class="table-responsive" id="wtTableBox">
            <table id="wtTable" class="table custom-table my-3 wt-opd-only" width="100%">
              <thead>
                <tr>
                  <th class="th-grey" rowspan="2" id="wtPeriodHead">เดือน</th>
                  <th class="th-blue" colspan="2">ข้อมูลทั้งหมด</th>
                  <th class="th-green" colspan="{{ count($wtSteps) }}">เวลาเฉลี่ยรายขั้นตอน (นาที)</th>
                  <th class="th-orange" colspan="2">ชันสูตร (นาที)</th>
                  <th class="th-blue" rowspan="2">เกิน 2 ชม. (%)</th>
                </tr>
                <tr>
                  <th class="th-blue">Visit</th>
                  <th class="th-blue">เวลารวม (นาที)</th>
                  @foreach ($wtSteps as [$label])
                    <th class="th-green">{{ $label }}</th>
                  @endforeach
                  <th class="th-orange">รอผล Lab</th>
                  <th class="th-orange">รอ X-ray</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
            <table id="wtErKpiPeriodTable" class="table table-hover align-middle bg-white my-2 wt-er-only d-none" style="font-size: .85rem;" width="100%">
              <thead>
                <tr>
                  <th class="align-bottom" id="wtErKpiPeriodHead">เดือน</th>
                  <th class="text-end align-bottom">Visit</th>
                  <th class="text-end border-start">คัดแยก<div class="small fw-normal text-secondary">≤ 4 น.</div></th>
                  <th class="text-end">พบแพทย์<div class="small fw-normal text-secondary">ตามระดับ</div></th>
                  <th class="text-end border-start">รอแพทย์<div class="small fw-normal text-secondary">≤ 20 น.</div></th>
                  <th class="text-end">วินิจฉัย<div class="small fw-normal text-secondary">≤ 70 น.</div></th>
                  <th class="text-end">ย้าย/กลับ<div class="small fw-normal text-secondary">≤ 30 น.</div></th>
                  <th class="text-end border-start">อยู่ ER<div class="small fw-normal text-secondary">≤ 120 น.</div></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
            <table id="wtErPeriodTable" class="table custom-table my-3 wt-er-only" width="100%">
              <thead>
                <tr>
                  <th class="th-grey" id="wtErPeriodHead">เดือน</th>
                  <th class="th-blue">Visit</th>
                  @foreach ($wtErOrder as $lv)
                    <th class="th-green">{{ $wtErLevels[$lv] }}</th>
                  @endforeach
                  <th class="th-blue">ทุกระดับ</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>

      <p class="small text-secondary mt-3 mb-0 wt-er-only">
        เวลาอยู่ ER = เข้า ER → ออก ER จากทะเบียน ER (er_regist) ถ้า รพ. ไม่ได้ลงเวลาออก (เช่น V3) ใช้เวลาแพทย์ตรวจเสร็จแทน รายที่ยังอยู่ใน ER หรือไม่มีทั้งสองเวลาจะไม่ถูกนำมาเฉลี่ย
      </p>
      <p class="small text-secondary mt-3 mb-0 wt-opd-only">
        ผลบวกของแต่ละช่วงไม่เท่ากับเวลารวม และ <b>รอรับยา</b> เทียบข้าม V3 กับ XE4 ไม่ได้
      </p>
    </div>
  </section>
  </div>{{-- จบโซนรายงานย้อนหลัง --}}
</div>

@if($errors->any())
  <script>
    Swal.fire({
      icon: 'error',
      title: 'ผิดพลาด',
      text: '{{ $errors->first() }}',
      confirmButtonText: 'ตกลง'
    });
  </script>
@endif

@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/apexcharts/apexcharts.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const root = document.getElementById('waitingTime');
  const $id = id => document.getElementById(id);
  const COLUMNS = @json(array_keys($wtColumns));
  const KEYS = COLUMNS;
  const LABELS = @json($wtColumns);
  const EXTRA = @json($wtExtra);
  const ER_COLUMNS = @json(array_keys($wtErColumns));
  const ER_LEVELS = @json($wtErLevels);
  const ER_COLORS = @json(array_map(fn($c) => $c[0], $wtErCards));
  const MAIN_WAITS = ['wait_screen', 'wait_doctor', 'rx'];
  const MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
  const pills = [...root.querySelectorAll('.wt-pill')];
  const charts = {};
  let data = null; // ข้อมูลที่กรองตามคลินิกแล้ว
  let source = null; // ข้อมูลทั้งหมดจากเซิร์ฟเวอร์
  let clinic = ''; // คลินิกของรายงานย้อนหลัง ว่าง = ทุกคลินิก
  let todayClinic = ''; // คลินิกของ modal วันนี้ (ตั้งเมื่อคลิกการ์ด)
  let table = null;
  let todayChart = null;
  let requestNo = 0;

  const fmt = v => v === null ? '–' : v.toLocaleString('th-TH', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const num = v => Number(v || 0).toLocaleString('th-TH');
  // Lab / X-ray นับเป็นใบสั่ง (คนหนึ่งมีได้หลายใบ) ช่วงอื่นนับเป็นราย
  const unitOf = k => k === 'lab' || k === 'xray' ? 'ใบสั่ง' : 'ราย';
  // ข้อความอ่านง่ายสำหรับการ์ด: ตั้งแต่ 60 นาทีแสดงเป็น ชม. และ นาที (ตารางและ Excel ยังเป็นนาที)
  const duration = v => {
    if (v === null) return '–';
    const unit = text => `<span class="wt-unit">${text}</span>`;
    if (Math.round(v) < 60) return fmt(v) + unit('นาที');
    const minutes = Math.round(v);
    return Math.floor(minutes / 60) + unit('ชม.') + (minutes % 60) + unit('นาที');
  };
  const round = v => v === null ? null : Math.round(v * 10) / 10;
  const dept = () => root.querySelector('input[name="wtDept"]:checked').value;
  // OPD ดูวันทำการเป็นค่าตั้งต้น ส่วน ER ให้บริการทุกวัน
  const dayLabel = () => ({ work: ' (วันทำการ)', off: ' (วันหยุด)', all: ' (ทุกวัน)' })[data.history.day_type];
  const selected = () => root.querySelector('.wt-pill.active');

  // รวมผลรวมนาทีและจำนวนรายก่อน แล้วจึงหารเป็นค่าเฉลี่ย
  function total(rows) {
    const t = { visit_total: 0 };
    KEYS.forEach(k => { t[k + '_sum'] = 0; t[k + '_cnt'] = 0; });
    t.total_over2h = 0;
    t.total_over2h_base = 0;
    rows.forEach(r => Object.keys(t).forEach(k => { t[k] += Number(r[k] || 0); }));
    t.opd = true; // ใช้เกณฑ์ข้อมูลน้อยเฉพาะยอด OPD (ER ใช้ erTotal)
    return t;
  }
  const avg = (t, k) => t[k + '_cnt'] > 0 ? t[k + '_sum'] / t[k + '_cnt'] : null;

  // % ของรายที่เวลารวมเกิน 2 ชม. จากรายที่คิดเวลารวมได้
  const overCell = t => {
    const pct = t.total_over2h_base > 0 && avg(t, 'total') !== null ? 100 * t.total_over2h / t.total_over2h_base : null;
    return `<td class="text-end" title="${pct === null ? 'ยังไม่มีข้อมูล' : num(t.total_over2h) + ' จาก ' + num(t.total_over2h_base) + ' ราย'}">${pct === null ? '–' : fmt(pct) + '%'}</td>`;
  };

  const dateTime = v => {
    if (!v) return 'ยังไม่มีข้อมูลส่ง';
    return `${Number(v.substring(8, 10))} ${MONTHS[Number(v.substring(5, 7)) - 1]} ${Number(v.substring(0, 4)) + 543} ${v.substring(11, 16)} น.`;
  };
  const thaiDate = d => d ? `${Number(d.substring(8, 10))} ${MONTHS[Number(d.substring(5, 7)) - 1]} ${Number(d.substring(0, 4)) + 543}` : '';
  const periodLabel = p => p.length === 7
    ? MONTHS[Number(p.substring(5, 7)) - 1] + ' ' + String(Number(p.substring(0, 4)) + 543).slice(-2)
    : Number(p.substring(8, 10)) + ' ' + MONTHS[Number(p.substring(5, 7)) - 1];

  // เขียนค่าบนหัวแท่ง (หน่วยอยู่ที่ชื่อกราฟ)
  const barValues = {
    id: 'wtBarValues',
    afterDatasetsDraw(chart) {
      const { ctx } = chart;
      ctx.save();
      ctx.font = 'bold 12px ' + Chart.defaults.font.family;
      ctx.fillStyle = '#1e293b';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'bottom';
      chart.data.datasets.forEach((set, d) => chart.getDatasetMeta(d).data.forEach((bar, i) => {
        if (set.data[i] !== null) ctx.fillText(fmt(set.data[i]), bar.x, bar.y - 3);
      }));
      ctx.restore();
    },
  };

  // ข้อความเมื่อชี้ที่แท่ง: นาที และต่อท้ายด้วย ชม./นาที เมื่อตั้งแต่ 60 นาที
  const minutesTip = v => {
    if (v === null || v === undefined) return 'ไม่มีข้อมูล';
    const minutes = Math.round(v);
    const hours = minutes >= 60 ? ` (${Math.floor(minutes / 60)} ชม. ${minutes % 60} นาที)` : '';
    return fmt(v) + ' นาที' + hours;
  };

  // ---------- คลินิกและห้องตรวจ ----------
  const escapeHtml = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const clinicName = code => data.clinics.find(c => c.clinic_code === code)?.clinic_name || '';
  const byClinic = () => data.by_clinic && dept() === 'OPD';
  const deptLabel = (picked = clinic) => dept() + (byClinic() && picked ? ' · ' + clinicName(picked) : '');
  const CLINIC_COLORS = ['#2563eb', '#ea580c', '#7c3aed', '#0891b2', '#be185d', '#65a30d'];
  const clinicColor = i => CLINIC_COLORS[i % CLINIC_COLORS.length];

  // กรองแถว OPD ตามคลินิก: โซนวันนี้ใช้ todayClinic ส่วนย้อนหลังใช้ clinic (แถว ER ไม่เกี่ยวกับคลินิก)
  function clinicView(json) {
    if (!json.by_clinic) return json;
    const rows = (list, picked) => picked ? list.filter(r => r.dept_type !== 'OPD' || r.clinic_code === picked) : list;
    const rooms = (list, picked) => picked ? list.filter(r => r.clinic_code === picked) : list;
    return {
      ...json,
      today: { ...json.today, rows: rows(json.today.rows, todayClinic), hours: rows(json.today.hours, todayClinic), rooms: rooms(json.today.rooms, todayClinic) },
      previous: { ...json.previous, rows: rows(json.previous.rows, clinic) },
      history: { ...json.history, rows: rows(json.history.rows, clinic), hours: rows(json.history.hours, clinic), rooms: rooms(json.history.rooms, clinic) },
    };
  }

  // เหตุที่ รพ. ไม่มีตัวเลขในรายงานแยกคลินิก (ว่าง = ปกติ)
  function emptyReason(code, picked = clinic) {
    if (!byClinic()) return '';
    const mapped = data.mapped[code];
    if (!mapped) return 'ยังไม่ได้จับคู่ห้องตรวจ';
    return picked && !mapped.includes(picked) ? 'ไม่มีห้องในคลินิกนี้' : '';
  }

  const clinicRows = (rows, code) => rows.filter(r => r.dept_type === 'OPD' && r.clinic_code === code);

  // การ์ดคลินิกของวันนี้: จำนวนราย เวลารวม และเวลาเฉลี่ยของแต่ละจุดบริการ
  function clinicCards(targetId, rows) {
    $id(targetId).innerHTML = data.clinics.map((c, i) => {
      const t = total(clinicRows(rows, c.clinic_code));
      const hospitals = pills.filter(p => data.mapped[p.dataset.code]?.includes(c.clinic_code)).length;
      const steps = COLUMNS.filter(k => k !== 'total').map(k =>
        `<dt>${LABELS[k]}</dt><dd title="${num(t[k + '_cnt'])} ${unitOf(k)}">${avg(t, k) === null ? '–' : fmt(avg(t, k)) + ' นาที'}</dd>`
      ).join('');
      return `<div class="col-12 col-md-6 ${data.clinics.length === 4 ? 'col-xl-3' : 'col-xl-4'}">
          <div class="card card-hover glass p-3 h-100 wt-clinic-card" style="--clinic: ${clinicColor(i)};"
               data-clinic="${escapeHtml(c.clinic_code)}" role="button" tabindex="0">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-2">
              <h6 class="mb-0 fw-bold" style="color: var(--clinic);">${escapeHtml(c.clinic_name)}</h6>
              <span class="small text-secondary">${num(t.visit_total)} ราย · จาก ${hospitals} รพ.</span>
            </div>
            <div class="text-center border-bottom pb-2 mb-2">
              <div class="small text-secondary">เวลารวมเฉลี่ย</div>
              <div class="fw-bold wt-big">${duration(avg(t, 'total'))}</div>
            </div>
            <dl>${steps}</dl>
          </div>
        </div>`;
    }).join('');
  }

  function onCard(targetId, action) {
    const run = e => {
      const card = e.target.closest('[data-clinic]');
      if (!card) return;
      e.preventDefault();
      action(card.dataset.clinic);
    };
    $id(targetId).addEventListener('click', run);
    $id(targetId).addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') run(e); });
  }

  // แท็บคลินิกของรายงานย้อนหลัง: แต่ละแท็บบอกจำนวนรายและเวลารวมเฉลี่ย จึงเทียบคลินิกได้โดยไม่ต้องกด
  function clinicTabs(hospcode) {
    const tabs = [{ clinic_code: '', clinic_name: 'ทุกคลินิก' }, ...data.clinics];
    $id('wtClinicTabs').innerHTML = tabs.map((c, i) => {
      const t = total(source.history.rows.filter(r => r.hospcode === hospcode && r.dept_type === 'OPD' && (!c.clinic_code || r.clinic_code === c.clinic_code)));
      const active = clinic === c.clinic_code;
      return `<button type="button" class="wt-tab ${active ? 'active' : ''}" style="--clinic: ${i ? clinicColor(i - 1) : '#475569'};"
                data-clinic="${escapeHtml(c.clinic_code)}" aria-pressed="${active}">
          <span class="wt-tab-name">${escapeHtml(c.clinic_name)}</span>
          <span class="small text-secondary">${num(t.visit_total)} ราย</span>
          <span class="wt-tab-time" title="เวลารวมเฉลี่ย">${duration(avg(t, 'total'))}</span>
        </button>`;
    }).join('');
  }

  function renderClinicControls() {
    root.classList.toggle('wt-by-clinic', data.by_clinic);
    root.querySelectorAll('.wt-clinic-only').forEach(el => el.classList.toggle('d-none', !data.by_clinic));
    if (!data.by_clinic) return;
    clinicCards('wtTodayCards', source.today.rows);
  }

  // ห้องตรวจย่อยที่เลือกเจาะดูในกราฟรายชั่วโมง/Heatmap/ตารางย้อนหลัง (null = ดูรวมทั้งกลุ่มคลินิก)
  let selectedRoom = null;
  let roomRequestNo = 0;
  const roomCache = new Map();

  function roomCacheKey(hospcode, depcode) {
    return [hospcode, depcode, $id('wtYear').value, $id('wtMonth').value || '', $id('wtDayType').value].join('|');
  }

  async function selectSubRoom(hospcode, depcode, depname) {
    if (!depcode) {
      selectedRoom = null;
      renderHospital();
      return;
    }
    if (selectedRoom && selectedRoom.hospcode === hospcode && selectedRoom.depcode === depcode) {
      selectedRoom = null;
      renderHospital();
      return;
    }
    const key = roomCacheKey(hospcode, depcode);
    if (roomCache.has(key)) {
      selectedRoom = Object.assign({ hospcode, depcode, depname }, roomCache.get(key));
      renderHospital();
      return;
    }
    const mine = ++roomRequestNo;
    const params = new URLSearchParams({
      budget_year: $id('wtYear').value,
      day_type: $id('wtDayType').value,
      hospcode,
      depcode,
    });
    if ($id('wtMonth').value) params.set('month', $id('wtMonth').value);
    $id('wtStatus').textContent = `กำลังโหลดข้อมูลห้องตรวจ ${depname}...`;
    try {
      const res = await fetch(root.dataset.roomUrl + '?' + params, { headers: { Accept: 'application/json' } });
      const json = await res.json();
      if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);
      if (mine !== roomRequestNo) return;
      roomCache.set(key, { rows: json.rows || [], hours: json.hours || [] });
      selectedRoom = { hospcode, depcode, depname, rows: json.rows || [], hours: json.hours || [] };
      $id('wtStatus').textContent = '';
      renderHospital();
    } catch (e) {
      if (mine === roomRequestNo) $id('wtStatus').textContent = 'โหลดข้อมูลห้องตรวจไม่สำเร็จ: ' + e.message;
    }
  }

  // ตารางรายห้องตรวจ ใช้หัวตารางเดียวกับตารางเทียบ รพ.
  function renderRooms(tableId, rooms, picked, sum = '', opts = null) {
    const target = $id(tableId);
    target.tHead.innerHTML = $id('wtCompareTable').tHead.innerHTML;
    target.tHead.rows[0].cells[0].textContent = 'ห้องตรวจ';
    target.tHead.querySelectorAll('th').forEach(th => th.classList.remove('bg-warning-subtle'));
    const clickable = opts && opts.clickable;
    const activeDep = opts ? (opts.activeDepcode || '') : '';
    target.tBodies[0].innerHTML = rooms.length
      ? rooms.map(r => {
          const rawName = r.depname || r.depcode;
          const isActive = clickable && activeDep === r.depcode;
          const labelHtml = (isActive ? '<i class="fa-solid fa-filter text-primary me-1"></i>' : '') + escapeHtml(rawName);
          let html = compareRow(false, labelHtml, picked ? '' : escapeHtml(clinicName(r.clinic_code)), total([r]));
          if (clickable) {
            html = html.replace(/^<tr/, `<tr data-depcode="${escapeHtml(r.depcode)}" data-depname="${escapeHtml(rawName)}" class="${isActive ? 'wt-room-active' : ''}" title="คลิกเพื่อดูกราฟรายชั่วโมงและ Heatmap เฉพาะห้องนี้"`);
          }
          return html;
        }).join('')
      : `<tr><td colspan="${target.tHead.rows[0].cells.length}" class="text-secondary">ไม่มีข้อมูล</td></tr>`;
    if (rooms.length && sum) {
      let sumHtml = sum;
      if (clickable) {
        sumHtml = sumHtml.replace(/^<tr/, `<tr data-depcode="" data-depname="" title="คลิกเพื่อกลับไปดูรวมทั้งคลินิก"`);
      }
      target.tBodies[0].insertAdjacentHTML('beforeend', sumHtml);
    }
  }

  onCard('wtClinicTabs', code => {
    clinic = code;
    selectedRoom = null;
    render();
    $id('wtClinicTabs').querySelector(`[data-clinic="${CSS.escape(code)}"]`)?.focus();
  });

  $id('wtRoomsTable').addEventListener('click', e => {
    const tr = e.target.closest('tbody tr[data-depcode]');
    if (!tr || !data) return;
    const code = selected().dataset.code;
    selectSubRoom(code, tr.dataset.depcode, tr.dataset.depname || tr.dataset.depcode);
  });
  $id('wtRoomReset')?.addEventListener('click', () => {
    if (!selectedRoom) return;
    selectedRoom = null;
    renderHospital();
  });
  // การ์ดวันนี้: เปิด modal ของคลินิกนั้น โดยไม่เปลี่ยนตัวกรองย้อนหลัง
  onCard('wtTodayCards', code => {
    todayClinic = code;
    data = clinicView(source);
    openToday('total');
  });

  function renderToday() {
    const rows = data.today.rows.filter(r => r.dept_type === dept());
    const province = total(rows);
    root.querySelectorAll('.wt-dept').forEach(el => { el.textContent = deptLabel(todayClinic); });
    root.querySelectorAll('[data-today]').forEach(el => {
      const value = avg(province, el.dataset.today);
      el.innerHTML = duration(value);
      el.title = value === null ? '' : `เฉลี่ย ${fmt(value)} นาที`;
    });
    root.querySelectorAll('[data-today-count]').forEach(el => {
      const count = province[el.dataset.todayCount + '_cnt'];
      el.textContent = !count ? 'ยังไม่มีข้อมูล'
        : `เฉลี่ยจาก ${num(count)} ${unitOf(el.dataset.todayCount)}`;
    });
    $id('wtUpdated').textContent = data.today.updated_at
      ? `ค่าเฉลี่ยสะสมของผู้รับบริการวันนี้ ณ เวลา ${data.today.updated_at.substring(11, 16)} น. (เวลาที่ข้อมูลเข้าล่าสุด)`
      : 'ยังไม่มีข้อมูลส่งเข้าวันนี้';

    const isEr = dept() === 'ER';
    const values = pills.map(p => isEr
      ? round(avg(erTotal((data.today.er_levels || []).filter(r => r.hospcode === p.dataset.code)), 'stay'))
      : round(avg(total(rows.filter(r => r.hospcode === p.dataset.code)), 'total')));
    // แยกคลินิก: แท่งละคลินิกในแต่ละ รพ.
    const datasets = byClinic()
      ? data.clinics.map((c, i) => ({
        label: c.clinic_name,
        data: pills.map(p => round(avg(total(clinicRows(source.today.rows, c.clinic_code).filter(r => r.hospcode === p.dataset.code)), 'total'))),
        backgroundColor: clinicColor(i), borderRadius: 4, maxBarThickness: 28,
      }))
      : [{ data: values, backgroundColor: pills.map(p => p.dataset.color), borderRadius: 4, maxBarThickness: 40 }];
    todayChart?.destroy();
    todayChart = new Chart($id('wtTodayChart'), {
      type: 'bar',
      plugins: [barValues],
      data: { labels: pills.map(p => 'รพ.' + p.dataset.name), datasets },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: byClinic(), position: 'bottom' },
          datalabels: { display: false },
          title: { display: true, text: isEr ? 'เวลาอยู่ ER เฉลี่ยวันนี้ ราย รพ. (นาที)' : `เวลารวมเฉลี่ย ${dept()} วันนี้ ราย รพ. (นาที)` },
          tooltip: { callbacks: { label: c => (c.dataset.label ? c.dataset.label + ': ' : '') + minutesTip(c.raw) } },
        },
        scales: { y: { beginAtZero: true, grace: '18%' } },
      },
    });
  }

  function apex(id, options) {
    charts[id]?.destroy();
    charts[id] = new ApexCharts($id(id), options);
    charts[id].render();
  }

  // Lab / X-ray ที่มีไม่ถึง 30 ราย ไม่นำมาตัดสินว่ารอนานสุด (ช่วงอื่นนับทุกราย)
  const isLow = (t, k) => t[k + '_cnt'] > 0 && (k === 'lab' || k === 'xray') && t[k + '_cnt'] < 30;
  const longestWait = t => MAIN_WAITS.filter(k => avg(t, k) !== null && !isLow(t, k))
    .sort((a, b) => avg(t, b) - avg(t, a))[0];

  // code: null = แถวรวม, false = แถวห้องตรวจ (คลิกไม่ได้)
  function compareRow(code, name, note, t, focus = '', blank = false) {
    const longest = longestWait(t);
    const cell = k => {
      const css = ['text-end', EXTRA.includes(k) ? 'wt-extra' : '', k === longest ? 'fw-bold text-danger' : '',
        k === 'total' ? 'fw-bold' : '', k === focus ? 'bg-warning-subtle' : ''].filter(Boolean).join(' ');
      return `<td class="${css}" title="${minutesTip(avg(t, k))} · ${num(t[k + '_cnt'])} ${unitOf(k)}">${fmt(avg(t, k))}</td>`;
    };
    const attributes = code === null ? ' class="table-light"' : code === false ? '' : ` data-code="${code}" tabindex="0"`;
    return `<tr${attributes}>
        <td><span class="fw-semibold text-dark">${name}</span>${note ? `<br><small class="text-muted">${note}</small>` : ''}</td>
        <td class="text-end">${blank ? '–' : num(t.visit_total)}</td>${COLUMNS.map(cell).join('')}${overCell(t)}
      </tr>`;
  }

  const hospitalName = pill => {
    const version = data.hospitals.find(h => h.hospcode === pill.dataset.code)?.version;
    return `รพ.${pill.dataset.name}${version ? ` [${version.toUpperCase()}]` : ''}`;
  };

  function renderCompare() {
    const rows = source.history.rows.filter(r => r.dept_type === dept());
    const all = total(rows);
    const yearName = $id('wtYear').selectedOptions[0].textContent.trim();
    const monthName = $id('wtMonth').value ? ' เดือน' + $id('wtMonth').selectedOptions[0].textContent.trim() : '';
    $id('wtCompareTitle').textContent = `เทียบระยะเวลารอคอย ${dept()}${byClinic() ? ' (รวมทุกคลินิก)' : ''} ราย รพ. ${yearName}${monthName}${dayLabel()}`;
    $id('wtDayNote').textContent = data.history.day_type === 'all' ? ''
      : data.history.holidays ? `วันหยุด = เสาร์ อาทิตย์ และวันหยุดในปฏิทิน ${num(data.history.holidays)} วัน`
        : 'ช่วงนี้ยังไม่มีวันหยุดราชการในปฏิทิน จึงแยกได้เฉพาะเสาร์ อาทิตย์';

    $id('wtCompareTable').querySelector('tbody').innerHTML = pills.map(p => {
      const reason = emptyReason(p.dataset.code, '');
      return compareRow(p.dataset.code, hospitalName(p), reason, total(rows.filter(r => r.hospcode === p.dataset.code)), '', !!reason);
    }).join('') + compareRow(null, 'ทั้งจังหวัด', '', all);
    const counted = pills.filter(p => !emptyReason(p.dataset.code, '')).length;
    const coverage = byClinic() && counted < pills.length ? `รวม ${counted} จาก ${pills.length} รพ.` : '';

    // สรุป: เวลารวมเทียบช่วงก่อน และช่วงรอที่นานสุด
    const now = avg(all, 'total');
    if (now === null) {
      $id('wtSummary').textContent = ['ยังไม่มีข้อมูลในช่วงที่เลือก', coverage].filter(Boolean).join(' · ');
      return;
    }
    const before = avg(total(source.previous.rows.filter(r => r.dept_type === dept())), 'total');
    const diff = before === null ? null : now - before;
    const compare = diff === null ? 'ไม่มีข้อมูลช่วงก่อนให้เทียบ'
      : `${Math.abs(diff) < 0.05 ? 'เท่ากับ' : (diff > 0 ? 'เพิ่มขึ้น ' : 'ลดลง ') + fmt(Math.abs(diff)) + ' นาที จาก'}${data.history.unit === 'month' ? 'ปีงบก่อน' : 'เดือนก่อน'}`;
    const longest = longestWait(all);
    $id('wtSummary').textContent = [
      `ทั้งจังหวัด: เวลารวมเฉลี่ย ${fmt(now)} นาที`,
      coverage,
      compare + (data.history.end >= data.today.date ? ' (ช่วงนี้ยังไม่จบ)' : ''),
      longest ? `ช่วงรอนานสุด (ไม่รวม Lab / X-ray): ${LABELS[longest]} ${fmt(avg(all, longest))} นาที` : '',
    ].filter(Boolean).join(' · ');
  }

  function lineChart(id, categories, series, colors) {
    apex(id, {
      series,
      colors,
      chart: { height: 320, type: 'line', toolbar: { show: false }, animations: { enabled: false } },
      stroke: { curve: 'smooth', width: 2.5 },
      markers: { size: 4 },
      xaxis: { categories },
      yaxis: { min: 0, labels: { formatter: v => v === null ? '' : Math.round(v).toLocaleString('th-TH') } },
      tooltip: { y: { formatter: minutesTip } },
      legend: { position: 'bottom', showForSingleSeries: true },
      noData: { text: 'ไม่มีข้อมูล' },
    });
  }

  function pctLineChart(id, categories, series, colors) {
    const vals = series.flatMap(s => s.data).filter(v => v !== null && v !== undefined);
    const lowest = vals.length ? Math.min(...vals, ER_TARGET) : 0;
    // ปรับจุดเริ่มแกน Y ตามค่าต่ำสุด เพื่อไม่ให้เส้นไปกระจุกติดเพดานด้านบน
    const yMin = !vals.length || lowest < 30 ? 0
      : lowest < 50 ? 20
      : Math.floor((lowest - 10) / 10) * 10;
    const span = 100 - yMin;
    const tickAmount = span <= 30 ? Math.round(span / 5) : span <= 60 ? Math.round(span / 10) : Math.round(span / 20);
    apex(id, {
      series,
      colors,
      chart: { height: 320, type: 'line', toolbar: { show: false }, animations: { enabled: false } },
      grid: { padding: { top: 14, right: 14 } },
      stroke: { curve: 'smooth', width: 2.5 },
      markers: { size: 4 },
      xaxis: { categories },
      yaxis: { min: yMin, max: 100, tickAmount, labels: { formatter: v => v === null ? '' : Math.round(v) + '%' } },
      annotations: {
        yaxis: [{
          y: ER_TARGET,
          borderColor: '#16a34a',
          strokeDashArray: 4,
          label: { text: `เป้า ${ER_TARGET}%`, style: { color: '#fff', background: '#16a34a', fontSize: '11px' } },
        }],
      },
      tooltip: { y: { formatter: v => v === null || v === undefined ? 'ไม่มีข้อมูล' : fmt(v) + '%' } },
      legend: { position: 'bottom', showForSingleSeries: true },
      noData: { text: 'ไม่มีข้อมูล' },
    });
  }

  // ข้อมูลเก็บครบ 24 ชั่วโมง เลือกช่วงตอนแสดง: OPD 05:00-20:00, ER ทั้งวัน
  const hoursShown = () => dept() === 'ER' ? [...Array(24)].map((_, i) => i) : [...Array(16)].map((_, i) => i + 5);
  const hourLabels = () => hoursShown().map(h => String(h).padStart(2, '0') + ':00');
  const hourTotals = rows => hoursShown().map(hr => total(rows.filter(r => Number(r.visit_hour) === hr)));

  // จุดบริการที่เลือกดูเวลาเฉลี่ย
  const stepOf = name => {
    const input = root.querySelector(`input[name="${name}"]:checked`);
    return { key: input.value, label: input.dataset.label };
  };

  // แท่ง = จำนวนคนที่มา (แกนซ้าย), เส้น = เวลาเฉลี่ยของจุดบริการที่เลือก (แกนขวา)
  function hourChart(id, byHour, height, step, visitLabel = 'จำนวนคนที่มา') {
    const visits = byHour.map(t => t.visit_total);
    const minutes = byHour.map(t => round(avg(t, step.key)));
    const whole = v => v === null || v === undefined ? '' : Math.round(v).toLocaleString('th-TH');
    const labels = hourLabels();
    apex(id, {
      series: visits.some(v => v) ? [
        { name: visitLabel, type: 'column', data: visits },
        { name: step.label + 'เฉลี่ย (นาที)', type: 'line', data: minutes },
      ] : [],
      colors: ['#7dcfc4', '#ea580c'],
      chart: { height, type: 'line', toolbar: { show: false }, animations: { enabled: false } },
      stroke: { width: [0, 3] },
      markers: { size: [0, 4] },
      plotOptions: { bar: { borderRadius: 4, columnWidth: '70%' } },
      dataLabels: { enabled: true, enabledOnSeries: [1], formatter: whole, offsetY: -6 },
      xaxis: {
        categories: labels,
        title: { text: 'ชั่วโมงที่ขึ้นบัตร (เช่น 07:00 = 07:00–07:59 น.)', style: { fontSize: '11px', fontWeight: 400, color: '#64748b' } },
      },
      yaxis: [
        { min: 0, forceNiceScale: true, title: { text: 'จำนวนคน (ราย)' }, labels: { formatter: whole } },
        { min: 0, forceNiceScale: true, opposite: true, title: { text: 'เวลาเฉลี่ย (นาที)' }, labels: { formatter: whole } },
      ],
      // แยกตามชุดข้อมูล: จำนวนคน และเวลาเฉลี่ย
      tooltip: {
        shared: true,
        intersect: false,
        x: { formatter: (_, { dataPointIndex }) => labels[dataPointIndex] ? `ขึ้นบัตรช่วง ${labels[dataPointIndex]}–${labels[dataPointIndex].slice(0, 2)}:59 น.` : '' },
        y: [{ formatter: v => v === null || v === undefined ? 'ไม่มีข้อมูล' : num(v) + ' ราย' }, { formatter: minutesTip }],
      },
      legend: { position: 'top' },
      noData: { text: 'ไม่มีข้อมูล' },
    });
  }

  // คำอธิบายสูตรของแต่ละจุดบริการ (จัดกลุ่มตามชั่วโมงที่ขึ้นบัตรเหมือนกันทุกจุด)
  const STEP_DESC = {
    total: 'เวลารวม = ขึ้นบัตร → รับยา (ถ้าไม่มียานับถึงแพทย์ตรวจ)',
    wait_screen: 'รอซักประวัติ = ขึ้นบัตร → เริ่มซักประวัติ',
    screen: 'ซักประวัติ = เริ่มซักประวัติ → ซักประวัติเสร็จ',
    wait_doctor: 'รอแพทย์ตรวจ = ซักประวัติเสร็จ → แพทย์เริ่มตรวจ (หากผล Lab ออกระหว่างซักประวัติ นับจากผล Lab ออก)',
    doctor: 'ตรวจรักษา = แพทย์เริ่มตรวจ → ตรวจเสร็จ',
    rx: 'รอรับยา = แพทย์ตรวจเสร็จ → รับยา',
    lab: 'รอผล Lab = สั่งตรวจ → รายงานผล (เฉพาะรายที่สั่ง Lab)',
    xray: 'รอ X-ray = สั่งตรวจ → ถ่าย/รายงานผล (เฉพาะรายที่สั่ง X-ray)',
  };

  // สรุปสั้น 1 บรรทัดเหนือกราฟรายชั่วโมง ให้ผู้บริหารอ่านเข้าใจทันที
  function renderHourSummary(byHour, periodCount, step) {
    const formulaEl = $id('wtHourFormula');
    if (formulaEl) {
      formulaEl.textContent = (STEP_DESC[step.key] || step.label) + ' · จัดกลุ่มตามชั่วโมงที่คนไข้ขึ้นบัตร เพื่อดูว่ามาช่วงเวลาไหนรอนานแค่ไหน';
    }
    const el = $id('wtHourSummary');
    if (!el) return;
    const hours = hoursShown();
    const parts = [];
    let peakV = -1, peakVIdx = -1, peakM = -1, peakMIdx = -1;
    byHour.forEach((t, i) => {
      if (t.visit_total > peakV) { peakV = t.visit_total; peakVIdx = i; }
      const m = avg(t, step.key);
      if (m !== null && m > peakM) { peakM = m; peakMIdx = i; }
    });
    const range = h => `${String(h).padStart(2, '0')}:00–${String(h).padStart(2, '0')}:59 น.`;
    if (peakV > 0) {
      const perUnit = periodCount > 1 ? ` · เฉลี่ย ~${num(Math.round(peakV / periodCount))} ราย/${data.history.unit === 'month' ? 'เดือน' : 'วัน'}` : '';
      parts.push(`คนมาขึ้นบัตรเยอะสุด <b>${range(hours[peakVIdx])}</b> (${num(peakV)} ราย${perUnit})`);
    }
    if (peakMIdx >= 0) {
      const earlyNote = hours[peakMIdx] < 8 && (step.key === 'total' || step.key === 'wait_screen') ? ' — รวมเวลารอก่อนเปิดตรวจ' : '';
      parts.push(`${step.label}นานสุด <b>${range(hours[peakMIdx])}</b> (${fmt(peakM)} นาที${earlyNote})`);
    }
    el.innerHTML = parts.join(' &nbsp;·&nbsp; ');
  }

  // ตารางไล่สี: แถว = วัน (เลือกเดือน) หรือเดือน (เลือกปีงบ), คอลัมน์ = ชั่วโมง
  let heatMeta = [];
  function renderHeat(rows) {
    const unit = data.history.unit === 'month' ? 'เดือน' : 'วันที่';
    const periods = [...new Set(rows.map(r => r.period))].sort();
    const step = stepOf('wtHistStep');
    const hours = hoursShown();
    const hourRange = h => `${String(h).padStart(2, '0')}:00–${String(h).padStart(2, '0')}:59 น.`;
    const value = t => avg(t, step.key);
    const show = v => v === null ? '–' : `${fmt(v)} น.`;
    const body = periods.map(p => {
      const own = rows.filter(r => r.period === p);
      return { label: periodLabel(p), cells: hourTotals(own), sum: total(own) };
    });
    const max = Math.max(0, ...body.flatMap(r => r.cells.map(t => value(t) ?? 0)));

    heatMeta = [];
    const register = (label, t) => {
      const idx = heatMeta.length;
      heatMeta.push({ label, t, step });
      return idx;
    };
    const inner = t => {
      const v = value(t);
      if (v === null && !t.visit_total) return '·';
      return `${show(v)}${t.visit_total ? `<span class="wt-heat-sub">${num(t.visit_total)} ราย</span>` : ''}`;
    };
    const sumCell = (label, t, css = '') => {
      const hi = t.visit_total ? ` data-hi="${register(label, t)}"` : '';
      return `<td${css}${hi}>${inner(t)}</td>`;
    };
    const cell = (rowLabel, h, t) => {
      const v = value(t);
      const shade = v === null || !max ? '' : ` style="background: rgba(234, 88, 12, ${(0.06 + 0.5 * v / max).toFixed(2)})"`;
      const hi = t.visit_total ? ` data-hi="${register(`${rowLabel} · ขึ้นบัตร ${hourRange(h)}`, t)}"` : '';
      return `<td${shade}${hi}>${inner(t)}</td>`;
    };

    const heading = step.label + 'เฉลี่ย (นาที) และจำนวนราย';
    const colSumLabel = data.history.unit === 'month' ? 'เฉลี่ยทั้งเดือน' : 'เฉลี่ยทั้งวัน';
    const wholePeriod = data.history.unit === 'month' ? 'ทั้งเดือน' : 'ทั้งวัน';
    $id('wtHeatTitle').textContent = `${heading} ราย${data.history.unit === 'month' ? 'เดือน' : 'วัน'} แยกตามชั่วโมง`;
    $id('wtHeatTable').innerHTML = `<thead>
        <tr><th class="th-grey align-middle" rowspan="2">${unit}</th><th class="th-grey" colspan="${hours.length}">${heading} ตามชั่วโมงที่ขึ้นบัตร</th><th class="th-blue align-middle" rowspan="2">${colSumLabel}</th></tr>
        <tr>${hourLabels().map(h => `<th class="th-grey">${h}</th>`).join('')}</tr>
      </thead><tbody>`
      + (periods.length
        ? body.map(r => `<tr><td>${r.label}</td>${r.cells.map((t, i) => cell(r.label, hours[i], t)).join('')}${sumCell(`${r.label} · ${wholePeriod}`, r.sum, ' class="fw-bold"')}</tr>`).join('')
          + `<tr class="tr-total"><td>เฉลี่ยทั้งช่วง</td>${hourTotals(rows).map((t, i) => sumCell(`ทั้งช่วง · ขึ้นบัตร ${hourRange(hours[i])}`, t)).join('')}${sumCell('รวมทั้งช่วงที่เลือก', total(rows))}</tr>`
        : `<tr><td colspan="${hours.length + 2}" class="text-secondary">ไม่มีข้อมูล</td></tr>`)
      + '</tbody>';
  }

  // Tooltip เด้งทันทีเมื่อชี้ช่องในตารางรายชั่วโมง แสดงวัน/ชั่วโมง จำนวนราย และเวลาทุกจุดรอ
  (function bindHeatTip() {
    const tbl = $id('wtHeatTable');
    const tipEl = $id('wtHeatTip');
    if (!tbl || !tipEl) return;
    document.body.appendChild(tipEl); // ย้ายออกนอก .glass ไม่ให้ถูก backdrop-filter/overflow ตัดขอบ
    const breakdown = [
      ['wait_screen', 'รอซักประวัติ'],
      ['wait_doctor', 'รอแพทย์ตรวจ'],
      ['rx', 'รอรับยา'],
      ['lab', 'รอผล Lab'],
      ['xray', 'รอ X-ray'],
    ];
    let activeIdx = null;
    const position = e => {
      const pad = 14;
      const w = tipEl.offsetWidth || 240;
      const h = tipEl.offsetHeight || 140;
      let x = e.clientX + pad;
      let y = e.clientY + pad;
      if (x + w > window.innerWidth - 8) x = e.clientX - w - pad;
      if (y + h > window.innerHeight - 8) y = e.clientY - h - pad;
      tipEl.style.left = Math.max(8, x) + 'px';
      tipEl.style.top = Math.max(8, y) + 'px';
    };
    const renderTip = idx => {
      const m = heatMeta[idx];
      if (!m) return false;
      const { label, t, step } = m;
      const mainAvg = avg(t, step.key);
      const subRows = breakdown
        .filter(([k]) => k !== step.key && avg(t, k) !== null)
        .map(([k, name]) => `<div class="ht-row"><span class="ht-muted">${name}</span><span>${fmt(avg(t, k))} น. <span class="ht-muted">(${num(t[k + '_cnt'])})</span></span></div>`)
        .join('');
      tipEl.innerHTML = `<div class="ht-head">${escapeHtml(label)}</div>`
        + `<div class="ht-row"><span>ผู้รับบริการ</span><b>${num(t.visit_total)} ราย</b></div>`
        + `<div class="ht-row"><span>${escapeHtml(step.label)}เฉลี่ย</span><b>${minutesTip(mainAvg)}</b></div>`
        + `<div class="ht-muted">คิดเวลาเฉลี่ยจาก ${num(t[step.key + '_cnt'])} ${unitOf(step.key)}</div>`
        + (subRows ? `<div class="ht-sep"></div>${subRows}` : '');
      return true;
    };
    let pinnedTd = null;
    const hideTip = () => {
      tipEl.style.display = 'none';
      activeIdx = null;
      if (pinnedTd) { pinnedTd.classList.remove('wt-heat-active'); pinnedTd = null; }
    };
    const showAt = (td, clientX, clientY) => {
      const idx = Number(td.dataset.hi);
      if (idx !== activeIdx) {
        if (!renderTip(idx)) { hideTip(); return; }
        activeIdx = idx;
      }
      tipEl.style.display = 'block';
      position({ clientX, clientY });
    };
    tbl.addEventListener('mousemove', e => {
      if (pinnedTd) return;
      const td = e.target.closest('td[data-hi]');
      if (!td) { hideTip(); return; }
      showAt(td, e.clientX, e.clientY);
    });
    tbl.addEventListener('mouseleave', () => { if (!pinnedTd) hideTip(); });
    // รองรับการแตะดูรายละเอียดบนมือถือ / iPad
    tbl.addEventListener('click', e => {
      const td = e.target.closest('td[data-hi]');
      if (!td) { hideTip(); return; }
      if (pinnedTd === td) { hideTip(); return; }
      if (pinnedTd) pinnedTd.classList.remove('wt-heat-active');
      pinnedTd = td;
      td.classList.add('wt-heat-active');
      const r = td.getBoundingClientRect();
      showAt(td, r.left + r.width / 2, r.bottom);
    });
    document.addEventListener('click', e => {
      if (pinnedTd && !tbl.contains(e.target)) hideTip();
    });
    tbl.closest('.table-responsive')?.addEventListener('scroll', () => { if (pinnedTd) hideTip(); }, { passive: true });
    window.addEventListener('scroll', () => { if (pinnedTd) hideTip(); }, { passive: true });
  })();

  function renderTable(periods, byPeriod, all, title) {
    if (table) {
      table.destroy();
      table = null;
    }
    $id('wtExport').innerHTML = '';
    $id('wtPeriodHead').textContent = data.history.unit === 'month' ? 'เดือน' : 'วันที่';

    const cells = t => `<td class="text-end">${num(t.visit_total)}</td>`
      + COLUMNS.map(k => `<td class="text-end" title="${num(t[k + '_cnt'])} ${unitOf(k)}">${fmt(avg(t, k))}</td>`).join('') + overCell(t);
    // แถวรวมอยู่ใน tbody เช่นเดียวกับตารางของแท็บข้อมูลบริการ เพื่อให้ติดไปใน Excel
    $id('wtTable').querySelector('tbody').innerHTML = periods.length
      ? periods.map((p, i) => `<tr><td class="text-center">${periodLabel(p)}</td>${cells(byPeriod[i])}</tr>`).join('')
        + `<tr class="tr-total"><td class="text-center">รวม</td>${cells(all)}</tr>`
      : '';

    table = jQuery('#wtTable').DataTable({
      dom: 'rt',
      ordering: false,
      paging: false,
      info: false,
      autoWidth: false,
      language: { emptyTable: 'ไม่มีข้อมูล' },
      buttons: [{ extend: 'excelHtml5', text: '<i class="bi bi-file-earmark-excel"></i> Excel', className: 'btn btn-success btn-sm rounded-pill px-3', title }],
    });
    table.buttons().container().appendTo('#wtExport');
  }

  // สีประจำรายการ ไม่เปลี่ยนตามการติ๊กเลือก
  const TREND_COLORS = { total: '#10b981', wait_screen: '#ec4899', screen: '#f43f5e', wait_doctor: '#2563eb', doctor: '#14b8a6', rx: '#d97706', lab: '#8b5cf6', xray: '#0ea5e9' };

  function renderTrend(periods, byPeriod) {
    const keys = [...root.querySelectorAll('input[name="wtTrend"]:checked')].map(el => el.value);
    const series = periods.length ? keys.map(k => ({ name: LABELS[k], data: byPeriod.map(t => round(avg(t, k))) })) : [];
    lineChart('wtChartTrend', periods.map(periodLabel), series, keys.map(k => TREND_COLORS[k]));
  }

  function renderHospital() {
    const pill = selected();
    const code = pill.dataset.code;
    const version = data.hospitals.find(h => h.hospcode === code)?.version;
    const yearName = $id('wtYear').selectedOptions[0].textContent.trim();
    const monthName = $id('wtMonth').value ? ' เดือน' + $id('wtMonth').selectedOptions[0].textContent.trim() : '';
    const activeRoom = (selectedRoom && selectedRoom.hospcode === code && dept() === 'OPD' && byClinic()) ? selectedRoom : null;
    const scopeLabel = activeRoom ? `${deptLabel()} • ${activeRoom.depname}` : deptLabel();
    const title = `[${code}] ข้อมูลระยะเวลารอคอย ${scopeLabel} โรงพยาบาล${pill.dataset.name} ${yearName}${monthName}${dayLabel()}`;

    $id('wtPanel').style.setProperty('--hosp', pill.dataset.color);
    $id('wtTitle').textContent = title + (version ? ` [${version.toUpperCase()}]` : '');
    $id('wtHourTitle').textContent = `[${code}] ระยะเวลารอคอย ${scopeLabel} รายชั่วโมง โรงพยาบาล${pill.dataset.name} ${yearName}${monthName}${dayLabel()}`;
    $id('wtHospUpdate').textContent = 'Update ' + dateTime(data.updated[code]);

    const match = r => r.hospcode === code && r.dept_type === dept();
    const clinicRowsAll = data.history.rows.filter(match);
    const rows = activeRoom ? activeRoom.rows : clinicRowsAll;
    const periods = [...new Set(rows.map(r => r.period))].sort();
    const byPeriod = periods.map(p => total(rows.filter(r => r.period === p)));
    renderTrend(periods, byPeriod);
    renderTable(periods, byPeriod, total(rows), title);

    const hourRows = activeRoom ? activeRoom.hours : data.history.hours.filter(match);
    const byHour = hourTotals(hourRows);
    const histStep = stepOf('wtHistStep');
    const visitLabel = $id('wtMonth').value ? 'จำนวนคนที่มา (รวมทั้งเดือน)' : 'จำนวนคนที่มา (รวมทั้งปีงบ)';
    renderHourSummary(byHour, periods.length, histStep);
    hourChart('wtChartHour', byHour, 320, histStep, visitLabel);
    renderHeat(hourRows);

    if (!byClinic()) return;
    clinicTabs(code);
    const reason = emptyReason(code);
    $id('wtRoomReset')?.classList.toggle('d-none', !activeRoom);
    $id('wtRoomsTitle').textContent = `เวลาเฉลี่ยรายจุดบริการ แยกห้องตรวจ ${clinic ? clinicName(clinic) + ' ' : ''}รพ.${pill.dataset.name}${activeRoom ? ` (กำลังแสดง: ${activeRoom.depname})` : ' (คลิกชื่อห้องตรวจเพื่อแยกดู)'}${reason ? ` (${reason})` : ''}`;
    renderRooms('wtRoomsTable', data.history.rooms.filter(r => r.hospcode === code), clinic,
      compareRow(null, clinic ? 'รวม ' + escapeHtml(clinicName(clinic)) : 'รวมทุกคลินิก', '', total(clinicRowsAll)),
      { clickable: true, activeDepcode: activeRoom ? activeRoom.depcode : '' });
  }

  // ---------- Modal ของวันนี้ ----------
  const modalEl = $id('wtTodayModal');
  let focusStep = 'total';
  let focusCode = ''; // ว่าง = ทั้งจังหวัด

  function renderTodayTable() {
    const rows = data.today.rows.filter(r => r.dept_type === dept());

    $id('wtTodayTable').querySelector('tbody').innerHTML = pills.map(p => {
      const reason = emptyReason(p.dataset.code, todayClinic);
      return compareRow(p.dataset.code, hospitalName(p), reason || 'อัปเดต: ' + dateTime(data.updated[p.dataset.code]), total(rows.filter(r => r.hospcode === p.dataset.code)), focusStep, !!reason);
    }).join('') + compareRow('', 'ทั้งจังหวัด', '', total(rows), focusStep);

    $id('wtTodayTable').querySelector(`tr[data-code="${focusCode}"]`)?.classList.add('table-primary');
    $id('wtTodayTable').querySelectorAll('th[data-col]').forEach(th => th.classList.toggle('bg-warning-subtle', th.dataset.col === focusStep));

    const picked = pills.find(p => p.dataset.code === focusCode);
    $id('wtTodayRooms').classList.toggle('d-none', !byClinic() || !picked);
    if (byClinic() && picked) {
      $id('wtTodayRoomsTitle').textContent = `รายห้องตรวจวันนี้: รพ.${picked.dataset.name}`;
      renderRooms('wtTodayRoomsTable', data.today.rooms.filter(r => r.hospcode === focusCode), todayClinic);
    }
  }

  function renderTodayHours() {
    const pill = pills.find(p => p.dataset.code === focusCode);
    const rows = data.today.hours.filter(r => r.dept_type === dept() && (!focusCode || r.hospcode === focusCode));

    $id('wtTodayHourTitle').textContent = 'แนวโน้มรายชั่วโมงวันนี้: ' + (pill ? 'รพ.' + pill.dataset.name : 'ทั้งจังหวัด');
    hourChart('wtTodayHourChart', hourTotals(rows), 300, stepOf('wtTodayStep'));
  }

  function openToday(step) {
    if (!data) return;
    focusStep = step;
    focusCode = '';
    // การ์ดเวลาให้บริการ: เปิดคอลัมน์ที่ซ่อนไว้ให้เห็นด้วย
    if (EXTRA.includes(step)) showAll(true);
    // การ์ดที่คลิกกำหนดจุดบริการของกราฟรายชั่วโมงด้วย
    root.querySelector(`input[name="wtTodayStep"][value="${step}"]`).checked = true;
    modalEl.querySelector('.wt-dept').textContent = deptLabel(todayClinic);
    renderTodayTable();
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  }

  // วาดกราฟหลัง modal แสดงแล้ว เพื่อให้ได้ความกว้างที่ถูกต้อง
  modalEl.addEventListener('shown.bs.modal', renderTodayHours);
  modalEl.addEventListener('hidden.bs.modal', () => {
    if (!todayClinic) return;
    todayClinic = '';
    data = clinicView(source);
  });

  root.querySelectorAll('[data-open]').forEach(card => {
    card.addEventListener('click', () => openToday(card.dataset.open));
    card.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openToday(card.dataset.open); }
    });
  });

  const pickRow = e => {
    const row = e.target.closest('tr[data-code]');
    if (!row) return;
    e.preventDefault();
    focusCode = row.dataset.code;
    renderTodayTable();
    renderTodayHours();
  };
  $id('wtTodayTable').addEventListener('click', pickRow);
  $id('wtTodayTable').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pickRow(e); });

  function showAll(on) {
    root.classList.toggle('wt-all', on);
    root.querySelectorAll('.wt-toggle').forEach(b => {
      b.textContent = on ? 'ซ่อนคอลัมน์เวลาให้บริการ' : 'ดูทุกคอลัมน์';
      b.setAttribute('aria-pressed', on);
    });
  }
  root.querySelectorAll('.wt-toggle').forEach(b => b.addEventListener('click', () => showAll(!root.classList.contains('wt-all'))));

  // ---------- ส่งออกตารางเป็นไฟล์ Excel (.xlsx) ด้วย JSZip ----------
  async function exportTableToExcel(tableEl, title) {
    if (!tableEl || typeof JSZip === 'undefined') return;
    const trList = [...tableEl.querySelectorAll('thead tr, tbody tr, tfoot tr')];
    if (!trList.length) return;

    const xmlEsc = s => String(s ?? '')
      .replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g, '')
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&apos;');

    const colName = n => {
      let s = '';
      for (let x = n + 1; x > 0; x = Math.floor((x - 1) / 26)) s = String.fromCharCode(65 + ((x - 1) % 26)) + s;
      return s;
    };

    // ดึงข้อความในช่องโดยเว้นวรรคระหว่างบรรทัด/บล็อก และวงเล็บจำนวนรายในตาราง Heatmap
    const cellText = td => {
      const parts = [];
      const walk = node => {
        if (node.nodeType === 3) {
          parts.push(node.nodeValue);
        } else if (node.nodeType === 1) {
          const tag = node.tagName;
          if (tag === 'BR') { parts.push(' '); return; }
          if (node.classList.contains('wt-heat-sub')) {
            const sub = node.textContent.trim();
            if (sub) parts.push(` (${sub})`);
            return;
          }
          if (tag === 'DIV' || tag === 'P' || tag === 'SMALL') parts.push(' ');
          node.childNodes.forEach(walk);
        }
      };
      td.childNodes.forEach(walk);
      return parts.join('').replace(/\s+/g, ' ').trim();
    };

    const grid = [];
    const rowTypes = [];
    const occupied = new Set();
    const merges = [];
    let maxCols = 0;

    trList.forEach((tr, r) => {
      const inHead = Boolean(tr.closest('thead'));
      const isTotal = tr.classList.contains('table-light') || tr.classList.contains('tr-total');
      rowTypes.push(inHead ? 'head' : isTotal ? 'total' : 'body');
      grid[r] = grid[r] || [];
      let c = 0;
      [...tr.children].forEach(cell => {
        while (occupied.has(`${r},${c}`)) c++;
        const rs = Math.max(1, parseInt(cell.getAttribute('rowspan') || '1', 10));
        const cs = Math.max(1, parseInt(cell.getAttribute('colspan') || '1', 10));
        grid[r][c] = cellText(cell);
        for (let dr = 0; dr < rs; dr++) {
          for (let dc = 0; dc < cs; dc++) {
            occupied.add(`${r + dr},${c + dc}`);
            if (dr || dc) {
              grid[r + dr] = grid[r + dr] || [];
              grid[r + dr][c + dc] = '';
            }
          }
        }
        if (rs > 1 || cs > 1) merges.push({ r1: r + 1, c1: c, r2: r + rs, c2: c + cs - 1 });
        c += cs;
        if (c > maxCols) maxCols = c;
      });
    });

    if (!maxCols) return;
    const cleanTitle = (title || 'export').replace(/\s+/g, ' ').trim();
    const colWidths = Array(maxCols).fill(12);
    grid.forEach((row, r) => {
      for (let c = 0; c < maxCols; c++) {
        const len = (row?.[c] || '').length;
        if (len + 3 > colWidths[c]) colWidths[c] = Math.min(42, len + 3);
      }
    });

    const rowsXml = [];
    // แถวที่ 1: ชื่อรายงาน
    rowsXml.push(`<row r="1"><c r="A1" t="inlineStr" s="1"><is><t>${xmlEsc(cleanTitle)}</t></is></c></row>`);
    if (maxCols > 1) merges.unshift({ r1: 0, c1: 0, r2: 0, c2: maxCols - 1 });

    grid.forEach((row, r) => {
      const excelRow = r + 2;
      const type = rowTypes[r];
      const styleId = type === 'head' ? 2 : type === 'total' ? 3 : 4;
      const cellsXml = [];
      for (let c = 0; c < maxCols; c++) {
        const ref = colName(c) + excelRow;
        const val = row?.[c] ?? '';
        if (type !== 'head' && c > 0 && /^-?\d{1,3}(,\d{3})*(\.\d+)?$/.test(val)) {
          cellsXml.push(`<c r="${ref}" s="${styleId}"><v>${val.replace(/,/g, '')}</v></c>`);
        } else {
          cellsXml.push(`<c r="${ref}" t="inlineStr" s="${styleId}"><is><t>${xmlEsc(val)}</t></is></c>`);
        }
      }
      rowsXml.push(`<row r="${excelRow}">${cellsXml.join('')}</row>`);
    });

    const colsXml = `<cols>${colWidths.map((w, i) => `<col min="${i + 1}" max="${i + 1}" width="${w}" customWidth="1"/>`).join('')}</cols>`;
    const mergeXml = merges.length
      ? `<mergeCells count="${merges.length}">${merges.map(m => `<mergeCell ref="${colName(m.c1)}${m.r1 + 1}:${colName(m.c2)}${m.r2 + 1}"/>`).join('')}</mergeCells>`
      : '';

    const xmlDecl = '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?' + '>';
    const sheetXml = `${xmlDecl}
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  ${colsXml}
  <sheetData>${rowsXml.join('')}</sheetData>
  ${mergeXml}
</worksheet>`;

    const stylesXml = `${xmlDecl}
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="3">
    <font><sz val="11"/><name val="TH Sarabun New"/></font>
    <font><b/><sz val="11"/><name val="TH Sarabun New"/></font>
    <font><b/><sz val="13"/><name val="TH Sarabun New"/></font>
  </fonts>
  <fills count="4">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFD9E8FB"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFE3EEFC"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFCBD5E1"/></left>
      <right style="thin"><color rgb="FFCBD5E1"/></right>
      <top style="thin"><color rgb="FFCBD5E1"/></top>
      <bottom style="thin"><color rgb="FFCBD5E1"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="5">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>
  </cellXfs>
</styleSheet>`;

    const zip = new JSZip();
    zip.file('[Content_Types].xml', `${xmlDecl}
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>`);
    zip.file('_rels/.rels', `${xmlDecl}
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>`);
    zip.file('xl/_rels/workbook.xml.rels', `${xmlDecl}
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>`);
    zip.file('xl/workbook.xml', `${xmlDecl}
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>
</workbook>`);
    zip.file('xl/styles.xml', stylesXml);
    zip.file('xl/worksheets/sheet1.xml', sheetXml);

    const blob = await zip.generateAsync({ type: 'blob', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const fileName = (cleanTitle.replace(/[\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 120) || 'export') + '.xlsx';
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = fileName;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  root.querySelectorAll('.wt-excel').forEach(btn => btn.addEventListener('click', () => {
    const tbl = $id(btn.dataset.excelTable);
    const titleText = $id(btn.dataset.excelTitle)?.textContent?.trim() || 'รายงาน';
    const prefixText = btn.dataset.excelPrefix ? ($id(btn.dataset.excelPrefix)?.textContent?.trim() || '') : '';
    const fullTitle = prefixText ? `${prefixText} - ${titleText}` : titleText;
    exportTableToExcel(tbl, fullTitle);
  }));

  // คลิกแถวในตารางเทียบ รพ. เพื่อเลือก รพ. ด้านล่าง (ถ้าอยู่ใน ER ซิงก์มุมมองและความรุนแรงลงมาด้วย)
  const pickHospital = e => {
    const row = e.target.closest('tr[data-code]');
    if (!row) return;
    e.preventDefault();
    if (dept() === 'ER') {
      const fromTodayKpi = row.closest('#wtTodayErKpiTable') !== null;
      erHospMode = fromTodayKpi ? 'kpi' : erBoxMode;
      erHospFilter = fromTodayKpi ? todayErKpiFilter : erKpiFilter;
      syncErFilterButtons('wtErHospFilter', erHospFilter);
    }
    pills.find(p => p.dataset.code === row.dataset.code)?.click();
    $id('wtPanel').previousElementSibling.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
  $id('wtCompareTable').addEventListener('click', pickHospital);
  $id('wtCompareTable').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pickHospital(e); });
  $id('wtErCompareTable').addEventListener('click', pickHospital);
  $id('wtErCompareTable').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pickHospital(e); });
  $id('wtErKpiTable').addEventListener('click', pickHospital);
  $id('wtErKpiTable').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pickHospital(e); });
  $id('wtTodayErKpiTable').addEventListener('click', pickHospital);
  $id('wtTodayErKpiTable').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pickHospital(e); });

  // ---------- ER แยกตามความรุนแรง ----------
  const ER_ORDER = [1, 2, 3, 4, 5, 0];
  const erModalEl = $id('wtErModal');
  let erLevel = 1;

  // เกณฑ์เวลา ER และช่วง 20-70-30 (ฐานของ % นับเฉพาะวันที่ agent รุ่นใหม่ส่งมา)
  const ER_TARGET = 80;
  let erKpiFilter = 'all';
  const ER_KPI_KEYS = ['triage_ok_cnt', 'triage_ok_base', 'doctor_ok_cnt', 'doctor_ok_base', 'stay_ok_cnt', 'stay_ok_base',
    'p20_cnt', 'p70_cnt', 'p30_cnt', 'p203_cnt', 'p20_sum', 'p70_sum', 'p30_sum', 'p120_sum',
    'p20_ok_cnt', 'p70_ok_cnt', 'p30_ok_cnt', 'p120_ok_cnt'];

  function erTotal(rows) {
    const t = { visit_total: 0, stay_max: 0 };
    ER_COLUMNS.forEach(k => { t[k + '_sum'] = 0; t[k + '_cnt'] = 0; });
    ER_KPI_KEYS.forEach(k => { t[k] = 0; });
    rows.forEach(r => {
      ER_KPI_KEYS.forEach(k => { t[k] += Number(r[k] || 0); });
      t.visit_total += Number(r.visit_total || 0);
      t.stay_max = Math.max(t.stay_max, Number(r.stay_max || 0));
      ER_COLUMNS.forEach(k => { t[k + '_sum'] += Number(r[k + '_sum'] || 0); t[k + '_cnt'] += Number(r[k + '_cnt'] || 0); });
    });
    return t;
  }
  const erRows = (list, level, code = '') => (list || []).filter(r => Number(r.er_level) === level && (!code || r.hospcode === code));

  // การ์ด: จำนวนราย และเวลาอยู่ ER เฉลี่ย (ทั้งจังหวัด วันนี้)
  function renderErCards() {
    root.classList.toggle('wt-er-mode', dept() === 'ER');
    if (dept() !== 'ER') return;
    ER_ORDER.forEach(level => {
      const t = erTotal(erRows(data.today.er_levels, level));
      const stay = avg(t, 'stay');
      root.querySelector(`[data-er-visits="${level}"]`).textContent = num(t.visit_total);
      root.querySelector(`[data-er-stay="${level}"]`).innerHTML = stay === null ? '–' : duration(stay);
      // ยังอยู่ใน ER หรือไม่มีทั้งเวลาออกและเวลาตรวจเสร็จ จะไม่ถูกนำมาเฉลี่ย
      root.querySelector(`[data-er-note="${level}"]`).textContent = t.visit_total && t.stay_cnt < t.visit_total
        ? `อยู่ ER เฉลี่ย (จาก ${num(t.stay_cnt)} ราย)` : 'อยู่ ER เฉลี่ย';
    });
  }

  function renderErModal() {
    const rows = data.today.er_levels;
    const cells = t => `<td class="text-end">${num(t.visit_total)}</td>`
      + ER_COLUMNS.map(k => {
        const css = ['text-end', k === 'stay' ? 'fw-bold' : '', k === 'wait_doctor' || k === 'doctor' ? 'wt-er-extra text-secondary' : ''].filter(Boolean).join(' ');
        return `<td class="${css}" title="${num(t[k + '_cnt'])} ราย">${fmt(avg(t, k))}</td>`;
      }).join('')
      + `<td class="text-end">${t.stay_cnt ? fmt(t.stay_max) : '–'}</td>`;

    $id('wtErModalTitle').textContent = `${ER_LEVELS[erLevel]} · เวลาเฉลี่ยวันนี้ ราย รพ. (นาที)`;
    $id('wtErTable').querySelector('tbody').innerHTML = pills.map(p =>
      `<tr><td><span class="fw-semibold text-dark">${hospitalName(p)}</span><br><small class="text-muted">อัปเดต: ${dateTime(data.updated[p.dataset.code])}</small></td>${cells(erTotal(erRows(rows, erLevel, p.dataset.code)))}</tr>`
    ).join('') + `<tr class="table-light"><td class="fw-bold">ทั้งจังหวัด</td>${cells(erTotal(erRows(rows, erLevel)))}</tr>`;
  }

  function openEr(level) {
    if (!data) return;
    erLevel = Number(level);
    renderErModal();
    bootstrap.Modal.getOrCreateInstance(erModalEl).show();
  }
  root.querySelectorAll('[data-open-er]').forEach(card => {
    card.addEventListener('click', () => openEr(card.dataset.openEr));
    card.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openEr(card.dataset.openEr); }
    });
  });
  $id('wtErToggle').addEventListener('click', () => {
    const on = !erModalEl.classList.contains('wt-all');
    erModalEl.classList.toggle('wt-all', on);
    $id('wtErToggle').textContent = on ? 'ซ่อนคอลัมน์ที่เชื่อถือน้อย' : 'ดูทุกคอลัมน์';
    $id('wtErToggle').setAttribute('aria-pressed', on);
  });

  // ส่วนบนของโหมด ER: ผู้ป่วยทั้งหมด / อยู่ ER เฉลี่ย (+ เกิน 2 ชม.) / นานสุด ของวันนี้ทั้งจังหวัด
  function renderErTop() {
    const t = erTotal(data.today.er_levels || []);
    root.querySelector('[data-er-top="visits"]').textContent = num(t.visit_total);
    root.querySelector('[data-er-top="stay"]').innerHTML = duration(avg(t, 'stay'));
    root.querySelector('[data-er-top="max"]').innerHTML = t.stay_cnt ? duration(t.stay_max) : '–';
    const overEl = root.querySelector('[data-er-top="over2h"]');
    if (overEl) {
      if (t.stay_ok_base > 0) {
        const over = Math.max(0, t.stay_ok_base - t.stay_ok_cnt);
        overEl.className = `small fw-semibold ${over > 0 ? 'text-danger' : 'text-success'}`;
        overEl.textContent = `เกิน 2 ชม. ${num(over)} ราย`;
      } else {
        overEl.textContent = '';
      }
    }
  }

  // ค่าเฉลี่ยเวลาอยู่ ER รายระดับ + ทุกระดับ ของรายการที่ส่งมา (ใช้ทั้งตารางเทียบ รพ. และตารางรายเดือน)
  const erStayCells = list => {
    const all = erTotal(list);
    const cell = (t, css = '') => `<td class="text-end${css}" title="${num(t.stay_cnt)} ราย">${fmt(avg(t, 'stay'))}</td>`;
    return `<td class="text-end">${num(all.visit_total)}</td>`
      + ER_ORDER.map(lv => cell(erTotal(list.filter(r => Number(r.er_level) === lv)))).join('')
      + cell(all, ' fw-bold');
  };

  // ---------- เกณฑ์เวลา ER และช่วง 20-70-30 + สลับมุมมองตาราง (จังหวัดและราย รพ.) ----------
  let erBoxMode = 'severity'; // 'severity' | 'kpi'
  let erHospMode = 'severity'; // 'severity' | 'kpi'
  let erHospFilter = 'all';
  const pctOf = (ok, base) => base > 0 ? 100 * ok / base : null;
  const pctClass = p => p === null ? 'text-muted' : (p >= ER_TARGET ? 'text-success' : 'text-danger');
  const pctText = p => p === null ? '–' : fmt(p) + '%';
  const erFilterLabelOf = f => f === 'all' ? '' : (f === 'critical' ? ' · วิกฤต (1–2)' : ' · ' + ER_LEVELS[f]);
  const erFilterLabel = () => erFilterLabelOf(erKpiFilter);
  const erFilterRowsBy = (rows, f) => {
    if (f === 'all') return rows;
    if (f === 'critical') return rows.filter(r => Number(r.er_level) === 1 || Number(r.er_level) === 2);
    return rows.filter(r => Number(r.er_level) === Number(f));
  };
  const erFilterRows = rows => erFilterRowsBy(rows, erKpiFilter);
  const okOverLine = (ok, base) => {
    if (base <= 0) return '<span class="text-muted">รอข้อมูล</span>';
    const over = Math.max(0, base - ok);
    return `ตาม <span class="text-success fw-semibold">${num(ok)}</span> · เกิน <span class="${over > 0 ? 'text-danger fw-bold' : 'text-secondary'}">${num(over)}</span>`;
  };
  const metricCell = (ok, sum, base, css = '', fallbackMean = null, fallbackCnt = 0) => {
    if (base <= 0) {
      if (fallbackMean !== null && fallbackCnt > 0) {
        return `<td class="text-end text-secondary ${css}" title="เฉลี่ย ${fmt(fallbackMean)} นาที (${num(fallbackCnt)} ราย) · รออัปเดต agent เพื่อนับ ตาม/เกิน">`
          + `<div>${fmt(fallbackMean)} น.</div>`
          + `<div class="text-muted" style="font-size:.7rem;">รออัปเดต agent</div></td>`;
      }
      return `<td class="text-end text-muted ${css}">–</td>`;
    }
    const over = Math.max(0, base - ok);
    const p = pctOf(ok, base);
    const mean = sum / base;
    const tip = `ทันเกณฑ์ ${fmt(p)}% · เฉลี่ย ${fmt(mean)} นาที · ตาม ${num(ok)} เกิน ${num(over)} (จาก ${num(base)} ราย)`;
    return `<td class="text-end ${css}" title="${tip}">`
      + `<div><span class="fw-bold ${pctClass(p)}">${pctText(p)}</span> <span class="text-secondary small">· ${fmt(mean)} น.</span></div>`
      + `<div class="small text-secondary" style="font-size:.75rem;">ตาม ${num(ok)} · <span class="${over > 0 ? 'text-danger fw-semibold' : ''}">เกิน ${num(over)}</span></div>`
      + `</td>`;
  };

  function erKpiCells(list) {
    const t = erTotal(list);
    const triAvg = avg(t, 'triage');
    const docAvg = avg(t, 'wait_doctor');
    const stayAvg = avg(t, 'stay');
    const triMeanSum = triAvg !== null ? triAvg * t.triage_ok_base : 0;
    const docMeanSum = docAvg !== null ? docAvg * t.doctor_ok_base : 0;
    return `<td class="text-end">${num(t.visit_total)}</td>`
      + metricCell(t.triage_ok_cnt, triMeanSum, t.triage_ok_base, 'border-start', triAvg, t.triage_cnt)
      + metricCell(t.doctor_ok_cnt, docMeanSum, t.doctor_ok_base, '', docAvg, t.wait_doctor_cnt)
      + metricCell(t.p20_ok_cnt, t.p20_sum, t.p20_cnt, 'border-start', docAvg, t.wait_doctor_cnt)
      + metricCell(t.p70_ok_cnt, t.p70_sum, t.p70_cnt)
      + metricCell(t.p30_ok_cnt, t.p30_sum, t.p30_cnt)
      + metricCell(t.stay_ok_cnt, t.p120_sum, t.stay_ok_base, 'border-start', stayAvg, t.stay_cnt);
  }

  function updateErBoxHeader() {
    const yearName = $id('wtYear').selectedOptions[0].textContent.trim();
    const monthName = $id('wtMonth').value ? ' เดือน' + $id('wtMonth').selectedOptions[0].textContent.trim() : '';
    const isKpi = erBoxMode === 'kpi';
    $id('wtErViewKpi').classList.toggle('d-none', !isKpi);
    $id('wtErViewSeverity').classList.toggle('d-none', isKpi);
    $id('wtErBoxTitle').textContent = isKpi
      ? `เกณฑ์เวลา ER และช่วง 20-70-30 ${yearName}${monthName}${dayLabel()}${erFilterLabel()}`
      : `เทียบเวลาอยู่ ER ราย รพ. ${yearName}${monthName}${dayLabel()}`;
    $id('wtErModeSwitch').querySelectorAll('[data-er-mode]').forEach(btn => {
      const active = btn.dataset.erMode === erBoxMode;
      btn.className = `btn ${active ? 'btn-primary' : 'btn-outline-primary'}`;
    });
  }

  $id('wtErModeSwitch').addEventListener('click', e => {
    const btn = e.target.closest('[data-er-mode]');
    if (!btn) return;
    erBoxMode = btn.dataset.erMode;
    if (data) updateErBoxHeader();
  });

  let todayErMode = 'overview'; // 'overview' | 'kpi'
  let todayErKpiFilter = 'all';

  function updateTodayErMode() {
    const isKpi = dept() === 'ER' && todayErMode === 'kpi';
    root.classList.toggle('wt-today-er-kpi', isKpi);
    $id('wtTodayErModeSwitch').querySelectorAll('[data-today-er-mode]').forEach(btn => {
      const active = btn.dataset.todayErMode === todayErMode;
      btn.className = `btn ${active ? 'btn-primary' : 'btn-outline-primary'}`;
    });
  }

  $id('wtTodayErModeSwitch').addEventListener('click', e => {
    const btn = e.target.closest('[data-today-er-mode]');
    if (!btn) return;
    todayErMode = btn.dataset.todayErMode;
    updateTodayErMode();
    if (!data) return;
    if (todayErMode === 'overview') renderToday();
    else renderTodayErKpi();
  });

  function syncErFilterButtons(containerId = 'wtErKpiFilter', current = erKpiFilter) {
    const meta = containerId === 'wtErHospFilter'
      ? ['erHospFilter', 'er-hosp-filter']
      : containerId === 'wtTodayErKpiFilter'
        ? ['todayErFilter', 'today-er-filter']
        : ['erFilter', 'er-filter'];
    const [attr, dataName] = meta;
    $id(containerId).querySelectorAll(`[data-${dataName}]`).forEach(btn => {
      const val = btn.dataset[attr];
      const active = val === current;
      btn.style.backgroundColor = '';
      btn.style.borderColor = '';
      btn.style.color = '';
      if (val === 'all') {
        btn.className = `btn btn-sm rounded-pill px-3 ${active ? 'btn-primary' : 'btn-outline-primary'}`;
      } else if (val === 'critical') {
        btn.className = `btn btn-sm rounded-pill px-3 ${active ? 'btn-danger' : 'btn-outline-danger'}`;
      } else {
        btn.className = 'btn btn-sm rounded-pill px-3 btn-outline-secondary';
        const c = btn.dataset.color;
        if (active) { btn.style.backgroundColor = c; btn.style.borderColor = c; btn.style.color = '#fff'; }
        else { btn.style.borderColor = c; btn.style.color = c; }
      }
    });
  }

  $id('wtTodayErKpiFilter').addEventListener('click', e => {
    const btn = e.target.closest('[data-today-er-filter]');
    if (!btn) return;
    todayErKpiFilter = btn.dataset.todayErFilter;
    syncErFilterButtons('wtTodayErKpiFilter', todayErKpiFilter);
    if (data) renderTodayErKpi();
  });
  $id('wtErKpiFilter').addEventListener('click', e => {
    const btn = e.target.closest('[data-er-filter]');
    if (!btn) return;
    erKpiFilter = btn.dataset.erFilter;
    syncErFilterButtons('wtErKpiFilter', erKpiFilter);
    if (data) renderErKpi();
  });
  $id('wtErHospModeSwitch').addEventListener('click', e => {
    const btn = e.target.closest('[data-er-hosp-mode]');
    if (!btn) return;
    erHospMode = btn.dataset.erHospMode;
    if (data && dept() === 'ER') renderErHospital();
  });
  $id('wtErHospFilter').addEventListener('click', e => {
    const btn = e.target.closest('[data-er-hosp-filter]');
    if (!btn) return;
    erHospFilter = btn.dataset.erHospFilter;
    syncErFilterButtons('wtErHospFilter', erHospFilter);
    if (data && dept() === 'ER') renderErHospital();
  });
  root.querySelectorAll('input[name="wtErKpiTrend"]').forEach(el => el.addEventListener('change', () => data && dept() === 'ER' && renderErHospital()));
  syncErFilterButtons('wtTodayErKpiFilter', todayErKpiFilter);
  syncErFilterButtons('wtErKpiFilter', erKpiFilter);
  syncErFilterButtons('wtErHospFilter', erHospFilter);

  function renderErKpiCardsHtml(t, filterLabel, suffix = '', scope = 'ทั้งจังหวัด') {
    const cardItem = (label, mean, ok, base) => {
      const p = pctOf(ok, base);
      return `<div class="flex-fill text-center px-1">`
        + `<div class="small text-secondary">${label}</div>`
        + `<div class="fw-bold fs-4 ${pctClass(p)}">${pctText(p)}</div>`
        + `<div class="small text-secondary">${mean === null ? '' : `เฉลี่ย ${fmt(mean)} น.`}</div>`
        + `<div class="small text-secondary">${okOverLine(ok, base)}</div>`
        + `</div>`;
    };
    const triMean = t.triage_ok_base > 0 && t.triage_cnt > 0 ? t.triage_sum / t.triage_cnt : null;
    const docMean = t.doctor_ok_base > 0 && t.wait_doctor_cnt > 0 ? t.wait_doctor_sum / t.wait_doctor_cnt : null;
    const leftBox = `<div class="col-12 col-xl-4"><div class="card glass p-3 h-100" style="border-left: 5px solid #2563eb;">`
      + `<div class="d-flex justify-content-between align-items-center mb-2"><h6 class="mb-0 fw-bold text-primary">คัดแยก &amp; พบแพทย์ · ${scope}${suffix}</h6><span class="badge bg-light text-secondary border">เป้า ≥ ${ER_TARGET}%</span></div>`
      + `<div class="d-flex align-items-center">`
      + cardItem('คัดแยก (≤ 4 น.)', triMean, t.triage_ok_cnt, t.triage_ok_base)
      + `<div class="vr mx-1" style="opacity:.15;"></div>`
      + cardItem('พบแพทย์ตามระดับ', docMean, t.doctor_ok_cnt, t.doctor_ok_base)
      + `</div></div></div>`;

    const seg = (label, sum, ok, base) => cardItem(label, base > 0 ? sum / base : null, ok, base);
    const rightBox = `<div class="col-12 col-xl-8"><div class="card glass p-3 h-100" style="border-left: 5px solid #0ea5e9;">`
      + `<div class="d-flex flex-wrap align-items-center justify-content-between mb-2">`
      + `<h6 class="mb-0 fw-bold text-info">ช่วง 20-70-30 = 120 นาที${suffix}</h6>`
      + `<span class="small text-secondary">ผู้ป่วยทั้งหมด ${num(t.visit_total)} ราย${filterLabel}</span></div>`
      + `<div class="d-flex align-items-center">`
      + seg('รอแพทย์ (≤ 20 น.)', t.p20_sum, t.p20_ok_cnt, t.p20_cnt)
      + '<div class="fs-5 text-secondary">+</div>'
      + seg('วินิจฉัย (≤ 70 น.)', t.p70_sum, t.p70_ok_cnt, t.p70_cnt)
      + '<div class="fs-5 text-secondary">+</div>'
      + seg('ย้าย/กลับ (≤ 30 น.)', t.p30_sum, t.p30_ok_cnt, t.p30_cnt)
      + '<div class="fs-5 text-secondary">=</div>'
      + seg('อยู่ ER (≤ 120 น.)', t.p120_sum, t.stay_ok_cnt, t.stay_ok_base)
      + '</div></div></div>';

    return leftBox + rightBox;
  }

  function renderTodayErKpi() {
    const rows = erFilterRowsBy(data.today.er_levels || [], todayErKpiFilter);
    const t = erTotal(rows);
    const fLabel = erFilterLabelOf(todayErKpiFilter);
    const todayStr = data.today.date ? ` (${thaiDate(data.today.date)})` : '';
    $id('wtTodayErTargetText').textContent = ER_TARGET;
    $id('wtTodayErKpiTitle').textContent = `เกณฑ์เวลา ER และช่วง 20-70-30 วันนี้${todayStr}${fLabel}`;
    $id('wtTodayErKpiCards').innerHTML = renderErKpiCardsHtml(t, fLabel, ' · วันนี้');
    $id('wtTodayErKpiTable').querySelector('tbody').innerHTML = pills.map(p =>
      `<tr data-code="${p.dataset.code}" tabindex="0"><td><span class="fw-semibold text-dark">${hospitalName(p)}</span><br><small class="text-muted">อัปเดต: ${dateTime(data.updated[p.dataset.code])}</small></td>${erKpiCells(rows.filter(r => r.hospcode === p.dataset.code))}</tr>`
    ).join('') + `<tr class="table-light fw-bold"><td>ทั้งจังหวัด</td>${erKpiCells(rows)}</tr>`;
  }

  function renderErKpi() {
    const rows = erFilterRows(data.history.er_levels || []);
    const t = erTotal(rows);
    $id('wtErTargetText').textContent = ER_TARGET;
    updateErBoxHeader();
    $id('wtErKpiCards').innerHTML = renderErKpiCardsHtml(t, erFilterLabel());
    $id('wtErKpiTable').querySelector('tbody').innerHTML = pills.map(p =>
      `<tr data-code="${p.dataset.code}" tabindex="0"><td><span class="fw-semibold text-dark">${hospitalName(p)}</span></td>${erKpiCells(rows.filter(r => r.hospcode === p.dataset.code))}</tr>`
    ).join('') + `<tr class="table-light fw-bold"><td>ทั้งจังหวัด</td>${erKpiCells(rows)}</tr>`;
  }

  function renderErSevCardsHtml(rows, scope = 'ทั้งจังหวัด') {
    const all = erTotal(rows);
    const crit = erTotal(rows.filter(r => Number(r.er_level) === 1 || Number(r.er_level) === 2));
    const critPct = all.visit_total > 0 ? 100 * crit.visit_total / all.visit_total : null;
    const over2h = all.stay_ok_base > 0 ? Math.max(0, all.stay_ok_base - all.stay_ok_cnt) : null;
    const over2hPct = all.stay_ok_base > 0 ? 100 * over2h / all.stay_ok_base : null;
    const stayMean = avg(all, 'stay');

    const leftBox = `<div class="col-12 col-xl-4"><div class="card glass p-3 h-100" style="border-left: 5px solid #dc2626;">`
      + `<div class="d-flex justify-content-between align-items-center mb-2 gap-1">`
      + `<h6 class="mb-0 fw-bold text-danger">ภาพรวม ER · ${scope}</h6>`
      + `<span class="badge bg-light text-secondary border">${critPct !== null ? `วิกฤต 1–2: ${num(crit.visit_total)} (${fmt(critPct)}%)` : 'ทุกระดับ'}</span></div>`
      + `<div class="d-flex align-items-center text-center">`
      + `<div class="flex-fill px-1"><div class="small text-secondary">ผู้ป่วย ER</div><div class="fw-bold fs-4 text-dark">${num(all.visit_total)}</div><div class="small text-secondary">ราย</div></div>`
      + `<div class="vr mx-1" style="opacity:.15;"></div>`
      + `<div class="flex-fill px-1"><div class="small text-secondary">อยู่ ER เฉลี่ย</div><div class="fw-bold fs-4 text-danger">${stayMean === null ? '–' : `${fmt(stayMean)} <span class="fs-6 fw-semibold">น.</span>`}</div>`
      + `<div class="small ${over2h > 0 ? 'text-danger fw-semibold' : 'text-secondary'}">${over2h !== null ? `เกิน 2 ชม. ${num(over2h)} (${fmt(over2hPct)}%)` : (all.stay_cnt ? `จาก ${num(all.stay_cnt)} ราย` : '')}</div></div>`
      + `<div class="vr mx-1" style="opacity:.15;"></div>`
      + `<div class="flex-fill px-1"><div class="small text-secondary">นานสุด</div><div class="fw-bold fs-4 text-secondary">${all.stay_cnt ? duration(all.stay_max) : '–'}</div>`
      + `<div class="small text-secondary">${all.stay_cnt ? `${fmt(all.stay_max)} น.` : ''}</div></div>`
      + `</div></div></div>`;

    const levelCols = ER_ORDER.map(lv => {
      const t = erTotal(rows.filter(r => Number(r.er_level) === lv));
      const mean = avg(t, 'stay');
      const share = all.visit_total > 0 ? 100 * t.visit_total / all.visit_total : null;
      const c = ER_COLORS[lv];
      return `<div class="col-4 col-md-2 px-1" title="${ER_LEVELS[lv]}: เฉลี่ย ${minutesTip(mean)} · ${num(t.visit_total)} ราย (คิดเวลาได้ ${num(t.stay_cnt)} ราย)">`
        + `<div class="small fw-bold text-truncate" style="color: ${c};">${ER_LEVELS[lv]}</div>`
        + `<div class="fw-bold fs-4" style="color: ${c};">${mean === null ? '–' : `${fmt(mean)}<span class="fs-6 fw-semibold text-secondary"> น.</span>`}</div>`
        + `<div class="small text-secondary">${num(t.visit_total)} ราย</div>`
        + `<div class="text-muted" style="font-size:.72rem;">${share === null ? '' : `(${fmt(share)}%)`}</div>`
        + `</div>`;
    }).join('');

    const rightBox = `<div class="col-12 col-xl-8"><div class="card glass p-3 h-100" style="border-left: 5px solid #2563eb;">`
      + `<div class="d-flex flex-wrap align-items-center justify-content-between mb-2 gap-1">`
      + `<h6 class="mb-0 fw-bold text-primary">แยกตามระดับความรุนแรง · ${scope}</h6>`
      + `<span class="small text-secondary">เวลาอยู่ ER เฉลี่ย (นาที) · จำนวนราย (สัดส่วน)</span></div>`
      + `<div class="row g-2 text-center align-items-center">${levelCols}</div>`
      + `</div></div>`;

    return leftBox + rightBox;
  }

  function renderErCompare() {
    const rows = data.history.er_levels || [];
    updateErBoxHeader();
    $id('wtErSevCards').innerHTML = renderErSevCardsHtml(rows);
    $id('wtDayNote').textContent = data.history.day_type === 'all' ? ''
      : data.history.holidays ? `วันหยุด = เสาร์ อาทิตย์ และวันหยุดในปฏิทิน ${num(data.history.holidays)} วัน`
        : 'ช่วงนี้ยังไม่มีวันหยุดราชการในปฏิทิน จึงแยกได้เฉพาะเสาร์ อาทิตย์';

    $id('wtErCompareTable').querySelector('tbody').innerHTML = pills.map(p =>
      `<tr data-code="${p.dataset.code}" tabindex="0"><td><span class="fw-semibold text-dark">${hospitalName(p)}</span></td>${erStayCells(rows.filter(r => r.hospcode === p.dataset.code))}</tr>`
    ).join('') + `<tr class="table-light"><td class="fw-bold">ทั้งจังหวัด</td>${erStayCells(rows)}</tr>`;

    const now = avg(erTotal(rows), 'stay');
    if (now === null) {
      $id('wtErSummary').textContent = 'ยังไม่มีข้อมูลในช่วงที่เลือก';
      return;
    }
    const before = avg(erTotal(data.previous.er_levels || []), 'stay');
    const diff = before === null ? null : now - before;
    const compare = diff === null ? 'ไม่มีข้อมูลช่วงก่อนให้เทียบ'
      : `${Math.abs(diff) < 0.05 ? 'เท่ากับ' : (diff > 0 ? 'เพิ่มขึ้น ' : 'ลดลง ') + fmt(Math.abs(diff)) + ' นาที จาก'}${data.history.unit === 'month' ? 'ปีงบก่อน' : 'เดือนก่อน'}`;
    $id('wtErSummary').textContent = [
      `ทั้งจังหวัด: อยู่ ER เฉลี่ย ${fmt(now)} นาที`,
      compare + (data.history.end >= data.today.date ? ' (ช่วงนี้ยังไม่จบ)' : ''),
    ].join(' · ');
  }

  function renderErTrend(periods, rows) {
    const keys = [...root.querySelectorAll('input[name="wtErTrend"]:checked')].map(el => el.value);
    const series = periods.length ? keys.map(k => ({
      name: k === 'all' ? 'ทุกระดับ' : ER_LEVELS[k],
      data: periods.map(p => round(avg(erTotal(rows.filter(r => r.period === p && (k === 'all' || Number(r.er_level) === Number(k)))), 'stay'))),
    })) : [];
    lineChart('wtChartErTrend', periods.map(periodLabel), series, keys.map(k => k === 'all' ? '#10b981' : ER_COLORS[k]));
  }

  function renderErTable(periods, rows, title) {
    if (table) {
      table.destroy();
      table = null;
    }
    $id('wtExport').innerHTML = '';
    $id('wtErPeriodHead').textContent = data.history.unit === 'month' ? 'เดือน' : 'วันที่';
    $id('wtErPeriodTable').querySelector('tbody').innerHTML = periods.length
      ? periods.map(p => `<tr><td class="text-center">${periodLabel(p)}</td>${erStayCells(rows.filter(r => r.period === p))}</tr>`).join('')
        + `<tr class="tr-total"><td class="text-center">รวม</td>${erStayCells(rows)}</tr>`
      : '';

    table = jQuery('#wtErPeriodTable').DataTable({
      dom: 'rt',
      ordering: false,
      paging: false,
      info: false,
      autoWidth: false,
      language: { emptyTable: 'ไม่มีข้อมูล' },
      buttons: [{ extend: 'excelHtml5', text: '<i class="bi bi-file-earmark-excel"></i> Excel', className: 'btn btn-success btn-sm rounded-pill px-3', title }],
    });
    table.buttons().container().appendTo('#wtExport');
  }

  const ER_KPI_SERIES = {
    triage: { name: 'คัดแยก ≤ 4 น.', color: '#2563eb', pct: t => pctOf(t.triage_ok_cnt, t.triage_ok_base) },
    doctor: { name: 'พบแพทย์ตามระดับ', color: '#7c3aed', pct: t => pctOf(t.doctor_ok_cnt, t.doctor_ok_base) },
    p20: { name: 'รอแพทย์ ≤ 20 น.', color: '#0891b2', pct: t => pctOf(t.p20_ok_cnt, t.p20_cnt) },
    p70: { name: 'วินิจฉัย ≤ 70 น.', color: '#ea580c', pct: t => pctOf(t.p70_ok_cnt, t.p70_cnt) },
    p30: { name: 'ย้าย/กลับ ≤ 30 น.', color: '#10b981', pct: t => pctOf(t.p30_ok_cnt, t.p30_cnt) },
    p120: { name: 'อยู่ ER ≤ 120 น.', color: '#dc2626', pct: t => pctOf(t.stay_ok_cnt, t.stay_ok_base) },
  };

  function renderErKpiTrend(periods, rows) {
    const keys = [...root.querySelectorAll('input[name="wtErKpiTrend"]:checked')].map(el => el.value);
    const series = periods.length ? keys.map(k => ({
      name: ER_KPI_SERIES[k].name,
      data: periods.map(p => round(ER_KPI_SERIES[k].pct(erTotal(rows.filter(r => r.period === p))))),
    })) : [];
    pctLineChart('wtChartErKpiTrend', periods.map(periodLabel), series, keys.map(k => ER_KPI_SERIES[k].color));
  }

  function renderErKpiPeriodTable(periods, rows) {
    $id('wtErKpiPeriodHead').textContent = data.history.unit === 'month' ? 'เดือน' : 'วันที่';
    $id('wtErKpiPeriodTable').querySelector('tbody').innerHTML = periods.length
      ? periods.map(p => `<tr><td class="text-center">${periodLabel(p)}</td>${erKpiCells(rows.filter(r => r.period === p))}</tr>`).join('')
        + `<tr class="table-light fw-bold"><td class="text-center">รวม</td>${erKpiCells(rows)}</tr>`
      : '<tr><td colspan="8" class="text-center text-muted py-3">ไม่มีข้อมูล</td></tr>';
  }

  function renderErHospital() {
    const pill = selected();
    const code = pill.dataset.code;
    const version = data.hospitals.find(h => h.hospcode === code)?.version;
    const yearName = $id('wtYear').selectedOptions[0].textContent.trim();
    const monthName = $id('wtMonth').value ? ' เดือน' + $id('wtMonth').selectedOptions[0].textContent.trim() : '';
    const isKpi = erHospMode === 'kpi';
    const title = isKpi
      ? `[${code}] เกณฑ์เวลา ER และช่วง 20-70-30 โรงพยาบาล${pill.dataset.name} ${yearName}${monthName}${dayLabel()}${erFilterLabelOf(erHospFilter)}`
      : `[${code}] เวลาอยู่ ER ตามความรุนแรง โรงพยาบาล${pill.dataset.name} ${yearName}${monthName}${dayLabel()}`;

    $id('wtPanel').style.setProperty('--hosp', pill.dataset.color);
    $id('wtTitle').textContent = title + (version ? ` [${version.toUpperCase()}]` : '');
    $id('wtHospUpdate').textContent = 'Update ' + dateTime(data.updated[code]);

    $id('wtErHospModeSwitch').querySelectorAll('[data-er-hosp-mode]').forEach(btn => {
      const active = btn.dataset.erHospMode === erHospMode;
      btn.className = `btn ${active ? 'btn-primary' : 'btn-outline-primary'}`;
    });
    $id('wtErHospFilter').classList.toggle('d-none', !isKpi);
    $id('wtErHospKpiChartBox').classList.toggle('d-none', !isKpi);
    $id('wtErHospSevChartBox').classList.toggle('d-none', isKpi);
    $id('wtErKpiPeriodTable').classList.toggle('d-none', !isKpi);
    $id('wtErPeriodTable').classList.toggle('d-none', isKpi);
    $id('wtErHospExcelBtn').classList.toggle('d-none', !isKpi);
    $id('wtExport').classList.toggle('d-none', isKpi);

    const allRows = (data.history.er_levels || []).filter(r => r.hospcode === code);
    const rows = isKpi ? erFilterRowsBy(allRows, erHospFilter) : allRows;
    const periods = [...new Set(rows.map(r => r.period))].sort();
    const hospScope = 'รพ.' + pill.dataset.name;
    if (isKpi) {
      $id('wtErHospCards').innerHTML = renderErKpiCardsHtml(erTotal(rows), erFilterLabelOf(erHospFilter), '', hospScope);
      renderErKpiTrend(periods, rows);
      renderErKpiPeriodTable(periods, rows);
    } else {
      $id('wtErHospCards').innerHTML = renderErSevCardsHtml(allRows, hospScope);
      renderErTrend(periods, allRows);
      renderErTable(periods, allRows, title);
    }
  }

  const renderHospitalPanel = () => dept() === 'ER' ? renderErHospital() : renderHospital();

  function render() {
    if (!source) return;
    if (clinic && !source.clinics.some(c => c.clinic_code === clinic)) clinic = '';
    data = clinicView(source);
    renderClinicControls();
    root.classList.toggle('wt-er-mode', dept() === 'ER');
    updateTodayErMode();
    renderToday();
    if (dept() === 'ER') {
      renderErCards();
      renderErTop();
      renderTodayErKpi();
      renderErKpi();
      renderErCompare();
      renderErHospital();
    } else {
      $id('wtExport').classList.remove('d-none');
      renderCompare();
      renderHospital();
    }
    if (erModalEl.classList.contains('show')) renderErModal();
    if (modalEl.classList.contains('show')) {
      renderTodayTable();
      renderTodayHours();
    }
  }

  async function load() {
    const mine = ++requestNo;
    const params = new URLSearchParams({ budget_year: $id('wtYear').value, day_type: $id('wtDayType').value });
    if ($id('wtMonth').value) params.set('month', $id('wtMonth').value);
    $id('wtStatus').textContent = '';
    try {
      const res = await fetch(root.dataset.url + '?' + params, { headers: { Accept: 'application/json' } });
      const json = await res.json();
      if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);
      if (mine !== requestNo) return; // มีคำขอใหม่กว่าแล้ว
      source = json;
      selectedRoom = null;
      roomCache.clear();
      render();
    } catch (e) {
      if (mine === requestNo) $id('wtStatus').textContent = 'โหลดข้อมูลไม่สำเร็จ: ' + e.message;
    }
  }

  pills.forEach(pill => pill.addEventListener('click', () => {
    pills.forEach(p => p.classList.toggle('active', p === pill));
    selectedRoom = null;
    if (data) renderHospitalPanel();
  }));
  const syncDeptState = () => {
    const isEr = dept() === 'ER';
    root.classList.toggle('wt-er-mode', isEr);
    document.title = isEr ? 'ระยะเวลารอคอย ER | AOPOD' : 'ระยะเวลารอคอย OPD | AOPOD';
    const url = new URL(location.href);
    url.searchParams.set('dept', isEr ? 'er' : 'opd');
    history.replaceState(null, '', url.pathname + '?' + url.searchParams.toString() + url.hash);
    document.querySelectorAll('[data-wt-nav]').forEach(el => {
      el.classList.toggle('active', el.dataset.wtNav === (isEr ? 'er' : 'opd'));
    });
  };
  root.querySelectorAll('input[name="wtDept"]').forEach(el => el.addEventListener('change', () => {
    syncDeptState();
    if (source) render();
  }));
  syncDeptState();
  $id('wtDayType').addEventListener('change', () => load());
  root.querySelectorAll('input[name="wtTrend"]').forEach(el => el.addEventListener('change', () => data && renderHospital()));
  root.querySelectorAll('input[name="wtErTrend"]').forEach(el => el.addEventListener('change', () => data && renderErHospital()));
  root.querySelectorAll('input[name="wtHistStep"]').forEach(el => el.addEventListener('change', () => data && renderHospital()));
  root.querySelectorAll('input[name="wtTodayStep"]').forEach(el => el.addEventListener('change', () => data && renderTodayHours()));
  $id('wtFilter').addEventListener('submit', e => { e.preventDefault(); load(); });

  // โหลดข้อมูลทันทีเมื่อเปิดหน้า และอัปเดตอัตโนมัติทุก 5 นาทีเมื่อหน้ายังเปิดอยู่
  load();
  setInterval(() => { if (!document.hidden) load(); }, 5 * 60 * 1000);
});
</script>
@endpush
