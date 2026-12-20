<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * บริการแปลงรหัส TMT (TPU / TP / GPU) ของรายการยาใน HOSxP เป็นรหัสมาตรฐานระดับ GPU (Generic Product Use)
 * ใช้ไฟล์อ้างอิงมาตรฐาน database/data/tmt_gpu_lookup.json.gz ที่จัดเก็บไว้ที่ส่วนกลาง
 */
class TmtGpuLookupService
{
    private static ?array $cache = null;

    private function load(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $path = database_path('data/tmt_gpu_lookup.json.gz');
        if (!is_file($path)) {
            return self::$cache = ['gpu_names' => [], 'tpu_to_gpu' => [], 'tp_to_gpu' => []];
        }

        $raw = @file_get_contents($path);
        if ($raw === false) {
            return self::$cache = ['gpu_names' => [], 'tpu_to_gpu' => [], 'tp_to_gpu' => []];
        }

        $json = @gzdecode($raw);
        $data = $json !== false ? json_decode($json, true) : null;

        return self::$cache = [
            'gpu_names'  => is_array($data['gpu_names'] ?? null) ? $data['gpu_names'] : [],
            'tpu_to_gpu' => is_array($data['tpu_to_gpu'] ?? null) ? $data['tpu_to_gpu'] : [],
            'tp_to_gpu'  => is_array($data['tp_to_gpu'] ?? null) ? $data['tp_to_gpu'] : [],
        ];
    }

    /**
     * แปลง sks_drug_code / tmtid เป็น [gpu_code, gpu_name]
     * ลำดับความแม่นยำ: sks_drug_code (TPU) -> tmtid (TPU) -> tmtid (GPU) -> tmtid (TP)
     */
    public function resolve(?string $sksDrugCode, ?string $tmtid): array
    {
        $map = $this->load();
        $sks = trim((string) ($sksDrugCode ?? ''));
        $tmt = trim((string) ($tmtid ?? ''));

        $gpu = null;
        if ($sks !== '' && isset($map['tpu_to_gpu'][$sks])) {
            $gpu = $map['tpu_to_gpu'][$sks];
        } elseif ($tmt !== '' && isset($map['tpu_to_gpu'][$tmt])) {
            $gpu = $map['tpu_to_gpu'][$tmt];
        } elseif ($tmt !== '' && isset($map['gpu_names'][$tmt])) {
            $gpu = $tmt;
        } elseif ($sks !== '' && isset($map['gpu_names'][$sks])) {
            $gpu = $sks;
        } elseif ($tmt !== '' && isset($map['tp_to_gpu'][$tmt])) {
            $gpu = $map['tp_to_gpu'][$tmt];
        } elseif ($sks !== '' && isset($map['tp_to_gpu'][$sks])) {
            $gpu = $map['tp_to_gpu'][$sks];
        }

        if ($gpu === null) {
            return ['gpu_code' => null, 'gpu_name' => null];
        }

        return [
            'gpu_code' => (string) $gpu,
            'gpu_name' => isset($map['gpu_names'][$gpu]) ? mb_substr((string) $map['gpu_names'][$gpu], 0, 255) : null,
        ];
    }

    public function getGpuName(?string $gpuCode): ?string
    {
        $code = trim((string) ($gpuCode ?? ''));
        if ($code === '') {
            return null;
        }
        $map = $this->load();
        return isset($map['gpu_names'][$code]) ? mb_substr((string) $map['gpu_names'][$code], 0, 255) : null;
    }

    public function searchGpu(string $q, int $limit = 15): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $map = $this->load();
        $ql = mb_strtolower($q);
        $out = [];
        foreach ($map['gpu_names'] as $code => $name) {
            if (str_contains((string) $code, $q) || str_contains(mb_strtolower((string) $name), $ql)) {
                $out[] = ['gpu_code' => (string) $code, 'gpu_name' => (string) $name];
                if (count($out) >= $limit) {
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * เติมค่า gpu_code / gpu_name ให้แถวใน master_drugitems ที่มี TMT/SKS แต่ยังไม่มี GPU
     */
    public function backfillMasterDrugitems(?string $hospcode = null, bool $force = false): int
    {
        if (!Schema::hasTable('master_drugitems') || !Schema::hasColumn('master_drugitems', 'gpu_code')) {
            return 0;
        }

        $query = DB::table('master_drugitems')
            ->where(function ($w) {
                $w->where(function ($a) {
                    $a->whereNotNull('sks_drug_code')->where('sks_drug_code', '!=', '');
                })->orWhere(function ($b) {
                    $b->whereNotNull('tmtid')->where('tmtid', '!=', '');
                });
            });

        if ($hospcode !== null && $hospcode !== '') {
            $query->where('hospcode', $hospcode);
        }

        if (!$force) {
            $query->where(function ($w) {
                $w->whereNull('gpu_code')->orWhere('gpu_code', '');
            });
        }

        $rows = $query->get(['hospcode', 'icode', 'sks_drug_code', 'tmtid', 'gpu_code', 'gpu_name']);
        if ($rows->isEmpty()) {
            return 0;
        }

        $updated = 0;
        foreach ($rows->chunk(300) as $chunk) {
            DB::transaction(function () use ($chunk, &$updated) {
                foreach ($chunk as $r) {
                    $res = $this->resolve($r->sks_drug_code, $r->tmtid);
                    if ($res['gpu_code'] === null) {
                        continue;
                    }
                    if ($r->gpu_code === $res['gpu_code'] && $r->gpu_name === $res['gpu_name']) {
                        continue;
                    }
                    DB::table('master_drugitems')
                        ->where('hospcode', $r->hospcode)
                        ->where('icode', $r->icode)
                        ->update([
                            'gpu_code' => $res['gpu_code'],
                            'gpu_name' => $res['gpu_name'],
                        ]);
                    $updated++;
                }
            });
        }

        return $updated;
    }
}
