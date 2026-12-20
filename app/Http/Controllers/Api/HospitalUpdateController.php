<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HospitalUpdateController extends Controller
{
    /**
     * POST /api/hospital_config (Deprecated)
     * ข้อมูลเตียงย้ายไปใช้ตาราง ipd_bed_dep แล้ว — คง endpoint ไว้ตอบ 200 OK เพื่อรองรับตัวส่งรุ่นเก่าไม่ให้ error
     */
    public function update(Request $request)
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'ok'         => true,
            'deprecated' => true,
            'message'    => 'Endpoint deprecated: bed snapshot is now synced via /api/ipd_bed_dep.',
            'results'    => [],
        ], 200);
    }
}
