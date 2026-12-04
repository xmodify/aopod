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
				if !strings.Contains(q, "er_regist") {
					t.Errorf("%s: ER must come from er_regist", name)
				}
				if strings.Contains(q, "main_dep") || strings.Contains(q, "%!") {
					t.Errorf("%s: unexpected content:\n%s", name, q)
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
		if !strings.Contains(v3, "er.vn IS NULL OR (") {
			t.Error("V3 doctor-time filter must apply to ER only")
		}
		if !strings.Contains(v3, "TIMEDIFF(x.s19, x.s12)") || strings.Contains(v3, "service16") {
			t.Error("V3 drug wait follows the region query: service12 to service19")
		}
		if !strings.Contains(xe4, "'OPD-RX-DISPENSE'") || !strings.Contains(xe4, "service7") {
			t.Error("XE4 drug point is OPD-RX-DISPENSE, then service7")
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
	b.hour("2026-12-02", 23, "ER").WaitDoctorCnt = 4
	b.day("2026-12-02T00:00:00+07:00", "ER").LabCnt = 3

	start := time.Date(2026, 12, 1, 0, 0, 0, 0, time.UTC)
	got := b.records(start, start.AddDate(0, 0, 2))

	if len(got) != 3 {
		t.Fatalf("want 3 days, got %d", len(got))
	}
	if got[0].Daily == nil || got[0].Hours == nil || len(got[0].Daily) != 0 {
		t.Error("empty day must be sent as empty arrays, not null")
	}
	if len(got[1].Daily) != 1 || got[1].Daily[0].DeptType != "ER" || got[1].Daily[0].LabCnt != 3 {
		t.Errorf("unexpected second day: %+v", got[1])
	}
}

func TestWaitingHourKeepsSteps(t *testing.T) {
	b := newWaitingBuilder()
	b.hour("2026-12-01", 2, "ER").WaitDoctorSum = 12.5
	day := time.Date(2026, 12, 1, 0, 0, 0, 0, time.UTC)

	raw, err := json.Marshal(b.records(day, day)[0].Hours[0])
	if err != nil {
		t.Fatal(err)
	}
	for _, want := range []string{`"visit_hour":2`, `"dept_type":"ER"`, `"wait_doctor_sum":12.5`} {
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
	for _, want := range []string{"FROM er_regist er", "er.enter_er_time", "er.triage_datetime", "er.doctor_tx_time", "er.finish_time", "er.leave_datetime", "er_emergency_type", "AS stay_max"} {
		if !strings.Contains(q, want) {
			t.Errorf("missing %q", want)
		}
	}
	if strings.Contains(q, "service_time") {
		t.Error("ER levels must not depend on service_time")
	}
	// ทุกวัน/ทุกระดับต้องนับ visit แม้ไม่มีเวลาบันทึก
	if strings.Contains(q, "WHERE o.vstdate BETWEEN ? AND ?\n  AND") {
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
