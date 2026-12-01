{{-- ขนาดตัวอักษรบนจอคอมพิวเตอร์ (พื้นฐาน 14px) มือถือคงเดิม ใช้ % เพื่อให้ยังขยายตามการตั้งค่าของเบราว์เซอร์ --}}
<style>
  @media (min-width: 992px) {
    html { font-size: 87.5%; }

    /* ข้อความที่กำหนดไว้ 0.6-0.7x rem จะเหลือเล็กเกินอ่าน จึงให้ไม่ต่ำกว่า 11px */
    [style*="font-size: 0.6"], [style*="font-size:0.6"], [style*="font-size: .6"], [style*="font-size:.6"],
    [style*="font-size: 0.7"], [style*="font-size:0.7"], [style*="font-size: .7"], [style*="font-size:.7"] {
      font-size: 11px !important;
    }
  }
</style>
