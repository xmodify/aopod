package collector

import (
	"crypto/tls"
	"database/sql"
	"encoding/json"
	"fmt"
	"io"
	"math"
	"net/http"
	"os"
	"path/filepath"
	"sort"
	"strings"
	"sync"
	"time"

	"aopod-agent/config"
)

// OpohDrugMapping แทนการจับคู่ icode ของ รพ. กับรหัสยากลาง OPOH (opoh_drugs.drug_code)
type OpohDrugMapping struct {
	Icode    string  `json:"icode"`
	DrugCode string  `json:"drug_code"`
	DrugName string  `json:"drug_name"`
	Unitcost float64 `json:"unitcost"`
}

// OpohDrugsApiResponse โครงสร้างข้อมูลที่ดึงจาก GET /api/agent/opoh-drugs
type OpohDrugsApiResponse struct {
	Status            string            `json:"status"`
	Hospcode          string            `json:"hospcode"`
	ProvinceHospcodes []string          `json:"province_hospcodes"`
	Count             int               `json:"count"`
	Data              []OpohDrugMapping `json:"data"`
}

// OpohDrugUsageRecord ยอดสรุปการใช้ยา OPOH รายวันส่งเข้า POST /api/opoh/drug-usage
type OpohDrugUsageRecord struct {
	Rxdate       string  `json:"rxdate"`
	DrugCode     string  `json:"drug_code"`
	ServiceType  string  `json:"service_type"`   // OPD | IPD
	PttypeGroup  string  `json:"pttype_group"`   // ucs_incup | ucs_outprov | ofc | lgo | sss | other
	IsOpohDoctor string  `json:"is_opoh_doctor"` // Y | N
	CaseCount    int     `json:"case_count"`
	RxCount      int     `json:"rx_count"`
	Qty          float64 `json:"qty"`
	SumPrice     float64 `json:"sum_price"`
	SumCost      float64 `json:"sum_cost"`
}

// OpohDrugRecordsParams พารามิเตอร์ของงาน Zero-Port "opoh_drug_records" (ดึงรายเคสการใช้ยาสด)
type OpohDrugRecordsParams struct {
	Icodes             []string `json:"icodes"`
	StartDate          string   `json:"start_date"`
	EndDate            string   `json:"end_date"`
	ServiceType        string   `json:"service_type"`   // ALL | OPD | IPD
	PttypeGroup        string   `json:"pttype_group"`   // ALL | ucs_incup | ucs_outprov | ofc | lgo | sss | other
	DoctorFilter       string   `json:"doctor_filter"`  // ALL | OPOH | LOCAL
	OpohDoctorCids     []string `json:"opoh_doctor_cids,omitempty"`
	OpohDoctorLicenses []string `json:"opoh_doctor_licenses,omitempty"`
	ProvinceHospcodes  []string `json:"province_hospcodes,omitempty"`
	Search             string   `json:"search,omitempty"`
	Offset             int      `json:"offset"`
	Limit              int      `json:"limit"`
}

type OpohDrugRecordRow struct {
	Rxdate       string  `json:"rxdate"`
	Rxtime       string  `json:"rxtime"`
	ServiceType  string  `json:"service_type"`
	HN           string  `json:"hn"`
	VN           string  `json:"vn"`
	AN           string  `json:"an"`
	PatientName  string  `json:"patient_name"`
	Icode        string  `json:"icode"`
	DrugName     string  `json:"drug_name"`
	Qty          float64 `json:"qty"`
	Units        string  `json:"units"`
	Unitprice    float64 `json:"unitprice"`
	SumPrice     float64 `json:"sum_price"`
	Unitcost     float64 `json:"unitcost"`
	SumCost      float64 `json:"sum_cost"`
	PttypeName   string  `json:"pttype_name"`
	PttypeGroup  string  `json:"pttype_group"`
	DoctorName   string  `json:"doctor_name"`
	IsOpohDoctor string  `json:"is_opoh_doctor"`
}

type OpohDrugRecordsSummary struct {
	TotalRows  int     `json:"total_rows"`
	TotalCases int     `json:"total_cases"`
	TotalQty   float64 `json:"total_qty"`
	TotalPrice float64 `json:"total_price"`
	TotalCost  float64 `json:"total_cost"`
}

type OpohDrugRecordsResult struct {
	Rows    []OpohDrugRecordRow    `json:"rows"`
	Total   int                    `json:"total"`
	Summary OpohDrugRecordsSummary `json:"summary"`
}

var (
	opohDrugsLock  sync.RWMutex
	cachedDrugResp *OpohDrugsApiResponse
)

func getOpohDrugsCachePath() string {
	return filepath.Join(config.GetConfigDir(), "opoh_drugs_cache.json")
}

// FetchOpohDrugs ดึงรายการจับคู่ยา OPOH (icode -> drug_code) ของ รพ. นี้จากเซิร์ฟเวอร์กลาง
func FetchOpohDrugs(serverURL, token string) (*OpohDrugsApiResponse, error) {
	opohDrugsLock.Lock()
	defer opohDrugsLock.Unlock()

	cleanURL := strings.TrimRight(serverURL, "/")
	reqURL := fmt.Sprintf("%s/api/agent/opoh-drugs", cleanURL)

	client := &http.Client{
		Timeout: 15 * time.Second,
		Transport: &http.Transport{
			TLSClientConfig: &tls.Config{InsecureSkipVerify: true},
		},
	}

	req, err := http.NewRequest("GET", reqURL, nil)
	if err == nil {
		if token != "" {
			req.Header.Set("Authorization", "Bearer "+token)
		}
		req.Header.Set("Accept", "application/json")

		resp, err := client.Do(req)
		if err == nil && resp.StatusCode == http.StatusOK {
			body, _ := io.ReadAll(resp.Body)
			resp.Body.Close()

			var apiResp OpohDrugsApiResponse
			if err := json.Unmarshal(body, &apiResp); err == nil && apiResp.Status == "success" {
				cachedDrugResp = &apiResp
				_ = os.WriteFile(getOpohDrugsCachePath(), body, 0644)
				return cachedDrugResp, nil
			}
		} else if err == nil && resp != nil {
			resp.Body.Close()
		}
	}

	if cachedDrugResp != nil {
		return cachedDrugResp, nil
	}

	if data, err := os.ReadFile(getOpohDrugsCachePath()); err == nil {
		var apiResp OpohDrugsApiResponse
		if err := json.Unmarshal(data, &apiResp); err == nil && apiResp.Status == "success" {
			cachedDrugResp = &apiResp
			return cachedDrugResp, nil
		}
	}

	return nil, fmt.Errorf("unable to load OPOH drugs config from server or cache")
}

// classifyDrugPttypeGroup แยกกลุ่มสิทธิ 6 กลุ่มตามมาตรฐาน OPOH ของระบบ
func classifyDrugPttypeGroup(hipdata, paidst, inChwpart, hospmain, hcChwpart, myChwpart string, provSet map[string]bool) string {
	hip := strings.ToUpper(strings.TrimSpace(hipdata))
	pd := strings.TrimSpace(paidst)
	if pd == "01" || pd == "03" || hip == "" {
		return "other"
	}
	switch hip {
	case "UCS", "WEL", "DIS":
		hm := strings.TrimSpace(hospmain)
		hcC := strings.TrimSpace(hcChwpart)
		myC := strings.TrimSpace(myChwpart)
		if strings.EqualFold(strings.TrimSpace(inChwpart), "Y") ||
			(myC != "" && hcC != "" && hcC == myC) ||
			(hm != "" && provSet[hm]) {
			return "ucs_incup"
		}
		return "ucs_outprov"
	case "OFC":
		return "ofc"
	case "LGO":
		return "lgo"
	case "SSS", "SSI":
		return "sss"
	default:
		return "other"
	}
}

func getHospitalChwpart(db *sql.DB) string {
	var chw sql.NullString
	if err := db.QueryRow("SELECT TRIM(COALESCE(chwpart, '')) FROM opdconfig LIMIT 1").Scan(&chw); err == nil {
		return strings.TrimSpace(chw.String)
	}
	return ""
}

func resolveLocalOpohDoctorCodeSet(db *sql.DB, cids, licenses []string) map[string]bool {
	res := make(map[string]bool)
	var clauses []string
	var args []interface{}

	cleanSlice := func(in []string) []string {
		seen := map[string]bool{}
		var out []string
		for _, s := range in {
			s = strings.TrimSpace(s)
			if s != "" && !seen[s] {
				seen[s] = true
				out = append(out, s)
			}
		}
		return out
	}

	cList := cleanSlice(cids)
	lList := cleanSlice(licenses)
	if len(cList) > 0 {
		ph := strings.Repeat("?,", len(cList))
		clauses = append(clauses, "TRIM(cid) IN ("+strings.TrimRight(ph, ",")+")")
		for _, v := range cList {
			args = append(args, v)
		}
	}
	if len(lList) > 0 {
		ph := strings.Repeat("?,", len(lList))
		clauses = append(clauses, "TRIM(licenseno) IN ("+strings.TrimRight(ph, ",")+")")
		for _, v := range lList {
			args = append(args, v)
		}
	}
	if len(clauses) == 0 {
		return res
	}

	q := "SELECT TRIM(code) FROM doctor WHERE code IS NOT NULL AND TRIM(code) <> '' AND (" + strings.Join(clauses, " OR ") + ")"
	rows, err := db.Query(q, args...)
	if err != nil {
		return res
	}
	defer rows.Close()
	for rows.Next() {
		var code sql.NullString
		if err := rows.Scan(&code); err == nil && code.Valid && code.String != "" {
			res[code.String] = true
		}
	}
	return res
}

// CollectOpohDrugUsage สรุปยอดการใช้ยา OPOH รายวันจาก opitemrece ของ HOSxP
func CollectOpohDrugUsage(db *sql.DB, drugCfg *OpohDrugsApiResponse, doctors []OpohDoctor, startDate, endDate string) ([]OpohDrugUsageRecord, error) {
	if drugCfg == nil || len(drugCfg.Data) == 0 {
		return nil, nil
	}

	icodeToDrug := make(map[string]OpohDrugMapping, len(drugCfg.Data))
	icodes := make([]string, 0, len(drugCfg.Data))
	for _, m := range drugCfg.Data {
		ic := strings.TrimSpace(m.Icode)
		if ic == "" || strings.TrimSpace(m.DrugCode) == "" {
			continue
		}
		if _, dup := icodeToDrug[ic]; !dup {
			icodeToDrug[ic] = m
			icodes = append(icodes, ic)
		}
	}
	if len(icodes) == 0 {
		return nil, nil
	}

	provSet := make(map[string]bool, len(drugCfg.ProvinceHospcodes))
	for _, hc := range drugCfg.ProvinceHospcodes {
		hc = strings.TrimSpace(hc)
		if hc != "" {
			provSet[hc] = true
		}
	}

	var docCids, docLics []string
	for _, d := range doctors {
		if strings.TrimSpace(d.CID) != "" {
			docCids = append(docCids, d.CID)
		}
		if strings.TrimSpace(d.Licenseno) != "" {
			docLics = append(docLics, d.Licenseno)
		}
	}
	opohDocCodes := resolveLocalOpohDoctorCodeSet(db, docCids, docLics)
	myChwpart := getHospitalChwpart(db)

	placeholders := strings.TrimRight(strings.Repeat("?,", len(icodes)), ",")
	args := make([]interface{}, 0, len(icodes)+2)
	args = append(args, startDate, endDate)
	for _, ic := range icodes {
		args = append(args, ic)
	}

	query := fmt.Sprintf(`
		SELECT
			DATE_FORMAT(opr.rxdate, '%%Y-%%m-%%d') AS rxdate,
			TRIM(CAST(opr.icode AS CHAR)) AS icode,
			CASE WHEN opr.an IS NOT NULL AND TRIM(opr.an) <> '' THEN 'IPD' ELSE 'OPD' END AS service_type,
			COALESCE(NULLIF(TRIM(opr.an), ''), TRIM(COALESCE(opr.vn, ''))) AS case_key,
			TRIM(COALESCE(opr.doctor, '')) AS doctor_code,
			TRIM(COALESCE(p.hipdata_code, '')) AS hipdata_code,
			TRIM(COALESCE(NULLIF(opr.paidst, ''), p.paidst, '')) AS paidst,
			TRIM(COALESCE(NULLIF(vs.pttype_in_chwpart, ''), NULLIF(ivs.pttype_in_chwpart, ''), '')) AS pttype_in_chwpart,
			TRIM(COALESCE(NULLIF(vs.hospmain, ''), NULLIF(o.hospmain, ''), NULLIF(io.hospmain, ''), '')) AS hospmain,
			TRIM(COALESCE(hc.chwpart, '')) AS hc_chwpart,
			COALESCE(opr.qty, 0) AS qty,
			COALESCE(opr.sum_price, 0) AS sum_price,
			COALESCE(NULLIF(opr.cost, 0), d.unitcost, 0) AS unit_cost
		FROM opitemrece opr
		LEFT JOIN ovst o ON o.vn = opr.vn
		LEFT JOIN vn_stat vs ON vs.vn = opr.vn
		LEFT JOIN ipt ip ON ip.an = opr.an AND opr.an IS NOT NULL AND opr.an <> ''
		LEFT JOIN ovst io ON io.vn = ip.vn
		LEFT JOIN vn_stat ivs ON ivs.vn = ip.vn
		LEFT JOIN hospcode hc ON hc.hospcode = COALESCE(NULLIF(vs.hospmain, ''), NULLIF(o.hospmain, ''), NULLIF(io.hospmain, ''))
		LEFT JOIN pttype p ON p.pttype = COALESCE(NULLIF(opr.pttype, ''), NULLIF(ip.pttype, ''), o.pttype)
		LEFT JOIN drugitems d ON d.icode = opr.icode
		WHERE opr.rxdate BETWEEN ? AND ?
		  AND opr.icode IN (%s)
		  AND COALESCE(opr.qty, 0) <> 0
	`, placeholders)

	rows, err := db.Query(query, args...)
	if err != nil {
		return nil, fmt.Errorf("query opitemrece drug usage: %w", err)
	}
	defer rows.Close()

	type aggBucket struct {
		rec   OpohDrugUsageRecord
		cases map[string]struct{}
	}
	buckets := make(map[string]*aggBucket)

	for rows.Next() {
		var rxdate, icode, svcType, caseKey, docCode, hip, paidst, inChw, hospmain, hcChw sql.NullString
		var qty, sumPrice, unitCost sql.NullFloat64
		if err := rows.Scan(
			&rxdate, &icode, &svcType, &caseKey, &docCode,
			&hip, &paidst, &inChw, &hospmain, &hcChw,
			&qty, &sumPrice, &unitCost,
		); err != nil {
			return nil, fmt.Errorf("scan opitemrece drug usage: %w", err)
		}

		ic := strings.TrimSpace(icode.String)
		mapping, ok := icodeToDrug[ic]
		if !ok {
			continue
		}

		rx := strings.TrimSpace(rxdate.String)
		if rx == "" {
			continue
		}

		st := strings.TrimSpace(svcType.String)
		if st != "IPD" {
			st = "OPD"
		}

		ptGrp := classifyDrugPttypeGroup(hip.String, paidst.String, inChw.String, hospmain.String, hcChw.String, myChwpart, provSet)
		isOpoh := "N"
		if opohDocCodes[strings.TrimSpace(docCode.String)] {
			isOpoh = "Y"
		}

		uc := unitCost.Float64
		if uc == 0 && mapping.Unitcost > 0 {
			uc = mapping.Unitcost
		}

		bKey := rx + "|" + mapping.DrugCode + "|" + st + "|" + ptGrp + "|" + isOpoh
		b, exists := buckets[bKey]
		if !exists {
			b = &aggBucket{
				rec: OpohDrugUsageRecord{
					Rxdate:       rx,
					DrugCode:     mapping.DrugCode,
					ServiceType:  st,
					PttypeGroup:  ptGrp,
					IsOpohDoctor: isOpoh,
				},
				cases: make(map[string]struct{}),
			}
			buckets[bKey] = b
		}
		if ck := strings.TrimSpace(caseKey.String); ck != "" {
			b.cases[ck] = struct{}{}
		}
		b.rec.RxCount++
		b.rec.Qty += qty.Float64
		b.rec.SumPrice += sumPrice.Float64
		b.rec.SumCost += uc * qty.Float64
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}

	out := make([]OpohDrugUsageRecord, 0, len(buckets))
	for _, b := range buckets {
		b.rec.CaseCount = len(b.cases)
		b.rec.Qty = math.Round(b.rec.Qty*100) / 100
		b.rec.SumPrice = math.Round(b.rec.SumPrice*100) / 100
		b.rec.SumCost = math.Round(b.rec.SumCost*100) / 100
		out = append(out, b.rec)
	}

	sort.Slice(out, func(i, j int) bool {
		if out[i].Rxdate != out[j].Rxdate {
			return out[i].Rxdate < out[j].Rxdate
		}
		if out[i].DrugCode != out[j].DrugCode {
			return out[i].DrugCode < out[j].DrugCode
		}
		return out[i].ServiceType < out[j].ServiceType
	})

	return out, nil
}

// CollectOpohDrugRecords ดึงรายเคสการใช้ยา OPOH สดจาก HOSxP ผ่าน Zero-Port (สำหรับหน้า /manage/opoh)
func CollectOpohDrugRecords(db *sql.DB, p OpohDrugRecordsParams) (*OpohDrugRecordsResult, error) {
	result := &OpohDrugRecordsResult{Rows: []OpohDrugRecordRow{}}
	if len(p.Icodes) == 0 || p.StartDate == "" || p.EndDate == "" {
		return result, nil
	}

	provSet := make(map[string]bool, len(p.ProvinceHospcodes))
	for _, hc := range p.ProvinceHospcodes {
		hc = strings.TrimSpace(hc)
		if hc != "" {
			provSet[hc] = true
		}
	}
	opohDocCodes := resolveLocalOpohDoctorCodeSet(db, p.OpohDoctorCids, p.OpohDoctorLicenses)
	myChwpart := getHospitalChwpart(db)

	placeholders := strings.TrimRight(strings.Repeat("?,", len(p.Icodes)), ",")
	args := make([]interface{}, 0, len(p.Icodes)+2)
	args = append(args, p.StartDate, p.EndDate)
	for _, ic := range p.Icodes {
		args = append(args, strings.TrimSpace(ic))
	}

	query := fmt.Sprintf(`
		SELECT
			DATE_FORMAT(opr.rxdate, '%%Y-%%m-%%d') AS rxdate,
			COALESCE(TIME_FORMAT(opr.rxtime, '%%H:%%i'), '') AS rxtime,
			CASE WHEN opr.an IS NOT NULL AND TRIM(opr.an) <> '' THEN 'IPD' ELSE 'OPD' END AS service_type,
			TRIM(COALESCE(opr.hn, '')) AS hn,
			TRIM(COALESCE(opr.vn, '')) AS vn,
			TRIM(COALESCE(opr.an, '')) AS an,
			CONCAT(COALESCE(pt.pname, ''), COALESCE(pt.fname, ''), ' ', COALESCE(pt.lname, '')) AS patient_name,
			TRIM(CAST(opr.icode AS CHAR)) AS icode,
			CONCAT(COALESCE(d.name, ''), ' ', COALESCE(d.strength, '')) AS drug_name,
			COALESCE(opr.qty, 0) AS qty,
			COALESCE(d.units, '') AS units,
			COALESCE(opr.unitprice, d.unitprice, 0) AS unitprice,
			COALESCE(opr.sum_price, 0) AS sum_price,
			COALESCE(NULLIF(opr.cost, 0), d.unitcost, 0) AS unitcost,
			COALESCE(p.name, '') AS pttype_name,
			TRIM(COALESCE(p.hipdata_code, '')) AS hipdata_code,
			TRIM(COALESCE(NULLIF(opr.paidst, ''), p.paidst, '')) AS paidst,
			TRIM(COALESCE(NULLIF(vs.pttype_in_chwpart, ''), NULLIF(ivs.pttype_in_chwpart, ''), '')) AS pttype_in_chwpart,
			TRIM(COALESCE(NULLIF(vs.hospmain, ''), NULLIF(o.hospmain, ''), NULLIF(io.hospmain, ''), '')) AS hospmain,
			TRIM(COALESCE(hc.chwpart, '')) AS hc_chwpart,
			TRIM(COALESCE(opr.doctor, '')) AS doctor_code,
			COALESCE(doc.name, opr.doctor, '') AS doctor_name
		FROM opitemrece opr
		LEFT JOIN patient pt ON pt.hn = opr.hn
		LEFT JOIN ovst o ON o.vn = opr.vn
		LEFT JOIN vn_stat vs ON vs.vn = opr.vn
		LEFT JOIN ipt ip ON ip.an = opr.an AND opr.an IS NOT NULL AND opr.an <> ''
		LEFT JOIN ovst io ON io.vn = ip.vn
		LEFT JOIN vn_stat ivs ON ivs.vn = ip.vn
		LEFT JOIN hospcode hc ON hc.hospcode = COALESCE(NULLIF(vs.hospmain, ''), NULLIF(o.hospmain, ''), NULLIF(io.hospmain, ''))
		LEFT JOIN pttype p ON p.pttype = COALESCE(NULLIF(opr.pttype, ''), NULLIF(ip.pttype, ''), o.pttype)
		LEFT JOIN drugitems d ON d.icode = opr.icode
		LEFT JOIN doctor doc ON doc.code = opr.doctor
		WHERE opr.rxdate BETWEEN ? AND ?
		  AND opr.icode IN (%s)
		  AND COALESCE(opr.qty, 0) <> 0
		ORDER BY opr.rxdate DESC, opr.rxtime DESC, opr.item_no ASC
	`, placeholders)

	rows, err := db.Query(query, args...)
	if err != nil {
		return nil, fmt.Errorf("query opoh drug records: %w", err)
	}
	defer rows.Close()

	svcFilter := strings.ToUpper(strings.TrimSpace(p.ServiceType))
	ptFilter := strings.ToLower(strings.TrimSpace(p.PttypeGroup))
	docFilter := strings.ToUpper(strings.TrimSpace(p.DoctorFilter))
	searchQ := strings.ToLower(strings.TrimSpace(p.Search))

	var all []OpohDrugRecordRow
	caseSet := make(map[string]struct{})

	for rows.Next() {
		var r OpohDrugRecordRow
		var hip, paidst, inChw, hospmain, hcChw, docCode sql.NullString
		var rxdate, rxtime, svcType, hn, vn, an, ptName, icode, dName, units, ptTypeName, docName sql.NullString
		var qty, unitprice, sumPrice, unitcost sql.NullFloat64
		if err := rows.Scan(
			&rxdate, &rxtime, &svcType, &hn, &vn, &an, &ptName,
			&icode, &dName, &qty, &units, &unitprice, &sumPrice, &unitcost,
			&ptTypeName, &hip, &paidst, &inChw, &hospmain, &hcChw, &docCode, &docName,
		); err != nil {
			return nil, fmt.Errorf("scan opoh drug record: %w", err)
		}

		st := strings.TrimSpace(svcType.String)
		if st != "IPD" {
			st = "OPD"
		}
		if svcFilter != "" && svcFilter != "ALL" && st != svcFilter {
			continue
		}

		ptGrp := classifyDrugPttypeGroup(hip.String, paidst.String, inChw.String, hospmain.String, hcChw.String, myChwpart, provSet)
		if ptFilter != "" && ptFilter != "all" && ptGrp != ptFilter {
			continue
		}

		isOpoh := "N"
		if opohDocCodes[strings.TrimSpace(docCode.String)] {
			isOpoh = "Y"
		}
		if docFilter == "OPOH" && isOpoh != "Y" {
			continue
		}
		if docFilter == "LOCAL" && isOpoh != "N" {
			continue
		}

		r = OpohDrugRecordRow{
			Rxdate:       strings.TrimSpace(rxdate.String),
			Rxtime:       strings.TrimSpace(rxtime.String),
			ServiceType:  st,
			HN:           strings.TrimSpace(hn.String),
			VN:           strings.TrimSpace(vn.String),
			AN:           strings.TrimSpace(an.String),
			PatientName:  strings.TrimSpace(ptName.String),
			Icode:        strings.TrimSpace(icode.String),
			DrugName:     strings.TrimSpace(dName.String),
			Qty:          math.Round(qty.Float64*100) / 100,
			Units:        strings.TrimSpace(units.String),
			Unitprice:    math.Round(unitprice.Float64*100) / 100,
			SumPrice:     math.Round(sumPrice.Float64*100) / 100,
			Unitcost:     math.Round(unitcost.Float64*100) / 100,
			SumCost:      math.Round(unitcost.Float64*qty.Float64*100) / 100,
			PttypeName:   strings.TrimSpace(ptTypeName.String),
			PttypeGroup:  ptGrp,
			DoctorName:   strings.TrimSpace(docName.String),
			IsOpohDoctor: isOpoh,
		}

		if searchQ != "" {
			hay := strings.ToLower(r.HN + " " + r.VN + " " + r.AN + " " + r.PatientName + " " + r.Icode + " " + r.DrugName + " " + r.DoctorName + " " + r.PttypeName)
			if !strings.Contains(hay, searchQ) {
				continue
			}
		}

		ck := r.AN
		if ck == "" {
			ck = r.VN
		}
		if ck != "" {
			caseSet[ck] = struct{}{}
		}
		result.Summary.TotalQty += r.Qty
		result.Summary.TotalPrice += r.SumPrice
		result.Summary.TotalCost += r.SumCost
		all = append(all, r)
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}

	result.Total = len(all)
	result.Summary.TotalRows = len(all)
	result.Summary.TotalCases = len(caseSet)
	result.Summary.TotalQty = math.Round(result.Summary.TotalQty*100) / 100
	result.Summary.TotalPrice = math.Round(result.Summary.TotalPrice*100) / 100
	result.Summary.TotalCost = math.Round(result.Summary.TotalCost*100) / 100

	offset := p.Offset
	if offset < 0 {
		offset = 0
	}
	limit := p.Limit
	if limit <= 0 {
		limit = 200
	}
	if offset < len(all) {
		end := offset + limit
		if end > len(all) {
			end = len(all)
		}
		result.Rows = all[offset:end]
	}

	return result, nil
}
