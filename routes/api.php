<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\HospitalTokenController;
use App\Http\Controllers\Api\OpdController;
use App\Http\Controllers\Api\IpdController;
use App\Http\Controllers\Api\IpdBedDepController;
use App\Http\Controllers\Api\HospitalUpdateController;
use App\Http\Controllers\Api\ReferController;
use App\Http\Controllers\Api\OperationController;
use App\Http\Controllers\Api\ClaimController;

// Route::get('/hospitals/{hospcode}/tokens', [HospitalTokenController::class, 'index']);
//Route::post('/hospitals/{hospcode}/tokens', [HospitalTokenController::class, 'issue']);
    // http://1.179.128.29:3394/api/hospitals/00025/tokens
    // {
    // "name": "10987-ingest",
    // "abilities": ["ingest"]
    // }
// Route::delete('/hospitals/{hospcode}/tokens/{tokenId}', [HospitalTokenController::class, 'revoke']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/opd', [OpdController::class, 'opd']);
    Route::get('/opd', [OpdController::class, 'get_opd']);
    Route::post('/opd_waiting_time', [\App\Http\Controllers\Api\OpdWaitingTimeController::class, 'ingest']);
    Route::post('/ipd', [IpdController::class, 'ipd']);
    Route::get('/ipd', [IpdController::class, 'get_ipd']);
    Route::post('/refer', [ReferController::class, 'refer']);
    Route::get('/refer', [ReferController::class, 'get_refer']);
    Route::post('/operation', [OperationController::class, 'operation']);
    Route::get('/operation', [OperationController::class, 'get_operation']);
    Route::post('/ipd_bed_dep', [IpdBedDepController::class, 'ingest']);
    Route::get('/ipd_bed_dep', [IpdBedDepController::class, 'get']);
    Route::post('/hospital_config', [HospitalUpdateController::class, 'update']);

    // Claim Ingest APIs (รับข้อมูลจาก H-RiMS)
    Route::post('/claim/opd', [ClaimController::class, 'ingestOpd']);
    Route::get('/claim/opd', [ClaimController::class, 'getOpd']);
    Route::post('/claim/ipd', [ClaimController::class, 'ingestIpd']);
    Route::get('/claim/ipd', [ClaimController::class, 'getIpd']);

    // Agent Management APIs
    Route::post('/agent/verify', [\App\Http\Controllers\Api\AgentApiController::class, 'verifyToken']);
    Route::get('/agent/config', [\App\Http\Controllers\Api\AgentApiController::class, 'getConfig']);
    Route::post('/agent/heartbeat', [\App\Http\Controllers\Api\AgentApiController::class, 'heartbeat']);
    Route::post('/agent/task/complete', [\App\Http\Controllers\Api\AgentApiController::class, 'completeTask']);
    Route::post('/agent/aemr/poll-task', [\App\Http\Controllers\Api\AgentApiController::class, 'pollAemrTask']);
    Route::post('/agent/aemr/submit-result', [\App\Http\Controllers\Api\AgentApiController::class, 'submitAemrResult']);
    // OPOH Ingest & Doctor/Drug Roster API (requires valid hospital token)
    Route::get('/agent/opoh-doctors', [\App\Http\Controllers\Api\OpohApiController::class, 'getDoctors']);
    Route::get('/agent/opoh-drugs', [\App\Http\Controllers\Api\OpohApiController::class, 'getOpohDrugs']);
    Route::post('/opoh/opd', [\App\Http\Controllers\Api\OpohApiController::class, 'ingestOpd']);
    Route::post('/opoh/ipd', [\App\Http\Controllers\Api\OpohApiController::class, 'ingestIpd']);
    Route::post('/opoh/operation', [\App\Http\Controllers\Api\OpohApiController::class, 'ingestOperation']);
    Route::post('/opoh/income-categories', [\App\Http\Controllers\Api\OpohApiController::class, 'ingestIncomeCategories']);
    Route::post('/opoh/drug-usage', [\App\Http\Controllers\Api\OpohApiController::class, 'ingestDrugUsage']);

    // Master Data Ingest APIs (Active records from HOSxP -> master_*)
    Route::post('/master/departments', [\App\Http\Controllers\Api\MasterDataApiController::class, 'ingestDepartments']);
    Route::post('/master/drugitems', [\App\Http\Controllers\Api\MasterDataApiController::class, 'ingestDrugitems']);
    Route::post('/master/labitems', [\App\Http\Controllers\Api\MasterDataApiController::class, 'ingestLabitems']);
    Route::post('/master/pttypes', [\App\Http\Controllers\Api\MasterDataApiController::class, 'ingestPttypes']);
    Route::post('/master/doctors', [\App\Http\Controllers\Api\MasterDataApiController::class, 'ingestDoctors']);
});

// Public / Token-less Lookup & Download Route for Agent (rate-limited)
Route::get('/agent/lookups/icd10', [\App\Http\Controllers\Api\AgentApiController::class, 'getIcd10Lookup'])
    ->middleware('throttle:60,1');
Route::get('/agent/download-latest', [\App\Http\Controllers\Web\AgentWebController::class, 'downloadExe'])
    ->middleware('throttle:30,1');

Route::post('/death-data', [\App\Http\Controllers\Api\DeathApiController::class, 'getDeathData'])
    ->middleware('throttle:30,1');
