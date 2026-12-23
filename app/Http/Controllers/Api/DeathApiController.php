<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Death;
use App\Models\Hospital;
use Illuminate\Http\Request;

class DeathApiController extends Controller
{
    /**
     * Retrieve death data for hospitals.
     */
    public function getDeathData(Request $request)
    {
        // Get token from Authorization header or request body
        $token = $request->header('Authorization') ?? $request->input('token');
        if ($token) {
            if (str_starts_with($token, 'Bearer ')) {
                $token = substr($token, 7);
            }
        }

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Token is required in Authorization header (Bearer token) or request body'
            ], 401);
        }

        // Validate token via Sanctum hashed personal_access_tokens first
        $hospital = null;
        $accessToken = \Laravel\Sanctum\PersonalAccessToken::findToken($token);
        if ($accessToken
            && $accessToken->tokenable instanceof Hospital
            && $accessToken->tokenable->is_active
            && ($accessToken->can('death:read') || $accessToken->can('ingest'))) {
            $hospital = $accessToken->tokenable;
        }

        // Backward-compatible fallback: compare decrypted token_api in constant time
        if (!$hospital) {
            $activeHospitals = Hospital::where('is_active', true)->get();
            foreach ($activeHospitals as $candidate) {
                $stored = $candidate->getDecryptedTokenApi();
                if ($stored !== null && $stored !== '' && hash_equals($stored, $token)) {
                    $hospital = $candidate;
                    break;
                }
            }
        }

        // Fallback to Sanctum auth if needed
        if (!$hospital && auth('sanctum')->check()) {
            $authUser = auth('sanctum')->user();
            if ($authUser instanceof Hospital
                && $authUser->is_active
                && ($authUser->tokenCan('death:read') || $authUser->tokenCan('ingest'))) {
                $hospital = $authUser;
            }
        }

        if (!$hospital) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Invalid token or inactive hospital'
            ], 401);
        }

        // Fetch all death records
        $deaths = Death::orderBy('id', 'desc')->get();

        return response()->json([
            'success' => true,
            'hospital' => [
                'hospcode' => $hospital->hospcode,
                'name' => $hospital->name,
            ],
            'count' => $deaths->count(),
            'data' => $deaths
        ], 200);
    }
}
