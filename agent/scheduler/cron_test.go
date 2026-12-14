package scheduler

import (
	"testing"
	"time"

	"aopod-agent/sender"
)

func TestHospitalStaggerIsDeterministicAndBounded(t *testing.T) {
	if got := hospitalStagger("", 45); got != 0 {
		t.Fatalf("expected 0 for empty hospcode, got %v", got)
	}

	seen := map[time.Duration]bool{}
	codes := []string{"10703", "10985", "10986", "10987", "10988", "10989", "10990"}
	for _, code := range codes {
		d1 := hospitalStagger(code, 45)
		d2 := hospitalStagger(code, 45)
		if d1 != d2 {
			t.Errorf("stagger not deterministic for %s: %v != %v", code, d1, d2)
		}
		if d1 < 0 || d1 >= 45*time.Second {
			t.Errorf("stagger out of bounds for %s: %v", code, d1)
		}
		seen[d1] = true
	}
	if len(seen) < 4 {
		t.Errorf("expected hospitals to spread across stagger buckets, got only %d distinct values", len(seen))
	}
}

func TestHeartbeatErrorClearsAfterSuccessfulSync(t *testing.T) {
	oldLogs := []LogEntry{
		{Timestamp: "2026-12-14 13:15:27", Level: "ERROR", Message: "ส่งระยะเวลารอคอยล้มเหลว: connectex timeout"},
		{Timestamp: "2026-12-14 13:30:01", Level: "INFO", Message: "ส่งระยะเวลารอคอย (XE4): 1 วัน สำเร็จ"},
	}

	// รอบล่าสุดสำเร็จแล้ว ต้องไม่ส่ง Error เก่าซ้ำ
	okSummary := &sender.SyncSummary{Success: true}
	if got := heartbeatError(okSummary, oldLogs); got != "" {
		t.Errorf("expected empty error after successful sync, got %q", got)
	}

	// รอบล่าสุดล้มเหลว ต้องรายงานข้อผิดพลาดทันที
	failSummary := &sender.SyncSummary{
		Success: false,
		Waiting: sender.BatchResult{TotalFailed: 1, Errors: []string{"Batch 1 error: timeout"}},
	}
	if got := heartbeatError(failSummary, oldLogs); got == "" {
		t.Error("expected error message when latest sync failed")
	}

	// ก่อนมีรอบซิงค์แรก: ถ้ามี INFO สำเร็จมาทับ ERROR เก่าแล้ว ต้องคืนค่าว่าง
	if got := heartbeatError(nil, oldLogs); got != "" {
		t.Errorf("expected empty error when INFO success follows old ERROR, got %q", got)
	}

	// ก่อนมีรอบซิงค์แรก: ถ้าตัวล่าสุดยังเป็น ERROR ต้องรายงาน
	stillErr := []LogEntry{
		{Timestamp: "2026-12-14 13:15:00", Level: "INFO", Message: "ส่งข้อมูลสำเร็จ"},
		{Timestamp: "2026-12-14 13:15:27", Level: "ERROR", Message: "เชื่อมต่อฐานข้อมูลไม่ได้"},
	}
	if got := heartbeatError(nil, stillErr); got != "เชื่อมต่อฐานข้อมูลไม่ได้" {
		t.Errorf("expected latest ERROR message, got %q", got)
	}
}
