{{-- แท็บตั้งค่า Smart EMR (เก็บลงตาราง main_setting เข้ารหัส API Key อัตโนมัติ) --}}
<div class="tab-pane fade" id="smart-emr" role="tabpanel" aria-labelledby="smart-emr-tab">
    <div style="max-width: 900px;">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="p-3 bg-primary bg-opacity-10 text-primary rounded-3" style="font-size: 1.8rem; width: 56px; height: 56px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <i class="fa-solid fa-cloud-arrow-down"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-1 text-dark">ตั้งค่าการเชื่อมต่อ Smart EMR เขตสุขภาพที่ 10</h5>
                <span class="text-secondary small">บันทึก URL และ JWT Secret Key ลงฐานข้อมูล (<code>main_setting</code>) โดยไม่ต้องแก้ไขไฟล์ <code>.env</code> บนเซิร์ฟเวอร์</span>
            </div>
        </div>

        <form id="smartEmrSettingsForm">
            @csrf
            <div class="p-4 bg-light rounded-4 border mb-4">
                {{-- Toggle Active --}}
                <div class="mb-4 pb-3 border-bottom">
                    <div class="d-flex justify-content-between align-items-center gap-3">
                        <div>
                            <h6 class="fw-bold text-dark mb-1">เปิดใช้งานการดึงข้อมูลจาก Smart EMR</h6>
                            <span class="text-secondary small">หากปิดไว้ ระบบ A-EMR จะค้นหาเฉพาะโรงพยาบาลที่มี AOPOD-Agent เพื่อไม่ให้เสียเวลารอ timeout</span>
                        </div>
                        <div class="form-check form-switch fs-4 mb-0">
                            <input class="form-check-input" type="checkbox" name="smart_emr_enabled" id="smart_emr_enabled" value="Y" @checked(!empty($smartEmrSettings['enabled']))>
                        </div>
                    </div>
                </div>

                {{-- URL & API Key --}}
                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold text-secondary small">Smart EMR Base URL</label>
                        <input type="url" name="smart_emr_url" id="smart_emr_url" class="form-control"
                               value="{{ $smartEmrSettings['url'] ?? '' }}"
                               placeholder="เช่น http://sr10.moph.go.th/api/smartemr (เว้นว่าง = ใช้ค่าจาก .env: {{ $smartEmrSettings['default_url'] ?? '' }})"
                               style="border-radius: 12px; padding: 0.6rem 0.8rem;">
                        <div class="form-text text-muted small">ไม่ต้องใส่เครื่องหมาย <code>/</code> ท้าย URL ระบบจะต่อ <code>/query/...</code> ให้อัตโนมัติ</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold text-secondary small">JWT Secret Key</label>
                        <div class="input-group">
                            <input type="password" name="smart_emr_api_key" id="smart_emr_api_key" class="form-control"
                                   value="" autocomplete="new-password"
                                   placeholder="{{ !empty($smartEmrSettings['has_api_key']) ? 'บันทึกไว้แล้ว (เว้นว่างไว้หากไม่ต้องการเปลี่ยน)' : 'กรอก Secret Key ให้ตรงกับที่เขตกำหนด (สำหรับเซ็น JWT)' }}"
                                   style="border-radius: 12px 0 0 12px; padding: 0.6rem 0.8rem;">
                            <button type="button" class="btn btn-outline-secondary px-3" id="btnToggleSmartEmrKey" title="แสดง/ซ่อน Key">
                                <i class="fa-solid fa-eye"></i>
                            </button>
                            <button type="button" class="btn btn-outline-success px-3" id="btnCopySmartEmrKey" title="คัดลอก Key ที่กรอก" style="border-radius: 0 12px 12px 0;">
                                <i class="fa-solid fa-copy"></i>
                            </button>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                            <div class="form-text text-muted small mb-0" id="smartEmrKeyStatus">
                                @if(!empty($smartEmrSettings['has_db_api_key']))
                                    <span class="text-success"><i class="fa-solid fa-lock me-1"></i>เข้ารหัสเก็บไว้ในฐานข้อมูลแล้ว</span>
                                @elseif(!empty($smartEmrSettings['has_api_key']))
                                    <span class="text-primary"><i class="fa-solid fa-file-lines me-1"></i>กำลังใช้ค่าจาก .env</span>
                                @else
                                    <span>ยังไม่ได้ตั้งค่า JWT Secret Key</span>
                                @endif
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="smart_emr_clear_api_key" id="smart_emr_clear_api_key" value="1">
                                <label class="form-check-label small text-danger" for="smart_emr_clear_api_key">ล้าง API Key เดิมในฐานข้อมูล</label>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Connection Test Result --}}
                <div id="smartEmrTestResult" class="alert d-none mt-3 mb-0 small" role="alert"></div>
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2">
                <button type="button" class="btn btn-outline-primary px-4 py-2.5 fw-bold" id="btnTestSmartEmr" style="border-radius: 12px;">
                    <i class="fa-solid fa-plug-circle-check me-2"></i> ทดสอบการเชื่อมต่อ
                </button>
                <button type="submit" class="btn btn-primary px-4 py-2.5 fw-bold text-white shadow-sm" style="border-radius: 12px; background: linear-gradient(135deg, #18a573 0%, #21c08b 100%); border: none;">
                    <i class="fa-solid fa-floppy-disk me-2"></i> บันทึกการตั้งค่า
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    $(document).ready(function() {
        const $keyInput = $('#smart_emr_api_key');

        $('#btnToggleSmartEmrKey').on('click', function() {
            const isPassword = $keyInput.attr('type') === 'password';
            $keyInput.attr('type', isPassword ? 'text' : 'password');
            $(this).find('i').toggleClass('fa-eye fa-eye-slash');
        });

        $('#btnCopySmartEmrKey').on('click', function() {
            const val = $keyInput.val().trim();
            if (!val) {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'warning',
                    title: 'ไม่มี Key ในช่องให้คัดลอก',
                    showConfirmButton: false,
                    timer: 2000
                });
                return;
            }
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(val).then(() => {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'คัดลอก Secret Key แล้ว', showConfirmButton: false, timer: 1800 });
                });
            } else {
                const temp = $('<input>');
                $('body').append(temp);
                temp.val(val).select();
                document.execCommand('copy');
                temp.remove();
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'คัดลอก Secret Key แล้ว', showConfirmButton: false, timer: 1800 });
            }
        });

        $('#smartEmrSettingsForm').on('submit', function(e) {
            e.preventDefault();
            Swal.fire({ title: 'กำลังบันทึกข้อมูล...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

            $.ajax({
                url: "{{ route('manage.settings.smart-emr') }}",
                method: 'POST',
                data: $(this).serialize(),
                success: function(response) {
                    $keyInput.val('').attr('type', 'password');
                    $('#btnToggleSmartEmrKey i').removeClass('fa-eye-slash').addClass('fa-eye');
                    $('#smart_emr_clear_api_key').prop('checked', false);

                    if (response.has_db_api_key) {
                        $('#smartEmrKeyStatus').html('<span class="text-success"><i class="fa-solid fa-lock me-1"></i>เข้ารหัสเก็บไว้ในฐานข้อมูลแล้ว</span>');
                        $keyInput.attr('placeholder', 'บันทึกไว้แล้ว (เว้นว่างไว้หากไม่ต้องการเปลี่ยน)');
                    } else {
                        $('#smartEmrKeyStatus').html('<span>ไม่ได้ตั้งค่าในฐานข้อมูล</span>');
                        $keyInput.attr('placeholder', 'กรอก Secret Key ให้ตรงกับที่เขตกำหนด (สำหรับเซ็น JWT)');
                    }

                    Swal.fire({
                        title: 'สำเร็จ!',
                        text: response.message || 'บันทึกการตั้งค่า Smart EMR สำเร็จแล้ว',
                        icon: 'success',
                        confirmButtonColor: '#18a573',
                        confirmButtonText: 'ตกลง'
                    });
                },
                error: function(xhr) {
                    let err = xhr.responseJSON?.message || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
                    Swal.fire({ title: 'เกิดข้อผิดพลาด', text: err, icon: 'error', confirmButtonColor: '#dc3545' });
                }
            });
        });

        $('#btnTestSmartEmr').on('click', function() {
            const $btn = $(this);
            const $result = $('#smartEmrTestResult');
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>กำลังทดสอบ...');
            $result.addClass('d-none').removeClass('alert-success alert-danger');

            $.ajax({
                url: "{{ route('manage.settings.smart-emr.test') }}",
                method: 'POST',
                data: { _token: "{{ csrf_token() }}" },
                success: function(res) {
                    const ok = Boolean(res.success);
                    const icon = ok ? 'fa-circle-check' : 'fa-triangle-exclamation';
                    $result
                        .removeClass('d-none')
                        .addClass(ok ? 'alert-success' : 'alert-danger')
                        .html(`<i class="fa-solid ${icon} me-2"></i><strong>${ok ? 'พร้อมใช้งาน:' : 'ไม่สำเร็จ:'}</strong> ${$('<div>').text(res.message || '').html()}${res.url ? `<div class="mt-1 opacity-75">ปลายทางที่ทดสอบ: <code>${$('<div>').text(res.url).html()}</code></div>` : ''}`);
                },
                error: function(xhr) {
                    const msg = xhr.responseJSON?.message || 'เกิดข้อผิดพลาดระหว่างทดสอบการเชื่อมต่อ';
                    $result.removeClass('d-none').addClass('alert-danger').text(msg);
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<i class="fa-solid fa-plug-circle-check me-2"></i> ทดสอบการเชื่อมต่อ');
                }
            });
        });
    });
</script>
@endpush
