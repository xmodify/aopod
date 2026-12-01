{{-- ตารางเทียบ OPD ราย รพ. ของปีงบหรือเดือนที่เลือก (ใช้ใน dashboard_opd) คลิกแถวเพื่อเปิดแท็บ รพ. ด้านล่าง --}}
@php
  $opdNames = [
    '10985' => 'ชานุมาน', '10986' => 'ปทุมราชวงศา', '10987' => 'พนา', '10988' => 'เสนางคนิคม',
    '10989' => 'หัวตะพาน', '10990' => 'ลืออำนาจ', '10703' => 'อำนาจเจริญ',
  ];
  // คอลัมน์ตรงกับตารางรายเดือนของแต่ละ รพ. [ชื่อ, ทศนิยม]
  $opdColumns = [
    'hn_total' => ['HN Total', 0], 'visit_total' => ['Visit Total', 0], 'visit_total_op' => ['Visit OP', 0], 'visit_total_pp' => ['Visit PP', 0],
    'inc_total' => ['ค่ารักษารวม', 2], 'inc_lab_total' => ['ค่า Lab', 2], 'inc_drug_total' => ['ค่ายา', 2],
    'visit_dent' => ['ทันตกรรม', 0], 'visit_physic' => ['กายภาพบำบัด', 0], 'visit_anc' => ['ฝากครรภ์', 0],
    'visit_healthmed' => ['แพทย์แผนไทย', 0], 'visit_telehealth' => ['การแพทย์ทางไกล', 0],
    'visit_moph_oapp_booking' => ['จองคิวนัดหมาย', 0], 'visit_moph_oapp' => ['เข้ารับบริการตามนัด', 0],
  ];
  $yearName = $budget_year_select->firstWhere('LEAVE_YEAR_ID', $budget_year)->LEAVE_YEAR_NAME ?? $budget_year;
  $monthName = $month ? ' เดือน' . [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'][$month] : '';
  $compareTitle = "เทียบบริการผู้ป่วยนอก OPD ราย รพ. {$yearName}{$monthName}";

  $rows = [];
  $all = array_fill_keys(array_keys($opdColumns), 0);
  foreach ($opdNames as $code => $name) {
      $months = $month ? $opdMonths[$code]->where('month_no', $month) : $opdMonths[$code];
      foreach (array_keys($opdColumns) as $key) {
          $rows[$code][$key] = $months->sum($key);
          $all[$key] += $rows[$code][$key];
      }
  }
@endphp

<style>
  #opdCompareTable th, #opdCompareTable td { white-space: nowrap; }
  #opdCompareTable th:first-child, #opdCompareTable td:first-child { position: sticky; left: 0; background: #fff; z-index: 1; }
  #opdCompareTable thead th:first-child { background: #d9e8fb; }
  #opdCompareTable tr.table-light td:first-child { background: var(--bs-table-bg); }
</style>

<section id="opdCompare" class="pb-3">
  <div class="container-fluid">
    <div class="glass p-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h6 class="fw-bold text-primary mb-0"><i class="fa-solid fa-table me-2"></i>{{ $compareTitle }}</h6>
        <div id="opdCompareExport"></div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle bg-white mb-1" style="font-size: .85rem;" id="opdCompareTable">
          <thead style="background-color:#d9e8fb;">
            <tr class="text-center text-primary fw-semibold">
              <th class="text-start">โรงพยาบาล</th>
              @foreach ($opdColumns as [$label])
                <th>{{ $label }}</th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            @foreach ($opdNames as $code => $name)
              <tr data-code="{{ $code }}" tabindex="0" style="cursor: pointer;">
                <td class="fw-semibold text-dark">รพ.{{ $name }}</td>
                @foreach ($opdColumns as $key => [$label, $decimals])
                  <td class="text-end">{{ number_format($rows[$code][$key], $decimals) }}</td>
                @endforeach
              </tr>
            @endforeach
            <tr class="table-light fw-bold">
              <td>ทั้งจังหวัด</td>
              @foreach ($opdColumns as $key => [$label, $decimals])
                <td class="text-end">{{ number_format($all[$key], $decimals) }}</td>
              @endforeach
            </tr>
          </tbody>
        </table>
      </div>
      <div class="small text-secondary">เลื่อนซ้ายขวาเพื่อดูคอลัมน์ที่เหลือ คลิกแถวเพื่อดูกราฟและตารางรายเดือนของ รพ. นั้น HN Total เป็นผลรวมรายเดือน คนเดียวกันที่มาหลายเดือนถูกนับซ้ำ</div>
    </div>
  </div>
</section>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const table = jQuery('#opdCompareTable').DataTable({
    dom: 'rt',
    ordering: false,
    paging: false,
    info: false,
    autoWidth: false,
    buttons: [{ extend: 'excelHtml5', text: '<i class="bi bi-file-earmark-excel"></i> Excel', className: 'btn btn-success btn-sm rounded-pill px-3', title: @json($compareTitle) }],
  });
  table.buttons().container().appendTo('#opdCompareExport');

  const open = e => {
    const row = e.target.closest('tr[data-code]');
    if (!row) return;
    e.preventDefault();
    bootstrap.Tab.getOrCreateInstance(document.getElementById('tab-' + row.dataset.code)).show();
    document.getElementById('hospPills').scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
  const section = document.getElementById('opdCompare');
  section.addEventListener('click', open);
  section.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') open(e); });
});
</script>
@endpush
