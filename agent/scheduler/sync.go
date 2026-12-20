package scheduler

import (
	"bytes"
	"database/sql"
	"encoding/json"
	"fmt"
	"log"
	"net/http"
	"os"
	"strings"
	"sync"
	"time"

	"aopod-agent/collector"
	"aopod-agent/config"
	"aopod-agent/database"
	"aopod-agent/lookups"
	"aopod-agent/sender"
	"aopod-agent/updater"
)

func init() {
	updater.LogFunc = AddLog
}

var (
	syncMutex        sync.Mutex
	lastSyncSummary  *sender.SyncSummary
	lastHourlySyncAt time.Time
	recentLogs       []LogEntry
	logMutex         sync.RWMutex
)

var controlHTTPClient = &http.Client{
	Timeout:   10 * time.Second,
	Transport: sender.SharedTransport(),
}

// collectSummaryError รวมข้อผิดพลาดจากทุกโมดูลในรอบส่งข้อมูลล่าสุด (ว่าง = สำเร็จทั้งหมด)
func collectSummaryError(s *sender.SyncSummary) string {
	if s == nil {
		return ""
	}
	var errs []string
	add := func(label string, b sender.BatchResult) {
		if len(b.Errors) > 0 {
			errs = append(errs, label+": "+strings.Join(b.Errors, "; "))
		} else if b.TotalFailed > 0 {
			errs = append(errs, fmt.Sprintf("%s ล้มเหลว %d รายการ", label, b.TotalFailed))
		}
	}
	add("Bed", s.BedDep)
	add("OPD", s.OPD)
	add("ระยะเวลารอคอย", s.Waiting)
	add("IPD", s.IPD)
	add("Refer", s.Refer)
	add("ผ่าตัด", s.Operation)
	add("OPOH OPD", s.OpohOPD)
	add("OPOH IPD", s.OpohIPD)
	add("OPOH ผ่าตัด", s.OpohOperation)
	add("ข้อมูลพื้นฐาน", s.Master)
	return strings.Join(errs, " | ")
}

// heartbeatError คืนข้อผิดพลาดของรอบล่าสุดเท่านั้น (หากรอบล่าสุดสำเร็จแล้ว จะไม่ส่ง Error เก่าซ้ำ)
func heartbeatError(lastSummary *sender.SyncSummary, allLogs []LogEntry) string {
	if lastSummary != nil {
		if lastSummary.Success {
			return ""
		}
		if detail := collectSummaryError(lastSummary); detail != "" {
			return detail
		}
		return lastSummary.Message
	}
	// ก่อนมีรอบซิงค์แรก ให้เช็คเฉพาะ ERROR ล่าสุดที่ยังไม่มี INFO สำเร็จมาทับ
	for i := len(allLogs) - 1; i >= 0 && i >= len(allLogs)-30; i-- {
		if allLogs[i].Level == "ERROR" {
			return allLogs[i].Message
		}
		if allLogs[i].Level == "INFO" && (strings.Contains(allLogs[i].Message, "สำเร็จ") || strings.Contains(allLogs[i].Message, "เสร็จสิ้น")) {
			return ""
		}
	}
	return ""
}

type LogEntry struct {
	Timestamp string `json:"timestamp"`
	Level     string `json:"level"`
	Message   string `json:"message"`
}

func AddLog(level, msg string) {
	logMutex.Lock()
	defer logMutex.Unlock()

	now := time.Now()
	entry := LogEntry{
		Timestamp: now.Format("2006-01-02 15:04:05"),
		Level:     level,
		Message:   msg,
	}
	recentLogs = append(recentLogs, entry)
	if len(recentLogs) > 200 {
		recentLogs = recentLogs[len(recentLogs)-200:]
	}

	todayFile := GetTodayLogPath()
	if f, err := os.OpenFile(todayFile, os.O_CREATE|os.O_WRONLY|os.O_APPEND, 0666); err == nil {
		_, _ = f.WriteString(fmt.Sprintf("[%s] [%s] %s\n", entry.Timestamp, level, msg))
		_ = f.Close()
	}

	log.Printf("[%s] %s\n", level, msg)
}

func GetRecentLogs() []LogEntry {
	logMutex.RLock()
	defer logMutex.RUnlock()
	logs := make([]LogEntry, len(recentLogs))
	copy(logs, recentLogs)
	return logs
}

func GetLastSyncSummary() *sender.SyncSummary {
	return lastSyncSummary
}

// DateRange defines start and end date for a specific module query.
type DateRange struct {
	StartDate string `json:"start_date"`
	EndDate   string `json:"end_date"`
}

// PerformSync runs the complete sync process for all modules across a date range.
func PerformSync(startDate, endDate string) (*sender.SyncSummary, error) {
	return PerformSyncSelective(startDate, endDate, nil)
}

// PerformSyncSelective runs sync for specific modules across a date range.
// If modules is nil or empty, all modules (bed, opd, ipd, refer, operation) are synced.
func PerformSyncSelective(startDate, endDate string, modules []string) (*sender.SyncSummary, error) {
	return PerformSyncSelectiveWithRanges(startDate, endDate, modules, nil)
}

// PerformSyncSelectiveWithRanges runs sync with optional individual date ranges per module.
func PerformSyncSelectiveWithRanges(startDate, endDate string, modules []string, moduleRanges map[string]DateRange) (*sender.SyncSummary, error) {
	syncMutex.Lock()
	defer syncMutex.Unlock()

	cfg := config.Get()
	startTime := time.Now()
	summary := &sender.SyncSummary{
		Success:   true,
		StartTime: startTime,
	}

	shouldSync := func(mod string) bool {
		if len(modules) == 0 {
			return true
		}
		for _, m := range modules {
			if strings.EqualFold(m, mod) {
				return true
			}
		}
		return false
	}

	getDates := func(mod string) (string, string) {
		if moduleRanges != nil {
			if r, ok := moduleRanges[mod]; ok && r.StartDate != "" && r.EndDate != "" {
				return r.StartDate, r.EndDate
			}
		}
		return startDate, endDate
	}

	modDesc := "ทุกหมวด"
	if len(modules) > 0 {
		modDesc = strings.Join(modules, ", ")
	}
	AddLog("INFO", fmt.Sprintf("เริ่มดึงและส่งข้อมูลช่วงวันที่ %s ถึง %s [%s] (รพ. %s)...", startDate, endDate, modDesc, cfg.Hospital.Code))

	// 1. Connect to Database
	db, err := database.GetDB()
	if err != nil {
		summary.Success = false
		summary.Message = "ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP ได้: " + err.Error()
		AddLog("ERROR", summary.Message)
		return summary, err
	}

	// 2. Try syncing ICD-10 lookups from server
	if cfg.Hospital.ServerURL != "" {
		_ = lookups.SyncFromServer(cfg.Hospital.ServerURL)
	}

	// 3. Bed Snapshot Real-time (No date range required)
	if shouldSync("bed") {
		bedDepRecords, err := collector.CollectIpdBedDepartment(db)
		if err == nil && len(bedDepRecords) > 0 {
			bedDepResult, _ := sender.SendChunks(bedDepRecords, "/api/ipd_bed_dep", nil, "BEDDEP")
			summary.BedDep = bedDepResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลประเภทเตียงแยกแผนก Real-time: %d แผนกสำเร็จ", bedDepResult.TotalSent))
		}
	}

	// 4. OPD
	if shouldSync("opd") {
		sDate, eDate := getDates("opd")
		opdRecords, err := collector.CollectOPD(db, sDate, eDate)
		if err != nil {
			AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query OPD (%s ถึง %s): %s", sDate, eDate, err.Error()))
		} else {
			opdResult, _ := sender.SendChunks(opdRecords, "/api/opd", func(r collector.OpdRecord) string { return r.Vstdate }, "OPD")
			summary.OPD = opdResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลผู้ป่วยนอก (OPD %s ถึง %s): %d วัน (%d รายการ) สำเร็จ (ล้มเหลว: %d)", sDate, eDate, len(opdRecords), opdResult.TotalSent, opdResult.TotalFailed))
		}
	}

	// 4.1 ระยะเวลารอคอย OPD/ER
	if shouldSync("waiting") {
		sDate, eDate := getDates("waiting")
		summary.Waiting = syncWaitingTime(db, sDate, eDate)
	}

	// 5. IPD
	if shouldSync("ipd") {
		sDate, eDate := getDates("ipd")
		ipdRecords, err := collector.CollectIPD(db, sDate, eDate)
		if err != nil {
			AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query IPD (%s ถึง %s): %s", sDate, eDate, err.Error()))
		} else {
			ipdResult, _ := sender.SendChunks(ipdRecords, "/api/ipd", func(r collector.IpdRecord) string { return r.Dchdate }, "IPD")
			summary.IPD = ipdResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลผู้ป่วยใน (IPD %s ถึง %s): %d วัน (%d รายการ) สำเร็จ (ล้มเหลว: %d)", sDate, eDate, len(ipdRecords), ipdResult.TotalSent, ipdResult.TotalFailed))
		}
	}

	// 6. Refer
	if shouldSync("refer") {
		sDate, eDate := getDates("refer")
		referRecords, err := collector.CollectRefer(db, sDate, eDate)
		if err != nil {
			AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query Refer (%s ถึง %s): %s", sDate, eDate, err.Error()))
		} else {
			referResult, _ := sender.SendChunks(referRecords, "/api/refer", func(r collector.ReferRecord) string { return r.Vstdate }, "REFER")
			summary.Refer = referResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลส่งต่อ (Refer %s ถึง %s): %d วัน (%d รายการ) สำเร็จ (ล้มเหลว: %d)", sDate, eDate, len(referRecords), referResult.TotalSent, referResult.TotalFailed))
		}
	}

	// 7. Operation
	if shouldSync("operation") {
		sDate, eDate := getDates("operation")
		opRecords, err := collector.CollectOperation(db, sDate, eDate)
		if err != nil {
			AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query ผ่าตัด (%s ถึง %s): %s", sDate, eDate, err.Error()))
		} else {
			opResult, _ := sender.SendChunks(opRecords, "/api/operation", func(r collector.OperationRecord) string { return r.Vstdate }, "OPERATION")
			summary.Operation = opResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลผ่าตัด (Operation %s ถึง %s): %d วัน (%d รายการ) สำเร็จ (ล้มเหลว: %d)", sDate, eDate, len(opRecords), opResult.TotalSent, opResult.TotalFailed))
		}
	}

	// 8. OPOH (One Province One Hospital - แพทย์เฉพาะทางหมุนเวียนออกตรวจ รพช.)
	if shouldSync("opoh") {
		sDate, eDate := getDates("opoh")
		doctors, docErr := collector.FetchOpohDoctors(cfg.Hospital.ServerURL, cfg.Hospital.Token)
		if docErr != nil {
			AddLog("WARNING", fmt.Sprintf("ไม่สามารถโหลดรายชื่อแพทย์ OPOH จากเซิร์ฟเวอร์: %v", docErr))
		} else if len(doctors) > 0 {
			// 8.1 OPD OPOH
			opohOpdRecords, err := collector.CollectOpohOPD(db, doctors, sDate, eDate)
			if err != nil {
				AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query OPOH OPD (%s ถึง %s): %s", sDate, eDate, err.Error()))
			} else if len(opohOpdRecords) > 0 {
				opohOpdResult, _ := sender.SendChunks(opohOpdRecords, "/api/opoh/opd", func(r collector.OpohOpdRecord) string { return r.Vstdate }, "OPOH_OPD")
				summary.OpohOPD = opohOpdResult
				AddLog("INFO", fmt.Sprintf("ส่งข้อมูล OPOH ผู้ป่วยนอก (%s ถึง %s): %d รายการสำเร็จ (ล้มเหลว: %d)", sDate, eDate, opohOpdResult.TotalSent, opohOpdResult.TotalFailed))
			}

			// 8.2 IPD OPOH
			opohIpdRecords, err := collector.CollectOpohIPD(db, doctors, sDate, eDate)
			if err != nil {
				AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query OPOH IPD (%s ถึง %s): %s", sDate, eDate, err.Error()))
			} else if len(opohIpdRecords) > 0 {
				opohIpdResult, _ := sender.SendChunks(opohIpdRecords, "/api/opoh/ipd", func(r collector.OpohIpdRecord) string { return r.Dchdate }, "OPOH_IPD")
				summary.OpohIPD = opohIpdResult
				AddLog("INFO", fmt.Sprintf("ส่งข้อมูล OPOH ผู้ป่วยใน (%s ถึง %s): %d รายการสำเร็จ (ล้มเหลว: %d)", sDate, eDate, opohIpdResult.TotalSent, opohIpdResult.TotalFailed))
			}

			// 8.2.1 สรุปผู้ป่วยในระดับโรงพยาบาลต่อวัน (ไม่นับซ้ำราย AN)
			opohIpdSummaries, sumErr := collector.CollectOpohIPDHospitalSummary(db, doctors, cfg.Hospital.Code, sDate, eDate)
			if sumErr != nil {
				AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query สรุป IPD ระดับ รพ. (%s ถึง %s): %s", sDate, eDate, sumErr.Error()))
			} else if len(opohIpdSummaries) > 0 {
				sumRes, _ := sender.SendWrappedChunks(opohIpdSummaries, "hospital_summaries", "/api/opoh/ipd", func(r collector.OpohIpdHospitalSummaryRecord) string { return r.Dchdate }, "OPOH_IPD_SUM")
				AddLog("INFO", fmt.Sprintf("ส่งสรุป OPOH IPD ระดับ รพ. (%s ถึง %s): %d วันสำเร็จ (ล้มเหลว: %d)", sDate, eDate, sumRes.TotalSent, sumRes.TotalFailed))
			}

			// 8.2.2 ผลงานแพทย์ขึ้นตรวจเยี่ยมผู้ป่วยใน (1 AN ต่อ 1 วัน ต่อ 1 แพทย์ = 1 ครั้ง)
			opohIpdRounds, rndErr := collector.CollectOpohIPDRounds(db, doctors, sDate, eDate)
			if rndErr != nil {
				AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query ครั้งตรวจ IPD แพทย์ (%s ถึง %s): %s", sDate, eDate, rndErr.Error()))
			} else if len(opohIpdRounds) > 0 {
				rndRes, _ := sender.SendWrappedChunks(opohIpdRounds, "doctor_rounds", "/api/opoh/ipd", func(r collector.OpohIpdDoctorRoundRecord) string { return r.RoundDate }, "OPOH_IPD_ROUNDS")
				AddLog("INFO", fmt.Sprintf("ส่งผลงานขึ้นตรวจ IPD แพทย์ (%s ถึง %s): %d รายการสำเร็จ (ล้มเหลว: %d)", sDate, eDate, rndRes.TotalSent, rndRes.TotalFailed))
			}

			// 8.3 Surgery & Operation OPOH (Tab 3: Surgery)
			opohOperRecords, err := collector.CollectOpohOperations(db, doctors, sDate, eDate)
			if err != nil {
				AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query OPOH Operation (%s ถึง %s): %s", sDate, eDate, err.Error()))
			} else if len(opohOperRecords) > 0 {
				opohOperResult, _ := sender.SendChunks(opohOperRecords, "/api/opoh/operation", func(r collector.OpohOperationRecord) string { return r.OperationDate }, "OPOH_OPER")
				summary.OpohOperation = opohOperResult
				AddLog("INFO", fmt.Sprintf("ส่งข้อมูล OPOH การผ่าตัด/หัตถการ (%s ถึง %s): %d รายการสำเร็จ (ล้มเหลว: %d)", sDate, eDate, opohOperResult.TotalSent, opohOperResult.TotalFailed))
			}
		}

		// 8.4 การใช้ยา OPOH (สรุปรายวันจาก opitemrece เฉพาะ icode ที่จับคู่ไว้)
		if opohDrugsCfg, drugCfgErr := collector.FetchOpohDrugs(cfg.Hospital.ServerURL, cfg.Hospital.Token); drugCfgErr == nil && opohDrugsCfg != nil && len(opohDrugsCfg.Data) > 0 {
			drugUsageRows, duErr := collector.CollectOpohDrugUsage(db, opohDrugsCfg, doctors, sDate, eDate)
			if duErr != nil {
				AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query การใช้ยา OPOH (%s ถึง %s): %s", sDate, eDate, duErr.Error()))
			} else if len(drugUsageRows) > 0 {
				duRes, _ := sender.SendChunks(drugUsageRows, "/api/opoh/drug-usage", func(r collector.OpohDrugUsageRecord) string { return r.Rxdate }, "OPOH_DRUG")
				AddLog("INFO", fmt.Sprintf("ส่งข้อมูลการใช้ยา OPOH (%s ถึง %s): %d รายการสำเร็จ (ล้มเหลว: %d)", sDate, eDate, duRes.TotalSent, duRes.TotalFailed))
			}
		}
	}

	// 9. ข้อมูลพื้นฐาน (Master Data - เฉพาะเมื่อถูกระบุใน modules หรือสั่ง Master Sync)
	if len(modules) > 0 {
		masterMods := filterMasterModules(modules)
		if len(masterMods) > 0 {
			summary.Master = syncMasterModules(db, masterMods)
		}
	}

	summary.DurationMs = time.Since(startTime).Milliseconds()
	if summary.OPD.TotalFailed > 0 || summary.IPD.TotalFailed > 0 || summary.Refer.TotalFailed > 0 || summary.Operation.TotalFailed > 0 || summary.OpohOPD.TotalFailed > 0 || summary.OpohIPD.TotalFailed > 0 || summary.OpohOperation.TotalFailed > 0 || len(summary.Waiting.Errors) > 0 || summary.Master.TotalFailed > 0 || len(summary.Master.Errors) > 0 {
		summary.Success = false
		summary.Message = "ส่งข้อมูลสำเร็จบางส่วน มีบาง Batch ล้มเหลว"
	} else {
		summary.Message = fmt.Sprintf("ส่งข้อมูลเรียบร้อยแล้ว ใช้เวลา %.2f วินาที", float64(summary.DurationMs)/1000.0)
	}

	lastSyncSummary = summary
	AddLog("INFO", summary.Message)

	// Send Heartbeat to server
	go SendHeartbeat(summary)

	return summary, nil
}

// PerformHourlySync runs Category 1: OPD/Refer/Operation for opdDaysBack, and IPD for ipdDaysBack.
func PerformHourlySync(opdDaysBack, ipdDaysBack int) (*sender.SyncSummary, error) {
	syncMutex.Lock()
	defer syncMutex.Unlock()

	cfg := config.Get()
	startTime := time.Now()
	summary := &sender.SyncSummary{
		Success:   true,
		StartTime: startTime,
	}

	if opdDaysBack <= 0 {
		opdDaysBack = 5
	}
	if ipdDaysBack <= 0 {
		ipdDaysBack = 30
	}

	opdStart := time.Now().AddDate(0, 0, -opdDaysBack).Format("2006-01-02")
	ipdStart := time.Now().AddDate(0, 0, -ipdDaysBack).Format("2006-01-02")
	today := time.Now().Format("2006-01-02")

	AddLog("INFO", fmt.Sprintf("[หมวดที่ 1: รายชั่วโมง] เริ่มส่งข้อมูล OPD/Refer/ผ่าตัด ย้อนหลัง %d วัน และ IPD ย้อนหลัง %d วัน...", opdDaysBack, ipdDaysBack))

	// 1. Connect to Database
	db, err := database.GetDB()
	if err != nil {
		summary.Success = false
		summary.Message = "ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP ได้: " + err.Error()
		AddLog("ERROR", summary.Message)
		return summary, err
	}

	// 2. Try syncing ICD-10 lookups
	if cfg.Hospital.ServerURL != "" {
		_ = lookups.SyncFromServer(cfg.Hospital.ServerURL)
	}

	// 3. OPD (opdDaysBack)
	opdRecords, err := collector.CollectOPD(db, opdStart, today)
	if err != nil {
		summary.OPD.Errors = append(summary.OPD.Errors, err.Error())
		AddLog("ERROR", "Query OPD ล้มเหลว: "+err.Error())
	} else {
		opdResult, _ := sender.SendChunks(opdRecords, "/api/opd", func(r collector.OpdRecord) string { return r.Vstdate }, "OPD")
		summary.OPD = opdResult
		AddLog("INFO", fmt.Sprintf("ส่งข้อมูลผู้ป่วยนอก (OPD): %d วัน สำเร็จ", len(opdRecords)))
	}

	// 3.1 ระยะเวลารอคอย OPD/ER (opdDaysBack)
	summary.Waiting = syncWaitingTime(db, opdStart, today)

	// 4. IPD (ipdDaysBack)
	ipdRecords, err := collector.CollectIPD(db, ipdStart, today)
	if err != nil {
		summary.IPD.Errors = append(summary.IPD.Errors, err.Error())
		AddLog("ERROR", "Query IPD ล้มเหลว: "+err.Error())
	} else {
		ipdResult, _ := sender.SendChunks(ipdRecords, "/api/ipd", func(r collector.IpdRecord) string { return r.Dchdate }, "IPD")
		summary.IPD = ipdResult
		AddLog("INFO", fmt.Sprintf("ส่งข้อมูลผู้ป่วยใน (IPD): %d วัน สำเร็จ", len(ipdRecords)))
	}

	// 5. Refer (opdDaysBack)
	referRecords, err := collector.CollectRefer(db, opdStart, today)
	if err != nil {
		summary.Refer.Errors = append(summary.Refer.Errors, err.Error())
		AddLog("ERROR", "Query Refer ล้มเหลว: "+err.Error())
	} else {
		referResult, _ := sender.SendChunks(referRecords, "/api/refer", func(r collector.ReferRecord) string { return r.Vstdate }, "REFER")
		summary.Refer = referResult
		AddLog("INFO", fmt.Sprintf("ส่งข้อมูลส่งต่อ (Refer): %d วัน สำเร็จ", len(referRecords)))
	}

	// 6. Operation (opdDaysBack)
	opRecords, err := collector.CollectOperation(db, opdStart, today)
	if err != nil {
		summary.Operation.Errors = append(summary.Operation.Errors, err.Error())
		AddLog("ERROR", "Query ผ่าตัด ล้มเหลว: "+err.Error())
	} else {
		opResult, _ := sender.SendChunks(opRecords, "/api/operation", func(r collector.OperationRecord) string { return r.Vstdate }, "OPERATION")
		summary.Operation = opResult
		AddLog("INFO", fmt.Sprintf("ส่งข้อมูลผ่าตัด (Operation): %d วัน สำเร็จ", len(opRecords)))
	}

	// 7. OPOH (One Province One Hospital - แพทย์เฉพาะทางหมุนเวียนออกตรวจ รพช.)
	doctors, docErr := collector.FetchOpohDoctors(cfg.Hospital.ServerURL, cfg.Hospital.Token)
	if docErr == nil && len(doctors) > 0 {
		// 7.1 OPD OPOH (opdStart to today)
		opohOpdRecords, err := collector.CollectOpohOPD(db, doctors, opdStart, today)
		if err == nil && len(opohOpdRecords) > 0 {
			opohOpdResult, _ := sender.SendChunks(opohOpdRecords, "/api/opoh/opd", func(r collector.OpohOpdRecord) string { return r.Vstdate }, "OPOH_OPD")
			summary.OpohOPD = opohOpdResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูล OPOH ผู้ป่วยนอก: %d รายการ สำเร็จ", len(opohOpdRecords)))
		}

		// 7.2 IPD OPOH (ipdStart to today)
		opohIpdRecords, err := collector.CollectOpohIPD(db, doctors, ipdStart, today)
		if err == nil && len(opohIpdRecords) > 0 {
			opohIpdResult, _ := sender.SendChunks(opohIpdRecords, "/api/opoh/ipd", func(r collector.OpohIpdRecord) string { return r.Dchdate }, "OPOH_IPD")
			summary.OpohIPD = opohIpdResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูล OPOH ผู้ป่วยใน: %d รายการ สำเร็จ", len(opohIpdRecords)))
		}

		// 7.2.1 สรุปผู้ป่วยในระดับโรงพยาบาลต่อวัน (ไม่นับซ้ำราย AN)
		if opohIpdSummaries, sumErr := collector.CollectOpohIPDHospitalSummary(db, doctors, cfg.Hospital.Code, ipdStart, today); sumErr == nil && len(opohIpdSummaries) > 0 {
			_, _ = sender.SendWrappedChunks(opohIpdSummaries, "hospital_summaries", "/api/opoh/ipd", func(r collector.OpohIpdHospitalSummaryRecord) string { return r.Dchdate }, "OPOH_IPD_SUM")
		}

		// 7.2.2 ผลงานแพทย์ขึ้นตรวจเยี่ยมผู้ป่วยใน (นับตาม order_date ย้อนหลัง opdStart ถึงวันนี้)
		if opohIpdRounds, rndErr := collector.CollectOpohIPDRounds(db, doctors, opdStart, today); rndErr == nil && len(opohIpdRounds) > 0 {
			_, _ = sender.SendWrappedChunks(opohIpdRounds, "doctor_rounds", "/api/opoh/ipd", func(r collector.OpohIpdDoctorRoundRecord) string { return r.RoundDate }, "OPOH_IPD_ROUNDS")
		}

		// 7.3 Surgery & Operation OPOH (opdStart to today)
		opohOperRecords, err := collector.CollectOpohOperations(db, doctors, opdStart, today)
		if err == nil && len(opohOperRecords) > 0 {
			opohOperResult, _ := sender.SendChunks(opohOperRecords, "/api/opoh/operation", func(r collector.OpohOperationRecord) string { return r.OperationDate }, "OPOH_OPER")
			summary.OpohOperation = opohOperResult
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูล OPOH การผ่าตัด/หัตถการ: %d รายการ สำเร็จ", len(opohOperRecords)))
		}
	}

	// 7.4 การใช้ยา OPOH (opdStart to today)
	if opohDrugsCfg, drugCfgErr := collector.FetchOpohDrugs(cfg.Hospital.ServerURL, cfg.Hospital.Token); drugCfgErr == nil && opohDrugsCfg != nil && len(opohDrugsCfg.Data) > 0 {
		if drugUsageRows, duErr := collector.CollectOpohDrugUsage(db, opohDrugsCfg, doctors, opdStart, today); duErr == nil && len(drugUsageRows) > 0 {
			duRes, _ := sender.SendChunks(drugUsageRows, "/api/opoh/drug-usage", func(r collector.OpohDrugUsageRecord) string { return r.Rxdate }, "OPOH_DRUG")
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลการใช้ยา OPOH: %d รายการ สำเร็จ", duRes.TotalSent))
		}
	}

	summary.DurationMs = time.Since(startTime).Milliseconds()
	if errMsg := collectSummaryError(summary); errMsg != "" {
		summary.Success = false
		summary.Message = errMsg
	} else {
		summary.Message = fmt.Sprintf("ส่งข้อมูลรอบรายชั่วโมงเสร็จสิ้น ใช้เวลา %.2f วินาที", float64(summary.DurationMs)/1000.0)
	}
	lastHourlySyncAt = time.Now()
	lastSyncSummary = summary
	AddLog("INFO", fmt.Sprintf("ส่งข้อมูลรอบรายชั่วโมงเสร็จสิ้น ใช้เวลา %.2f วินาที", float64(summary.DurationMs)/1000.0))
	go SendHeartbeat(summary)

	return summary, nil
}

// PerformMasterSync รันหมวดที่ 3: ดึงและส่งข้อมูลพื้นฐาน Active (5 ตาราง master_*)
// ถ้า modules ว่าง จะดึงครบทั้ง 5 ตาราง
func PerformMasterSync(modules []string) (*sender.SyncSummary, error) {
	syncMutex.Lock()
	defer syncMutex.Unlock()

	startTime := time.Now()
	summary := &sender.SyncSummary{
		Success:   true,
		StartTime: startTime,
	}

	db, err := database.GetDB()
	if err != nil {
		summary.Success = false
		summary.Message = "ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP ได้: " + err.Error()
		AddLog("ERROR", summary.Message)
		return summary, err
	}

	if len(modules) == 0 {
		modules = []string{"master_department", "master_drugitems", "master_labitems", "master_pttype", "master_doctor"}
	}

	AddLog("INFO", fmt.Sprintf("[หมวดที่ 3: ข้อมูลพื้นฐาน] เริ่มดึงข้อมูล Active (%s)...", strings.Join(modules, ", ")))
	summary.Master = syncMasterModules(db, modules)
	summary.DurationMs = time.Since(startTime).Milliseconds()

	if summary.Master.TotalFailed > 0 || len(summary.Master.Errors) > 0 {
		summary.Success = false
		summary.Message = collectSummaryError(summary)
	} else {
		summary.Message = fmt.Sprintf("ส่งข้อมูลพื้นฐาน Master Data เสร็จสิ้น (%d รายการ) ใช้เวลา %.2f วินาที", summary.Master.TotalSent, float64(summary.DurationMs)/1000.0)
	}

	lastSyncSummary = summary
	AddLog("INFO", summary.Message)
	go SendHeartbeat(summary)
	return summary, nil
}

func filterMasterModules(modules []string) []string {
	var out []string
	for _, m := range modules {
		switch strings.ToLower(strings.TrimSpace(m)) {
		case "master_department", "master_drugitems", "master_labitems", "master_pttype", "master_doctor":
			out = append(out, strings.ToLower(strings.TrimSpace(m)))
		}
	}
	return out
}

func syncMasterModules(db *sql.DB, modules []string) sender.BatchResult {
	total := sender.BatchResult{Errors: []string{}}
	mergeRes := func(label string, r sender.BatchResult) {
		total.TotalSent += r.TotalSent
		total.TotalFailed += r.TotalFailed
		total.Batches += r.Batches
		for _, e := range r.Errors {
			total.Errors = append(total.Errors, label+": "+e)
		}
	}

	for _, mod := range modules {
		switch mod {
		case "master_department":
			rows, err := collector.CollectMasterDepartments(db)
			if err != nil {
				AddLog("ERROR", "Query ห้องตรวจ (kskdepartment) ล้มเหลว: "+err.Error())
				total.Errors = append(total.Errors, "ห้องตรวจ: "+err.Error())
				continue
			}
			res, _ := sender.SendMasterItems(rows, "/api/master/departments", "MASTER_DEPT")
			mergeRes("ห้องตรวจ", res)
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลพื้นฐานห้องตรวจ (master_department): %d รายการสำเร็จ (ล้มเหลว: %d)", res.TotalSent, res.TotalFailed))

		case "master_drugitems":
			rows, err := collector.CollectMasterDrugitems(db)
			if err != nil {
				AddLog("ERROR", "Query รายการยา (drugitems) ล้มเหลว: "+err.Error())
				total.Errors = append(total.Errors, "รายการยา: "+err.Error())
				continue
			}
			res, _ := sender.SendMasterItems(rows, "/api/master/drugitems", "MASTER_DRUG")
			mergeRes("รายการยา", res)
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลพื้นฐานรายการยา (master_drugitems): %d รายการสำเร็จ (ล้มเหลว: %d)", res.TotalSent, res.TotalFailed))

		case "master_labitems":
			rows, err := collector.CollectMasterLabitems(db)
			if err != nil {
				AddLog("ERROR", "Query รายการ Lab (lab_items/profile) ล้มเหลว: "+err.Error())
				total.Errors = append(total.Errors, "รายการ Lab: "+err.Error())
				continue
			}
			res, _ := sender.SendMasterItems(rows, "/api/master/labitems", "MASTER_LAB")
			mergeRes("รายการ Lab", res)
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลพื้นฐานรายการ Lab & Profile (master_labitems): %d รายการสำเร็จ (ล้มเหลว: %d)", res.TotalSent, res.TotalFailed))

		case "master_pttype":
			rows, err := collector.CollectMasterPttypes(db)
			if err != nil {
				AddLog("ERROR", "Query สิทธิการรักษา (pttype) ล้มเหลว: "+err.Error())
				total.Errors = append(total.Errors, "สิทธิการรักษา: "+err.Error())
				continue
			}
			res, _ := sender.SendMasterItems(rows, "/api/master/pttypes", "MASTER_PTTYPE")
			mergeRes("สิทธิการรักษา", res)
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลพื้นฐานสิทธิการรักษา (master_pttype): %d รายการสำเร็จ (ล้มเหลว: %d)", res.TotalSent, res.TotalFailed))

		case "master_doctor":
			rows, err := collector.CollectMasterDoctors(db)
			if err != nil {
				AddLog("ERROR", "Query แพทย์/ผู้ให้บริการ (doctor) ล้มเหลว: "+err.Error())
				total.Errors = append(total.Errors, "แพทย์/ผู้ให้บริการ: "+err.Error())
				continue
			}
			res, _ := sender.SendMasterItems(rows, "/api/master/doctors", "MASTER_DOCTOR")
			mergeRes("แพทย์/ผู้ให้บริการ", res)
			AddLog("INFO", fmt.Sprintf("ส่งข้อมูลพื้นฐานแพทย์/ผู้ให้บริการ (master_doctor): %d รายการสำเร็จ (ล้มเหลว: %d)", res.TotalSent, res.TotalFailed))
		}
	}
	return total
}

// PerformBedSync runs Category 2 (realtime): bed snapshot, plus today's OPD and waiting time.
func PerformBedSync() (*sender.SyncSummary, error) {
	syncMutex.Lock()
	defer syncMutex.Unlock()

	startTime := time.Now()
	summary := &sender.SyncSummary{
		Success:   true,
		StartTime: startTime,
	}

	db, err := database.GetDB()
	if err != nil {
		summary.Success = false
		summary.Message = "ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP ได้: " + err.Error()
		AddLog("ERROR", summary.Message)
		lastSyncSummary = summary
		go SendHeartbeat(summary)
		return summary, err
	}

	bedDepRecords, err := collector.CollectIpdBedDepartment(db)
	if err == nil && len(bedDepRecords) > 0 {
		bedDepResult, _ := sender.SendChunks(bedDepRecords, "/api/ipd_bed_dep", nil, "BEDDEP")
		summary.BedDep = bedDepResult
		if bedDepResult.TotalFailed > 0 {
			AddLog("ERROR", "[หมวดที่ 2: รายนาที] ส่งข้อมูลประเภทเตียงแยกแผนกล้มเหลว: "+strings.Join(bedDepResult.Errors, "; "))
		} else {
			AddLog("INFO", fmt.Sprintf("[หมวดที่ 2: รายนาที] ส่งข้อมูลประเภทเตียงแยกแผนก: %d แผนกสำเร็จ", bedDepResult.TotalSent))
		}
	} else if err != nil {
		summary.BedDep.Errors = append(summary.BedDep.Errors, err.Error())
		AddLog("ERROR", "[หมวดที่ 2: รายนาที] ดึงข้อมูลสถานะเตียงล้มเหลว: "+err.Error())
	}

	// หากรอบรายชั่วโมงเพิ่งส่ง OPD และระยะเวลารอคอยวันนี้เสร็จไปไม่เกิน 2 นาที ข้ามเพื่อไม่ให้ยิงซ้ำซ้อน
	if time.Since(lastHourlySyncAt) >= 2*time.Minute {
		// ข้อมูลของวันนี้ (Real-time)
		today := time.Now().Format("2006-01-02")
		opdRecords, err := collector.CollectOPD(db, today, today)
		if err != nil {
			summary.OPD.Errors = append(summary.OPD.Errors, err.Error())
			AddLog("ERROR", "[หมวดที่ 2: รายนาที] Query OPD วันนี้ล้มเหลว: "+err.Error())
		} else if len(opdRecords) > 0 {
			opdResult, _ := sender.SendChunks(opdRecords, "/api/opd", func(r collector.OpdRecord) string { return r.Vstdate }, "OPD")
			summary.OPD = opdResult
			if opdResult.TotalFailed > 0 {
				AddLog("ERROR", "[หมวดที่ 2: รายนาที] ส่ง OPD วันนี้ล้มเหลว: "+strings.Join(opdResult.Errors, "; "))
			}
		}
		summary.Waiting = syncWaitingTime(db, today, today)
	}

	summary.DurationMs = time.Since(startTime).Milliseconds()
	if errMsg := collectSummaryError(summary); errMsg != "" {
		summary.Success = false
		summary.Message = errMsg
	}
	lastSyncSummary = summary
	go SendHeartbeat(summary)

	return summary, nil
}

// syncWaitingTime ดึงและส่งระยะเวลารอคอย OPD/ER ของช่วงวันที่ที่กำหนด
func syncWaitingTime(db *sql.DB, startDate, endDate string) sender.BatchResult {
	version := config.Get().Hospital.HosxpVersion
	if version == "" {
		AddLog("WARNING", "ข้ามระยะเวลารอคอย: ยังไม่ได้ระบุรุ่น HOSxP ของ รพ. ที่เซิร์ฟเวอร์กลาง")
		return sender.BatchResult{}
	}

	// จับเวลา query เพื่อดูภาระฐานข้อมูลของแต่ละ รพ. จาก log
	queryStart := time.Now()
	records, err := collector.CollectWaitingTime(db, version, startDate, endDate)
	querySeconds := time.Since(queryStart).Seconds()
	if err != nil {
		AddLog("ERROR", fmt.Sprintf("เกิดข้อผิดพลาดในการ Query ระยะเวลารอคอย (%s ถึง %s): %s", startDate, endDate, err.Error()))
		return sender.BatchResult{Errors: []string{err.Error()}}
	}

	// หนึ่ง record คือหนึ่งวันพร้อมรายชั่วโมง ส่งทีละ 7 วันเพื่อไม่ให้เซิร์ฟเวอร์ตอบไม่ทัน
	result := sender.SendChunksOf(records, 7, "/api/opd_waiting_time", func(r collector.WaitingRecord) string { return r.Vstdate }, "WAITING")
	if result.TotalFailed > 0 {
		AddLog("ERROR", "ส่งระยะเวลารอคอยล้มเหลว: "+strings.Join(result.Errors, "; "))
	} else {
		AddLog("INFO", fmt.Sprintf("ส่งระยะเวลารอคอย (%s %s ถึง %s): %d วัน สำเร็จ (query %.2f วินาที)", strings.ToUpper(version), startDate, endDate, result.TotalSent, querySeconds))
	}
	return result
}

// SendHeartbeat sends live status to central AOPOD server.
func SendHeartbeat(lastSummary *sender.SyncSummary) {
	cfg := config.Get()
	if cfg.Hospital.ServerURL == "" || cfg.Hospital.Token == "" {
		return
	}

	url := fmt.Sprintf("%s/api/agent/heartbeat", stringsTrimRight(cfg.Hospital.ServerURL, "/"))

	dbStatus := "connected"
	if _, err := database.GetDB(); err != nil {
		dbStatus = "disconnected: " + err.Error()
	}

	allLogs := GetRecentLogs()
	lastError := heartbeatError(lastSummary, allLogs)

	recentLogsSlice := allLogs
	if len(recentLogsSlice) > 20 {
		recentLogsSlice = recentLogsSlice[len(recentLogsSlice)-20:]
	}

	hostname, _ := os.Hostname()
	port := cfg.Web.Port
	if port == 0 {
		port = 8989
	}

	payload := map[string]interface{}{
		"hospcode":      cfg.Hospital.Code,
		"version":       config.AppVersion,
		"port":          port,
		"status":        "running",
		"db_status":     dbStatus,
		"hostname":      hostname,
		"last_sync_opd": time.Now().Format("2006-01-02 15:04:05"),
		"last_sync_ipd": time.Now().Format("2006-01-02 15:04:05"),
		"last_sync_bed": time.Now().Format("2006-01-02 15:04:05"),
		"last_error":    lastError,
		"recent_logs":   recentLogsSlice,
	}

	jsonData, _ := json.Marshal(payload)
	req, err := http.NewRequest("POST", url, bytes.NewBuffer(jsonData))
	if err != nil {
		return
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Authorization", "Bearer "+cfg.Hospital.Token)

	resp, err := controlHTTPClient.Do(req)
	if err == nil {
		resp.Body.Close()
	}
}

// PollRemoteTasks polls AOPOD server for any remote sync or update commands.
func PollRemoteTasks() {
	cfg := config.Get()
	if cfg.Hospital.ServerURL == "" || cfg.Hospital.Token == "" {
		return
	}

	url := fmt.Sprintf("%s/api/agent/config", stringsTrimRight(cfg.Hospital.ServerURL, "/"))

	req, err := http.NewRequest("GET", url, nil)
	if err != nil {
		return
	}
	req.Header.Set("Authorization", "Bearer "+cfg.Hospital.Token)

	resp, err := controlHTTPClient.Do(req)
	if err != nil {
		return
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return
	}

	var result struct {
		Queries        map[string]string `json:"queries"`
		QueriesVersion string            `json:"queries_version"`
		Settings       struct {
			Schedule           *RemoteSchedule `json:"schedule"`
			ProvinceHospcodes  []string        `json:"province_hospcodes"`
			LatestAgentVersion string          `json:"latest_agent_version"`
			HosxpVersion       *string         `json:"hosxp_version"`
			AgentDownloadURL   string          `json:"agent_download_url"`
		} `json:"settings"`
		PendingTask    *struct {
			TaskID       string               `json:"task_id"`
			Action       string               `json:"action"`
			StartDate    string               `json:"start_date"`
			EndDate      string               `json:"end_date"`
			Modules      []string             `json:"modules"`
			ModuleRanges map[string]DateRange `json:"module_ranges"`
			DownloadURL  string               `json:"download_url"`
			Version      string               `json:"version"`
		} `json:"pending_task"`
	}

	if err := json.NewDecoder(resp.Body).Decode(&result); err == nil {
		// Update province hospcodes if provided
		if len(result.Settings.ProvinceHospcodes) > 0 {
			collector.SetProvinceHospcodes(result.Settings.ProvinceHospcodes)
		}

		// รุ่น HOSxP ที่ตั้งไว้ส่วนกลาง (ต้องอัปเดตก่อนทำ pending task)
		if v := result.Settings.HosxpVersion; v != nil && *v != config.Get().Hospital.HosxpVersion {
			updated := *config.Get()
			updated.Hospital.HosxpVersion = *v
			if err := config.Update(&updated); err != nil {
				AddLog("ERROR", "บันทึกรุ่น HOSxP ลง config.yaml ล้มเหลว: "+err.Error())
			} else {
				AddLog("INFO", fmt.Sprintf("ได้รับรุ่น HOSxP จากส่วนกลาง: %q", *v))
			}
		}

		// Apply dynamic remote schedule if provided from central server
		if result.Settings.Schedule != nil {
			ApplyRemoteSchedule(result.Settings.Schedule)
		}

		// Hot-reload dynamic queries if new version received
		if len(result.Queries) > 0 && result.QueriesVersion != "" {
			if collector.UpdateRemoteQueries(result.Queries, result.QueriesVersion) {
				AddLog("INFO", fmt.Sprintf("อัปเดตคำสั่ง SQL ส่วนกลางสำเร็จ (Hot-Reload เวอร์ชัน %s)", result.QueriesVersion))
			}
		}

		// Auto-Check newer agent binary version (Pull update)
		if result.Settings.LatestAgentVersion != "" && !updater.IsUpdating() {
			if updater.IsNewerVersion(result.Settings.LatestAgentVersion, config.AppVersion) {
				AddLog("INFO", fmt.Sprintf("[Auto-Update] 🚀 ตรวจพบ Agent เวอร์ชั่นใหม่ v%s (ปัจจุบัน v%s) กำลังดาวน์โหลดและอัปเดตอัตโนมัติ...", result.Settings.LatestAgentVersion, config.AppVersion))
				downloadURL := result.Settings.AgentDownloadURL
				go func() {
					_ = updater.PerformSelfUpdate(downloadURL, result.Settings.LatestAgentVersion, "auto_version_check")
				}()
			}
		}

		if result.PendingTask != nil {
			task := result.PendingTask

			switch task.Action {
			case "update_client":
				if !updater.IsUpdating() {
					go func() {
						_ = updater.PerformSelfUpdate(task.DownloadURL, task.Version, task.TaskID)
					}()
				}

			case "sync_range":
				fallthrough
			default:
				modDesc := "ทุกหมวด"
				if len(task.Modules) > 0 {
					modDesc = strings.Join(task.Modules, ", ")
				}
				AddLog("INFO", fmt.Sprintf("ได้รับคำสั่งรีโมทจากส่วนกลาง: Task %s (%s ถึง %s) [หมวด: %s]...", task.TaskID, task.StartDate, task.EndDate, modDesc))
				go func() {
					_, _ = PerformSyncSelectiveWithRanges(task.StartDate, task.EndDate, task.Modules, task.ModuleRanges)
					// Acknowledge task completion
					ackURL := fmt.Sprintf("%s/api/agent/task/complete", stringsTrimRight(cfg.Hospital.ServerURL, "/"))
					ackData, _ := json.Marshal(map[string]string{"task_id": task.TaskID, "hospcode": cfg.Hospital.Code})
					ackReq, _ := http.NewRequest("POST", ackURL, bytes.NewBuffer(ackData))
					ackReq.Header.Set("Content-Type", "application/json")
					ackReq.Header.Set("Authorization", "Bearer "+cfg.Hospital.Token)
					if ackResp, err := controlHTTPClient.Do(ackReq); err == nil {
						ackResp.Body.Close()
					}
				}()
			}
		}
	}
}

func stringsTrimRight(s, cutset string) string {
	for len(s) > 0 && s[len(s)-1] == cutset[0] {
		s = s[:len(s)-1]
	}
	return s
}
