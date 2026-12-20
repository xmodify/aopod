{{-- หน้าต่างตรวจสอบข้อมูลพื้นฐาน (Master Data) รายโรงพยาบาล: drugitems, labitems, pttype, doctor --}}
<div class="modal fade" id="masterDataModal" tabindex="-1" aria-labelledby="masterDataModalTitle" aria-hidden="true"
     data-base-url="{{ url('/manage/master') }}">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-2">
                <div>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="masterDataModalTitle">ข้อมูลพื้นฐาน (Master Data)</h5>
                    <div class="text-secondary small" id="masterDataModalSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="alert alert-warning py-2 d-none" id="mdError" role="alert"></div>

                <!-- Summary KPI badges -->
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex flex-wrap gap-2" id="mdSummary"></div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="form-check form-switch mb-0 small me-1">
                            <input class="form-check-input" type="checkbox" id="mdOnlyActive" checked>
                            <label class="form-check-label text-secondary fw-semibold" for="mdOnlyActive">เฉพาะ Active</label>
                        </div>
                        <input type="search" class="form-control form-control-sm" id="mdSearch" style="width: 240px;" placeholder="ค้นหารหัส ชื่อ TMT TMLT 24 หลัก...">
                        <button type="button" class="btn btn-success btn-sm rounded-pill px-3" id="mdExportExcel">
                            <i class="bi bi-file-earmark-excel"></i> Excel
                        </button>
                    </div>
                </div>

                <div class="table-responsive border rounded-3" style="max-height: 55vh;">
                    <table class="table table-sm table-hover align-middle mb-0" id="mdTable">
                        <thead class="table-light sticky-top" id="mdThead"></thead>
                        <tbody id="mdTbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 pt-2">
                <span class="small text-secondary me-auto" id="mdRowCount"></span>
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('masterDataModal');
    if (!modalEl) return;

    const baseUrl = modalEl.dataset.baseUrl;
    const $id = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const COLUMNS = {
        drugitems: [
            { key: 'icode', label: 'icode' },
            { key: 'name', label: 'ชื่อยา (Tradename)' },
            { key: 'genericname', label: 'Generic Name' },
            { key: 'strength', label: 'ความแรง' },
            { key: 'units', label: 'หน่วย' },
            { key: 'unitprice', label: 'ราคา', align: 'end' },
            { key: 'ised', label: 'บัญชี' },
            { key: 'tmtid', label: 'TMT' },
            { key: 'did', label: 'รหัส 24 หลัก' },
            { key: 'provis_unit_code', label: 'หน่วย 43 แฟ้ม' },
            { key: 'opoh_drug_code', label: 'OPOH' },
            { key: 'is_active', label: 'Active' },
        ],
        labitems: [
            { key: 'item_type', label: 'ประเภท' },
            { key: 'lccode', label: 'รหัส Lab' },
            { key: 'icode', label: 'icode' },
            { key: 'name', label: 'ชื่อรายการตรวจ' },
            { key: 'lab_group_name', label: 'กลุ่ม Lab' },
            { key: 'unit', label: 'หน่วย' },
            { key: 'unitprice', label: 'ราคา', align: 'end' },
            { key: 'tmlt', label: 'TMLT' },
            { key: 'loinc', label: 'LOINC' },
            { key: 'cscode', label: 'CSCODE' },
            { key: 'provis_labcode', label: '43 แฟ้ม' },
            { key: 'is_active', label: 'Active' },
        ],
        pttype: [
            { key: 'pttype', label: 'รหัสสิทธิ' },
            { key: 'name', label: 'ชื่อสิทธิการรักษา' },
            { key: 'pcode', label: 'pcode' },
            { key: 'hipdata_code', label: 'Hipdata' },
            { key: 'nhso_code', label: 'NHSO' },
            { key: 'pttype_std_code', label: 'รหัสมาตรฐาน 4 หลัก' },
            { key: 'provis_code', label: 'Provis' },
            { key: 'paidst', label: 'Paidst' },
            { key: 'is_active', label: 'Active' },
        ],
        doctor: [
            { key: 'code', label: 'รหัส' },
            { key: 'name', label: 'ชื่อ-สกุล' },
            { key: 'licenseno', label: 'เลข ว./ใบประกอบฯ' },
            { key: 'cid', label: 'CID 13 หลัก' },
            { key: 'spclty', label: 'สาขา (spclty)' },
            { key: 'position_name', label: 'ตำแหน่ง' },
            { key: 'provider_type_code', label: 'Provider Type (43)' },
            { key: 'is_active', label: 'Active' },
        ],
    };

    let state = { type: '', hcode: '', hname: '', rows: [], filtered: [] };

    function renderRows() {
        const cols = COLUMNS[state.type] || [];
        const q = ($id('mdSearch').value || '').trim().toLowerCase();

        state.filtered = q
            ? state.rows.filter(r => cols.some(c => String(r[c.key] ?? '').toLowerCase().includes(q)))
            : state.rows;

        $id('mdThead').innerHTML = '<tr class="small text-secondary">' +
            cols.map(c => `<th class="text-nowrap ${c.align === 'end' ? 'text-end' : ''}">${esc(c.label)}</th>`).join('') +
            '</tr>';

        if (!state.filtered.length) {
            $id('mdTbody').innerHTML = `<tr><td colspan="${cols.length}" class="text-center py-4 text-muted small">ไม่พบข้อมูลในหมวดนี้ (สามารถกด "สั่ง Sync ทุก รพ." → หมวดข้อมูลพื้นฐานเพื่อดึงข้อมูลจาก Agent)</td></tr>`;
            $id('mdRowCount').textContent = '0 รายการ';
            return;
        }

        const maxDisplay = 500;
        const slice = state.filtered.slice(0, maxDisplay);
        $id('mdTbody').innerHTML = slice.map(r => {
            return '<tr class="small">' + cols.map(c => {
                let val = r[c.key];
                let cls = c.align === 'end' ? 'text-end font-monospace' : '';
                if (c.key === 'is_active') {
                    const ok = val === 'Y';
                    return `<td><span class="badge ${ok ? 'bg-success bg-opacity-10 text-success' : 'bg-secondary bg-opacity-10 text-secondary'}">${ok ? 'Active' : 'Inactive'}</span></td>`;
                }
                if (c.key === 'item_type') {
                    const isProf = val === 'PROFILE';
                    return `<td><span class="badge ${isProf ? 'bg-purple bg-opacity-10 text-primary border' : 'bg-info bg-opacity-10 text-info'}">${esc(val)}</span></td>`;
                }
                if (c.key === 'unitprice' && val !== null && val !== undefined && val !== '') {
                    val = Number(val).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }
                if (['icode', 'lccode', 'tmtid', 'did', 'tmlt', 'loinc', 'cscode', 'pttype', 'pttype_std_code', 'cid', 'licenseno', 'code'].includes(c.key)) {
                    cls += ' font-monospace text-nowrap';
                }
                return `<td class="${cls}">${val !== null && val !== undefined && val !== '' ? esc(val) : '<span class="text-muted">-</span>'}</td>`;
            }).join('') + '</tr>';
        }).join('');

        $id('mdRowCount').textContent = state.filtered.length > maxDisplay
            ? `แสดง ${maxDisplay.toLocaleString()} จาก ${state.filtered.length.toLocaleString()} รายการ (ส่งออก Excel จะได้ครบทั้งหมด ${state.filtered.length.toLocaleString()} รายการ)`
            : `ทั้งหมด ${state.filtered.length.toLocaleString()} รายการ`;
    }

    async function loadMasterData() {
        $id('mdError').classList.add('d-none');
        $id('mdSummary').innerHTML = '';
        $id('mdTbody').innerHTML = '<tr><td colspan="12" class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>กำลังโหลดข้อมูล...</td></tr>';

        const activeParam = $id('mdOnlyActive').checked ? 'Y' : 'ALL';
        try {
            const res = await fetch(`${baseUrl}/${encodeURIComponent(state.type)}?hospcode=${encodeURIComponent(state.hcode)}&active=${activeParam}`, {
                headers: { Accept: 'application/json' },
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);

            $id('masterDataModalTitle').textContent = json.title || 'ข้อมูลพื้นฐาน';
            $id('mdSummary').innerHTML = (json.summary || []).map(s =>
                `<span class="badge bg-${esc(s.color)} bg-opacity-10 text-${esc(s.color)} border border-${esc(s.color)} border-opacity-25 px-2.5 py-1.5 rounded-pill" style="font-size: 0.78rem;">${esc(s.label)}: <b>${Number(s.value || 0).toLocaleString()}</b></span>`
            ).join('');

            state.rows = json.rows || [];
            renderRows();
        } catch (err) {
            $id('mdError').textContent = err.message || 'ไม่สามารถโหลดข้อมูลได้';
            $id('mdError').classList.remove('d-none');
            $id('mdTbody').innerHTML = '';
        }
    }

    document.addEventListener('click', e => {
        const btn = e.target.closest('.btn-view-master');
        if (!btn) return;
        state.type = btn.dataset.masterType || '';
        state.hcode = btn.dataset.hcode || '';
        state.hname = btn.dataset.name || '';
        $id('mdSearch').value = '';
        $id('mdOnlyActive').checked = true;
        $id('masterDataModalSubtitle').textContent = `${state.hname} (รหัส รพ. ${state.hcode})`;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        loadMasterData();
    });

    $id('mdSearch').addEventListener('input', renderRows);
    $id('mdOnlyActive').addEventListener('change', loadMasterData);

    $id('mdExportExcel').addEventListener('click', () => {
        if (typeof XLSX === 'undefined') {
            alert('กรุณารอไลบรารี XLSX โหลดสักครู่');
            return;
        }
        const cols = COLUMNS[state.type] || [];
        const data = [cols.map(c => c.label)];
        state.filtered.forEach(r => {
            data.push(cols.map(c => r[c.key] ?? ''));
        });
        const ws = XLSX.utils.aoa_to_sheet(data);
        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, ('master_' + state.type).substring(0, 31));
        const stamp = new Date().toISOString().slice(0, 10);
        XLSX.writeFile(wb, `master_${state.type}_${state.hcode}_${stamp}.xlsx`);
    });
});
</script>
@endpush
