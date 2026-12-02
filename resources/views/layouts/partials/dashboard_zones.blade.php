{{-- สองโซนของหน้า dashboard (ปัจจุบัน / รายงานย้อนหลัง) และแถบตัวกรอง --}}
  <style>
    .zone { margin: 0 .5rem 1.75rem; border-radius: 22px; padding-bottom: .75rem; border: 1px solid transparent; }
    .zone-now { background: rgba(209, 250, 229, .45); border-color: rgba(16, 185, 129, .25); }
    .zone-history { background: rgba(219, 234, 254, .5); border-color: rgba(59, 130, 246, .25); scroll-margin-top: 90px; }
    /* การ์ดในโซนวันนี้ที่เปิดใช้ zone-round: มุมโค้งมน แถบสีซ้ายโค้งตามมุม */
    .zone-round .card { border-radius: 20px !important; overflow: hidden; }
    .zone-head { border-radius: 21px 21px 0 0; padding: .7rem 1rem; margin-bottom: 1rem; }
    .zone-now .zone-head { background: #d1fae5; color: #065f46; }
    .zone-history .zone-head { background: #dbeafe; color: #1e40af; }

    /* แถบตัวกรองของรายงานย้อนหลัง */
    .zone-filter { display: flex; flex-wrap: wrap; align-items: center; background: #fff; border-radius: 999px; padding: .25rem; box-shadow: 0 4px 14px rgba(30, 64, 175, .12); }
    .zone-filter label { display: flex; align-items: center; gap: .4rem; margin: 0; padding-left: .85rem; color: #3b82f6; }
    .zone-filter label + label { border-left: 1px solid #dbeafe; margin-left: .25rem; }
    .zone-filter .form-select { border: 0; background-color: transparent; font-weight: 600; color: #1e293b; width: auto; padding-left: .25rem; cursor: pointer; }
    .zone-filter .form-select:focus { box-shadow: 0 0 0 2px #93c5fd; border-radius: 999px; }
    .zone-filter .btn { border-radius: 999px; padding: .4rem 1.1rem; margin-left: .35rem; font-weight: 600; }

    /* ชื่อ รพ. บนแท็บไม่ตัดบรรทัด (แถบแท็บปัดซ้ายขวาได้อยู่แล้ว) */
    #hospPills .nav-link { white-space: nowrap; }

    /* มือถือ */
    @media (max-width: 575.98px) {
      #hospPillsContent .glass > .d-flex { flex-wrap: wrap; gap: .25rem; }
      .zone { margin-left: 0; margin-right: 0; }
      .zone-filter { width: 100%; border-radius: 16px; padding: .4rem; }
      .zone-filter label { flex: 1 1 100%; padding: .15rem .5rem; }
      .zone-filter label + label { border-left: 0; border-top: 1px solid #dbeafe; margin-left: 0; }
      .zone-filter .form-select { flex: 1; }
      .zone-filter .btn { flex: 1 1 100%; margin: .35rem 0 0; }
    }
  </style>
