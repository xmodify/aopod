package collector

import (
	"encoding/json"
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
				if n := strings.Count(q, "?"); n != 2 {
					t.Errorf("%s: want 2 placeholders, got %d", name, n)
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
		if v3 := v3StepsQuery(hourly); !strings.Contains(v3, "'08:00:00'") || !strings.Contains(v3, "st.service5 IS NOT NULL\n") {
			t.Error("V3 must cut OPD start at 08:00 and require a doctor time")
		}
		if xe4 := xe4StepsQuery(hourly); strings.Contains(xe4, "'08:00:00'") || strings.Contains(xe4, "st.service5 <>") {
			t.Error("XE4 follows the region query: no 08:00 cut, no doctor-time filter")
		}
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
