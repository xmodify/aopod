# AOPOD

## การเพิ่ม ลบ หรือแก้ไขโครงสร้างตาราง

ทุกครั้งที่เปลี่ยนโครงสร้างฐานข้อมูล ต้องแก้ **ทั้งสองที่ในงานเดียวกัน** โดยไม่ต้องรอให้สั่ง:

1. `docs/extracted_schemas.json` ใช้กับระบบที่ติดตั้งแล้ว ผ่านปุ่ม **Upgrade Structure** ในหน้า `manage/settings`
2. `database/migrations/` ใช้กับการติดตั้งครั้งแรก ให้ตรงกับ JSON และเช็ค `Schema::hasTable` / `Schema::hasColumn` ก่อนเสมอ เพราะฐานข้อมูลเดิมอาจมีอยู่แล้ว

ข้อควรระวัง:

- Upgrade Structure (`app/Services/SchemaUpgradeService.php`) **ลบตารางและคอลัมน์ที่ไม่มีใน JSON** จึงห้ามเพิ่มด้วย migration หรือ SQL อย่างเดียว
- `extracted_schemas.json` คือแม่แบบหลักของระบบที่ติดตั้งแล้ว ลำดับที่ถูกคือ แก้ JSON → กด Upgrade Structure → migration ให้ตรงกัน
- `php artisan db:export-schema-seeds` **เขียน `extracted_schemas.json` ใหม่ทั้งไฟล์จากฐานข้อมูลในเครื่อง** อย่ารันเมื่อฐานข้อมูลยังไม่ตรงกับ JSON เพราะสิ่งที่เพิ่งเพิ่มจะหาย
- ถ้าตารางมีข้อมูลตั้งต้น ให้ดู `docs/default_seeds.json` ด้วย (คำสั่ง export อัปเดตเฉพาะ `ipd_bed_type` กับ `budget_year` ส่วนอื่นแก้ด้วยมือ และห้ามใส่ค่าลับ)
- การกด Upgrade Structure และการรัน migrate กับฐานข้อมูลจริง ให้ผู้ใช้เป็นคนทำ

## AOPOD Agent (`agent/`): ห้ามมีหน้าต่าง cmd

บาง รพ. เคยปิดหน้าต่าง cmd แล้ว agent ปิดตามไปด้วย agent จึงต้องทำงานเบื้องหลังโดย**ไม่มีหน้าต่าง cmd หรือ console ใด ๆ**:

- build ด้วย `-H=windowsgui` เสมอ (รันจากโฟลเดอร์ `agent/`):
  ```bash
  CGO_ENABLED=0 GOOS=windows GOARCH=amd64 go build -ldflags="-H=windowsgui" -o AOPOD-Agent.exe .
  ```
- ห้ามเรียก `cmd.exe`, ไฟล์ `.bat` หรือ PowerShell จาก agent รวมถึงตอนอัปเดตตัวเอง ให้สั่งรันไฟล์ exe โดยตรง
- การซ่อนหน้าต่างภายหลัง (`HideConsoleWindow`) ไม่พอ เพราะบางเครื่องซ่อนไม่ได้
- log ต้องเขียนลงไฟล์ ห้ามพึ่งข้อความที่แสดงบน console

## การออกเวอร์ชัน agent

- เลขเวอร์ชันอยู่ที่ `AppVersion` ใน `agent/config/config.go` ต้อง commit พร้อม `agent/AOPOD-Agent.exe` ที่ build จากโค้ดเดียวกัน
- เมื่อเครื่องจริง Git Pull ได้เลขเวอร์ชันใหม่ **agent ทุก รพ. จะอัปเดตตัวเองทันที** ต้องให้ผู้ใช้ยืนยันก่อน push

## ตารางแสดงข้อมูล (UI)

- ทุกหน้าที่มีตารางแสดงข้อมูล (รวมถึงตารางใน Modal และตาราง Heatmap) **ต้องมีปุ่ม Excel (`.xlsx`) ที่มุมขวาบนของตารางเสมอ** โดยใช้รูปแบบเดียวกับทั้งระบบ (`btn btn-success btn-sm rounded-pill px-3` พร้อมไอคอน `<i class="bi bi-file-earmark-excel"></i> Excel`)
- **หัวคอลัมน์ (`<th>`) ของทุกตารางแสดงข้อมูล (รวมถึงตารางใน Modal) ต้องคลิกเพื่อเรียงลำดับข้อมูล (Sort น้อย→มาก / มาก→น้อย) ได้เสมอ** (ยกเว้นคอลัมน์ปุ่มจัดการ/Action)
- **วันที่ในตารางแสดงข้อมูล (รวมถึงใน Modal) ต้องแสดงเป็นรูปแบบวันที่ไทยตัวย่อเสมอ** เช่น `20 ธ.ค. 2569` (หรือ `20 ธ.ค. 2569 00:05` หากมีเวลา) โดยเวลาเรียงลำดับ (Sort) ให้เรียงตามค่าวันที่สากล (`YYYY-MM-DD`) เพื่อความถูกต้อง
- ห้ามเขียน `<?xml` ตรง ๆ ในไฟล์ `.blade.php` เพราะเซิร์ฟเวอร์เปิด `short_open_tag=On` ให้แยกสตริงเป็น `'<' + '?xml ...?' + '>'`
