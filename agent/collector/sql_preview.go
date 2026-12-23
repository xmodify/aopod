package collector

import (
	"context"
	"database/sql"
	"fmt"
	"regexp"
	"strings"
	"time"
)

const (
	defaultSqlPreviewMaxRows = 500
	maxSqlPreviewMaxRows     = 2000
	defaultSqlPreviewTimeout = 30
	maxSqlPreviewTimeout     = 60
	maxSqlPreviewLength      = 200000
)

// SqlPreviewParams พารามิเตอร์ของงาน Zero-Port "sql_preview" (รันคำสั่ง SQL แบบอ่านอย่างเดียว)
type SqlPreviewParams struct {
	Query      string `json:"query"`
	MaxRows    int    `json:"max_rows"`
	TimeoutSec int    `json:"timeout_sec"`
}

// SqlPreviewResult ผลลัพธ์รูปแบบตารางสำหรับแสดงในหน้าเว็บสไตล์ Navicat
type SqlPreviewResult struct {
	Columns   []string        `json:"columns"`
	Rows      [][]interface{} `json:"rows"`
	RowCount  int             `json:"row_count"`
	Truncated bool            `json:"truncated"`
	ElapsedMs int64           `json:"elapsed_ms"`
	MaxRows   int             `json:"max_rows"`
}

var (
	reAllowedStart = regexp.MustCompile(`^(SELECT|SHOW|WITH|EXPLAIN|DESCRIBE|DESC)\b`)
	reForbiddenCmd = regexp.MustCompile(`\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|RENAME|GRANT|REVOKE|LOCK|UNLOCK|CALL|EXECUTE|PREPARE|DEALLOCATE|SET|OUTFILE|DUMPFILE|LOAD_FILE|SHUTDOWN|FLUSH|KILL|SLEEP|BENCHMARK|HANDLER|GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS|IS_FREE_LOCK|IS_USED_LOCK|WAIT_FOR_EXECUTED_GTID_SET|MASTER_POS_WAIT)\b`)
	reReplaceInto  = regexp.MustCompile(`\bREPLACE\s+(LOW_PRIORITY\s+|DELAYED\s+)?INTO\b`)
	reLoadData     = regexp.MustCompile(`\bLOAD\s+(DATA|XML)\b`)
)

// stripSqlCommentsAndLiterals ลบคอมเมนต์และข้อความในเครื่องหมายคำพูดออก เพื่อใช้ตรวจสอบคำสั่งอันตรายอย่างแม่นยำ
func stripSqlCommentsAndLiterals(s string) string {
	var b strings.Builder
	b.Grow(len(s))
	n := len(s)
	i := 0
	for i < n {
		c := s[i]
		// Single-quoted string
		if c == '\'' {
			b.WriteByte(' ')
			i++
			for i < n {
				if s[i] == '\\' && i+1 < n {
					i += 2
					continue
				}
				if s[i] == '\'' {
					if i+1 < n && s[i+1] == '\'' {
						i += 2
						continue
					}
					i++
					break
				}
				i++
			}
			continue
		}
		// Double-quoted string
		if c == '"' {
			b.WriteByte(' ')
			i++
			for i < n {
				if s[i] == '\\' && i+1 < n {
					i += 2
					continue
				}
				if s[i] == '"' {
					if i+1 < n && s[i+1] == '"' {
						i += 2
						continue
					}
					i++
					break
				}
				i++
			}
			continue
		}
		// Line comment: --
		if c == '-' && i+1 < n && s[i+1] == '-' {
			b.WriteByte(' ')
			i += 2
			for i < n && s[i] != '\n' {
				i++
			}
			continue
		}
		// Line comment: #
		if c == '#' {
			b.WriteByte(' ')
			i++
			for i < n && s[i] != '\n' {
				i++
			}
			continue
		}
		// Block comment: /* ... */ (รวม MySQL conditional comment /*! ... */)
		if c == '/' && i+1 < n && s[i+1] == '*' {
			if i+2 < n && s[i+2] == '!' {
				// MySQL conditional comment อาจมีคำสั่งซ่อนอยู่ ให้ปฏิเสธโดยทิ้งเครื่องหมายไว้
				b.WriteString(" SHUTDOWN ")
				i += 3
				continue
			}
			b.WriteByte(' ')
			i += 2
			for i+1 < n && !(s[i] == '*' && s[i+1] == '/') {
				i++
			}
			if i+1 < n {
				i += 2
			}
			continue
		}
		b.WriteByte(c)
		i++
	}
	return b.String()
}

// ValidateReadOnlySql ตรวจสอบว่าคำสั่ง SQL เป็นแบบอ่านอย่างเดียวและเป็นคำสั่งเดียว
func ValidateReadOnlySql(raw string) (string, error) {
	q := strings.TrimSpace(raw)
	// Remove UTF-8 BOM if present
	q = strings.TrimPrefix(q, "\xef\xbb\xbf")
	q = strings.TrimSpace(q)
	if q == "" {
		return "", fmt.Errorf("กรุณาระบุคำสั่ง SQL")
	}
	if len(q) > maxSqlPreviewLength {
		return "", fmt.Errorf("คำสั่ง SQL ยาวเกินกำหนด (สูงสุด %d ตัวอักษร)", maxSqlPreviewLength)
	}

	// ตัด ; ตัวสุดท้ายออกหนึ่งตัว (กรณีคัดลอกจาก Navicat)
	if strings.HasSuffix(q, ";") {
		q = strings.TrimSpace(strings.TrimSuffix(q, ";"))
	}
	if q == "" {
		return "", fmt.Errorf("กรุณาระบุคำสั่ง SQL")
	}

	stripped := stripSqlCommentsAndLiterals(q)
	if strings.Contains(stripped, ";") {
		return "", fmt.Errorf("ไม่อนุญาตให้รันหลายคำสั่ง SQL พร้อมกัน (พบเครื่องหมาย ;)")
	}

	upper := strings.ToUpper(strings.TrimSpace(stripped))
	if !reAllowedStart.MatchString(upper) {
		return "", fmt.Errorf("อนุญาตเฉพาะคำสั่งอ่านข้อมูลเท่านั้น (SELECT, SHOW, WITH, EXPLAIN, DESCRIBE)")
	}
	if match := reForbiddenCmd.FindString(upper); match != "" {
		return "", fmt.Errorf("ไม่อนุญาตให้ใช้คำสั่ง %s (รองรับเฉพาะการอ่านข้อมูล)", match)
	}
	if reReplaceInto.MatchString(upper) {
		return "", fmt.Errorf("ไม่อนุญาตให้ใช้คำสั่ง REPLACE INTO")
	}
	if reLoadData.MatchString(upper) {
		return "", fmt.Errorf("ไม่อนุญาตให้ใช้คำสั่ง LOAD DATA")
	}
	return q, nil
}

// ExecuteSqlPreview รันคำสั่ง SQL แบบอ่านอย่างเดียวพร้อมจำกัดจำนวนแถวและเวลา
func ExecuteSqlPreview(db *sql.DB, params SqlPreviewParams) (*SqlPreviewResult, error) {
	cleanQuery, err := ValidateReadOnlySql(params.Query)
	if err != nil {
		return nil, err
	}

	maxRows := params.MaxRows
	if maxRows <= 0 {
		maxRows = defaultSqlPreviewMaxRows
	}
	if maxRows > maxSqlPreviewMaxRows {
		maxRows = maxSqlPreviewMaxRows
	}

	timeoutSec := params.TimeoutSec
	if timeoutSec <= 0 {
		timeoutSec = defaultSqlPreviewTimeout
	}
	if timeoutSec > maxSqlPreviewTimeout {
		timeoutSec = maxSqlPreviewTimeout
	}

	start := time.Now()
	ctx, cancel := context.WithTimeout(context.Background(), time.Duration(timeoutSec)*time.Second)
	defer cancel()

	rows, err := db.QueryContext(ctx, cleanQuery)
	if err != nil {
		if ctx.Err() == context.DeadlineExceeded {
			return nil, fmt.Errorf("คำสั่ง SQL ใช้เวลานานเกิน %d วินาที (Timeout) กรุณาลดช่วงวันที่หรือเพิ่มเงื่อนไข", timeoutSec)
		}
		return nil, fmt.Errorf("SQL Error: %w", err)
	}
	defer rows.Close()

	cols, err := rows.Columns()
	if err != nil {
		return nil, fmt.Errorf("ไม่สามารถอ่านชื่อคอลัมน์ได้: %w", err)
	}

	resultRows := make([][]interface{}, 0, 64)
	truncated := false
	rawVals := make([]interface{}, len(cols))
	scanPtrs := make([]interface{}, len(cols))
	for i := range rawVals {
		scanPtrs[i] = &rawVals[i]
	}

	for rows.Next() {
		if len(resultRows) >= maxRows {
			truncated = true
			break
		}
		if err := rows.Scan(scanPtrs...); err != nil {
			return nil, fmt.Errorf("ไม่สามารถอ่านข้อมูลแถวได้: %w", err)
		}
		row := make([]interface{}, len(cols))
		for i, v := range rawVals {
			switch val := v.(type) {
			case nil:
				row[i] = nil
			case []byte:
				row[i] = string(val)
			case time.Time:
				if val.Hour() == 0 && val.Minute() == 0 && val.Second() == 0 {
					row[i] = val.Format("2006-01-02")
				} else {
					row[i] = val.Format("2006-01-02 15:04:05")
				}
			default:
				row[i] = val
			}
		}
		resultRows = append(resultRows, row)
	}

	if err := rows.Err(); err != nil {
		if ctx.Err() == context.DeadlineExceeded {
			return nil, fmt.Errorf("คำสั่ง SQL ใช้เวลานานเกิน %d วินาที (Timeout)", timeoutSec)
		}
		return nil, fmt.Errorf("เกิดข้อผิดพลาดขณะอ่านผลลัพธ์: %w", err)
	}

	return &SqlPreviewResult{
		Columns:   cols,
		Rows:      resultRows,
		RowCount:  len(resultRows),
		Truncated: truncated,
		ElapsedMs: time.Since(start).Milliseconds(),
		MaxRows:   maxRows,
	}, nil
}
