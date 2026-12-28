<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SchemaUpgradeService
{
    /**
     * Build the SQL column definition snippet from JSON definition.
     */
    private function buildColumnSql($name, $colDef)
    {
        $sql = "`$name` " . $colDef['type'];
        
        if ($colDef['null'] === 'NO') {
            $sql .= " NOT NULL";
        } else {
            $sql .= " NULL";
        }
        
        if ($colDef['default'] !== null) {
            $defUpper = strtoupper($colDef['default']);
            if ($defUpper === 'CURRENT_TIMESTAMP' || $defUpper === 'CURRENT_TIMESTAMP()') {
                $sql .= " DEFAULT CURRENT_TIMESTAMP";
            } else {
                $sql .= " DEFAULT " . DB::getPdo()->quote($colDef['default']);
            }
        }
        
        if (!empty($colDef['extra'])) {
            $sql .= " " . $colDef['extra'];
        }
        
        return $sql;
    }

    /**
     * Run the upgrade process yielding progress status and messages.
     * 
     * @param callable $onProgress Callback function(int $percent, int $step, string $status, string $details, array $changes, array $seedsSummary)
     */
    public function upgrade(callable $onProgress)
    {
        $changes = [];
        $seedsSummary = [];

        $onProgress(5, 1, 'ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...', 'กำลังอ่านไฟล์โครงสร้างฐานข้อมูล...', [], []);

        $schemaPath = base_path('docs/extracted_schemas.json');
        if (!file_exists($schemaPath)) {
            $onProgress(10, 1, 'ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...', 'ไม่พบไฟล์ docs/extracted_schemas.json', [], []);
            return;
        }

        $jsonSchema = json_decode(file_get_contents($schemaPath), true);
        if (!$jsonSchema) {
            $onProgress(10, 1, 'ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...', 'ไฟล์ docs/extracted_schemas.json มีรูปแบบไม่ถูกต้อง', [], []);
            return;
        }

        // Exclude system tables from being dropped
        $excludeTables = ['migrations', 'sessions', 'personal_access_tokens', 'password_reset_tokens'];

        // Get current tables
        $dbName = config('database.connections.mysql.database');
        $tablesRaw = DB::select('SHOW TABLES');
        $dbTables = [];
        $key = "Tables_in_{$dbName}";
        foreach ($tablesRaw as $tableObj) {
            if (isset($tableObj->$key)) {
                $dbTables[] = $tableObj->$key;
            } else {
                $vars = get_object_vars($tableObj);
                $dbTables[] = reset($vars);
            }
        }

        // 0. Pre-migration data preservation: rename/copy clinic_department -> master_department before dropping obsolete tables
        if (in_array('clinic_department', $dbTables, true)
            && !in_array('master_department', $dbTables, true)
            && isset($jsonSchema['master_department'])
        ) {
            DB::statement("RENAME TABLE `clinic_department` TO `master_department`");
            $changes[] = "~ย้ายตาราง clinic_department -> master_department (คงข้อมูลจับคู่คลินิกเดิม)";
            $dbTables = array_values(array_diff($dbTables, ['clinic_department']));
            $dbTables[] = 'master_department';
        }

        // 1. Tables to drop (exist in DB but not in JSON)
        $tablesToDrop = array_diff($dbTables, array_keys($jsonSchema));
        $tablesToDrop = array_diff($tablesToDrop, $excludeTables);

        foreach ($tablesToDrop as $table) {
            $changes[] = "-ตาราง {$table}";
            DB::statement("DROP TABLE `$table`");
        }

        // 2. Tables to create (exist in JSON but not in DB)
        $tablesToCreate = array_diff(array_keys($jsonSchema), $dbTables);
        $totalToCreate = count($tablesToCreate);
        $createdCount = 0;

        foreach ($tablesToCreate as $table) {
            $createdCount++;
            $percent = 15 + (int)(($createdCount / max(1, $totalToCreate)) * 20); // 15% to 35%
            $onProgress($percent, 1, 'ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...', "กำลังสร้างตาราง {$table}...", $changes, []);

            $changes[] = "+ตาราง {$table}";
            $tableDef = $jsonSchema[$table];
            $colSqls = [];
            foreach ($tableDef['columns'] as $colName => $colDef) {
                $colSqls[] = $this->buildColumnSql($colName, $colDef);
            }

            // Include primary key in creation if defined
            $primaryKeyColumns = [];
            if (isset($tableDef['indexes']['PRIMARY'])) {
                $primaryKeyColumns = $tableDef['indexes']['PRIMARY']['columns'];
            }

            $createSql = "CREATE TABLE `$table` (\n  " . implode(",\n  ", $colSqls);
            if (!empty($primaryKeyColumns)) {
                $createSql .= ",\n  PRIMARY KEY (" . implode(", ", array_map(fn($c) => "`$c`", $primaryKeyColumns)) . ")";
            }
            $createSql .= "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

            DB::statement($createSql);

            // Add other indexes
            foreach ($tableDef['indexes'] as $indexName => $idxDef) {
                if ($indexName === 'PRIMARY') continue;
                $colsList = implode(", ", array_map(fn($c) => "`$c`", $idxDef['columns']));
                if ($idxDef['unique']) {
                    DB::statement("ALTER TABLE `$table` ADD UNIQUE `$indexName` ($colsList)");
                } else {
                    DB::statement("ALTER TABLE `$table` ADD INDEX `$indexName` ($colsList)");
                }
            }
        }

        // 3. Tables to modify (exist in both JSON and DB)
        $tablesToCompare = array_intersect(array_keys($jsonSchema), $dbTables);
        $totalToCompare = count($tablesToCompare);
        $comparedCount = 0;

        foreach ($tablesToCompare as $table) {
            $comparedCount++;
            $percent = 35 + (int)(($comparedCount / max(1, $totalToCompare)) * 30); // 35% to 65%
            
            // Get current columns
            $colsRaw = DB::select("SHOW FULL COLUMNS FROM `$table`");
            $dbColumns = [];
            foreach ($colsRaw as $col) {
                $dbColumns[$col->Field] = [
                    'type' => $col->Type,
                    'null' => $col->Null,
                    'key' => $col->Key,
                    'default' => $col->Default,
                    'extra' => $col->Extra
                ];
            }

            $jsonColumns = $jsonSchema[$table]['columns'];

            // Columns to Add
            $colsToAdd = array_diff(array_keys($jsonColumns), array_keys($dbColumns));
            foreach ($colsToAdd as $col) {
                $changes[] = "{$table}: +{$col}";
                $colDef = $jsonColumns[$col];
                $colSql = $this->buildColumnSql($col, $colDef);
                DB::statement("ALTER TABLE `$table` ADD $colSql");
            }

            // Columns to Drop
            $colsToDrop = array_diff(array_keys($dbColumns), array_keys($jsonColumns));
            foreach ($colsToDrop as $col) {
                $changes[] = "{$table}: -{$col}";
                DB::statement("ALTER TABLE `$table` DROP COLUMN `$col`");
            }

            // Columns to Modify
            $colsToCompare = array_intersect(array_keys($jsonColumns), array_keys($dbColumns));
            foreach ($colsToCompare as $col) {
                $jCol = $jsonColumns[$col];
                $dCol = $dbColumns[$col];

                $typeMismatched = strtolower(str_replace(' ', '', $jCol['type'])) !== strtolower(str_replace(' ', '', $dCol['type']));
                $nullMismatched = $jCol['null'] !== $dCol['null'];
                $defaultMismatched = $jCol['default'] !== $dCol['default'];
                $extraMismatched = $jCol['extra'] !== $dCol['extra'];

                if ($typeMismatched || $nullMismatched || $defaultMismatched || $extraMismatched) {
                    $changes[] = "{$table}: *{$col}";
                    $colSql = $this->buildColumnSql($col, $jCol);
                    DB::statement("ALTER TABLE `$table` MODIFY $colSql");
                }
            }

            // Sync Column Positions according to JSON schema order
            $colsCurrent = DB::select("SHOW FULL COLUMNS FROM `$table`");
            $currentOrder = array_map(fn($c) => $c->Field, $colsCurrent);
            $targetOrder = array_keys($jsonColumns);

            if ($currentOrder !== $targetOrder) {
                $prevCol = null;
                $hasReordered = false;
                foreach ($jsonColumns as $col => $colDef) {
                    $colsCurrent = DB::select("SHOW FULL COLUMNS FROM `$table`");
                    $currentOrder = array_map(fn($c) => $c->Field, $colsCurrent);
                    $currentIndex = array_search($col, $currentOrder);
                    $currentPrev = ($currentIndex !== false && $currentIndex > 0) ? $currentOrder[$currentIndex - 1] : null;

                    if ($currentPrev !== $prevCol) {
                        $colSql = $this->buildColumnSql($col, $colDef);
                        $posSql = $prevCol ? "AFTER `$prevCol`" : "FIRST";
                        DB::statement("ALTER TABLE `$table` MODIFY $colSql $posSql");
                        $hasReordered = true;
                    }
                    $prevCol = $col;
                }
                if ($hasReordered) {
                    $changes[] = "{$table}: จัดเรียงลำดับคอลัมน์";
                }
            }

            // Compare indexes
            $idxRaw = DB::select("SHOW INDEX FROM `$table`");
            $dbIndexes = [];
            foreach ($idxRaw as $idx) {
                $keyName = $idx->Key_name;
                if (!isset($dbIndexes[$keyName])) {
                    $dbIndexes[$keyName] = [
                        'unique' => $idx->Non_unique == 0,
                        'columns' => []
                    ];
                }
                $dbIndexes[$keyName]['columns'][] = $idx->Column_name;
            }

            $jsonIndexes = $jsonSchema[$table]['indexes'];

            // Drop removed indexes
            $idxsToDrop = array_diff(array_keys($dbIndexes), array_keys($jsonIndexes));
            foreach ($idxsToDrop as $idxName) {
                if ($idxName === 'PRIMARY') {
                    DB::statement("ALTER TABLE `$table` DROP PRIMARY KEY");
                } else {
                    DB::statement("ALTER TABLE `$table` DROP INDEX `$idxName`");
                }
            }

            // Add new or modified indexes
            foreach ($jsonIndexes as $idxName => $jIdx) {
                $shouldCreate = false;
                if (!isset($dbIndexes[$idxName])) {
                    $shouldCreate = true;
                } else {
                    $dIdx = $dbIndexes[$idxName];
                    if ($jIdx['unique'] !== $dIdx['unique'] || $jIdx['columns'] !== $dIdx['columns']) {
                        if ($idxName === 'PRIMARY') {
                            DB::statement("ALTER TABLE `$table` DROP PRIMARY KEY");
                        } else {
                            DB::statement("ALTER TABLE `$table` DROP INDEX `$idxName`");
                        }
                        $shouldCreate = true;
                    }
                }

                if ($shouldCreate) {
                    $colsList = implode(", ", array_map(fn($c) => "`$c`", $jIdx['columns']));
                    if ($idxName === 'PRIMARY') {
                        DB::statement("ALTER TABLE `$table` ADD PRIMARY KEY ($colsList)");
                    } elseif ($jIdx['unique']) {
                        DB::statement("ALTER TABLE `$table` ADD UNIQUE `$idxName` ($colsList)");
                    } else {
                        DB::statement("ALTER TABLE `$table` ADD INDEX `$idxName` ($colsList)");
                    }
                }
            }
        }

        // เข้ารหัส hospitals.token_api เดิมที่ยังเป็น plaintext (idempotent และไม่ double-encrypt หาก APP_KEY ไม่ตรง)
        if (Schema::hasTable('hospitals') && Schema::hasColumn('hospitals', 'token_api')) {
            $plainRows = DB::table('hospitals')
                ->whereNotNull('token_api')
                ->where('token_api', '!=', '')
                ->get(['id', 'token_api']);
            $encryptedCount = 0;
            $unreadableTokens = 0;
            foreach ($plainRows as $row) {
                if (!\App\Models\Hospital::isEncryptedToken($row->token_api)) {
                    DB::table('hospitals')
                        ->where('id', $row->id)
                        ->update(['token_api' => Crypt::encryptString($row->token_api)]);
                    $encryptedCount++;
                } else {
                    try {
                        Crypt::decryptString($row->token_api);
                    } catch (DecryptException) {
                        $unreadableTokens++;
                    }
                }
            }
            if ($encryptedCount > 0) {
                $changes[] = "hospitals: เข้ารหัส token_api ({$encryptedCount} รายการ)";
            }
            if ($unreadableTokens > 0) {
                Log::warning('SchemaUpgradeService skipped unreadable encrypted hospitals.token_api (APP_KEY mismatch?)', [
                    'count' => $unreadableTokens,
                ]);
                $changes[] = "hospitals: ข้าม token_api ที่เข้ารหัสด้วย APP_KEY อื่น ({$unreadableTokens} รายการ) เพื่อป้องกันการเข้ารหัสซ้ำ";
            }
        }

        // เข้ารหัส secret keys ใน main_setting ที่ยังเป็น plaintext (idempotent และไม่ double-encrypt หาก APP_KEY ไม่ตรง)
        if (Schema::hasTable('main_setting')) {
            $secretRows = DB::table('main_setting')
                ->whereIn('name', \App\Models\MainSetting::SECRET_KEYS)
                ->whereNotNull('value')
                ->where('value', '!=', '')
                ->get(['name', 'value']);
            $encSecrets = 0;
            $unreadableSecrets = [];
            foreach ($secretRows as $row) {
                if (!\App\Models\MainSetting::isEncrypted($row->value)) {
                    DB::table('main_setting')
                        ->where('name', $row->name)
                        ->update(['value' => Crypt::encryptString($row->value)]);
                    $encSecrets++;
                } else {
                    try {
                        Crypt::decryptString($row->value);
                    } catch (DecryptException) {
                        $unreadableSecrets[] = $row->name;
                    }
                }
            }
            if ($encSecrets > 0) {
                $changes[] = "main_setting: เข้ารหัส secrets ({$encSecrets} รายการ)";
            }
            if (count($unreadableSecrets) > 0) {
                Log::warning('SchemaUpgradeService skipped unreadable encrypted main_setting secrets (APP_KEY mismatch?)', [
                    'keys' => $unreadableSecrets,
                ]);
                $changes[] = 'main_setting: ข้าม secrets ที่เข้ารหัสด้วย APP_KEY อื่น (' . implode(', ', $unreadableSecrets) . ') เพื่อป้องกันการเข้ารหัสซ้ำ';
            }
        }

        // Complete Step 1
        $detailStep1 = 'ตรวจสอบโครงสร้างทุกตารางสำเร็จ';
        if (count($changes) > 0) {
            $detailStep1 .= ' (ปรับปรุง: ' . implode(', ', $changes) . ')';
        }
        $onProgress(70, 1, 'ขั้นตอนที่ 1/2: ตรวจสอบและอัปเกรดโครงสร้างตารางระบบทั้งหมด...', $detailStep1, $changes, []);

        // Start Step 2
        $onProgress(75, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน (ipd_bed_type, budget_year, main_setting, clinic_group)...', 'กำลังเริ่มนำเข้าข้อมูลพื้นฐาน...', $changes, []);

        // 4. Seeding Default Data
        $seedsPath = base_path('docs/default_seeds.json');
        if (!file_exists($seedsPath)) {
            $onProgress(100, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน...', 'ไม่พบไฟล์ docs/default_seeds.json', $changes, []);
            return;
        }

        $seeds = json_decode(file_get_contents($seedsPath), true);
        if (empty($seeds)) {
            $onProgress(100, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน...', 'ไม่มีข้อมูลตั้งต้นใน default_seeds.json', $changes, []);
            return;
        }

        // Import ipd_bed_type
        if (isset($seeds['ipd_bed_type']) && count($seeds['ipd_bed_type']) > 0) {
            $bedTypes = $seeds['ipd_bed_type'];
            $totalBeds = count($bedTypes);
            foreach ($bedTypes as $index => $row) {
                $subPercent = 75 + (int)(($index / $totalBeds) * 8); // 75% to 83%
                $onProgress($subPercent, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน (ipd_bed_type, budget_year, main_setting, clinic_group)...', "กำลังซิงค์ข้อมูลประเภทเตียง: {$row['bed_name']}...", $changes, []);
                
                DB::table('ipd_bed_type')->updateOrInsert(
                    ['bed_code' => $row['bed_code']],
                    $row
                );
            }
            $seedsSummary[] = "ipd_bed_type ({$totalBeds} รายการ)";
        }

        // Import budget_year
        if (isset($seeds['budget_year']) && count($seeds['budget_year']) > 0) {
            $budgetYears = $seeds['budget_year'];
            $totalYears = count($budgetYears);
            foreach ($budgetYears as $index => $row) {
                $subPercent = 83 + (int)(($index / $totalYears) * 8); // 83% to 91%
                $onProgress($subPercent, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน (ipd_bed_type, budget_year, main_setting, clinic_group)...', "กำลังซิงค์ข้อมูลปีงบประมาณ: {$row['LEAVE_YEAR_NAME']}...", $changes, []);
                
                DB::table('budget_year')->updateOrInsert(
                    ['LEAVE_YEAR_ID' => $row['LEAVE_YEAR_ID']],
                    $row
                );
            }
            $seedsSummary[] = "budget_year ({$totalYears} รายการ)";
        }

        // Import main_setting (Insert default keys if not exist)
        if (isset($seeds['main_setting']) && count($seeds['main_setting']) > 0) {
            $mainSettings = $seeds['main_setting'];
            $totalSettings = count($mainSettings);
            foreach ($mainSettings as $index => $row) {
                $subPercent = 91 + (int)(($index / $totalSettings) * 4); // 91% to 95%
                $onProgress($subPercent, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน...', "กำลังซิงค์ค่าตั้งค่าระบบ: {$row['name']}...", $changes, []);
                
                $exists = DB::table('main_setting')->where('name', $row['name'])->exists();
                if (!$exists) {
                    DB::table('main_setting')->insert([
                        'name' => $row['name'],
                        'value' => $row['value'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
            $seedsSummary[] = "main_setting ({$totalSettings} รายการ)";
        }

        // Import opoh_doctors (ทำเนียบแพทย์เฉพาะทางออกตรวจ รพช.)
        if (isset($seeds['opoh_doctors']) && count($seeds['opoh_doctors']) > 0 && Schema::hasTable('opoh_doctors')) {
            $doctors = $seeds['opoh_doctors'];
            $totalDocs = count($doctors);
            $insertedDocs = 0;
            foreach ($doctors as $index => $doc) {
                $subPercent = 95 + (int)(($index / max(1, $totalDocs)) * 4); // 95% to 99%
                $onProgress($subPercent, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐาน...', "กำลังซิงค์ทำเนียบแพทย์ OPOH: {$doc['doctor_name']}...", $changes, []);

                // Match existing doctor by CID or (fname + lname)
                $exists = false;
                if (!empty($doc['cid'])) {
                    $exists = DB::table('opoh_doctors')->where('cid', $doc['cid'])->exists();
                }
                if (!$exists) {
                    $exists = DB::table('opoh_doctors')->where('fname', $doc['fname'])->where('lname', $doc['lname'])->exists();
                }

                if (!$exists) {
                    $row = $doc;
                    $row['created_at'] = now();
                    $row['updated_at'] = now();
                    DB::table('opoh_doctors')->insert($row);
                    $insertedDocs++;
                }
            }
            $seedsSummary[] = "opoh_doctors ({$totalDocs} ท่าน" . ($insertedDocs > 0 ? ", เพิ่มใหม่ {$insertedDocs}" : "") . ")";
        }

        // Import clinic_group (เฉพาะตอนตารางยังว่าง เพื่อไม่เพิ่มคลินิกที่ผู้ดูแลลบไปแล้วกลับมา)
        if (!empty($seeds['clinic_group']) && Schema::hasTable('clinic_group') && !DB::table('clinic_group')->exists()) {
            foreach ($seeds['clinic_group'] as $row) {
                DB::table('clinic_group')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
            }
            $seedsSummary[] = 'clinic_group (' . count($seeds['clinic_group']) . ' รายการ)';
        }

        // Import opoh_specialties (เฉพาะตอนตารางยังว่าง เพื่อไม่ทับสาขาที่ผู้ดูแลปรับแก้เอง)
        if (!empty($seeds['opoh_specialties']) && Schema::hasTable('opoh_specialties') && !DB::table('opoh_specialties')->exists()) {
            foreach ($seeds['opoh_specialties'] as $row) {
                DB::table('opoh_specialties')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
            }
            $seedsSummary[] = 'opoh_specialties (' . count($seeds['opoh_specialties']) . ' รายการ)';
        }

        // Complete Step 2 & Finish
        $onProgress(100, 2, 'ขั้นตอนที่ 2/2: นำเข้า/ซิงค์ข้อมูลพื้นฐานสำเร็จ', 'นำเข้าข้อมูลพื้นฐานสำเร็จ', $changes, $seedsSummary);
    }
}
