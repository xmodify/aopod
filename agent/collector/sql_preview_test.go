package collector

import (
	"testing"
)

func TestValidateReadOnlySql(t *testing.T) {
	allowed := []string{
		"SELECT * FROM ovst LIMIT 10",
		"  select vstdate, count(*) from ovst where vstdate = '2026-12-01';  ",
		"SELECT REPLACE(name, '-', '') AS clean_name FROM patient LIMIT 5",
		"SELECT 'DELETE FROM foo; DROP TABLE bar' AS txt",
		"/* comment */ SELECT 1 AS ok -- trailing comment",
		"SHOW COLUMNS FROM er_regist LIKE 'disposition_decision_datetime'",
		"WITH cte AS (SELECT 1 AS a) SELECT * FROM cte",
		"EXPLAIN SELECT * FROM ovst WHERE vstdate = '2026-12-01'",
		"DESC ovst",
		"SELECT * FROM ovst WHERE vstdate BETWEEN '2026-12-01' AND '2026-12-07' /* UPDATE note */",
	}
	for _, q := range allowed {
		if _, err := ValidateReadOnlySql(q); err != nil {
			t.Errorf("expected allowed SQL to pass, got err=%v for: %s", err, q)
		}
	}

	blocked := []string{
		"",
		"   ;  ",
		"DELETE FROM ovst WHERE vn = '123'",
		"UPDATE patient SET fname = 'x'",
		"INSERT INTO ovst (vn) VALUES ('1')",
		"DROP TABLE ovst",
		"ALTER TABLE ovst ADD x INT",
		"TRUNCATE TABLE ovst",
		"SELECT 1; SELECT 2",
		"SELECT 1; DROP TABLE ovst",
		"SELECT * FROM ovst INTO OUTFILE '/tmp/x.csv'",
		"SELECT LOAD_FILE('/etc/passwd')",
		"SELECT SLEEP(10)",
		"SELECT /*!50000 1 */",
		"REPLACE INTO ovst VALUES (1)",
		"LOAD DATA INFILE '/tmp/a' INTO TABLE ovst",
		"SET @x = 1",
		"CALL some_proc()",
	}
	for _, q := range blocked {
		if _, err := ValidateReadOnlySql(q); err == nil {
			t.Errorf("expected blocked SQL to fail, got nil error for: %s", q)
		}
	}
}

func TestValidateReadOnlySqlAllowsWaitingQueries(t *testing.T) {
	for _, q := range []string{
		defaultOpdQuery,
		defaultIpdQuery,
		defaultReferQuery,
		defaultOperationQuery,
		defaultBedTotalQuery,
		defaultBedDepQuery,
		v3StepsQuery(false),
		v3StepsQuery(true),
		xe4StepsQuery(false),
		xe4StepsQuery(true),
		xe4ServiceTimeQuery(false),
		waitingLabQuery(false),
		v3XrayQuery(false),
		waitingXrayQuery(false),
		erLevelQueryFor(true),
		erLevelQueryFor(false),
	} {
		if _, err := ValidateReadOnlySql(q); err != nil {
			t.Errorf("built-in query rejected by ValidateReadOnlySql: %v\n%.120s", err, q)
		}
	}
}
