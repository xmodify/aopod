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
