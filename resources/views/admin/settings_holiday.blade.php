{{-- แท็บปฏิทินวันหยุด (ใช้ใน admin/settings) --}}
<div class="tab-pane fade" id="holiday" role="tabpanel" aria-labelledby="holiday-tab"
     data-url="{{ route('manage.holidays.index') }}" data-preview="{{ route('manage.holidays.preview') }}"
     data-import="{{ route('manage.holidays.import') }}" data-token="{{ csrf_token() }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-calendar-days text-primary me-2"></i> ปฏิทินวันหยุดราชการ</h5>
            <div class="small text-secondary">ใช้แยกวันทำการและวันหยุดในรายงาน เสาร์–อาทิตย์เป็นวันหยุดอยู่แล้ว ไม่ต้องบันทึก คลิกวันในปฏิทินเพื่อเพิ่มหรือแก้ไข</div>
        </div>
        <div class="d-flex gap-2">
            <select class="form-select w-auto" id="hdYear" aria-label="ปี">
                @for ($y = now()->year + 1; $y >= now()->year - 5; $y--)
                    <option value="{{ $y }}" @selected($y === now()->year)>พ.ศ. {{ $y + 543 }}</option>
                @endfor
            </select>
            <button type="button" class="btn btn-primary" id="hdFetch"><i class="fa-solid fa-cloud-arrow-down me-1"></i> ดึงวันหยุดประจำปี</button>
        </div>
    </div>
    <div class="alert alert-warning py-2 d-none" id="hdError" role="alert"></div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="row g-2" id="hdCalendar"></div>
        </div>
        <div class="col-xl-4 position-relative">
            <div id="hdSide">
                <h6 class="fw-bold" id="hdListTitle"></h6>
                <div id="hdScroll" class="table-responsive" tabindex="0" aria-labelledby="hdListTitle">
                    <table class="table table-sm align-middle bg-white mb-0">
                        <tbody id="hdList"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    #hdCalendar table { table-layout: fixed; font-size: .8rem; text-align: center; margin: 0; }
    #hdCalendar button { width: 100%; border: 0; background: transparent; border-radius: 6px; padding: .15rem 0; }
    #hdCalendar button:hover { outline: 1px solid #0d6efd; }
    #hdCalendar button.weekend { color: #dc3545; }
    #hdCalendar button.holiday { background: #dc3545; color: #fff; font-weight: 700; }
    #hdSide { display: flex; flex-direction: column; max-height: 420px; }
    #hdScroll { overflow-y: auto; min-height: 0; }
    /* จอกว้าง: รายการสูงเท่าปฏิทินแล้วเลื่อนในกรอบของตัวเอง */
    @media (min-width: 1200px) {
        #hdSide { position: absolute; inset: 0 calc(var(--bs-gutter-x) * .5); max-height: none; }
    }
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('holiday');
    const $id = id => document.getElementById(id);
    const MONTHS = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    const SOURCES = { manual: 'กรอกเอง', download: 'ดาวน์โหลด' };
    let holidays = [];

    const escapeHtml = v => String(v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const thaiDate = d => `${Number(d.slice(8, 10))} ${MONTHS[Number(d.slice(5, 7)) - 1]}`;
    const showError = text => {
        $id('hdError').textContent = text;
        $id('hdError').classList.toggle('d-none', !text);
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

    function render() {
        const year = Number($id('hdYear').value);
        const byDate = Object.fromEntries(holidays.map(h => [h.date, h]));

        $id('hdCalendar').innerHTML = MONTHS.map((month, m) => {
            const first = new Date(year, m, 1).getDay();
            const days = new Date(year, m + 1, 0).getDate();
            const cells = [...Array(first).fill(''), ...Array.from({ length: days }, (_, i) => i + 1)];
            while (cells.length % 7) cells.push('');
            const cell = (d, col) => {
                if (!d) return '<td></td>';
                const date = `${year}-${String(m + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                const css = byDate[date] ? 'holiday' : (col === 0 || col === 6 ? 'weekend' : '');
                return `<td class="p-0"><button type="button" class="${css}" data-date="${date}" title="${escapeHtml(byDate[date]?.name || '')}">${d}</button></td>`;
            };
            let rows = '';
            for (let i = 0; i < cells.length; i += 7) rows += `<tr>${cells.slice(i, i + 7).map(cell).join('')}</tr>`;
            return `<div class="col-6 col-md-4 col-xxl-3"><div class="bg-white rounded-3 shadow-sm p-2 h-100">
                <div class="fw-bold small text-center mb-1">${month}</div>
                <table class="table table-borderless table-sm"><thead><tr>${['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'].map(d => `<th class="p-0">${d}</th>`).join('')}</tr></thead>
                <tbody>${rows}</tbody></table></div></div>`;
        }).join('');

        $id('hdListTitle').textContent = `วันหยุดที่บันทึกไว้ ${holidays.length} วัน`;
        $id('hdList').innerHTML = holidays.length ? holidays.map(h => `<tr>
                <td class="text-nowrap">${thaiDate(h.date)}</td>
                <td>${escapeHtml(h.name)}<br><small class="text-muted">${SOURCES[h.source] || ''}</small></td>
                <td class="text-end text-nowrap">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-date="${h.date}" aria-label="แก้ไข"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-delete="${h.date}" aria-label="ลบ"><i class="fa-solid fa-trash"></i></button>
                </td></tr>`).join('')
            : '<tr><td class="text-secondary">ยังไม่มีวันหยุดของปีนี้</td></tr>';
    }

    async function load() {
        showError('');
        try {
            holidays = (await api(`${root.dataset.url}?year=${$id('hdYear').value}`)).holidays;
        } catch (e) {
            holidays = [];
            showError(e.message);
        }
        render();
    }

    async function remove(date) {
        const ok = await Swal.fire({ title: `ลบวันหยุด ${thaiDate(date)}?`, icon: 'warning', showCancelButton: true, confirmButtonText: 'ลบ', cancelButtonText: 'ยกเลิก' });
        if (!ok.isConfirmed) return;
        try {
            await api(`${root.dataset.url}/${date}`, 'DELETE');
            await load();
        } catch (e) {
            showError(e.message);
        }
    }

    async function edit(date) {
        const current = holidays.find(h => h.date === date);
        const result = await Swal.fire({
            title: `วันหยุด ${thaiDate(date)}`,
            input: 'text',
            inputLabel: 'ชื่อวันหยุด',
            inputValue: current?.name || '',
            inputValidator: v => v.trim() ? undefined : 'กรุณากรอกชื่อวันหยุด',
            showCancelButton: true,
            showDenyButton: !!current,
            confirmButtonText: 'บันทึก',
            denyButtonText: 'ลบวันหยุดนี้',
            cancelButtonText: 'ยกเลิก',
        });
        if (result.isDenied) return remove(date);
        if (!result.isConfirmed) return;
        try {
            await api(root.dataset.url, 'POST', { date, name: result.value.trim() });
            await load();
        } catch (e) {
            showError(e.message);
        }
    }

    async function fetchYear() {
        showError('');
        $id('hdFetch').disabled = true;
        try {
            const list = (await api(`${root.dataset.preview}?year=${$id('hdYear').value}`)).holidays;
            if (!list.length) throw new Error('ปฏิทินออนไลน์ยังไม่มีวันหยุดของปีนี้');
            const rows = list.map((h, i) => `<label class="d-flex gap-2 align-items-start py-1 border-bottom">
                    <input type="checkbox" class="form-check-input hd-pick" value="${i}" ${h.existing === 'manual' ? 'disabled' : 'checked'}>
                    <span class="text-nowrap">${thaiDate(h.date)}</span>
                    <span>${escapeHtml(h.name)}${h.existing === 'manual' ? ' <small class="text-muted">(กรอกเองไว้แล้ว ไม่ทับ)</small>' : ''}</span></label>`).join('');
            const result = await Swal.fire({
                title: 'ตรวจรายการก่อนบันทึก',
                width: 650,
                html: `<div class="small text-danger text-start mb-2">ข้อมูลจากปฏิทินออนไลน์อาจไม่ครบหรือมีวันที่ไม่ใช่วันหยุดราชการ กรุณาเทียบกับประกาศทางราชการ</div>
                       <div class="text-start small" style="max-height: 360px; overflow-y: auto;">${rows}</div>`,
                showCancelButton: true,
                confirmButtonText: 'บันทึกที่เลือก',
                cancelButtonText: 'ยกเลิก',
                preConfirm: () => {
                    const picked = [...Swal.getPopup().querySelectorAll('.hd-pick:checked')].map(el => list[el.value]);
                    if (!picked.length) Swal.showValidationMessage('ยังไม่ได้เลือกรายการ');
                    return picked;
                },
            });
            if (!result.isConfirmed) return;
            const saved = await api(root.dataset.import, 'POST', { holidays: result.value.map(h => ({ date: h.date, name: h.name })) });
            await load();
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: saved.message, showConfirmButton: false, timer: 2500 });
        } catch (e) {
            showError(e.message);
        } finally {
            $id('hdFetch').disabled = false;
        }
    }

    root.addEventListener('click', e => {
        const button = e.target.closest('button[data-date], button[data-delete]');
        if (!button) return;
        if (button.dataset.delete) remove(button.dataset.delete);
        else edit(button.dataset.date);
    });
    $id('hdYear').addEventListener('change', load);
    $id('hdFetch').addEventListener('click', fetchYear);
    document.getElementById('holiday-tab').addEventListener('shown.bs.tab', load);
});
</script>
@endpush
