{{-- หัวตารางเทียบ รพ. (ใช้ใน dashboard_opd_waiting) --}}
<thead style="background-color:#d9e8fb;">
  <tr class="text-center text-primary fw-semibold">
    <th class="text-start">โรงพยาบาล</th>
    <th>Visit (ราย)</th>
    @foreach ($wtColumns as $key => $label)
      <th data-col="{{ $key }}" @class(['wt-extra' => in_array($key, $wtExtra)]) title="{{ $wtTips[$key] ?? '' }}">{{ $label }}<div class="small fw-normal text-secondary">เฉลี่ย (นาที)</div></th>
    @endforeach
    <th>เกิน 2 ชม.<div class="small fw-normal text-secondary">% ของรายที่มีเวลารวม</div></th>
  </tr>
</thead>
