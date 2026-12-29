{{-- ฟอร์มและ Modal ของแท็บสำรองข้อมูล (ต้องอยู่นอก <form> อื่น ๆ) --}}
<form method="POST" action="{{ route('manage.backup.store') }}" id="backupCreateForm">
    @csrf
</form>

<form method="POST" id="backupDeleteForm">
    @csrf
    @method('DELETE')
</form>

<div class="modal fade" id="restoreModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="restoreForm" class="modal-content rounded-4 border-0 shadow-lg">
            @csrf
            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i> กู้คืนฐานข้อมูล
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <p class="mb-2">ข้อมูลปัจจุบันจะถูก<b>แทนที่</b>ด้วยข้อมูลจากไฟล์</p>
                <p class="font-monospace small fw-bold bg-light border rounded-3 px-3 py-2 text-break" id="restoreFilename"></p>
                <p class="small text-muted mb-3">
                    ข้อมูลที่บันทึกหลังเวลาของไฟล์จะถูกแทนที่ ระบบจะสำรองข้อมูลปัจจุบันไว้ให้อัตโนมัติก่อนกู้คืน (<code>before_restore</code>)
                    ควรทำช่วงที่ไม่มีการใช้งานหนัก และห้ามปิดหน้านี้ระหว่างกู้คืน
                </p>
                <label class="form-label small fw-bold" for="restorePassword">รหัสผ่านผู้ดูแลระบบ (เพื่อยืนยัน)</label>
                <input type="password" name="password" id="restorePassword" class="form-control" required autocomplete="current-password" style="border-radius: 12px;">
                <div class="restore-wait d-none text-primary small mt-2">
                    <span class="spinner-border spinner-border-sm me-1"></span> กำลังสำรองข้อมูลเดิมและกู้คืน กรุณารอสักครู่...
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 pb-4 px-4">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-danger rounded-pill px-4 fw-bold" id="restoreSubmitBtn">กู้คืนข้อมูล</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    $(document).ready(function () {
        // เปิดแท็บอัตโนมัติเมื่อ URL มี hash เช่น #backup
        const activateHashTab = () => {
            const hash = window.location.hash;
            if (!hash) return;
            const btn = document.querySelector(`#settingsTab button[data-bs-target="${hash}"]`);
            if (btn && window.bootstrap) {
                bootstrap.Tab.getOrCreateInstance(btn).show();
            }
        };
        activateHashTab();
        window.addEventListener('hashchange', activateHashTab);

        // เก็บ hash ตอนคลิกเปลี่ยนแท็บเพื่อให้รีเฟรชกลับมาหน้าเดิมได้
        document.querySelectorAll('#settingsTab button[data-bs-toggle="tab"]').forEach(btn => {
            btn.addEventListener('shown.bs.tab', e => {
                const target = e.target.getAttribute('data-bs-target');
                if (target) {
                    history.replaceState(null, '', target);
                }
            });
        });

        // เริ่มต้น DataTables สำหรับตารางสำรองข้อมูล (เฉพาะเมื่อมีแถวข้อมูลจริง)
        let backupDt = null;
        const hasBackupRows = $('#backupTable tbody tr td').length > 1;
        if (hasBackupRows) {
            backupDt = $('#backupTable').DataTable({
                language: {
                    url: "{{ asset('assets/vendor/datatables/th.json') }}"
                },
                ordering: true,
                order: [[2, 'desc']],
                pageLength: 10,
                columnDefs: [
                    { orderable: false, targets: 4 }
                ],
                buttons: [{
                    extend: 'excelHtml5',
                    title: 'รายการไฟล์สำรองฐานข้อมูล AOPOD',
                    filename: 'aopod_database_backups',
                    exportOptions: { columns: [0, 1, 2, 3] }
                }]
            });
        }

        // ปุ่ม Excel มุมขวาบน (ใช้มาตรฐานเดียวกับทั้งระบบ)
        $('#backupExportExcel').on('click', function () {
            if (backupDt) {
                backupDt.button(0).trigger();
            } else {
                Swal.fire({
                    icon: 'info',
                    title: 'ยังไม่มีข้อมูล',
                    text: 'ยังไม่มีไฟล์สำรองสำหรับส่งออกเป็น Excel'
                });
            }
        });

        // ป้องกันกดสร้างไฟล์สำรองซ้ำ
        $('#backupCreateForm').on('submit', function () {
            const btn = document.querySelector('.btn-backup-now');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> กำลังสำรองข้อมูล...';
            }
        });

        // เปิด Modal กู้คืน
        $(document).on('click', '.btn-restore', function () {
            document.getElementById('restoreForm').action = this.dataset.action;
            document.getElementById('restoreFilename').textContent = this.dataset.filename;
            document.getElementById('restorePassword').value = '';
            const submitBtn = document.getElementById('restoreSubmitBtn');
            if (submitBtn) submitBtn.disabled = false;
            const waitEl = document.querySelector('#restoreForm .restore-wait');
            if (waitEl) waitEl.classList.add('d-none');
        });

        $('#restoreForm').on('submit', function () {
            const submitBtn = document.getElementById('restoreSubmitBtn');
            if (submitBtn) submitBtn.disabled = true;
            const waitEl = this.querySelector('.restore-wait');
            if (waitEl) waitEl.classList.remove('d-none');
        });

        // ยืนยันการลบไฟล์สำรอง
        $(document).on('click', '.btn-delete-backup', function () {
            const action = this.dataset.action;
            const filename = this.dataset.filename;
            Swal.fire({
                title: 'ลบไฟล์สำรองนี้ใช่หรือไม่?',
                text: filename,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonText: 'ยกเลิก',
                confirmButtonText: 'ลบไฟล์'
            }).then(result => {
                if (result.isConfirmed) {
                    const form = document.getElementById('backupDeleteForm');
                    form.action = action;
                    form.submit();
                }
            });
        });
    });
</script>
@endpush
