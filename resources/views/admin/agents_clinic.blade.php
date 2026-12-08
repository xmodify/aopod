{{-- หน้าต่างจับคู่ห้องตรวจกับคลินิก (ใช้ใน admin/agents เปิดจากปุ่ม "ห้องตรวจ") --}}
<div class="modal fade" id="clinicModal" tabindex="-1" aria-labelledby="clinicModalTitle" aria-hidden="true"
     data-departments="{{ route('manage.clinics.departments') }}" data-groups="{{ route('manage.clinics.groups.store') }}"
     data-report="{{ route('manage.clinics.report') }}" data-token="{{ csrf_token() }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="clinicModalTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning py-2 d-none" id="clError" role="alert" style="white-space: pre-line;"></div>

                <div class="small text-secondary mb-2">ห้องที่เป็น <b>ไม่นับ</b> จะไม่ถูกนำมาคำนวณในรายงานแยกคลินิก</div>
                <div class="fw-bold small mb-1" id="clSummary" aria-live="polite"></div>
                <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-2">
                    <input type="search" class="form-control form-control-sm" id="clSearch" style="max-width: 240px;" placeholder="ค้นหา รหัส ชื่อห้อง คลินิก" aria-label="ค้นหาห้องตรวจ">
                    <button type="button" class="btn btn-sm btn-success fw-bold" id="clExport"><i class="fa-solid fa-file-excel me-1"></i>ส่งออก Excel</button>
                    <button type="button" class="btn btn-sm btn-outline-success fw-bold" id="clImport"><i class="fa-solid fa-file-import me-1"></i>นำเข้า Excel</button>
                    <input type="file" class="d-none" id="clFile" accept=".xlsx,.xls">
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 w-100" id="clTable">
                        <thead class="table-light">
                            <tr>
                                <th>รหัส</th>
                                <th>ชื่อห้องตรวจ</th>
                                <th class="text-end">Visit 90 วัน</th>
                                <th style="width: 220px;">คลินิกหลัก</th>
                            </tr>
                        </thead>
                        <tbody id="clRooms"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <span class="small text-danger me-auto d-none" id="clDirty">ยังไม่ได้บันทึก</span>
                <span class="me-auto"></span>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ปิด</button>
                <button type="button" class="btn btn-primary fw-bold" id="clSave"><i class="fa-solid fa-floppy-disk me-1"></i>บันทึก</button>
            </div>
        </div>
    </div>
</div>

{{-- ค่ากลางของทั้งจังหวัด (เปิดจากปุ่ม "ตั้งค่าคลินิก" ด้านบนของหน้า) --}}
<div class="modal fade" id="clinicSettingModal" tabindex="-1" aria-labelledby="clinicSettingTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="clinicSettingTitle">ตั้งค่าคลินิก (ใช้ร่วมกันทุก รพ.)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning py-2 d-none" id="clSettingError" role="alert"></div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="fw-bold small">คลินิกหลัก</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="clAddGroup"><i class="fa-solid fa-plus me-1"></i>เพิ่มคลินิก</button>
                </div>
                <div class="d-flex flex-wrap gap-2" id="clGroups"></div>
                <hr>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="clReport">
                    <label class="form-check-label" for="clReport">แสดงรายงาน OPD แยกคลินิกในหน้าระยะเวลารอคอย</label>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="{{ asset('assets/vendor/xlsx.full.min.js') }}"></script>
<script src="{{ asset('assets/vendor/jszip/jszip.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('clinicModal');
    const settings = document.getElementById('clinicSettingModal');
    const $id = id => document.getElementById(id);
    const escapeHtml = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let hospcode = ''; // ว่าง = เปิดหน้าต่างตั้งค่าคลินิก
    let hospname = '';
    let clinics = [];
    let rooms = [];
    let changed = {}; // depcode -> clinic_code ที่แก้แล้วยังไม่บันทึก
    let table = null; // DataTable ของรายการห้อง

    const clinicName = code => clinics.find(c => c.clinic_code === code)?.clinic_name || 'ไม่นับ';

    // กล่องยืนยันต้องอยู่ภายใน modal ไม่เช่นนั้น Bootstrap จะแย่ง focus จนพิมพ์ไม่ได้
    const ask = options => Swal.fire({ target: settings, showCancelButton: true, cancelButtonText: 'ยกเลิก', ...options });
    const toast = title => Swal.fire({ toast: true, position: 'top-end', icon: 'success', title, showConfirmButton: false, timer: 2000 });
    const showError = text => {
        const box = $id(hospcode ? 'clError' : 'clSettingError');
        box.textContent = text;
        box.classList.toggle('d-none', !text);
    };

    async function api(url, method = 'GET', body = null) {
        const res = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.token },
            body: body ? JSON.stringify(body) : null,
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.message || 'HTTP ' + res.status);
        return json;
    }

    const current = room => room.depcode in changed ? changed[room.depcode] : (room.clinic_code || '');

    function renderSummary() {
        const skipped = rooms.filter(r => !current(r)).length;
        $id('clSummary').textContent = rooms.length ? `ยังไม่นับ ${skipped} จาก ${rooms.length} ห้อง` : '';
        $id('clDirty').classList.toggle('d-none', !Object.keys(changed).length);
        $id('clSave').disabled = !Object.keys(changed).length;
        // ส่งออกจากค่าที่บันทึกแล้วเท่านั้น
        $id('clExport').disabled = !rooms.length || Object.keys(changed).length > 0;
        $id('clImport').disabled = !rooms.length;
    }

    function render() {
        $id('clGroups').innerHTML = clinics.map(c => `<span class="badge bg-white text-dark border d-flex align-items-center gap-2 py-2">
                ${escapeHtml(c.clinic_name)}
                <button type="button" class="btn btn-link p-0 lh-1" data-rename="${escapeHtml(c.clinic_code)}" aria-label="แก้ชื่อ"><i class="fa-solid fa-pen"></i></button>
                <button type="button" class="btn btn-link text-danger p-0 lh-1" data-remove="${escapeHtml(c.clinic_code)}" aria-label="ลบ"><i class="fa-solid fa-xmark"></i></button>
            </span>`).join('');

        if (table) {
            table.destroy();
            table = null;
        }
        // ช่องคลินิกค้นและเรียงจากค่าที่เลือกอยู่ (data-search / data-order) ไม่ใช่จากตัวเลือกทั้งหมดใน select
        $id('clRooms').innerHTML = rooms.length ? rooms.map(r => `<tr>
                <td>${escapeHtml(r.depcode)}</td>
                <td>${escapeHtml(r.depname)}</td>
                <td class="text-end">${Number(r.visits).toLocaleString()}</td>
                <td data-search="${escapeHtml(clinicName(current(r)))}" data-order="${escapeHtml(clinicName(current(r)))}">
                    <select class="form-select form-select-sm" data-depcode="${escapeHtml(r.depcode)}" aria-label="คลินิกของ ${escapeHtml(r.depname)}">
                    <option value="">ไม่นับ</option>
                    ${clinics.map(c => `<option value="${escapeHtml(c.clinic_code)}" ${current(r) === c.clinic_code ? 'selected' : ''}>${escapeHtml(c.clinic_name)}</option>`).join('')}
                </select></td></tr>`).join('')
            : '<tr><td colspan="4" class="text-center text-secondary py-4">ยังไม่มีห้องตรวจ รพ. ต้องใช้ agent เวอร์ชันล่าสุด แล้วสั่งซิงค์หมวด "ระยะเวลารอคอย"</td></tr>';
        if (rooms.length) {
            table = $('#clTable').DataTable({
                paging: false,       // จับคู่ครบได้โดยไม่ต้องเปลี่ยนหน้า
                order: [],           // เริ่มจากลำดับ visit มากไปน้อยที่ server ส่งมา
                autoWidth: false,
                dom: 't<"small text-secondary mt-2"i>', // ช่องค้นหาอยู่นอกตาราง คู่กับปุ่ม Excel
                search: { search: $id('clSearch').value },
                language: {
                    info: 'แสดง _TOTAL_ ห้อง',
                    infoEmpty: 'ไม่พบห้อง',
                    infoFiltered: '(จากทั้งหมด _MAX_ ห้อง)',
                    zeroRecords: 'ไม่พบห้องที่ค้นหา',
                },
            });
        }
        renderSummary();
    }

    async function load() {
        showError('');
        try {
            const data = await api(`${root.dataset.departments}?hospcode=${encodeURIComponent(hospcode)}`);
            clinics = data.clinics;
            rooms = data.departments;
            $id('clReport').checked = data.report_enabled;
        } catch (e) {
            clinics = [];
            rooms = [];
            showError(e.message);
        }
        render();
    }

    async function run(action) {
        showError('');
        try {
            const result = await action();
            await load();
            toast(result.message);
        } catch (e) {
            showError(e.message);
        }
    }

    const askName = async (title, value = '') => {
        const result = await ask({ title, input: 'text', inputValue: value, confirmButtonText: 'บันทึก', inputValidator: v => v.trim() ? undefined : 'กรุณากรอกชื่อคลินิก' });
        return result.isConfirmed ? result.value.trim() : null;
    };

    document.addEventListener('click', e => {
        if (e.target.closest('.btn-clinic-setting')) {
            hospcode = '';
            clinics = [];
            rooms = [];
            changed = {};
            render();
            bootstrap.Modal.getOrCreateInstance(settings).show();
            load();
            return;
        }
        const button = e.target.closest('.btn-clinic-rooms');
        if (!button) return;
        hospcode = button.dataset.hcode;
        hospname = button.dataset.name;
        $id('clSearch').value = '';
        clinics = [];
        rooms = [];
        changed = {};
        $id('clinicModalTitle').textContent = `ห้องตรวจ: ${button.dataset.name}`;
        render();
        bootstrap.Modal.getOrCreateInstance(root).show();
        load();
    });

    $id('clRooms').addEventListener('change', e => {
        const select = e.target.closest('select[data-depcode]');
        if (!select) return;
        const room = rooms.find(r => r.depcode === select.dataset.depcode);
        if ((room.clinic_code || '') === select.value) delete changed[room.depcode];
        else changed[room.depcode] = select.value;
        const cell = select.closest('td');
        cell.dataset.search = cell.dataset.order = clinicName(select.value);
        table.row(cell.closest('tr')).invalidate('dom'); // ไม่ draw เพื่อไม่ให้แถวย้ายที่ขณะกำลังเลือก
        renderSummary();
    });

    $id('clSave').addEventListener('click', () => run(async () => {
        const departments = Object.entries(changed).map(([depcode, code]) => ({ depcode, clinic_code: code || null }));
        const result = await api(root.dataset.departments, 'PUT', { hospcode, departments });
        changed = {};
        return result;
    }));

    /** ไลบรารี xlsx เขียนรายการเลือก (dropdown) ไม่ได้ จึงเติมลงในแผ่นแรกของไฟล์เอง */
    async function withDropdown(bytes, cells, source) {
        const zip = await JSZip.loadAsync(bytes);
        const path = 'xl/worksheets/sheet1.xml';
        const rule = '<dataValidations count="1"><dataValidation type="list" allowBlank="1" showErrorMessage="1" '
            + `errorTitle="คลินิกหลัก" error="กรุณาเลือกจากรายการ" sqref="${cells}"><formula1>${source}</formula1></dataValidation></dataValidations>`;
        // ต้องอยู่หลังข้อมูล และก่อนส่วนท้ายเหล่านี้ ตามลำดับที่ Excel กำหนด
        const tail = /<(hyperlinks|printOptions|pageMargins|pageSetup|headerFooter|drawing|legacyDrawing|ignoredErrors|tableParts)\b|<\/worksheet>/;
        zip.file(path, (await zip.file(path).async('string')).replace(tail, found => rule + found));
        return zip.generateAsync({ type: 'blob', compression: 'DEFLATE', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    }

    // ไฟล์สำหรับส่งให้ รพ. กรอกว่าแต่ละห้องอยู่คลินิกไหน แล้วส่งกลับมาให้ผู้ดูแลบันทึก
    $id('clExport').addEventListener('click', async () => {
        const choices = [...clinics.map(c => c.clinic_name), 'ไม่นับ'];
        const sheet = XLSX.utils.aoa_to_sheet([
            [`จับคู่ห้องตรวจกับคลินิก: ${hospname} (${hospcode})`],
            [`เลือกช่อง "คลินิกหลัก" จากรายการ: ${choices.join(' / ')}`],
            ['ห้องที่เป็น "ไม่นับ" จะไม่ถูกนำมาคำนวณระยะเวลารอคอยในรายงานแยกคลินิก'],
            [],
            ['รหัสห้อง', 'ชื่อห้องตรวจ', 'Visit 90 วัน', 'คลินิกหลัก'],
            ...rooms.map(r => [r.depcode, r.depname, Number(r.visits), clinicName(r.clinic_code)]),
        ]);
        sheet['!cols'] = [{ wch: 12 }, { wch: 45 }, { wch: 14 }, { wch: 24 }];
        const book = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(book, sheet, 'ห้องตรวจ'); // ต้องเป็นแผ่นแรก ใช้ตอนนำเข้า
        XLSX.utils.book_append_sheet(book, XLSX.utils.aoa_to_sheet(choices.map(name => [name])), 'ตัวเลือก');

        const file = await withDropdown(XLSX.write(book, { type: 'array', bookType: 'xlsx' }),
            `D6:D${rooms.length + 5}`, `'ตัวเลือก'!$A$1:$A$${choices.length}`);
        const link = document.createElement('a');
        link.href = URL.createObjectURL(file);
        link.download = `ห้องตรวจ_${hospcode}.xlsx`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    });

    $id('clSearch').addEventListener('input', e => table?.search(e.target.value).draw());

    /** อ่านไฟล์ที่ รพ. กรอกกลับมา: เปลี่ยนเฉพาะคลินิกหลักในหน้าจอ ยังไม่บันทึกจนกว่าจะกด "บันทึก" */
    function applyFile(book) {
        const rows = XLSX.utils.sheet_to_json(book.Sheets[book.SheetNames[0]], { header: 1, defval: '' })
            .map(row => row.map(v => String(v).trim()));
        const head = rows.findIndex(row => row.includes('รหัสห้อง') && row.includes('คลินิกหลัก'));
        if (head < 0) throw new Error('ไม่พบคอลัมน์ "รหัสห้อง" และ "คลินิกหลัก" กรุณาใช้ไฟล์ที่ส่งออกจากหน้านี้');
        // รหัสห้องของแต่ละ รพ. ซ้ำกันได้ จึงรับเฉพาะไฟล์ของ รพ. ที่เปิดอยู่
        if (!rows.slice(0, head).some(row => row[0]?.endsWith(`(${hospcode})`))) {
            throw new Error(`ไฟล์นี้ไม่ใช่ของ ${hospname} (${hospcode})`);
        }

        const depCol = rows[head].indexOf('รหัสห้อง');
        const clinicCol = rows[head].indexOf('คลินิกหลัก');
        const codes = new Map([['ไม่นับ', ''], ...clinics.map(c => [c.clinic_name.trim().toLowerCase(), c.clinic_code])]);
        // Excel อาจตัดเลข 0 ข้างหน้ารหัสทิ้ง
        const key = dep => /^\d+$/.test(dep) ? String(Number(dep)) : dep;
        const byCode = new Map(rooms.map(r => [key(r.depcode), r]));
        const problems = [];
        let applied = 0;

        rows.slice(head + 1).forEach(row => {
            const dep = row[depCol] || '';
            const name = row[clinicCol] || '';
            if (!dep || !name) return; // ช่องว่าง = ไม่เปลี่ยน
            const room = byCode.get(key(dep));
            const code = codes.get(name.toLowerCase());
            if (!room) return problems.push(`ห้อง ${dep}: ไม่มีในระบบ`);
            if (code === undefined) return problems.push(`ห้อง ${dep}: ไม่รู้จักคลินิก "${name}"`);
            if (current(room) === code) return;
            if ((room.clinic_code || '') === code) delete changed[room.depcode];
            else changed[room.depcode] = code;
            applied++;
        });

        render();
        showError([
            applied ? `อ่านไฟล์แล้ว เปลี่ยน ${applied} ห้อง ตรวจสอบแล้วกด "บันทึก"` : 'อ่านไฟล์แล้ว ไม่มีห้องที่ต้องเปลี่ยน',
            ...(problems.length ? [`ข้าม ${problems.length} แถว`, ...problems.slice(0, 10)] : []),
        ].join('\n'));
    }

    $id('clImport').addEventListener('click', () => $id('clFile').click());
    $id('clFile').addEventListener('change', async e => {
        const file = e.target.files[0];
        e.target.value = ''; // เลือกไฟล์เดิมซ้ำได้
        if (!file) return;
        showError('');
        try {
            applyFile(XLSX.read(await file.arrayBuffer()));
        } catch (error) {
            showError(error.message);
        }
    });

    $id('clAddGroup').addEventListener('click', async () => {
        const name = await askName('เพิ่มคลินิก');
        if (name) run(() => api(root.dataset.groups, 'POST', { clinic_name: name }));
    });

    $id('clGroups').addEventListener('click', async e => {
        const button = e.target.closest('button[data-rename], button[data-remove]');
        if (!button) return;
        const code = button.dataset.rename || button.dataset.remove;
        const clinic = clinics.find(c => c.clinic_code === code);
        const url = `${root.dataset.groups}/${encodeURIComponent(code)}`;
        if (button.dataset.rename) {
            const name = await askName('แก้ชื่อคลินิก', clinic.clinic_name);
            if (name) run(() => api(url, 'PUT', { clinic_name: name }));
            return;
        }
        const ok = await ask({ title: `ลบคลินิก ${clinic.clinic_name}?`, text: 'ห้องตรวจของทุก รพ. ในคลินิกนี้จะกลับเป็น "ไม่นับ"', icon: 'warning', confirmButtonText: 'ลบ' });
        if (!ok.isConfirmed) return;
        Object.keys(changed).forEach(dep => { if (changed[dep] === code) delete changed[dep]; });
        run(() => api(url, 'DELETE'));
    });

    $id('clReport').addEventListener('change', async e => {
        const enabled = e.target.checked;
        const ok = await ask({
            title: enabled ? 'เปิดรายงานแยกคลินิก?' : 'ปิดรายงานแยกคลินิก?',
            text: enabled
                ? 'ตัวเลข OPD ทั้งหน้าจะคิดเฉพาะห้องตรวจที่จับคู่แล้ว รพ. ที่ยังไม่จับคู่จะไม่มีตัวเลข'
                : 'หน้าระยะเวลารอคอยจะกลับไปคิดจากทุกห้องตรวจเหมือนเดิม',
            icon: 'question',
            confirmButtonText: enabled ? 'เปิด' : 'ปิด',
        });
        if (!ok.isConfirmed) {
            e.target.checked = !enabled;
            return;
        }
        run(() => api(root.dataset.report, 'PUT', { enabled }));
    });
});
</script>
@endpush
