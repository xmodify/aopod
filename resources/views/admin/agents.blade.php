@extends('layouts.admin')

@section('title', 'จัดการ Agent โรงพยาบาล - AOPOD')
@section('header_title', 'จัดการ Agent โรงพยาบาล (AOPOD Agents)')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/vendor/flatpickr/flatpickr.min.css') }}">
<style>
.flatpickr-calendar {
    font-family: 'Inter', 'Noto Sans Thai', sans-serif !important;
    border-radius: 16px !important;
    box-shadow: 0 15px 35px rgba(0,0,0,0.15) !important;
    border: 1px solid rgba(24, 165, 115, 0.2) !important;
}
.flatpickr-day.selected, .flatpickr-day.startRange, .flatpickr-day.endRange {
    background: #18a573 !important;
    border-color: #18a573 !important;
}
.flatpickr-day:hover {
    background: rgba(24, 165, 115, 0.15) !important;
}

.custom-agent-tabs {
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
}
.custom-agent-tabs .nav-link {
    color: #475569;
    border-radius: 12px;
    transition: all 0.2s ease;
    border: 1px solid transparent;
}
.custom-agent-tabs .nav-link:hover {
    color: #0f172a;
    background-color: #f1f5f9;
}
.custom-agent-tabs .nav-link.active {
    background: linear-gradient(135deg, #18a573 0%, #128259 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 4px 14px rgba(24, 165, 115, 0.35) !important;
}

.sql-editor-container {
    background-color: #0f172a;
    border-radius: 14px;
    border: 1px solid #334155;
    overflow: hidden;
    box-shadow: 0 8px 24px rgba(0,0,0,0.12);
}
.sql-editor-header {
    background-color: #1e293b;
    border-bottom: 1px solid #334155;
    padding: 10px 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.sql-editor-textarea {
    background-color: #0f172a !important;
    color: #38bdf8 !important;
    font-family: 'Consolas', 'Monaco', 'Courier New', monospace !important;
    font-size: 0.88rem !important;
    line-height: 1.6 !important;
    border: none !important;
    border-radius: 0 !important;
    padding: 16px !important;
    resize: vertical;
    width: 100%;
}
.sql-editor-textarea:focus {
    outline: none !important;
    box-shadow: none !important;
    background-color: #0b1120 !important;
}
.tag-badge {
    cursor: pointer;
    user-select: none;
    transition: all 0.2s ease;
}
.tag-badge:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}
.master-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 600;
    border: 1px solid transparent;
    transition: all 0.15s ease;
    cursor: pointer;
    text-decoration: none;
}
.master-chip:hover {
    filter: brightness(0.95);
    transform: translateY(-1px);
}
.agent-action-menu .dropdown-item {
    font-size: 0.84rem;
    border-radius: 8px;
    margin: 0 6px;
    width: auto;
}
.agent-action-menu .dropdown-item:hover {
    background-color: #f1f5f9;
}
</style>
@endpush

@php
    $thMonths = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $fmtThaiDate = function($date) use ($thMonths) {
        if (!$date) return '-';
        $c = \Carbon\Carbon::parse($date);
        return $c->format('j') . ' ' . $thMonths[$c->month] . ' ' . ($c->year + 543);
    };
    $fmtThaiDiff = function($date) {
        if (!$date) return '';
        return \Carbon\Carbon::parse($date)->locale('th')->diffForHumans();
    };
@endphp

@section('content')
<div class="row g-4">
    <!-- Top Action Banner -->
    <div class="col-12">
        <div class="glass-card bg-white p-3 p-md-4 rounded-4 border shadow-sm">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <img src="{{ asset('images/aopod-agent-logo.png') }}" alt="AOPOD Agent" style="width: 52px; height: 52px; border-radius: 12px; box-shadow: 0 4px 12px rgba(24, 165, 115, 0.2);">
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h5 class="fw-bold text-dark mb-0">ระบบจัดการ AOPOD Agent ประจำโรงพยาบาล</h5>
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-2.5 py-1" style="font-size: 0.78rem; font-weight: 700;">
                                <i class="fa-solid fa-code-branch me-1"></i> v{{ $latestAgentVersion }}
                            </span>
                        </div>
                        <p class="text-secondary small mb-0 mt-1">ตรวจสอบสถานะการเชื่อมต่อ ดาวน์โหลดโปรแกรมติดตั้ง ปรับแต่งคำสั่ง SQL ส่วนกลาง และสั่งการดึงข้อมูลย้อนหลัง</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap justify-content-lg-end">
                    <a href="{{ route('manage.agents.download-exe') }}" class="btn btn-primary fw-bold px-3 py-2 text-nowrap" style="border-radius: 10px; background: linear-gradient(135deg, #18a573 0%, #128259 100%); border: none;">
                        <i class="fa-solid fa-download me-1"></i> ดาวน์โหลด Agent.exe (v{{ $latestAgentVersion }})
                    </a>
                    <button type="button" class="btn btn-warning text-dark fw-bold px-3 py-2 text-nowrap" onclick="handleRemoteUpdate('all', 'ทุกโรงพยาบาลในจังหวัด')" style="border-radius: 10px; background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%); border: none;">
                        <i class="fa-solid fa-cloud-arrow-up me-1"></i> อัปเดต Client ทุก รพ.
                    </button>
                    <button type="button" class="btn btn-outline-primary fw-bold px-3 py-2 text-nowrap" data-bs-toggle="modal" data-bs-target="#remoteSyncModal" data-target-hcode="all" data-target-name="ทุกโรงพยาบาลในจังหวัด" style="border-radius: 10px;">
                        <i class="fa-solid fa-paper-plane me-1"></i> สั่ง Sync ทุก รพ.
                    </button>
                    <button type="button" class="btn btn-outline-info fw-bold px-3 py-2 text-nowrap btn-clinic-setting" style="border-radius: 10px;">
                        <i class="fa-solid fa-door-open me-1"></i> ตั้งค่าคลินิก
                    </button>
                    <button type="button" class="btn btn-outline-success fw-bold px-3 py-2 text-nowrap btn-opoh-drug-setting" style="border-radius: 10px;">
                        <i class="fa-solid fa-pills me-1"></i> ตั้งค่ายา OPOH
                    </button>
                    <button type="button" class="btn btn-light border fw-bold px-3 py-2 text-nowrap" onclick="location.reload();" style="border-radius: 10px;">
                        <i class="fa-solid fa-rotate-right me-1"></i> รีเฟรช
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab Navigation -->
    <div class="col-12">
        <ul class="nav nav-pills custom-agent-tabs p-1.5 rounded-4 border shadow-sm" id="agentTabs" role="tablist">
            <li class="nav-item flex-fill" role="presentation">
                <button class="nav-link active w-100 py-3 fw-bold rounded-3 text-center" id="tab-hospitals-link" data-bs-toggle="pill" data-bs-target="#tab-hospitals" type="button" role="tab" aria-controls="tab-hospitals" aria-selected="true">
                    <i class="fa-solid fa-hospital-user me-2"></i> สถานะ Agent และ รพ. (Hospital Agents)
                    <span class="badge bg-white text-success ms-2 rounded-pill shadow-sm">{{ count(array_filter($agentList, fn($a) => $a['is_online'])) }} / {{ count($agentList) }} ออนไลน์</span>
                </button>
            </li>
            <li class="nav-item flex-fill" role="presentation">
                <button class="nav-link w-100 py-3 fw-bold rounded-3 text-center" id="tab-queries-link" data-bs-toggle="pill" data-bs-target="#tab-queries" type="button" role="tab" aria-controls="tab-queries" aria-selected="false">
                    <i class="fa-solid fa-code me-2"></i> คำสั่ง SQL ดึงข้อมูลส่วนกลาง (Remote Query Engine)
                    <span class="badge bg-warning text-dark ms-2 rounded-pill shadow-sm" id="badgeQueriesVersionNav">{{ $queriesVersion }}</span>
                </button>
            </li>
            <li class="nav-item flex-fill" role="presentation">
                <button class="nav-link w-100 py-3 fw-bold rounded-3 text-center" id="tab-schedules-link" data-bs-toggle="pill" data-bs-target="#tab-schedules" type="button" role="tab" aria-controls="tab-schedules" aria-selected="false">
                    <i class="fa-solid fa-clock me-2"></i> ตั้งเวลาส่งข้อมูลอัตโนมัติ (Schedule Policy)
                    <span class="badge bg-primary text-white ms-2 rounded-pill shadow-sm" id="badgeScheduleInterval">
                        ทุก {{ $globalSchedule->interval_hours ?? 1 }} ชม. (นาทีที่ {{ $globalSchedule->start_minute ?? 15 }})
                    </span>
                </button>
            </li>
        </ul>
    </div>

    <!-- Tab Content -->
    <div class="col-12">
        <div class="tab-content" id="agentTabsContent">
            
            <!-- TAB 1: HOSPITAL AGENTS LIST -->
            <div class="tab-pane fade show active" id="tab-hospitals" role="tabpanel" aria-labelledby="tab-hospitals-link">
                <div class="glass-card bg-white p-4 rounded-4 border shadow-sm">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="fa-solid fa-hospital text-success me-2"></i> รายชื่อโรงพยาบาลและสถานะ Agent ({{ count($agentList) }} แห่ง)
                        </h6>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-secondary bg-opacity-10 text-secondary px-3 py-1.5 rounded-pill">
                                ออนไลน์: {{ count(array_filter($agentList, fn($a) => $a['is_online'])) }} แห่ง
                            </span>
                            <button type="button" class="btn btn-success btn-sm rounded-pill px-3" onclick="exportAgentsTableToExcel()">
                                <i class="bi bi-file-earmark-excel"></i> Excel
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table id="agentHospitalsTable" class="table table-hover align-middle mb-0" style="border-collapse: separate; border-spacing: 0 8px;">
                            <thead class="table-light">
                                <tr class="text-secondary small">
                                    <th class="border-0 rounded-start js-sort-th" data-sort-key="sortHcode">รหัส / โรงพยาบาล<i class="js-sort-icon fa-solid fa-sort"></i></th>
                                    <th class="border-0 text-center js-sort-th" data-sort-key="sortOnline" data-sort-type="num">สถานะ Agent / A-EMR<i class="js-sort-icon fa-solid fa-sort"></i></th>
                                    <th class="border-0 js-sort-th" data-sort-key="sortOpd">ข้อมูล OPD ล่าสุด<i class="js-sort-icon fa-solid fa-sort"></i></th>
                                    <th class="border-0 js-sort-th" data-sort-key="sortIpd">ข้อมูล IPD ล่าสุด<i class="js-sort-icon fa-solid fa-sort"></i></th>
                                    <th class="border-0 js-sort-th" data-sort-key="sortMaster" data-sort-type="num">ข้อมูลพื้นฐาน (Master)<i class="js-sort-icon fa-solid fa-sort"></i></th>
                                    <th class="border-0 text-center rounded-end" style="width: 120px;">จัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($agentList as $item)
                                <tr class="bg-light bg-opacity-50 shadow-sm" style="border-radius: 12px;"
                                    data-sort-hcode="{{ $item['hcode'] }} {{ $item['name'] }}"
                                    data-sort-online="{{ $item['is_online'] ? 1 : 0 }}"
                                    data-sort-opd="{{ $item['last_opd_date'] ? \Carbon\Carbon::parse($item['last_opd_date'])->format('Y-m-d') : '' }}"
                                    data-sort-ipd="{{ $item['last_ipd_date'] ? \Carbon\Carbon::parse($item['last_ipd_date'])->format('Y-m-d') : '' }}"
                                    data-sort-master="{{ (int)$item['clinic_dep_total'] + (int)$item['drug_total'] + (int)$item['lab_total'] + (int)$item['pttype_total'] + (int)$item['doctor_total'] }}"
                                    data-export-hcode="{{ $item['hcode'] }}"
                                    data-export-name="{{ $item['name'] }}"
                                    data-export-beds="{{ $item['hospital']->bed_qty ?? 30 }}"
                                    data-export-status="{{ $item['is_online'] ? 'ออนไลน์ (v' . ($item['heartbeat']['version'] ?? '1.0.0') . ')' : 'ยังไม่เชื่อมต่อ' }}"
                                    data-export-aemr="{{ $item['is_online'] ? 'Zero-Port Active (' . ($item['heartbeat']['ip'] ?? '127.0.0.1') . ')' : 'รอ Heartbeat' . (!empty($item['heartbeat']['ip']) ? ' (IP ล่าสุด: ' . $item['heartbeat']['ip'] . ')' : '') }}"
                                    data-export-opd="{{ $item['last_opd_date'] ? $fmtThaiDate($item['last_opd_date']) : '-' }}"
                                    data-export-ipd="{{ $item['last_ipd_date'] ? $fmtThaiDate($item['last_ipd_date']) : '-' }}"
                                    data-export-master="ห้องตรวจ {{ $item['clinic_dep_total'] }} (จับคู่ {{ $item['clinic_dep_mapped'] }}) | ยา {{ $item['drug_total'] }} | Lab {{ $item['lab_total'] }} | สิทธิ {{ $item['pttype_total'] }} | แพทย์ {{ $item['doctor_total'] }}">
                                    <td class="py-3 px-3">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <div class="p-2 bg-white rounded-3 border text-primary fw-bold" style="width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; font-size: 0.9rem;">
                                                {{ $item['hcode'] }}
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark">{{ $item['name'] }}</div>
                                                <div class="text-secondary" style="font-size: 0.78rem;">เตียง: {{ $item['hospital']->bed_qty ?? 30 }} เตียง</div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Live Status + A-EMR Zero-Port (combined Heartbeat) -->
                                    <td class="text-center py-3">
                                        @if($item['is_online'])
                                            <span class="badge bg-success bg-opacity-10 text-success px-2.5 py-1.5 rounded-pill fw-semibold">
                                                <i class="fa-solid fa-circle" style="font-size: 0.5rem;"></i> ออนไลน์ (v{{ $item['heartbeat']['version'] ?? '1.0.0' }})
                                            </span>
                                            <div class="d-flex align-items-center justify-content-center gap-1.5 flex-wrap mt-1">
                                                <span class="badge bg-white border text-success fw-semibold px-2 py-0.5 shadow-xs" style="font-size: 0.7rem;">
                                                    <i class="fa-solid fa-bolt text-warning me-0.5"></i> Zero-Port
                                                </span>
                                                <span class="text-secondary" style="font-size: 0.71rem;">
                                                    <i class="fa-solid fa-network-wired text-muted me-0.5"></i> {{ $item['heartbeat']['ip'] ?? '127.0.0.1' }}
                                                </span>
                                            </div>
                                            @if(!empty($item['heartbeat']['hostname']))
                                                <div class="text-muted" style="font-size: 0.7rem; margin-top: 1px;">
                                                    {{ $item['heartbeat']['hostname'] }}
                                                </div>
                                            @endif
                                        @else
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary px-2.5 py-1.5 rounded-pill fw-semibold">
                                                <i class="fa-solid fa-circle text-muted" style="font-size: 0.5rem;"></i> ยังไม่เชื่อมต่อ
                                            </span>
                                            <div class="text-muted mt-1" style="font-size: 0.71rem;">
                                                <i class="fa-solid fa-clock me-0.5"></i> รอ Heartbeat
                                                @if(!empty($item['heartbeat']['ip']))
                                                    &bull; IP: {{ $item['heartbeat']['ip'] }}
                                                @endif
                                            </div>
                                        @endif

                                        @if($item['pending_task'])
                                            <div class="badge bg-warning bg-opacity-10 text-warning px-2 py-0.5 mt-1" style="font-size: 0.7rem;">
                                                <i class="fa-solid fa-spinner fa-spin me-1"></i> มีคำสั่งค้าง
                                            </div>
                                        @endif

                                        @if(!empty($item['last_error']))
                                            <div class="mt-1">
                                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-2 py-0.5 cursor-pointer btn-view-agent-status" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}" style="font-size: 0.68rem;" title="{{ $item['last_error'] }}">
                                                    <i class="fa-solid fa-triangle-exclamation text-danger me-1"></i> พบ Error
                                                </span>
                                            </div>
                                        @elseif($item['hcode'] === '10703' && $item['last_opd_date'] && strtotime($item['last_opd_sync']) < strtotime('-7 days'))
                                            <div class="mt-1">
                                                <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 rounded-pill px-2 py-0.5 cursor-pointer btn-view-agent-status" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}" style="font-size: 0.68rem;" title="ข้อมูล OPD หยุดซิงค์ตั้งแต่ 18 ก.ย.">
                                                    <i class="fa-solid fa-clock-rotate-left text-warning me-1"></i> OPD หยุดซิงค์
                                                </span>
                                            </div>
                                        @endif
                                    </td>

                                    <!-- OPD Sync (Thai Date) -->
                                    <td class="py-3">
                                        @if($item['last_opd_date'])
                                            <div class="fw-semibold text-dark">{{ $fmtThaiDate($item['last_opd_date']) }}</div>
                                            <div class="text-secondary" style="font-size: 0.75rem;">ซิงค์: {{ $fmtThaiDiff($item['last_opd_sync']) }}</div>
                                        @else
                                            <span class="text-muted small">- ยังไม่มีข้อมูล -</span>
                                        @endif
                                    </td>

                                    <!-- IPD Sync (Thai Date) -->
                                    <td class="py-3">
                                        @if($item['last_ipd_date'])
                                            <div class="fw-semibold text-dark">{{ $fmtThaiDate($item['last_ipd_date']) }}</div>
                                            <div class="text-secondary" style="font-size: 0.75rem;">ซิงค์: {{ $fmtThaiDiff($item['last_ipd_sync']) }}</div>
                                        @else
                                            <span class="text-muted small">- ยังไม่มีข้อมูล -</span>
                                        @endif
                                    </td>

                                    <!-- Master Data Summary (clickable chips for all 5 master_* tables) -->
                                    <td class="py-3">
                                        <div class="d-flex flex-wrap align-items-center gap-1" style="max-width: 280px;">
                                            <button type="button"
                                                class="master-chip {{ $item['clinic_dep_total'] > 0 ? 'bg-info bg-opacity-10 text-info border-info border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border-secondary border-opacity-25' }} btn-clinic-rooms"
                                                data-hcode="{{ $item['hcode'] }}"
                                                data-name="{{ $item['name'] }}"
                                                title="master_department: ห้องตรวจ Active {{ $item['clinic_dep_total'] }} ห้อง (จับคู่คลินิก {{ $item['clinic_dep_mapped'] }})">
                                                <i class="fa-solid fa-door-open"></i>
                                                <span>ห้อง {{ $item['clinic_dep_total'] > 0 ? number_format($item['clinic_dep_total']) : '-' }}</span>
                                                @if($item['clinic_dep_total'] > 0)
                                                    <span class="text-secondary fw-normal">({{ $item['clinic_dep_mapped'] }})</span>
                                                @endif
                                            </button>
                                            <button type="button"
                                                class="master-chip {{ $item['drug_total'] > 0 ? 'bg-success bg-opacity-10 text-success border-success border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border-secondary border-opacity-25' }} btn-view-master"
                                                data-master-type="drugitems"
                                                data-hcode="{{ $item['hcode'] }}"
                                                data-name="{{ $item['name'] }}"
                                                title="master_drugitems: รายการยา Active {{ number_format($item['drug_total']) }} รายการ">
                                                <i class="fa-solid fa-pills"></i>
                                                <span>ยา {{ $item['drug_total'] > 0 ? number_format($item['drug_total']) : '-' }}</span>
                                            </button>
                                            <button type="button"
                                                class="master-chip {{ $item['lab_total'] > 0 ? 'bg-primary bg-opacity-10 text-primary border-primary border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border-secondary border-opacity-25' }} btn-view-master"
                                                data-master-type="labitems"
                                                data-hcode="{{ $item['hcode'] }}"
                                                data-name="{{ $item['name'] }}"
                                                title="master_labitems: รายการ Lab & Profile Active {{ number_format($item['lab_total']) }} รายการ">
                                                <i class="fa-solid fa-flask"></i>
                                                <span>Lab {{ $item['lab_total'] > 0 ? number_format($item['lab_total']) : '-' }}</span>
                                            </button>
                                            <button type="button"
                                                class="master-chip {{ $item['pttype_total'] > 0 ? 'bg-warning bg-opacity-10 text-warning border-warning border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border-secondary border-opacity-25' }} btn-view-master"
                                                data-master-type="pttype"
                                                data-hcode="{{ $item['hcode'] }}"
                                                data-name="{{ $item['name'] }}"
                                                title="master_pttype: สิทธิการรักษา Active {{ number_format($item['pttype_total']) }} รายการ">
                                                <i class="fa-solid fa-id-card"></i>
                                                <span>สิทธิ {{ $item['pttype_total'] > 0 ? number_format($item['pttype_total']) : '-' }}</span>
                                            </button>
                                            <button type="button"
                                                class="master-chip {{ $item['doctor_total'] > 0 ? 'bg-danger bg-opacity-10 text-danger border-danger border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border-secondary border-opacity-25' }} btn-view-master"
                                                data-master-type="doctor"
                                                data-hcode="{{ $item['hcode'] }}"
                                                data-name="{{ $item['name'] }}"
                                                title="master_doctor: แพทย์/ผู้ให้บริการ Active {{ number_format($item['doctor_total']) }} รายการ">
                                                <i class="fa-solid fa-user-doctor"></i>
                                                <span>แพทย์ {{ $item['doctor_total'] > 0 ? number_format($item['doctor_total']) : '-' }}</span>
                                            </button>
                                        </div>
                                    </td>

                                    <!-- Actions (Dropdown Type B) -->
                                    <td class="text-center py-3 px-3">
                                        <div class="dropdown d-inline-block">
                                            <button type="button" class="btn btn-sm btn-light border fw-semibold dropdown-toggle agent-action-dropdown px-3 shadow-xs" data-bs-toggle="dropdown" aria-expanded="false" style="border-radius: 10px;">
                                                <i class="fa-solid fa-sliders text-secondary me-1"></i> จัดการ
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 py-2 agent-action-menu" style="min-width: 245px;">
                                                <li>
                                                    <h6 class="dropdown-header text-uppercase fw-bold text-secondary" style="font-size: 0.68rem; letter-spacing: 0.04em;">
                                                        จัดการ Agent
                                                    </h6>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2 btn-view-agent-status" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}">
                                                        <i class="fa-solid fa-file-waveform text-primary fa-fw"></i>
                                                        <span>เช็ค Log & สถานะ</span>
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" onclick="handleRemoteUpdate('{{ $item['hcode'] }}', '{{ $item['name'] }}')">
                                                        <i class="fa-solid fa-cloud-arrow-up text-warning fa-fw"></i>
                                                        <span>อัปเดต Client</span>
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2 btn-view-token" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}" data-token="{{ $item['token_api'] }}">
                                                        <i class="fa-solid fa-key text-success fa-fw"></i>
                                                        <span>ดู / คัดลอก Token</span>
                                                    </button>
                                                </li>
                                                <li><hr class="dropdown-divider my-1.5"></li>
                                                <li>
                                                    <h6 class="dropdown-header text-uppercase fw-bold text-secondary" style="font-size: 0.68rem; letter-spacing: 0.04em;">
                                                        ข้อมูลพื้นฐาน (Master Data)
                                                    </h6>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between py-2 btn-clinic-rooms" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}">
                                                        <span class="d-flex align-items-center gap-2">
                                                            <i class="fa-solid fa-door-open text-info fa-fw"></i>
                                                            <span>ห้องตรวจ (คลินิก)</span>
                                                        </span>
                                                        @if($item['clinic_dep_total'] > 0)
                                                            <span class="badge bg-info bg-opacity-10 text-info rounded-pill" style="font-size: 0.7rem;">{{ number_format($item['clinic_dep_total']) }}</span>
                                                        @endif
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between py-2 btn-view-master" data-master-type="drugitems" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}">
                                                        <span class="d-flex align-items-center gap-2">
                                                            <i class="fa-solid fa-pills text-success fa-fw"></i>
                                                            <span>รายการยา (DrugItems)</span>
                                                        </span>
                                                        @if($item['drug_total'] > 0)
                                                            <span class="badge bg-success bg-opacity-10 text-success rounded-pill" style="font-size: 0.7rem;">{{ number_format($item['drug_total']) }}</span>
                                                        @endif
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between py-2 btn-view-master" data-master-type="labitems" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}">
                                                        <span class="d-flex align-items-center gap-2">
                                                            <i class="fa-solid fa-flask text-primary fa-fw"></i>
                                                            <span>รายการ Lab & Profile</span>
                                                        </span>
                                                        @if($item['lab_total'] > 0)
                                                            <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill" style="font-size: 0.7rem;">{{ number_format($item['lab_total']) }}</span>
                                                        @endif
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between py-2 btn-view-master" data-master-type="pttype" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}">
                                                        <span class="d-flex align-items-center gap-2">
                                                            <i class="fa-solid fa-id-card text-warning fa-fw"></i>
                                                            <span>สิทธิการรักษา (Pttype)</span>
                                                        </span>
                                                        @if($item['pttype_total'] > 0)
                                                            <span class="badge bg-warning bg-opacity-10 text-warning rounded-pill" style="font-size: 0.7rem;">{{ number_format($item['pttype_total']) }}</span>
                                                        @endif
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between py-2 btn-view-master" data-master-type="doctor" data-hcode="{{ $item['hcode'] }}" data-name="{{ $item['name'] }}">
                                                        <span class="d-flex align-items-center gap-2">
                                                            <i class="fa-solid fa-user-doctor text-danger fa-fw"></i>
                                                            <span>แพทย์ / ผู้ให้บริการ</span>
                                                        </span>
                                                        @if($item['doctor_total'] > 0)
                                                            <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill" style="font-size: 0.7rem;">{{ number_format($item['doctor_total']) }}</span>
                                                        @endif
                                                    </button>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: CENTRAL REMOTE QUERY ENGINE -->
            <div class="tab-pane fade" id="tab-queries" role="tabpanel" aria-labelledby="tab-queries-link">
                <form id="agentQueriesForm">
                    @csrf
                    <div class="row g-4">
                        
                        <!-- Compact Sub-Toolbar -->
                        <div class="col-12">
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 p-2.5 px-3 bg-white rounded-3 border shadow-xs">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <button type="button" class="btn btn-sm btn-primary fw-bold py-1.5 px-3 rounded-pill shadow-xs" data-bs-toggle="modal" data-bs-target="#ppIcd10Modal" style="background: linear-gradient(135deg, #0d6efd 0%, #0b5ed7 100%); border: none;">
                                        <i class="fa-solid fa-list-check me-1.5"></i> รหัสโรค PP (<code>@{{PP_ICD10_LIST}}</code>)
                                        <span class="badge bg-white text-primary ms-1.5 rounded-pill shadow-xs" id="badgePpCount">{{ count($ppIcd10List) }} รหัส</span>
                                    </button>
                                    <span class="badge bg-light text-secondary border py-1.5 px-2.5 rounded-pill" style="font-size: 0.78rem;" title="รหัส รพ. ประจำเครื่อง สำหรับระบุ In-CUP">
                                        <code>@{{HOSPCODE}}</code> = รหัส รพ. ประจำเครื่อง (In-CUP)
                                    </span>
                                    <span class="badge bg-light text-secondary border py-1.5 px-2.5 rounded-pill" style="font-size: 0.78rem;" title="รหัส รพ. ทั้งหมดในจังหวัด สำหรับแยกในจังหวัด/ต่างอำเภอ และต่างจังหวัด">
                                        <code>@{{PROVINCE_HOSPCODES}}</code> = รหัส รพ. ในจังหวัด
                                    </span>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                    <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-2.5 py-1" style="font-size: 0.75rem;">
                                        <i class="fa-solid fa-bolt me-1"></i> Hot-Reload
                                    </span>
                                    <span class="badge bg-light text-secondary border rounded-pill px-2.5 py-1" style="font-size: 0.75rem;">
                                        เวอร์ชัน: <b class="text-dark font-monospace" id="badgeQueriesVersion">{{ $queriesVersion }}</b>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- 1. OPD Query Editor -->
                        <div class="col-12">
                            <div class="glass-card bg-white p-4 rounded-4 border shadow-sm">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <h6 class="fw-bold text-dark mb-0">
                                            <i class="fa-solid fa-stethoscope text-primary me-2"></i> 1. คำสั่ง SQL สรุปผู้ป่วยนอก (OPD Query)
                                        </h6>
                                        <small class="text-secondary">ใช้ดึงข้อมูลสถิติผู้ป่วยนอก รายรับ และการส่งต่อ รายวันจากตาราง <code>ovst</code>, <code>vn_stat</code>, <code>referin</code>, <code>referout</code></small>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="copyTextarea('query_opd')">
                                        <i class="fa-solid fa-copy me-1"></i> คัดลอก SQL
                                    </button>
                                </div>

                                <div class="sql-editor-container mt-2">
                                    <div class="sql-editor-header text-secondary small">
                                        <span><i class="fa-solid fa-file-code text-primary me-1"></i> query_opd.sql</span>
                                        <span class="text-muted" style="font-size: 0.75rem;">พารามิเตอร์: <code>(startDate, endDate) x 4</code></span>
                                    </div>
                                    <textarea name="query_opd" id="query_opd" class="sql-editor-textarea" rows="14" required>{{ $queries['opd'] }}</textarea>
                                </div>
                            </div>
                        </div>

                        <!-- 2. IPD Query Editor -->
                        <div class="col-12">
                            <div class="glass-card bg-white p-4 rounded-4 border shadow-sm">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <h6 class="fw-bold text-dark mb-0">
                                            <i class="fa-solid fa-bed text-success me-2"></i> 2. คำสั่ง SQL สรุปผู้ป่วยใน (IPD Query)
                                        </h6>
                                        <small class="text-secondary">ใช้ดึงข้อมูลสถิติผู้ป่วยใน วันนอน อัตราครองเตียง CMI และรายรับ รายวันจากตาราง <code>ipt</code>, <code>an_stat</code></small>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="copyTextarea('query_ipd')">
                                        <i class="fa-solid fa-copy me-1"></i> คัดลอก SQL
                                    </button>
                                </div>

                                <div class="sql-editor-container mt-2">
                                    <div class="sql-editor-header text-secondary small">
                                        <span><i class="fa-solid fa-file-code text-success me-1"></i> query_ipd.sql</span>
                                        <span class="text-muted" style="font-size: 0.75rem;">พารามิเตอร์: <code>(bedQty, startDate, endDate)</code></span>
                                    </div>
                                    <textarea name="query_ipd" id="query_ipd" class="sql-editor-textarea" rows="12" required>{{ $queries['ipd'] }}</textarea>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Refer Query Editor -->
                        <div class="col-12 col-lg-6">
                            <div class="glass-card bg-white p-4 rounded-4 border shadow-sm h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0">
                                                <i class="fa-solid fa-truck-medical text-danger me-2"></i> 3. คำสั่ง SQL ส่งต่อผู้ป่วย (Refer Query)
                                            </h6>
                                            <small class="text-secondary">ใช้ดึงยอด Refer In / Refer Out / Refer Back จากตาราง <code>referout</code>, <code>referin</code>, <code>refer_reply</code></small>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-2.5" onclick="copyTextarea('query_refer')">
                                            <i class="fa-solid fa-copy"></i>
                                        </button>
                                    </div>

                                    <div class="sql-editor-container mt-2">
                                        <div class="sql-editor-header text-secondary small">
                                            <span><i class="fa-solid fa-file-code text-danger me-1"></i> query_refer.sql</span>
                                            <span class="text-muted" style="font-size: 0.75rem;">พารามิเตอร์: <code>(startDate, endDate) x 2</code></span>
                                        </div>
                                        <textarea name="query_refer" id="query_refer" class="sql-editor-textarea" rows="10" required>{{ $queries['refer'] ?? '' }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 4. Operation Query Editor -->
                        <div class="col-12 col-lg-6">
                            <div class="glass-card bg-white p-4 rounded-4 border shadow-sm h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0">
                                                <i class="fa-solid fa-heart-pulse text-purple me-2"></i> 4. คำสั่ง SQL ผ่าตัด (Operation Query)
                                            </h6>
                                            <small class="text-secondary">ใช้ดึงยอดการทำหัตถการผ่าตัดจากตาราง <code>operation_list</code></small>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-2.5" onclick="copyTextarea('query_operation')">
                                            <i class="fa-solid fa-copy"></i>
                                        </button>
                                    </div>

                                    <div class="sql-editor-container mt-2">
                                        <div class="sql-editor-header text-secondary small">
                                            <span><i class="fa-solid fa-file-code text-purple me-1"></i> query_operation.sql</span>
                                            <span class="text-muted" style="font-size: 0.75rem;">พารามิเตอร์: <code>(startDate, endDate)</code></span>
                                        </div>
                                        <textarea name="query_operation" id="query_operation" class="sql-editor-textarea" rows="10" required>{{ $queries['operation'] ?? '' }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 5. Bed Total Query Editor -->
                        <div class="col-12 col-lg-6">
                            <div class="glass-card bg-white p-4 rounded-4 border shadow-sm h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0">
                                                <i class="fa-solid fa-chart-pie text-info me-2"></i> 5. คำสั่งเตียงรวม รพ. (Bed Total)
                                            </h6>
                                            <small class="text-secondary">ดึงจำนวนเตียงที่เปิดใช้และเตียงครอง Real-time</small>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-2.5" onclick="copyTextarea('query_bed_total')">
                                            <i class="fa-solid fa-copy"></i>
                                        </button>
                                    </div>

                                    <div class="sql-editor-container mt-2">
                                        <div class="sql-editor-header text-secondary small">
                                            <span><i class="fa-solid fa-file-code text-info me-1"></i> query_bed_total.sql</span>
                                            <span class="text-muted" style="font-size: 0.75rem;">พารามิเตอร์: <code>(bedQty)</code></span>
                                        </div>
                                        <textarea name="query_bed_total" id="query_bed_total" class="sql-editor-textarea" rows="9" required>{{ $queries['bed_total'] }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 6. Bed Department Query Editor -->
                        <div class="col-12 col-lg-6">
                            <div class="glass-card bg-white p-4 rounded-4 border shadow-sm h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0">
                                                <i class="fa-solid fa-building-user text-warning me-2"></i> 6. คำสั่งเตียงแยกแผนก (Bed Department)
                                            </h6>
                                            <small class="text-secondary">ดึงเตียงและผู้ป่วยครองแยกตาม <code>export_code</code></small>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-2.5" onclick="copyTextarea('query_bed_dep')">
                                            <i class="fa-solid fa-copy"></i>
                                        </button>
                                    </div>

                                    <div class="sql-editor-container mt-2">
                                        <div class="sql-editor-header text-secondary small">
                                            <span><i class="fa-solid fa-file-code text-warning me-1"></i> query_bed_dep.sql</span>
                                            <span class="text-muted" style="font-size: 0.75rem;">พารามิเตอร์: <code>none</code></span>
                                        </div>
                                        <textarea name="query_bed_dep" id="query_bed_dep" class="sql-editor-textarea" rows="9" required>{{ $queries['bed_dep'] }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Action Bar -->
                        <div class="col-12">
                            <div class="glass-card bg-white p-4 rounded-4 border shadow-sm">
                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
                                    <div class="d-flex align-items-center gap-2">
                                        <button type="button" class="btn btn-outline-danger px-4 py-2.5 fw-bold" id="btnResetQueries" style="border-radius: 12px;">
                                            <i class="fa-solid fa-rotate-left me-1"></i> คืนค่าคำสั่ง SQL มาตรฐาน
                                        </button>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <button type="submit" class="btn btn-primary px-5 py-2.5 fw-bold" id="btnSaveQueries" style="border-radius: 12px; background: linear-gradient(135deg, #18a573 0%, #128259 100%); border: none; box-shadow: 0 4px 15px rgba(24, 165, 115, 0.35);">
                                            <i class="fa-solid fa-floppy-disk me-2"></i> บันทึกและกระจายคำสั่ง SQL ไปยัง Agent ทุก รพ.
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </form>
            </div>

            <!-- TAB 3: AGENT SCHEDULE POLICY -->
            <div class="tab-pane fade" id="tab-schedules" role="tabpanel" aria-labelledby="tab-schedules-link">
                <div class="row justify-content-center">
                    <div class="col-12 col-xl-10">
                        <div class="glass-card bg-white p-4 p-md-5 rounded-4 border shadow-sm">
                            <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
                                <div class="p-3 rounded-3" style="background: rgba(14, 165, 233, 0.1); color: #0284c7; font-size: 1.35rem;">
                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold text-dark mb-1">ตั้งเวลาส่งข้อมูลอัตโนมัติ (Schedule Policy)</h5>
                                    <p class="text-secondary small mb-0">กำหนดรอบเวลาที่ AOPOD Agent แต่ละโรงพยาบาลจะส่งข้อมูลเข้าสู่ระบบโดยอัตโนมัติ</p>
                                </div>
                            </div>

                            <form id="formGlobalSchedule">
                                @csrf
                                <input type="hidden" name="hospcode" value="ALL">

                                <!-- หมวดที่ 1: รอบส่งข้อมูล (รายชั่วโมง) -->
                                <div class="p-4 rounded-4 border mb-4" style="background: #f8fafc;">
                                    <div class="d-flex align-items-center gap-2 mb-3">
                                        <span class="badge bg-primary px-3 py-1.5 rounded-pill fs-6 fw-bold">หมวดที่ 1</span>
                                        <h6 class="fw-bold text-dark mb-0 fs-5">รอบส่งข้อมูล (รายชั่วโมง)</h6>
                                    </div>

                                    <div class="row g-3 mb-4">
                                        <div class="col-12 col-md-6">
                                            <label class="form-label fw-bold text-dark small">ความถี่การทำงาน:</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-white"><i class="fa-solid fa-hourglass-half text-primary"></i></span>
                                                <select class="form-select fw-bold" name="interval_hours" id="selectIntervalHours">
                                                    @foreach([1, 2, 3, 4, 6, 8, 12] as $h)
                                                    <option value="{{ $h }}" {{ ($globalSchedule->interval_hours ?? 1) == $h ? 'selected' : '' }}>ทำงานทุกๆ {{ $h }} ชั่วโมง</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <label class="form-label fw-bold text-dark small">เวลาเริ่มทำงาน:</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-white"><i class="fa-solid fa-clock text-primary"></i></span>
                                                <span class="input-group-text bg-light text-secondary">เริ่มที่นาทีที่</span>
                                                <input type="number" class="form-control text-center fw-bold" name="start_minute" id="inputStartMinute" min="0" max="59" value="{{ $globalSchedule->start_minute ?? 10 }}" style="max-width: 80px;">
                                                <span class="input-group-text bg-light text-secondary">น.</span>
                                            </div>
                                            <div class="form-text text-muted small mt-1">
                                                ตัวอย่าง: แนะนำนาทีที่ 10 (01:10, 02:10, ...) เพื่อไม่ให้ชนกับรอบหมวดที่ 2 (ทุก 15 นาที)
                                            </div>
                                            <div class="alert alert-warning py-1.5 px-2.5 small mt-2 mb-0 d-none" id="scheduleCollisionWarning">
                                                <i class="fa-solid fa-triangle-exclamation me-1"></i>
                                                <span id="scheduleCollisionText"></span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Sub-items under Category 1 -->
                                    <div class="p-3 bg-white rounded-3 border d-flex flex-column gap-3">
                                        <!-- 1. OPD / Waiting / Refer / Operation / OPOH -->
                                        <div>
                                            <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-1">
                                                <label class="form-label fw-bold text-dark mb-0">
                                                    <i class="fa-solid fa-stethoscope text-primary me-1.5"></i> 1. ข้อมูลผู้ป่วยนอกและบริการรายวัน
                                                </label>
                                                <div class="d-flex gap-1">
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputOpdDaysBack').val(3)">3 วัน</button>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputOpdDaysBack').val(5)">5 วัน</button>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputOpdDaysBack').val(7)">7 วัน</button>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputOpdDaysBack').val(10)">10 วัน</button>
                                                </div>
                                            </div>
                                            <div class="small text-secondary mb-2">
                                                ส่งในรอบนี้: <strong>OPD</strong>, <strong>ระยะเวลารอคอย (OPD/ER)</strong>, <strong>ส่งต่อ (Refer)</strong>, <strong>ผ่าตัด (Operation)</strong> และ <strong>OPOH (OPD/ผ่าตัด)</strong>
                                            </div>
                                            <div class="input-group" style="max-width: 240px;">
                                                <span class="input-group-text bg-light">ดึงย้อนหลัง</span>
                                                <input type="number" class="form-control fw-bold text-center" name="opd_days_back" id="inputOpdDaysBack" min="1" max="365" value="{{ $globalSchedule->opd_days_back ?? 5 }}">
                                                <span class="input-group-text bg-light">วัน</span>
                                            </div>
                                        </div>

                                        <hr class="my-1 border-light">

                                        <!-- 2. IPD -->
                                        <div>
                                            <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-1">
                                                <label class="form-label fw-bold text-dark mb-0">
                                                    <i class="fa-solid fa-bed-pulse text-info me-1.5"></i> 2. ข้อมูลผู้ป่วยใน (IPD - รอสรุปชาร์จ & CMI / OPOH IPD)
                                                </label>
                                                <div class="d-flex gap-1">
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputIpdDaysBack').val(15)">15 วัน</button>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputIpdDaysBack').val(30)">30 วัน</button>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputIpdDaysBack').val(45)">45 วัน</button>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" onclick="$('#inputIpdDaysBack').val(60)">60 วัน</button>
                                                </div>
                                            </div>
                                            <div class="input-group" style="max-width: 240px;">
                                                <span class="input-group-text bg-light">ดึงย้อนหลัง</span>
                                                <input type="number" class="form-control fw-bold text-center" name="ipd_days_back" id="inputIpdDaysBack" min="1" max="365" value="{{ $globalSchedule->ipd_days_back ?? 30 }}">
                                                <span class="input-group-text bg-light">วัน</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- หมวดที่ 2: รอบส่งข้อมูล (รายนาที) -->
                                <div class="p-4 rounded-4 border mb-4" style="background: #f8fafc;">
                                    <div class="d-flex align-items-center gap-2 mb-3">
                                        <span class="badge bg-success px-3 py-1.5 rounded-pill fs-6 fw-bold">หมวดที่ 2</span>
                                        <h6 class="fw-bold text-dark mb-0 fs-5">รอบส่งข้อมูล (รายนาที)</h6>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-12 col-md-6">
                                            <label class="form-label fw-bold text-dark small">ความถี่การทำงาน:</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-white"><i class="fa-solid fa-stopwatch text-success"></i></span>
                                                <select class="form-select fw-bold" name="bed_interval_mins" id="selectBedIntervalMins">
                                                    @foreach([5, 10, 15, 20, 30, 60] as $m)
                                                    <option value="{{ $m }}" {{ ($globalSchedule->bed_interval_mins ?? 15) == $m ? 'selected' : '' }}>ทำงานทุกๆ {{ $m }} นาที</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <div class="p-2.5 px-3 bg-white rounded-3 border w-100 d-flex flex-column gap-2">
                                                <div>
                                                    <div class="fw-bold text-dark small">
                                                        <i class="fa-solid fa-bed text-success me-1.5"></i> 1. ข้อมูลสถานะเตียง (Bed Snapshot Real-time)
                                                    </div>
                                                    <span class="text-muted small">ดึงข้อมูลการครองเตียงปัจจุบันแยกแผนก</span>
                                                </div>
                                                <hr class="my-0 border-light">
                                                <div>
                                                    <div class="fw-bold text-dark small">
                                                        <i class="fa-solid fa-stethoscope text-primary me-1.5"></i> 2. ข้อมูลผู้ป่วยนอกวันนี้ (OPD Real-time)
                                                    </div>
                                                    <span class="text-muted small">อัปเดตยอดผู้รับบริการ OPD เฉพาะวันนี้</span>
                                                </div>
                                                <hr class="my-0 border-light">
                                                <div>
                                                    <div class="fw-bold text-dark small">
                                                        <i class="fa-solid fa-clock text-warning me-1.5"></i> 3. ระยะเวลารอคอยวันนี้ (OPD/ER Waiting Time)
                                                    </div>
                                                    <span class="text-muted small">อัปเดตระยะเวลารอคอย OPD/ER เฉพาะวันนี้</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- หมวดที่ 3: รอบส่งข้อมูลพื้นฐาน (Master Data - รายวัน) -->
                                <div class="p-4 rounded-4 border mb-4" style="background: #f8fafc;">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-info text-dark px-3 py-1.5 rounded-pill fs-6 fw-bold">หมวดที่ 3</span>
                                            <h6 class="fw-bold text-dark mb-0 fs-5">รอบส่งข้อมูลพื้นฐาน (Master Data - รายวัน)</h6>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" role="switch" name="master_sync_active" id="switchMasterSyncActive" value="1" {{ ($globalSchedule->master_sync_active ?? true) ? 'checked' : '' }}>
                                            <label class="form-check-label small fw-bold text-dark" for="switchMasterSyncActive">เปิดส่งอัตโนมัติรายวัน</label>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-12 col-md-5">
                                            <label class="form-label fw-bold text-dark small">เวลาส่งข้อมูลพื้นฐานประจำวัน:</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-white"><i class="fa-solid fa-database text-info"></i></span>
                                                <select class="form-select fw-bold text-center" name="master_sync_hour" id="selectMasterSyncHour">
                                                    @for($h = 0; $h <= 23; $h++)
                                                        <option value="{{ $h }}" {{ ($globalSchedule->master_sync_hour ?? 2) == $h ? 'selected' : '' }}>{{ sprintf('%02d', $h) }}</option>
                                                    @endfor
                                                </select>
                                                <span class="input-group-text bg-light fw-bold">:</span>
                                                <select class="form-select fw-bold text-center" name="master_sync_minute" id="selectMasterSyncMinute">
                                                    @foreach([0, 15, 30, 45] as $m)
                                                        <option value="{{ $m }}" {{ ($globalSchedule->master_sync_minute ?? 0) == $m ? 'selected' : '' }}>{{ sprintf('%02d', $m) }}</option>
                                                    @endforeach
                                                </select>
                                                <span class="input-group-text bg-light text-secondary">น.</span>
                                            </div>
                                            <div class="form-text text-muted small mt-1">
                                                แนะนำช่วงเวลากลางคืน (เช่น 02:00 น.) เพื่อไม่รบกวน HOSxP ช่วงบริการ และดึงเฉพาะรายการที่มีสถานะ Active เท่านั้น
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-7">
                                            <div class="p-2.5 px-3 bg-white rounded-3 border w-100 d-flex flex-column gap-1.5 small">
                                                <div><i class="fa-solid fa-door-open text-info fa-fw me-1"></i> <b>1. ห้องตรวจ (`master_department`)</b> — จาก <code>kskdepartment</code> (Active)</div>
                                                <div><i class="fa-solid fa-pills text-success fa-fw me-1"></i> <b>2. รายการยา (`master_drugitems`)</b> — จาก <code>drugitems</code> (TMT, รหัส 24 หลัก, OPOH)</div>
                                                <div><i class="fa-solid fa-flask text-primary fa-fw me-1"></i> <b>3. รายการ Lab & Profile (`master_labitems`)</b> — จาก <code>lab_items</code> + <code>lab_items_sub_group</code> (TMLT, LOINC)</div>
                                                <div><i class="fa-solid fa-id-card text-warning fa-fw me-1"></i> <b>4. สิทธิการรักษา (`master_pttype`)</b> — จาก <code>pttype</code> (รหัสมาตรฐาน 43/16 แฟ้ม)</div>
                                                <div><i class="fa-solid fa-user-doctor text-danger fa-fw me-1"></i> <b>5. แพทย์ / ผู้ให้บริการ (`master_doctor`)</b> — จาก <code>doctor</code> (CID, เลข ว., Provider Type)</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- สวิตช์: เปิด / ปิด (Master Switch) -->
                                <div class="mb-4 p-3.5 bg-light rounded-4 d-flex align-items-center justify-content-between border">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="p-2.5 bg-white rounded-circle shadow-xs text-primary fs-5">
                                            <i class="fa-solid fa-power-off"></i>
                                        </div>
                                        <div>
                                            <div class="fw-bold text-dark">เปิดใช้งานการส่งข้อมูลอัตโนมัติ (Master Active Switch)</div>
                                            <div class="text-secondary small">ควบคุมการเปิดหรือปิดการทำงานของระบบส่งข้อมูลอัตโนมัติทั้งหมดร่วมกัน</div>
                                        </div>
                                    </div>
                                    <div class="form-check form-switch fs-3 mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" {{ ($globalSchedule->is_active ?? true) ? 'checked' : '' }}>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-primary px-4 py-2.5 fw-bold rounded-3 shadow-sm" id="btnSaveSchedule" style="background: linear-gradient(135deg, #18a573 0%, #128259 100%); border: none;">
                                        <i class="fa-solid fa-floppy-disk me-1.5"></i> บันทึกรอบเวลาส่งข้อมูลอัตโนมัติ
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Modal สั่ง Remote Sync -->
<div class="modal fade" id="remoteSyncModal" tabindex="-1" aria-labelledby="remoteSyncModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0 px-4 pt-4">
                <h5 class="modal-title fw-bold text-dark" id="remoteSyncModalLabel">
                    <i class="fa-solid fa-paper-plane text-success me-2"></i> สั่งดึงข้อมูลย้อนหลังจากส่วนกลาง
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="remoteSyncForm">
                @csrf
                <div class="modal-body px-4 py-3">
                    
                    <!-- 1. เลือกโรงพยาบาลเป้าหมาย (Target Hospitals) แบบติ๊กเลือกได้หลายแห่ง -->
                    <div class="mb-3 p-3 rounded-3 border bg-light bg-opacity-50">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label fw-bold text-dark small mb-0">
                                <i class="fa-solid fa-hospital text-success me-1"></i> เลือกโรงพยาบาลเป้าหมาย (เลือกได้หลายแห่ง):
                            </label>
                            <div class="d-flex align-items-center gap-1.5">
                                <button type="button" class="btn btn-xs btn-outline-success fw-bold py-0.5 px-2 rounded-pill" id="btnSelectAllHosps" style="font-size: 0.75rem;">
                                    <i class="fa-solid fa-check-double me-1"></i> เลือกทั้งหมด
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-secondary fw-bold py-0.5 px-2 rounded-pill" id="btnClearAllHosps" style="font-size: 0.75rem;">
                                    <i class="fa-solid fa-xmark me-1"></i> ล้างการเลือก
                                </button>
                            </div>
                        </div>

                        <div class="row g-2">
                            @foreach($agentList as $item)
                                @if($item['hcode'] !== '00025' && !str_contains($item['name'], 'สาธารณสุข'))
                                <div class="col-12 col-sm-6 col-md-4">
                                    <label class="card h-100 p-2 border cursor-pointer target-hosp-card position-relative {{ $item['is_online'] ? 'border-success-subtle bg-white' : 'border-secondary-subtle bg-white opacity-75' }}" style="border-radius: 10px; transition: all 0.2s;" for="hosp_cb_{{ $item['hcode'] }}">
                                        <div class="d-flex align-items-center gap-2">
                                            <input class="form-check-input mt-0 target-hosp-checkbox flex-shrink-0" type="checkbox" name="targets[]" value="{{ $item['hcode'] }}" id="hosp_cb_{{ $item['hcode'] }}" checked>
                                            <div class="flex-grow-1 text-truncate">
                                                <div class="fw-bold text-dark text-truncate" style="font-size: 0.82rem;" title="{{ $item['name'] }}">
                                                    {{ $item['name'] }}
                                                </div>
                                                <div class="d-flex align-items-center gap-1 mt-0.5">
                                                    <span class="font-monospace text-muted" style="font-size: 0.72rem;">{{ $item['hcode'] }}</span>
                                                    @if($item['is_online'])
                                                        <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-1.5 py-0.5" style="font-size: 0.68rem;">ออนไลน์</span>
                                                    @else
                                                        <span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill px-1.5 py-0.5" style="font-size: 0.68rem;">ยังไม่เชื่อมต่อ</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                                @endif
                            @endforeach
                        </div>
                    </div>

                    <!-- 2. เลือกประเภทข้อมูลบริการที่ต้องการดึง (แยก Real-time / ข้อมูลย้อนหลัง / ข้อมูลพื้นฐาน Master Data) -->
                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label fw-bold text-dark small mb-0">
                                <i class="fa-solid fa-layer-group text-primary me-1"></i> กลุ่มที่ 1: ข้อมูลบริการและ Real-time (กำหนดช่วงวันที่แยกรายหมวด):
                            </label>
                            <button type="button" class="btn btn-xs btn-link text-decoration-none p-0 fw-bold" id="btnToggleAllModules" style="font-size: 0.78rem;">
                                <i class="fa-solid fa-check-double me-1"></i> เลือกหมวดบริการทั้งหมด / ยกเลิก
                            </button>
                        </div>

                        <div class="d-flex flex-column gap-2">
                            <!-- 1. สถานะเตียง (Bed Snapshot Real-time - NO DATE RANGE) -->
                            <div class="p-2.5 px-3 rounded-3 border bg-white shadow-xs module-card" id="card_bed" style="transition: all 0.2s;">
                                <div class="row align-items-center g-2">
                                    <div class="col-12 col-md-5">
                                        <label class="form-check d-flex align-items-center gap-2 m-0 cursor-pointer user-select-none">
                                            <input class="form-check-input mt-0 module-checkbox service-module-checkbox" type="checkbox" name="modules[]" value="bed" id="modBed" data-mod="bed" checked>
                                            <span class="fw-bold text-dark small">
                                                <i class="fa-solid fa-bed text-success me-1.5"></i> สถานะเตียง (Bed Real-time)
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-12 col-md-7">
                                        <div class="p-1 px-2.5 rounded-2 bg-success bg-opacity-10 text-success border border-success-subtle d-flex align-items-center gap-2" style="font-size: 0.78rem;">
                                            <i class="fa-solid fa-bolt text-success"></i>
                                            <span>ดึงสถานะเตียงปัจจุบันแบบ Real-time (ไม่ต้องมีช่วงวันที่)</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. ข้อมูลผู้ป่วยใน (IPD) -->
                            <div class="p-2.5 px-3 rounded-3 border bg-white shadow-xs module-card" id="card_ipd" style="transition: all 0.2s;">
                                <div class="row align-items-center g-2">
                                    <div class="col-12 col-md-5">
                                        <label class="form-check d-flex align-items-center gap-2 m-0 cursor-pointer user-select-none">
                                            <input class="form-check-input mt-0 module-checkbox service-module-checkbox" type="checkbox" name="modules[]" value="ipd" id="modIpd" data-mod="ipd" checked>
                                            <span class="fw-bold text-dark small">
                                                <i class="fa-solid fa-bed-pulse text-info me-1.5"></i> ข้อมูลผู้ป่วยใน (IPD)
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-12 col-md-7">
                                        <div class="d-flex align-items-center gap-1.5 date-range-group" id="date_group_ipd">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[ipd][start_date]" id="ipd_start_date" class="form-control form-control-sm bg-white border-start-0" placeholder="เริ่มต้น" style="font-size: 0.8rem;">
                                            </div>
                                            <span class="text-secondary small px-1 flex-shrink-0">ถึง</span>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[ipd][end_date]" id="ipd_end_date" class="form-control form-control-sm bg-white border-start-0" placeholder="สิ้นสุด" style="font-size: 0.8rem;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. ข้อมูลผู้ป่วยนอก (OPD) -->
                            <div class="p-2.5 px-3 rounded-3 border bg-white shadow-xs module-card" id="card_opd" style="transition: all 0.2s;">
                                <div class="row align-items-center g-2">
                                    <div class="col-12 col-md-5">
                                        <label class="form-check d-flex align-items-center gap-2 m-0 cursor-pointer user-select-none">
                                            <input class="form-check-input mt-0 module-checkbox service-module-checkbox" type="checkbox" name="modules[]" value="opd" id="modOpd" data-mod="opd" checked>
                                            <span class="fw-bold text-dark small">
                                                <i class="fa-solid fa-stethoscope text-primary me-1.5"></i> ข้อมูลผู้ป่วยนอก (OPD)
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-12 col-md-7">
                                        <div class="d-flex align-items-center gap-1.5 date-range-group" id="date_group_opd">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[opd][start_date]" id="opd_start_date" class="form-control form-control-sm bg-white border-start-0" placeholder="เริ่มต้น" style="font-size: 0.8rem;">
                                            </div>
                                            <span class="text-secondary small px-1 flex-shrink-0">ถึง</span>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[opd][end_date]" id="opd_end_date" class="form-control form-control-sm bg-white border-start-0" placeholder="สิ้นสุด" style="font-size: 0.8rem;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 3.1 ระยะเวลารอคอย (OPD/ER) -->
                            <div class="p-2.5 px-3 rounded-3 border bg-white shadow-xs module-card" id="card_waiting" style="transition: all 0.2s;">
                                <div class="row align-items-center g-2">
                                    <div class="col-12 col-md-5">
                                        <label class="form-check d-flex align-items-center gap-2 m-0 cursor-pointer user-select-none">
                                            <input class="form-check-input mt-0 module-checkbox service-module-checkbox" type="checkbox" name="modules[]" value="waiting" id="modWaiting" data-mod="waiting" checked>
                                            <span class="fw-bold text-dark small">
                                                <i class="fa-solid fa-clock text-warning me-1.5"></i> ระยะเวลารอคอย (OPD/ER)
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-12 col-md-7">
                                        <div class="d-flex align-items-center gap-1.5 date-range-group" id="date_group_waiting">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[waiting][start_date]" id="waiting_start_date" class="form-control form-control-sm bg-white border-start-0" placeholder="เริ่มต้น" style="font-size: 0.8rem;">
                                            </div>
                                            <span class="text-secondary small px-1 flex-shrink-0">ถึง</span>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[waiting][end_date]" id="waiting_end_date" class="form-control form-control-sm bg-white border-start-0" placeholder="สิ้นสุด" style="font-size: 0.8rem;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 4. ข้อมูลส่งต่อ (Refer) -->
                            <div class="p-2.5 px-3 rounded-3 border bg-white shadow-xs module-card" id="card_refer" style="transition: all 0.2s;">
                                <div class="row align-items-center g-2">
                                    <div class="col-12 col-md-5">
                                        <label class="form-check d-flex align-items-center gap-2 m-0 cursor-pointer user-select-none">
                                            <input class="form-check-input mt-0 module-checkbox service-module-checkbox" type="checkbox" name="modules[]" value="refer" id="modRefer" data-mod="refer" checked>
                                            <span class="fw-bold text-dark small">
                                                <i class="fa-solid fa-truck-medical text-warning me-1.5"></i> ข้อมูลส่งต่อ (Refer)
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-12 col-md-7">
                                        <div class="d-flex align-items-center gap-1.5 date-range-group" id="date_group_refer">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[refer][start_date]" id="refer_start_date" class="form-control form-control-sm bg-white border-start-0" placeholder="เริ่มต้น" style="font-size: 0.8rem;">
                                            </div>
                                            <span class="text-secondary small px-1 flex-shrink-0">ถึง</span>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[refer][end_date]" id="refer_end_date" class="form-control form-control-sm bg-white border-start-0" placeholder="สิ้นสุด" style="font-size: 0.8rem;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 5. ข้อมูลผ่าตัด (Operation) -->
                            <div class="p-2.5 px-3 rounded-3 border bg-white shadow-xs module-card" id="card_operation" style="transition: all 0.2s;">
                                <div class="row align-items-center g-2">
                                    <div class="col-12 col-md-5">
                                        <label class="form-check d-flex align-items-center gap-2 m-0 cursor-pointer user-select-none">
                                            <input class="form-check-input mt-0 module-checkbox service-module-checkbox" type="checkbox" name="modules[]" value="operation" id="modOperation" data-mod="operation" checked>
                                            <span class="fw-bold text-dark small">
                                                <i class="fa-solid fa-syringe text-danger me-1.5"></i> ข้อมูลผ่าตัด (Operation)
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-12 col-md-7">
                                        <div class="d-flex align-items-center gap-1.5 date-range-group" id="date_group_operation">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[operation][start_date]" id="operation_start_date" class="form-control form-control-sm bg-white border-start-0" placeholder="เริ่มต้น" style="font-size: 0.8rem;">
                                            </div>
                                            <span class="text-secondary small px-1 flex-shrink-0">ถึง</span>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[operation][end_date]" id="operation_end_date" class="form-control form-control-sm bg-white border-start-0" placeholder="สิ้นสุด" style="font-size: 0.8rem;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 6. ข้อมูลบริการ OPOH (One Province One Hospital) -->
                            <div class="p-2.5 px-3 rounded-3 border bg-white shadow-xs module-card" id="card_opoh" style="transition: all 0.2s;">
                                <div class="row align-items-center g-2">
                                    <div class="col-12 col-md-5">
                                        <label class="form-check d-flex align-items-center gap-2 m-0 cursor-pointer user-select-none">
                                            <input class="form-check-input mt-0 module-checkbox service-module-checkbox" type="checkbox" name="modules[]" value="opoh" id="modOpoh" data-mod="opoh" checked>
                                            <span class="fw-bold text-dark small">
                                                <i class="fa-solid fa-user-doctor text-primary me-1.5"></i> ข้อมูลบริการ OPOH (หมุนเวียนออกตรวจ)
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-12 col-md-7">
                                        <div class="d-flex align-items-center gap-1.5 date-range-group" id="date_group_opoh">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[opoh][start_date]" id="opoh_start_date" class="form-control form-control-sm bg-white border-start-0" placeholder="เริ่มต้น" style="font-size: 0.8rem;">
                                            </div>
                                            <span class="text-secondary small px-1 flex-shrink-0">ถึง</span>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary border-end-0 py-1 px-2" style="font-size: 0.75rem;"><i class="fa-solid fa-calendar-day"></i></span>
                                                <input type="text" name="ranges[opoh][end_date]" id="opoh_end_date" class="form-control form-control-sm bg-white border-start-0" placeholder="สิ้นสุด" style="font-size: 0.8rem;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Date Range Presets -->
                        <div class="d-flex align-items-center justify-content-between mt-3 flex-wrap gap-2 pt-2 border-top">
                            <span class="text-secondary small fw-semibold">
                                <i class="fa-solid fa-wand-magic-sparkles text-primary me-1"></i> ปรับช่วงวันที่ทุกแถวพร้อมกัน:
                            </span>
                            <div class="d-flex gap-1.5 flex-wrap">
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 btn-quick-all" data-days="5" style="font-size: 0.75rem;">ย้อนหลัง 5 วัน</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 btn-quick-all" data-days="7" style="font-size: 0.75rem;">ย้อนหลัง 7 วัน</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 btn-quick-all" data-days="15" style="font-size: 0.75rem;">ย้อนหลัง 15 วัน</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 btn-quick-all" data-days="30" style="font-size: 0.75rem;">ย้อนหลัง 30 วัน</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 btn-quick-all" data-days="month" style="font-size: 0.75rem;">เดือนนี้</button>
                            </div>
                        </div>
                    </div>

                    <!-- 3. กลุ่มข้อมูลพื้นฐาน (Master Data - เฉพาะรายการ Active, ไม่ต้องมีช่วงวันที่) -->
                    <div class="mb-2 p-3 rounded-3 border bg-info bg-opacity-10 border-info border-opacity-25">
                        <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-1">
                            <label class="form-label fw-bold text-dark small mb-0">
                                <i class="fa-solid fa-database text-info me-1"></i> กลุ่มที่ 2: ข้อมูลพื้นฐาน Master Data (เฉพาะสถานะ Active — ไม่ต้องมีช่วงวันที่):
                            </label>
                            <button type="button" class="btn btn-xs btn-link text-decoration-none p-0 fw-bold text-info" id="btnToggleMasterModules" style="font-size: 0.78rem;">
                                <i class="fa-solid fa-check-double me-1"></i> เลือก Master ทั้งหมด / ยกเลิก
                            </button>
                        </div>
                        <div class="row g-2">
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="d-flex align-items-center gap-2 p-2 rounded-3 border bg-white cursor-pointer user-select-none module-card m-0" id="card_master_department">
                                    <input class="form-check-input mt-0 module-checkbox master-module-checkbox" type="checkbox" name="modules[]" value="master_department" id="modMasterDept" data-mod="master_department">
                                    <span class="small fw-semibold text-dark"><i class="fa-solid fa-door-open text-info me-1"></i> ห้องตรวจ <span class="text-muted fw-normal">(kskdepartment)</span></span>
                                </label>
                            </div>
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="d-flex align-items-center gap-2 p-2 rounded-3 border bg-white cursor-pointer user-select-none module-card m-0" id="card_master_drugitems">
                                    <input class="form-check-input mt-0 module-checkbox master-module-checkbox" type="checkbox" name="modules[]" value="master_drugitems" id="modMasterDrug" data-mod="master_drugitems">
                                    <span class="small fw-semibold text-dark"><i class="fa-solid fa-pills text-success me-1"></i> รายการยา <span class="text-muted fw-normal">(drugitems)</span></span>
                                </label>
                            </div>
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="d-flex align-items-center gap-2 p-2 rounded-3 border bg-white cursor-pointer user-select-none module-card m-0" id="card_master_labitems">
                                    <input class="form-check-input mt-0 module-checkbox master-module-checkbox" type="checkbox" name="modules[]" value="master_labitems" id="modMasterLab" data-mod="master_labitems">
                                    <span class="small fw-semibold text-dark"><i class="fa-solid fa-flask text-primary me-1"></i> รายการ Lab <span class="text-muted fw-normal">(Item/Profile)</span></span>
                                </label>
                            </div>
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="d-flex align-items-center gap-2 p-2 rounded-3 border bg-white cursor-pointer user-select-none module-card m-0" id="card_master_pttype">
                                    <input class="form-check-input mt-0 module-checkbox master-module-checkbox" type="checkbox" name="modules[]" value="master_pttype" id="modMasterPttype" data-mod="master_pttype">
                                    <span class="small fw-semibold text-dark"><i class="fa-solid fa-id-card text-warning me-1"></i> สิทธิการรักษา <span class="text-muted fw-normal">(pttype)</span></span>
                                </label>
                            </div>
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="d-flex align-items-center gap-2 p-2 rounded-3 border bg-white cursor-pointer user-select-none module-card m-0" id="card_master_doctor">
                                    <input class="form-check-input mt-0 module-checkbox master-module-checkbox" type="checkbox" name="modules[]" value="master_doctor" id="modMasterDoctor" data-mod="master_doctor">
                                    <span class="small fw-semibold text-dark"><i class="fa-solid fa-user-doctor text-danger me-1"></i> แพทย์/ผู้ให้บริการ <span class="text-muted fw-normal">(doctor)</span></span>
                                </label>
                            </div>
                        </div>
                    </div>

                </div>
                <div class="modal-footer border-0 pt-0 px-4 pb-4">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold" id="btnSubmitRemoteSync">
                        <i class="fa-solid fa-paper-plane me-1"></i> ส่งคำสั่งไปยัง Agent
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal ตรวจสอบสถานะและ Log ประจำโรงพยาบาล -->
<div class="modal fade" id="agentStatusModal" tabindex="-1" aria-labelledby="agentStatusModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 bg-primary bg-opacity-10 text-primary rounded-3 fs-5" style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-file-waveform"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="agentStatusModalTitle">
                            ตรวจสอบสถานะ & Log ประจำโรงพยาบาล
                        </h5>
                        <div class="text-muted small" id="agentStatusModalSubtitle">-</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3" id="agentStatusModalContent">
                <div class="text-center py-5">
                    <i class="fa-solid fa-spinner fa-spin fs-2 text-primary mb-2"></i>
                    <div class="text-muted small">กำลังดึงข้อมูลสถานะและ Log จากระบบ...</div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 px-4 pb-4 d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    <i class="fa-solid fa-circle-info text-info me-1"></i> Heartbeat และ Log ส่งมาจาก Agent ทุก 1 นาที
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" id="btnForceSyncThisHosp">
                        <i class="fa-solid fa-rotate me-1"></i> สั่ง Sync รพ. นี้ทันที
                    </button>
                    <button type="button" class="btn btn-sm btn-light rounded-pill px-3" data-bs-dismiss="modal">ปิด</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal ดูและคัดลอก API Token -->
<div class="modal fade" id="viewTokenModal" tabindex="-1" aria-labelledby="viewTokenModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 bg-success bg-opacity-10 text-success rounded-3 fs-5" style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-key"></i>
                    </div>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="viewTokenModalLabel">
                        API Bearer Token ประจำโรงพยาบาล
                    </h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-4">
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <div class="text-secondary small">โรงพยาบาล:</div>
                    <div class="fw-bold text-dark fs-6" id="tokenModalHospName">-</div>
                    <div class="text-muted small" id="tokenModalHospCode">รหัส: -</div>
                </div>

                <!-- 1. AOPOD Server URL -->
                <div class="mb-3">
                    <label class="form-label fw-semibold text-secondary small">
                        <i class="fa-solid fa-server text-primary me-1"></i> AOPOD Server URL (คัดลอกไปใส่ในช่อง AOPOD Server URL)
                    </label>
                    <div class="input-group">
                        <input type="text" class="form-control text-primary font-monospace bg-white" id="tokenModalServerUrl" value="{{ url('/') }}" readonly style="border-radius: 10px 0 0 10px; font-size: 0.88rem; font-weight: 600;">
                        <button class="btn btn-outline-primary px-3 fw-bold" type="button" id="btnCopyServerUrl" style="border-radius: 0 10px 10px 0;">
                            <i class="fa-solid fa-copy me-1"></i> คัดลอก
                        </button>
                    </div>
                    <div class="form-text text-success d-none" id="copyUrlSuccessText">
                        <i class="fa-solid fa-circle-check me-1"></i> คัดลอก Server URL ลงคลิปบอร์ดเรียบร้อยแล้ว!
                    </div>
                </div>

                <!-- 2. AOPOD API Token -->
                <div class="mb-3">
                    <label class="form-label fw-semibold text-secondary small">
                        <i class="fa-solid fa-key text-success me-1"></i> AOPOD API Token (คัดลอกไปใส่ในช่อง AOPOD API Bearer Token)
                    </label>
                    <div class="input-group">
                        <input type="text" class="form-control text-success font-monospace bg-white" id="tokenModalValue" readonly style="border-radius: 10px 0 0 10px; font-size: 0.88rem; font-weight: 600;">
                        <button class="btn btn-success px-3 fw-bold" type="button" id="btnCopyToken" style="border-radius: 0 10px 10px 0;">
                            <i class="fa-solid fa-copy me-1"></i> คัดลอก
                        </button>
                    </div>
                    <div class="form-text text-success d-none" id="copySuccessText">
                        <i class="fa-solid fa-circle-check me-1"></i> คัดลอก Token ลงคลิปบอร์ดเรียบร้อยแล้ว!
                    </div>
                </div>

                <div class="p-3 bg-light bg-opacity-75 rounded-3 border small text-secondary">
                    <i class="fa-solid fa-circle-info text-primary me-1"></i> <strong>วิธีเชื่อมต่อ AOPOD Agent:</strong>
                    <ol class="mb-0 ps-3 mt-1" style="line-height: 1.6;">
                        <li>คัดลอก <strong>Server URL</strong> และ <strong>API Token</strong> ข้างต้น</li>
                        <li>เปิดโปรแกรม <strong>AOPOD Agent</strong> ที่เครื่อง รพ. นำไปวางในแท็บ <strong>"ตั้งค่าการเชื่อมต่อ"</strong> หมวดที่ 1 แล้วกดบันทึก</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 d-flex justify-content-end">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal จัดการรายการรหัสโรค PP (ICD-10) -->
<div class="modal fade" id="ppIcd10Modal" tabindex="-1" aria-labelledby="ppIcd10ModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="p-2 bg-primary bg-opacity-10 text-primary rounded-3 fs-5" style="width: 42px; height: 42px; display: flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-list-check"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="ppIcd10ModalLabel">
                            จัดการรายการรหัสโรคกลุ่มส่งเสริมสุขภาพ (PP ICD-10 List)
                        </h5>
                        <small class="text-secondary">กำหนดรหัสโรคที่ใช้ในตัวแปร <code>@{{PP_ICD10_LIST}}</code> สำหรับคำสั่ง SQL ผู้ป่วยนอก</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="ppIcd10Form">
                @csrf
                <div class="modal-body py-4">
                    <div class="p-3 bg-light rounded-3 mb-3 border">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <span class="text-secondary small">
                                <i class="fa-solid fa-circle-info text-primary me-1"></i> คั่นแต่ละรหัสด้วยเครื่องหมายจุลภาค (<code>,</code>) หรือขึ้นบรรทัดใหม่
                            </span>
                            <span class="badge bg-primary rounded-pill px-2.5 py-1" id="modalPpCountLive">
                                รวม <span id="ppLiveCountNum">{{ count($ppIcd10List) }}</span> รหัส
                            </span>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold text-secondary small">รายการรหัสโรค ICD-10 (ตัวพิมพ์ใหญ่):</label>
                        <textarea name="codes" id="ppIcd10Textarea" class="form-control font-monospace bg-white" rows="10" required style="border-radius: 12px; font-size: 0.88rem; line-height: 1.6;">{{ implode(', ', $ppIcd10List) }}</textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-danger rounded-pill px-4" id="btnResetPpIcd10">
                        <i class="fa-solid fa-rotate-left me-1"></i> คืนค่ามาตรฐานระบบ
                    </button>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold" id="btnSavePpIcd10">
                            <i class="fa-solid fa-floppy-disk me-1"></i> บันทึกรายการรหัสโรค
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@include('admin.agents_clinic')
@include('admin.agents_master')
@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/flatpickr/flatpickr.min.js') }}"></script>
<script src="{{ asset('assets/vendor/flatpickr/th.js') }}"></script>
<script src="{{ asset('assets/vendor/flatpickr/flatpickr-th-buddhist.js') }}?v={{ filemtime(public_path('assets/vendor/flatpickr/flatpickr-th-buddhist.js')) }}"></script>
<script>
$(document).ready(function() {
    let currentModalHcode = '';
    let currentModalHospName = '';


    // 2. Initialize Thai Buddhist Date Pickers for Each Module
    const moduleDatePickers = {};

    function initModuleDateRange(mod, defaultDaysAgo) {
        const end = new Date();
        const start = new Date();
        start.setDate(end.getDate() - defaultDaysAgo);

        const sPicker = initThaiDatePicker(`#${mod}_start_date`, { defaultDate: start });
        const ePicker = initThaiDatePicker(`#${mod}_end_date`, { defaultDate: end });

        moduleDatePickers[mod] = { start: sPicker, end: ePicker };
    }

    // OPD (7 วัน), IPD (30 วัน), Refer (7 วัน), Operation (7 วัน), OPOH (30 วัน)
    initModuleDateRange('opd', 7);
    initModuleDateRange('waiting', 7);
    initModuleDateRange('ipd', 30);
    initModuleDateRange('refer', 7);
    initModuleDateRange('operation', 7);
    initModuleDateRange('opoh', 30);

    // 3. Module Checkbox Toggle & Visual State
    function updateModuleCardState($cb) {
        const mod = $cb.data('mod');
        const isChecked = $cb.is(':checked');
        const $card = $(`#card_${mod}`);

        if (isChecked) {
            $card.css('opacity', '1').removeClass('bg-light').addClass('bg-white');
            $card.find('input[type="text"]').prop('disabled', false);
        } else {
            $card.css('opacity', '0.45').removeClass('bg-white').addClass('bg-light');
            $card.find('input[type="text"]').prop('disabled', true);
        }
    }

    $('.module-checkbox').on('change', function() {
        updateModuleCardState($(this));
    });

    // Toggle All Service Modules
    $('#btnToggleAllModules').on('click', function(e) {
        e.preventDefault();
        const anyUnchecked = $('.service-module-checkbox:not(:checked)').length > 0;
        $('.service-module-checkbox').prop('checked', anyUnchecked).each(function() {
            updateModuleCardState($(this));
        });
    });

    // Toggle All Master Data Modules
    $('#btnToggleMasterModules').on('click', function(e) {
        e.preventDefault();
        const anyUnchecked = $('.master-module-checkbox:not(:checked)').length > 0;
        $('.master-module-checkbox').prop('checked', anyUnchecked).each(function() {
            updateModuleCardState($(this));
        });
    });

    // Initialize visual state for master checkboxes (unchecked by default)
    $('.master-module-checkbox').each(function() {
        updateModuleCardState($(this));
    });

    // 4. Quick Date Range Presets for All Modules
    $('.btn-quick-all').on('click', function() {
        const type = $(this).data('days');
        const end = new Date();
        let start = new Date();

        if (type === 'month') {
            start = new Date(end.getFullYear(), end.getMonth(), 1);
        } else {
            const days = parseInt(type, 10);
            start.setDate(end.getDate() - days);
        }

        ['opd', 'waiting', 'ipd', 'refer', 'operation', 'opoh'].forEach(mod => {
            if (moduleDatePickers[mod]) {
                if (moduleDatePickers[mod].start) moduleDatePickers[mod].start.setDate(start, true);
                if (moduleDatePickers[mod].end) moduleDatePickers[mod].end.setDate(end, true);
            }
        });
    });

    // Target Hospital Checkboxes: Select All / Clear All
    $('#btnSelectAllHosps').on('click', function(e) {
        e.preventDefault();
        $('.target-hosp-checkbox').prop('checked', true).trigger('change');
    });

    $('#btnClearAllHosps').on('click', function(e) {
        e.preventDefault();
        $('.target-hosp-checkbox').prop('checked', false).trigger('change');
    });

    $('.target-hosp-checkbox').on('change', function() {
        const $card = $(this).closest('.target-hosp-card');
        if ($(this).is(':checked')) {
            $card.addClass('border-success shadow-xs bg-white').css('border-width', '2px');
        } else {
            $card.removeClass('border-success shadow-xs').css('border-width', '1px');
        }
    }).trigger('change');

    // Submit Remote Sync
    $('#remoteSyncForm').on('submit', function(e) {
        e.preventDefault();

        const selectedTargets = $('.target-hosp-checkbox:checked').map(function() { return $(this).val(); }).get();
        if (selectedTargets.length === 0) {
            Swal.fire({
                title: 'แจ้งเตือน',
                text: 'กรุณาเลือกโรงพยาบาลเป้าหมายอย่างน้อย 1 แห่ง',
                icon: 'warning',
                confirmButtonColor: '#18a573'
            });
            return;
        }

        if ($('.module-checkbox:checked').length === 0) {
            Swal.fire({
                title: 'แจ้งเตือน',
                text: 'กรุณาเลือกประเภทข้อมูลที่ต้องการดึงอย่างน้อย 1 รายการ',
                icon: 'warning',
                confirmButtonColor: '#18a573'
            });
            return;
        }

        const btn = $('#btnSubmitRemoteSync');
        btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> กำลังส่งคำสั่ง...');

        $.ajax({
            url: "{{ route('manage.agents.remote-sync') }}",
            method: 'POST',
            data: $(this).serialize(),
            success: function(res) {
                $('#remoteSyncModal').modal('hide');
                Swal.fire({
                    title: 'สำเร็จ!',
                    text: res.message,
                    icon: 'success',
                    confirmButtonColor: '#18a573',
                    confirmButtonText: 'ตกลง'
                }).then(() => location.reload());
            },
            error: function(xhr) {
                Swal.fire({
                    title: 'เกิดข้อผิดพลาด',
                    text: xhr.responseJSON?.message || 'ไม่สามารถส่งคำสั่งได้',
                    icon: 'error',
                    confirmButtonColor: '#dc3545'
                });
            },
            complete: function() {
                btn.prop('disabled', false).html('<i class="fa-solid fa-paper-plane me-1"></i> ส่งคำสั่งไปยัง Agent');
            }
        });
    });

    // Helper: Open Remote Sync modal pre-targeted to a specific hospital and module
    window.openRemoteSyncForHosp = function(hcode, name, mod = 'opd', startDate = null) {
        $('#agentStatusModal').modal('hide');
        setTimeout(() => {
            // Uncheck all hosps, check only target hcode
            $('.target-hosp-checkbox').prop('checked', false).trigger('change');
            if (hcode) {
                const $hcb = $(`#hosp_cb_${hcode}`);
                if ($hcb.length) $hcb.prop('checked', true).trigger('change');
            }

            // If specific module requested, check only that module
            if (mod) {
                $('.module-checkbox').prop('checked', false).trigger('change');
                const $mcb = $(`#mod${mod.charAt(0).toUpperCase() + mod.slice(1)}`);
                if ($mcb.length) $mcb.prop('checked', true).trigger('change');
            }

            // If startDate is given, calculate safe batch range (10-14 days)
            if (startDate && moduleDatePickers[mod]) {
                const s = new Date(startDate);
                s.setDate(s.getDate() + 1); // start from the day after last synced
                let e = new Date(s);
                e.setDate(e.getDate() + 13); // chunk 14 days
                if (e > new Date()) e = new Date();
                
                if (moduleDatePickers[mod].start) moduleDatePickers[mod].start.setDate(s, true);
                if (moduleDatePickers[mod].end) moduleDatePickers[mod].end.setDate(e, true);
            }

            $('#remoteSyncModal').modal('show');
        }, 350);
    };

    // Helper: Clear cached last error for hospital agent
    window.handleClearAgentError = function(hcode) {
        if (!hcode) return;
        $.ajax({
            url: `{{ url('manage/agents') }}/${hcode}/clear-error`,
            method: 'POST',
            data: { _token: '{{ csrf_token() }}' },
            success: function() {
                $('#alertAgentErrorBox').fadeOut(250, function() { $(this).remove(); });
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: 'ล้างการแจ้งเตือนข้อผิดพลาดเรียบร้อยแล้ว',
                    showConfirmButton: false,
                    timer: 2000
                });
            },
            error: function(xhr) {
                Swal.fire('เกิดข้อผิดพลาด', xhr.responseJSON?.message || 'ไม่สามารถล้างการแจ้งเตือนได้', 'error');
            }
        });
    };

    // View Token Modal Open
    $(document).on('click', '.btn-view-token', function() {
        currentModalHcode = $(this).data('hcode');
        currentModalHospName = $(this).data('name');
        let token = $(this).data('token') || '';

        // Dynamically detect server base URL from browser address bar
        const detectedBase = window.location.origin + (window.location.pathname.split('/manage')[0] || '');
        if (detectedBase) {
            $('#tokenModalServerUrl').val(detectedBase);
        }

        $('#tokenModalHospName').text(currentModalHospName);
        $('#tokenModalHospCode').text(`รหัสสถานพยาบาล: ${currentModalHcode}`);
        $('#tokenModalValue').val(token);

        $('#copyUrlSuccessText').addClass('d-none');
        $('#btnCopyServerUrl').html('<i class="fa-solid fa-copy me-1"></i> คัดลอก').removeClass('btn-primary text-white').addClass('btn-outline-primary');
        $('#copySuccessText').addClass('d-none');
        $('#btnCopyToken').html('<i class="fa-solid fa-copy me-1"></i> คัดลอก');

        if (!token) {
            // Auto generate if empty
            generateToken(currentModalHcode, currentModalHospName);
            return;
        }

        $('#viewTokenModal').modal('show');
    });

    // Copy Server URL Button
    $('#btnCopyServerUrl').on('click', function() {
        const urlInput = document.getElementById('tokenModalServerUrl');
        urlInput.select();
        urlInput.setSelectionRange(0, 99999);
        navigator.clipboard.writeText(urlInput.value).then(function() {
            $('#copyUrlSuccessText').removeClass('d-none');
            $('#btnCopyServerUrl').html('<i class="fa-solid fa-check me-1"></i> คัดลอกแล้ว!').removeClass('btn-outline-primary').addClass('btn-primary text-white');
            setTimeout(() => {
                $('#btnCopyServerUrl').html('<i class="fa-solid fa-copy me-1"></i> คัดลอก').removeClass('btn-primary text-white').addClass('btn-outline-primary');
            }, 3000);
        });
    });

    // Copy Token Button
    $('#btnCopyToken').on('click', function() {
        const tokenInput = document.getElementById('tokenModalValue');
        tokenInput.select();
        tokenInput.setSelectionRange(0, 99999);
        navigator.clipboard.writeText(tokenInput.value).then(function() {
            $('#copySuccessText').removeClass('d-none');
            $('#btnCopyToken').html('<i class="fa-solid fa-check me-1"></i> คัดลอกแล้ว!');
            setTimeout(() => {
                $('#btnCopyToken').html('<i class="fa-solid fa-copy me-1"></i> คัดลอก');
            }, 3000);
        });
    });

    function generateToken(hcode, name) {
        $.ajax({
            url: "{{ url('manage/agents') }}/" + encodeURIComponent(hcode) + "/token",
            method: 'POST',
            data: { _token: "{{ csrf_token() }}" },
            success: function(res) {
                $('#tokenModalValue').val(res.token);
                $(`.btn-view-token[data-hcode="${hcode}"]`).data('token', res.token);
                $('#viewTokenModal').modal('show');
                Swal.fire({
                    title: 'สร้าง Token สำเร็จ!',
                    text: `Token ใหม่ของ ${name} พร้อมใช้งานแล้ว`,
                    icon: 'success',
                    timer: 1800,
                    showConfirmButton: false
                });
            },
            error: function() {
                Swal.fire('ข้อผิดพลาด', 'ไม่สามารถสร้าง Token ได้', 'error');
            }
        });
    }

    // Tag click listener
    $(document).on('click', '.btn-copy-tag', function() {
        const tag = $(this).data('tag');
        if (tag) {
            navigator.clipboard.writeText(tag).then(() => {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: `คัดลอก ${tag} แล้ว`,
                    showConfirmButton: false,
                    timer: 1500
                });
            });
        }
    });

    // Save Dynamic SQL Queries
    $('#agentQueriesForm').on('submit', function(e) {
        e.preventDefault();
        
        Swal.fire({
            title: 'ยืนยันบันทึกและกระจายคำสั่ง SQL?',
            html: 'คำสั่ง SQL ชุดนี้จะถูกส่งไปยัง Agent ทุกโรงพยาบาลในจังหวัดทันที โดย Agent จะ Hot-Reload ใช้งานอัตโนมัติภายใน 1 นาที',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '<i class="fa-solid fa-floppy-disk me-1"></i> ยืนยันบันทึก',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#18a573'
        }).then((result) => {
            if (result.isConfirmed) {
                const btn = $('#btnSaveQueries');
                btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin me-1"></i> กำลังบันทึก...');

                $.ajax({
                    url: "{{ route('manage.agents.update-queries') }}",
                    method: 'POST',
                    data: $('#agentQueriesForm').serialize(),
                    success: function(res) {
                        $('#badgeQueriesVersion').text(res.version);
                        $('#badgeQueriesVersionNav').text(res.version);
                        Swal.fire({
                            title: 'บันทึกสำเร็จ!',
                            text: res.message,
                            icon: 'success',
                            confirmButtonColor: '#18a573'
                        });
                    },
                    error: function(xhr) {
                        let errMsg = xhr.responseJSON?.message || 'ไม่สามารถบันทึกคำสั่ง SQL ได้';
                        Swal.fire('เกิดข้อผิดพลาด', errMsg, 'error');
                    },
                    complete: function() {
                        btn.prop('disabled', false).html('<i class="fa-solid fa-floppy-disk me-2"></i> บันทึกและกระจายคำสั่ง SQL ไปยัง Agent ทุก รพ.');
                    }
                });
            }
        });
    });

    // Reset Dynamic SQL Queries to default
    $('#btnResetQueries').on('click', function() {
        Swal.fire({
            title: 'คืนค่าคำสั่ง SQL มาตรฐาน?',
            text: 'คำสั่ง SQL ทั้ง 4 รายการจะถูกรีเซ็ตกลับเป็นค่ามาตรฐานเริ่มต้นที่สร้างมาพร้อมระบบ',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: '<i class="fa-solid fa-rotate-left me-1"></i> ยืนยันคืนค่ามาตรฐาน',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#dc3545'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: "{{ route('manage.agents.reset-queries') }}",
                    method: 'POST',
                    data: { _token: "{{ csrf_token() }}" },
                    success: function(res) {
                        if (res.queries) {
                            $('#query_opd').val(res.queries.opd);
                            $('#query_ipd').val(res.queries.ipd);
                            $('#query_refer').val(res.queries.refer);
                            $('#query_operation').val(res.queries.operation);
                            $('#query_bed_total').val(res.queries.bed_total);
                            $('#query_bed_dep').val(res.queries.bed_dep);
                        }
                        $('#badgeQueriesVersion').text(res.version);
                        $('#badgeQueriesVersionNav').text(res.version);
                        Swal.fire({
                            title: 'คืนค่าสำเร็จ!',
                            text: res.message,
                            icon: 'success',
                            confirmButtonColor: '#18a573'
                        });
                    },
                    error: function(xhr) {
                        let errMsg = xhr.responseJSON?.message || 'ไม่สามารถคืนค่าได้';
                        Swal.fire('เกิดข้อผิดพลาด', errMsg, 'error');
                    }
                });
            }
        });
    });

    // Live update count in PP ICD-10 modal textarea
    function updatePpCountDisplay() {
        const raw = $('#ppIcd10Textarea').val() || '';
        const tokens = raw.split(/[\r\n,;]+/).filter(t => t.trim().length > 0);
        const unique = [...new Set(tokens.map(t => t.trim().toUpperCase()))];
        $('#ppLiveCountNum').text(unique.length);
    }
    $('#ppIcd10Textarea').on('input', updatePpCountDisplay);

    // Save PP ICD-10 List
    $('#ppIcd10Form').on('submit', function(e) {
        e.preventDefault();
        const btn = $('#btnSavePpIcd10');
        btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin me-1"></i> กำลังบันทึก...');

        $.ajax({
            url: "{{ route('manage.agents.update-icd10') }}",
            method: 'POST',
            data: $(this).serialize(),
            success: function(res) {
                $('#badgePpCount').text(res.count + ' รหัส');
                $('#ppLiveCountNum').text(res.count);
                if (res.codes) {
                    $('#ppIcd10Textarea').val(res.codes.join(', '));
                }
                $('#ppIcd10Modal').modal('hide');
                Swal.fire({
                    title: 'บันทึกสำเร็จ!',
                    text: res.message,
                    icon: 'success',
                    confirmButtonColor: '#18a573'
                });
            },
            error: function(xhr) {
                let errMsg = xhr.responseJSON?.message || 'ไม่สามารถบันทึกรหัสโรคได้';
                Swal.fire('เกิดข้อผิดพลาด', errMsg, 'error');
            },
            complete: function() {
                btn.prop('disabled', false).html('<i class="fa-solid fa-floppy-disk me-1"></i> บันทึกรายการรหัสโรค');
            }
        });
    });

    // Reset PP ICD-10 List
    $('#btnResetPpIcd10').on('click', function() {
        Swal.fire({
            title: 'คืนค่ารหัสโรคมาตรฐาน?',
            text: 'ระบบจะรีเซ็ตรายการรหัสโรคกลุ่ม PP กลับเป็นค่ามาตรฐานเริ่มต้น',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'ยืนยันคืนค่า',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#dc3545'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: "{{ route('manage.agents.reset-icd10') }}",
                    method: 'POST',
                    data: { _token: "{{ csrf_token() }}" },
                    success: function(res) {
                        if (res.codes) {
                            $('#ppIcd10Textarea').val(res.codes.join(', '));
                        }
                        $('#badgePpCount').text(res.count + ' รหัส');
                        $('#ppLiveCountNum').text(res.count);
                        Swal.fire({
                            title: 'คืนค่าสำเร็จ!',
                            text: res.message,
                            icon: 'success',
                            confirmButtonColor: '#18a573'
                        });
                    },
                    error: function(xhr) {
                        Swal.fire('เกิดข้อผิดพลาด', xhr.responseJSON?.message || 'ไม่สามารถคืนค่าได้', 'error');
                    }
                });
            }
        });
    });
});

// Helper: Copy Textarea
function copyTextarea(id) {
    const el = document.getElementById(id);
    if (!el) return;
    navigator.clipboard.writeText(el.value).then(() => {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'คัดลอก SQL แล้ว',
            showConfirmButton: false,
            timer: 1500
        });
    });
}

// Remote Auto-Update Trigger
function handleRemoteUpdate(targetHcode, targetName) {
    Swal.fire({
        title: 'ยืนยันการส่งคำสั่งอัปเดต?',
        html: `คุณต้องการสั่งให้ <b>${targetName}</b> ทำการอัปเดตตัวโปรแกรม <code>AOPOD-Agent.exe</code> เป็นเวอร์ชั่นล่าสุดจากเซิร์ฟเวอร์หรือไม่?<br><br><small class="text-muted"><i class="fa-solid fa-circle-info"></i> Agent ที่ออนไลน์อยู่จะดาวน์โหลดไฟล์และรีสตาร์ทตัวเองอัตโนมัติภายใน 1 นาที โดยค่าคอนฟิกเดิมไม่หาย</small>`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: '<i class="fa-solid fa-cloud-arrow-up me-1"></i> ยืนยันส่งคำสั่งอัปเดต',
        cancelButtonText: 'ยกเลิก',
        confirmButtonColor: '#ffc107',
        customClass: {
            confirmButton: 'text-dark fw-bold'
        }
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'กำลังส่งคำสั่ง...',
                text: 'กรุณารอสักครู่',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            $.ajax({
                url: "{{ route('manage.agents.remote-update') }}",
                method: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    target: targetHcode
                },
                success: function(res) {
                    Swal.fire({
                        title: 'ส่งคำสั่งสำเร็จ!',
                        text: res.message,
                        icon: 'success',
                        confirmButtonColor: '#18a573'
                    }).then(() => {
                        location.reload();
                    });
                },
                error: function(xhr) {
                    let errMsg = xhr.responseJSON?.message || 'ไม่สามารถส่งคำสั่งอัปเดตได้';
                    Swal.fire('เกิดข้อผิดพลาด', errMsg, 'error');
                }
            });
        }
    });
}


// Warn when hourly start_minute collides with per-minute bed/realtime cron
function checkScheduleCollision() {
    const startMin = parseInt($('#inputStartMinute').val(), 10);
    const bedMins = parseInt($('#selectBedIntervalMins').val(), 10);
    const $warn = $('#scheduleCollisionWarning');
    if (!isNaN(startMin) && !isNaN(bedMins) && bedMins > 0 && bedMins < 60 && (startMin % bedMins === 0)) {
        const suggest = bedMins === 15 ? 10 : ((startMin + Math.max(2, Math.floor(bedMins / 2))) % 60);
        $('#scheduleCollisionText').text(`นาทีที่ ${startMin} ชนกับรอบหมวดที่ 2 (ทุก ${bedMins} นาที) แนะนำเปลี่ยนเป็นนาทีที่ ${suggest} เพื่อไม่ให้ยิงชนกัน`);
        $warn.removeClass('d-none');
    } else {
        $warn.addClass('d-none');
    }
}
$('#inputStartMinute, #selectBedIntervalMins').on('input change', checkScheduleCollision);
checkScheduleCollision();

// Submit Global Schedule
$('#formGlobalSchedule').on('submit', function(e) {
    e.preventDefault();
    const btn = $('#btnSaveSchedule');
    btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin me-1.5"></i> กำลังบันทึก...');

    $.ajax({
        url: "{{ route('manage.agents.update-schedule') }}",
        method: "POST",
        data: $(this).serialize(),
        success: function(res) {
            Swal.fire({
                title: 'บันทึกสำเร็จ!',
                text: res.message,
                icon: 'success',
                confirmButtonColor: '#18a573'
            }).then(() => {
                location.reload();
            });
        },
        error: function(xhr) {
            btn.prop('disabled', false).html('<i class="fa-solid fa-floppy-disk me-1.5"></i> บันทึกรอบเวลาส่งข้อมูลอัตโนมัติ');
            let errMsg = xhr.responseJSON?.message || 'ไม่สามารถบันทึกรอบเวลาได้';
            Swal.fire('เกิดข้อผิดพลาด', errMsg, 'error');
        }
    });
});

// View Agent Status & Logs Modal
$(document).on('click', '.btn-view-agent-status', function() {
    const hcode = $(this).data('hcode');
    const name = $(this).data('name');

    $('#agentStatusModalTitle').text(`สถานะและบันทึกข้อผิดพลาด (Agent Log & Status)`);
    $('#agentStatusModalSubtitle').text(`${name} (รหัส รพ. ${hcode})`);
    $('#agentStatusModalContent').html(`
        <div class="text-center py-5">
            <div class="spinner-border text-primary mb-2" role="status"></div>
            <div class="text-muted small">กำลังดึงข้อมูลสถานะและ Log จากระบบ...</div>
        </div>
    `);
    $('#btnForceSyncThisHosp').data('hcode', hcode).data('name', name);
    $('#agentStatusModal').modal('show');

    $.ajax({
        url: "{{ url('manage/agents') }}/" + encodeURIComponent(hcode) + "/status-logs",
        method: 'GET',
        success: function(res) {
            renderAgentStatusModal(res);
        },
        error: function(xhr) {
            $('#agentStatusModalContent').html(`
                <div class="alert alert-danger mb-0">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i> ไม่สามารถดึงข้อมูลสถานะของโรงพยาบาลนี้ได้
                </div>
            `);
        }
    });
});

function renderAgentStatusModal(res) {
    const hb = res.heartbeat || {};
    const sync = res.sync_info || {};
    const isOnline = res.is_online;
    const lastErr = res.last_error;
    const logs = res.recent_logs || [];

    let errHtml = '';
    if (lastErr) {
        const errMsg = typeof lastErr === 'object' ? lastErr.error : lastErr;
        const errTime = typeof lastErr === 'object' && lastErr.timestamp ? `(${lastErr.timestamp})` : '';

        // Check if recent logs indicate successful operations after error (scan newest -> oldest)
        let hasRecentSuccess = false;
        let lastSuccessMsg = '';
        if (logs.length > 0) {
            for (let i = logs.length - 1; i >= 0; i--) {
                const l = logs[i];
                if (l.level === 'ERROR') {
                    break;
                }
                if (l.level === 'INFO' && (l.message.includes('สำเร็จ') || l.message.includes('เสร็จสิ้น'))) {
                    hasRecentSuccess = true;
                    lastSuccessMsg = l.message;
                    break;
                }
            }
        }

        errHtml = `
            <div class="alert alert-danger border-danger border-opacity-25 rounded-3 mb-3 p-3 position-relative" id="alertAgentErrorBox">
                <div class="d-flex align-items-center justify-content-between gap-2 fw-bold text-danger mb-1 flex-wrap">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <span>ข้อผิดพลาดล่าสุดที่ Agent รายงาน ${errTime}</span>
                    </div>
                    <button type="button" class="btn btn-xs btn-outline-danger rounded-pill px-2.5 py-0.5 fw-semibold" onclick="handleClearAgentError('${res.hcode}')" title="ล้างข้อความข้อผิดพลาดนี้ออกจากระบบ" style="font-size: 0.72rem;">
                        <i class="fa-solid fa-check-double me-1"></i> รับทราบ / ล้างการแจ้งเตือน
                    </button>
                </div>
                <div class="font-monospace small bg-white p-2 rounded border text-danger text-break mt-1" style="max-height: 100px; overflow-y: auto; font-size: 0.78rem;">
                    ${errMsg}
                </div>
                ${hasRecentSuccess ? `
                    <div class="mt-2 p-2 bg-success bg-opacity-10 border border-success border-opacity-25 rounded-2 d-flex align-items-center gap-1.5 small text-success">
                        <i class="fa-solid fa-circle-check fs-6 flex-shrink-0"></i>
                        <div>
                            <strong>ระบบฟื้นตัวกลับสู่สถานะปกติแล้ว:</strong> มีการส่งข้อมูลในรอบล่าสุดสำเร็จตามปกติ (${lastSuccessMsg || 'ส่งข้อมูลสำเร็จ'}) ข้อผิดพลาดด้านบนเป็นประวัติจากรอบก่อนหน้า
                        </div>
                    </div>
                ` : ''}
            </div>
        `;
    } else if (sync.opd_date && (!sync.opd_sync || new Date(sync.opd_date) < new Date(Date.now() - 5*86400000))) {
        errHtml = `
            <div class="alert alert-warning border-warning border-opacity-25 rounded-3 mb-3 p-3">
                <div class="d-flex align-items-center gap-2 fw-bold text-warning mb-1">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>ตรวจพบข้อมูล OPD ล่าสุดหยุดซิงค์ (วันที่ล่าสุด: ${sync.opd_date})</span>
                </div>
                <div class="small text-secondary mt-1">
                    ข้อมูล IPD, Refer และผ่าตัด ซิงค์ได้ปกติ แต่วันที่ของ OPD ค้างจากช่วงก่อนหน้าที่คิวรี่หลุด Timeout สามารถกดปุ่มด้านล่างเพื่อสั่งดึงข้อมูลย้อนหลังแบ่งเป็นช่วงละ 10-14 วันจากส่วนกลางได้ทันที (ระบบตั้งค่าให้อัตโนมัติ)
                </div>
                <div class="mt-2.5 pt-1">
                    <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3 shadow-xs" onclick="openRemoteSyncForHosp('${res.hcode}', '${res.name}', 'opd', '${sync.opd_date}')">
                        <i class="fa-solid fa-paper-plane me-1"></i> เปิดหน้าต่างสั่งดึง OPD ย้อนหลังช่วงที่ขาด (Remote Sync)
                    </button>
                </div>
            </div>
        `;
    }

    let logsRowsHtml = '';
    if (logs.length > 0) {
        logs.forEach(l => {
            const badgeClass = l.level === 'ERROR' ? 'bg-danger text-white' : (l.level === 'WARNING' ? 'bg-warning text-dark' : 'bg-primary bg-opacity-10 text-primary');
            logsRowsHtml += `
                <tr>
                    <td class="font-monospace text-muted small text-nowrap py-1 px-2" style="font-size: 0.72rem;">${l.timestamp || '-'}</td>
                    <td class="py-1 px-2"><span class="badge ${badgeClass}" style="font-size: 0.65rem;">${l.level || 'INFO'}</span></td>
                    <td class="py-1 px-2 small text-dark text-break" style="font-size: 0.78rem;">${l.message || ''}</td>
                </tr>
            `;
        });
    } else {
        logsRowsHtml = `
            <tr>
                <td colspan="3" class="text-center py-4 text-muted small">
                    <i class="fa-solid fa-inbox fs-4 d-block opacity-25 mb-1"></i>
                    ยังไม่มีรายการ Log ล่าสุดจาก Agent หรือ Agent ยังไม่เชื่อมต่อ
                </td>
            </tr>
        `;
    }

    const html = `
        <!-- Status Summary Cards -->
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-3">
                <div class="p-2.5 bg-light rounded-3 border h-100">
                    <span class="text-secondary small fw-semibold">สถานะเชื่อมต่อ:</span>
                    <div class="mt-1">
                        ${isOnline 
                            ? `<span class="badge bg-success bg-opacity-10 text-success fw-bold px-2 py-1"><i class="fa-solid fa-circle" style="font-size: 0.45rem;"></i> ออนไลน์ (v${hb.version || '1.0.0'})</span>` 
                            : `<span class="badge bg-secondary bg-opacity-10 text-secondary fw-bold px-2 py-1"><i class="fa-solid fa-circle text-muted" style="font-size: 0.45rem;"></i> ยังไม่เชื่อมต่อ</span>`
                        }
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2.5 bg-light rounded-3 border h-100">
                    <span class="text-secondary small fw-semibold">ฐานข้อมูล HOSxP:</span>
                    <div class="fw-bold mt-1 text-truncate small" title="${hb.db_status || '-'}">
                        ${hb.db_status === 'connected' ? '<span class="text-success"><i class="fa-solid fa-database me-1"></i> เชื่อมต่อแล้ว</span>' : `<span class="text-danger"><i class="fa-solid fa-database me-1"></i> ${hb.db_status || 'ไม่พบข้อมูล'}</span>`}
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2.5 bg-light rounded-3 border h-100">
                    <span class="text-secondary small fw-semibold">ข้อมูล OPD ล่าสุด:</span>
                    <div class="fw-bold mt-1 small ${sync.opd_date ? 'text-primary' : 'text-muted'}">
                        ${sync.opd_date || '- ยังไม่มีข้อมูล -'}
                    </div>
                    <div class="text-muted" style="font-size: 0.68rem;">${sync.opd_sync ? 'ซิงค์: ' + sync.opd_sync : ''}</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2.5 bg-light rounded-3 border h-100">
                    <span class="text-secondary small fw-semibold">ข้อมูล IPD ล่าสุด:</span>
                    <div class="fw-bold mt-1 small ${sync.ipd_date ? 'text-danger' : 'text-muted'}">
                        ${sync.ipd_date || '- ยังไม่มีข้อมูล -'}
                    </div>
                    <div class="text-muted" style="font-size: 0.68rem;">${sync.ipd_sync ? 'ซิงค์: ' + sync.ipd_sync : ''}</div>
                </div>
            </div>
        </div>

        <!-- Module Sync Summary Strip -->
        <div class="d-flex flex-wrap gap-1.5 mb-3">
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-bed text-success me-1"></i> เตียง: <b>${sync.bed_sync ? sync.bed_sync.substring(0, 16) : '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-clock text-warning me-1"></i> รอคอย: <b>${sync.waiting_date || '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-truck-medical text-warning me-1"></i> Refer: <b>${sync.refer_date || '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-syringe text-danger me-1"></i> ผ่าตัด: <b>${sync.op_date || '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-user-doctor text-primary me-1"></i> OPOH: <b>${sync.opoh_date || '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-door-open text-info me-1"></i> ห้องตรวจ: <b>${sync.clinic_total ? sync.clinic_total : '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-pills text-success me-1"></i> ยา: <b>${sync.drug_total ? sync.drug_total : '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-flask text-primary me-1"></i> Lab: <b>${sync.lab_total ? sync.lab_total : '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-id-card text-warning me-1"></i> สิทธิ: <b>${sync.pttype_total ? sync.pttype_total : '-'}</b>
            </span>
            <span class="badge bg-light text-dark border fw-normal px-2.5 py-1.5" style="font-size: 0.72rem;">
                <i class="fa-solid fa-user-doctor text-danger me-1"></i> แพทย์: <b>${sync.doctor_total ? sync.doctor_total : '-'}</b>
            </span>
        </div>

        ${errHtml}

        <!-- Logs Table -->
        <div class="card border rounded-3 overflow-hidden shadow-sm">
            <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center gap-2">
                <span class="fw-bold small text-dark"><i class="fa-solid fa-terminal me-1 text-primary"></i> บันทึกเหตุการณ์ล่าสุด (Live Agent Logs)</span>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-secondary bg-opacity-25 text-dark font-monospace" style="font-size: 0.7rem;">${logs.length} รายการ</span>
                    <button type="button" class="btn btn-success btn-sm rounded-pill px-3" onclick="exportAgentLogsToExcel('${res.hcode}')">
                        <i class="bi bi-file-earmark-excel"></i> Excel
                    </button>
                </div>
            </div>
            <div class="table-responsive" style="max-height: 250px;">
                <table id="agentStatusLogsTable" class="table table-hover table-striped mb-0 align-middle">
                    <thead class="table-light sticky-top" style="font-size: 0.72rem;">
                        <tr>
                            <th class="js-sort-th" style="width: 130px;">เวลา<i class="js-sort-icon fa-solid fa-sort"></i></th>
                            <th class="js-sort-th" style="width: 70px;">ระดับ<i class="js-sort-icon fa-solid fa-sort"></i></th>
                            <th class="js-sort-th">ข้อความ Log<i class="js-sort-icon fa-solid fa-sort"></i></th>
                        </tr>
                    </thead>
                    <tbody>
                        ${logsRowsHtml}
                    </tbody>
                </table>
            </div>
        </div>
    `;

    $('#agentStatusModalContent').html(html);
}

// Initialize fixed-strategy dropdowns inside table-responsive so menus are never clipped
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.agent-action-dropdown').forEach(function(el) {
        if (typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
            new bootstrap.Dropdown(el, {
                popperConfig: function(defaultBsPopperConfig) {
                    return Object.assign({}, defaultBsPopperConfig, { strategy: 'fixed' });
                }
            });
        }
    });
});

// Export Hospital Agents table to Excel (clean columns excluding action menu)
window.exportAgentsTableToExcel = function() {
    if (typeof XLSX === 'undefined') {
        alert('กรุณารอไลบรารี XLSX โหลดสักครู่');
        return;
    }
    const rows = [
        ['รหัส รพ.', 'ชื่อโรงพยาบาล', 'จำนวนเตียง', 'สถานะ Agent', 'ช่องทาง A-EMR', 'ข้อมูล OPD ล่าสุด', 'ข้อมูล IPD ล่าสุด', 'ข้อมูลพื้นฐาน (Master)']
    ];
    document.querySelectorAll('#agentHospitalsTable tbody tr').forEach(function(tr) {
        rows.push([
            tr.dataset.exportHcode || '',
            tr.dataset.exportName || '',
            tr.dataset.exportBeds || '',
            tr.dataset.exportStatus || '',
            tr.dataset.exportAemr || '',
            tr.dataset.exportOpd || '-',
            tr.dataset.exportIpd || '-',
            tr.dataset.exportMaster || '-'
        ]);
    });
    const ws = XLSX.utils.aoa_to_sheet(rows);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'สถานะ_Agent_รพ');
    const stamp = new Date().toISOString().slice(0, 10);
    XLSX.writeFile(wb, 'สถานะ_AOPOD_Agents_' + stamp + '.xlsx');
};

// Export Live Agent Logs modal table to Excel
window.exportAgentLogsToExcel = function(hcode) {
    if (typeof XLSX === 'undefined') {
        alert('กรุณารอไลบรารี XLSX โหลดสักครู่');
        return;
    }
    const tableEl = document.getElementById('agentStatusLogsTable');
    if (!tableEl) return;
    const wb = XLSX.utils.table_to_book(tableEl, { sheet: 'Agent_Logs' });
    const stamp = new Date().toISOString().slice(0, 10);
    XLSX.writeFile(wb, 'Agent_Logs_' + (hcode || 'hospital') + '_' + stamp + '.xlsx');
};

// Force Sync button inside modal
$('#btnForceSyncThisHosp').on('click', function() {
    const hcode = $(this).data('hcode');
    const name = $(this).data('name');
    if (!hcode) return;

    Swal.fire({
        title: `สั่ง Sync ข้อมูล: ${name}`,
        text: `เลือกรูปแบบการส่งคำสั่งดึงข้อมูลไปยัง Agent (${hcode})`,
        icon: 'question',
        showCancelButton: true,
        showDenyButton: true,
        confirmButtonText: '<i class="fa-solid fa-calendar-days me-1"></i> กำหนดช่วงวันที่เอง',
        denyButtonText: '<i class="fa-solid fa-bolt me-1"></i> ดึงด่วน 7 วันล่าสุด',
        cancelButtonText: 'ยกเลิก',
        confirmButtonColor: '#18a573',
        denyButtonColor: '#0d6efd'
    }).then((result) => {
        if (result.isConfirmed) {
            openRemoteSyncForHosp(hcode, name);
        } else if (result.isDenied) {
            $.ajax({
                url: "{{ route('manage.agents.remote-sync') }}",
                method: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    target: hcode,
                    sync_type: 'all'
                },
                success: function(res) {
                    Swal.fire('ส่งคำสั่งสำเร็จ!', res.message, 'success');
                    $('#agentStatusModal').modal('hide');
                },
                error: function(xhr) {
                    Swal.fire('เกิดข้อผิดพลาด', xhr.responseJSON?.message || 'ไม่สามารถส่งคำสั่งได้', 'error');
                }
            });
        }
    });
});
</script>
@endpush
