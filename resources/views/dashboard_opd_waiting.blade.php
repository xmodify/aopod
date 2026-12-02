{{-- แท็บระยะเวลารอคอย OPD/ER (ใช้ใน dashboard_opd) รูปแบบเดียวกับแท็บข้อมูลบริการ ข้อมูลโหลดเมื่อเปิดแท็บ --}}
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
  #waitingTime [data-open], #waitingTime [data-open-er], #waitingTime .wt-compare tbody tr[data-code], #waitingTime #wtErCompareTable tbody tr[data-code] { cursor: pointer; }
  #waitingTime:not(.wt-all) .wt-extra { display: none; }
  /* เลือก ER: การ์ดแถวล่างเปลี่ยนเป็นตามความรุนแรง */
  #waitingTime.wt-er-mode .wt-opd-only, #waitingTime:not(.wt-er-mode) .wt-er-only { display: none; }
  #wtErModal:not(.wt-all) .wt-er-extra { display: none; }
  /* ตารางเทียบ: ชื่อ รพ. ติดซ้ายเวลาเลื่อนดูคอลัมน์บนจอเล็ก */
  #waitingTime .wt-compare tbody td:first-child, #waitingTime #wtErCompareTable tbody td:first-child,
  #wtErTable tbody td:first-child { position: sticky; left: 0; background: #fff; z-index: 1; }
  @media (max-width: 575.98px) {
    #waitingTime .wt-big { font-size: 1.4rem; }
    #waitingTime .wt-unit { font-size: .75rem; margin: 0 .1rem; }
    #waitingTime .card.p-3 { padding: .75rem !important; }
    #waitingTime .wt-compare th:first-child, #waitingTime .wt-compare td:first-child,
    #waitingTime #wtErCompareTable th:first-child, #waitingTime #wtErCompareTable td:first-child { min-width: 7.5rem; }
    #waitingTime .nav-link.wt-pill { padding: .4rem .75rem; font-size: .85rem; }
  }
</style>

<div id="waitingTime" data-url="{{ url('web/opd/waiting-data') }}">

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
        <div class="btn-group btn-group-sm" role="group" aria-label="แผนก">
          <input type="radio" class="btn-check" name="wtDept" id="wtDeptOpd" value="OPD" checked>
          <label class="btn btn-outline-primary px-3" for="wtDeptOpd">OPD</label>
          <input type="radio" class="btn-check" name="wtDept" id="wtDeptEr" value="ER">
          <label class="btn btn-outline-primary px-3" for="wtDeptEr">ER</label>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-12 col-xl-4 wt-er-only">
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
                </div>
              @endforeach
            </div>
          </div>
        </div>
        <div class="col-12 col-xl-4 wt-opd-only">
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
        <div class="col-12 col-xl-8">
          <div class="card card-theme-chart glass p-3 h-100">
            <div style="position: relative; height: 160px;"><canvas id="wtTodayChart" role="img" aria-label="เวลารวมเฉลี่ยวันนี้ราย รพ."></canvas></div>
          </div>
        </div>

        @foreach ($wtSteps as $key => [$label, $theme, $color, $icon])
          <div class="col-6 col-lg-4 col-xl wt-opd-only">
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
          <div class="col-6 col-lg-4 col-xl-2 wt-er-only">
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
          <div class="d-flex justify-content-end mb-2"><button type="button" class="btn btn-sm btn-outline-secondary wt-toggle" aria-pressed="false">ดูทุกคอลัมน์</button></div>
          <div class="table-responsive">
            <table class="table table-hover align-middle shadow-sm rounded-3 overflow-hidden mb-1 bg-white wt-compare" style="font-size: .85rem;" id="wtTodayTable">
              @include('dashboard_opd_waiting_head')
              <tbody></tbody>
            </table>
          </div>
          <div class="small text-secondary mb-3">คลิกแถวเพื่อดูรายชั่วโมงของ รพ. นั้น ชี้ที่ตัวเลขเพื่อดูจำนวนราย ตัวแดงคือช่วงรอที่นานสุด</div>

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
              <option value="{{ $num }}">{{ $name }}</option>
            @endforeach
          </select>
        </label>
        <label><i class="fa-regular fa-calendar-check" aria-hidden="true"></i>
          <select class="form-select" id="wtDayType" aria-label="ประเภทวัน">
            <option value="work" selected>วันทำการ</option>
            <option value="off">วันหยุด</option>
            <option value="all">ทุกวัน</option>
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
          <button type="button" class="btn btn-sm btn-outline-secondary wt-toggle" aria-pressed="false">ดูทุกคอลัมน์</button>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle bg-white mb-1 wt-compare" style="font-size: .85rem;" id="wtCompareTable">
            @include('dashboard_opd_waiting_head')
            <tbody></tbody>
          </table>
        </div>
        <div class="small text-secondary">หน่วยเป็นนาที ตัวแดงคือช่วงรอที่นานสุด ชี้ที่ตัวเลขเพื่อดูจำนวนราย คลิกแถวเพื่อดูราย รพ.</div>
      </div>
    </div>
  </section>

  {{-- ER: เทียบ รพ. ตามความรุนแรง (เวลาอยู่ ER เฉลี่ย) --}}
  <section class="pb-3 wt-er-only">
    <div class="container-fluid">
      <div class="glass p-3">
        <div class="mb-2">
          <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-table me-2"></i><span id="wtErCompareTitle"></span></h6>
          <div class="small fw-semibold" id="wtErSummary"></div>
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
          <div class="d-flex justify-content-end mb-2"><button type="button" class="btn btn-sm btn-outline-secondary" id="wtErToggle" aria-pressed="false">ดูทุกคอลัมน์</button></div>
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
        <div class="glass p-3">
          <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <h6 class="fw-bold wt-heading"><i class="fa-solid fa-hospital-user me-2"></i><span id="wtTitle"></span></h6>
            <span class="text-secondary small" id="wtHospUpdate"></span>
          </div>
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
          {{-- ER: เส้นเวลาอยู่ ER เฉลี่ยแยกตามความรุนแรง --}}
          <div class="card border-0 shadow-sm rounded-4 p-2 mb-4 mt-2 wt-chart-card wt-er-only" style="border-top: 4px solid #2563eb !important;">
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
          <div class="d-flex justify-content-end align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" id="wtTableToggle" aria-expanded="false" aria-controls="wtTableBox">ดูตาราง</button>
            <div id="wtExport"></div>
          </div>
          <div class="table-responsive d-none" id="wtTableBox">
            <table id="wtTable" class="table custom-table my-3 wt-opd-only" width="100%">
              <thead>
                <tr>
                  <th class="th-grey" rowspan="2" id="wtPeriodHead">เดือน</th>
                  <th class="th-blue" colspan="2">ข้อมูลทั้งหมด</th>
                  <th class="th-green" colspan="{{ count($wtSteps) }}">เวลาเฉลี่ยรายขั้นตอน (นาที)</th>
                  <th class="th-orange" colspan="2">ชันสูตร (นาที)</th>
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
        <br class="wt-opd-only">
        <div class="glass p-3 wt-opd-only">
          <h6 class="fw-bold wt-heading"><i class="fa-solid fa-clock me-2"></i><span id="wtHourTitle"></span></h6>
          @include('dashboard_opd_waiting_steps', ['name' => 'wtHistStep'])
          <div class="card border-0 shadow-sm rounded-4 p-2 mt-2 wt-chart-card" style="border-top: 4px solid #2563eb !important;">
            <div id="wtChartHour" style="min-height: 320px;"></div>
          </div>
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 mb-2">
            <div class="small fw-bold text-secondary" id="wtHeatTitle"></div>
            <div class="btn-group btn-group-sm" role="group" aria-label="ค่าที่แสดงในตารางรายชั่วโมง">
              <input type="radio" class="btn-check" name="wtHeat" id="wtHeatMinutes" value="minutes" checked>
              <label class="btn btn-outline-secondary" for="wtHeatMinutes">เวลาเฉลี่ย (นาที)</label>
              <input type="radio" class="btn-check" name="wtHeat" id="wtHeatVisits" value="visits">
              <label class="btn btn-outline-secondary" for="wtHeatVisits">จำนวนราย</label>
            </div>
          </div>
          <div class="table-responsive">
            <table class="table table-sm bg-white mb-0 wt-heat" id="wtHeatTable"></table>
          </div>
          <div class="small text-secondary mt-1">สียิ่งเข้มยิ่งมาก ชั่วโมงนับตามเวลาที่ผู้ป่วยมารับบริการ OPD แสดง 05:00–20:00 ส่วน ER แสดงครบ 24 ชั่วโมง</div>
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

@push('scripts')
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
  let data = null;
  let table = null;
  let todayChart = null;
  let requestNo = 0;

  const fmt = v => v === null ? '–' : v.toLocaleString('th-TH', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const num = v => Number(v || 0).toLocaleString('th-TH');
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
  const defaultDayType = () => dept() === 'ER' ? 'all' : 'work';
  const dayLabel = () => ({ work: ' (วันทำการ)', off: ' (วันหยุด)', all: ' (ทุกวัน)' })[data.history.day_type];
  const selected = () => root.querySelector('.wt-pill.active');

  // รวมผลรวมนาทีและจำนวนรายก่อน แล้วจึงหารเป็นค่าเฉลี่ย
  function total(rows) {
    const t = { visit_total: 0 };
    KEYS.forEach(k => { t[k + '_sum'] = 0; t[k + '_cnt'] = 0; });
    rows.forEach(r => Object.keys(t).forEach(k => { t[k] += Number(r[k] || 0); }));
    return t;
  }
  const avg = (t, k) => t[k + '_cnt'] > 0 ? t[k + '_sum'] / t[k + '_cnt'] : null;

  const dateTime = v => {
    if (!v) return 'ยังไม่มีข้อมูลส่ง';
    return `${Number(v.substring(8, 10))} ${MONTHS[Number(v.substring(5, 7)) - 1]} ${Number(v.substring(0, 4)) + 543} ${v.substring(11, 16)} น.`;
  };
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
      chart.getDatasetMeta(0).data.forEach((bar, i) => {
        const value = chart.data.datasets[0].data[i];
        if (value !== null) ctx.fillText(fmt(value), bar.x, bar.y - 3);
      });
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

  function renderToday() {
    const rows = data.today.rows.filter(r => r.dept_type === dept());
    const province = total(rows);
    root.querySelectorAll('.wt-dept').forEach(el => { el.textContent = dept(); });
    root.querySelectorAll('[data-today]').forEach(el => {
      const value = avg(province, el.dataset.today);
      el.innerHTML = duration(value);
      el.title = value === null ? '' : `เฉลี่ย ${fmt(value)} นาที`;
    });
    root.querySelectorAll('[data-today-count]').forEach(el => {
      const count = province[el.dataset.todayCount + '_cnt'];
      el.textContent = count ? `เฉลี่ยจาก ${num(count)} ราย` : 'ยังไม่มีข้อมูล';
    });
    $id('wtUpdated').textContent = data.today.updated_at
      ? `ค่าเฉลี่ยสะสมของผู้รับบริการวันนี้ ณ เวลา ${data.today.updated_at.substring(11, 16)} น. (เวลาที่ข้อมูลเข้าล่าสุด)`
      : 'ยังไม่มีข้อมูลส่งเข้าวันนี้';

    const isEr = dept() === 'ER';
    const values = pills.map(p => isEr
      ? round(avg(erTotal((data.today.er_levels || []).filter(r => r.hospcode === p.dataset.code)), 'stay'))
      : round(avg(total(rows.filter(r => r.hospcode === p.dataset.code)), 'total')));
    todayChart?.destroy();
    todayChart = new Chart($id('wtTodayChart'), {
      type: 'bar',
      plugins: [barValues],
      data: { labels: pills.map(p => 'รพ.' + p.dataset.name), datasets: [{ data: values, backgroundColor: pills.map(p => p.dataset.color), borderRadius: 4, maxBarThickness: 40 }] },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          datalabels: { display: false },
          title: { display: true, text: isEr ? 'เวลาอยู่ ER เฉลี่ยวันนี้ ราย รพ. (นาที)' : `เวลารวมเฉลี่ย ${dept()} วันนี้ ราย รพ. (นาที)` },
          tooltip: { callbacks: { label: c => minutesTip(c.raw) } },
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

  // ช่วงที่บันทึกเวลาน้อย (ไม่ถึง 30% ของ visit, Lab / X-ray ไม่ถึง 30 ราย) ไม่นำมาตัดสินว่ารอนานสุด
  const isLow = (t, k) => t[k + '_cnt'] > 0 && (k === 'lab' || k === 'xray' ? t[k + '_cnt'] < 30 : t[k + '_cnt'] < t.visit_total * 0.3);
  const longestWait = t => MAIN_WAITS.filter(k => avg(t, k) !== null && !isLow(t, k))
    .sort((a, b) => avg(t, b) - avg(t, a))[0];

  function compareRow(code, name, note, t, focus = '') {
    const longest = longestWait(t);
    const cell = k => {
      const css = ['text-end', EXTRA.includes(k) ? 'wt-extra' : '', k === longest ? 'fw-bold text-danger' : '',
        k === 'total' ? 'fw-bold' : '', k === focus ? 'bg-warning-subtle' : ''].filter(Boolean).join(' ');
      return `<td class="${css}" title="${minutesTip(avg(t, k))} · ${num(t[k + '_cnt'])} ราย">${fmt(avg(t, k))}</td>`;
    };
    return `<tr${code === null ? ' class="table-light"' : ` data-code="${code}" tabindex="0"`}>
        <td><span class="fw-semibold text-dark">${name}</span>${note ? `<br><small class="text-muted">${note}</small>` : ''}</td>
        <td class="text-end">${num(t.visit_total)}</td>${COLUMNS.map(cell).join('')}
      </tr>`;
  }

  const hospitalName = pill => {
    const version = data.hospitals.find(h => h.hospcode === pill.dataset.code)?.version;
    return `รพ.${pill.dataset.name}${version ? ` [${version.toUpperCase()}]` : ''}`;
  };

  function renderCompare() {
    const rows = data.history.rows.filter(r => r.dept_type === dept());
    const all = total(rows);
    const yearName = $id('wtYear').selectedOptions[0].textContent.trim();
    const monthName = $id('wtMonth').value ? ' เดือน' + $id('wtMonth').selectedOptions[0].textContent.trim() : '';
    $id('wtCompareTitle').textContent = `เทียบระยะเวลารอคอย ${dept()} ราย รพ. ${yearName}${monthName}${dayLabel()}`;
    $id('wtDayNote').textContent = data.history.day_type === 'all' ? ''
      : data.history.holidays ? `วันหยุด = เสาร์ อาทิตย์ และวันหยุดในปฏิทิน ${num(data.history.holidays)} วัน`
        : 'ช่วงนี้ยังไม่มีวันหยุดราชการในปฏิทิน จึงแยกได้เฉพาะเสาร์ อาทิตย์';

    $id('wtCompareTable').querySelector('tbody').innerHTML = pills.map(p =>
      compareRow(p.dataset.code, hospitalName(p), '', total(rows.filter(r => r.hospcode === p.dataset.code)))
    ).join('') + compareRow(null, 'ทั้งจังหวัด', '', all);

    // สรุป: เวลารวมเทียบช่วงก่อน และช่วงรอที่นานสุด
    const now = avg(all, 'total');
    if (now === null) {
      $id('wtSummary').textContent = 'ยังไม่มีข้อมูลในช่วงที่เลือก';
      return;
    }
    const before = avg(total(data.previous.rows.filter(r => r.dept_type === dept())), 'total');
    const diff = before === null ? null : now - before;
    const compare = diff === null ? 'ไม่มีข้อมูลช่วงก่อนให้เทียบ'
      : `${Math.abs(diff) < 0.05 ? 'เท่ากับ' : (diff > 0 ? 'เพิ่มขึ้น ' : 'ลดลง ') + fmt(Math.abs(diff)) + ' นาที จาก'}${data.history.unit === 'month' ? 'ปีงบก่อน' : 'เดือนก่อน'}`;
    const longest = longestWait(all);
    $id('wtSummary').textContent = [
      `ทั้งจังหวัด: เวลารวมเฉลี่ย ${fmt(now)} นาที`,
      compare + (data.history.end >= data.today.date ? ' (ช่วงนี้ยังไม่จบ)' : ''),
      longest ? `ช่วงรอนานสุด: ${LABELS[longest]} ${fmt(avg(all, longest))} นาที` : '',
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
  function hourChart(id, byHour, height, step) {
    const visits = byHour.map(t => t.visit_total);
    const minutes = byHour.map(t => round(avg(t, step.key)));
    const whole = v => v === null || v === undefined ? '' : Math.round(v).toLocaleString('th-TH');
    apex(id, {
      series: visits.some(v => v) ? [
        { name: 'จำนวนคนที่มา', type: 'column', data: visits },
        { name: step.label + 'เฉลี่ย', type: 'line', data: minutes },
      ] : [],
      colors: ['#7dcfc4', '#ea580c'],
      chart: { height, type: 'line', toolbar: { show: false }, animations: { enabled: false } },
      stroke: { width: [0, 3] },
      markers: { size: [0, 4] },
      plotOptions: { bar: { borderRadius: 4, columnWidth: '70%' } },
      dataLabels: { enabled: true, enabledOnSeries: [1], formatter: whole, offsetY: -6 },
      xaxis: { categories: hourLabels() },
      yaxis: [
        { min: 0, title: { text: 'จำนวนคน' }, labels: { formatter: whole } },
        { min: 0, opposite: true, title: { text: 'นาที' }, labels: { formatter: whole } },
      ],
      // แยกตามชุดข้อมูล: จำนวนคน และเวลาเฉลี่ย
      tooltip: { shared: true, intersect: false, y: [{ formatter: v => v === null || v === undefined ? 'ไม่มีข้อมูล' : num(v) + ' ราย' }, { formatter: minutesTip }] },
      legend: { position: 'top' },
      noData: { text: 'ไม่มีข้อมูล' },
    });
  }

  // ตารางไล่สี: แถว = วัน (เลือกเดือน) หรือเดือน (เลือกปีงบ), คอลัมน์ = ชั่วโมง
  function renderHeat(rows) {
    const mode = root.querySelector('input[name="wtHeat"]:checked').value;
    const unit = data.history.unit === 'month' ? 'เดือน' : 'วันที่';
    const periods = [...new Set(rows.map(r => r.period))].sort();
    const step = stepOf('wtHistStep');
    const value = t => mode === 'visits' ? (t.visit_total || null) : avg(t, step.key);
    const show = v => v === null ? '·' : Math.round(v).toLocaleString('th-TH');
    const body = periods.map(p => {
      const own = rows.filter(r => r.period === p);
      return { label: periodLabel(p), cells: hourTotals(own), sum: total(own) };
    });
    const max = Math.max(0, ...body.flatMap(r => r.cells.map(t => value(t) ?? 0)));
    // ข้อความเมื่อชี้ที่ช่อง เหมือนกันทั้งสองมุมมอง: เวลาเฉลี่ย และจำนวนราย
    const tip = t => `${step.label}เฉลี่ย: ${minutesTip(avg(t, step.key))}&#10;ผู้รับบริการ: ${num(t.visit_total)} ราย&#10;คิดเวลาเฉลี่ยจาก: ${num(t[step.key + '_cnt'])} ราย`;
    const sumCell = (t, css = '') => `<td${css} title="${tip(t)}">${show(value(t))}</td>`;
    const cell = t => {
      const v = value(t);
      const shade = v === null || !max ? '' : ` style="background: rgba(234, 88, 12, ${(0.06 + 0.5 * v / max).toFixed(2)})"`;
      return `<td${shade} title="${tip(t)}">${show(v)}</td>`;
    };

    const heading = mode === 'visits' ? 'จำนวนผู้รับบริการ (ราย)' : step.label + 'เฉลี่ย (นาที)';
    $id('wtHeatTitle').textContent = `${heading} ราย${data.history.unit === 'month' ? 'เดือน' : 'วัน'} แยกตามชั่วโมง`;
    $id('wtHeatTable').innerHTML = `<thead>
        <tr><th class="th-grey align-middle" rowspan="2">${unit}</th><th class="th-grey" colspan="${hoursShown().length}">${heading} ตามชั่วโมงที่มารับบริการ</th><th class="th-blue align-middle" rowspan="2">รวม</th></tr>
        <tr>${hourLabels().map(h => `<th class="th-grey">${h}</th>`).join('')}</tr>
      </thead><tbody>`
      + (periods.length
        ? body.map(r => `<tr><td>${r.label}</td>${r.cells.map(cell).join('')}${sumCell(r.sum, ' class="fw-bold"')}</tr>`).join('')
          + `<tr class="tr-total"><td>รวม</td>${hourTotals(rows).map(t => sumCell(t)).join('')}${sumCell(total(rows))}</tr>`
        : `<tr><td colspan="${hoursShown().length + 2}" class="text-secondary">ไม่มีข้อมูล</td></tr>`)
      + '</tbody>';
  }

  function renderTable(periods, byPeriod, all, title) {
    if (table) {
      table.destroy();
      table = null;
    }
    $id('wtExport').innerHTML = '';
    $id('wtPeriodHead').textContent = data.history.unit === 'month' ? 'เดือน' : 'วันที่';

    const cells = t => `<td class="text-end">${num(t.visit_total)}</td>`
      + COLUMNS.map(k => `<td class="text-end" title="${num(t[k + '_cnt'])} ราย">${fmt(avg(t, k))}</td>`).join('');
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
    const title = `[${code}] ข้อมูลระยะเวลารอคอย ${dept()} โรงพยาบาล${pill.dataset.name} ${yearName}${monthName}${dayLabel()}`;

    $id('wtPanel').style.setProperty('--hosp', pill.dataset.color);
    $id('wtTitle').textContent = title + (version ? ` [${version.toUpperCase()}]` : '');
    $id('wtHourTitle').textContent = `[${code}] ระยะเวลารอคอย ${dept()} รายชั่วโมง โรงพยาบาล${pill.dataset.name} ${yearName}${monthName}${dayLabel()}`;
    $id('wtHospUpdate').textContent = 'Update ' + dateTime(data.updated[code]);

    const match = r => r.hospcode === code && r.dept_type === dept();
    const rows = data.history.rows.filter(match);
    const periods = [...new Set(rows.map(r => r.period))].sort();
    const byPeriod = periods.map(p => total(rows.filter(r => r.period === p)));
    renderTrend(periods, byPeriod);
    renderTable(periods, byPeriod, total(rows), title);

    const hourRows = data.history.hours.filter(match);
    hourChart('wtChartHour', hourTotals(hourRows), 320, stepOf('wtHistStep'));
    renderHeat(hourRows);
  }

  // ---------- Modal ของวันนี้ ----------
  const modalEl = $id('wtTodayModal');
  let focusStep = 'total';
  let focusCode = ''; // ว่าง = ทั้งจังหวัด

  function renderTodayTable() {
    const rows = data.today.rows.filter(r => r.dept_type === dept());

    $id('wtTodayTable').querySelector('tbody').innerHTML = pills.map(p =>
      compareRow(p.dataset.code, hospitalName(p), 'อัปเดต: ' + dateTime(data.updated[p.dataset.code]), total(rows.filter(r => r.hospcode === p.dataset.code)), focusStep)
    ).join('') + compareRow('', 'ทั้งจังหวัด', '', total(rows), focusStep);

    $id('wtTodayTable').querySelector(`tr[data-code="${focusCode}"]`)?.classList.add('table-primary');
    $id('wtTodayTable').querySelectorAll('th[data-col]').forEach(th => th.classList.toggle('bg-warning-subtle', th.dataset.col === focusStep));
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
    renderTodayTable();
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  }

  // วาดกราฟหลัง modal แสดงแล้ว เพื่อให้ได้ความกว้างที่ถูกต้อง
  modalEl.addEventListener('shown.bs.modal', renderTodayHours);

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

  // คลิกแถวในตารางเทียบ รพ. เพื่อเลือก รพ. ด้านล่าง
  const pickHospital = e => {
    const row = e.target.closest('tr[data-code]');
    if (!row) return;
    e.preventDefault();
    pills.find(p => p.dataset.code === row.dataset.code)?.click();
    $id('wtPanel').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  };
  $id('wtCompareTable').addEventListener('click', pickHospital);
  $id('wtCompareTable').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pickHospital(e); });
  $id('wtErCompareTable').addEventListener('click', pickHospital);
  $id('wtErCompareTable').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pickHospital(e); });

  // ---------- ER แยกตามความรุนแรง ----------
  const ER_ORDER = [1, 2, 3, 4, 5, 0];
  const erModalEl = $id('wtErModal');
  let erLevel = 1;

  function erTotal(rows) {
    const t = { visit_total: 0, stay_max: 0 };
    ER_COLUMNS.forEach(k => { t[k + '_sum'] = 0; t[k + '_cnt'] = 0; });
    rows.forEach(r => {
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

  // ส่วนบนของโหมด ER: ผู้ป่วยทั้งหมด / อยู่ ER เฉลี่ย / นานสุด ของวันนี้ทั้งจังหวัด
  function renderErTop() {
    const t = erTotal(data.today.er_levels || []);
    root.querySelector('[data-er-top="visits"]').textContent = num(t.visit_total);
    root.querySelector('[data-er-top="stay"]').innerHTML = duration(avg(t, 'stay'));
    root.querySelector('[data-er-top="max"]').innerHTML = t.stay_cnt ? duration(t.stay_max) : '–';
  }

  // ค่าเฉลี่ยเวลาอยู่ ER รายระดับ + ทุกระดับ ของรายการที่ส่งมา (ใช้ทั้งตารางเทียบ รพ. และตารางรายเดือน)
  const erStayCells = list => {
    const all = erTotal(list);
    const cell = (t, css = '') => `<td class="text-end${css}" title="${num(t.stay_cnt)} ราย">${fmt(avg(t, 'stay'))}</td>`;
    return `<td class="text-end">${num(all.visit_total)}</td>`
      + ER_ORDER.map(lv => cell(erTotal(list.filter(r => Number(r.er_level) === lv)))).join('')
      + cell(all, ' fw-bold');
  };

  function renderErCompare() {
    const rows = data.history.er_levels || [];
    const yearName = $id('wtYear').selectedOptions[0].textContent.trim();
    const monthName = $id('wtMonth').value ? ' เดือน' + $id('wtMonth').selectedOptions[0].textContent.trim() : '';
    $id('wtErCompareTitle').textContent = `เทียบเวลาอยู่ ER ราย รพ. ${yearName}${monthName}${dayLabel()}`;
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

  function renderErHospital() {
    const pill = selected();
    const code = pill.dataset.code;
    const version = data.hospitals.find(h => h.hospcode === code)?.version;
    const yearName = $id('wtYear').selectedOptions[0].textContent.trim();
    const monthName = $id('wtMonth').value ? ' เดือน' + $id('wtMonth').selectedOptions[0].textContent.trim() : '';
    const title = `[${code}] เวลาอยู่ ER ตามความรุนแรง โรงพยาบาล${pill.dataset.name} ${yearName}${monthName}${dayLabel()}`;

    $id('wtPanel').style.setProperty('--hosp', pill.dataset.color);
    $id('wtTitle').textContent = title + (version ? ` [${version.toUpperCase()}]` : '');
    $id('wtHospUpdate').textContent = 'Update ' + dateTime(data.updated[code]);

    const rows = (data.history.er_levels || []).filter(r => r.hospcode === code);
    const periods = [...new Set(rows.map(r => r.period))].sort();
    renderErTrend(periods, rows);
    renderErTable(periods, rows, title);
  }

  const renderHospitalPanel = () => dept() === 'ER' ? renderErHospital() : renderHospital();

  function render() {
    if (!data) return;
    renderToday();
    root.classList.toggle('wt-er-mode', dept() === 'ER');
    if (dept() === 'ER') {
      renderErCards();
      renderErTop();
      renderErCompare();
      renderErHospital();
    } else {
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
      data = json;
      render();
    } catch (e) {
      if (mine === requestNo) $id('wtStatus').textContent = 'โหลดข้อมูลไม่สำเร็จ: ' + e.message;
    }
  }

  pills.forEach(pill => pill.addEventListener('click', () => {
    pills.forEach(p => p.classList.toggle('active', p === pill));
    if (data) renderHospitalPanel();
  }));
  root.querySelectorAll('input[name="wtDept"]').forEach(el => el.addEventListener('change', () => {
    // เปลี่ยนแผนกแล้วกลับไปใช้ประเภทวันตั้งต้นของแผนกนั้น
    if ($id('wtDayType').value !== defaultDayType()) {
      $id('wtDayType').value = defaultDayType();
      load();
      return;
    }
    render();
  }));
  $id('wtDayType').addEventListener('change', () => load());
  root.querySelectorAll('input[name="wtHeat"]').forEach(el => el.addEventListener('change', () => {
    if (!data) return;
    renderHeat(data.history.hours.filter(r => r.hospcode === selected().dataset.code && r.dept_type === dept()));
  }));
  $id('wtTableToggle').addEventListener('click', () => {
    const hidden = $id('wtTableBox').classList.toggle('d-none');
    $id('wtTableToggle').textContent = hidden ? 'ดูตาราง' : 'ซ่อนตาราง';
    $id('wtTableToggle').setAttribute('aria-expanded', !hidden);
  });
  root.querySelectorAll('input[name="wtTrend"]').forEach(el => el.addEventListener('change', () => data && renderHospital()));
  root.querySelectorAll('input[name="wtErTrend"]').forEach(el => el.addEventListener('change', () => data && renderErHospital()));
  root.querySelectorAll('input[name="wtHistStep"]').forEach(el => el.addEventListener('change', () => data && renderHospital()));
  root.querySelectorAll('input[name="wtTodayStep"]').forEach(el => el.addEventListener('change', () => data && renderTodayHours()));
  $id('wtFilter').addEventListener('submit', e => { e.preventDefault(); load(); });

  const tabButton = document.getElementById('tab-waiting');
  const isOpen = () => tabButton.classList.contains('active');
  tabButton.addEventListener('shown.bs.tab', () => { history.replaceState(null, '', '#waiting'); load(); });
  document.getElementById('tab-service').addEventListener('shown.bs.tab', () => history.replaceState(null, '', location.pathname + location.search));

  // อัปเดตข้อมูลทุก 5 นาทีเฉพาะเมื่อเปิดแท็บนี้อยู่
  setInterval(() => { if (isOpen() && !document.hidden) load(); }, 5 * 60 * 1000);

  // เปิดแท็บหลังหน้าโหลดครบ เพื่อให้กราฟของแท็บแรกวาดเสร็จก่อน
  if (location.hash === '#waiting') {
    window.addEventListener('load', () => bootstrap.Tab.getOrCreateInstance(tabButton).show());
  }
});
</script>
@endpush
