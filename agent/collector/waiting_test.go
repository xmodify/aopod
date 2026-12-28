package collector

import (
	"encoding/json"
	"fmt"
	"strings"
	"testing"
	"time"
)

func TestWaitingQueriesUseOneDateRange(t *testing.T) {
	for _, hourly := range []bool{false, true} {
		for _, version := range []string{HosxpV3, HosxpXE4} {
			for _, src := range waitingSources(version) {
				q := src.query(hourly)
				name := version + " " + src.label
				if n := strings.Count(q, "?"); n == 0 || n != 2*strings.Count(q, "BETWEEN ? AND ?") {
					t.Errorf("%s: placeholders must be date-range pairs, got %d", name, n)
				}
				if !strings.Contains(q, "er_regist") || !strings.Contains(q, "er.vn IS NULL") {
					t.Errorf("%s: OPD waiting queries must exclude ER via er_regist (er.vn IS NULL)", name)
				}
				if strings.Contains(q, "%!") {
					t.Errorf("%s: unexpected content:\n%s", name, q)
				}
				// ทุก query ต้องแยกห้องตรวจ และใช้ main_dep เพื่อจัดกลุ่มเท่านั้น (ไม่ใช้แยก ER)
				if !strings.Contains(q, "o.main_dep") || strings.Contains(q, "main_dep =") {
					t.Errorf("%s: must group by ovst.main_dep:\n%s", name, q)
				}
				// ทุกชั่วโมงถูกเก็บ การเลือกช่วงทำตอนแสดงผล
				if hourly != strings.Contains(q, "AS visit_hour") || strings.Contains(q, ") BETWEEN 5 AND") || strings.Contains(q, ") BETWEEN 6 AND") {
					t.Errorf("%s hourly=%v: wrong hour grouping:\n%s", name, hourly, q)
				}
			}
		}
	}
}

func TestWaitingVersionRules(t *testing.T) {
	for _, hourly := range []bool{false, true} {
		v3, xe4 := v3StepsQuery(hourly), xe4StepsQuery(hourly)
		if strings.Contains(v3, "'08:00:00'") || strings.Contains(xe4, "'08:00:00'") {
			t.Error("OPD must start at the real card time, no 08:00 cut")
		}
		if !strings.Contains(v3, "er.vn IS NULL") {
			t.Error("V3 steps query must exclude ER (OPD only)")
		}
		if !strings.Contains(v3, "TIMEDIFF(x.s19, x.s12)") || !strings.Contains(v3, "st.service16") || !strings.Contains(v3, "st.service19") || !strings.Contains(v3, "st.service7") {
			t.Error("V3 drug point must check service16 -> service19 -> service7")
		}
		if !strings.Contains(xe4, "rx_dispenser_detail") || !strings.Contains(xe4, "'OPD-RX-DISPENSE'") || !strings.Contains(xe4, "service7") {
			t.Error("XE4 drug point is rx_dispenser_detail type 4, then OPD-RX-DISPENSE, then service7")
		}
		if strings.Contains(xe4StepsQueryFor(hourly, false), "rx_dispenser_detail") {
			t.Error("XE4 fallback query must not reference rx_dispenser_detail")
		}
		for _, q := range []string{v3, xe4} {
			for _, want := range []string{"LENGTH(o.vn) = 12", "COALESCE(o.an, '') = ''", "COALESCE(oi.export_code, '') <> '5'", "opitemrece"} {
				if !strings.Contains(q, want) {
					t.Errorf("OPD query missing %s", want)
				}
			}
		}
		lab := waitingLabQuery(hourly)
		for _, want := range []string{"lh.order_date >= o.vstdate", "lh.confirm_report = 'Y'", "LENGTH(o.vn) = 12", "COALESCE(o.an, '') = ''", "COALESCE(oi.export_code, '') <> '5'"} {
			if !strings.Contains(lab, want) {
				t.Errorf("Lab query missing %s", want)
			}
		}
		for _, want := range []string{"'OPD-SCREEN'", "'OPD-DOCTOR'", "AS screen_sum"} {
			if !strings.Contains(xe4, want) {
				t.Errorf("XE4 steps: missing %s", want)
			}
		}
		if !strings.Contains(v3XrayQuery(hourly), "xr.examined_time") || strings.Contains(waitingXrayQuery(hourly), "examined") {
			t.Error("only V3 measures X-ray up to the examined time")
		}
		xr := waitingXrayQuery(hourly)
		for _, want := range []string{"xr.report_time", "xr.accept_time", "xr.confirm_radiology_time"} {
			if !strings.Contains(xr, want) {
				t.Errorf("XE4 X-ray must fall back report -> accept -> confirm_radiology, missing %s", want)
			}
		}
		if !strings.Contains(xe4, "rx_stat") || strings.Contains(v3, "rx_stat") {
			t.Error("only XE4 falls back to rx_stat for the drug point")
		}
	}
}

func TestOpdExcludesDialysis(t *testing.T) {
	for _, hourly := range []bool{false, true} {
		for _, version := range []string{HosxpV3, HosxpXE4} {
			for _, src := range waitingSources(version) {
				if !strings.Contains(src.query(hourly), "hd.icd9 IN ('3995', '39.95')") {
					t.Errorf("%s %s hourly=%v: OPD must exclude dialysis", version, src.label, hourly)
				}
			}
		}
	}
	if strings.Contains(erLevelQuery(), "doctor_operation") {
		t.Error("ER levels must not exclude dialysis")
	}
}

func TestWaitingRecordsCoverEveryDay(t *testing.T) {
	b := newWaitingBuilder()
	b.hour("2026-12-02", 23, "OPD").WaitDoctorCnt = 4
	b.day("2026-12-02T00:00:00+07:00", "OPD").LabCnt = 3
	// แถว ER เก่าที่อาจหลุดเข้ามาต้องไม่ถูกส่งใน daily/hours อีกต่อไป (ER ส่งผ่าน er_levels เท่านั้น)
	b.day("2026-12-02", "ER").LabCnt = 9
	b.hour("2026-12-02", 23, "ER").WaitDoctorCnt = 9

	start := time.Date(2026, 12, 1, 0, 0, 0, 0, time.UTC)
	got := b.records(start, start.AddDate(0, 0, 2))

	if len(got) != 3 {
		t.Fatalf("want 3 days, got %d", len(got))
	}
	if got[0].Daily == nil || got[0].Hours == nil || len(got[0].Daily) != 0 {
		t.Error("empty day must be sent as empty arrays, not null")
	}
	if len(got[1].Daily) != 1 || got[1].Daily[0].DeptType != "OPD" || got[1].Daily[0].LabCnt != 3 {
		t.Errorf("unexpected second day: %+v", got[1])
	}
	if len(got[1].Hours) != 1 || got[1].Hours[0].DeptType != "OPD" || got[1].Hours[0].WaitDoctorCnt != 4 {
		t.Errorf("unexpected second day hours: %+v", got[1].Hours)
	}
}

func TestWaitingHourKeepsSteps(t *testing.T) {
	b := newWaitingBuilder()
	b.hour("2026-12-01", 2, "OPD").WaitDoctorSum = 12.5
	day := time.Date(2026, 12, 1, 0, 0, 0, 0, time.UTC)

	raw, err := json.Marshal(b.records(day, day)[0].Hours[0])
	if err != nil {
		t.Fatal(err)
	}
	for _, want := range []string{`"visit_hour":2`, `"dept_type":"OPD"`, `"wait_doctor_sum":12.5`} {
		if !strings.Contains(string(raw), want) {
			t.Errorf("missing %s in %s", want, raw)
		}
	}
}

func TestWaitingNeedsKnownVersion(t *testing.T) {
	if _, err := CollectWaitingTime(nil, "", "2026-12-01", "2026-12-01"); err == nil {
		t.Error("want error when HOSxP version is not set")
	}
}

func TestErLevelQueryUsesErRegistAndOneDateRange(t *testing.T) {
	q := erLevelQuery()

	if got := strings.Count(q, "?"); got != 2 {
		t.Errorf("want one BETWEEN ? AND ? range, got %d placeholders", got)
	}
	// เวลาต้องมาจาก er_regist ไม่ใช่ service_time (ER ในนั้นมี service5 เพียง ~40%)
	for _, want := range []string{
		"FROM ovst o\nLEFT JOIN er_regist er ON er.vn = o.vn", "AND er.vn IS NOT NULL",
		"er.enter_er_time", "er.triage_datetime", "er.doctor_tx_time", "er.finish_time", "er.leave_datetime",
		"er_emergency_type", "AS stay_max",
		"AS triage_ok_cnt", "AS doctor_ok_cnt", "AS stay_ok_cnt",
		"AS p203_cnt", "AS p20_sum", "AS p70_sum", "AS p70_cnt", "AS p30_sum", "AS p30_cnt",
		"AS p20_ok_cnt", "AS p70_ok_cnt", "AS p30_ok_cnt", "AS p120_ok_cnt",
		"disposition_decision_datetime",
	} {
		if !strings.Contains(q, want) {
			t.Errorf("missing %q", want)
		}
	}
	if strings.Contains(erLevelQueryFor(false), "disposition_decision_datetime") {
		t.Error("fallback query must not reference disposition_decision_datetime")
	}
	if strings.Contains(q, "service_time") {
		t.Error("ER levels must not depend on service_time")
	}
	// ทุกวัน/ทุกระดับต้องนับ visit แม้ไม่มีเวลาบันทึก
	if strings.Contains(q, "IS NOT NULL\nGROUP") && !strings.Contains(q, "AND er.vn IS NOT NULL\nGROUP") {
		t.Error("ER visits must not be filtered by recorded times")
	}
}

func TestWaitingRecordsKeepErLevelsSortedAndNeverNull(t *testing.T) {
	b := newWaitingBuilder()
	b.erLevels["2026-12-02"] = []ErWaitingLevel{{ErLevel: 5, VisitTotal: 9}, {ErLevel: 0, VisitTotal: 1}, {ErLevel: 2, VisitTotal: 3, StaySum: 270, StayCnt: 3, StayMax: 120}}

	start := time.Date(2026, 12, 1, 0, 0, 0, 0, time.UTC)
	got := b.records(start, start.AddDate(0, 0, 1))

	if got[0].ErLevels == nil || len(got[0].ErLevels) != 0 {
		t.Error("day without ER must send an empty array, not null")
	}
	levels := []int{}
	for _, l := range got[1].ErLevels {
		levels = append(levels, l.ErLevel)
	}
	if fmt.Sprint(levels) != "[0 2 5]" {
		t.Errorf("want levels sorted, got %v", levels)
	}

	raw, err := json.Marshal(got[1].ErLevels[1])
	if err != nil {
		t.Fatal(err)
	}
	for _, want := range []string{`"er_level":2`, `"stay_sum":270`, `"stay_max":120`} {
		if !strings.Contains(string(raw), want) {
			t.Errorf("missing %s in %s", want, raw)
		}
	}
}

func TestRoomRowsAddUpToTheOpdTotals(t *testing.T) {
	b := newWaitingBuilder()
	b.depNames["010"] = "ห้องตรวจโรคทั่วไป"
	sources := waitingSources(HosxpXE4)
	src := sources[len(sources)-2] // lab_head
	for _, row := range []struct {
		dep, dept string
		cnt       int
	}{{"010", "OPD", 3}, {"025", "OPD", 4}, {noDepcode, "OPD", 1}, {"010", "ER", 9}} {
		v := WaitingDaily{LabCnt: row.cnt, LabSum: float64(row.cnt * 10)}
		b.merge(src, false, "2026-12-01", 0, row.dep, row.dept, &v)
		b.merge(src, true, "2026-12-01", 8, row.dep, row.dept, &v)
	}
	day := time.Date(2026, 12, 1, 0, 0, 0, 0, time.UTC)
	r := b.records(day, day)[0]

	rooms, roomHours := 0, 0
	for _, d := range r.Departments {
		rooms += d.LabCnt
	}
	for _, h := range r.DepartmentHours {
		roomHours += h.LabCnt
	}
	if r.Daily[0].DeptType != "OPD" || r.Daily[0].LabCnt != 8 || rooms != 8 || roomHours != 8 {
		t.Errorf("rooms must add up to OPD only: daily=%+v rooms=%d hours=%d", r.Daily[0], rooms, roomHours)
	}
	if len(r.Departments) != 3 || r.Departments[0].Depcode != noDepcode || r.Departments[1].Depname != "ห้องตรวจโรคทั่วไป" || r.Departments[2].Depname != "ห้องตรวจ 025" {
		t.Errorf("unexpected rooms: %+v", r.Departments)
	}
}

func TestEmptyDaySendsEmptyRoomLists(t *testing.T) {
	day := time.Date(2026, 12, 1, 0, 0, 0, 0, time.UTC)
	raw, err := json.Marshal(newWaitingBuilder().records(day, day)[0])
	if err != nil {
		t.Fatal(err)
	}
	for _, want := range []string{`"departments":[]`, `"department_hours":[]`} {
		if !strings.Contains(string(raw), want) {
			t.Errorf("missing %s in %s", want, raw)
		}
	}
}

// ซักประวัติ OPD ที่คร่อมเวลาผล Lab ออกไม่ถูกนำมาเฉลี่ย และรอแพทย์นับจากผล Lab ส่วน ER ไม่เปลี่ยน
func TestScreeningThatSpansLabResultIsNotCounted(t *testing.T) {
	for name, query := range map[string]string{"v3": v3StepsQuery(false), "xe4": xe4StepsQuery(false)} {
		if strings.Count(query, "FROM lab_head lb") != 2 {
			t.Errorf("%s: expected lab checks for the screening and doctor-wait steps", name)
		}
		if !strings.Contains(query, "SELECT MAX(lb.report_time)") || !strings.Contains(query, "x.wait_doctor_from") {
			t.Errorf("%s: doctor wait must start at the lab result", name)
		}
		if !strings.Contains(query, "AS screen_from") {
			t.Errorf("%s: missing screen_from", name)
		}
	}
	if !strings.Contains(v3StepsQuery(false), "EXISTS (SELECT 1 FROM lab_head lb") {
		t.Error("v3: OPD screening must exclude visits that span lab results")
	}
}

func TestTotalOverTwoHoursIsCountedInBothVersions(t *testing.T) {
	for _, q := range []string{v3StepsQuery(false), xe4StepsQuery(false)} {
		if !strings.Contains(q, "> 7200 THEN 1 END) AS total_over2h") {
			t.Fatal("missing total_over2h")
		}
	}
}
