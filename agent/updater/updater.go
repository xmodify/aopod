package updater

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"aopod-agent/config"
	"aopod-agent/sender"
	"aopod-agent/singleinstance"
)

// RestartEnv marks a process started by the self-updater.
const RestartEnv = "AOPOD_AGENT_RESTART"

const detachedProcess = 0x00000008

var (
	LogFunc     func(level, msg string)
	isUpdating  bool
	updateMutex sync.Mutex
)

func logMsg(level, msg string) {
	if LogFunc != nil {
		LogFunc(level, msg)
	}
}

// IsUpdating returns whether a self-update is currently in progress.
func IsUpdating() bool {
	updateMutex.Lock()
	defer updateMutex.Unlock()
	return isUpdating
}

// IsNewerVersion returns true if remote version is strictly greater than local version.
// Supports versions like "1.0.2" vs "1.0.1", "v1.1.0" vs "1.0.9", etc.
func IsNewerVersion(remote, local string) bool {
	remote = strings.TrimPrefix(strings.TrimSpace(remote), "v")
	local = strings.TrimPrefix(strings.TrimSpace(local), "v")
	if remote == "" || local == "" || remote == local {
		return false
	}

	rParts := strings.Split(remote, ".")
	lParts := strings.Split(local, ".")
	maxLen := len(rParts)
	if len(lParts) > maxLen {
		maxLen = len(lParts)
	}

	for i := 0; i < maxLen; i++ {
		rNum := 0
		if i < len(rParts) {
			rNum, _ = strconv.Atoi(rParts[i])
		}
		lNum := 0
		if i < len(lParts) {
			lNum, _ = strconv.Atoi(lParts[i])
		}
		if rNum > lNum {
			return true
		}
		if rNum < lNum {
			return false
		}
	}
	return false
}

// CleanOldBinary removes any leftover .old binary from a previous update.
func CleanOldBinary() {
	exePath, err := os.Executable()
	if err != nil {
		return
	}
	exePath, _ = filepath.EvalSymlinks(exePath)
	oldExe := exePath + ".old"
	if _, err := os.Stat(oldExe); err == nil {
		_ = os.Remove(oldExe)
	}
}

// PerformSelfUpdate downloads the new binary from server, swaps files, and restarts the agent.
func PerformSelfUpdate(downloadURL, targetVersion, taskID string) error {
	updateMutex.Lock()
	if isUpdating {
		updateMutex.Unlock()
		return fmt.Errorf("update already in progress")
	}
	isUpdating = true
	updateMutex.Unlock()
	defer func() {
		updateMutex.Lock()
		isUpdating = false
		updateMutex.Unlock()
	}()
	cfg := config.Get()
	if targetVersion == "" {
		targetVersion = "latest"
	}

	logMsg("INFO", fmt.Sprintf("[Auto-Update] 🚀 ได้รับคำสั่งอัปเดตโปรแกรมเป็นเวอร์ชั่น %s (Task: %s)", targetVersion, taskID))

	if downloadURL == "" {
		if cfg.Hospital.ServerURL != "" {
			downloadURL = fmt.Sprintf("%s/api/agent/download-latest", strings.TrimRight(cfg.Hospital.ServerURL, "/"))
		} else {
			logMsg("ERROR", "[Auto-Update] ❌ ไม่พบ URL สำหรับดาวน์โหลดไฟล์อัปเดต")
			return fmt.Errorf("download URL is empty")
		}
	}

	logMsg("INFO", fmt.Sprintf("[Auto-Update] ⏳ กำลังดาวน์โหลดไฟล์ติดตั้งใหม่จาก %s ...", downloadURL))

	// 1. Download to temporary file
	tempDir := os.TempDir()
	tempExe := filepath.Join(tempDir, fmt.Sprintf("AOPOD-Agent-update-%d.exe", time.Now().Unix()))

	client := &http.Client{
		Timeout:   90 * time.Second,
		Transport: sender.SharedTransport(),
	}

	req, err := http.NewRequest("GET", downloadURL, nil)
	if err != nil {
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ สร้างคำขอดาวน์โหลดล้มเหลว: %v", err))
		return fmt.Errorf("create request failed: %w", err)
	}
	// Only attach Bearer token when downloading from the configured AOPOD Server origin
	if cfg.Hospital.Token != "" && sameOrigin(downloadURL, cfg.Hospital.ServerURL) {
		req.Header.Set("Authorization", "Bearer "+cfg.Hospital.Token)
	}

	resp, err := client.Do(req)
	if err != nil {
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ ไม่สามารถเชื่อมต่อเพื่อดาวน์โหลดได้: %v", err))
		return fmt.Errorf("download request failed: %w", err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ เซิร์ฟเวอร์ตอบกลับรหัส HTTP %d", resp.StatusCode))
		return fmt.Errorf("download failed with HTTP status %d", resp.StatusCode)
	}

	out, err := os.Create(tempExe)
	if err != nil {
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ ไม่สามารถสร้างไฟล์ชั่วคราวได้: %v", err))
		return fmt.Errorf("create temp file failed: %w", err)
	}

	written, err := io.Copy(out, resp.Body)
	_ = out.Close()
	if err != nil {
		_ = os.Remove(tempExe)
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ บันทึกไฟล์ดาวน์โหลดล้มเหลว: %v", err))
		return fmt.Errorf("save download file failed: %w", err)
	}

	// Verify SHA-256 checksum if provided by server header (X-AOPOD-SHA256)
	expectedSha := strings.ToLower(strings.TrimSpace(resp.Header.Get("X-AOPOD-SHA256")))
	if expectedSha != "" {
		if actualSha, hashErr := fileSHA256(tempExe); hashErr != nil || actualSha != expectedSha {
			_ = os.Remove(tempExe)
			logMsg("ERROR", "[Auto-Update] ❌ ค่า SHA-256 ของไฟล์ไม่ตรงกับเซิร์ฟเวอร์ ยกเลิกการอัปเดต")
			return fmt.Errorf("SHA-256 checksum mismatch, update aborted")
		}
		logMsg("INFO", "[Auto-Update] ✅ ตรวจสอบ SHA-256 Checksum ถูกต้อง")
	}

	if written < 1000000 { // Must be at least 1MB
		_ = os.Remove(tempExe)
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ ขนาดไฟล์ที่ดาวน์โหลดเล็กเกินไป (%d bytes) ยกเลิกการอัปเดต", written))
		return fmt.Errorf("downloaded file too small (%d bytes), update aborted", written)
	}

	// Verify Windows PE header 'MZ'
	fCheck, err := os.Open(tempExe)
	if err == nil {
		magic := make([]byte, 2)
		_, _ = fCheck.Read(magic)
		fCheck.Close()
		if string(magic) != "MZ" {
			_ = os.Remove(tempExe)
			logMsg("ERROR", "[Auto-Update] ❌ ไฟล์ที่ดาวน์โหลดไม่ใช่ไฟล์รันบน Windows (ไม่มี MZ header)")
			return fmt.Errorf("downloaded file is not a valid Windows executable")
		}
	}

	logMsg("SUCCESS", fmt.Sprintf("[Auto-Update] 📥 ดาวน์โหลดไฟล์สำเร็จ (%0.2f MB) กำลังสลับไฟล์โปรแกรม...", float64(written)/(1024*1024)))

	// 2. Acknowledge task completion before swapping and restarting
	if taskID != "" && cfg.Hospital.ServerURL != "" && cfg.Hospital.Token != "" {
		ackURL := fmt.Sprintf("%s/api/agent/task/complete", strings.TrimRight(cfg.Hospital.ServerURL, "/"))
		ackBytes, _ := json.Marshal(map[string]string{
			"task_id":  taskID,
			"hospcode": cfg.Hospital.Code,
		})
		ackReq, _ := http.NewRequest("POST", ackURL, strings.NewReader(string(ackBytes)))
		ackReq.Header.Set("Content-Type", "application/json")
		ackReq.Header.Set("Authorization", "Bearer "+cfg.Hospital.Token)
		if ackResp, err := client.Do(ackReq); err == nil {
			ackResp.Body.Close()
		}
	}

	// 3. Swap running executable on Windows
	currentExe, err := os.Executable()
	if err != nil {
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ ไม่สามารถระบุตำแหน่งไฟล์โปรแกรมเดิมได้: %v", err))
		return fmt.Errorf("cannot get current executable path: %w", err)
	}
	currentExe, _ = filepath.EvalSymlinks(currentExe)

	oldExe := currentExe + ".old"
	_ = os.Remove(oldExe)

	if err := os.Rename(currentExe, oldExe); err != nil {
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ เปลี่ยนชื่อไฟล์เดิมเป็น .old ล้มเหลว: %v", err))
		return fmt.Errorf("failed to rename current exe to .old: %w", err)
	}

	// Read downloaded binary data
	inData, err := os.ReadFile(tempExe)
	if err != nil {
		_ = os.Rename(oldExe, currentExe) // Rollback
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ อ่านไฟล์ดาวน์โหลดล้มเหลว: %v", err))
		return fmt.Errorf("failed to read downloaded exe: %w", err)
	}

	if err := os.WriteFile(currentExe, inData, 0755); err != nil {
		_ = os.Rename(oldExe, currentExe) // Rollback
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ วางไฟล์ใหม่ทับล้มเหลว: %v", err))
		return fmt.Errorf("failed to write new exe into place: %w", err)
	}
	_ = os.Remove(tempExe)

	logMsg("SUCCESS", "[Auto-Update] ✅ สลับไฟล์โปรแกรมสำเร็จ กำลังเริ่มต้นการทำงานของ AOPOD-Agent เวอร์ชั่นใหม่...")

	// 4. Release mutex before exiting
	singleinstance.Release()

	// 5. Launch the new binary directly (no cmd.exe, so no console window can appear).
	// The env var makes it wait until this process has exited and freed the web port.
	cmd := exec.Command(currentExe, "--autostart")
	cmd.Env = append(os.Environ(), RestartEnv+"=1")
	cmd.SysProcAttr = &syscall.SysProcAttr{CreationFlags: detachedProcess | syscall.CREATE_NEW_PROCESS_GROUP}
	if err := cmd.Start(); err != nil {
		logMsg("ERROR", fmt.Sprintf("[Auto-Update] ❌ เริ่มโปรแกรมเวอร์ชั่นใหม่ไม่สำเร็จ กรุณาเปิดโปรแกรมใหม่: %v", err))
		return fmt.Errorf("failed to start new exe: %w", err)
	}

	// 6. Cleanly terminate old process immediately
	os.Exit(0)

	return nil
}

func fileSHA256(path string) (string, error) {
	f, err := os.Open(path)
	if err != nil {
		return "", err
	}
	defer f.Close()
	h := sha256.New()
	if _, err := io.Copy(h, f); err != nil {
		return "", err
	}
	return hex.EncodeToString(h.Sum(nil)), nil
}

func sameOrigin(targetURL, baseURL string) bool {
	if targetURL == "" || baseURL == "" {
		return false
	}
	u1, err1 := url.Parse(targetURL)
	u2, err2 := url.Parse(baseURL)
	if err1 != nil || err2 != nil {
		return false
	}
	return strings.EqualFold(u1.Scheme, u2.Scheme) && strings.EqualFold(u1.Host, u2.Host)
}
