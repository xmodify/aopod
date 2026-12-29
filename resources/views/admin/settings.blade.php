@extends('layouts.admin')

@section('title', 'ตั้งค่าระบบ - AOPOD')
@section('header_title', 'ตั้งค่าระบบ (System Settings)')

@section('content')
<div class="row g-4">
    <div class="col-12">
        <div class="glass-card">
            {{-- Tab Navigation --}}
            <ul class="nav nav-pills mb-4 pb-2 border-bottom" id="settingsTab" role="tablist" style="gap: 10px;">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold px-4 py-2.5 d-flex align-items-center gap-2" id="git-tab" data-bs-toggle="tab" data-bs-target="#git" type="button" role="tab" aria-controls="git" aria-selected="true" style="border-radius: 12px; transition: all 0.2s;">
                        <i class="fa-solid fa-code-branch"></i> ปรับปรุงระบบ
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold px-4 py-2.5 d-flex align-items-center gap-2" id="beds-tab" data-bs-toggle="tab" data-bs-target="#beds" type="button" role="tab" aria-controls="beds" aria-selected="false" style="border-radius: 12px; transition: all 0.2s;">
                        <i class="fa-solid fa-bed"></i> ข้อมูลประเภทเตียง
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold px-4 py-2.5 d-flex align-items-center gap-2" id="moph-tab" data-bs-toggle="tab" data-bs-target="#moph" type="button" role="tab" aria-controls="moph" aria-selected="false" style="border-radius: 12px; transition: all 0.2s;">
                        <i class="fa-solid fa-shield-halved"></i> ตั้งค่าระบบ Login
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold px-4 py-2.5 d-flex align-items-center gap-2" id="holiday-tab" data-bs-toggle="tab" data-bs-target="#holiday" type="button" role="tab" aria-controls="holiday" aria-selected="false" style="border-radius: 12px; transition: all 0.2s;">
                        <i class="fa-solid fa-calendar-days"></i> ปฏิทินวันหยุด
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold px-4 py-2.5 d-flex align-items-center gap-2" id="backup-tab" data-bs-toggle="tab" data-bs-target="#backup" type="button" role="tab" aria-controls="backup" aria-selected="false" style="border-radius: 12px; transition: all 0.2s;">
                        <i class="fa-solid fa-database"></i> สำรองข้อมูล
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold px-4 py-2.5 d-flex align-items-center gap-2" id="logs-tab" data-bs-toggle="tab" data-bs-target="#logs" type="button" role="tab" aria-controls="logs" aria-selected="false" style="border-radius: 12px; transition: all 0.2s;">
                        <i class="fa-solid fa-file-lines"></i> Log ระบบ
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="settingsTabContent">
                {{-- Tab 1: ปรับปรุงระบบ --}}
                <div class="tab-pane fade show active" id="git" role="tabpanel" aria-labelledby="git-tab">
                    <h5 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-code-branch text-green me-2"></i> การปรับปรุงระบบผ่าน Git (Deployment)</h5>
                    <p class="text-secondary mb-4">คุณสามารถดึงข้อมูลเวอร์ชันล่าสุดจาก Git Repository (กิ่ง `main`) และทำความสะอาดแคชระบบของ Laravel ได้โดยอัตโนมัติ เพื่อให้ระบบทำงานได้เต็มประสิทธิภาพและอัปเดตเป็นปัจจุบัน</p>
                    
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="p-4 bg-light rounded-4 border d-flex flex-column justify-content-between h-100 gap-3">
                                <div class="d-flex align-items-start gap-3">
                                    <div class="p-3 bg-success bg-opacity-10 text-success rounded-3" style="font-size: 1.8rem; width: 56px; height: 56px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <i class="fa-solid fa-cloud-arrow-down"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-bold text-dark mb-1">ดึงข้อมูลเวอร์ชันล่าสุด (Git Pull & Clear Cache)</h6>
                                        <span class="text-secondary small">ระบบจะทำการรันคำสั่ง <code>git reset --hard</code>, <code>git pull origin main</code> และ <code>php artisan optimize:clear</code></span>
                                    </div>
                                </div>
                                <div class="text-end mt-auto pt-2">
                                    <button type="button" class="btn btn-danger w-100 py-2.5 fw-bold text-white shadow-sm" id="btnGitPull" style="border-radius: 12px; background: linear-gradient(135deg, #dc3545 0%, #bd2130 100%); border: none;">
                                        <i class="fa-solid fa-rotate me-2"></i> รันระบบ Git Pull
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="p-4 bg-light rounded-4 border d-flex flex-column justify-content-between h-100 gap-3">
                                <div class="d-flex align-items-start gap-3">
                                    <div class="p-3 bg-primary bg-opacity-10 text-primary rounded-3" style="font-size: 1.8rem; width: 56px; height: 56px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <i class="fa-solid fa-database"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-bold text-dark mb-1">ปรับปรุงโครงสร้างฐานข้อมูล (Upgrade Database Structure)</h6>
                                        <span class="text-secondary small">รันการทำงานเกี่ยวกับการเพิ่มตาราง เพิ่มฟิลด์ของระบบ (Migrate Database Schema)</span>
                                    </div>
                                </div>
                                <div class="text-end mt-auto pt-2">
                                    <button type="button" class="btn btn-primary w-100 py-2.5 fw-bold text-white shadow-sm" id="btnUpgradeStructure" style="border-radius: 12px; background: linear-gradient(135deg, #0d6efd 0%, #21c08b 100%); border: none;">
                                        <i class="fa-solid fa-gears me-2"></i> Upgrade Structure
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- API Integration Section --}}
                    <div class="mt-4 pt-2">
                        <div class="p-4 bg-light rounded-4 border">
                            <div class="row g-4">
                                {{-- Left Column: API info & List of Endpoints --}}
                                <div class="col-lg-7 col-md-12">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <div class="p-2 rounded-3" style="background: rgba(13, 110, 253, 0.1); color: #0d6efd;">
                                            <i class="fa-solid fa-network-wired fs-5"></i>
                                        </div>
                                        <div>
                                            <h5 class="fw-bold mb-0 text-dark">ลิงก์ API สำหรับดึงข้อมูลไปตรวจสอบ</h5>
                                            <span class="text-secondary small">บริการ API เชื่อมโยงข้อมูลระหว่างระบบกลางจังหวัด AOPOD และโรงพยาบาลในเครือข่าย</span>
                                        </div>
                                    </div>
                                    <p class="text-secondary small mb-3" style="line-height: 1.6;">
                                        โรงพยาบาลและหน่วยงานในจังหวัดอำนาจเจริญ ทั้ง {{ $hospitals->count() }} แห่ง สามารถนำ API ด้านล่างนี้ไปเชื่อมต่อเพื่อดึงข้อมูลไปตรวจสอบ หรือสืบค้นข้อมูลสาเหตุการตาย โดยแนบ Token ประจำหน่วยงานใน <code>Authorization: Bearer &lt;Token&gt;</code> หรือ Request Body
                                    </p>
                                    
                                    <div class="d-flex flex-column gap-3">
                                        {{-- 1. Death Data API --}}
                                        <div class="p-3 bg-white rounded-3 border shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 fw-bold px-2 py-0.5" style="font-size: 0.75rem;">POST</span>
                                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">1. ข้อมูลสาเหตุการตาย (Death Data)</span>
                                                </div>
                                                <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Authentication Token</span>
                                            </div>
                                            <p class="text-muted small mb-2" style="font-size: 0.8rem;">ดึงข้อมูลผู้เสียชีวิต เลขบัตร ปชช. วันที่เสียชีวิต และรหัสโรคสาเหตุการตาย (ICD-10) จากฐานข้อมูลกลางจังหวัด</p>
                                            <div class="input-group input-group-sm">
                                                <code class="form-control bg-light text-break py-1 px-2.5 fs-7" id="api_url_death" style="color: #0d6efd;">{{ url('/api/death-data') }}</code>
                                                <button class="btn btn-outline-primary px-3 fw-bold copy-api-btn" data-target="api_url_death" type="button">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก
                                                </button>
                                            </div>
                                        </div>

                                        {{-- 2. OPD Verification API --}}
                                        <div class="p-3 bg-white rounded-3 border shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 fw-bold px-2 py-0.5" style="font-size: 0.75rem;">GET</span>
                                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">2. ตรวจสอบข้อมูลบริการผู้ป่วยนอก (OPD Service)</span>
                                                </div>
                                                <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Bearer Token (Sanctum)</span>
                                            </div>
                                            <p class="text-muted small mb-2" style="font-size: 0.8rem;">ตรวจสอบยอดผู้ป่วยนอก ค่ารักษา ค่าแล็บ ค่ายา แยก 11 สิทธิ (รองรับ <code>?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD</code>)</p>
                                            <div class="input-group input-group-sm">
                                                <code class="form-control bg-light text-break py-1 px-2.5 fs-7" id="api_url_opd" style="color: #198754;">{{ url('/api/opd') }}</code>
                                                <button class="btn btn-outline-success px-3 fw-bold copy-api-btn" data-target="api_url_opd" type="button">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก
                                                </button>
                                            </div>
                                        </div>

                                        {{-- 3. IPD Verification API --}}
                                        <div class="p-3 bg-white rounded-3 border shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 fw-bold px-2 py-0.5" style="font-size: 0.75rem;">GET</span>
                                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">3. ตรวจสอบข้อมูลบริการผู้ป่วยใน (IPD Service)</span>
                                                </div>
                                                <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Bearer Token (Sanctum)</span>
                                            </div>
                                            <p class="text-muted small mb-2" style="font-size: 0.8rem;">ตรวจสอบจำนวน AN, วันนอนรวม, อัตราครองเตียง, CMI, AdjRW และค่ารักษาพยาบาล</p>
                                            <div class="input-group input-group-sm">
                                                <code class="form-control bg-light text-break py-1 px-2.5 fs-7" id="api_url_ipd" style="color: #198754;">{{ url('/api/ipd') }}</code>
                                                <button class="btn btn-outline-success px-3 fw-bold copy-api-btn" data-target="api_url_ipd" type="button">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก
                                                </button>
                                            </div>
                                        </div>

                                        {{-- 4. Refer Verification API --}}
                                        <div class="p-3 bg-white rounded-3 border shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 fw-bold px-2 py-0.5" style="font-size: 0.75rem;">GET</span>
                                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">4. ตรวจสอบสถิติการส่งต่อผู้ป่วย (Refer)</span>
                                                </div>
                                                <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Bearer Token (Sanctum)</span>
                                            </div>
                                            <p class="text-muted small mb-2" style="font-size: 0.8rem;">สถิติการส่งต่อ Refer In / Refer Out / Refer Back ทั้งในและนอกจังหวัด ทั้งผู้ป่วยนอกและใน</p>
                                            <div class="input-group input-group-sm">
                                                <code class="form-control bg-light text-break py-1 px-2.5 fs-7" id="api_url_refer" style="color: #198754;">{{ url('/api/refer') }}</code>
                                                <button class="btn btn-outline-success px-3 fw-bold copy-api-btn" data-target="api_url_refer" type="button">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก
                                                </button>
                                            </div>
                                        </div>

                                        {{-- 5. Operation Verification API --}}
                                        <div class="p-3 bg-white rounded-3 border shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 fw-bold px-2 py-0.5" style="font-size: 0.75rem;">GET</span>
                                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">5. ตรวจสอบสถิติการทำหัตถการผ่าตัด (Operation)</span>
                                                </div>
                                                <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Bearer Token (Sanctum)</span>
                                            </div>
                                            <p class="text-muted small mb-2" style="font-size: 0.8rem;">สถิติจำนวนเคสการผ่าตัดรายวันของโรงพยาบาล</p>
                                            <div class="input-group input-group-sm">
                                                <code class="form-control bg-light text-break py-1 px-2.5 fs-7" id="api_url_operation" style="color: #198754;">{{ url('/api/operation') }}</code>
                                                <button class="btn btn-outline-success px-3 fw-bold copy-api-btn" data-target="api_url_operation" type="button">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก
                                                </button>
                                            </div>
                                        </div>

                                        {{-- 6. Bed Department Status API --}}
                                        <div class="p-3 bg-white rounded-3 border shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 fw-bold px-2 py-0.5" style="font-size: 0.75rem;">GET</span>
                                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">6. สถานะเตียงรายแผนก Realtime (Bed Department)</span>
                                                </div>
                                                <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Bearer Token (Sanctum)</span>
                                            </div>
                                            <p class="text-muted small mb-2" style="font-size: 0.8rem;">จำนวนเตียงว่างและครองเตียง Realtime แยกตาม {{ $bedTypes->count() }} แผนกมาตรฐาน</p>
                                            <div class="input-group input-group-sm">
                                                <code class="form-control bg-light text-break py-1 px-2.5 fs-7" id="api_url_bed_dep" style="color: #198754;">{{ url('/api/ipd_bed_dep') }}</code>
                                                <button class="btn btn-outline-success px-3 fw-bold copy-api-btn" data-target="api_url_bed_dep" type="button">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก
                                                </button>
                                            </div>
                                        </div>

                                        {{-- 7. PP ICD-10 Lookup API --}}
                                        <div class="p-3 bg-white rounded-3 border shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge bg-info bg-opacity-10 text-dark border border-info border-opacity-25 fw-bold px-2 py-0.5" style="font-size: 0.75rem;">GET</span>
                                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">7. รหัสโรคส่งเสริมสุขภาพ (PP ICD-10 Lookup)</span>
                                                </div>
                                                <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Public / Agent</span>
                                            </div>
                                            <p class="text-muted small mb-2" style="font-size: 0.8rem;">รายการรหัส ICD-10 กลุ่มงานส่งเสริมป้องกันโรค สำหรับใช้คัดกรองประเภทผู้ป่วย OP vs PP</p>
                                            <div class="input-group input-group-sm">
                                                <code class="form-control bg-light text-break py-1 px-2.5 fs-7" id="api_url_pp_icd10" style="color: #0284c7;">{{ url('/api/agent/lookups/icd10') }}</code>
                                                <button class="btn btn-outline-info px-3 fw-bold copy-api-btn" data-target="api_url_pp_icd10" type="button">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Right Column: Active Hospitals Table --}}
                                <div class="col-lg-5 col-md-12">
                                    <div class="bg-white p-3 p-md-4 rounded-3 border shadow-sm h-100">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h6 class="fw-bold text-dark mb-0"><i class="fa-solid fa-hospital text-success me-2"></i> โรงพยาบาลในเครือข่าย ({{ $hospitals->count() }} แห่ง)</h6>
                                            <a href="{{ route('manage.agents') }}" class="btn btn-sm btn-outline-primary rounded-pill px-3" style="font-size: 0.78rem;">
                                                <i class="fa-solid fa-key me-1"></i> ดู API Token
                                            </a>
                                        </div>
                                        <p class="text-secondary small mb-3" style="line-height: 1.5;">รหัสโรงพยาบาลที่ได้รับอนุญาตให้ใช้ Token ยืนยันตัวตนเพื่อสืบค้นข้อมูลผ่าน API</p>
                                        <div class="table-responsive" style="max-height: 700px; overflow-y: auto;">
                                            <table class="table table-hover align-middle mb-0 bg-white border" style="font-size: 0.88rem;">
                                                <thead class="table-light sticky-top">
                                                    <tr>
                                                        <th style="width: 45%;">ชื่อโรงพยาบาล</th>
                                                        <th style="width: 25%;">รหัส (hospcode)</th>
                                                        <th style="width: 30%;">รุ่น HOSxP</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($hospitals as $hosp)
                                                    <tr>
                                                        <td class="fw-bold text-dark">{{ $hosp->name }}</td>
                                                        <td><code class="text-primary">{{ $hosp->hospcode }}</code></td>
                                                        <td>
                                                            @php($version = $hosxpVersions[$hosp->hospcode] ?? '')
                                                            <select class="form-select form-select-sm hosxp-version"
                                                                    data-url="{{ route('manage.settings.hospitals.hosxp-version', $hosp->hospcode) }}"
                                                                    data-saved="{{ $version }}"
                                                                    aria-label="รุ่น HOSxP ของ{{ $hosp->name }}"
                                                                    @disabled(!$hosxpVersionReady)>
                                                                <option value="" @selected($version === '')>-- ยังไม่ระบุ --</option>
                                                                <option value="v3" @selected($version === 'v3')>HOSxP V3</option>
                                                                <option value="xe4" @selected($version === 'xe4')>HOSxP XE4</option>
                                                            </select>
                                                        </td>
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        @unless($hosxpVersionReady)
                                            <div class="small text-danger mt-2">กรุณากดปุ่ม Upgrade Structure ก่อนจึงจะเลือกรุ่น HOSxP ได้</div>
                                        @endunless
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Tab 2: ข้อมูลประเภทเตียง --}}
                <div class="tab-pane fade" id="beds" role="tabpanel" aria-labelledby="beds-tab">
                    <div style="max-width: 900px;">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div>
                                <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-bed text-blue me-2"></i> จัดการข้อมูลประเภทเตียง (IPD Bed Type)</h5>
                                <span class="text-secondary small">เพิ่ม ลบ หรือแก้ไขรหัสและรายชื่อประเภทเตียงของระบบ IPD</span>
                            </div>
                            <button type="button" class="btn btn-primary px-4 py-2 fw-bold text-white shadow-sm" data-bs-toggle="modal" data-bs-target="#addBedModal" style="border-radius: 12px; background: linear-gradient(135deg, #0d6efd 0%, #21c08b 100%); border: none;">
                                <i class="fa-solid fa-plus me-2"></i> เพิ่มประเภทเตียง
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100" id="bedsTable">
                            <thead>
                                <tr class="text-secondary" style="font-size: 0.9rem;">
                                    <th style="width: 20%;">รหัสเตียง (bed_code)</th>
                                    <th style="width: 50%;">ชื่อประเภทเตียง (bed_name)</th>
                                    <th style="width: 15%;">หน่วย (unit)</th>
                                    <th style="width: 15%;" class="text-end">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($bedTypes as $bed)
                                <tr>
                                    <td class="fw-bold text-dark">{{ $bed->bed_code }}</td>
                                    <td class="fw-semibold">{{ $bed->bed_name }}</td>
                                    <td>
                                        <span class="badge bg-light text-secondary border px-3 py-2 rounded-3" style="font-size: 0.85rem;">{{ $bed->unit }}</span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-2">
                                            <button type="button" class="btn btn-sm btn-light border edit-bed-btn" 
                                                    data-code="{{ $bed->bed_code }}" 
                                                    data-name="{{ $bed->bed_name }}" 
                                                    data-unit="{{ $bed->unit }}"
                                                    style="border-radius: 8px;"
                                                    aria-label="Edit Bed Type">
                                                <i class="fa-solid fa-pen-to-square text-primary"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-light border delete-bed-btn" 
                                                    data-code="{{ $bed->bed_code }}" 
                                                    data-name="{{ $bed->bed_name }}"
                                                    style="border-radius: 8px;"
                                                    aria-label="Delete Bed Type">
                                                <i class="fa-solid fa-trash-can text-danger"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Tab 3: ตั้งค่าระบบ Login --}}
                <div class="tab-pane fade" id="moph" role="tabpanel" aria-labelledby="moph-tab">
                    <div style="max-width: 900px;">
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <div class="p-3 bg-success bg-opacity-10 text-success rounded-3" style="font-size: 1.8rem; width: 56px; height: 56px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                <i class="fa-solid fa-shield-halved"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-1 text-dark">ตั้งค่าระบบ Login (Provider ID & 2FA หมอพร้อม)</h5>
                                <span class="text-secondary small">กำหนดการเชื่อมต่อ API ของกระทรวงสาธารณสุข สำหรับระบบยืนยันตัวตน Provider ID / Health ID และระบบ 2FA OTP ผ่านหมอพร้อม</span>
                            </div>
                        </div>

                        <form id="mophSettingsForm">
                            @csrf
                            <div class="p-4 bg-light rounded-4 border mb-4">
                                {{-- Toggle Active --}}
                                <div class="mb-4 pb-3 border-bottom">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-1">เปิดใช้งานการเข้าสู่ระบบด้วย Provider ID</h6>
                                            <span class="text-secondary small">เมื่อเปิดใช้งาน หน้าต่าง Login Modal จะแสดงปุ่มและโลโก้ Provider ID เพื่อเข้าสู่ระบบผ่าน MOPH Health ID</span>
                                        </div>
                                        <div class="form-check form-switch fs-4">
                                            <input class="form-check-input" type="checkbox" name="provider_id_active" id="provider_id_active" value="Y" {{ ($mophSettings['provider_id_active'] ?? 'Y') === 'Y' ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                </div>

                                {{-- Health ID Credentials (2 Fields) --}}
                                <h6 class="fw-bold text-dark mb-3"><i class="fa-solid fa-shield-heart text-success me-2"></i> ข้อมูล Health ID (MOPH IDP)</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold text-secondary small">Health ID Client ID <span class="text-danger">*</span></label>
                                        <input type="text" name="health_id_client_id" class="form-control" value="{{ $mophSettings['health_id_client_id'] ?? '' }}" placeholder="กรอก Health ID Client ID" style="border-radius: 12px; padding: 0.6rem 0.8rem;">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold text-secondary small">Health ID Client Secret <span class="text-danger">*</span></label>
                                        <input type="password" name="health_id_client_secret" class="form-control" value="" autocomplete="new-password" placeholder="{{ !empty($mophSettings['has_health_id_client_secret']) ? 'บันทึกไว้แล้ว (เว้นว่างไว้หากไม่ต้องการเปลี่ยน)' : 'กรอก Health ID Client Secret' }}" style="border-radius: 12px; padding: 0.6rem 0.8rem;">
                                    </div>
                                </div>

                                {{-- Provider ID API Credentials (2 Fields) --}}
                                <h6 class="fw-bold text-dark mb-3"><i class="fa-solid fa-user-doctor text-primary me-2"></i> ข้อมูล Provider ID API (provider.id.th)</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold text-secondary small">Provider ID Client ID <span class="text-danger">*</span></label>
                                        <input type="text" name="provider_id_client_id" class="form-control" value="{{ $mophSettings['provider_id_client_id'] ?? '' }}" placeholder="กรอก Provider ID Client ID" style="border-radius: 12px; padding: 0.6rem 0.8rem;">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold text-secondary small">Provider ID Secret Key <span class="text-danger">*</span></label>
                                        <input type="password" name="provider_id_secret_key" class="form-control" value="" autocomplete="new-password" placeholder="{{ !empty($mophSettings['has_provider_id_secret_key']) ? 'บันทึกไว้แล้ว (เว้นว่างไว้หากไม่ต้องการเปลี่ยน)' : 'กรอก Provider ID Secret Key' }}" style="border-radius: 12px; padding: 0.6rem 0.8rem;">
                                    </div>
                                </div>

                                {{-- Callback URL Info Display (Auto-generated / Read-only) --}}
                                <div class="p-3 bg-white rounded-3 border border-dashed mb-4">
                                    <div class="row align-items-center g-2">
                                        <div class="col-lg-5">
                                            <div class="fw-bold text-dark small"><i class="fa-solid fa-link text-primary me-1"></i> Health ID Redirect URI (Callback URL)</div>
                                            <div class="text-secondary" style="font-size: 0.8rem;">(ระบบสร้างให้อัตโนมัติ ไม่ต้องกรอก ใช้คัดลอกไปลงทะเบียนกับ สป.สธ.)</div>
                                        </div>
                                        <div class="col-lg-7">
                                            <div class="input-group">
                                                <code class="form-control bg-light text-break d-flex align-items-center py-2 px-3" id="health_id_callback_display" style="color: #0d6efd; font-size: 0.85rem; border-radius: 10px 0 0 10px;">{{ url('/auth/health-id/callback') }}</code>
                                                <button class="btn btn-outline-primary px-3 fw-bold copy-api-btn" data-target="health_id_callback_display" type="button" style="border-radius: 0 10px 10px 0; font-size: 0.85rem;">
                                                    <i class="fa-solid fa-copy me-1"></i> คัดลอก URL
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- 2FA MOPH Alert (หมอพร้อม App & Line OA) Section --}}
                                <div class="pt-4 border-top">
                                    <div class="mb-4 pb-3 border-bottom">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="fw-bold text-dark mb-1"><i class="fa-solid fa-shield-halved text-success me-2"></i> เปิดใช้งานการยืนยันตัวตน 2 ขั้นตอน (2FA หมอพร้อม)</h6>
                                                <span class="text-secondary small">เมื่อเปิดใช้งาน สมาชิกที่เข้าสู่ระบบด้วยรหัสผ่านจะต้องยืนยันรหัส OTP 6 หลักที่ส่งแจ้งเตือนเข้า <strong>แอปพลิเคชันหมอพร้อม</strong> และ <strong>LINE OA หมอพร้อม</strong></span>
                                            </div>
                                            <div class="form-check form-switch fs-4">
                                                <input class="form-check-input" type="checkbox" name="moph_alert_active" id="moph_alert_active" value="Y" {{ ($mophSettings['moph_alert_active'] ?? 'N') === 'Y' ? 'checked' : '' }}>
                                            </div>
                                        </div>
                                    </div>

                                    <h6 class="fw-bold text-dark mb-3"><i class="fa-solid fa-bell text-warning me-2"></i> ข้อมูล MOPH Alert API (morpromt2c.moph.go.th)</h6>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold text-secondary small">MOPH Alert Client Key</label>
                                            <input type="text" name="moph_alert_client_id" class="form-control" value="{{ $mophSettings['moph_alert_client_id'] ?? '' }}" placeholder="กรอก MOPH Alert Client Key" style="border-radius: 12px; padding: 0.6rem 0.8rem;">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold text-secondary small">MOPH Alert Secret Key</label>
                                            <input type="password" name="moph_alert_client_secret" class="form-control" value="" autocomplete="new-password" placeholder="{{ !empty($mophSettings['has_moph_alert_client_secret']) ? 'บันทึกไว้แล้ว (เว้นว่างไว้หากไม่ต้องการเปลี่ยน)' : 'กรอก MOPH Alert Secret Key' }}" style="border-radius: 12px; padding: 0.6rem 0.8rem;">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="text-end">
                                <button type="submit" class="btn btn-primary px-4 py-2.5 fw-bold text-white shadow-sm" style="border-radius: 12px; background: linear-gradient(135deg, #18a573 0%, #21c08b 100%); border: none;">
                                    <i class="fa-solid fa-floppy-disk me-2"></i> บันทึกการตั้งค่า
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Tab 4: ปฏิทินวันหยุด --}}
                @include('admin.settings_holiday')

                {{-- Tab 5: สำรองข้อมูล --}}
                @include('admin.settings_backup')

                {{-- Tab 6: Log ระบบ --}}
                @include('admin.settings_log')
            </div> {{-- End tab-content --}}

            </div>
        </div>
    </div>
</div>

@include('admin.settings_backup_forms')
@include('admin.settings_log_modal')

{{-- Add Bed Type Modal --}}
<div class="modal fade" id="addBedModal" tabindex="-1" aria-labelledby="addBedModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 22px; background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(15px); border: 1px solid rgba(33, 192, 139, 0.25);">
            <form id="addBedForm">
                @csrf
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h4 class="modal-title fw-bold" id="addBedModalLabel" style="background: linear-gradient(135deg, #0d6efd 0%, #21c08b 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">เพิ่มประเภทเตียงใหม่</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-secondary" style="font-size: 0.9rem;">รหัสเตียง (bed_code)</label>
                        <input type="text" name="bed_code" class="form-control" required placeholder="เช่น B01" style="border-radius: 12px; border-color: rgba(33, 192, 139, 0.25); padding: 0.6rem 0.8rem; box-shadow: none;">
                        <div class="form-text text-muted">ความยาวไม่เกิน 6 ตัวอักษร และต้องไม่ซ้ำกับที่มีอยู่แล้ว</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-secondary" style="font-size: 0.9rem;">ชื่อประเภทเตียง (bed_name)</label>
                        <input type="text" name="bed_name" class="form-control" required placeholder="กรอกชื่อประเภทเตียง" style="border-radius: 12px; border-color: rgba(33, 192, 139, 0.25); padding: 0.6rem 0.8rem; box-shadow: none;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-secondary" style="font-size: 0.9rem;">หน่วย (unit)</label>
                        <input type="text" name="unit" class="form-control" required placeholder="เช่น เตียง" style="border-radius: 12px; border-color: rgba(33, 192, 139, 0.25); padding: 0.6rem 0.8rem; box-shadow: none;">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 pb-4 px-4">
                    <button type="submit" class="btn btn-primary w-100 py-2.5 fw-bold text-white shadow-sm" style="border-radius: 12px; background: linear-gradient(135deg, #0d6efd 0%, #21c08b 100%); border: none;">บันทึกข้อมูล</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Bed Type Modal --}}
<div class="modal fade" id="editBedModal" tabindex="-1" aria-labelledby="editBedModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 22px; background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(15px); border: 1px solid rgba(13, 110, 253, 0.25);">
            <form id="editBedForm">
                @csrf
                @method('PUT')
                <input type="hidden" name="bed_code" id="editBedCode">
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h4 class="modal-title fw-bold" id="editBedModalLabel" style="background: linear-gradient(135deg, #0d6efd 0%, #0d6efd 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">แก้ไขข้อมูลประเภทเตียง</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-secondary" style="font-size: 0.9rem;">รหัสเตียง (bed_code)</label>
                        <input type="text" id="editBedCodeDisplay" class="form-control bg-light" readonly disabled style="border-radius: 12px; padding: 0.6rem 0.8rem; box-shadow: none;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-secondary" style="font-size: 0.9rem;">ชื่อประเภทเตียง (bed_name)</label>
                        <input type="text" name="bed_name" id="editBedName" class="form-control" required placeholder="กรอกชื่อประเภทเตียง" style="border-radius: 12px; border-color: rgba(13, 110, 253, 0.25); padding: 0.6rem 0.8rem; box-shadow: none;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-secondary" style="font-size: 0.9rem;">หน่วย (unit)</label>
                        <input type="text" name="unit" id="editBedUnit" class="form-control" required placeholder="เช่น เตียง" style="border-radius: 12px; border-color: rgba(13, 110, 253, 0.25); padding: 0.6rem 0.8rem; box-shadow: none;">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 pb-4 px-4">
                    <button type="submit" class="btn btn-primary w-100 py-2.5 fw-bold text-white shadow-sm" style="border-radius: 12px; background: #0d6efd; border: none;">อัปเดตข้อมูล</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables-buttons/js/buttons.bootstrap5.min.js') }}"></script>
<script src="{{ asset('assets/vendor/jszip/jszip.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables-buttons/js/buttons.html5.min.js') }}"></script>
<script>
    $(document).ready(function() {
        // Initialize DataTable for Beds Table
        $('#bedsTable').DataTable({
            language: {
                url: "{{ asset('assets/vendor/datatables/th.json') }}"
            },
            ordering: true,
            pageLength: 10,
            // ปุ่ม Excel อยู่ขวาสุดต่อจากช่องค้นหา (f + B ในแถวบนขวา)
            dom: "<'row align-items-center mb-2'<'col-sm-6'l><'col-sm-6 d-flex justify-content-end align-items-center gap-2'fB>>" +
                 "<'row'<'col-12'tr>>" +
                 "<'row'<'col-sm-5'i><'col-sm-7'p>>",
            columnDefs: [
                { orderable: false, targets: 3 } // Disable ordering on Action column
            ],
            buttons: [{
                extend: 'excelHtml5',
                text: '<i class="fa-solid fa-file-excel me-1"></i> Excel',
                className: 'btn btn-success btn-sm px-3 fw-bold',
                title: 'ข้อมูลประเภทเตียง (IPD Bed Type)',
                filename: 'ipd_bed_types',
                exportOptions: { columns: [0, 1, 2] } // ไม่รวมคอลัมน์การจัดการ
            }]
        });

        // บันทึกรุ่น HOSxP ของแต่ละ รพ. ทันทีเมื่อเปลี่ยนค่า
        $('.hosxp-version').on('change', function() {
            const select = $(this);
            select.prop('disabled', true);

            $.ajax({
                url: select.data('url'),
                method: 'POST',
                data: {
                    _token: "{{ csrf_token() }}",
                    _method: 'PUT',
                    hosxp_version: select.val()
                },
                dataType: 'json',
                success: function(response) {
                    select.data('saved', select.val());
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: response.message,
                        showConfirmButton: false,
                        timer: 2000
                    });
                },
                error: function(xhr) {
                    // คืนค่าเดิมเมื่อบันทึกไม่สำเร็จ
                    select.val(select.data('saved'));
                    Swal.fire({
                        icon: 'error',
                        title: 'บันทึกไม่สำเร็จ',
                        text: xhr.responseJSON?.message || 'เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์'
                    });
                },
                complete: function() {
                    select.prop('disabled', false);
                }
            });
        });

        // Git Pull Process
        document.getElementById('btnGitPull').addEventListener('click', function() {
            Swal.fire({
                title: 'ต้องการปรับปรุงระบบใช่หรือไม่?',
                text: "ระบบจะทำการล้างโค้ดที่แก้ไขล่าสุดและดึงข้อมูลใหม่จาก Git (git reset & git pull)",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'ใช่, ดำเนินการเลย',
                cancelButtonText: 'ยกเลิก',
                background: 'rgba(255, 255, 255, 0.95)',
                backdrop: 'rgba(15, 23, 42, 0.3)',
                customClass: {
                    popup: 'rounded-4 border shadow-lg'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'กำลังอัปเดตระบบ...',
                        html: 'โปรดรอสักครู่ ระบบกำลังดึงโค้ดล่าสุดจาก Git และทำความสะอาดหน่วยความจำแคช...',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        allowEnterKey: false,
                        showConfirmButton: false,
                        background: 'rgba(255, 255, 255, 0.95)',
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    $.ajax({
                        url: "{{ route('manage.git-pull') }}",
                        method: 'POST',
                        data: {
                            _token: "{{ csrf_token() }}"
                        },
                        dataType: 'json',
                        success: function(response) {
                            Swal.fire({
                                title: 'อัปเดตระบบสำเร็จ!',
                                html: '<div class="text-start mt-2"><pre class="bg-dark text-light p-3 rounded-3 small" style="max-height: 250px; overflow-y: auto; white-space: pre-wrap;">' + response.message + '</pre></div>',
                                icon: 'success',
                                confirmButtonColor: '#dc3545',
                                confirmButtonText: 'ตกลง',
                                width: '600px',
                                background: 'rgba(255, 255, 255, 0.95)'
                            }).then(() => {
                                window.location.href = "{{ route('manage.settings') }}";
                            });
                        },
                        error: function(xhr) {
                            let errorMessage = 'เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์';
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                errorMessage = xhr.responseJSON.message;
                            }
                            Swal.fire({
                                title: 'อัปเดตระบบล้มเหลว',
                                html: '<div class="text-start mt-2"><pre class="bg-dark text-danger p-3 rounded-3 small" style="max-height: 250px; overflow-y: auto; white-space: pre-wrap;">' + errorMessage + '</pre></div>',
                                icon: 'error',
                                confirmButtonColor: '#dc3545',
                                confirmButtonText: 'ตกลง',
                                width: '600px',
                                background: 'rgba(255, 255, 255, 0.95)'
                            });
                        }
                    });
                }
            });
        });

        // Upgrade Structure Process
        document.getElementById('btnUpgradeStructure').addEventListener('click', function() {
            Swal.fire({
                title: 'ต้องการปรับปรุงโครงสร้างฐานข้อมูลใช่หรือไม่?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#0d6efd',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'ใช่, ดำเนินการเลย',
                cancelButtonText: 'ยกเลิก',
                background: 'rgba(255, 255, 255, 0.95)',
                backdrop: 'rgba(15, 23, 42, 0.3)',
                customClass: {
                    popup: 'rounded-4 border shadow-lg'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'กำลังอัปเกรดโครงสร้างฐานข้อมูล...',
                        html: `
                            <div class="mb-3 text-start">
                                <span id="upgrade-status-text" class="fw-semibold text-secondary" style="font-size: 0.95rem;">ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...</span>
                            </div>
                            <div class="progress mb-3" style="height: 20px; border-radius: 8px;">
                                <div id="upgrade-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%; border-radius: 8px; font-weight: bold;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>
                            </div>
                            <div class="p-3 bg-light rounded-3 border text-start" style="font-size: 0.85rem; line-height: 1.6; max-height: 200px; overflow-y: auto;">
                                <div id="upgrade-step-list" class="d-flex flex-column gap-2">
                                    <div id="step-1-status" class="text-secondary"><i class="fa-solid fa-hourglass-start me-2"></i> รอดำเนินการ ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...</div>
                                    <div id="step-2-status" class="text-secondary"><i class="fa-solid fa-hourglass-start me-2"></i> รอดำเนินการ ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน (ipd_bed_type, budget_year)...</div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-center mt-3">
                                <div class="spinner-border text-primary" role="status" style="width: 2rem; height: 2rem;">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                            </div>
                        `,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        allowEnterKey: false,
                        showConfirmButton: false,
                        background: 'rgba(255, 255, 255, 0.95)',
                        width: '550px',
                    });

                    const eventSource = new EventSource("{{ route('manage.settings.upgrade-stream') }}");
                    const progressBar = document.getElementById('upgrade-progress-bar');
                    const statusText = document.getElementById('upgrade-status-text');

                    let step1Started = false;
                    let step2Started = false;
                    let lastChanges = [];
                    let lastSeedsSummary = [];

                    eventSource.onmessage = function(event) {
                        const data = JSON.parse(event.data);
                        
                        // Update progress bar
                        progressBar.style.width = data.percent + '%';
                        progressBar.setAttribute('aria-valuenow', data.percent);
                        progressBar.innerHTML = data.percent + '%';
                        
                        // Update current status text
                        statusText.innerHTML = data.status;

                        // Save variables for completion screen
                        if (data.changes) lastChanges = data.changes;
                        if (data.seeds_summary) lastSeedsSummary = data.seeds_summary;

                        const step1Div = document.getElementById('step-1-status');
                        const step2Div = document.getElementById('step-2-status');

                        if (data.step === 1) {
                            if (!step1Started) {
                                step1Started = true;
                                step1Div.className = 'text-primary fw-semibold';
                                step1Div.innerHTML = '<i class="fa-solid fa-rocket me-2"></i> เริ่มต้น ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...';
                            }
                            if (data.percent >= 70) {
                                step1Div.className = 'text-success fw-semibold';
                                let changesText = '';
                                if (lastChanges.length > 0) {
                                    changesText = ' (ปรับปรุง: ' + lastChanges.join(', ') + ')';
                                }
                                step1Div.innerHTML = '<i class="fa-solid fa-circle-check me-2"></i> ตรวจสอบโครงสร้างทุกตารางสำเร็จ' + changesText;
                            }
                        } else if (data.step === 2) {
                            step1Div.className = 'text-success fw-semibold';
                            let changesText = '';
                            if (lastChanges.length > 0) {
                                changesText = ' (ปรับปรุง: ' + lastChanges.join(', ') + ')';
                            }
                            step1Div.innerHTML = '<i class="fa-solid fa-circle-check me-2"></i> ตรวจสอบโครงสร้างทุกตารางสำเร็จ' + changesText;

                            if (!step2Started) {
                                step2Started = true;
                                step2Div.className = 'text-primary fw-semibold';
                                step2Div.innerHTML = '<i class="fa-solid fa-rocket me-2"></i> เริ่มต้น ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน (ipd_bed_type, budget_year)...';
                            }

                            if (data.percent >= 100) {
                                step2Div.className = 'text-success fw-semibold';
                                step2Div.innerHTML = '<i class="fa-solid fa-circle-check me-2"></i> นำเข้าข้อมูลพื้นฐานสำเร็จ';
                            }
                        }
                        
                        // Check if finished
                        if (data.percent >= 100) {
                            eventSource.close();

                            let changesText = 'ตรวจสอบโครงสร้างทุกตารางสำเร็จ';
                            if (lastChanges.length > 0) {
                                changesText += ' (ปรับปรุง: ' + lastChanges.join(', ') + ')';
                            }

                            let seedsText = 'นำเข้าข้อมูลพื้นฐานสำเร็จ';
                            if (lastSeedsSummary.length > 0) {
                                seedsText += ': ' + lastSeedsSummary.join(', ');
                            }

                            Swal.fire({
                                title: 'อัปเกรดโครงสร้างเสร็จสิ้น!',
                                html: `
                                    <div class="text-start mb-3">
                                        <p class="text-success fw-bold mb-2" style="font-size: 1.05rem;">การดำเนินการทุกขั้นตอนสำเร็จเรียบร้อย:</p>
                                        <ul class="ps-3 mb-0 text-secondary" style="font-size: 0.95rem; line-height: 1.8; list-style-type: disc;">
                                            <li class="mb-1">${changesText}</li>
                                            <li>${seedsText}</li>
                                        </ul>
                                    </div>
                                `,
                                icon: 'success',
                                confirmButtonColor: '#198754',
                                confirmButtonText: 'ตกลง',
                                width: '500px',
                                background: 'rgba(255, 255, 255, 0.95)',
                                customClass: {
                                    popup: 'rounded-4 border shadow-lg',
                                    confirmButton: 'px-4 py-2 fw-bold text-white rounded-3'
                                }
                            }).then(() => {
                                location.reload();
                            });
                        }
                    };

                    eventSource.onerror = function(err) {
                        eventSource.close();
                        Swal.fire({
                            title: 'เกิดข้อผิดพลาด',
                            text: 'การเชื่อมต่อเซิร์ฟเวอร์ล้มเหลว หรือเกิดข้อผิดพลาดระหว่างดำเนินการปรับปรุงโครงสร้างฐานข้อมูล',
                            icon: 'error',
                            confirmButtonColor: '#dc3545',
                            confirmButtonText: 'ตกลง'
                        });
                    };
                }
            });
        });

        // Add Bed Type Form Submission
        $('#addBedForm').on('submit', function(e) {
            e.preventDefault();
            Swal.fire({
                title: 'กำลังบันทึกข้อมูล...',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            $.ajax({
                url: "{{ route('manage.settings.bed-types.create') }}",
                method: 'POST',
                data: $(this).serialize(),
                success: function(response) {
                    Swal.fire({
                        title: 'สำเร็จ!',
                        text: response.message,
                        icon: 'success',
                        confirmButtonColor: '#18a573'
                    }).then(() => {
                        location.reload();
                    });
                },
                error: function(xhr) {
                    let err = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        err = xhr.responseJSON.message;
                    }
                    Swal.fire({
                        title: 'เกิดข้อผิดพลาด',
                        text: err,
                        icon: 'error',
                        confirmButtonColor: '#dc3545'
                    });
                }
            });
        });

        // Open Edit Bed Type Modal
        $('.edit-bed-btn').on('click', function() {
            const code = $(this).data('code');
            const name = $(this).data('name');
            const unit = $(this).data('unit');

            $('#editBedCode').val(code);
            $('#editBedCodeDisplay').val(code);
            $('#editBedName').val(name);
            $('#editBedUnit').val(unit);

            $('#editBedModal').modal('show');
        });

        // Edit Bed Type Form Submission
        $('#editBedForm').on('submit', function(e) {
            e.preventDefault();
            const code = $('#editBedCode').val();
            Swal.fire({
                title: 'กำลังอัปเดตข้อมูล...',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            $.ajax({
                url: "{{ route('manage.settings.bed-types.update', ':code') }}".replace(':code', code),
                method: 'POST',
                data: $(this).serialize(),
                success: function(response) {
                    Swal.fire({
                        title: 'สำเร็จ!',
                        text: response.message,
                        icon: 'success',
                        confirmButtonColor: '#18a573'
                    }).then(() => {
                        location.reload();
                    });
                },
                error: function(xhr) {
                    let err = 'เกิดข้อผิดพลาดในการอัปเดตข้อมูล';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        err = xhr.responseJSON.message;
                    }
                    Swal.fire({
                        title: 'เกิดข้อผิดพลาด',
                        text: err,
                        icon: 'error',
                        confirmButtonColor: '#dc3545'
                    });
                }
            });
        });

        // Delete Bed Type
        $('.delete-bed-btn').on('click', function() {
            const code = $(this).data('code');
            const name = $(this).data('name');

            Swal.fire({
                title: 'ต้องการลบใช่หรือไม่?',
                text: `คุณกำลังจะลบประเภทเตียง "${name}" (รหัส: ${code})`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'ใช่, ลบเลย',
                cancelButtonText: 'ยกเลิก'
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'กำลังลบข้อมูล...',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    $.ajax({
                        url: "{{ route('manage.settings.bed-types.delete', ':code') }}".replace(':code', code),
                        method: 'DELETE',
                        data: {
                            _token: "{{ csrf_token() }}"
                        },
                        success: function(response) {
                            Swal.fire({
                                title: 'ลบสำเร็จ!',
                                text: response.message,
                                icon: 'success',
                                confirmButtonColor: '#18a573'
                            }).then(() => {
                                location.reload();
                            });
                        },
                        error: function(xhr) {
                            let err = 'เกิดข้อผิดพลาดในการลบข้อมูล';
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                err = xhr.responseJSON.message;
                            }
                            Swal.fire({
                                title: 'เกิดข้อผิดพลาด',
                                text: err,
                                icon: 'error',
                                confirmButtonColor: '#dc3545'
                            });
                        }
                    });
                }
            });
        });

        // Copy API URL function
        $('.copy-api-btn').on('click', function() {
            let targetId = $(this).data('target');
            let textToCopy = $('#' + targetId).text();
            
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(textToCopy).then(function() {
                    Swal.fire({
                        title: 'คัดลอกสำเร็จ!',
                        text: 'คัดลอกลิงก์ API เรียบร้อยแล้ว',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    });
                }).catch(function() {
                    fallbackCopy(textToCopy);
                });
            } else {
                fallbackCopy(textToCopy);
            }
        });

        // Copy Input Value function
        $('.copy-input-btn').on('click', function() {
            let targetId = $(this).data('target');
            let textToCopy = $('#' + targetId).val();
            
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(textToCopy).then(function() {
                    Swal.fire({
                        title: 'คัดลอกสำเร็จ!',
                        text: 'คัดลอกข้อมูลเรียบร้อยแล้ว',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    });
                }).catch(function() {
                    fallbackCopy(textToCopy);
                });
            } else {
                fallbackCopy(textToCopy);
            }
        });

        // Submit MOPH Provider ID Settings Form
        $('#mophSettingsForm').on('submit', function(e) {
            e.preventDefault();
            Swal.fire({
                title: 'กำลังบันทึกข้อมูล...',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            $.ajax({
                url: "{{ route('manage.settings.moph') }}",
                method: 'POST',
                data: $(this).serialize(),
                success: function(response) {
                    Swal.fire({
                        title: 'สำเร็จ!',
                        text: response.message || 'บันทึกการตั้งค่าระบบ Login สำเร็จแล้ว',
                        icon: 'success',
                        confirmButtonColor: '#18a573',
                        confirmButtonText: 'ตกลง'
                    });
                },
                error: function(xhr) {
                    let err = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        err = xhr.responseJSON.message;
                    }
                    Swal.fire({
                        title: 'เกิดข้อผิดพลาด',
                        text: err,
                        icon: 'error',
                        confirmButtonColor: '#dc3545'
                    });
                }
            });
        });

        function fallbackCopy(textToCopy) {
            let tempInput = $('<input>');
            $('body').append(tempInput);
            tempInput.val(textToCopy).select();
            document.execCommand('copy');
            tempInput.remove();
            Swal.fire({
                title: 'คัดลอกสำเร็จ!',
                text: 'คัดลอกข้อมูลเรียบร้อยแล้ว',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            });
        }
    });
</script>
@endpush
