package collector

// ระยะเวลารอคอย OPD/ER แยกตามรุ่น HOSxP
// OPD ใช้นิยามของจังหวัด: นับจากเวลาขึ้นบัตรจริง และแยกเวลารอออกจากเวลาให้บริการ
// ส่วน ER และ Lab ยังตาม query ของเขตสุขภาพ (ดู docs/opd_waiting_time)
// ต่างจากต้นฉบับ: จัดกลุ่มรายวัน, ส่งผลรวมนาทีกับจำนวนราย แทนค่าเฉลี่ย
// และ V3 แยก ER จาก er_regist เหมือน XE4
// ทุก query จัดกลุ่มตามห้องตรวจ (ovst.main_dep) ด้วย แล้วรวมเป็นยอด OPD/ER ที่ agent จึงไม่ต้อง query ซ้ำ
// OPD ทั้งสองรุ่นตัดเคสฟอกเลือด (doctor_operation icd9 3995 / 39.95), Admit (an), Telehealth (ovstist.export_code = '5')
// และ VN ไม่ครบ 12 หลัก ออก (ตรงกับเกณฑ์คัดกรองของ MOPH 2H)
// คงนับทั้งผู้ป่วยมียาและไม่มียา แต่เคสที่มียา (opitemrece.icode LIKE '1%') จะไม่ตกไปจบที่แพทย์ตรวจ/คัดกรองแทนเวลารับยา
// รายที่ผล Lab ออกระหว่างที่ยังไม่ปิดซักประวัติ (เวลานั้นคือการรอผล Lab): ไม่นับเวลาซักประวัติ
// และนับรอแพทย์ตรวจจากเวลาที่ผล Lab ออก

import (
	"database/sql"
	"fmt"
	"sort"
	"strings"
	"time"
)

// รุ่น HOSxP ตามที่ตั้งค่าใน hospital_config.hosxp_version
const (
	HosxpV3  = "v3"
	HosxpXE4 = "xe4"
)

// WaitingDaily คือสรุปรายวันแยก OPD/ER หน่วยของ *_sum เป็นนาที
type WaitingDaily struct {
	DeptType      string  `json:"dept_type"`
	VisitTotal    int     `json:"visit_total"`
	RegisterSum   float64 `json:"register_sum"`
	RegisterCnt   int     `json:"register_cnt"`
	WaitScreenSum float64 `json:"wait_screen_sum"`
	WaitScreenCnt int     `json:"wait_screen_cnt"`
	ScreenSum     float64 `json:"screen_sum"`
	ScreenCnt     int     `json:"screen_cnt"`
	WaitDoctorSum float64 `json:"wait_doctor_sum"`
	WaitDoctorCnt int     `json:"wait_doctor_cnt"`
	DoctorSum     float64 `json:"doctor_sum"`
	DoctorCnt     int     `json:"doctor_cnt"`
	RxSum         float64 `json:"rx_sum"`
	RxCnt         int     `json:"rx_cnt"`
	LabSum        float64 `json:"lab_sum"`
	LabCnt        int     `json:"lab_cnt"`
	XraySum       float64 `json:"xray_sum"`
	XrayCnt       int     `json:"xray_cnt"`
	TotalSum      float64 `json:"total_sum"`
	TotalCnt      int     `json:"total_cnt"`
	TotalOver2h   int     `json:"total_over2h"` // รายที่เวลารวมเกิน 2 ชั่วโมง
}

// WaitingHour คือสรุปรายชั่วโมงที่มารับบริการ (0-23) มีขั้นตอนครบเหมือนรายวัน
type WaitingHour struct {
	VisitHour int `json:"visit_hour"`
	WaitingDaily
}

// WaitingDep คือสรุป OPD รายวันของห้องตรวจหนึ่งห้อง เซิร์ฟเวอร์กลางเป็นผู้จับคู่ห้องกับคลินิก
type WaitingDep struct {
	Depcode string `json:"depcode"`
	Depname string `json:"depname"`
	WaitingDaily
}

// WaitingDepHour คือสรุป OPD รายชั่วโมงของห้องตรวจหนึ่งห้อง
type WaitingDepHour struct {
	Depcode   string `json:"depcode"`
	VisitHour int    `json:"visit_hour"`
	WaitingDaily
}

// noDepcode ใช้แทน visit ที่ไม่ระบุห้องตรวจ (ส่งค่าว่างไม่ได้ เพราะเซิร์ฟเวอร์แปลงเป็น null)
const noDepcode = "-"

// ErWaitingLevel คือสรุป ER รายวันแยกตามความรุนแรง (er_regist.er_emergency_type 1-5, 0 = ไม่ระบุ)
// หน่วยของ *_sum และ StayMax เป็นนาที
type ErWaitingLevel struct {
	ErLevel       int     `json:"er_level"`
	VisitTotal    int     `json:"visit_total"`
	RegisterSum   float64 `json:"register_sum"`
	RegisterCnt   int     `json:"register_cnt"`
	TriageSum     float64 `json:"triage_sum"`
	TriageCnt     int     `json:"triage_cnt"`
	WaitDoctorSum float64 `json:"wait_doctor_sum"`
	WaitDoctorCnt int     `json:"wait_doctor_cnt"`
	DoctorSum     float64 `json:"doctor_sum"`
	DoctorCnt     int     `json:"doctor_cnt"`
	StaySum       float64 `json:"stay_sum"`
	StayCnt       int     `json:"stay_cnt"`
	StayMax       float64 `json:"stay_max"`

	// เกณฑ์เวลา ER (ฐานคือ *_cnt ของช่วงเดียวกัน)
	TriageOkCnt int `json:"triage_ok_cnt"`
	DoctorOkCnt int `json:"doctor_ok_cnt"`
	StayOkCnt   int `json:"stay_ok_cnt"`

	// ช่วง 20-70-30-120 คิดแยกทีละช่วงตามข้อมูลที่มีจริง (20 ใช้ฐาน wait_doctor_cnt, 120 ใช้ฐาน stay_cnt)
	P203Cnt   int     `json:"p203_cnt"`
	P70Cnt    int     `json:"p70_cnt"`
	P30Cnt    int     `json:"p30_cnt"`
	P20Sum    float64 `json:"p20_sum"`
	P70Sum    float64 `json:"p70_sum"`
	P30Sum    float64 `json:"p30_sum"`
	P20OkCnt  int     `json:"p20_ok_cnt"`
	P70OkCnt  int     `json:"p70_ok_cnt"`
	P30OkCnt  int     `json:"p30_ok_cnt"`
	P120OkCnt int     `json:"p120_ok_cnt"`
}

// WaitingRecord คือข้อมูลหนึ่งวัน เซิร์ฟเวอร์จะแทนที่ข้อมูลของวันนั้นทั้งชุด
type WaitingRecord struct {
	Vstdate  string           `json:"vstdate"`
	Daily    []WaitingDaily   `json:"daily"`
	Hours    []WaitingHour    `json:"hours"`
	ErLevels []ErWaitingLevel `json:"er_levels"`

	Departments     []WaitingDep     `json:"departments"`
	DepartmentHours []WaitingDepHour `json:"department_hours"`
}

const deptTypeExpr = `CASE WHEN er.vn IS NOT NULL THEN 'ER' ELSE 'OPD' END`

// minuteAgg สร้างคู่คอลัมน์ ผลรวมนาที และจำนวนราย ของระยะเวลาที่ผ่านเงื่อนไข
func minuteAgg(name, from, to, cond string) string {
	seconds := fmt.Sprintf("CASE WHEN %s THEN TIME_TO_SEC(TIMEDIFF(%s, %s)) END", cond, to, from)
	return fmt.Sprintf("COALESCE(SUM(%s), 0) / 60.0 AS %s_sum, COUNT(%s) AS %s_cnt", seconds, name, seconds, name)
}

// depExpr คือรหัสห้องตรวจของ visit
func depExpr(col string) string {
	return "COALESCE(NULLIF(TRIM(" + col + "), ''), '" + noDepcode + "')"
}

// grouping คืนคอลัมน์และ GROUP BY ของรายวัน หรือรายวันแยกชั่วโมงที่มารับบริการ (แยกห้องตรวจและ OPD/ER เสมอ)
func grouping(hourly bool, date, timeCol, depcode, dept string) (string, string) {
	if hourly {
		hour := "HOUR(" + timeCol + ")"
		return date + ", " + hour + " AS visit_hour, " + depcode + ", " + dept,
			date + ", " + hour + ", " + depcode + ", " + dept
	}
	return date + ", " + depcode + ", " + dept, date + ", " + depcode + ", " + dept
}

// labWindow คือผล Lab ของ visit ที่ออกในช่วงที่ยังเปิดซักประวัติอยู่
func labWindow(from, to string) string {
	return "lab_head lb WHERE lb.vn = o.vn AND lb.report_date = o.vstdate" +
		" AND lb.report_time > " + from + " AND lb.report_time <= " + to
}

// spansLab จริงเมื่อมีผล Lab ออกระหว่างซักประวัติ
func spansLab(from, to string) string {
	return "EXISTS (SELECT 1 FROM " + labWindow(from, to) + ")"
}

// afterLab คือเวลาเริ่มรอแพทย์: ผล Lab ใบสุดท้ายที่ออกระหว่างซักประวัติ ถ้าไม่มีใช้เวลาซักประวัติเสร็จ
func afterLab(from, to string) string {
	return "COALESCE((SELECT MAX(lb.report_time) FROM " + labWindow(from, to) + "), " + to + ")"
}

// hourFilter ตัดรายที่ไม่มีเวลามารับบริการออกจากรายชั่วโมง
func hourFilter(hourly bool, timeCol string) string {
	if hourly {
		return "\n  AND " + timeCol + " IS NOT NULL"
	}
	return ""
}

// byDept เลือกนิพจน์ตามแผนก: OPD ใช้นิยามของจังหวัด ER ใช้ตาม query เขต
func byDept(opd, er string) string {
	return "IF(er.vn IS NULL, " + opd + ", " + er + ")"
}

// notDialysis ตัดเคสฟอกเลือดออกจาก OPD เพราะเป็นเวลารับบริการ ไม่ใช่เวลารอ
func notDialysis(vn string) string {
	return "NOT EXISTS (SELECT 1 FROM doctor_operation hd WHERE hd.vn = " + vn +
		" AND hd.icd9 IN ('3995', '39.95'))"
}

// cleanOpdFilter ตัดกลุ่มที่ไม่ใช่ผู้ป่วยนอกจริงตามแนวทาง MOPH 2H (VN 12 หลัก, ไม่ใช่ Admit, ไม่ใช่ Telehealth)
func cleanOpdFilter() string {
	return "LENGTH(o.vn) = 12\n  AND COALESCE(o.an, '') = ''\n  AND COALESCE(oi.export_code, '') <> '5'"
}

// hasDrugExpr ตรวจว่า visit นี้มีรายการยาหรือไม่ (กันเคสมียาตกไปใช้เวลาแพทย์/คัดกรองแทนเวลารับยา)
func hasDrugExpr(vn string) string {
	return "EXISTS (SELECT 1 FROM opitemrece p WHERE p.vn = " + vn + " AND p.icode LIKE '1%')"
}

// nz ถือว่าเวลา 00:00:00 คือไม่ได้บันทึก
func nz(col string) string {
	return "NULLIF(" + col + ", '00:00:00')"
}

// within คือเงื่อนไขของช่วงเวลาที่นับได้ (ไม่เกิน 10 ชั่วโมง)
func within(from, to, op string) string {
	return fmt.Sprintf("%s %s %s AND TIME_TO_SEC(TIMEDIFF(%s, %s)) <= 36000", to, op, from, to, from)
}

// totalCond เวลารวมต้องมากกว่า 0 วินาที
func totalCond(from, to string) string {
	return fmt.Sprintf("%s > %s AND TIME_TO_SEC(TIMEDIFF(%s, %s)) BETWEEN 1 AND 36000", to, from, to, from)
}

// over2h นับรายที่เวลารวมเกิน 2 ชั่วโมง จากรายที่คิดเวลารวมได้
func over2h(from, to string) string {
	return fmt.Sprintf("COUNT(CASE WHEN %s AND TIME_TO_SEC(TIMEDIFF(%s, %s)) > 7200 THEN 1 END) AS total_over2h", totalCond(from, to), to, from)
}

// stepsQuery รวมแต่ละช่วงจากแถวราย visit ของ source (คอลัมน์ x.*)
func stepsQuery(hourly bool, source string, cols []string) string {
	sel, group := grouping(hourly, "x.vstdate", "x.vt", "x.depcode", "x.dept_type")
	where := ""
	if hourly {
		where = "\nWHERE x.vt IS NOT NULL"
	}
	return "SELECT " + sel + ", COUNT(*) AS visit_total,\n" +
		strings.Join(cols, ",\n") +
		"\nFROM (" + source + ") x" + where + "\nGROUP BY " + group
}

// ---------- HOSxP V3 ----------

// ยึด ovst เป็นหลัก OPD นับทุก visit แม้ไม่มีแถวใน service_time (จะไม่มีเวลาของแต่ละช่วงเท่านั้น)
// ตัดผู้ป่วย ER (er_regist) ออก เพราะข้อมูล ER แยกไปดึงที่ erLevelQueryFor() แล้ว
func v3Source() string {
	return `SELECT
		o.vstdate,
		` + depExpr("o.main_dep") + ` AS depcode,
		'OPD' AS dept_type,
		` + nz("o.vsttime") + ` AS vt,
		NULLIF(st.service1 , '00:00:00') AS s1,
		NULLIF(st.service4 , '00:00:00') AS s4,
		IF(` + spansLab(nz("st.service4"), nz("st.service11")) + `, NULL, NULLIF(st.service4, '00:00:00')) AS screen_from,
		` + afterLab(nz("st.service4"), nz("st.service11")) + ` AS wait_doctor_from,
		NULLIF(st.service5 , '00:00:00') AS s5,
		NULLIF(st.service11, '00:00:00') AS s11,
		NULLIF(st.service12, '00:00:00') AS s12,
		` + hasDrugExpr("o.vn") + ` AS has_drug,
		COALESCE(NULLIF(st.service16, '00:00:00'), NULLIF(st.service19, '00:00:00'), NULLIF(st.service7, '00:00:00')) AS s19
	FROM ovst o
	LEFT JOIN ovstist oi ON oi.ovstist = o.ovstist
	LEFT JOIN service_time st ON st.vn = o.vn
	LEFT JOIN er_regist er ON er.vn = o.vn
	WHERE o.vstdate BETWEEN ? AND ?
	  AND ` + cleanOpdFilter() + `
	  AND er.vn IS NULL
	  AND ` + notDialysis("o.vn")
}

// v3StepsQuery ใช้นิยามเดียวกันทั้งรายวันและรายชั่วโมง (เฉพาะ OPD)
func v3StepsQuery(hourly bool) string {
	step := func(name, from, to string) string {
		return minuteAgg(name, from, to, within(from, to, ">="))
	}
	// รอรับยาและจุดสิ้นสุดของเวลารวมใช้ service16 (ยืนยันจ่ายยา) ก่อน แล้วตามด้วย service19 และ service7
	// เคสมียาต้องจบที่เวลารับยาเท่านั้น ไม่ตกไปจบที่แพทย์ตรวจ (service12/service5)
	end := "IF(x.has_drug = 1, x.s19, COALESCE(x.s19, x.s12, x.s5))"

	return stepsQuery(hourly, v3Source(), []string{
		minuteAgg("register", "x.s1", "x.vt", within("x.s1", "x.vt", ">")),
		step("wait_screen", "x.vt", "x.s4"),
		step("screen", "x.screen_from", "x.s11"),
		step("wait_doctor", "x.wait_doctor_from", "x.s5"),
		step("doctor", "x.s5", "x.s12"),
		minuteAgg("rx", "x.s12", "x.s19", within("x.s12", "x.s19", ">")),
		minuteAgg("total", "x.vt", end, totalCond("x.vt", end)),
		over2h("x.vt", end),
	})
}

// ---------- HOSxP XE4 ----------

// ostPair เก็บเวลาเริ่มและจบของแถวแรกสุดของกิจกรรมนั้นใน visit เดียว (หนึ่ง visit มีได้หลายแถว)
func ostPair(code, name string) string {
	return "MIN(CASE WHEN ovst_service_time_type_code = '" + code + "' AND service_begin_datetime IS NOT NULL " +
		"THEN CONCAT(service_begin_datetime, '|', COALESCE(service_end_datetime, '')) END) AS " + name
}

// ostTime ดึงเวลาเริ่ม (part = 1) หรือจบ (part = -1) จาก ostPair
func ostTime(name string, part int) string {
	return fmt.Sprintf("TIME(NULLIF(SUBSTRING_INDEX(ost.%s, '|', %d), ''))", name, part)
}

func xe4Source(hourly bool) string { return xe4SourceFor(hourly, true) }

func xe4SourceFor(hourly, hasRxDispenser bool) string {
	screenBegin, screenEnd := ostTime("screen_pair", 1), ostTime("screen_pair", -1)
	doctorBegin, doctorEnd := ostTime("doctor_pair", 1), ostTime("doctor_pair", -1)
	// จ่ายยาเสร็จ: ใช้ rx_dispenser_detail แบบ 4 (ยืนยันจ่ายยา) ก่อน ถ้าไม่มีใช้ ovst_service_time (OPD-RX-DISPENSE)
	// แล้วตามด้วย service7 และเวลาเภสัชตรวจเสร็จจาก rx_stat
	rxFinish := "IF(DATE(rs.review_finish_datetime) = o.vstdate, TIME(rs.review_finish_datetime), NULL)"
	rxJoin := ""
	dispensed := "COALESCE(" + ostTime("rx_pair", -1) + ", " + nz("st.service7") + ", " + rxFinish + ")"
	if hasRxDispenser {
		rxJoin = `
	LEFT JOIN (
		SELECT d.vn,
			MIN(CASE WHEN COALESCE(d.dispenser_note, '') = '' THEN d.rx_dispenser_datetime END) AS plain_at,
			MIN(CASE WHEN COALESCE(d.dispenser_note, '') <> '' THEN d.rx_dispenser_datetime END) AS noted_at
		FROM ovst v
		JOIN rx_dispenser_detail d ON d.vn = v.vn
		WHERE v.vstdate BETWEEN ? AND ?
		  AND d.rx_dispenser_type_id = 4
		  AND d.confirm_substock_transaction = 'Y'
		  AND d.officer_id > 0
		  AND COALESCE(d.no_dispense, 'N') <> 'Y'
		GROUP BY d.vn
	) rxd ON rxd.vn = o.vn`
		rx4Time := "IF(DATE(COALESCE(rxd.plain_at, rxd.noted_at)) = o.vstdate, TIME(COALESCE(rxd.plain_at, rxd.noted_at)), NULL)"
		dispensed = "COALESCE(" + rx4Time + ", " + ostTime("rx_pair", -1) + ", " + nz("st.service7") + ", " + rxFinish + ")"
	}

	// เคสมียาต้องจบที่เวลารับยาเท่านั้น ไม่ตกไปจบที่ service6/5/2/1
	opdEnd := "IF(" + hasDrugExpr("o.vn") + ", " + dispensed + ", COALESCE(" + dispensed + ", " +
		nz("st.service6") + ", " + nz("st.service5") + ", " + nz("st.service2") + ", " + nz("st.service1") + "))"

	cols := []string{
		"o.vstdate",
		depExpr("o.main_dep") + " AS depcode",
		"'OPD' AS dept_type",
		nz("o.vsttime") + " AS vt",
		screenBegin + " AS wait_screen_to",
		"IF(" + spansLab(screenBegin, screenEnd) + ", NULL, " + screenBegin + ") AS screen_from",
		screenEnd + " AS screen_to",
		afterLab(screenBegin, screenEnd) + " AS wait_doctor_from",
		doctorBegin + " AS wait_doctor_to",
		doctorBegin + " AS doctor_from",
		doctorEnd + " AS doctor_to",
		doctorEnd + " AS rx_from",
		dispensed + " AS rx_to",
		opdEnd + " AS end_time",
	}

	return "SELECT " + strings.Join(cols, ",\n\t\t") + `
	FROM ovst o
	LEFT JOIN ovstist oi ON oi.ovstist = o.ovstist
	LEFT JOIN service_time st ON st.vn = o.vn
	LEFT JOIN er_regist er ON er.vn = o.vn
	LEFT JOIN rx_stat rs ON rs.vn = o.vn` + rxJoin + `
	LEFT JOIN (
		SELECT vn,
			` + ostPair("OPD-SCREEN", "screen_pair") + `,
			` + ostPair("OPD-DOCTOR", "doctor_pair") + `,
			` + ostPair("OPD-RX-DISPENSE", "rx_pair") + `
		FROM ovst_service_time
		WHERE service_date BETWEEN ? AND ?
		  AND ovst_service_time_type_code IN ('OPD-SCREEN', 'OPD-DOCTOR', 'OPD-RX-DISPENSE')
		GROUP BY vn
	) ost ON ost.vn = o.vn
	WHERE o.vstdate BETWEEN ? AND ?
	  AND ` + cleanOpdFilter() + `
	  AND er.vn IS NULL
	  AND ` + notDialysis("o.vn")
}

func xe4StepsQuery(hourly bool) string { return xe4StepsQueryFor(hourly, true) }

func xe4StepsQueryFor(hourly, hasRxDispenser bool) string {
	step := func(name, from, to string) string {
		return minuteAgg(name, from, to, within(from, to, ">="))
	}

	return stepsQuery(hourly, xe4SourceFor(hourly, hasRxDispenser), []string{
		step("wait_screen", "x.vt", "x.wait_screen_to"),
		step("screen", "x.screen_from", "x.screen_to"),
		step("wait_doctor", "x.wait_doctor_from", "x.wait_doctor_to"),
		step("doctor", "x.doctor_from", "x.doctor_to"),
		step("rx", "x.rx_from", "x.rx_to"),
		minuteAgg("total", "x.vt", "x.end_time", totalCond("x.vt", "x.end_time")),
		over2h("x.vt", "x.end_time"),
	})
}

// ขึ้นบัตรของ OPD รุ่น XE4 มาจาก ovst_service_time (OPD-NEW-VISIT) เท่านั้น
// (คัดกรองของ OPD คิดจากเวลาเริ่มและจบใน xe4StepsQuery และข้อมูล ER แยกไปดึงที่ erLevelQueryFor แล้ว)
func xe4ServiceTimeQuery(hourly bool) string {
	sel, group := grouping(hourly, "ost.service_date", "o.vsttime", depExpr("o.main_dep"), "'OPD'")
	return "SELECT " + sel + ` AS dept_type,
	COALESCE(SUM(ost.service_time_second), 0) / 60.0 AS register_sum,
	COUNT(ost.service_time_second) AS register_cnt
FROM ovst_service_time ost
LEFT JOIN ovst o ON o.vn = ost.vn
LEFT JOIN ovstist oi ON oi.ovstist = o.ovstist
LEFT JOIN er_regist er ON er.vn = ost.vn
WHERE ost.service_date BETWEEN ? AND ?
  AND ost.service_time_second BETWEEN 1 AND 36000
  AND ost.ovst_service_time_type_code = 'OPD-NEW-VISIT'
  AND ` + cleanOpdFilter() + `
  AND er.vn IS NULL
  AND ` + notDialysis("ost.vn") + hourFilter(hourly, "o.vsttime") +
		"\nGROUP BY " + group
}

// ---------- Lab / X-ray (เฉพาะ OPD) ----------

// turnaroundQuery เวลาตั้งแต่สั่งจนรายงานผลในวันเดียวกัน ชั่วโมงนับตามเวลาที่ผู้ป่วยมารับบริการ (เฉพาะ OPD)
func turnaroundQuery(hourly bool, name, table, alias, dateCol, reportDate, startTime, endTime, extraWhere string) string {
	sel, group := grouping(hourly, alias+"."+dateCol, "o.vsttime", depExpr("o.main_dep"), "'OPD'")
	diff := fmt.Sprintf("TIME_TO_SEC(TIMEDIFF(%s, %s))", endTime, startTime)
	return fmt.Sprintf(`SELECT %[1]s AS dept_type,
	COALESCE(SUM(%[2]s), 0) / 60.0 AS %[3]s_sum,
	COUNT(*) AS %[3]s_cnt
FROM %[4]s %[5]s
JOIN ovst o ON o.vn = %[5]s.vn
LEFT JOIN ovstist oi ON oi.ovstist = o.ovstist
LEFT JOIN er_regist er ON er.vn = %[5]s.vn
WHERE %[5]s.%[6]s BETWEEN ? AND ?
  AND %[7]s = %[5]s.%[6]s
  AND %[8]s IS NOT NULL AND %[9]s IS NOT NULL
  AND %[9]s >= %[8]s
  AND %[2]s BETWEEN 60 AND 36000%[11]s
  AND %[12]s
  AND er.vn IS NULL
  AND %[10]s`, sel, diff, name, table, alias, dateCol, reportDate, startTime, endTime, notDialysis(alias+".vn"), extraWhere, cleanOpdFilter()) +
		hourFilter(hourly, "o.vsttime") + "\nGROUP BY " + group
}

func waitingLabQuery(hourly bool) string {
	return turnaroundQuery(hourly, "lab", "lab_head", "lh", "order_date", "lh.report_date", "lh.order_time", "lh.report_time",
		"\n  AND lh.order_date >= o.vstdate\n  AND lh.confirm_report = 'Y'")
}

// X-ray ของ XE4 นับถึงรายงานผล ถ้าไม่มี (XE4 ส่วนใหญ่ไม่บันทึก report_time) ใช้เวลารับผล (accept)
// แล้วจึงเวลายืนยันผล (confirm_radiology) ซึ่งห่างจาก accept เพียงไม่กี่วินาที
func waitingXrayQuery(hourly bool) string {
	return turnaroundQuery(hourly, "xray", "xray_report", "xr", "request_date",
		"IF(xr.report_time IS NOT NULL, xr.report_date, IF(xr.accept_time IS NOT NULL, xr.accept_date, xr.confirm_radiology_date))",
		"xr.request_time",
		"COALESCE(xr.report_time, xr.accept_time, xr.confirm_radiology_time)", "")
}

// X-ray ของ OPD รุ่น V3 นับถึงถ่ายเสร็จ (examined) เพราะเวลารายงานผลแทบใช้ไม่ได้
func v3XrayQuery(hourly bool) string {
	return turnaroundQuery(hourly, "xray", "xray_report", "xr", "request_date",
		"xr.examined_date",
		nz("xr.request_time"),
		nz("xr.examined_time"), "")
}

// ---------- ER แยกตามความรุนแรง (เหมือนกันทั้งสองรุ่น เพราะใช้ er_regist) ----------

// erLevelQuery ใช้เวลาจาก er_regist เพราะครบกว่า service_time มาก (เข้า ER ครบทุกราย)
// ช่วงรอแพทย์/ตรวจรักษาหลายรายคีย์ย้อนหลังเป็นชุด จึงน่าเชื่อถือน้อยกว่าช่วงเข้า-ออก ER
func erLevelQuery() string { return erLevelQueryFor(true) }

// erLevelQueryFor สร้าง query ER รายวัน hasDispo = er_regist มีคอลัมน์ disposition_decision_datetime (HOSxP รุ่นใหม่)
// ถ้าไม่มี ช่วง 70 ใช้เวลาแพทย์ตรวจเสร็จ (finish_time) แทน
func erLevelQueryFor(hasDispo bool) string {
	enter := "er.enter_er_time"
	// เวลาออก ER: รุ่นที่ไม่บันทึก leave_datetime (เช่น V3) ใช้เวลาแพทย์ตรวจเสร็จ (finish_time) แทน เพื่อให้คำนวณระยะเวลาอยู่ ER ได้
	leave := "COALESCE(er.leave_datetime, er.finish_time)"
	step := func(name, from, to string, maxSeconds int) string {
		cond := fmt.Sprintf("%[2]s IS NOT NULL AND %[1]s IS NOT NULL AND %[2]s >= %[1]s AND TIME_TO_SEC(TIMEDIFF(%[2]s, %[1]s)) <= %[3]d", from, to, maxSeconds)
		return minuteAgg(name, from, to, cond)
	}
	stayCond := fmt.Sprintf("%[2]s IS NOT NULL AND %[1]s IS NOT NULL AND %[2]s >= %[1]s AND TIME_TO_SEC(TIMEDIFF(%[2]s, %[1]s)) <= 86400", enter, leave)

	// เวลาตัดสินใจ Admit/Refer/จำหน่าย (ใช้คำนวณช่วง 70 และ 30 นาที)
	dispo := "er.finish_time"
	if hasDispo {
		dispo = "COALESCE(er.disposition_decision_datetime, er.finish_time)"
	}
	waitDocCond := fmt.Sprintf("%[2]s IS NOT NULL AND %[1]s IS NOT NULL AND %[2]s >= %[1]s AND %[3]s <= 36000", enter, "er.doctor_tx_time", secs(enter, "er.doctor_tx_time"))

	level := `CASE WHEN et.export_code REGEXP '^[1-5]$' THEN CAST(et.export_code AS UNSIGNED)
	WHEN er.er_emergency_type BETWEEN 1 AND 5 THEN er.er_emergency_type
	ELSE 0 END`

	return `SELECT o.vstdate, ` + level + ` AS er_level, COUNT(*) AS visit_total,
` + strings.Join([]string{
		step("register", "TIMESTAMP(o.vstdate, o.vsttime)", enter, 36000),
		step("triage", enter, "er.triage_datetime", 36000),
		step("wait_doctor", enter, "er.doctor_tx_time", 36000),
		step("doctor", "er.doctor_tx_time", "er.finish_time", 86400),
		step("stay", enter, leave, 86400),
		"COALESCE(MAX(CASE WHEN " + stayCond + " THEN TIME_TO_SEC(TIMEDIFF(" + leave + ", " + enter + ")) END), 0) / 60.0 AS stay_max",
		// ทันเกณฑ์: คัดแยก ≤ 4 นาที, พบแพทย์ตามระดับ (1 = ทันที ≤ 1 นาที, 2 ≤ 10, 3 ≤ 30, 4 ≤ 60, 5/ไม่ระบุ ≤ 120), อยู่ ER ≤ 120 นาที
		okCount("triage_ok_cnt", erWithin(enter, "er.triage_datetime", 36000, "240")),
		okCount("doctor_ok_cnt", erWithin(enter, "er.doctor_tx_time", 36000,
			"CASE ("+level+") WHEN 1 THEN 60 WHEN 2 THEN 600 WHEN 3 THEN 1800 WHEN 4 THEN 3600 ELSE 7200 END")),
		okCount("stay_ok_cnt", erWithin(enter, leave, 86400, "7200")),
		// ช่วง 20-70-30-120 คิดแยกทีละช่วงตามเวลาที่บันทึกจริง (20 ใช้ฐาน wait_doctor_cnt, 120 ใช้ฐาน stay_cnt)
		okCount("p203_cnt", stayCond),
		p203Sum("p20_sum", enter, "er.doctor_tx_time", waitDocCond),
		step("p70", "er.doctor_tx_time", dispo, 86400),
		step("p30", dispo, "er.leave_datetime", 86400),
		okCount("p20_ok_cnt", erWithin(enter, "er.doctor_tx_time", 36000, "1200")),
		okCount("p70_ok_cnt", erWithin("er.doctor_tx_time", dispo, 86400, "4200")),
		okCount("p30_ok_cnt", erWithin(dispo, "er.leave_datetime", 86400, "1800")),
		okCount("p120_ok_cnt", erWithin(enter, leave, 86400, "7200")),
	}, ",\n") + `
FROM ovst o
LEFT JOIN er_regist er ON er.vn = o.vn
LEFT JOIN er_emergency_type et ON et.er_emergency_type = er.er_emergency_type
WHERE o.vstdate BETWEEN ? AND ?
  AND er.vn IS NOT NULL
GROUP BY o.vstdate, ` + level
}

// secs คือจำนวนวินาทีจาก from ถึง to
func secs(from, to string) string {
	return fmt.Sprintf("TIME_TO_SEC(TIMEDIFF(%s, %s))", to, from)
}

// erWithin คือ visit ที่มีเวลาครบ เรียงลำดับถูกต้อง ไม่เกิน maxSeconds และใช้เวลาไม่เกิน limit วินาที (limit เป็นนิพจน์ SQL)
func erWithin(from, to string, maxSeconds int, limit string) string {
	return fmt.Sprintf("%[2]s IS NOT NULL AND %[1]s IS NOT NULL AND %[2]s >= %[1]s AND %[3]s <= %[4]d AND %[3]s <= %[5]s",
		from, to, secs(from, to), maxSeconds, limit)
}

func okCount(name, cond string) string {
	return fmt.Sprintf("COUNT(CASE WHEN %s THEN 1 END) AS %s", cond, name)
}

func p203Sum(name, from, to, cond string) string {
	return fmt.Sprintf("COALESCE(SUM(CASE WHEN %s THEN %s END), 0) / 60.0 AS %s", cond, secs(from, to), name)
}

// erHasDispo ตรวจว่า er_regist มีคอลัมน์ disposition_decision_datetime หรือไม่
func erHasDispo(db *sql.DB) bool {
	rows, err := db.Query("SHOW COLUMNS FROM er_regist LIKE 'disposition_decision_datetime'")
	if err != nil {
		return false
	}
	defer rows.Close()
	return rows.Next()
}

// hasRxDispenserDetail ตรวจว่าฐาน HOSxP มีตาราง rx_dispenser_detail หรือไม่ (สำหรับ XE4 รุ่นใหม่ตาม MOPH 2H)
func hasRxDispenserDetail(db *sql.DB) bool {
	rows, err := db.Query("SHOW TABLES LIKE 'rx_dispenser_detail'")
	if err != nil {
		return false
	}
	defer rows.Close()
	return rows.Next()
}

// ---------- Collector ----------

type waitingBuilder struct {
	daily    map[string]map[string]*WaitingDaily   // วันที่ -> OPD/ER
	hours    map[string]map[string]*WaitingHour    // วันที่ -> ชั่วโมง|OPD/ER
	erLevels map[string][]ErWaitingLevel           // วันที่ -> ระดับความรุนแรง
	deps     map[string]map[string]*WaitingDep     // วันที่ -> ห้องตรวจ (OPD)
	depHours map[string]map[string]*WaitingDepHour // วันที่ -> ชั่วโมง|ห้องตรวจ (OPD)
	depNames map[string]string                     // รหัสห้องตรวจ -> ชื่อ
}

func newWaitingBuilder() *waitingBuilder {
	return &waitingBuilder{
		daily:    map[string]map[string]*WaitingDaily{},
		hours:    map[string]map[string]*WaitingHour{},
		erLevels: map[string][]ErWaitingLevel{},
		deps:     map[string]map[string]*WaitingDep{},
		depHours: map[string]map[string]*WaitingDepHour{},
		depNames: map[string]string{},
	}
}

func (b *waitingBuilder) loadErLevels(db *sql.DB, startDate, endDate string) error {
	rows, err := db.Query(erLevelQueryFor(erHasDispo(db)), startDate, endDate)
	if err != nil {
		return fmt.Errorf("query er_regist: %w", err)
	}
	defer rows.Close()

	for rows.Next() {
		var date string
		var v ErWaitingLevel
		if err := rows.Scan(&date, &v.ErLevel, &v.VisitTotal,
			&v.RegisterSum, &v.RegisterCnt, &v.TriageSum, &v.TriageCnt,
			&v.WaitDoctorSum, &v.WaitDoctorCnt, &v.DoctorSum, &v.DoctorCnt,
			&v.StaySum, &v.StayCnt, &v.StayMax,
			&v.TriageOkCnt, &v.DoctorOkCnt, &v.StayOkCnt,
			&v.P203Cnt, &v.P20Sum, &v.P70Sum, &v.P70Cnt, &v.P30Sum, &v.P30Cnt,
			&v.P20OkCnt, &v.P70OkCnt, &v.P30OkCnt, &v.P120OkCnt); err != nil {
			return fmt.Errorf("scan er_regist: %w", err)
		}
		date = shortDate(date)
		b.erLevels[date] = append(b.erLevels[date], v)
	}
	if err := rows.Err(); err != nil {
		return fmt.Errorf("read er_regist: %w", err)
	}
	return nil
}

func (b *waitingBuilder) day(date, dept string) *WaitingDaily {
	date = shortDate(date)
	if b.daily[date] == nil {
		b.daily[date] = map[string]*WaitingDaily{}
	}
	if b.daily[date][dept] == nil {
		b.daily[date][dept] = &WaitingDaily{DeptType: dept}
	}
	return b.daily[date][dept]
}

func (b *waitingBuilder) hour(date string, hour int, dept string) *WaitingDaily {
	date = shortDate(date)
	if b.hours[date] == nil {
		b.hours[date] = map[string]*WaitingHour{}
	}
	key := fmt.Sprintf("%02d|%s", hour, dept)
	if b.hours[date][key] == nil {
		b.hours[date][key] = &WaitingHour{VisitHour: hour, WaitingDaily: WaitingDaily{DeptType: dept}}
	}
	return &b.hours[date][key].WaitingDaily
}

func (b *waitingBuilder) dep(date, depcode string) *WaitingDaily {
	date = shortDate(date)
	if b.deps[date] == nil {
		b.deps[date] = map[string]*WaitingDep{}
	}
	if b.deps[date][depcode] == nil {
		b.deps[date][depcode] = &WaitingDep{Depcode: depcode, WaitingDaily: WaitingDaily{DeptType: "OPD"}}
	}
	return &b.deps[date][depcode].WaitingDaily
}

func (b *waitingBuilder) depHour(date string, hour int, depcode string) *WaitingDaily {
	date = shortDate(date)
	if b.depHours[date] == nil {
		b.depHours[date] = map[string]*WaitingDepHour{}
	}
	key := fmt.Sprintf("%02d|%s", hour, depcode)
	if b.depHours[date][key] == nil {
		b.depHours[date][key] = &WaitingDepHour{Depcode: depcode, VisitHour: hour, WaitingDaily: WaitingDaily{DeptType: "OPD"}}
	}
	return &b.depHours[date][key].WaitingDaily
}

func (b *waitingBuilder) depName(depcode string) string {
	if depcode == noDepcode {
		return "ไม่ระบุห้องตรวจ"
	}
	if name := b.depNames[depcode]; name != "" {
		return name
	}
	return "ห้องตรวจ " + depcode
}

// loadDepNames อ่านชื่อห้องตรวจจาก kskdepartment
func (b *waitingBuilder) loadDepNames(db *sql.DB) error {
	rows, err := db.Query("SELECT depcode, department FROM kskdepartment")
	if err != nil {
		return fmt.Errorf("query kskdepartment: %w", err)
	}
	defer rows.Close()

	for rows.Next() {
		var code, name sql.NullString
		if err := rows.Scan(&code, &name); err != nil {
			return fmt.Errorf("scan kskdepartment: %w", err)
		}
		b.depNames[strings.TrimSpace(code.String)] = strings.TrimSpace(name.String)
	}
	if err := rows.Err(); err != nil {
		return fmt.Errorf("read kskdepartment: %w", err)
	}
	return nil
}

// add บวกเฉพาะคอลัมน์ของ source ลงในแถวสรุปปลายทาง (คัดกรองมาจากสอง query คนละแผนก)
func (src waitingSource) add(target, v *WaitingDaily) {
	from, to := src.dest(v), src.dest(target)
	for i := range from {
		switch p := from[i].(type) {
		case *int:
			*(to[i].(*int)) += *p
		case *float64:
			*(to[i].(*float64)) += *p
		}
	}
}

// merge รวมแถวของห้องตรวจหนึ่งห้องเข้ายอด OPD/ER และเก็บรายห้องไว้ด้วยถ้าเป็น OPD
func (b *waitingBuilder) merge(src waitingSource, hourly bool, date string, hour int, depcode, dept string, v *WaitingDaily) {
	if hourly {
		src.add(b.hour(date, hour, dept), v)
		if dept == "OPD" {
			src.add(b.depHour(date, hour, depcode), v)
		}
		return
	}
	src.add(b.day(date, dept), v)
	if dept == "OPD" {
		src.add(b.dep(date, depcode), v)
	}
}

func shortDate(d string) string {
	if len(d) >= 10 {
		return d[:10]
	}
	return d
}

// records คืนข้อมูลครบทุกวันในช่วง วันที่ไม่มีข้อมูลเป็นรายการว่างเพื่อให้เซิร์ฟเวอร์ล้างของเดิม
func (b *waitingBuilder) records(start, end time.Time) []WaitingRecord {
	var out []WaitingRecord
	for d := start; !d.After(end); d = d.AddDate(0, 0, 1) {
		date := d.Format("2006-01-02")
		r := WaitingRecord{Vstdate: date, Daily: []WaitingDaily{}, Hours: []WaitingHour{}, ErLevels: []ErWaitingLevel{},
			Departments: []WaitingDep{}, DepartmentHours: []WaitingDepHour{}}
		for _, d := range b.deps[date] {
			row := *d
			row.Depname = b.depName(row.Depcode)
			r.Departments = append(r.Departments, row)
		}
		sort.Slice(r.Departments, func(i, j int) bool { return r.Departments[i].Depcode < r.Departments[j].Depcode })
		for _, h := range b.depHours[date] {
			r.DepartmentHours = append(r.DepartmentHours, *h)
		}
		sort.Slice(r.DepartmentHours, func(i, j int) bool {
			x, y := r.DepartmentHours[i], r.DepartmentHours[j]
			if x.VisitHour != y.VisitHour {
				return x.VisitHour < y.VisitHour
			}
			return x.Depcode < y.Depcode
		})
		if levels := b.erLevels[date]; len(levels) > 0 {
			r.ErLevels = append(r.ErLevels, levels...)
			sort.Slice(r.ErLevels, func(i, j int) bool { return r.ErLevels[i].ErLevel < r.ErLevels[j].ErLevel })
		}
		for _, dept := range []string{"OPD"} {
			if v := b.daily[date][dept]; v != nil {
				r.Daily = append(r.Daily, *v)
			}
		}
		for _, h := range b.hours[date] {
			if h.DeptType == "OPD" {
				r.Hours = append(r.Hours, *h)
			}
		}
		sort.Slice(r.Hours, func(i, j int) bool {
			if r.Hours[i].VisitHour != r.Hours[j].VisitHour {
				return r.Hours[i].VisitHour < r.Hours[j].VisitHour
			}
			return r.Hours[i].DeptType > r.Hours[j].DeptType
		})
		out = append(out, r)
	}
	return out
}

// waitingSource คือ query หนึ่งชุด และคอลัมน์ที่เติมลงในแถวสรุป (ต่อจาก วันที่, [ชั่วโมง], ห้องตรวจ, แผนก)
type waitingSource struct {
	label string
	query func(hourly bool) string
	dest  func(v *WaitingDaily) []interface{}
}

func waitingSources(version string) []waitingSource {
	return waitingSourcesFor(version, true)
}

func waitingSourcesFor(version string, hasRxDispenser bool) []waitingSource {
	var sources []waitingSource
	xray := waitingXrayQuery
	if version == HosxpV3 {
		xray = v3XrayQuery
		sources = []waitingSource{{"service_time", v3StepsQuery, func(v *WaitingDaily) []interface{} {
			return []interface{}{&v.VisitTotal,
				&v.RegisterSum, &v.RegisterCnt, &v.WaitScreenSum, &v.WaitScreenCnt,
				&v.ScreenSum, &v.ScreenCnt, &v.WaitDoctorSum, &v.WaitDoctorCnt,
				&v.DoctorSum, &v.DoctorCnt, &v.RxSum, &v.RxCnt, &v.TotalSum, &v.TotalCnt, &v.TotalOver2h}
		}}}
	} else {
		xe4Query := func(hourly bool) string { return xe4StepsQueryFor(hourly, hasRxDispenser) }
		sources = []waitingSource{
			{"service_time", xe4Query, func(v *WaitingDaily) []interface{} {
				return []interface{}{&v.VisitTotal,
					&v.WaitScreenSum, &v.WaitScreenCnt, &v.ScreenSum, &v.ScreenCnt,
					&v.WaitDoctorSum, &v.WaitDoctorCnt,
					&v.DoctorSum, &v.DoctorCnt, &v.RxSum, &v.RxCnt, &v.TotalSum, &v.TotalCnt, &v.TotalOver2h}
			}},
			{"ovst_service_time", xe4ServiceTimeQuery, func(v *WaitingDaily) []interface{} {
				return []interface{}{&v.RegisterSum, &v.RegisterCnt}
			}},
		}
	}
	return append(sources,
		waitingSource{"lab_head", waitingLabQuery, func(v *WaitingDaily) []interface{} {
			return []interface{}{&v.LabSum, &v.LabCnt}
		}},
		waitingSource{"xray_report", xray, func(v *WaitingDaily) []interface{} {
			return []interface{}{&v.XraySum, &v.XrayCnt}
		}},
	)
}

func (b *waitingBuilder) load(db *sql.DB, src waitingSource, hourly bool, startDate, endDate string) error {
	query := src.query(hourly)
	// ทุก placeholder เป็นคู่ BETWEEN ? AND ? ของช่วงวันที่เดียวกัน
	var args []interface{}
	for i := 0; i < strings.Count(query, "?")/2; i++ {
		args = append(args, startDate, endDate)
	}
	rows, err := db.Query(query, args...)
	if err != nil {
		return fmt.Errorf("query %s: %w", src.label, err)
	}
	defer rows.Close()

	for rows.Next() {
		var date, depcode, dept string
		var hour int
		var v WaitingDaily
		dest := []interface{}{&date}
		if hourly {
			dest = append(dest, &hour)
		}
		dest = append(append(dest, &depcode, &dept), src.dest(&v)...)
		if err := rows.Scan(dest...); err != nil {
			return fmt.Errorf("scan %s: %w", src.label, err)
		}
		b.merge(src, hourly, date, hour, depcode, dept, &v)
	}
	if err := rows.Err(); err != nil {
		return fmt.Errorf("read %s: %w", src.label, err)
	}
	return nil
}

// CollectWaitingTime ดึงระยะเวลารอคอยตามรุ่น HOSxP ทั้งรายวันและรายชั่วโมง
// ถ้า query ใดล้มเหลวจะคืน error ทั้งชุด เพื่อไม่ให้ข้อมูลบางส่วนไปทับข้อมูลเดิม
func CollectWaitingTime(db *sql.DB, version, startDate, endDate string) ([]WaitingRecord, error) {
	if version != HosxpV3 && version != HosxpXE4 {
		return nil, fmt.Errorf("ยังไม่ได้ระบุรุ่น HOSxP ของ รพ. (ตั้งค่าที่หน้าตั้งค่าระบบของเซิร์ฟเวอร์กลาง)")
	}
	start, err := time.Parse("2006-01-02", startDate)
	if err != nil {
		return nil, fmt.Errorf("invalid start date %q: %w", startDate, err)
	}
	end, err := time.Parse("2006-01-02", endDate)
	if err != nil {
		return nil, fmt.Errorf("invalid end date %q: %w", endDate, err)
	}

	b := newWaitingBuilder()
	hasRxDispenser := version == HosxpXE4 && hasRxDispenserDetail(db)
	for _, hourly := range []bool{false, true} {
		for _, src := range waitingSourcesFor(version, hasRxDispenser) {
			if err := b.load(db, src, hourly, startDate, endDate); err != nil {
				return nil, err
			}
		}
	}

	if err := b.loadErLevels(db, startDate, endDate); err != nil {
		return nil, err
	}
	if err := b.loadDepNames(db); err != nil {
		return nil, err
	}

	return b.records(start, end), nil
}
