{{-- ตารางเทียบ IPD ราย รพ. ของปีงบหรือเดือนที่เลือก (ใช้ใน dashboard) คลิกแถวเพื่อเปิดแท็บ รพ. ด้านล่าง --}}
@php
  $ipdNames = [
    '10985' => 'ชานุมาน', '10986' => 'ปทุมราชวงศา', '10987' => 'พนา', '10988' => 'เสนางคนิคม',
    '10989' => 'หัวตะพาน', '10990' => 'ลืออำนาจ', '10703' => 'อำนาจเจริญ',
  ];
  $yearName = $budget_year_select->firstWhere('LEAVE_YEAR_ID', $budget_year)->LEAVE_YEAR_NAME ?? $budget_year;

  $monthName = $month ? ' เดือน' . [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'][$month] : '';

  // รวมยอดของช่วงที่เลือก สูตรเดียวกับตารางราย รพ. ($compare_days = จำนวนวันของปีงบหรือเดือน)
  $summary = function (array $s) use ($compare_days) {
      return $s + [
          'occupancy' => $s['beds'] > 0 && $compare_days > 0 && $s['an'] > 0 ? $s['admdate'] * 100 / ($s['beds'] * $compare_days) : null,
          'active' => $compare_days > 0 && $s['an'] > 0 ? $s['admdate'] / $compare_days : null,
          'cmi' => $s['an'] > 0 ? $s['adjrw'] / $s['an'] : null,
      ];
  };

  $rows = [];
  $all = ['an' => 0, 'admdate' => 0, 'beds' => 0, 'adjrw' => 0, 'income' => 0];
  foreach ($ipdNames as $code => $name) {
      $months = $month ? $ipdMonths[$code]->where('month_no', $month) : $ipdMonths[$code];
      $s = [
          'an' => $months->sum('an_total'),
          'admdate' => $months->sum('admdate'),
          'beds' => (int) ($months->first()->bed_report ?? 0),
          'adjrw' => $months->sum('adjrw'),
          'income' => $months->sum('inc_total'),
      ];
      if ($s['an'] > 0) {
          foreach ($all as $key => $value) {
              $all[$key] += $s[$key];
          }
      }
      $rows[$code] = $summary($s) + ['name' => 'รพ.' . $name];
  }
  $rows[''] = $summary($all) + ['name' => 'ทั้งจังหวัด'];
  $compareTitle = "เทียบบริการผู้ป่วยใน IPD ราย รพ. {$yearName}{$monthName}";
  $show = fn($v, int $decimals = 0, string $suffix = '') => $v === null ? '–' : number_format($v, $decimals) . $suffix;
@endphp

<style>
  #ipdCompareTable th:first-child, #ipdCompareTable td:first-child { position: sticky; left: 0; background: #fff; white-space: nowrap; z-index: 1; }
  #ipdCompareTable thead th:first-child { background: #d9e8fb; }
  #ipdCompareTable tr.table-light td:first-child { background: var(--bs-table-bg); }
</style>
<section id="ipdCompare" class="pb-3">
  <div class="container-fluid">
    <div class="glass p-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h6 class="fw-bold text-primary mb-0"><i class="fa-solid fa-table me-2"></i>{{ $compareTitle }}</h6>
        <div id="ipdCompareExport"></div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle bg-white mb-1" style="font-size: .85rem;" id="ipdCompareTable">
          <thead style="background-color:#d9e8fb;">
            <tr class="text-center text-primary fw-semibold">
              <th class="text-start">โรงพยาบาล</th>
              <th>จำนวน AN</th>
              <th>วันนอนรวม</th>
              <th>เตียง (รายงาน)</th>
              <th>อัตราครองเตียง (%)</th>
              <th>Active Base (เตียง)</th>
              <th>AdjRW</th>
              <th>CMI</th>
              <th>ค่ารักษารวม</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($rows as $code => $r)
              <tr @if ($code !== '') data-code="{{ $code }}" tabindex="0" style="cursor: pointer;" @else class="table-light fw-bold" @endif>
                <td class="fw-semibold text-dark">{{ $r['name'] }}</td>
                <td class="text-end">{{ number_format($r['an']) }}</td>
                <td class="text-end">{{ number_format($r['admdate']) }}</td>
                <td class="text-end">{{ $r['beds'] ? number_format($r['beds']) : '–' }}</td>
                <td class="text-end fw-bold text-success">{{ $show($r['occupancy'], 2, '%') }}</td>
                <td class="text-end">{{ $show($r['active'], 2) }}</td>
                <td class="text-end">{{ number_format($r['adjrw'], 2) }}</td>
                <td class="text-end text-primary">{{ $show($r['cmi'], 2) }}</td>
                <td class="text-end">{{ number_format($r['income'], 2) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="small text-secondary">อัตราครองเตียงคิดจากวันนอนของผู้ป่วยที่จำหน่ายแล้ว คลิกแถวเพื่อดูกราฟและตารางรายเดือนของ รพ. นั้น</div>
    </div>
  </div>
</section>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const open = e => {
    const row = e.target.closest('tr[data-code]');
    if (!row) return;
    e.preventDefault();
    const tab = document.getElementById('tab-' + row.dataset.code);
    bootstrap.Tab.getOrCreateInstance(tab).show();
    document.getElementById('hospPills').scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
  const table = jQuery('#ipdCompareTable').DataTable({
    dom: 'rt',
    ordering: false,
    paging: false,
    info: false,
    autoWidth: false,
    buttons: [{ extend: 'excelHtml5', text: '<i class="bi bi-file-earmark-excel"></i> Excel', className: 'btn btn-success btn-sm rounded-pill px-3', title: @json($compareTitle) }],
  });
  table.buttons().container().appendTo('#ipdCompareExport');

  const section = document.getElementById('ipdCompare');
  section.addEventListener('click', open);
  section.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') open(e); });
});
</script>
@endpush
