package collector

import (
	"database/sql"
	"fmt"
	"strings"
)

// MasterDepartmentRecord แทนแถวข้อมูลห้องตรวจ (kskdepartment -> master_department)
type MasterDepartmentRecord struct {
	Depcode    string `json:"depcode"`
	Depname    string `json:"depname"`
	Spclty     string `json:"spclty"`
	ProvisCode string `json:"provis_code"`
}

// MasterDrugitemRecord แทนแถวข้อมูลรายการยา (drugitems -> master_drugitems)
type MasterDrugitemRecord struct {
	Icode          string  `json:"icode"`
	Name           string  `json:"name"`
	Genericname    string  `json:"genericname"`
	Dosageform     string  `json:"dosageform"`
	Strength       string  `json:"strength"`
	Units          string  `json:"units"`
	Packsize       string  `json:"packsize"`
	Unitprice      float64 `json:"unitprice"`
	Unitcost       float64 `json:"unitcost"`
	Income         string  `json:"income"`
	Tmtid          string  `json:"tmtid"`
	Did            string  `json:"did"`
	Ised           string  `json:"ised"`
	ProvisUnitCode string  `json:"provis_unit_code"`
	SksDrugCode    string  `json:"sks_drug_code"`
}

// MasterLabitemRecord แทนแถวข้อมูล Lab & Lab Profile (lab_items + lab_items_sub_group -> master_labitems)
type MasterLabitemRecord struct {
	ItemType      string  `json:"item_type"` // "ITEM" or "PROFILE"
	Lccode        string  `json:"lccode"`
	Icode         string  `json:"icode"`
	Name          string  `json:"name"`
	Unit          string  `json:"unit"`
	Unitprice     float64 `json:"unitprice"`
	LabGroupCode  string  `json:"lab_group_code"`
	LabGroupName  string  `json:"lab_group_name"`
	Specimen      string  `json:"specimen"`
	Tmlt          string  `json:"tmlt"`
	Loinc         string  `json:"loinc"`
	Cscode        string  `json:"cscode"`
	ProvisLabcode string  `json:"provis_labcode"`
	Billgroup     string  `json:"billgroup"`
}

// MasterPttypeRecord แทนแถวข้อมูลสิทธิการรักษา (pttype -> master_pttype)
type MasterPttypeRecord struct {
	Pttype        string `json:"pttype"`
	Name          string `json:"name"`
	Pcode         string `json:"pcode"`
	HipdataCode   string `json:"hipdata_code"`
	NhsoCode      string `json:"nhso_code"`
	PttypeStdCode string `json:"pttype_std_code"`
	ProvisCode    string `json:"provis_code"`
	Paidst        string `json:"paidst"`
}

// MasterDoctorRecord แทนแถวข้อมูลแพทย์/ผู้ให้บริการ (doctor -> master_doctor)
type MasterDoctorRecord struct {
	Code             string `json:"code"`
	Name             string `json:"name"`
	Pname            string `json:"pname"`
	Fname            string `json:"fname"`
	Lname            string `json:"lname"`
	Cid              string `json:"cid"`
	Licenseno        string `json:"licenseno"`
	Spclty           string `json:"spclty"`
	PositionID       string `json:"position_id"`
	PositionName     string `json:"position_name"`
	ProviderTypeCode string `json:"provider_type_code"`
}

// getTableColumns คืนชุดรายชื่อคอลัมน์ (lowercase) ของตารางในฐาน HOSxP ปัจจุบัน
// ใช้ตรวจสอบก่อนสร้าง SQL เพื่อรองรับ HOSxP v3 และ XE4 โดยไม่เกิด Unknown column
func getTableColumns(db *sql.DB, tableName string) (map[string]bool, error) {
	rows, err := db.Query(
		`SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?`,
		tableName,
	)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	cols := make(map[string]bool)
	for rows.Next() {
		var name string
		if err := rows.Scan(&name); err == nil {
			cols[strings.ToLower(strings.TrimSpace(name))] = true
		}
	}
	return cols, rows.Err()
}

func colOrEmpty(cols map[string]bool, alias, col string) string {
	if cols[strings.ToLower(col)] {
		if alias != "" {
			return fmt.Sprintf("COALESCE(CAST(%s.%s AS CHAR), '')", alias, col)
		}
		return fmt.Sprintf("COALESCE(CAST(%s AS CHAR), '')", col)
	}
	return "''"
}

func numOrZero(cols map[string]bool, alias, col string) string {
	if cols[strings.ToLower(col)] {
		if alias != "" {
			return fmt.Sprintf("COALESCE(%s.%s, 0)", alias, col)
		}
		return fmt.Sprintf("COALESCE(%s, 0)", col)
	}
	return "0"
}

func coalesceCols(parts []string) string {
	var valid []string
	for _, p := range parts {
		if p != "" && p != "''" {
			valid = append(valid, fmt.Sprintf("NULLIF(TRIM(%s), '')", p))
		}
	}
	if len(valid) == 0 {
		return "''"
	}
	return fmt.Sprintf("COALESCE(%s, '')", strings.Join(valid, ", "))
}

// CollectMasterDepartments ดึงรายชื่อห้องตรวจ Active จาก kskdepartment (+ spclty.provis_code)
func CollectMasterDepartments(db *sql.DB) ([]MasterDepartmentRecord, error) {
	cols, err := getTableColumns(db, "kskdepartment")
	if err != nil {
		return nil, fmt.Errorf("inspect kskdepartment: %w", err)
	}
	if len(cols) == 0 {
		return nil, fmt.Errorf("ไม่พบตาราง kskdepartment")
	}

	spCols, _ := getTableColumns(db, "spclty")
	joinSpclty := ""
	provisExpr := "''"
	if cols["spclty"] && spCols["spclty"] {
		joinSpclty = "LEFT JOIN spclty s ON s.spclty = k.spclty"
		if spCols["provis_code"] {
			provisExpr = "COALESCE(CAST(s.provis_code AS CHAR), '')"
		}
	}

	where := []string{"k.depcode IS NOT NULL", "TRIM(k.depcode) <> ''"}
	if cols["department_active"] {
		where = append(where, "k.department_active = 'Y'")
	} else if cols["active_status"] {
		where = append(where, "k.active_status = 'Y'")
	}

	query := fmt.Sprintf(`
		SELECT
			TRIM(CAST(k.depcode AS CHAR)) AS depcode,
			%s AS depname,
			%s AS spclty,
			%s AS provis_code
		FROM kskdepartment k
		%s
		WHERE %s
		ORDER BY k.depcode
	`,
		colOrEmpty(cols, "k", "department"),
		colOrEmpty(cols, "k", "spclty"),
		provisExpr,
		joinSpclty,
		strings.Join(where, " AND "),
	)

	rows, err := db.Query(query)
	if err != nil {
		return nil, fmt.Errorf("query kskdepartment: %w", err)
	}
	defer rows.Close()

	var result []MasterDepartmentRecord
	for rows.Next() {
		var r MasterDepartmentRecord
		if err := rows.Scan(&r.Depcode, &r.Depname, &r.Spclty, &r.ProvisCode); err != nil {
			return nil, fmt.Errorf("scan kskdepartment: %w", err)
		}
		r.Depcode = strings.TrimSpace(r.Depcode)
		r.Depname = strings.TrimSpace(r.Depname)
		r.Spclty = strings.TrimSpace(r.Spclty)
		r.ProvisCode = strings.TrimSpace(r.ProvisCode)
		if r.Depcode != "" {
			result = append(result, r)
		}
	}
	return result, rows.Err()
}

// CollectMasterDrugitems ดึงรายการยา Active จาก drugitems (พร้อม TMT, รหัส 24 หลัก, หน่วย 43 แฟ้ม)
func CollectMasterDrugitems(db *sql.DB) ([]MasterDrugitemRecord, error) {
	cols, err := getTableColumns(db, "drugitems")
	if err != nil {
		return nil, fmt.Errorf("inspect drugitems: %w", err)
	}
	if len(cols) == 0 {
		return nil, fmt.Errorf("ไม่พบตาราง drugitems")
	}

	where := []string{"d.icode IS NOT NULL", "TRIM(d.icode) <> ''"}
	if cols["istatus"] {
		where = append(where, "d.istatus = 'Y'")
	} else if cols["active_status"] {
		where = append(where, "d.active_status = 'Y'")
	}

	tmtExpr := coalesceCols([]string{
		colOrEmpty(cols, "d", "tmt_tp_code"),
		colOrEmpty(cols, "d", "tpu_code_list"),
		colOrEmpty(cols, "d", "ttmt_code"),
		colOrEmpty(cols, "d", "sks_drug_code"),
	})

	isedExpr := coalesceCols([]string{
		colOrEmpty(cols, "d", "drugaccount"),
		colOrEmpty(cols, "d", "ised"),
	})

	query := fmt.Sprintf(`
		SELECT
			TRIM(CAST(d.icode AS CHAR)) AS icode,
			%s AS name,
			%s AS genericname,
			%s AS dosageform,
			%s AS strength,
			%s AS units,
			%s AS packsize,
			%s AS unitprice,
			%s AS unitcost,
			%s AS income,
			%s AS tmtid,
			%s AS did,
			%s AS ised,
			%s AS provis_unit_code,
			%s AS sks_drug_code
		FROM drugitems d
		WHERE %s
		ORDER BY d.icode
	`,
		colOrEmpty(cols, "d", "name"),
		colOrEmpty(cols, "d", "generic_name"),
		colOrEmpty(cols, "d", "dosageform"),
		colOrEmpty(cols, "d", "strength"),
		colOrEmpty(cols, "d", "units"),
		colOrEmpty(cols, "d", "packqty"),
		numOrZero(cols, "d", "unitprice"),
		numOrZero(cols, "d", "unitcost"),
		colOrEmpty(cols, "d", "income"),
		tmtExpr,
		colOrEmpty(cols, "d", "did"),
		isedExpr,
		colOrEmpty(cols, "d", "provis_medication_unit_code"),
		colOrEmpty(cols, "d", "sks_drug_code"),
		strings.Join(where, " AND "),
	)

	rows, err := db.Query(query)
	if err != nil {
		return nil, fmt.Errorf("query drugitems: %w", err)
	}
	defer rows.Close()

	var result []MasterDrugitemRecord
	for rows.Next() {
		var r MasterDrugitemRecord
		if err := rows.Scan(
			&r.Icode, &r.Name, &r.Genericname, &r.Dosageform, &r.Strength,
			&r.Units, &r.Packsize, &r.Unitprice, &r.Unitcost, &r.Income,
			&r.Tmtid, &r.Did, &r.Ised, &r.ProvisUnitCode, &r.SksDrugCode,
		); err != nil {
			return nil, fmt.Errorf("scan drugitems: %w", err)
		}
		r.Icode = strings.TrimSpace(r.Icode)
		r.Name = strings.TrimSpace(r.Name)
		r.Genericname = strings.TrimSpace(r.Genericname)
		r.Tmtid = strings.TrimSpace(r.Tmtid)
		r.Did = strings.TrimSpace(r.Did)
		if r.Icode != "" {
			result = append(result, r)
		}
	}
	return result, rows.Err()
}

// CollectMasterLabitems ดึงรายการ Lab (lab_items) และ Lab Profile (lab_items_sub_group) เฉพาะ Active พร้อม TMLT/LOINC/CSCODE
func CollectMasterLabitems(db *sql.DB) ([]MasterLabitemRecord, error) {
	liCols, err := getTableColumns(db, "lab_items")
	if err != nil {
		return nil, fmt.Errorf("inspect lab_items: %w", err)
	}
	if len(liCols) == 0 {
		return nil, fmt.Errorf("ไม่พบตาราง lab_items")
	}

	grpCols, _ := getTableColumns(db, "lab_items_group")
	ndCols, _ := getTableColumns(db, "nondrugitems")
	spCols, _ := getTableColumns(db, "lab_specimen_items")

	var result []MasterLabitemRecord

	// --- Part 1: Single Lab Items (lab_items) ---
	{
		var joins []string
		grpNameExpr := "''"
		if liCols["lab_items_group"] && grpCols["lab_items_group_code"] && grpCols["lab_items_group_name"] {
			joins = append(joins, "LEFT JOIN lab_items_group g ON g.lab_items_group_code = li.lab_items_group")
			grpNameExpr = "COALESCE(CAST(g.lab_items_group_name AS CHAR), '')"
		}

		ndJoin := false
		if liCols["icode"] && ndCols["icode"] {
			joins = append(joins, "LEFT JOIN nondrugitems n ON n.icode = li.icode")
			ndJoin = true
		}

		specExpr := "''"
		if liCols["specimen_code"] && spCols["specimen_code"] && spCols["specimen_name"] {
			joins = append(joins, "LEFT JOIN lab_specimen_items sp ON sp.specimen_code = li.specimen_code")
			specExpr = "COALESCE(CAST(sp.specimen_name AS CHAR), '')"
		} else if liCols["specimen_code"] {
			specExpr = colOrEmpty(liCols, "li", "specimen_code")
		}

		tmltParts := []string{colOrEmpty(liCols, "li", "tmlt_code")}
		csParts := []string{colOrEmpty(liCols, "li", "cscode"), colOrEmpty(liCols, "li", "billcode")}
		billParts := []string{colOrEmpty(liCols, "li", "income")}
		priceExpr := numOrZero(liCols, "li", "service_price")

		if ndJoin {
			tmltParts = append(tmltParts, colOrEmpty(ndCols, "n", "sks_tmlt_code"))
			csParts = append(csParts, colOrEmpty(ndCols, "n", "billcode"))
			billParts = append(billParts, colOrEmpty(ndCols, "n", "income"))
			if !liCols["service_price"] && ndCols["price"] {
				priceExpr = numOrZero(ndCols, "n", "price")
			}
		}

		where := []string{"li.lab_items_code IS NOT NULL"}
		if liCols["active_status"] {
			where = append(where, "li.active_status = 'Y'")
		} else if liCols["status"] {
			where = append(where, "li.status = 'Y'")
		}

		query := fmt.Sprintf(`
			SELECT
				TRIM(CAST(li.lab_items_code AS CHAR)) AS lccode,
				%s AS icode,
				%s AS name,
				%s AS unit,
				%s AS unitprice,
				%s AS lab_group_code,
				%s AS lab_group_name,
				%s AS specimen,
				%s AS tmlt,
				%s AS loinc,
				%s AS cscode,
				%s AS provis_labcode,
				%s AS billgroup
			FROM lab_items li
			%s
			WHERE %s
			ORDER BY li.lab_items_code
		`,
			colOrEmpty(liCols, "li", "icode"),
			colOrEmpty(liCols, "li", "lab_items_name"),
			colOrEmpty(liCols, "li", "lab_items_unit"),
			priceExpr,
			colOrEmpty(liCols, "li", "lab_items_group"),
			grpNameExpr,
			specExpr,
			coalesceCols(tmltParts),
			colOrEmpty(liCols, "li", "loinc_code"),
			coalesceCols(csParts),
			colOrEmpty(liCols, "li", "provis_labcode"),
			coalesceCols(billParts),
			strings.Join(joins, "\n"),
			strings.Join(where, " AND "),
		)

		rows, err := db.Query(query)
		if err != nil {
			return nil, fmt.Errorf("query lab_items: %w", err)
		}
		for rows.Next() {
			var r MasterLabitemRecord
			r.ItemType = "ITEM"
			if err := rows.Scan(
				&r.Lccode, &r.Icode, &r.Name, &r.Unit, &r.Unitprice,
				&r.LabGroupCode, &r.LabGroupName, &r.Specimen,
				&r.Tmlt, &r.Loinc, &r.Cscode, &r.ProvisLabcode, &r.Billgroup,
			); err != nil {
				rows.Close()
				return nil, fmt.Errorf("scan lab_items: %w", err)
			}
			r.Lccode = strings.TrimSpace(r.Lccode)
			r.Name = strings.TrimSpace(r.Name)
			r.Tmlt = strings.TrimSpace(r.Tmlt)
			if r.Lccode != "" {
				result = append(result, r)
			}
		}
		if err := rows.Err(); err != nil {
			rows.Close()
			return nil, err
		}
		rows.Close()
	}

	// --- Part 2: Lab Profiles (lab_items_sub_group) ---
	sgCols, _ := getTableColumns(db, "lab_items_sub_group")
	if len(sgCols) > 0 && sgCols["lab_items_sub_group_code"] {
		var joins []string
		grpNameExpr := "''"
		if sgCols["lab_items_group"] && grpCols["lab_items_group_code"] && grpCols["lab_items_group_name"] {
			joins = append(joins, "LEFT JOIN lab_items_group g ON g.lab_items_group_code = sg.lab_items_group")
			grpNameExpr = "COALESCE(CAST(g.lab_items_group_name AS CHAR), '')"
		}

		ndJoin := false
		if sgCols["icode"] && ndCols["icode"] {
			joins = append(joins, "LEFT JOIN nondrugitems n ON n.icode = sg.icode")
			ndJoin = true
		}

		tmltParts := []string{colOrEmpty(sgCols, "sg", "tmlt_code")}
		csParts := []string{colOrEmpty(sgCols, "sg", "cscode"), colOrEmpty(sgCols, "sg", "billcode")}
		billParts := []string{colOrEmpty(sgCols, "sg", "income")}
		priceExpr := numOrZero(sgCols, "sg", "service_price")

		if ndJoin {
			tmltParts = append(tmltParts, colOrEmpty(ndCols, "n", "sks_tmlt_code"))
			csParts = append(csParts, colOrEmpty(ndCols, "n", "billcode"))
			billParts = append(billParts, colOrEmpty(ndCols, "n", "income"))
			if !sgCols["service_price"] && ndCols["price"] {
				priceExpr = numOrZero(ndCols, "n", "price")
			}
		}

		where := []string{"sg.lab_items_sub_group_code IS NOT NULL"}
		if sgCols["active_status"] {
			where = append(where, "sg.active_status = 'Y'")
		} else if sgCols["status"] {
			where = append(where, "sg.status = 'Y'")
		} else if ndJoin && ndCols["istatus"] {
			where = append(where, "(n.istatus = 'Y' OR n.icode IS NULL)")
		}

		query := fmt.Sprintf(`
			SELECT
				TRIM(CAST(sg.lab_items_sub_group_code AS CHAR)) AS lccode,
				%s AS icode,
				%s AS name,
				%s AS unitprice,
				%s AS lab_group_code,
				%s AS lab_group_name,
				%s AS tmlt,
				%s AS loinc,
				%s AS cscode,
				%s AS billgroup
			FROM lab_items_sub_group sg
			%s
			WHERE %s
			ORDER BY sg.lab_items_sub_group_code
		`,
			colOrEmpty(sgCols, "sg", "icode"),
			colOrEmpty(sgCols, "sg", "lab_items_sub_group_name"),
			priceExpr,
			colOrEmpty(sgCols, "sg", "lab_items_group"),
			grpNameExpr,
			coalesceCols(tmltParts),
			colOrEmpty(sgCols, "sg", "loinc_code"),
			coalesceCols(csParts),
			coalesceCols(billParts),
			strings.Join(joins, "\n"),
			strings.Join(where, " AND "),
		)

		rows, err := db.Query(query)
		if err == nil {
			for rows.Next() {
				var r MasterLabitemRecord
				r.ItemType = "PROFILE"
				if err := rows.Scan(
					&r.Lccode, &r.Icode, &r.Name, &r.Unitprice,
					&r.LabGroupCode, &r.LabGroupName,
					&r.Tmlt, &r.Loinc, &r.Cscode, &r.Billgroup,
				); err != nil {
					rows.Close()
					return nil, fmt.Errorf("scan lab_items_sub_group: %w", err)
				}
				r.Lccode = strings.TrimSpace(r.Lccode)
				r.Name = strings.TrimSpace(r.Name)
				r.Tmlt = strings.TrimSpace(r.Tmlt)
				if r.Lccode != "" {
					result = append(result, r)
				}
			}
			rows.Close()
		}
	}

	return result, nil
}

// CollectMasterPttypes ดึงสิทธิการรักษา Active จาก pttype (+ provis_instype)
func CollectMasterPttypes(db *sql.DB) ([]MasterPttypeRecord, error) {
	cols, err := getTableColumns(db, "pttype")
	if err != nil {
		return nil, fmt.Errorf("inspect pttype: %w", err)
	}
	if len(cols) == 0 {
		return nil, fmt.Errorf("ไม่พบตาราง pttype")
	}

	piCols, _ := getTableColumns(db, "provis_instype")
	joinPi := ""
	provisExpr := "''"
	if cols["nhso_code"] && piCols["code"] {
		joinPi = "LEFT JOIN provis_instype pi ON pi.code = p.nhso_code"
		provisExpr = coalesceCols([]string{
			colOrEmpty(piCols, "pi", "pttype_std_code"),
			colOrEmpty(piCols, "pi", "code"),
		})
	}

	where := []string{"p.pttype IS NOT NULL", "TRIM(p.pttype) <> ''"}
	if cols["isuse"] {
		where = append(where, "p.isuse = 'Y'")
	} else if cols["active_status"] {
		where = append(where, "p.active_status = 'Y'")
	}

	query := fmt.Sprintf(`
		SELECT
			TRIM(CAST(p.pttype AS CHAR)) AS pttype,
			%s AS name,
			%s AS pcode,
			%s AS hipdata_code,
			%s AS nhso_code,
			%s AS pttype_std_code,
			%s AS provis_code,
			%s AS paidst
		FROM pttype p
		%s
		WHERE %s
		ORDER BY p.pttype
	`,
		colOrEmpty(cols, "p", "name"),
		colOrEmpty(cols, "p", "pcode"),
		colOrEmpty(cols, "p", "hipdata_code"),
		colOrEmpty(cols, "p", "nhso_code"),
		colOrEmpty(cols, "p", "pttype_std_code"),
		provisExpr,
		colOrEmpty(cols, "p", "paidst"),
		joinPi,
		strings.Join(where, " AND "),
	)

	rows, err := db.Query(query)
	if err != nil {
		return nil, fmt.Errorf("query pttype: %w", err)
	}
	defer rows.Close()

	var result []MasterPttypeRecord
	for rows.Next() {
		var r MasterPttypeRecord
		if err := rows.Scan(
			&r.Pttype, &r.Name, &r.Pcode, &r.HipdataCode,
			&r.NhsoCode, &r.PttypeStdCode, &r.ProvisCode, &r.Paidst,
		); err != nil {
			return nil, fmt.Errorf("scan pttype: %w", err)
		}
		r.Pttype = strings.TrimSpace(r.Pttype)
		r.Name = strings.TrimSpace(r.Name)
		if r.Pttype != "" {
			result = append(result, r)
		}
	}
	return result, rows.Err()
}

// CollectMasterDoctors ดึงรายชื่อแพทย์/ผู้ให้บริการ Active จาก doctor (+ doctor_position)
func CollectMasterDoctors(db *sql.DB) ([]MasterDoctorRecord, error) {
	cols, err := getTableColumns(db, "doctor")
	if err != nil {
		return nil, fmt.Errorf("inspect doctor: %w", err)
	}
	if len(cols) == 0 {
		return nil, fmt.Errorf("ไม่พบตาราง doctor")
	}

	posCols, _ := getTableColumns(db, "doctor_position")
	joinPos := ""
	posNameExpr := "''"
	if cols["position_id"] && posCols["id"] && posCols["name"] {
		joinPos = "LEFT JOIN doctor_position dp ON dp.id = d.position_id"
		posNameExpr = "COALESCE(CAST(dp.name AS CHAR), '')"
	}

	where := []string{"d.code IS NOT NULL", "TRIM(d.code) <> ''"}
	if cols["active"] {
		where = append(where, "d.active = 'Y'")
	} else if cols["active_status"] {
		where = append(where, "d.active_status = 'Y'")
	}

	query := fmt.Sprintf(`
		SELECT
			TRIM(CAST(d.code AS CHAR)) AS code,
			%s AS name,
			%s AS pname,
			%s AS fname,
			%s AS lname,
			%s AS cid,
			%s AS licenseno,
			%s AS spclty,
			%s AS position_id,
			%s AS position_name,
			%s AS provider_type_code
		FROM doctor d
		%s
		WHERE %s
		ORDER BY d.code
	`,
		colOrEmpty(cols, "d", "name"),
		colOrEmpty(cols, "d", "pname"),
		colOrEmpty(cols, "d", "fname"),
		colOrEmpty(cols, "d", "lname"),
		colOrEmpty(cols, "d", "cid"),
		colOrEmpty(cols, "d", "licenseno"),
		colOrEmpty(cols, "d", "spclty"),
		colOrEmpty(cols, "d", "position_id"),
		posNameExpr,
		colOrEmpty(cols, "d", "provider_type_code"),
		joinPos,
		strings.Join(where, " AND "),
	)

	rows, err := db.Query(query)
	if err != nil {
		return nil, fmt.Errorf("query doctor: %w", err)
	}
	defer rows.Close()

	var result []MasterDoctorRecord
	for rows.Next() {
		var r MasterDoctorRecord
		if err := rows.Scan(
			&r.Code, &r.Name, &r.Pname, &r.Fname, &r.Lname,
			&r.Cid, &r.Licenseno, &r.Spclty, &r.PositionID, &r.PositionName,
			&r.ProviderTypeCode,
		); err != nil {
			return nil, fmt.Errorf("scan doctor: %w", err)
		}
		r.Code = strings.TrimSpace(r.Code)
		r.Name = strings.TrimSpace(r.Name)
		r.Cid = strings.TrimSpace(r.Cid)
		r.Licenseno = strings.TrimSpace(r.Licenseno)
		if r.Code != "" {
			result = append(result, r)
		}
	}
	return result, rows.Err()
}
