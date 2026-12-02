{{-- ตารางเทียบราย รพ. ของปีงบที่เลือก (ใช้กับ Refer / ผ่าตัด) แถว = รพ. + ทั้งจังหวัด คลิกแถวเพื่อเปิดแท็บ รพ. ด้านล่าง
     ตัวแปรที่ต้องส่งเข้ามา:
       $cmpId      id ของส่วนนี้ (ไม่ซ้ำในหน้า)
       $cmpTitle   หัวตาราง (ใช้เป็นชื่อไฟล์ Excel ด้วย)
       $cmpNames   [hospcode => ชื่อสั้น]
       $cmpColumns [key => ['label' => ..., 'group' => ... (ไม่ใส่ก็ได้), 'class' => ... (ไม่ใส่ก็ได้)]]
       $cmpRows    [hospcode => [key => ค่า]]
       $cmpNote    คำอธิบายใต้ตาราง (ไม่ใส่ก็ได้)
       $cmpBtnText / $cmpBtnClass  หน้าตาปุ่ม Excel (ไม่ใส่ = แบบ aopod) ให้เหมือนปุ่มของแท็บ รพ. ในหน้านั้น --}}
@php
  $cmpTotal = array_fill_keys(array_keys($cmpColumns), 0);
  foreach ($cmpNames as $code => $name) {
      foreach (array_keys($cmpColumns) as $key) {
          $cmpTotal[$key] += $cmpRows[$code][$key] ?? 0;
      }
  }
  // รวมหัวกลุ่มที่ติดกัน เช่น Refer Out (4 คอลัมน์)
  $cmpGroups = [];
  foreach ($cmpColumns as $col) {
      $g = $col['group'] ?? null;
      if ($g !== null && $cmpGroups && end($cmpGroups)['label'] === $g) {
          $cmpGroups[array_key_last($cmpGroups)]['span']++;
      } else {
          $cmpGroups[] = ['label' => $g, 'span' => 1, 'class' => $col['class'] ?? ''];
      }
  }
  $cmpHasGroups = collect($cmpGroups)->contains(fn($g) => $g['label'] !== null);
@endphp

<style>
  #{{ $cmpId }}Table th, #{{ $cmpId }}Table td { white-space: nowrap; }
  #{{ $cmpId }}Table th:first-child, #{{ $cmpId }}Table td:first-child { position: sticky; left: 0; background: #fff; z-index: 1; }
  #{{ $cmpId }}Table thead th:first-child { background: #d9e8fb; }
  #{{ $cmpId }}Table tr.table-light td:first-child { background: var(--bs-table-bg); }
</style>

<section id="{{ $cmpId }}" class="pb-3">
  <div class="container-fluid">
    <div class="glass p-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h6 class="fw-bold text-primary mb-0"><i class="fa-solid fa-table me-2"></i>{{ $cmpTitle }}</h6>
        <div id="{{ $cmpId }}Export"></div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle bg-white mb-1" style="font-size: .85rem;" id="{{ $cmpId }}Table">
          <thead style="background-color:#d9e8fb;">
            @if ($cmpHasGroups)
              <tr class="text-center text-primary fw-semibold">
                <th class="text-start align-middle" rowspan="2">โรงพยาบาล</th>
                @foreach ($cmpGroups as $g)
                  <th colspan="{{ $g['span'] }}" class="{{ $g['class'] }}">{{ $g['label'] }}</th>
                @endforeach
              </tr>
              <tr class="text-center text-primary fw-semibold">
                @foreach ($cmpColumns as $col)
                  <th class="{{ $col['class'] ?? '' }}">{{ $col['label'] }}</th>
                @endforeach
              </tr>
            @else
              <tr class="text-center text-primary fw-semibold">
                <th class="text-start">โรงพยาบาล</th>
                @foreach ($cmpColumns as $col)
                  <th>{{ $col['label'] }}</th>
                @endforeach
              </tr>
            @endif
          </thead>
          <tbody>
            @foreach ($cmpNames as $code => $name)
              <tr data-code="{{ $code }}" tabindex="0" style="cursor: pointer;">
                <td class="fw-semibold text-dark">{{ $name }}</td>
                @foreach ($cmpColumns as $key => $col)
                  <td class="text-end">{{ number_format($cmpRows[$code][$key] ?? 0) }}</td>
                @endforeach
              </tr>
            @endforeach
            <tr class="table-light fw-bold">
              <td>ทั้งจังหวัด</td>
              @foreach ($cmpColumns as $key => $col)
                <td class="text-end">{{ number_format($cmpTotal[$key]) }}</td>
              @endforeach
            </tr>
          </tbody>
        </table>
      </div>
      <div class="small text-secondary">เลื่อนซ้ายขวาเพื่อดูคอลัมน์ที่เหลือ คลิกแถวเพื่อดูตารางและกราฟรายเดือนของ รพ. นั้น{{ !empty($cmpNote) ? ' ' . $cmpNote : '' }}</div>
    </div>
  </div>
</section>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const id = @json($cmpId);
  const section = document.getElementById(id);
  if (window.jQuery && jQuery.fn.DataTable && jQuery.fn.dataTable.Buttons) {
    const table = jQuery('#' + id + 'Table').DataTable({
      dom: 'rt', ordering: false, paging: false, info: false, autoWidth: false,
      buttons: [{ extend: 'excelHtml5', text: @json($cmpBtnText ?? '<i class="bi bi-file-earmark-excel"></i> Excel'), className: @json($cmpBtnClass ?? 'btn btn-success btn-sm rounded-pill px-3'), title: @json($cmpTitle) }],
    });
    table.buttons().container().appendTo('#' + id + 'Export');
  }
  const open = e => {
    const row = e.target.closest('tr[data-code]');
    const tab = row && document.getElementById('tab-' + row.dataset.code);
    if (!tab) return;
    e.preventDefault();
    bootstrap.Tab.getOrCreateInstance(tab).show();
    document.getElementById('hospPills').scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
  section.addEventListener('click', open);
  section.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') open(e); });
});
</script>
@endpush
