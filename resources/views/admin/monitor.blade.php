@extends('layouts.admin')

@section('title', 'ตรวจสอบระบบ - AOPOD')
@section('header_title', 'ตรวจสอบระบบ (Server Monitor)')

@section('content')
<div class="row g-4">
    <div class="col-12">
        <div class="glass-card">
            {{-- Tab Navigation --}}
            <ul class="nav nav-pills mb-4 pb-2 border-bottom" id="settingsTab" role="tablist" style="gap: 10px;">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold px-4 py-2.5 d-flex align-items-center gap-2" id="scheduler-tab" data-bs-toggle="tab" data-bs-target="#scheduler" type="button" role="tab" aria-controls="scheduler" aria-selected="true" style="border-radius: 12px; transition: all 0.2s;">
                        <i class="fa-solid fa-clock-rotate-left"></i> สถานะ Scheduler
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
                {{-- Tab 1: สถานะ Scheduler + cron --}}
                @include('admin.monitor_scheduler')

                {{-- Tab 2: สำรองข้อมูล --}}
                @include('admin.settings_backup')

                {{-- Tab 3: Log ระบบ --}}
                @include('admin.settings_log')
            </div>
        </div>
    </div>
</div>

{{-- ฟอร์ม/Modal ของแท็บสำรองข้อมูลและ Log (ต้องอยู่นอก container อื่น ๆ) --}}
@include('admin.settings_backup_forms')
@include('admin.settings_log_modal')
@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables-buttons/js/buttons.bootstrap5.min.js') }}"></script>
<script src="{{ asset('assets/vendor/jszip/jszip.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables-buttons/js/buttons.html5.min.js') }}"></script>
@endpush
