# AOPOD

## ตารางแสดงข้อมูล (UI)

- ทุกหน้าที่มีตารางแสดงข้อมูล (รวมถึงตารางใน Modal และตาราง Heatmap) **ต้องมีปุ่ม Excel (`.xlsx`) ที่มุมขวาบนของตารางเสมอ** โดยใช้รูปแบบเดียวกับทั้งระบบ (`btn btn-success btn-sm rounded-pill px-3` พร้อมไอคอน `<i class="bi bi-file-earmark-excel"></i> Excel`)
- ห้ามเขียน `<?xml` ตรง ๆ ในไฟล์ `.blade.php` เพราะเซิร์ฟเวอร์เปิด `short_open_tag=On` ให้แยกสตริงเป็น `'<' + '?xml ...?' + '>'`
