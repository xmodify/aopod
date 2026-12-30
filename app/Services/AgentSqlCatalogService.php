<?php

namespace App\Services;

use App\Models\Hospital;
use App\Models\OpohDoctor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * รวมรายการคำสั่ง SQL ทุกตัวที่ AOPOD Agent ใช้ดึงข้อมูลจาก HOSxP
 * รองรับทั้งการแทนค่าตัวแปร/พารามิเตอร์เพื่อคัดลอกไปรันใน Navicat
 * และการส่งคำสั่งแบบอ่านอย่างเดียวไปรันสดผ่าน Agent (Zero-Port) เพื่อตรวจสอบความถูกต้อง
 */
class AgentSqlCatalogService
{
    public const MAX_SQL_LENGTH = 200000;

    /**
     * คืนรายการคำสั่งทั้งหมดจัดกลุ่มตามหมวดหมู่
     */
    public function getCatalog(array $activeQueries): array
    {
        $v3Proc   = $this->extractTxtSelectQueries('docs/opd_waiting_time/1.Process Service HosxpV3.txt');
        $v4Proc   = $this->extractTxtSelectQueries('docs/opd_waiting_time/1.Process Service HosxpV4.txt');
        $v3Hourly = $this->extractTxtSelectQueries('docs/opd_waiting_time/2.การวิเคราะห์รายชั่วโมง HosxpV3.txt');
        $v4Hourly = $this->extractTxtSelectQueries('docs/opd_waiting_time/2.การวิเคราะห์รายชั่วโมง HosxpV4.txt');
        $erTxt    = $this->extractTxtSelectQueries('docs/opd_waiting_time/3.ER แยกตามความรุนแรง.txt');
        $v3Vn     = $this->extractTxtSelectQueries('docs/opd_waiting_time/4.รายละเอียดรายVN HosxpV3.txt');
        $v4Vn     = $this->extractTxtSelectQueries('docs/opd_waiting_time/4.รายละเอียดรายVN HosxpV4.txt');

        return [
            [
                'key'         => 'central',
                'label'       => 'คำสั่งส่วนกลาง',
                'icon'        => 'fa-code',
                'color'       => 'primary',
                'description' => 'คำสั่งหลัก 6 ชุดที่ Agent ใช้ดึงข้อมูลสรุปเข้าสู่ระบบกลาง (ดูอย่างเดียว หากต้องแก้ไขให้ปรับในโค้ด Go Agent แล้วออกเวอร์ชันใหม่)',
                'items'       => [
                    [
                        'id'         => 'opd',
                        'category'   => 'central',
                        'title'      => '1. สรุปผู้ป่วยนอกรายวัน (OPD Summary)',
                        'desc'       => 'สถิติ HN/Visit แยก OP/PP Endpoint สิทธิการรักษา บริการเสริม และรายรับ',
                        'tables'     => 'ovst, vn_stat, pttype, visit_pttype, dtmain, physic_list, health_med_service, person_anc_service, moph_appointment_list',
                        'version'    => 'ALL',
                        'param_mode' => 'date_pairs',
                        'source_key' => 'opd',
                        'sql'        => $activeQueries['opd'] ?? '',
                    ],
                    [
                        'id'         => 'ipd',
                        'category'   => 'central',
                        'title'      => '2. สรุปผู้ป่วยในรายวัน (IPD Summary)',
                        'desc'       => 'จำนวน AN วันนอน อัตราครองเตียง Active Bed CMI AdjRW และรายรับ',
                        'tables'     => 'ipt, an_stat, pttype',
                        'version'    => 'ALL',
                        'param_mode' => 'bed_then_date_pair',
                        'source_key' => 'ipd',
                        'sql'        => $activeQueries['ipd'] ?? '',
                    ],
                    [
                        'id'         => 'refer',
                        'category'   => 'central',
                        'title'      => '3. ส่งต่อผู้ป่วย (Refer Summary)',
                        'desc'       => 'ยอด Refer In / Refer Out / Refer Back แยกในจังหวัด–ต่างจังหวัด และ OPD/IPD',
                        'tables'     => 'ovst, ipt, referout, referin, refer_reply, hospcode',
                        'version'    => 'ALL',
                        'param_mode' => 'date_pairs',
                        'source_key' => 'refer',
                        'sql'        => $activeQueries['refer'] ?? '',
                    ],
                    [
                        'id'         => 'operation',
                        'category'   => 'central',
                        'title'      => '4. ผ่าตัด / หัตถการ (Operation Summary)',
                        'desc'       => 'จำนวนหัตถการผ่าตัดรายวันตามวันที่ขอผ่าตัด (request_date)',
                        'tables'     => 'operation_list',
                        'version'    => 'ALL',
                        'param_mode' => 'date_pairs',
                        'source_key' => 'operation',
                        'sql'        => $activeQueries['operation'] ?? '',
                    ],
                    [
                        'id'         => 'bed_total',
                        'category'   => 'central',
                        'title'      => '5. เตียงรวม รพ. (Bed Total Snapshot)',
                        'desc'       => 'จำนวนเตียงเปิดใช้และเตียงครองปัจจุบันแบบ Real-time',
                        'tables'     => 'ward, ipt, iptadm, bedno',
                        'version'    => 'ALL',
                        'param_mode' => 'single_bed',
                        'source_key' => 'bed_total',
                        'sql'        => $activeQueries['bed_total'] ?? '',
                    ],
                    [
                        'id'         => 'bed_dep',
                        'category'   => 'central',
                        'title'      => '6. เตียงแยกแผนก (Bed Department)',
                        'desc'       => 'จำนวนเตียงและผู้ป่วยครองปัจจุบันแยกตาม export_code',
                        'tables'     => 'bedno, ipt, iptadm',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'source_key' => 'bed_dep',
                        'sql'        => $activeQueries['bed_dep'] ?? '',
                    ],
                ],
            ],
            [
                'key'         => 'waiting_opd',
                'label'       => 'ระยะเวลารอคอย OPD',
                'icon'        => 'fa-clock',
                'color'       => 'warning',
                'description' => 'ดึงตรงจากไฟล์ docs/opd_waiting_time/*.txt (สลับ V3 / V4 อัตโนมัติตามรุ่น HOSxP ของ รพ. ที่เลือก — จำนวนเท่ากันทั้ง 2 รุ่น)',
                'items'       => [
                    [
                        'id'         => 'wait_opd_process_summary',
                        'category'   => 'waiting_opd',
                        'title'      => '1. Process Service — ภาพรวม OPD',
                        'desc'       => 'สรุปค่าเฉลี่ยทุกช่วงเวลาของ OPD รวม Lab + X-ray ในตารางเดียว (ตัด ER, ฟอกเลือด, Admit, Telehealth และเคสมียาจบที่เวลารับยา)',
                        'desc_v3'    => 'V3: จาก service_time (service16 → service19 → service7) + lab_head (confirm=Y) + xray_report (OPD ถึง examined)',
                        'desc_xe4'   => 'XE4: จาก rx_dispenser_detail (type 4) → ovst_service_time → service7/rx_stat + lab_head (confirm=Y) + xray_report',
                        'tables'     => 'ovst, ovstist, service_time, opitemrece, er_regist, lab_head, xray_report, doctor_operation',
                        'tables_v3'  => 'ovst, ovstist, service_time, opitemrece, er_regist, lab_head, xray_report, doctor_operation',
                        'tables_xe4' => 'ovst, ovstist, service_time, ovst_service_time, rx_dispenser_detail, rx_stat, opitemrece, er_regist, lab_head, xray_report, doctor_operation',
                        'version'    => 'BY_HOSP',
                        'param_mode' => 'none',
                        'sql_v3'     => $v3Proc[0] ?? '',
                        'sql_xe4'    => $v4Proc[0] ?? '',
                        'sql'        => $v4Proc[0] ?? ($v3Proc[0] ?? ''),
                        'note'       => 'ดึงตรงจาก docs/opd_waiting_time/1.Process Service — ตัด ER, ฟอกเลือด (3995/39.95), Admit (an), Telehealth (export_code=5), VN ไม่ครบ 12 หลัก และเคสมียาต้องจบที่เวลารับยาเท่านั้น',
                    ],
                    [
                        'id'         => 'wait_opd_process_dep',
                        'category'   => 'waiting_opd',
                        'title'      => '1. Process Service — แยกรายแผนก (OPD)',
                        'desc'       => 'สรุปค่าเฉลี่ยทุกช่วงเวลาแยกตามห้องตรวจ main_dep (ตรงกับไฟล์ 1.Process Service Query 2)',
                        'tables'     => 'ovst, ovstist, service_time, opitemrece, er_regist, kskdepartment, lab_head, xray_report, doctor_operation',
                        'tables_v3'  => 'ovst, ovstist, service_time, opitemrece, er_regist, kskdepartment, lab_head, xray_report, doctor_operation',
                        'tables_xe4' => 'ovst, ovstist, service_time, ovst_service_time, rx_dispenser_detail, rx_stat, opitemrece, er_regist, kskdepartment, lab_head, xray_report, doctor_operation',
                        'version'    => 'BY_HOSP',
                        'param_mode' => 'none',
                        'sql_v3'     => $v3Proc[1] ?? '',
                        'sql_xe4'    => $v4Proc[1] ?? '',
                        'sql'        => $v4Proc[1] ?? ($v3Proc[1] ?? ''),
                    ],
                    [
                        'id'         => 'wait_opd_hourly',
                        'category'   => 'waiting_opd',
                        'title'      => '2. การวิเคราะห์รายชั่วโมง (OPD)',
                        'desc'       => 'สรุปค่าเฉลี่ยทุกช่วงเวลาของ OPD รวม Lab + X-ray แยกตามชั่วโมงที่มารับบริการ (0-23 น.)',
                        'tables'     => 'ovst, ovstist, service_time, opitemrece, er_regist, lab_head, xray_report, doctor_operation',
                        'tables_v3'  => 'ovst, ovstist, service_time, opitemrece, er_regist, lab_head, xray_report, doctor_operation',
                        'tables_xe4' => 'ovst, ovstist, service_time, ovst_service_time, rx_dispenser_detail, rx_stat, opitemrece, er_regist, lab_head, xray_report, doctor_operation',
                        'version'    => 'BY_HOSP',
                        'param_mode' => 'none',
                        'sql_v3'     => $v3Hourly[0] ?? '',
                        'sql_xe4'    => $v4Hourly[0] ?? '',
                        'sql'        => $v4Hourly[0] ?? ($v3Hourly[0] ?? ''),
                    ],
                    [
                        'id'         => 'wait_opd_vn_detail',
                        'category'   => 'waiting_opd',
                        'title'      => '4. รายละเอียดราย VN (ตรวจสอบรายเคส)',
                        'desc'       => 'แสดงระยะเวลารอคอยทีละ VN พร้อมแผนก Lab X-ray และแฟล็กเกิน 2 ชม./คร่อม Lab (ไม่แสดง HN/ชื่อ)',
                        'tables'     => 'ovst, ovstist, service_time, opitemrece, er_regist, kskdepartment, lab_head, xray_report, doctor_operation',
                        'tables_v3'  => 'ovst, ovstist, service_time, opitemrece, er_regist, kskdepartment, lab_head, xray_report, doctor_operation',
                        'tables_xe4' => 'ovst, ovstist, service_time, ovst_service_time, rx_dispenser_detail, rx_stat, opitemrece, er_regist, kskdepartment, lab_head, xray_report, doctor_operation',
                        'version'    => 'BY_HOSP',
                        'param_mode' => 'none',
                        'sql_v3'     => $v3Vn[0] ?? '',
                        'sql_xe4'    => $v4Vn[0] ?? '',
                        'sql'        => $v4Vn[0] ?? ($v3Vn[0] ?? ''),
                        'note'       => 'แนะนำเลือกช่วงวันที่สั้น ๆ (เช่น 1 วัน) เพื่อความรวดเร็ว; เมื่อรันผ่าน Agent จะจำกัดจำนวนแถวตามที่เลือก',
                    ],
                ],
            ],
            [
                'key'         => 'waiting_er',
                'label'       => 'ระยะเวลารอคอย ER',
                'icon'        => 'fa-truck-medical',
                'color'       => 'danger',
                'description' => 'ดึงตรงจากไฟล์ docs/opd_waiting_time/3.ER แยกตามความรุนแรง.txt (ตรงกับ erLevelQueryFor ใน waiting.go — ใช้ได้ทั้ง V3 และ XE4)',
                'items'       => [
                    [
                        'id'         => 'wait_er_level_dispo',
                        'category'   => 'waiting_er',
                        'title'      => '3. ER แยกความรุนแรง (มี disposition_decision_datetime)',
                        'desc'       => 'HOSxP รุ่นใหม่: ครบทั้งค่าเฉลี่ย เกณฑ์ทันเวลา (<=4 น./ตามระดับ/<=120 น.) และช่วง 20-70-30-120 นาที',
                        'tables'     => 'ovst, er_regist, er_emergency_type',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => $erTxt[0] ?? '',
                    ],
                    [
                        'id'         => 'wait_er_level_legacy',
                        'category'   => 'waiting_er',
                        'title'      => '3. ER แยกความรุนแรง (รุ่นเก่า ไม่มี disposition_decision_datetime)',
                        'desc'       => 'ใช้ er_regist.finish_time แทนช่วงตัดสินใจ Admit/Refer/จำหน่าย (ใช้ได้ทั้ง V3 และ XE4)',
                        'tables'     => 'ovst, er_regist, er_emergency_type',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => $erTxt[1] ?? '',
                    ],
                ],
            ],
            [
                'key'         => 'master',
                'label'       => 'ข้อมูลพื้นฐาน (Master Data)',
                'icon'        => 'fa-database',
                'color'       => 'success',
                'description' => 'คำสั่งมาตรฐานสำหรับดึงข้อมูลพื้นฐานเฉพาะรายการ Active (Agent ตรวจสอบคอลัมน์จริงก่อนรันอัตโนมัติ)',
                'items'       => [
                    [
                        'id'         => 'master_department',
                        'category'   => 'master',
                        'title'      => 'ห้องตรวจ Active (kskdepartment)',
                        'desc'       => 'รายชื่อห้องตรวจทั้งหมดที่เปิดใช้งาน พร้อมรหัส spclty และ provis_code',
                        'tables'     => 'kskdepartment, spclty',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => <<<'SQL'
SELECT
    TRIM(CAST(k.depcode AS CHAR)) AS depcode,
    COALESCE(CAST(k.department AS CHAR), '') AS depname,
    COALESCE(CAST(k.spclty AS CHAR), '') AS spclty,
    COALESCE(CAST(s.provis_code AS CHAR), '') AS provis_code
FROM kskdepartment k
LEFT JOIN spclty s ON s.spclty = k.spclty
WHERE k.depcode IS NOT NULL AND TRIM(k.depcode) <> ''
  AND k.department_active = 'Y'
ORDER BY k.depcode
SQL,
                        'note' => 'หากบาง รพ. ไม่มีคอลัมน์ department_active ให้เปลี่ยนเป็น active_status = \'Y\' หรือเอาเงื่อนไขออก',
                    ],
                    [
                        'id'         => 'master_drugitems',
                        'category'   => 'master',
                        'title'      => 'รายการยา Active (drugitems)',
                        'desc'       => 'รายการยาที่เปิดใช้งาน พร้อมชื่อสามัญ หน่วย ราคา ทุน TMT รหัส 24 หลัก',
                        'tables'     => 'drugitems',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => <<<'SQL'
SELECT
    TRIM(CAST(d.icode AS CHAR)) AS icode,
    COALESCE(CAST(d.name AS CHAR), '') AS name,
    COALESCE(CAST(d.generic_name AS CHAR), '') AS genericname,
    COALESCE(CAST(d.dosageform AS CHAR), '') AS dosageform,
    COALESCE(CAST(d.strength AS CHAR), '') AS strength,
    COALESCE(CAST(d.units AS CHAR), '') AS units,
    COALESCE(CAST(d.packqty AS CHAR), '') AS packsize,
    COALESCE(d.unitprice, 0) AS unitprice,
    COALESCE(d.unitcost, 0) AS unitcost,
    COALESCE(CAST(d.income AS CHAR), '') AS income,
    COALESCE(CAST(d.did AS CHAR), '') AS did,
    COALESCE(CAST(d.sks_drug_code AS CHAR), '') AS sks_drug_code
FROM drugitems d
WHERE d.icode IS NOT NULL AND TRIM(d.icode) <> ''
  AND d.istatus = 'Y'
ORDER BY d.icode
SQL,
                        'note' => 'คอลัมน์ TMT อาจต่างกันระหว่าง V3/XE4 (tmt_tp_code, tpu_code_list, ttmt_code, sks_drug_code)',
                    ],
                    [
                        'id'         => 'master_labitems_single',
                        'category'   => 'master',
                        'title'      => 'รายการ Lab เดี่ยว Active (lab_items)',
                        'desc'       => 'รายการตรวจทางห้องปฏิบัติการแบบรายการเดี่ยว พร้อมกลุ่ม หน่วย และราคา',
                        'tables'     => 'lab_items, lab_items_group, nondrugitems, lab_specimen_items',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => <<<'SQL'
SELECT
    TRIM(CAST(li.lab_items_code AS CHAR)) AS lccode,
    COALESCE(CAST(li.icode AS CHAR), '') AS icode,
    COALESCE(CAST(li.lab_items_name AS CHAR), '') AS name,
    COALESCE(CAST(li.lab_items_unit AS CHAR), '') AS unit,
    COALESCE(li.service_price, 0) AS unitprice,
    COALESCE(CAST(li.lab_items_group AS CHAR), '') AS lab_group_code,
    COALESCE(CAST(g.lab_items_group_name AS CHAR), '') AS lab_group_name,
    COALESCE(CAST(sp.specimen_name AS CHAR), '') AS specimen,
    COALESCE(CAST(li.tmlt_code AS CHAR), '') AS tmlt,
    COALESCE(CAST(li.loinc_code AS CHAR), '') AS loinc
FROM lab_items li
LEFT JOIN lab_items_group g ON g.lab_items_group_code = li.lab_items_group
LEFT JOIN lab_specimen_items sp ON sp.specimen_code = li.specimen_code
WHERE li.lab_items_code IS NOT NULL
  AND li.active_status = 'Y'
ORDER BY li.lab_items_code
SQL,
                        'note' => 'หากเกิด Unknown column บางฟิลด์ (เช่น tmlt_code/service_price) สามารถตัดออกหรือตรวจสอบด้วย SHOW COLUMNS FROM lab_items',
                    ],
                    [
                        'id'         => 'master_labitems_profile',
                        'category'   => 'master',
                        'title'      => 'รายการ Lab Profile Active (lab_items_sub_group)',
                        'desc'       => 'รายการตรวจทางห้องปฏิบัติการแบบชุด/โปรไฟล์',
                        'tables'     => 'lab_items_sub_group, lab_items_group, nondrugitems',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => <<<'SQL'
SELECT
    TRIM(CAST(sg.lab_items_sub_group_code AS CHAR)) AS lccode,
    COALESCE(CAST(sg.icode AS CHAR), '') AS icode,
    COALESCE(CAST(sg.lab_items_sub_group_name AS CHAR), '') AS name,
    COALESCE(CAST(sg.lab_items_group AS CHAR), '') AS lab_group_code,
    COALESCE(CAST(g.lab_items_group_name AS CHAR), '') AS lab_group_name,
    COALESCE(n.price, 0) AS unitprice
FROM lab_items_sub_group sg
LEFT JOIN lab_items_group g ON g.lab_items_group_code = sg.lab_items_group
LEFT JOIN nondrugitems n ON n.icode = sg.icode
WHERE sg.lab_items_sub_group_code IS NOT NULL
ORDER BY sg.lab_items_sub_group_code
SQL,
                    ],
                    [
                        'id'         => 'master_pttype',
                        'category'   => 'master',
                        'title'      => 'สิทธิการรักษา Active (pttype)',
                        'desc'       => 'รายการสิทธิการรักษาที่เปิดใช้ พร้อมรหัส hipdata_code, nhso_code, paidst',
                        'tables'     => 'pttype, provis_instype',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => <<<'SQL'
SELECT
    TRIM(CAST(p.pttype AS CHAR)) AS pttype,
    COALESCE(CAST(p.name AS CHAR), '') AS name,
    COALESCE(CAST(p.pcode AS CHAR), '') AS pcode,
    COALESCE(CAST(p.hipdata_code AS CHAR), '') AS hipdata_code,
    COALESCE(CAST(p.nhso_code AS CHAR), '') AS nhso_code,
    COALESCE(CAST(p.pttype_std_code AS CHAR), '') AS pttype_std_code,
    COALESCE(NULLIF(TRIM(CAST(pi.pttype_std_code AS CHAR)), ''), CAST(pi.code AS CHAR), '') AS provis_code,
    COALESCE(CAST(p.paidst AS CHAR), '') AS paidst
FROM pttype p
LEFT JOIN provis_instype pi ON pi.code = p.nhso_code
WHERE p.pttype IS NOT NULL AND TRIM(p.pttype) <> ''
  AND p.isuse = 'Y'
ORDER BY p.pttype
SQL,
                    ],
                    [
                        'id'         => 'master_doctor',
                        'category'   => 'master',
                        'title'      => 'แพทย์ / ผู้ให้บริการ Active (doctor)',
                        'desc'       => 'รายชื่อแพทย์และบุคลากรที่เปิดใช้งาน พร้อมเลข ว. สาขา และตำแหน่ง',
                        'tables'     => 'doctor, doctor_position',
                        'version'    => 'ALL',
                        'param_mode' => 'none',
                        'sql'        => <<<'SQL'
SELECT
    TRIM(CAST(d.code AS CHAR)) AS code,
    COALESCE(CAST(d.name AS CHAR), '') AS name,
    COALESCE(CAST(d.licenseno AS CHAR), '') AS licenseno,
    COALESCE(CAST(d.spclty AS CHAR), '') AS spclty,
    COALESCE(CAST(d.position_id AS CHAR), '') AS position_id,
    COALESCE(CAST(dp.name AS CHAR), '') AS position_name,
    COALESCE(CAST(d.provider_type_code AS CHAR), '') AS provider_type_code
FROM doctor d
LEFT JOIN doctor_position dp ON dp.id = d.position_id
WHERE d.code IS NOT NULL AND TRIM(d.code) <> ''
  AND d.active = 'Y'
ORDER BY d.code
SQL,
                    ],
                ],
            ],
            [
                'key'         => 'opoh',
                'label'       => 'บริการ OPOH (ตรวจสอบยอด)',
                'icon'        => 'fa-user-doctor',
                'color'       => 'secondary',
                'description' => 'คำสั่งตรวจสอบยอดบริการแพทย์หมุนเวียน OPOH (แทนที่รายชื่อแพทย์จากทะเบียนกลางจังหวัดอัตโนมัติ)',
                'items'       => [
                    [
                        'id'         => 'opoh_opd',
                        'category'   => 'opoh',
                        'title'      => 'OPOH: สรุปผู้ป่วยนอกรายวันแยกแพทย์',
                        'desc'       => 'นับ HN/Visit แยกสิทธิ ส่งกลับ รพ.แม่ข่าย และ Admit IPD (ตัดฟอกเลือดออก)',
                        'tables'     => 'ovst, vn_stat, doctor, ovstist, pttype, hospcode, referout, ipt',
                        'version'    => 'ALL',
                        'param_mode' => 'date_pairs',
                        'sql'        => <<<'SQL'
SELECT
    ov.vstdate,
    COALESCE(d.cid, '') AS cid,
    COALESCE(d.licenseno, '') AS licenseno,
    d.name AS doctor_name,
    COUNT(DISTINCT ov.hn) AS hn_total,
    COUNT(ov.vn) AS visit_total,
    SUM(CASE WHEN p.hipdata_code IN ('UCS','WEL','DIS') THEN 1 ELSE 0 END) AS visit_ucs,
    SUM(CASE WHEN p.hipdata_code = 'OFC' THEN 1 ELSE 0 END) AS visit_ofc,
    SUM(CASE WHEN p.hipdata_code = 'LGO' THEN 1 ELSE 0 END) AS visit_lgo,
    SUM(CASE WHEN p.hipdata_code IN ('SSS','SSI') THEN 1 ELSE 0 END) AS visit_sss,
    SUM(CASE WHEN (p.hipdata_code NOT IN ('UCS','WEL','DIS','OFC','LGO','SSS','SSI') OR p.paidst IN ('01','03')) THEN 1 ELSE 0 END) AS visit_other,
    SUM(CASE WHEN ot.export_code = '5' THEN 1 ELSE 0 END) AS visit_telemed,
    SUM(CASE WHEN p.hipdata_code IN ('UCS','WEL','DIS') AND (v.pttype_in_chwpart = 'Y' OR hc.chwpart = '37' OR v.hospmain IN ({{PROVINCE_HOSPCODES}})) THEN 1 ELSE 0 END) AS visit_ucs_incup,
    SUM(CASE WHEN p.hipdata_code IN ('UCS','WEL','DIS') AND NOT (v.pttype_in_chwpart = 'Y' OR hc.chwpart = '37' OR v.hospmain IN ({{PROVINCE_HOSPCODES}})) THEN 1 ELSE 0 END) AS visit_ucs_outprov,
    COUNT(DISTINCT CASE WHEN ro.refer_hospcode = '{{MAIN_SSS_HOSPCODE}}' THEN ov.vn END) AS refer_to_origin,
    COUNT(DISTINCT CASE WHEN ipt.an IS NOT NULL THEN ov.vn END) AS admit_ipd
FROM ovst ov
JOIN vn_stat v ON v.vn = ov.vn
JOIN doctor d ON d.code = ov.doctor
LEFT JOIN ovstist ot ON ot.ovstist = ov.ovstist
LEFT JOIN pttype p ON p.pttype = ov.pttype
LEFT JOIN hospcode hc ON hc.hospcode = v.hospmain
LEFT JOIN referout ro ON ro.vn = ov.vn
LEFT JOIN ipt ON ipt.vn = ov.vn
WHERE ov.vstdate BETWEEN ? AND ?
  AND NOT EXISTS (
    SELECT 1 FROM opitemrece opr
    JOIN nondrugitems ndi ON ndi.icode = opr.icode
    WHERE opr.vn = ov.vn AND (ndi.nhso_adp_code = '71641' OR ndi.icd9cm IN ('3995', '39.95'))
  )
  AND NOT EXISTS (
    SELECT 1 FROM doctor_operation d_op
    WHERE d_op.vn = ov.vn AND d_op.icd9 IN ('3995', '39.95')
  )
  AND NOT EXISTS (
    SELECT 1 FROM ovstdiag od
    WHERE od.vn = ov.vn AND od.icd10 IN ('3995', '39.95')
  )
  AND ({{OPOH_DOCTOR_MATCH}})
GROUP BY ov.vstdate, d.cid, d.licenseno, d.name
ORDER BY ov.vstdate ASC
SQL,
                        'note' => 'ระบบแทนที่ {{OPOH_DOCTOR_MATCH}} จากรายชื่อแพทย์ Active ใน opoh_doctors อัตโนมัติ',
                    ],
                    [
                        'id'         => 'opoh_ipd',
                        'category'   => 'opoh',
                        'title'      => 'OPOH: สรุปผู้ป่วยในรายวันแยกแพทย์',
                        'desc'       => 'นับ AN วันนอน AdjRW และผ่าตัด ของแพทย์หมุนเวียน OPOH (เชื่อม dch_doctor/adm_doctor)',
                        'tables'     => 'ipt, an_stat, doctor, pttype, ipt_pttype, hospcode, operation_list',
                        'version'    => 'ALL',
                        'param_mode' => 'date_pairs',
                        'sql'        => <<<'SQL'
SELECT
    t.dchdate,
    t.cid,
    t.licenseno,
    t.doctor_name,
    COUNT(t.an) AS an_total,
    SUM(COALESCE(a.admdate, a.los, 1)) AS admdate_total,
    ROUND(SUM(COALESCE(a.rw, t.adjrw, 0)), 4) AS adjrw_total,
    COALESCE(SUM(op.op_cnt), 0) AS operation_total,
    SUM(CASE WHEN p.hipdata_code IN ('UCS','WEL','DIS') AND (hc.chwpart = '37' OR ip.hospmain IN ({{PROVINCE_HOSPCODES}})) THEN 1 ELSE 0 END) AS an_ucs_incup,
    SUM(CASE WHEN p.hipdata_code IN ('UCS','WEL','DIS') AND NOT (hc.chwpart = '37' OR ip.hospmain IN ({{PROVINCE_HOSPCODES}})) THEN 1 ELSE 0 END) AS an_ucs_outprov,
    SUM(CASE WHEN p.hipdata_code = 'OFC' THEN 1 ELSE 0 END) AS an_ofc,
    SUM(CASE WHEN p.hipdata_code = 'LGO' THEN 1 ELSE 0 END) AS an_lgo,
    SUM(CASE WHEN p.hipdata_code IN ('SSS','SSI') THEN 1 ELSE 0 END) AS an_sss,
    SUM(CASE WHEN (p.hipdata_code NOT IN ('UCS','WEL','DIS','OFC','LGO','SSS','SSI') OR p.paidst IN ('01','03')) THEN 1 ELSE 0 END) AS an_other
FROM (
    SELECT DISTINCT i.an, i.dchdate, i.pttype, i.adjrw,
        COALESCE(d.cid, '') AS cid,
        COALESCE(d.licenseno, '') AS licenseno,
        d.name AS doctor_name
    FROM ipt i
    JOIN doctor d ON (d.code = i.admdoctor OR d.code = i.dch_doctor)
    WHERE i.dchdate BETWEEN ? AND ?
      AND ({{OPOH_DOCTOR_MATCH}})
) t
JOIN an_stat a ON a.an = t.an
LEFT JOIN pttype p ON p.pttype = t.pttype
LEFT JOIN (SELECT an, MAX(hospmain) AS hospmain FROM ipt_pttype WHERE pttype_number = 1 GROUP BY an) ip ON ip.an = t.an
LEFT JOIN hospcode hc ON hc.hospcode = ip.hospmain
LEFT JOIN (SELECT an, COUNT(DISTINCT operation_id) AS op_cnt FROM operation_list GROUP BY an) op ON op.an = t.an
GROUP BY t.dchdate, t.cid, t.licenseno, t.doctor_name
ORDER BY t.dchdate ASC
SQL,
                        'note' => 'ใน Agent จริงจะตรวจคอลัมน์ ipt_doctor_list / adm_doctor เพิ่มอัตโนมัติตามรุ่น HOSxP',
                    ],
                    [
                        'id'         => 'opoh_operation',
                        'category'   => 'opoh',
                        'title'      => 'OPOH: สรุปผ่าตัด/หัตถการแยกแพทย์',
                        'desc'       => 'จำนวนเคสผ่าตัดแยก IPD/ODS และสิทธิการรักษาของแพทย์ OPOH',
                        'tables'     => 'operation_list, operation_detail, ipt, an_stat, ovst, vn_stat, ipt_pttype, pttype, hospcode, doctor',
                        'version'    => 'ALL',
                        'param_mode' => 'date_pairs',
                        'sql'        => <<<'SQL'
SELECT
    ol.operation_date,
    COALESCE(od.icdcode, '') AS icd9,
    COALESCE(ol.operation_name, '') AS operation_name,
    CASE WHEN ol.an IS NOT NULL AND ol.an != '' THEN 'IPD' ELSE 'ODS' END AS op_type,
    COALESCE(d.cid, '') AS cid,
    COALESCE(d.licenseno, '') AS licenseno,
    d.name AS doctor_name,
    COUNT(DISTINCT ol.operation_id) AS case_total,
    ROUND(COALESCE(SUM(COALESCE(a.rw, i.adjrw, 0)), 0), 4) AS adjrw_total
FROM operation_list ol
LEFT JOIN operation_detail od ON od.operation_id = ol.operation_id
LEFT JOIN ipt i ON i.an = ol.an
LEFT JOIN an_stat a ON a.an = ol.an
LEFT JOIN ovst ov ON ov.vn = ol.vn
LEFT JOIN vn_stat v ON v.vn = ol.vn
LEFT JOIN ipt_pttype ip ON ip.an = ol.an AND ip.pttype_number = 1
LEFT JOIN pttype p ON p.pttype = COALESCE(i.pttype, ov.pttype)
LEFT JOIN hospcode hc ON hc.hospcode = COALESCE(ip.hospmain, v.hospmain)
JOIN doctor d ON (d.code = ol.request_doctor OR d.code = od.doctor)
WHERE ol.operation_date BETWEEN ? AND ?
  AND ({{OPOH_DOCTOR_MATCH}})
GROUP BY ol.operation_date, od.icdcode, ol.operation_name, op_type, d.cid, d.licenseno, d.name
ORDER BY ol.operation_date ASC
SQL,
                    ],
                    [
                        'id'         => 'opoh_drug_usage',
                        'category'   => 'opoh',
                        'title'      => 'OPOH: ตรวจสอบรายการสั่งใช้ยาจาก opitemrece',
                        'desc'       => 'ดึงรายการยาที่ผูกกับบัญชียากลาง OPOH ของ รพ. ที่เลือก แยกรายวัน/OPD-IPD',
                        'tables'     => 'opitemrece, ovst, vn_stat, ipt, hospcode, pttype, drugitems',
                        'version'    => 'ALL',
                        'param_mode' => 'date_pairs',
                        'sql'        => <<<'SQL'
SELECT
    DATE_FORMAT(opr.rxdate, '%Y-%m-%d') AS rxdate,
    TRIM(CAST(opr.icode AS CHAR)) AS icode,
    d.name AS drug_name,
    CASE WHEN opr.an IS NOT NULL AND TRIM(opr.an) <> '' THEN 'IPD' ELSE 'OPD' END AS service_type,
    COUNT(DISTINCT COALESCE(NULLIF(TRIM(opr.an), ''), TRIM(COALESCE(opr.vn, '')))) AS case_count,
    COUNT(*) AS rx_count,
    SUM(COALESCE(opr.qty, 0)) AS total_qty,
    SUM(COALESCE(opr.sum_price, 0)) AS sum_price
FROM opitemrece opr
LEFT JOIN ovst o ON o.vn = opr.vn
LEFT JOIN vn_stat vs ON vs.vn = opr.vn
LEFT JOIN ipt ip ON ip.an = opr.an AND opr.an IS NOT NULL AND opr.an <> ''
LEFT JOIN pttype p ON p.pttype = COALESCE(NULLIF(opr.pttype, ''), NULLIF(ip.pttype, ''), o.pttype)
LEFT JOIN drugitems d ON d.icode = opr.icode
WHERE opr.rxdate BETWEEN ? AND ?
  AND opr.icode IN ({{OPOH_DRUG_ICODES}})
  AND COALESCE(opr.qty, 0) <> 0
GROUP BY rxdate, opr.icode, d.name, service_type
ORDER BY rxdate ASC, opr.icode ASC
SQL,
                        'note' => 'ระบบแทนที่ {{OPOH_DRUG_ICODES}} จากตารางจับคู่ยา OPOH ของ รพ. ที่เลือก (หากยังไม่จับคู่จะใส่ \'__NO_MAPPING__\')',
                    ],
                ],
            ],
        ];
    }

    /**
     * คืนค่าตัวแปรทั้งหมดสำหรับแทนที่ใน SQL ฝั่ง Browser / Server
     */
    public function getContextData(array $ppIcd10List, string $mainSssHospcode): array
    {
        $hospitals = Hospital::orderBy('hospcode')->get();
        $provinceHospcodes = $hospitals->pluck('hospcode')->filter()->values()->all();
        if (empty($provinceHospcodes)) {
            $provinceHospcodes = ['10703', '10985', '10986', '10987', '10988', '10989', '10990'];
        }

        $hosxpVersions = [];
        try {
            $hosxpVersions = DB::table('hospital_config')
                ->pluck('hosxp_version', 'hospcode')
                ->map(fn ($v) => strtolower(trim((string) $v)))
                ->all();
        } catch (\Throwable $e) {
            $hosxpVersions = [];
        }

        $hospList = [];
        foreach ($hospitals as $h) {
            $hcode = (string) ($h->hospcode ?? $h->hcode);
            $hb = Cache::get("agent_heartbeat_{$hcode}");
            $isOnline = $hb && !empty($hb['updated_at']) && (time() - strtotime($hb['updated_at'])) < 150;
            $hospList[] = [
                'hospcode'      => $hcode,
                'name'          => (string) ($h->name ?? $h->hospname ?? $hcode),
                'bed_qty'       => (int) ($h->bed_qty ?? 30) ?: 30,
                'hosxp_version' => $hosxpVersions[$hcode] ?? '',
                'is_online'     => $isOnline,
                'agent_version' => $hb['version'] ?? null,
            ];
        }

        // สร้างเงื่อนไขจับคู่แพทย์ OPOH จริงจากทะเบียนกลาง
        $opohMatch = $this->buildOpohDoctorMatchClause();

        // รายการรหัสยา OPOH ของแต่ละ รพ.
        $opohDrugIcodes = [];
        if (Schema::hasTable('opoh_hospital_drug_map')) {
            try {
                $rows = DB::table('opoh_hospital_drug_map')->select('hospcode', 'icode')->get();
                foreach ($rows as $r) {
                    $hc = trim((string) $r->hospcode);
                    $ic = trim((string) $r->icode);
                    if ($hc !== '' && $ic !== '') {
                        $opohDrugIcodes[$hc][] = $ic;
                    }
                }
            } catch (\Throwable $e) {
                $opohDrugIcodes = [];
            }
        } elseif (Schema::hasTable('opoh_drug_mappings')) {
            try {
                $rows = DB::table('opoh_drug_mappings')->select('hospcode', 'icode')->get();
                foreach ($rows as $r) {
                    $hc = trim((string) $r->hospcode);
                    $ic = trim((string) $r->icode);
                    if ($hc !== '' && $ic !== '') {
                        $opohDrugIcodes[$hc][] = $ic;
                    }
                }
            } catch (\Throwable $e) {
                $opohDrugIcodes = [];
            }
        }

        return [
            'hospitals'          => $hospList,
            'province_hospcodes' => $provinceHospcodes,
            'pp_icd10_list'      => array_values($ppIcd10List),
            'main_sss_hospcode'  => $mainSssHospcode,
            'opoh_doctor_match'  => $opohMatch,
            'opoh_drug_icodes'   => $opohDrugIcodes,
        ];
    }

    /**
     * ค้นหาเทมเพลตคำสั่ง SQL มาตรฐานตาม template_id จาก Catalog
     */
    public function findTemplateById(array $activeQueries, string $templateId): ?array
    {
        $catalog = $this->getCatalog($activeQueries);
        foreach ($catalog as $group) {
            foreach ($group['items'] ?? [] as $item) {
                if (($item['id'] ?? '') === $templateId) {
                    return $item;
                }
            }
        }
        return null;
    }

    /**
     * สร้างคำสั่ง SQL จากเทมเพลตฝั่งเซิร์ฟเวอร์โดยตรง (ไม่ต้องส่ง raw SQL ผ่าน HTTP/WAF)
     */
    public function resolveTemplateSql(
        array $activeQueries,
        string $templateId,
        string $hospcode,
        string $startDate,
        string $endDate,
        ?int $bedQty,
        array $ppIcd10List,
        string $mainSssHospcode
    ): array {
        $item = $this->findTemplateById($activeQueries, $templateId);
        if (!$item) {
            return ['ok' => false, 'status' => 404, 'error' => 'ไม่พบคำสั่ง SQL มาตรฐานที่เลือก'];
        }

        $ctx = $this->getContextData($ppIcd10List, $mainSssHospcode);
        $hosp = null;
        foreach ($ctx['hospitals'] as $h) {
            if (($h['hospcode'] ?? '') === $hospcode) {
                $hosp = $h;
                break;
            }
        }
        if (!$hosp) {
            $hosp = ['hospcode' => $hospcode, 'bed_qty' => 30, 'hosxp_version' => ''];
        }

        $hv = strtoupper((string) ($hosp['hosxp_version'] ?? ''));
        $effectiveVer = ($hv === 'V3' || $hv === 'XE4') ? $hv : 'XE4';
        if (($item['version'] ?? '') === 'BY_HOSP') {
            $rawSql = ($effectiveVer === 'V3' ? ($item['sql_v3'] ?? '') : ($item['sql_xe4'] ?? '')) ?: ($item['sql'] ?? '');
        } else {
            $rawSql = (string) ($item['sql'] ?? '');
        }

        if (trim($rawSql) === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'ไม่พบเนื้อหาคำสั่ง SQL ของเทมเพลตนี้'];
        }

        $resolvedBed = max(1, min(10000, (int) ($bedQty ?: ($hosp['bed_qty'] ?? 30))));
        $ppList = $this->quoteSqlList($ctx['pp_icd10_list'] ?? [], "'Z00', 'Z000', 'Z010'");
        $provList = $this->quoteSqlList($ctx['province_hospcodes'] ?? [], "'10703'");
        $opohMatch = (string) ($ctx['opoh_doctor_match'] ?? '1=0');
        $drugArr = $ctx['opoh_drug_icodes'][$hospcode] ?? [];
        $drugList = $this->quoteSqlList($drugArr, "'__NO_MAPPING__'");

        $endYear = (int) substr($endDate, 0, 4);
        if ($endYear <= 0) {
            $endYear = (int) date('Y');
        }
        $yearTh = $endYear < 2400 ? ($endYear + 543) : $endYear;

        $sql = str_replace(
            [
                '{{PP_ICD10_LIST}}',
                '{{HOSPCODE}}',
                '{{MAIN_HOSPCODE}}',
                '{{MAIN_SSS_HOSPCODE}}',
                '{{PROVINCE_HOSPCODES}}',
                '{{OPOH_DOCTOR_MATCH}}',
                '{{OPOH_DRUG_ICODES}}',
                '{{START_DATE}}',
                '{{END_DATE}}',
                '{{YEAR_TH}}',
            ],
            [
                $ppList,
                $hospcode,
                $hospcode,
                (string) ($ctx['main_sss_hospcode'] ?? '10703'),
                $provList,
                $opohMatch,
                $drugList,
                $startDate,
                $endDate,
                (string) $yearTh,
            ],
            $rawSql
        );

        $paramMode = (string) ($item['param_mode'] ?? 'date_pairs');
        $sql = trim($this->replaceQuestionParams($sql, $paramMode, $startDate, $endDate, $resolvedBed));

        return [
            'ok'    => true,
            'sql'   => $sql,
            'title' => (string) ($item['title'] ?? $templateId),
        ];
    }

    /**
     * ตรวจสอบ SQL แบบอ่านอย่างเดียว (Defense-in-depth ฝั่งเซิร์ฟเวอร์ก่อนส่งให้ Agent)
     */
    public function validateReadOnlySql(string $raw): array
    {
        $q = ltrim($raw, "\xEF\xBB\xBF");
        $q = trim($q);
        if ($q === '') {
            return ['ok' => false, 'error' => 'กรุณาระบุคำสั่ง SQL'];
        }
        if (strlen($q) > self::MAX_SQL_LENGTH) {
            return ['ok' => false, 'error' => 'คำสั่ง SQL ยาวเกินกำหนด (สูงสุด ' . number_format(self::MAX_SQL_LENGTH) . ' ตัวอักษร)'];
        }

        if (str_ends_with($q, ';')) {
            $q = trim(substr($q, 0, -1));
        }
        if ($q === '') {
            return ['ok' => false, 'error' => 'กรุณาระบุคำสั่ง SQL'];
        }

        $stripped = $this->stripCommentsAndLiterals($q);
        if (str_contains($stripped, ';')) {
            return ['ok' => false, 'error' => 'ไม่อนุญาตให้รันหลายคำสั่ง SQL พร้อมกัน (พบเครื่องหมาย ;)'];
        }

        $upper = strtoupper(trim($stripped));
        if (!preg_match('/^(SELECT|SHOW|WITH|EXPLAIN|DESCRIBE|DESC)\b/', $upper)) {
            return ['ok' => false, 'error' => 'อนุญาตเฉพาะคำสั่งอ่านข้อมูลเท่านั้น (SELECT, SHOW, WITH, EXPLAIN, DESCRIBE)'];
        }
        if (preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|RENAME|GRANT|REVOKE|LOCK|UNLOCK|CALL|EXECUTE|PREPARE|DEALLOCATE|SET|OUTFILE|DUMPFILE|LOAD_FILE|SHUTDOWN|FLUSH|KILL|SLEEP|BENCHMARK|HANDLER|GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS|IS_FREE_LOCK|IS_USED_LOCK|WAIT_FOR_EXECUTED_GTID_SET|MASTER_POS_WAIT)\b/', $upper, $m)) {
            return ['ok' => false, 'error' => "ไม่อนุญาตให้ใช้คำสั่ง {$m[1]} (รองรับเฉพาะการอ่านข้อมูล)"];
        }
        if (preg_match('/\bREPLACE\s+(LOW_PRIORITY\s+|DELAYED\s+)?INTO\b/', $upper)) {
            return ['ok' => false, 'error' => 'ไม่อนุญาตให้ใช้คำสั่ง REPLACE INTO'];
        }
        if (preg_match('/\bLOAD\s+(DATA|XML)\b/', $upper)) {
            return ['ok' => false, 'error' => 'ไม่อนุญาตให้ใช้คำสั่ง LOAD DATA'];
        }

        return ['ok' => true, 'sql' => $q];
    }

    /**
     * ส่งงาน sql_preview ผ่านกลไก Zero-Port Reverse Long-Poll เดียวกับ A-EMR/OPOH แล้วรอผล
     */
    public function executeOnAgent(string $hospcode, string $sql, int $maxRows = 500, int $timeoutSec = 30): array
    {
        $maxRows = max(1, min(2000, $maxRows));
        $timeoutSec = max(5, min(60, $timeoutSec));

        $taskId = 'sql_prev_' . time() . '_' . Str::random(8);

        Cache::put("agent_aemr_task_{$hospcode}", [
            'task_id'       => $taskId,
            'type'          => 'sql_preview',
            'hospital_code' => $hospcode,
            'sql_params'    => [
                'query'       => $sql,
                'max_rows'    => $maxRows,
                'timeout_sec' => $timeoutSec,
            ],
            'timestamp'     => microtime(true),
        ], 45);

        $resultKey = "agent_aemr_result_{$taskId}_{$hospcode}";
        $maxWaitMs = ($timeoutSec + 10) * 1000;
        $intervalMs = 100;
        $elapsedMs = 0;

        while ($elapsedMs < $maxWaitMs) {
            $cached = Cache::get($resultKey);
            if ($cached !== null) {
                Cache::forget($resultKey);
                if (empty($cached['success'])) {
                    return [
                        'success' => false,
                        'message' => $cached['message'] ?: 'รันคำสั่ง SQL บน Agent ไม่สำเร็จ',
                        'data'    => null,
                    ];
                }
                return [
                    'success' => true,
                    'message' => '',
                    'data'    => $cached['data'] ?? null,
                ];
            }
            usleep($intervalMs * 1000);
            $elapsedMs += $intervalMs;
        }

        // ถอนงานที่ยังไม่ถูกรับออกจากคิว
        $queued = Cache::get("agent_aemr_task_{$hospcode}");
        if ($queued && ($queued['task_id'] ?? null) === $taskId) {
            Cache::forget("agent_aemr_task_{$hospcode}");
        }

        return [
            'success' => false,
            'message' => 'Agent ของโรงพยาบาลไม่ตอบสนอง (ออฟไลน์, คำสั่งใช้เวลานานเกินกำหนด หรือยังเป็นเวอร์ชันเก่าที่ต้องอัปเดตเป็น v1.1.18 ขึ้นไป)',
            'data'    => null,
        ];
    }

    /**
     * แยกคำสั่ง SELECT จากไฟล์ .txt ใน docs/opd_waiting_time/
     * และแปลง @start_date / @end_date / @year_th เป็น placeholder สำหรับแทนค่าบนหน้าเว็บ
     */
    private function extractTxtSelectQueries(string $relativePath): array
    {
        $fullPath = base_path($relativePath);
        if (!file_exists($fullPath)) {
            return [];
        }
        $raw = (string) file_get_contents($fullPath);
        $raw = ltrim($raw, "\xEF\xBB\xBF");
        // Split statements by semicolon at end-of-line or end-of-file
        $chunks = preg_split('/;\s*(?:\r?\n|$)/', $raw);
        $queries = [];
        foreach ($chunks as $chunk) {
            $lines = preg_split('/\r?\n/', $chunk);
            $startIdx = null;
            foreach ($lines as $i => $line) {
                if (preg_match('/^\s*SELECT\b/i', $line)) {
                    $startIdx = $i;
                    break;
                }
            }
            if ($startIdx === null) {
                continue;
            }
            $sql = trim(implode("\n", array_slice($lines, $startIdx)));
            if ($sql === '') {
                continue;
            }
            // แปลงตัวแปร @start_date/@end_date/@year_th เป็น placeholder ที่หน้าเว็บแทนค่าได้แม่นยำ
            $sql = str_replace(
                ['@start_date', '@end_date', '@year_th'],
                ["'{{START_DATE}}'", "'{{END_DATE}}'", '{{YEAR_TH}}'],
                $sql
            );
            $queries[] = $sql;
        }
        return $queries;
    }

    private function buildOpohDoctorMatchClause(): string
    {
        try {
            if (!Schema::hasTable('opoh_doctors')) {
                return "1=0 /* ไม่พบตาราง opoh_doctors */";
            }
            $docs = OpohDoctor::active()->get(['cid', 'licenseno']);
            $cids = $docs->pluck('cid')->map(fn ($v) => trim((string) $v))->filter()->unique()->values()->all();
            $lics = $docs->pluck('licenseno')->map(fn ($v) => trim((string) $v))->filter()->unique()->values()->all();

            $parts = [];
            if (!empty($cids)) {
                $quoted = implode(',', array_map(fn ($v) => "'" . str_replace("'", "''", $v) . "'", $cids));
                $parts[] = "d.cid IN ({$quoted})";
            }
            if (!empty($lics)) {
                $quoted = implode(',', array_map(fn ($v) => "'" . str_replace("'", "''", $v) . "'", $lics));
                $parts[] = "d.licenseno IN ({$quoted})";
            }
            return !empty($parts) ? implode(' OR ', $parts) : "1=0 /* ยังไม่มีรายชื่อแพทย์ OPOH Active */";
        } catch (\Throwable $e) {
            return "1=0";
        }
    }

    private function stripCommentsAndLiterals(string $s): string
    {
        $out = '';
        $n = strlen($s);
        $i = 0;
        while ($i < $n) {
            $c = $s[$i];
            if ($c === "'" || $c === '"') {
                $quote = $c;
                $out .= ' ';
                $i++;
                while ($i < $n) {
                    if ($s[$i] === '\\' && $i + 1 < $n) {
                        $i += 2;
                        continue;
                    }
                    if ($s[$i] === $quote) {
                        if ($i + 1 < $n && $s[$i + 1] === $quote) {
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $i++;
                }
                continue;
            }
            if ($c === '-' && $i + 1 < $n && $s[$i + 1] === '-') {
                $out .= ' ';
                $i += 2;
                while ($i < $n && $s[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            if ($c === '#') {
                $out .= ' ';
                $i++;
                while ($i < $n && $s[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            if ($c === '/' && $i + 1 < $n && $s[$i + 1] === '*') {
                if ($i + 2 < $n && $s[$i + 2] === '!') {
                    $out .= ' SHUTDOWN ';
                    $i += 3;
                    continue;
                }
                $out .= ' ';
                $i += 2;
                while ($i + 1 < $n && !($s[$i] === '*' && $s[$i + 1] === '/')) {
                    $i++;
                }
                if ($i + 1 < $n) {
                    $i += 2;
                }
                continue;
            }
            $out .= $c;
            $i++;
        }
        return $out;
    }

    private function quoteSqlList(array $arr, string $fallback): string
    {
        if (empty($arr)) {
            return $fallback;
        }
        return implode(', ', array_map(
            fn ($v) => "'" . str_replace("'", "''", (string) $v) . "'",
            $arr
        ));
    }

    /**
     * แทนที่ ? เฉพาะที่อยู่นอกเครื่องหมายคำพูดและคอมเมนต์ (ให้ตรงกับฝั่ง Browser)
     */
    private function replaceQuestionParams(string $sql, string $paramMode, string $startDate, string $endDate, int $bedQty): string
    {
        if ($paramMode === 'none') {
            return $sql;
        }

        $out = '';
        $i = 0;
        $n = strlen($sql);
        $qIdx = 0;
        $getVal = function () use ($paramMode, $startDate, $endDate, $bedQty, &$qIdx): string {
            if ($paramMode === 'single_bed') {
                return (string) $bedQty;
            }
            if ($paramMode === 'bed_then_date_pair') {
                if ($qIdx === 0) {
                    $qIdx++;
                    return (string) $bedQty;
                }
                $val = (($qIdx - 1) % 2 === 0) ? "'{$startDate}'" : "'{$endDate}'";
                $qIdx++;
                return $val;
            }
            $val = ($qIdx % 2 === 0) ? "'{$startDate}'" : "'{$endDate}'";
            $qIdx++;
            return $val;
        };

        while ($i < $n) {
            $c = $sql[$i];
            if ($c === "'" || $c === '"') {
                $quote = $c;
                $out .= $c;
                $i++;
                while ($i < $n) {
                    if ($sql[$i] === '\\' && $i + 1 < $n) {
                        $out .= $sql[$i] . $sql[$i + 1];
                        $i += 2;
                        continue;
                    }
                    $out .= $sql[$i];
                    if ($sql[$i] === $quote) {
                        if ($i + 1 < $n && $sql[$i + 1] === $quote) {
                            $out .= $sql[$i + 1];
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $i++;
                }
                continue;
            }
            if ($c === '-' && $i + 1 < $n && $sql[$i + 1] === '-') {
                while ($i < $n && $sql[$i] !== "\n") {
                    $out .= $sql[$i];
                    $i++;
                }
                continue;
            }
            if ($c === '#') {
                while ($i < $n && $sql[$i] !== "\n") {
                    $out .= $sql[$i];
                    $i++;
                }
                continue;
            }
            if ($c === '/' && $i + 1 < $n && $sql[$i + 1] === '*') {
                $out .= '/*';
                $i += 2;
                while ($i + 1 < $n && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                    $out .= $sql[$i];
                    $i++;
                }
                if ($i + 1 < $n) {
                    $out .= '*/';
                    $i += 2;
                }
                continue;
            }
            if ($c === '?') {
                $out .= $getVal();
                $i++;
                continue;
            }
            $out .= $c;
            $i++;
        }

        return $out;
    }
}
