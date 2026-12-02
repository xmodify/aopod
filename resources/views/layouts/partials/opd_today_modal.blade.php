{{--
  Modal รายละเอียด "วันนี้" ราย รพ. ของหน้า OPD
  ต้องส่ง: $id, $title, $icon, $columns = [[ชื่อ, คีย์ใน $hospitalSummary, สี], ...], $hospitalSummary
  คอลัมน์เดียวจะมีแถบแสดงสัดส่วนของทั้งจังหวัด
--}}
@once
  <style>
    .opd-modal .modal-content { border: 0; border-radius: 20px; overflow: hidden; background: #f8fafc; }
    .opd-modal .stat { background: #fff; border-radius: 14px; padding: .75rem; text-align: center; box-shadow: 0 2px 10px rgba(15, 23, 42, .06); }
    .opd-modal .stat .num { font-size: 1.7rem; font-weight: 700; line-height: 1.2; }
    .opd-modal table { border-collapse: separate; border-spacing: 0 .35rem; margin: 0; }
    .opd-modal th { font-size: .85rem; color: #64748b; font-weight: 600; border: 0; background: transparent; }
    .opd-modal tbody td { background: #fff; border: 0; padding: .55rem .75rem; }
    .opd-modal tbody tr > td:first-child { border-radius: 12px 0 0 12px; }
    .opd-modal tbody tr > td:last-child { border-radius: 0 12px 12px 0; }
    .opd-modal .bar { height: 7px; border-radius: 99px; background: #e2e8f0; overflow: hidden; }
    .opd-modal .bar > span { display: block; height: 100%; border-radius: 99px; }
    @media (max-width: 575.98px) {
      .opd-modal .modal-body { padding: .6rem; }
      .opd-modal th, .opd-modal tbody td { padding: .4rem .3rem; font-size: .82rem; }
      .opd-modal .bar, .opd-modal td small { display: none; }
      .opd-modal .stat .num { font-size: 1.3rem; }
    }
  </style>
@endonce
@php
  $single = count($columns) === 1;
@endphp
<div class="modal fade opd-modal" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Label" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content shadow-lg">
      <div class="modal-header text-white border-0" style="background: linear-gradient(135deg, #2f6fb6, #4b8edc);">
        <h5 class="modal-title fw-bold" id="{{ $id }}Label"><i class="fa-solid {{ $icon }} me-2"></i>{{ $title }}</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          @foreach ($columns as [$label, $key, $color])
            <div class="col">
              <div class="stat">
                <div class="small text-secondary">{{ $label }} ทั้งจังหวัด</div>
                <div class="num" style="color: {{ $color }};">{{ number_format($hospitalSummary->sum($key)) }}</div>
              </div>
            </div>
          @endforeach
        </div>
        <div class="table-responsive">
          <table class="table align-middle">
            <thead>
              <tr>
                <th>โรงพยาบาล</th>
                @foreach ($columns as [$label])
                  <th class="text-end">{{ $label }}</th>
                @endforeach
                @if ($single)
                  <th style="width: 34%;">สัดส่วนของจังหวัด</th>
                @endif
              </tr>
            </thead>
            <tbody>
              @forelse ($hospitalSummary as $h)
                <tr>
                  <td>
                    <div class="fw-semibold text-dark">{{ $h->hospname }}</div>
                    <small class="text-muted">{{ $h->hospcode }} · {{ $h->last_updated_at ? \Carbon\Carbon::parse($h->last_updated_at)->locale('th')->isoFormat('D MMM YYYY H:mm') . ' น.' : 'ยังไม่มีข้อมูลส่ง' }}</small>
                  </td>
                  @foreach ($columns as [$label, $key, $color])
                    <td class="text-end fw-bold" style="color: {{ $color }};">{{ number_format($h->$key) }}</td>
                  @endforeach
                  @if ($single)
                    @php
                      $sum = $hospitalSummary->sum($columns[0][1]);
                      $share = $sum > 0 ? $h->{$columns[0][1]} * 100 / $sum : 0;
                    @endphp
                    <td>
                      <div class="d-flex align-items-center gap-2 justify-content-end">
                        <div class="bar flex-grow-1"><span style="width: {{ $share }}%; background: {{ $columns[0][2] }};"></span></div>
                        <span class="small text-secondary text-end" style="min-width: 3.2rem;">{{ number_format($share, 1) }}%</span>
                      </div>
                    </td>
                  @endif
                </tr>
              @empty
                <tr><td colspan="{{ count($columns) + ($single ? 2 : 1) }}" class="text-center text-secondary">ยังไม่มีข้อมูลของวันนี้</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
