package collector

import (
	"database/sql"
	"fmt"
	"strings"
)

// DoctorRecordsParams เป็นพารามิเตอร์ของงาน "opoh_doctor_records" ที่เซิร์ฟเวอร์ส่งมา
// (แพทย์ 1 คน ใน รพ. ของ agent นี้ ช่วงวันที่หนึ่ง)
type DoctorRecordsParams struct {
	Type      string `json:"type"`       // "opd" | "ipd"
	CID       string `json:"cid"`        // เลขบัตรประชาชนแพทย์ (ใน HOSxP doctor.cid)
	Licenseno string `json:"licenseno"`  // เลข ว. (doctor.licenseno)
	StartDate string `json:"start_date"` // YYYY-MM-DD
	EndDate   string `json:"end_date"`   // YYYY-MM-DD
	Offset    int    `json:"offset"`
	Limit     int    `json:"limit"`
	Search    string `json:"search"`
	OrderCol  string `json:"order_col"` // ชื่อคอลัมน์ที่อนุญาตเท่านั้น (whitelist)
	OrderDir  string `json:"order_dir"` // "asc" | "desc"
	Summary   bool   `json:"summary"`   // true = คำนวณยอดรวมทั้งช่วงด้วย
}

// DoctorRecordRow เป็น 1 เคส (OPD = 1 VN จาก vn_stat, IPD = 1 AN จาก an_stat)
// ใช้เฉพาะคอลัมน์ของ vn_stat / an_stat (pdx, dx0-dx5, income) จึงไม่ต้อง join รายการค่ารักษา
type DoctorRecordRow struct {
	Key         string  `json:"key"` // VN หรือ AN
	HN          string  `json:"hn"`
	Date        string  `json:"date"` // OPD: vstdate, IPD: dchdate, IPD_ROUND: round_date
	Time        string  `json:"time"` // OPD: vsttime, IPD: dchtime, IPD_ROUND: order_time
	AdmDate     string  `json:"adm_date,omitempty"`
	DchDate     string  `json:"dch_date,omitempty"`
	RoundDetail string  `json:"round_detail,omitempty"`
	PatientName string  `json:"patient_name"`
	Pttype      string  `json:"pttype"`
	Pdx         string  `json:"pdx"`
	DiagName    string  `json:"diag_name"`
	Dx0         string  `json:"dx0"`
	Dx1         string  `json:"dx1"`
	Dx2         string  `json:"dx2"`
	Dx3         string  `json:"dx3"`
	Dx4         string  `json:"dx4"`
	Dx5         string  `json:"dx5"`
	Los         int     `json:"los,omitempty"`
	AdjRW       float64 `json:"adjrw,omitempty"`
	Total       float64 `json:"total"` // ค่ารักษาทั้งหมด (income)
}

type DoctorRecordsSummary struct {
	Cases int     `json:"cases"`
	Total float64 `json:"total"`
}

type DoctorRecordsResult struct {
	Type            string                `json:"type"`
	RecordsTotal    int                   `json:"records_total"`    // ทั้งหมดของแพทย์ในช่วงวันที่ (ไม่รวม search)
	RecordsFiltered int                   `json:"records_filtered"` // หลัง search
	Rows            []DoctorRecordRow     `json:"rows"`
	Summary         *DoctorRecordsSummary `json:"summary,omitempty"`
}

// เงื่อนไขตัดเคสฟอกไต ให้ตรงกับ CollectOpohOPD เพื่อให้ยอดตรงกับตารางสรุป
const opdDialysisExclusion = `
	  AND NOT EXISTS (
		SELECT 1 FROM opitemrece opr_x
		JOIN nondrugitems ndi_x ON ndi_x.icode = opr_x.icode
		WHERE opr_x.vn = ov.vn
		  AND (ndi_x.nhso_adp_code = '71641' OR ndi_x.icd9cm IN ('3995', '39.95'))
	  )
	  AND NOT EXISTS (
		SELECT 1 FROM doctor_operation d_op_x
		WHERE d_op_x.vn = ov.vn AND d_op_x.icd9 IN ('3995', '39.95')
	  )
	  AND NOT EXISTS (
		SELECT 1 FROM ovstdiag od_x
		WHERE od_x.vn = ov.vn AND od_x.icd10 IN ('3995', '39.95')
	  )`

// doctorMatchSQL สร้างเงื่อนไขจับคู่แพทย์จาก cid / licenseno ด้วย placeholder
func doctorMatchSQL(alias, cid, lic string) (string, []interface{}, error) {
	cid = strings.TrimSpace(cid)
	lic = strings.TrimSpace(lic)
	var parts []string
	var args []interface{}
	if cid != "" {
		parts = append(parts, alias+".cid = ?")
		args = append(args, cid)
	}
	if lic != "" {
		parts = append(parts, alias+".licenseno = ?")
		args = append(args, lic)
	}
	if len(parts) == 0 {
		return "", nil, fmt.Errorf("ไม่มีเลขบัตรประชาชนหรือเลข ว. ของแพทย์")
	}
	return "(" + strings.Join(parts, " OR ") + ")", args, nil
}

func nullStr(s sql.NullString) string {
	if s.Valid {
		return s.String
	}
	return ""
}

func trimDate(s string) string {
	if len(s) >= 10 {
		return s[:10]
	}
	return s
}

func likeEscape(s string) string {
	r := strings.NewReplacer(`\`, `\\`, `%`, `\%`, `_`, `\_`)
	return "%" + r.Replace(strings.TrimSpace(s)) + "%"
}

// CollectOpohDoctorRecords ดึงรายเคส (server-side paging) ของแพทย์ 1 คน
func CollectOpohDoctorRecords(db *sql.DB, p DoctorRecordsParams) (*DoctorRecordsResult, error) {
	if p.Type != "opd" && p.Type != "ipd" && p.Type != "ipd_round" {
		return nil, fmt.Errorf("ประเภทบริการไม่ถูกต้อง")
	}
	if p.StartDate == "" || p.EndDate == "" {
		return nil, fmt.Errorf("ต้องระบุช่วงวันที่")
	}
	if p.Limit <= 0 || p.Limit > 1000 {
		p.Limit = 50
	}
	if p.Offset < 0 {
		p.Offset = 0
	}
	switch p.Type {
	case "opd":
		return collectDoctorRecordsOPD(db, p)
	case "ipd_round":
		return collectDoctorRecordsIPDRound(db, p)
	default:
		return collectDoctorRecordsIPD(db, p)
	}
}

// addSearch ต่อเงื่อนไขค้นหา (placeholder ทั้งหมด) แล้วคืน where/args ใหม่
// alias: ตาราง stat (v หรือ a), hnCol/keyCol: คอลัมน์ HN และ VN/AN
func addSearch(where string, args []interface{}, search, hnCol, keyCol, stat string) (string, []interface{}) {
	s := strings.TrimSpace(search)
	if s == "" {
		return where, args
	}
	like := likeEscape(s)
	conds := []string{
		hnCol + " LIKE ?", keyCol + " LIKE ?", "pt.fname LIKE ?", "pt.lname LIKE ?",
		"CONCAT(COALESCE(pt.fname,''),' ',COALESCE(pt.lname,'')) LIKE ?",
		"ic.name LIKE ?", "p.name LIKE ?",
		stat + ".pdx LIKE ?",
		stat + ".dx0 LIKE ?", stat + ".dx1 LIKE ?", stat + ".dx2 LIKE ?",
		stat + ".dx3 LIKE ?", stat + ".dx4 LIKE ?", stat + ".dx5 LIKE ?",
	}
	out := append([]interface{}{}, args...)
	for range conds {
		out = append(out, like)
	}
	return where + " AND (" + strings.Join(conds, " OR ") + ")", out
}

func orderDir(d string) string {
	if strings.EqualFold(d, "desc") {
		return "DESC"
	}
	return "ASC"
}

// ---------------------------------------------------------------- OPD

func collectDoctorRecordsOPD(db *sql.DB, p DoctorRecordsParams) (*DoctorRecordsResult, error) {
	docWhere, docArgs, err := doctorMatchSQL("d", p.CID, p.Licenseno)
	if err != nil {
		return nil, err
	}

	baseFrom := `FROM ovst ov
		JOIN vn_stat v ON v.vn = ov.vn
		JOIN doctor d ON d.code = ov.doctor
		JOIN patient pt ON pt.hn = ov.hn
		LEFT JOIN pttype p ON p.pttype = ov.pttype
		LEFT JOIN icd101 ic ON ic.code = v.pdx`
	baseWhere := `WHERE ov.vstdate BETWEEN ? AND ? AND ` + docWhere + opdDialysisExclusion
	baseArgs := append([]interface{}{p.StartDate, p.EndDate}, docArgs...)

	res := &DoctorRecordsResult{Type: "opd", Rows: []DoctorRecordRow{}}

	// รวมทั้งหมด (ไม่รวม search) + ยอดค่ารักษารวม ใน query เดียว
	var total sql.NullFloat64
	if err := db.QueryRow("SELECT COUNT(ov.vn), COALESCE(SUM(v.income),0) "+baseFrom+" "+baseWhere, baseArgs...).Scan(&res.RecordsTotal, &total); err != nil {
		return nil, fmt.Errorf("นับจำนวนเคส OPD ไม่สำเร็จ: %w", err)
	}
	if p.Summary {
		res.Summary = &DoctorRecordsSummary{Cases: res.RecordsTotal, Total: total.Float64}
	}

	pageWhere, pageArgs := addSearch(baseWhere, baseArgs, p.Search, "ov.hn", "ov.vn", "v")
	if strings.TrimSpace(p.Search) != "" {
		if err := db.QueryRow("SELECT COUNT(ov.vn) "+baseFrom+" "+pageWhere, pageArgs...).Scan(&res.RecordsFiltered); err != nil {
			return nil, fmt.Errorf("นับจำนวนเคส OPD (ค้นหา) ไม่สำเร็จ: %w", err)
		}
	} else {
		res.RecordsFiltered = res.RecordsTotal
	}

	orderCols := map[string]string{
		"date":    "ov.vstdate %[1]s, ov.vsttime %[1]s",
		"hn":      "ov.hn %s",
		"patient": "pt.fname %[1]s, pt.lname %[1]s",
		"pttype":  "p.name %s",
		"pdx":     "v.pdx %s",
		"key":     "ov.vn %s",
		"total":   "v.income %s",
	}
	tpl, ok := orderCols[p.OrderCol]
	if !ok {
		tpl = orderCols["date"]
	}
	orderBy := fmt.Sprintf(tpl, orderDir(p.OrderDir)) + ", ov.vn ASC"

	pageSQL := `SELECT ov.vn, ov.hn, ov.vstdate, ov.vsttime,
			TRIM(CONCAT(COALESCE(pt.pname,''), COALESCE(pt.fname,''), ' ', COALESCE(pt.lname,''))) AS patient_name,
			p.name AS pttype_name, v.pdx, ic.name AS diag_name,
			v.dx0, v.dx1, v.dx2, v.dx3, v.dx4, v.dx5, COALESCE(v.income, 0) ` +
		baseFrom + " " + pageWhere + " ORDER BY " + orderBy + " LIMIT ? OFFSET ?"
	args := append(append([]interface{}{}, pageArgs...), p.Limit, p.Offset)

	rows, err := db.Query(pageSQL, args...)
	if err != nil {
		return nil, fmt.Errorf("ดึงรายเคส OPD ไม่สำเร็จ: %w", err)
	}
	defer rows.Close()
	for rows.Next() {
		var vn, hn, vdate, vtime, pname, pttype, pdx, dname, d0, d1, d2, d3, d4, d5 sql.NullString
		var income float64
		if err := rows.Scan(&vn, &hn, &vdate, &vtime, &pname, &pttype, &pdx, &dname, &d0, &d1, &d2, &d3, &d4, &d5, &income); err != nil {
			return nil, err
		}
		res.Rows = append(res.Rows, DoctorRecordRow{
			Key: nullStr(vn), HN: nullStr(hn), Date: trimDate(nullStr(vdate)), Time: nullStr(vtime),
			PatientName: nullStr(pname), Pttype: nullStr(pttype), Pdx: nullStr(pdx), DiagName: nullStr(dname),
			Dx0: nullStr(d0), Dx1: nullStr(d1), Dx2: nullStr(d2), Dx3: nullStr(d3), Dx4: nullStr(d4), Dx5: nullStr(d5),
			Total: income,
		})
	}
	return res, rows.Err()
}

// ---------------------------------------------------------------- IPD

func collectDoctorRecordsIPD(db *sql.DB, p DoctorRecordsParams) (*DoctorRecordsResult, error) {
	docWhere, docArgs, err := doctorMatchSQL("d", p.CID, p.Licenseno)
	if err != nil {
		return nil, err
	}

	// จับคู่แพทย์เหมือน CollectOpohIPD (admdoctor / dch_doctor / incharge_doctor + ipt_doctor_list) แต่ใช้ EXISTS กันนับซ้ำ
	baseFrom := `FROM ipt i
		JOIN an_stat a ON a.an = i.an
		JOIN patient pt ON pt.hn = i.hn
		LEFT JOIN pttype p ON p.pttype = i.pttype
		LEFT JOIN icd101 ic ON ic.code = a.pdx`
	baseWhere := `WHERE i.dchdate BETWEEN ? AND ?
		AND EXISTS (SELECT 1 FROM doctor d
			WHERE ` + ipdDoctorMatchCondForDB(db, "i", "d") + `
			  AND ` + docWhere + `)`
	baseArgs := append([]interface{}{p.StartDate, p.EndDate}, docArgs...)

	res := &DoctorRecordsResult{Type: "ipd", Rows: []DoctorRecordRow{}}

	var total sql.NullFloat64
	if err := db.QueryRow("SELECT COUNT(i.an), COALESCE(SUM(a.income),0) "+baseFrom+" "+baseWhere, baseArgs...).Scan(&res.RecordsTotal, &total); err != nil {
		return nil, fmt.Errorf("นับจำนวนเคส IPD ไม่สำเร็จ: %w", err)
	}
	if p.Summary {
		res.Summary = &DoctorRecordsSummary{Cases: res.RecordsTotal, Total: total.Float64}
	}

	pageWhere, pageArgs := addSearch(baseWhere, baseArgs, p.Search, "i.hn", "i.an", "a")
	if strings.TrimSpace(p.Search) != "" {
		if err := db.QueryRow("SELECT COUNT(i.an) "+baseFrom+" "+pageWhere, pageArgs...).Scan(&res.RecordsFiltered); err != nil {
			return nil, fmt.Errorf("นับจำนวนเคส IPD (ค้นหา) ไม่สำเร็จ: %w", err)
		}
	} else {
		res.RecordsFiltered = res.RecordsTotal
	}

	orderCols := map[string]string{
		"date":    "i.dchdate %[1]s, i.dchtime %[1]s",
		"adm":     "i.regdate %[1]s, i.regtime %[1]s",
		"hn":      "i.hn %s",
		"patient": "pt.fname %[1]s, pt.lname %[1]s",
		"pttype":  "p.name %s",
		"pdx":     "a.pdx %s",
		"key":     "i.an %s",
		"los":     "COALESCE(a.admdate, a.los, 1) %s",
		"adjrw":   "COALESCE(a.rw, i.adjrw, 0) %s",
		"total":   "a.income %s",
	}
	tpl, ok := orderCols[p.OrderCol]
	if !ok {
		tpl = orderCols["date"]
	}
	orderBy := fmt.Sprintf(tpl, orderDir(p.OrderDir)) + ", i.an ASC"

	pageSQL := `SELECT i.an, i.hn, i.regdate, i.dchdate, i.dchtime,
			TRIM(CONCAT(COALESCE(pt.pname,''), COALESCE(pt.fname,''), ' ', COALESCE(pt.lname,''))) AS patient_name,
			p.name AS pttype_name, a.pdx, ic.name AS diag_name,
			a.dx0, a.dx1, a.dx2, a.dx3, a.dx4, a.dx5,
			COALESCE(a.admdate, a.los, 1) AS los, COALESCE(a.rw, i.adjrw, 0) AS adjrw, COALESCE(a.income, 0) ` +
		baseFrom + " " + pageWhere + " ORDER BY " + orderBy + " LIMIT ? OFFSET ?"
	args := append(append([]interface{}{}, pageArgs...), p.Limit, p.Offset)

	rows, err := db.Query(pageSQL, args...)
	if err != nil {
		return nil, fmt.Errorf("ดึงรายเคส IPD ไม่สำเร็จ: %w", err)
	}
	defer rows.Close()
	for rows.Next() {
		var an, hn, reg, dch, dtime, pname, pttype, pdx, dname, d0, d1, d2, d3, d4, d5 sql.NullString
		var los int
		var adjrw, income float64
		if err := rows.Scan(&an, &hn, &reg, &dch, &dtime, &pname, &pttype, &pdx, &dname, &d0, &d1, &d2, &d3, &d4, &d5, &los, &adjrw, &income); err != nil {
			return nil, err
		}
		res.Rows = append(res.Rows, DoctorRecordRow{
			Key: nullStr(an), HN: nullStr(hn), AdmDate: trimDate(nullStr(reg)),
			Date: trimDate(nullStr(dch)), Time: nullStr(dtime),
			PatientName: nullStr(pname), Pttype: nullStr(pttype), Pdx: nullStr(pdx), DiagName: nullStr(dname),
			Dx0: nullStr(d0), Dx1: nullStr(d1), Dx2: nullStr(d2), Dx3: nullStr(d3), Dx4: nullStr(d4), Dx5: nullStr(d5),
			Los: los, AdjRW: adjrw, Total: income,
		})
	}
	return res, rows.Err()
}

// ---------------------------------------------------------------- IPD ROUND (ขึ้นตรวจเยี่ยม IPD รายครั้ง)

func collectDoctorRecordsIPDRound(db *sql.DB, p DoctorRecordsParams) (*DoctorRecordsResult, error) {
	docWhere, docArgs, err := doctorMatchSQL("d", p.CID, p.Licenseno)
	if err != nil {
		return nil, err
	}

	var unionParts []string
	var unionArgs []interface{}

	if idoCols, err := getTableColumns(db, "ipd_doctor_order"); err == nil && idoCols["an"] && idoCols["order_date"] && idoCols["doctor_code"] {
		var soapChecks []string
		for _, c := range []string{"pn_s", "pn_o", "pn_a", "pn_p", "pn_note"} {
			if idoCols[c] {
				soapChecks = append(soapChecks, fmt.Sprintf("NULLIF(TRIM(COALESCE(ido.%s, '')), '') IS NOT NULL", c))
			}
		}
		soapExpr := "0"
		if len(soapChecks) > 0 {
			soapExpr = fmt.Sprintf("CASE WHEN (%s) THEN 1 ELSE 0 END", strings.Join(soapChecks, " OR "))
		}
		timeExpr := "''"
		if idoCols["order_time"] {
			timeExpr = "COALESCE(CAST(ido.order_time AS CHAR), '')"
		}
		unionParts = append(unionParts, fmt.Sprintf(`
			SELECT
				ido.an,
				ido.order_date AS round_date,
				%s AS round_time,
				ido.doctor_code AS doc_code,
				1 AS is_order_sheet,
				%s AS has_soap
			FROM ipd_doctor_order ido
			WHERE ido.order_date BETWEEN ? AND ?
			  AND ido.an IS NOT NULL AND TRIM(ido.an) <> ''
			  AND ido.doctor_code IS NOT NULL AND TRIM(ido.doctor_code) <> ''
		`, timeExpr, soapExpr))
		unionArgs = append(unionArgs, p.StartDate, p.EndDate)
	}

	if ionCols, err := getTableColumns(db, "ipt_order_no"); err == nil && ionCols["an"] && ionCols["doctor"] {
		dateCol := ""
		if ionCols["rxdate"] {
			dateCol = "rxdate"
		} else if ionCols["order_date"] {
			dateCol = "order_date"
		}
		timeExpr := "''"
		if ionCols["rxtime"] {
			timeExpr = "COALESCE(CAST(ion.rxtime AS CHAR), '')"
		} else if ionCols["order_time"] {
			timeExpr = "COALESCE(CAST(ion.order_time AS CHAR), '')"
		}
		if dateCol != "" {
			unionParts = append(unionParts, fmt.Sprintf(`
				SELECT
					ion.an,
					ion.%s AS round_date,
					%s AS round_time,
					ion.doctor AS doc_code,
					0 AS is_order_sheet,
					0 AS has_soap
				FROM ipt_order_no ion
				WHERE ion.%s BETWEEN ? AND ?
				  AND ion.an IS NOT NULL AND TRIM(ion.an) <> ''
				  AND ion.doctor IS NOT NULL AND TRIM(ion.doctor) <> ''
			`, dateCol, timeExpr, dateCol))
			unionArgs = append(unionArgs, p.StartDate, p.EndDate)
		}
	}

	res := &DoctorRecordsResult{Type: "ipd_round", Rows: []DoctorRecordRow{}}
	if len(unionParts) == 0 {
		if p.Summary {
			res.Summary = &DoctorRecordsSummary{Cases: 0, Total: 0}
		}
		return res, nil
	}

	roundSub := fmt.Sprintf(`(
		SELECT
			src.an,
			src.round_date,
			MIN(NULLIF(TRIM(src.round_time), '')) AS round_time,
			SUM(src.is_order_sheet) AS order_cnt,
			SUM(src.has_soap) AS soap_cnt
		FROM (%s) src
		JOIN doctor d ON d.code = src.doc_code
		WHERE %s
		GROUP BY src.an, src.round_date
	) r`, strings.Join(unionParts, "\nUNION ALL\n"), docWhere)
	baseArgs := append(append([]interface{}{}, unionArgs...), docArgs...)

	baseFrom := `FROM ` + roundSub + `
		LEFT JOIN ipt i ON i.an = r.an
		LEFT JOIN an_stat a ON a.an = r.an
		LEFT JOIN patient pt ON pt.hn = i.hn
		LEFT JOIN pttype p ON p.pttype = i.pttype
		LEFT JOIN icd101 ic ON ic.code = COALESCE(NULLIF(a.pdx, ''), i.prediag)`
	baseWhere := "WHERE 1=1"

	var total sql.NullFloat64
	if err := db.QueryRow("SELECT COUNT(*), COALESCE(SUM(COALESCE(a.income, 0)), 0) "+baseFrom+" "+baseWhere, baseArgs...).Scan(&res.RecordsTotal, &total); err != nil {
		return nil, fmt.Errorf("นับจำนวนครั้งขึ้นตรวจ IPD ไม่สำเร็จ: %w", err)
	}
	if p.Summary {
		res.Summary = &DoctorRecordsSummary{Cases: res.RecordsTotal, Total: total.Float64}
	}

	pageWhere, pageArgs := addSearch(baseWhere, baseArgs, p.Search, "i.hn", "r.an", "a")
	if strings.TrimSpace(p.Search) != "" {
		if err := db.QueryRow("SELECT COUNT(*) "+baseFrom+" "+pageWhere, pageArgs...).Scan(&res.RecordsFiltered); err != nil {
			return nil, fmt.Errorf("นับจำนวนครั้งขึ้นตรวจ IPD (ค้นหา) ไม่สำเร็จ: %w", err)
		}
	} else {
		res.RecordsFiltered = res.RecordsTotal
	}

	orderCols := map[string]string{
		"date":    "r.round_date %[1]s, r.round_time %[1]s",
		"key":     "r.an %s",
		"hn":      "i.hn %s",
		"patient": "pt.fname %[1]s, pt.lname %[1]s",
		"adm":     "i.regdate %s",
		"dch":     "i.dchdate %s",
		"pttype":  "p.name %s",
		"pdx":     "COALESCE(NULLIF(a.pdx, ''), i.prediag) %s",
		"total":   "COALESCE(a.income, 0) %s",
	}
	tpl, ok := orderCols[p.OrderCol]
	if !ok {
		tpl = orderCols["date"]
	}
	orderBy := fmt.Sprintf(tpl, orderDir(p.OrderDir)) + ", r.an ASC"

	pageSQL := `SELECT
			r.an,
			COALESCE(i.hn, '') AS hn,
			r.round_date,
			COALESCE(r.round_time, '') AS round_time,
			i.regdate,
			i.dchdate,
			TRIM(CONCAT(COALESCE(pt.pname,''), COALESCE(pt.fname,''), ' ', COALESCE(pt.lname,''))) AS patient_name,
			p.name AS pttype_name,
			COALESCE(NULLIF(a.pdx, ''), i.prediag, '') AS pdx,
			ic.name AS diag_name,
			r.order_cnt,
			r.soap_cnt,
			COALESCE(a.income, 0) ` +
		baseFrom + " " + pageWhere + " ORDER BY " + orderBy + " LIMIT ? OFFSET ?"
	args := append(append([]interface{}{}, pageArgs...), p.Limit, p.Offset)

	rows, err := db.Query(pageSQL, args...)
	if err != nil {
		return nil, fmt.Errorf("ดึงรายการขึ้นตรวจ IPD ไม่สำเร็จ: %w", err)
	}
	defer rows.Close()

	for rows.Next() {
		var an, hn, rDate, rTime, reg, dch, pname, pttype, pdx, dname sql.NullString
		var orderCnt, soapCnt int
		var income float64
		if err := rows.Scan(&an, &hn, &rDate, &rTime, &reg, &dch, &pname, &pttype, &pdx, &dname, &orderCnt, &soapCnt, &income); err != nil {
			return nil, err
		}

		var parts []string
		if orderCnt > 0 {
			parts = append(parts, fmt.Sprintf("Order Sheet %d ใบ", orderCnt))
		}
		if soapCnt > 0 {
			parts = append(parts, fmt.Sprintf("SOAP %d", soapCnt))
		}
		if len(parts) == 0 {
			parts = append(parts, "Doctor Order")
		}

		res.Rows = append(res.Rows, DoctorRecordRow{
			Key:         nullStr(an),
			HN:          nullStr(hn),
			Date:        trimDate(nullStr(rDate)),
			Time:        nullStr(rTime),
			AdmDate:     trimDate(nullStr(reg)),
			DchDate:     trimDate(nullStr(dch)),
			RoundDetail: strings.Join(parts, " • "),
			PatientName: nullStr(pname),
			Pttype:      nullStr(pttype),
			Pdx:         nullStr(pdx),
			DiagName:    nullStr(dname),
			Total:       income,
		})
	}
	return res, rows.Err()
}
