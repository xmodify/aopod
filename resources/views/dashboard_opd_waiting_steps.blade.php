{{-- ปุ่มเลือกจุดบริการของกราฟรายชั่วโมง (ใช้ใน dashboard_opd_waiting) --}}
<div class="d-flex flex-wrap align-items-center gap-3 small mb-2">
  <span class="text-secondary">เลือกจุดบริการ:</span>
  @foreach ($wtColumns as $key => $label)
    <label class="d-flex align-items-center gap-1 fw-semibold" style="cursor: pointer;">
      <input type="radio" class="form-check-input mt-0" name="{{ $name }}" value="{{ $key }}" data-label="{{ $label }}" @checked($loop->first)>
      {{ $label }}
    </label>
  @endforeach
</div>
