package sender

import (
	"bytes"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"runtime"
	"sort"
	"strings"
	"time"

	"aopod-agent/config"
)

type BatchResult struct {
	TotalSent   int      `json:"total_sent"`
	TotalFailed int      `json:"total_failed"`
	Batches     int      `json:"batches"`
	Errors      []string `json:"errors"`
}

type SyncSummary struct {
	Success    bool        `json:"success"`
	StartTime  time.Time   `json:"start_time"`
	DurationMs int64       `json:"duration_ms"`
	OPD        BatchResult `json:"opd"`
	IPD        BatchResult `json:"ipd"`
	Refer      BatchResult `json:"refer"`
	Operation  BatchResult `json:"operation"`
	Bed        BatchResult `json:"bed"`
	BedDep     BatchResult `json:"bed_dep"`
	OpohOPD       BatchResult `json:"opoh_opd"`
	OpohIPD       BatchResult `json:"opoh_ipd"`
	OpohOperation BatchResult `json:"opoh_operation"`
	Waiting       BatchResult `json:"waiting"`
	Master        BatchResult `json:"master"`
	Message    string      `json:"message"`
}

// GetOptimalThreads returns automatic worker threads count based on CPU cores.
func GetOptimalThreads() int {
	cores := runtime.NumCPU()
	if cores <= 2 {
		return 2
	}
	if cores <= 4 {
		return 3
	}
	return 4 // Capped at 4 to protect hospital MySQL DB from connection exhaustion
}

// GetOptimalChunkSize returns optimal batch size based on machine hardware spec.
func GetOptimalChunkSize() int {
	cores := runtime.NumCPU()
	if cores <= 2 {
		return 150
	}
	return 250
}

// SendChunks sends any slice of records in batches of chunkSize to target URL.
func SendChunks[T any](records []T, endpoint string, dateGetter func(item T) string, prefix string) (BatchResult, error) {
	return SendWrappedChunks(records, "records", endpoint, dateGetter, prefix)
}

// SendChunksOf sends records in batches of a fixed size, for endpoints whose records are large.
func SendChunksOf[T any](records []T, size int, endpoint string, dateGetter func(item T) string, prefix string) BatchResult {
	total := BatchResult{Errors: []string{}}
	for i := 0; i < len(records); i += size {
		end := i + size
		if end > len(records) {
			end = len(records)
		}
		r, err := SendChunks(records[i:end], endpoint, dateGetter, prefix)
		if err != nil {
			total.TotalFailed += end - i
			total.Errors = append(total.Errors, err.Error())
			continue
		}
		total.TotalSent += r.TotalSent
		total.TotalFailed += r.TotalFailed
		total.Batches += r.Batches
		total.Errors = append(total.Errors, r.Errors...)
	}
	return total
}

// SendWrappedChunks sends any slice of records wrapped under payloadKey in batches of chunkSize to target URL.
func SendWrappedChunks[T any](records []T, payloadKey, endpoint string, dateGetter func(item T) string, prefix string) (BatchResult, error) {
	cfg := config.Get()
	serverURL := stringsTrimRight(cfg.Hospital.ServerURL, "/")
	fullURL := fmt.Sprintf("%s%s", serverURL, endpoint)
	token := cfg.Hospital.Token
	hospcode := cfg.Hospital.Code
	chunkSize := cfg.Schedule.ChunkSize
	if chunkSize <= 0 {
		chunkSize = GetOptimalChunkSize()
	}

	result := BatchResult{
		Errors: []string{},
	}

	if len(records) == 0 {
		return result, nil
	}

	// Split into chunks
	for i := 0; i < len(records); i += chunkSize {
		end := i + chunkSize
		if end > len(records) {
			end = len(records)
		}
		chunk := records[i:end]
		result.Batches++

		// Calculate Idempotency-Key
		var dates []string
		if dateGetter != nil {
			for _, item := range chunk {
				if d := dateGetter(item); d != "" {
					dates = append(dates, d)
				}
			}
			sort.Strings(dates)
		}
		keySource := fmt.Sprintf("%s|%s|%s|%d", hospcode, prefix, stringsJoin(dates, ","), i)
		hash := sha256.Sum256([]byte(keySource))
		idempotencyKey := hex.EncodeToString(hash[:])

		payload := map[string]interface{}{
			payloadKey: chunk,
		}

		err := postWithRetry(fullURL, token, idempotencyKey, payload, 4)
		if err != nil {
			result.TotalFailed += len(chunk)
			result.Errors = append(result.Errors, fmt.Sprintf("Batch %d error: %v", result.Batches, err))
		} else {
			result.TotalSent += len(chunk)
		}
	}

	return result, nil
}

// SendMasterItems ส่งรายการข้อมูลพื้นฐาน (Master Data) ไปยัง endpoint (/api/master/*)
// ถ้ารายการไม่เกิน 3,000 แถวจะส่งในคำขอเดียวพร้อม full_sync=true เพื่อให้เซิร์ฟเวอร์อัปเดตรายการที่ปิดใช้งานเป็น is_active='N' ได้แม่นยำ
func SendMasterItems[T any](items []T, endpoint string, prefix string) (BatchResult, error) {
	cfg := config.Get()
	serverURL := stringsTrimRight(cfg.Hospital.ServerURL, "/")
	fullURL := fmt.Sprintf("%s%s", serverURL, endpoint)
	token := cfg.Hospital.Token
	hospcode := cfg.Hospital.Code

	result := BatchResult{Errors: []string{}}
	if len(items) == 0 {
		return result, nil
	}

	const maxSingleBatch = 3000
	if len(items) <= maxSingleBatch {
		result.Batches = 1
		keySource := fmt.Sprintf("%s|%s|full|%d", hospcode, prefix, time.Now().Unix()/60)
		hash := sha256.Sum256([]byte(keySource))
		payload := map[string]interface{}{
			"items":     items,
			"full_sync": true,
		}
		if err := postWithRetry(fullURL, token, hex.EncodeToString(hash[:]), payload, 4); err != nil {
			result.TotalFailed = len(items)
			result.Errors = append(result.Errors, err.Error())
			return result, err
		}
		result.TotalSent = len(items)
		return result, nil
	}

	// กรณีมีมากกว่า 3,000 รายการ แบ่งส่งทีละ 1,000 รายการโดยไม่ปิดการใช้งานรายการใน batch อื่น
	const chunkSize = 1000
	for i := 0; i < len(items); i += chunkSize {
		end := i + chunkSize
		if end > len(items) {
			end = len(items)
		}
		chunk := items[i:end]
		result.Batches++
		keySource := fmt.Sprintf("%s|%s|chunk|%d|%d", hospcode, prefix, i, time.Now().Unix()/60)
		hash := sha256.Sum256([]byte(keySource))
		payload := map[string]interface{}{
			"items":     chunk,
			"full_sync": false,
		}
		if err := postWithRetry(fullURL, token, hex.EncodeToString(hash[:]), payload, 4); err != nil {
			result.TotalFailed += len(chunk)
			result.Errors = append(result.Errors, fmt.Sprintf("Batch %d error: %v", result.Batches, err))
		} else {
			result.TotalSent += len(chunk)
		}
	}
	return result, nil
}

var defaultDialer = &net.Dialer{
	Timeout:   20 * time.Second,
	KeepAlive: 30 * time.Second,
}

// sharedTransport ใช้ connection pool ร่วมกันทั้งโปรแกรมเพื่อลดการเปิด TCP/TLS ใหม่ทุกคำขอ
// และชี้โดเมน aopod.moph.go.th ไปยัง IP เซิร์ฟเวอร์จริงโดยยังคงตรวจ SSL Cert/SNI ตามชื่อโดเมนเดิม
var sharedTransport = &http.Transport{
	Proxy: http.ProxyFromEnvironment,
	DialContext: func(ctx context.Context, network, addr string) (net.Conn, error) {
		host, port, err := net.SplitHostPort(addr)
		if err == nil && strings.EqualFold(host, config.DefaultOriginHost) {
			addr = net.JoinHostPort(config.DefaultOriginIP, port)
		}
		return defaultDialer.DialContext(ctx, network, addr)
	},
	MaxIdleConns:          10,
	MaxIdleConnsPerHost:   4,
	IdleConnTimeout:       90 * time.Second,
	TLSHandshakeTimeout:   15 * time.Second,
	ExpectContinueTimeout: 1 * time.Second,
}

var sharedHTTPClient = &http.Client{
	Timeout:   45 * time.Second,
	Transport: sharedTransport,
}

// SharedTransport คืน http.Transport ที่ใช้ร่วมกันสำหรับ client ที่มี timeout เฉพาะ (เช่น heartbeat/poll)
func SharedTransport() *http.Transport {
	return sharedTransport
}

// retryBackoff คืนเวลารอก่อนลองใหม่ (2s, 5s, 10s) เพื่อให้ผ่านช่วงเน็ต/เซิร์ฟเวอร์สะดุดสั้นๆ
func retryBackoff(attempt int) time.Duration {
	delays := []time.Duration{2 * time.Second, 5 * time.Second, 10 * time.Second}
	if attempt-1 < len(delays) {
		return delays[attempt-1]
	}
	return 10 * time.Second
}

func postWithRetry(url, token, idempotencyKey string, payload interface{}, maxRetries int) error {
	jsonData, err := json.Marshal(payload)
	if err != nil {
		return err
	}

	var lastErr error
	for attempt := 1; attempt <= maxRetries; attempt++ {
		req, err := http.NewRequest("POST", url, bytes.NewBuffer(jsonData))
		if err != nil {
			return err
		}

		req.Header.Set("Content-Type", "application/json")
		req.Header.Set("Accept", "application/json")
		req.Header.Set("Idempotency-Key", idempotencyKey)
		if token != "" {
			req.Header.Set("Authorization", "Bearer "+token)
		}

		resp, err := sharedHTTPClient.Do(req)
		if err != nil {
			lastErr = err
			if attempt < maxRetries {
				time.Sleep(retryBackoff(attempt))
			}
			continue
		}

		body, _ := io.ReadAll(resp.Body)
		resp.Body.Close()

		if resp.StatusCode == http.StatusOK || resp.StatusCode == http.StatusMultiStatus || resp.StatusCode == http.StatusCreated {
			return nil
		}

		lastErr = fmt.Errorf("HTTP %d: %s", resp.StatusCode, string(body))
		if resp.StatusCode == 401 || resp.StatusCode == 403 || resp.StatusCode == 422 {
			// Do not retry authorization or validation errors
			return lastErr
		}

		if attempt < maxRetries {
			time.Sleep(retryBackoff(attempt))
		}
	}

	return lastErr
}

// TestApiConnection tests connection and Token validity with server.
func TestApiConnection(serverURL, token, hospcode string) (map[string]interface{}, error) {
	cleanURL := stringsTrimRight(serverURL, "/") + "/api/agent/verify"

	client := &http.Client{
		Timeout:   10 * time.Second,
		Transport: sharedTransport,
	}

	payload := map[string]interface{}{
		"hospcode": hospcode,
	}
	jsonData, _ := json.Marshal(payload)

	req, err := http.NewRequest("POST", cleanURL, bytes.NewBuffer(jsonData))
	if err != nil {
		return nil, err
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Accept", "application/json")
	if token != "" {
		req.Header.Set("Authorization", "Bearer "+token)
	}

	start := time.Now()
	resp, err := client.Do(req)
	if err != nil {
		return nil, err
	}
	defer resp.Body.Close()
	latency := time.Since(start).Milliseconds()

	body, _ := io.ReadAll(resp.Body)

	var resData map[string]interface{}
	_ = json.Unmarshal(body, &resData)

	if resp.StatusCode == http.StatusOK {
		msg := "เชื่อมต่อเซิร์ฟเวอร์ AOPOD และยืนยัน Token สำเร็จ"
		if serverMsg, ok := resData["message"].(string); ok && serverMsg != "" {
			msg = serverMsg
		}
		return map[string]interface{}{
			"status":     "success",
			"latency_ms": latency,
			"http_code":  resp.StatusCode,
			"message":    msg,
			"data":       resData,
		}, nil
	}

	if resp.StatusCode == 403 {
		if serverMsg, ok := resData["message"].(string); ok && serverMsg != "" {
			return map[string]interface{}{
				"status":     "mismatch",
				"latency_ms": latency,
				"http_code":  resp.StatusCode,
				"message":    serverMsg,
				"data":       resData,
			}, nil
		}

		cfMitigated := strings.ToLower(resp.Header.Get("Cf-Mitigated"))
		serverHdr := strings.ToLower(resp.Header.Get("Server"))
		cfRay := resp.Header.Get("CF-RAY")
		if cfMitigated == "challenge" || strings.Contains(serverHdr, "cloudflare") || cfRay != "" {
			msg := "ถูก Cloudflare/WAF บล็อกหรือ Challenge (HTTP 403)"
			if cfRay != "" {
				msg += fmt.Sprintf(" [CF-RAY: %s]", cfRay)
			}
			return map[string]interface{}{
				"status":     "blocked",
				"latency_ms": latency,
				"http_code":  resp.StatusCode,
				"message":    msg,
			}, nil
		}

		snippet := strings.TrimSpace(string(body))
		if len(snippet) > 160 {
			snippet = snippet[:160] + "..."
		}
		msg := "เซิร์ฟเวอร์ปฏิเสธคำขอ (HTTP 403 Forbidden)"
		if snippet != "" {
			msg += ": " + snippet
		}
		return map[string]interface{}{
			"status":     "forbidden",
			"latency_ms": latency,
			"http_code":  resp.StatusCode,
			"message":    msg,
		}, nil
	}

	if resp.StatusCode == 401 {
		return map[string]interface{}{
			"status":     "unauthorized",
			"latency_ms": latency,
			"http_code":  resp.StatusCode,
			"message":    "เชื่อมต่อเซิร์ฟเวอร์ได้ แต่ Token ไม่ถูกต้องหรือหมดอายุ (401 Unauthorized)",
		}, nil
	}

	return map[string]interface{}{
		"status":     "error",
		"latency_ms": latency,
		"http_code":  resp.StatusCode,
		"message":    fmt.Sprintf("เซิร์ฟเวอร์ตอบกลับรหัส %d: %s", resp.StatusCode, string(body)),
	}, nil
}

func stringsTrimRight(s, cutset string) string {
	for len(s) > 0 && s[len(s)-1] == cutset[0] {
		s = s[:len(s)-1]
	}
	return s
}

func stringsJoin(elems []string, sep string) string {
	if len(elems) == 0 {
		return ""
	}
	res := elems[0]
	for _, e := range elems[1:] {
		res += sep + e
	}
	return res
}
