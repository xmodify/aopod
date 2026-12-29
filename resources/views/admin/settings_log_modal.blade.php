{{-- Modal และ Script ของแท็บ Log ระบบ (อยู่นอก .glass-card เพื่อป้องกัน stacking/overflow issue) --}}
<div class="modal fade" id="sysLogDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom px-4 py-3">
                <div>
                    <h6 class="modal-title fw-bold mb-0" id="sysLogModalTitle">รายละเอียด Log</h6>
                    <small class="text-muted" id="sysLogModalMeta"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body p-3 bg-dark">
                <pre class="text-light small mb-0 font-monospace" id="sysLogModalBody" style="white-space: pre-wrap; word-break: break-word; max-height: 60vh;"></pre>
            </div>
            <div class="modal-footer border-top px-4 py-2.5">
                <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" id="sysLogModalCopyBtn">
                    <i class="bi bi-clipboard me-1"></i> คัดลอก
                </button>
                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    $(document).ready(function () {
        const root = document.getElementById('logs');
        if (!root) return;

        const indexUrl = root.dataset.indexUrl;
        const downloadUrl = root.dataset.downloadUrl;
        const clearUrl = root.dataset.clearUrl;
        const csrfToken = root.dataset.csrf;

        let loadedOnce = false;
        let allEntries = [];
        let logDt = null;

        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));

        const levelBadgeClass = (level) => {
            if (['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'].includes(level)) {
                return 'bg-danger text-white';
            }
            if (level === 'WARNING') {
                return 'bg-warning text-dark';
            }
            if (level === 'INFO' || level === 'NOTICE') {
                return 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25';
            }
            return 'bg-light text-secondary border';
        };

        const updateDownloadHref = () => {
            const file = $('#sysLogFileSelect').val() || 'laravel.log';
            $('#sysLogDownloadBtn').attr('href', `${downloadUrl}?file=${encodeURIComponent(file)}`);
        };

        const applyClientFilter = () => {
            const levelFilter = $('#sysLogLevelSelect').val() || '';
            const keyword = ($('#sysLogSearchInput').val() || '').trim().toLowerCase();

            const filtered = allEntries.filter(row => {
                if (levelFilter === 'ERROR') {
                    if (!['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'].includes(row.level)) return false;
                } else if (levelFilter === 'BMS') {
                    if (!row.is_bms) return false;
                } else if (levelFilter && row.level !== levelFilter) {
                    return false;
                }

                if (keyword) {
                    const hay = `${row.level} ${row.env} ${row.message} ${row.detail}`.toLowerCase();
                    if (!hay.includes(keyword)) return false;
                }
                return true;
            });

            renderTable(filtered);
        };

        const renderTable = (rows) => {
            $('#sysLogShowingCount').text(rows.length.toLocaleString('th-TH'));

            if (logDt) {
                logDt.clear();
                logDt.rows.add(rows);
                logDt.draw();
                return;
            }

            logDt = $('#sysLogTable').DataTable({
                data: rows,
                language: {
                    url: "{{ asset('assets/vendor/datatables/th.json') }}"
                },
                ordering: true,
                order: [[0, 'desc']],
                pageLength: 25,
                searching: false,
                lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                columns: [
                    {
                        data: 'timestamp_sort',
                        className: 'text-nowrap small',
                        render: (data, type, row) => {
                            if (type === 'sort' || type === 'type') return data || '';
                            return esc(row.timestamp_thai || data || '-');
                        }
                    },
                    {
                        data: 'level',
                        className: 'text-nowrap',
                        render: (data, type, row) => {
                            if (type === 'sort' || type === 'type') return data || '';
                            const bmsTag = row.is_bms ? ' <span class="badge bg-info bg-opacity-10 text-dark border border-info border-opacity-25 ms-1">BMS</span>' : '';
                            return `<span class="badge ${levelBadgeClass(data)} rounded-pill px-2">${esc(data)}</span>${bmsTag}`;
                        }
                    },
                    {
                        data: 'env',
                        className: 'text-nowrap small text-secondary',
                        render: (data, type) => type === 'display' ? esc(data) : (data || '')
                    },
                    {
                        data: 'message',
                        className: 'small font-monospace text-break',
                        render: (data, type) => type === 'display' ? esc(data) : (data || '')
                    },
                    {
                        data: null,
                        orderable: false,
                        className: 'text-end text-nowrap',
                        render: (data, type, row, meta) => {
                            return `<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 btn-syslog-detail" data-idx="${meta.row}" title="ดูข้อความเต็ม">
                                        <i class="bi bi-eye"></i>
                                    </button>`;
                        }
                    }
                ],
                buttons: [{
                    extend: 'excelHtml5',
                    title: 'รายการ Log ระบบ AOPOD',
                    filename: 'aopod_system_logs',
                    exportOptions: { columns: [0, 1, 2, 3] }
                }]
            });
        };

        const loadLogs = async () => {
            const file = $('#sysLogFileSelect').val() || 'laravel.log';
            const limit = $('#sysLogLimitSelect').val() || '300';
            const refreshBtn = $('#sysLogRefreshBtn');
            const origHtml = refreshBtn.html();
            refreshBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> โหลด...');

            try {
                const res = await fetch(`${indexUrl}?file=${encodeURIComponent(file)}&limit=${encodeURIComponent(limit)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || !json.success) {
                    throw new Error(json.message || ('HTTP ' + res.status));
                }

                // อัปเดตรายการไฟล์
                const select = $('#sysLogFileSelect');
                const currentFile = json.current_file || file;
                if (Array.isArray(json.files) && json.files.length > 0) {
                    select.html(json.files.map(f =>
                        `<option value="${esc(f.filename)}" ${f.filename === currentFile ? 'selected' : ''}>${esc(f.filename)} (${esc(f.size)})</option>`
                    ).join(''));
                } else {
                    select.html('<option value="">(ไม่พบไฟล์ Log)</option>');
                }
                updateDownloadHref();

                $('#sysLogMeta').html(
                    json.current_file
                        ? `ไฟล์ <code>${esc(json.current_file)}</code> · ขนาด <b>${esc(json.file_size)}</b> · แก้ไขล่าสุด ${esc(json.file_modified_thai)} (ซ่อนค่า Token/Password อัตโนมัติ)`
                        : 'ยังไม่พบไฟล์ใน <code>storage/logs/</code>'
                );

                const c = json.counts || {};
                $('#sysLogCountError').text((c.ERROR || 0).toLocaleString('th-TH'));
                $('#sysLogCountWarning').text((c.WARNING || 0).toLocaleString('th-TH'));
                $('#sysLogCountInfo').text((c.INFO || 0).toLocaleString('th-TH'));
                $('#sysLogCountBms').text((c.BMS || 0).toLocaleString('th-TH'));
                $('#sysLogTruncatedNote').toggleClass('d-none', !json.truncated_tail);

                allEntries = Array.isArray(json.entries) ? json.entries : [];
                loadedOnce = true;
                applyClientFilter();
            } catch (err) {
                Swal.fire({
                    icon: 'error',
                    title: 'โหลด Log ไม่สำเร็จ',
                    text: err.message || 'เกิดข้อผิดพลาดในการอ่านไฟล์ Log'
                });
            } finally {
                refreshBtn.prop('disabled', false).html(origHtml);
            }
        };

        // โหลดเมื่อเปิดแท็บ #logs
        const logsTabBtn = document.getElementById('logs-tab');
        if (logsTabBtn) {
            logsTabBtn.addEventListener('shown.bs.tab', () => {
                if (!loadedOnce) {
                    loadLogs();
                } else if (logDt) {
                    logDt.columns.adjust();
                }
            });
        }
        if (window.location.hash === '#logs') {
            loadLogs();
        }

        $('#sysLogRefreshBtn').on('click', loadLogs);
        $('#sysLogFileSelect, #sysLogLimitSelect').on('change', () => {
            updateDownloadHref();
            loadLogs();
        });
        $('#sysLogLevelSelect').on('change', applyClientFilter);
        $('#sysLogSearchInput').on('input', applyClientFilter);
        $('#sysLogQuickBmsBtn').on('click', function () {
            $('#sysLogLevelSelect').val('BMS');
            $('#sysLogSearchInput').val('');
            applyClientFilter();
        });
        $('#sysLogClearFilterBtn').on('click', function () {
            $('#sysLogLevelSelect').val('');
            $('#sysLogSearchInput').val('');
            applyClientFilter();
        });

        $('#sysLogExportExcel').on('click', function () {
            if (logDt && logDt.rows().count() > 0) {
                logDt.button(0).trigger();
            } else {
                Swal.fire({
                    icon: 'info',
                    title: 'ยังไม่มีข้อมูล',
                    text: 'ไม่มีรายการ Log สำหรับส่งออกเป็น Excel'
                });
            }
        });

        $('#sysLogTable tbody').on('click', '.btn-syslog-detail', function () {
            if (!logDt) return;
            const tr = $(this).closest('tr');
            const row = logDt.row(tr).data();
            if (!row) return;

            $('#sysLogModalTitle').text(`[${row.level}] ${row.env}`);
            $('#sysLogModalMeta').text(row.timestamp_thai || row.timestamp_sort || '');
            $('#sysLogModalBody').text(row.detail || row.message || '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('sysLogDetailModal')).show();
        });

        $('#sysLogModalCopyBtn').on('click', function () {
            const text = $('#sysLogModalBody').text();
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(() => {
                    Swal.fire({ icon: 'success', title: 'คัดลอกแล้ว', timer: 1200, showConfirmButton: false });
                });
            }
        });

        $('#sysLogClearBtn').on('click', function () {
            const file = $('#sysLogFileSelect').val() || '';
            if (!file) return;

            Swal.fire({
                title: 'ล้างไฟล์ Log นี้ใช่หรือไม่?',
                text: `ข้อมูลทั้งหมดใน ${file} จะถูกล้างออก`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                confirmButtonText: 'ใช่, ล้างเลย',
                cancelButtonText: 'ยกเลิก'
            }).then(async (result) => {
                if (!result.isConfirmed) return;
                try {
                    const res = await fetch(clearUrl, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({ file })
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok || !json.success) {
                        throw new Error(json.message || ('HTTP ' + res.status));
                    }
                    Swal.fire({ icon: 'success', title: 'สำเร็จ', text: json.message, timer: 1500, showConfirmButton: false });
                    loadLogs();
                } catch (err) {
                    Swal.fire({ icon: 'error', title: 'ล้างไม่สำเร็จ', text: err.message });
                }
            });
        });
    });
</script>
@endpush
