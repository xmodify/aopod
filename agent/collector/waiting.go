package collector

// ระยะเวลารอคอย OPD/ER ตาม query ของเขตสุขภาพ (docs/opd_waiting_time) แยกตามรุ่น HOSxP
// ต่างจากต้นฉบับ: จัดกลุ่มรายวัน, ส่งผลรวมนาทีกับจำนวนราย แทนค่าเฉลี่ย
// และ V3 แยก ER จาก er_regist เหมือน XE4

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
}

// WaitingHour คือสรุปรายชั่วโมงที่มารับบริการ (0-23) มีขั้นตอนครบเหมือนรายวัน
type WaitingHour struct {
	VisitHour int `json:"visit_hour"`
	WaitingDaily
}

// WaitingRecord คือข้อมูลหนึ่งวัน เซิร์ฟเวอร์จะแทนที่ข้อมูลของวันนั้นทั้งชุด
type WaitingRecord struct {
	Vstdate string         `json:"vstdate"`
	Daily   []WaitingDaily `json:"daily"`
	Hours   []WaitingHour  `json:"hours"`
}

const deptTypeExpr = `CASE WHEN er.vn IS NOT NULL THEN 'ER' ELSE 'OPD' END`

// minuteAgg สร้างคู่คอลัมน์ ผลรวมนาที และจำนวนราย ของระยะเวลาที่ผ่านเงื่อนไข
func minuteAgg(name, from, to, cond string) string {
	seconds := fmt.Sprintf("CASE WHEN %s THEN TIME_TO_SEC(TIMEDIFF(%s, %s)) END", cond, to, from)
	return fmt.Sprintf("COALESCE(SUM(%s), 0) / 60.0 AS %s_sum, COUNT(%s) AS %s_cnt", seconds, name, seconds, name)
}

// grouping คืนคอลัมน์และ GROUP BY ของรายวัน หรือรายวันแยกชั่วโมงที่มารับบริการ
func grouping(hourly bool, date, timeCol, dept string) (string, string) {
	if hourly {
		hour := "HOUR(" + timeCol + ")"
		return date + ", " + hour + " AS visit_hour, " + dept, date + ", " + hour + ", " + dept
	}
	return date + ", " + dept, date + ", " + dept
}

// hourFilter ตัดรายที่ไม่มีเวลามารับบริการออกจากรายชั่วโมง
func hourFilter(hourly bool, timeCol string) string {
	if hourly {
		return "\n  AND " + timeCol + " IS NOT NULL"
	}
	return ""
}

// ---------- HOSxP V3 ----------

// เวลาเริ่มของ OPD ตัดที่ 08:00 ส่วน ER นับตามจริง และนับเฉพาะรายที่มีเวลาแพทย์ตรวจ
const v3Source = `SELECT
		st.vstdate,
		` + deptTypeExpr + ` AS dept_type,
		st.vsttime AS vt,
		IF(er.vn IS NOT NULL, st.vsttime, GREATEST(st.vsttime, '08:00:00')) AS t0,
		NULLIF(st.service1 , '00:00:00') AS s1,
		NULLIF(st.service4 , '00:00:00') AS s4,
		NULLIF(st.service5 , '00:00:00') AS s5,
		NULLIF(st.service11, '00:00:00') AS s11,
		NULLIF(st.service12, '00:00:00') AS s12,
		NULLIF(st.service19, '00:00:00') AS s19,
		COALESCE(NULLIF(st.service19,'00:00:00'),
		         NULLIF(st.service12,'00:00:00'),
		         NULLIF(st.service5 ,'00:00:00')) AS et
	FROM service_time st
	JOIN ovst o ON o.vn = st.vn
	LEFT JOIN er_regist er ON er.vn = st.vn
	WHERE st.vstdate BETWEEN ? AND ?
	  AND st.vsttime IS NOT NULL
	  AND st.service5 IS NOT NULL
	  AND st.service5 <> '00:00:00'`

func v3Step(name, from, to string) string {
	cond := fmt.Sprintf("%s > %s AND TIME_TO_SEC(TIMEDIFF(%s, %s)) <= 36000", to, from, to, from)
	return minuteAgg(name, from, to, cond)
}

// v3StepsQuery ใช้นิยามเดียวกันทั้งรายวันและรายชั่วโมง
func v3StepsQuery(hourly bool) string {
	cols := []string{
		v3Step("register", "x.s1", "x.vt"),
		v3Step("wait_screen", "x.t0", "x.s4"),
		v3Step("screen", "x.s4", "x.s11"),
		v3Step("wait_doctor", "x.s11", "x.s5"),
		v3Step("doctor", "x.s5", "x.s12"),
		v3Step("rx", "x.s12", "x.s19"),
		v3Step("total", "x.t0", "x.et"),
	}
	sel, group := grouping(hourly, "x.vstdate", "x.vt", "x.dept_type")
	return "SELECT " + sel + ", COUNT(*) AS visit_total,\n" +
		strings.Join(cols, ",\n") +
		"\nFROM (" + v3Source + ") x\nGROUP BY " + group
}

// ---------- HOSxP XE4 ----------

const xe4From = `
	FROM service_time st
	JOIN ovst o ON o.vn = st.vn
	LEFT JOIN er_regist er ON er.vn = st.vn
	WHERE st.vstdate BETWEEN ? AND ?`

func xe4Step(name, from, to string) string {
	cond := fmt.Sprintf("%s IS NOT NULL AND %s IS NOT NULL AND %s >= %s AND TIME_TO_SEC(TIMEDIFF(%s, %s)) <= 36000",
		to, from, to, from, to, from)
	return minuteAgg(name, from, to, cond)
}

// xe4Total นับจาก vsttime ถึงจุดบริการล่าสุดที่มีเวลา (ต้องมากกว่า 0 วินาที)
func xe4TotalCond(end string) string {
	return fmt.Sprintf("%s IS NOT NULL AND st.vsttime IS NOT NULL AND %s >= st.vsttime AND TIME_TO_SEC(TIMEDIFF(%s, st.vsttime)) BETWEEN 1 AND 36000",
		end, end, end)
}

const (
	xe4End      = "COALESCE(st.service7, st.service6, st.service5, st.service2, st.service1)"
	xe4EndHourE = "COALESCE(st.service7, st.service6, st.service5, st.service2, st.service1, st.service3)"
)

func xe4StepsQuery(hourly bool) string {
	// รายชั่วโมงของ ER ใน query เขตรวม service3 เป็นจุดสิ้นสุดด้วย
	end := xe4End
	if hourly {
		end = "IF(er.vn IS NULL, " + xe4End + ", " + xe4EndHourE + ")"
	}
	cols := []string{
		xe4Step("wait_screen", "st.vsttime", "st.service1"),
		xe4Step("wait_doctor", "COALESCE(st.service1, st.service3)", "st.service2"),
		xe4Step("doctor", "st.service2", "st.service5"),
		xe4Step("rx", "st.service5", "st.service7"),
		minuteAgg("total", "st.vsttime", end, xe4TotalCond(end)),
	}
	sel, group := grouping(hourly, "st.vstdate", "st.vsttime", deptTypeExpr)
	return "SELECT " + sel + " AS dept_type, COUNT(*) AS visit_total,\n" +
		strings.Join(cols, ",\n") + xe4From + hourFilter(hourly, "st.vsttime") +
		"\nGROUP BY " + group
}

// ขึ้นบัตรและคัดกรองของ XE4 มาจาก ovst_service_time
func xe4ServiceTimeQuery(hourly bool) string {
	sel, group := grouping(hourly, "ost.service_date", "o.vsttime", deptTypeExpr)
	join := ""
	if hourly {
		join = "\nJOIN ovst o ON o.vn = ost.vn"
	}
	return "SELECT " + sel + ` AS dept_type,
	COALESCE(SUM(CASE WHEN ost.ovst_service_time_type_code = 'OPD-NEW-VISIT' THEN ost.service_time_second END), 0) / 60.0 AS register_sum,
	COUNT(CASE WHEN ost.ovst_service_time_type_code = 'OPD-NEW-VISIT' THEN ost.service_time_second END) AS register_cnt,
	COALESCE(SUM(CASE WHEN ost.ovst_service_time_type_code = 'OPD-SCREEN' THEN ost.service_time_second END), 0) / 60.0 AS screen_sum,
	COUNT(CASE WHEN ost.ovst_service_time_type_code = 'OPD-SCREEN' THEN ost.service_time_second END) AS screen_cnt
FROM ovst_service_time ost` + join + `
LEFT JOIN er_regist er ON er.vn = ost.vn
WHERE ost.service_date BETWEEN ? AND ?
  AND ost.service_time_second BETWEEN 1 AND 36000
  AND ost.ovst_service_time_type_code IN ('OPD-NEW-VISIT', 'OPD-SCREEN')` + hourFilter(hourly, "o.vsttime") +
		"\nGROUP BY " + group
}

// ---------- Lab / X-ray (เหมือนกันทั้งสองรุ่น) ----------

// turnaroundQuery เวลาตั้งแต่สั่งจนรายงานผลในวันเดียวกัน ชั่วโมงนับตามเวลาที่ผู้ป่วยมารับบริการ
func turnaroundQuery(hourly bool, name, table, alias, dateCol, reportDate, startTime, endTime string) string {
	sel, group := grouping(hourly, alias+"."+dateCol, "o.vsttime", deptTypeExpr)
	diff := fmt.Sprintf("TIME_TO_SEC(TIMEDIFF(%s.%s, %s.%s))", alias, endTime, alias, startTime)
	return fmt.Sprintf(`SELECT %[1]s AS dept_type,
	COALESCE(SUM(%[2]s), 0) / 60.0 AS %[3]s_sum,
	COUNT(*) AS %[3]s_cnt
FROM %[4]s %[5]s
JOIN ovst o ON o.vn = %[5]s.vn
LEFT JOIN er_regist er ON er.vn = %[5]s.vn
WHERE %[5]s.%[6]s BETWEEN ? AND ?
  AND %[5]s.%[7]s = %[5]s.%[6]s
  AND %[5]s.%[8]s IS NOT NULL AND %[5]s.%[9]s IS NOT NULL
  AND %[5]s.%[9]s >= %[5]s.%[8]s
  AND %[2]s BETWEEN 60 AND 36000`, sel, diff, name, table, alias, dateCol, reportDate, startTime, endTime) +
		hourFilter(hourly, "o.vsttime") + "\nGROUP BY " + group
}

func waitingLabQuery(hourly bool) string {
	return turnaroundQuery(hourly, "lab", "lab_head", "lh", "order_date", "report_date", "order_time", "report_time")
}

func waitingXrayQuery(hourly bool) string {
	return turnaroundQuery(hourly, "xray", "xray_report", "xr", "request_date", "report_date", "request_time", "report_time")
}

// ---------- Collector ----------

type waitingBuilder struct {
	daily map[string]map[string]*WaitingDaily // วันที่ -> OPD/ER
	hours map[string]map[string]*WaitingHour  // วันที่ -> ชั่วโมง|OPD/ER
}

func newWaitingBuilder() *waitingBuilder {
	return &waitingBuilder{daily: map[string]map[string]*WaitingDaily{}, hours: map[string]map[string]*WaitingHour{}}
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
		r := WaitingRecord{Vstdate: date, Daily: []WaitingDaily{}, Hours: []WaitingHour{}}
		for _, dept := range []string{"OPD", "ER"} {
			if v := b.daily[date][dept]; v != nil {
				r.Daily = append(r.Daily, *v)
			}
		}
		for _, h := range b.hours[date] {
			r.Hours = append(r.Hours, *h)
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

// waitingSource คือ query หนึ่งชุด และคอลัมน์ที่เติมลงในแถวสรุป (ต่อจาก วันที่, [ชั่วโมง], แผนก)
type waitingSource struct {
	label string
	query func(hourly bool) string
	dest  func(v *WaitingDaily) []interface{}
}

func waitingSources(version string) []waitingSource {
	var sources []waitingSource
	if version == HosxpV3 {
		sources = []waitingSource{{"service_time", v3StepsQuery, func(v *WaitingDaily) []interface{} {
			return []interface{}{&v.VisitTotal,
				&v.RegisterSum, &v.RegisterCnt, &v.WaitScreenSum, &v.WaitScreenCnt,
				&v.ScreenSum, &v.ScreenCnt, &v.WaitDoctorSum, &v.WaitDoctorCnt,
				&v.DoctorSum, &v.DoctorCnt, &v.RxSum, &v.RxCnt, &v.TotalSum, &v.TotalCnt}
		}}}
	} else {
		sources = []waitingSource{
			{"service_time", xe4StepsQuery, func(v *WaitingDaily) []interface{} {
				return []interface{}{&v.VisitTotal,
					&v.WaitScreenSum, &v.WaitScreenCnt, &v.WaitDoctorSum, &v.WaitDoctorCnt,
					&v.DoctorSum, &v.DoctorCnt, &v.RxSum, &v.RxCnt, &v.TotalSum, &v.TotalCnt}
			}},
			{"ovst_service_time", xe4ServiceTimeQuery, func(v *WaitingDaily) []interface{} {
				return []interface{}{&v.RegisterSum, &v.RegisterCnt, &v.ScreenSum, &v.ScreenCnt}
			}},
		}
	}
	return append(sources,
		waitingSource{"lab_head", waitingLabQuery, func(v *WaitingDaily) []interface{} {
			return []interface{}{&v.LabSum, &v.LabCnt}
		}},
		waitingSource{"xray_report", waitingXrayQuery, func(v *WaitingDaily) []interface{} {
			return []interface{}{&v.XraySum, &v.XrayCnt}
		}},
	)
}

func (b *waitingBuilder) load(db *sql.DB, src waitingSource, hourly bool, startDate, endDate string) error {
	rows, err := db.Query(src.query(hourly), startDate, endDate)
	if err != nil {
		return fmt.Errorf("query %s: %w", src.label, err)
	}
	defer rows.Close()

	for rows.Next() {
		var date, dept string
		var hour int
		var v WaitingDaily
		dest := []interface{}{&date}
		if hourly {
			dest = append(dest, &hour)
		}
		dest = append(append(dest, &dept), src.dest(&v)...)
		if err := rows.Scan(dest...); err != nil {
			return fmt.Errorf("scan %s: %w", src.label, err)
		}

		target := b.day
		if hourly {
			target = func(date, dept string) *WaitingDaily { return b.hour(date, hour, dept) }
		}
		// คัดลอกเฉพาะคอลัมน์ของ query นี้ลงในแถวสรุป
		from, to := src.dest(&v), src.dest(target(date, dept))
		for i := range from {
			switch p := from[i].(type) {
			case *int:
				*(to[i].(*int)) = *p
			case *float64:
				*(to[i].(*float64)) = *p
			}
		}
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
	for _, hourly := range []bool{false, true} {
		for _, src := range waitingSources(version) {
			if err := b.load(db, src, hourly, startDate, endDate); err != nil {
				return nil, err
			}
		}
	}

	return b.records(start, end), nil
}
